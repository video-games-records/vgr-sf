<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\Ranking;

use App\BoundedContext\VideoGamesRecords\Core\Application\Service\RankingZService;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Security\UserProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]
class RankingZController extends AbstractController
{
    private const string CACHE_KEY = 'ranking_z';

    public function __construct(
        private readonly UserProvider $userProvider,
        private readonly RankingZService $rankingZService,
        private readonly CacheInterface $cache,
    ) {
    }

    #[Route('/ranking/z', name: 'vgr_ranking_z')]
    #[IsGranted('ROLE_USER')]
    public function __invoke(): Response
    {
        $player = $this->userProvider->getPlayer();

        if ($player === null || !$player->isAdmin()) {
            throw $this->createAccessDeniedException();
        }

        $entries = $this->cache->get(self::CACHE_KEY, function (ItemInterface $item) {
            $item->expiresAfter(3600);

            return $this->rankingZService->compute();
        });

        return $this->render('@VideoGamesRecordsCore/ranking/ranking_z.html.twig', [
            'entries' => $entries,
        ]);
    }
}
