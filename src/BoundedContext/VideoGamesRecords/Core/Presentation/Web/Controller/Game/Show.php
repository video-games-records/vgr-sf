<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\Game;

use App\BoundedContext\VideoGamesRecords\Core\Application\Service\GameVisibilityChecker;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\GameRepository;
use App\BoundedContext\VideoGamesRecords\Video\Application\Service\VideoListService;
use App\SharedKernel\Presentation\Web\Controller\AbstractLocalizedController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]
class Show extends AbstractLocalizedController
{
    public function __construct(
        private readonly GameRepository $gameRepository,
        private readonly VideoListService $videoListService,
        private readonly GameVisibilityChecker $gameVisibilityChecker,
    ) {
    }

    #[Route('/game/{id}-{slug}', name: 'vgr_game_show', requirements: ['id' => '\d+'])]
    public function show(int $id, string $slug): Response
    {
        $game = $this->gameRepository->findForShow($id);

        if (!$game || $game->getSlug() !== $slug) {
            throw $this->createNotFoundException('Game not found');
        }

        $this->gameVisibilityChecker->denyUnlessVisible($game);
        $isInactive = !$game->getStatus()->isActive();

        $videoCount = $this->videoListService->countVideosByGame($game);

        return $this->render('@VideoGamesRecordsCore/game/show.html.twig', [
            'game' => $game,
            'game_video_count' => $videoCount,
            'game_is_inactive_admin_preview' => $isInactive,
        ]);
    }
}
