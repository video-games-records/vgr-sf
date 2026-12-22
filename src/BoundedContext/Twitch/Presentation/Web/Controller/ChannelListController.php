<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Presentation\Web\Controller;

use App\BoundedContext\Twitch\Application\Service\ChannelDirectory;
use App\SharedKernel\Presentation\Web\Controller\AbstractLocalizedController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The Twitch channels followed by VGR (players and community).
 */
#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]
class ChannelListController extends AbstractLocalizedController
{
    public function __construct(
        private readonly ChannelDirectory $channelDirectory,
    ) {
    }

    #[Route('/twitch/channels', name: 'twitch_channels')]
    public function __invoke(Request $request): Response
    {
        // Read leniently: crawlers send junk (page=abc, type[]=x) that must not turn into a 500.
        $type = $request->query->all()['type'] ?? 'all';
        $page = filter_var($request->query->all()['page'] ?? 1, FILTER_VALIDATE_INT);

        return $this->render('@Twitch/channels.html.twig', $this->channelDirectory->list(
            is_string($type) ? $type : 'all',
            is_int($page) ? $page : 1,
        ));
    }
}
