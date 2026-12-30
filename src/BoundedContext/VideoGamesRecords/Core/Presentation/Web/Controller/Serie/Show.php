<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\Serie;

use App\BoundedContext\VideoGamesRecords\Core\Application\DataProvider\Ranking\PlayerSerieRankingProvider;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\SerieRepository;
use App\SharedKernel\Presentation\Web\Controller\AbstractLocalizedController;
use Doctrine\ORM\Exception\ORMException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]
class Show extends AbstractLocalizedController
{
    public function __construct(
        private readonly SerieRepository $serieRepository,
        private readonly PlayerSerieRankingProvider $rankingProvider
    ) {
    }

    /**
     * @throws ORMException
     */
    #[Route('/serie/{id}-{slug}', name: 'vgr_serie_show', requirements: ['id' => '\d+'])]
    public function show(int $id, string $slug, string $tab = 'games'): Response
    {
        $serie = $this->serieRepository->find($id);

        if (!$serie || $serie->getSlug() !== $slug) {
            throw $this->createNotFoundException('Serie not found');
        }

        $isAdmin = $this->isGranted('ROLE_ADMIN');
        $isInactive = $serie->getStatus()->isInactive();

        if ($isInactive && !$isAdmin) {
            throw $this->createNotFoundException('Serie not found');
        }

        // Unpublished games have no public page: only admins can see them
        $games = $serie->getGames()
            ->filter(fn(Game $game) => $isAdmin || $game->getStatus()->isActive())
            ->toArray();

        // Sort games by name
        usort($games, fn($a, $b) => strcmp($a->getName(), $b->getName()));

        // Get leaderboard rankings (Points)
        $rankingsPoints = $this->rankingProvider->getRankingPoints($id, ['maxRank' => 100]);

        // Get leaderboard rankings (Medals)
        $rankingsMedals = $this->rankingProvider->getRankingMedals($id, ['maxRank' => 100]);

        return $this->render('@VideoGamesRecordsCore/serie/show.html.twig', [
            'serie' => $serie,
            'games' => $games,
            'serie_is_inactive_admin_preview' => $isInactive,
            'rankingsPoints' => $rankingsPoints,
            'rankingsMedals' => $rankingsMedals,
            'activeTab' => $tab,
        ]);
    }
}
