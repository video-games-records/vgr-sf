<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Presentation\Web\Controller;

use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\StreamRepository;
use App\SharedKernel\Presentation\Web\Controller\AbstractLocalizedController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The streams live now on the followed channels, watched in a single player.
 */
#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]
class LiveController extends AbstractLocalizedController
{
    public function __construct(
        private readonly StreamRepository $streamRepository,
    ) {
    }

    #[Route('/twitch/live', name: 'twitch_live')]
    public function __invoke(Request $request): Response
    {
        $streams = $this->streamRepository->findLive();
        $requested = $request->query->all()['channel'] ?? '';
        $requested = is_string($requested) ? strtolower($requested) : '';

        $selected = $streams[0] ?? null;
        foreach ($streams as $stream) {
            if (strtolower($stream->getChannel()->getUsername()) === $requested) {
                $selected = $stream;
                break;
            }
        }

        return $this->render('@Twitch/live.html.twig', [
            'streams' => $streams,
            'selected' => $selected,
        ]);
    }
}
