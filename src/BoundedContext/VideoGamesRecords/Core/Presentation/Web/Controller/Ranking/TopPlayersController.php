<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\Ranking;

use App\BoundedContext\VideoGamesRecords\Core\Application\DataProvider\Ranking\PlayerRankingProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Top players blocks embedded with render(controller()).
 *
 * With a $ttl, the rendered HTML is cached per locale (and per block options) in the app cache:
 * these fragments are rendered inline, so HTTP cache headers would never reach a cache.
 */
class TopPlayersController extends AbstractController
{
    public const string CACHE_KEY = 'top_players';

    public function __construct(
        private readonly PlayerRankingProvider $playerRankingProvider,
        private readonly CacheInterface $cache,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function gamePoints(?int $teamId = null, int $limit = 5, bool $showNbGame = false, int $ttl = 0): Response
    {
        return $this->renderCachedBlock(
            'game_points_' . (int) $showNbGame,
            $teamId,
            $limit,
            $ttl,
            fn (): string => $this->renderView('@VideoGamesRecordsCore/ranking/_top_players_game_points.html.twig', [
                'players' => $this->playerRankingProvider->getRankingPointGame($this->options($teamId, $limit)),
                'showNbGame' => $showNbGame,
            ]),
        );
    }

    public function cups(?int $teamId = null, int $limit = 5, int $ttl = 0): Response
    {
        return $this->renderCachedBlock(
            'cups',
            $teamId,
            $limit,
            $ttl,
            fn (): string => $this->renderView('@VideoGamesRecordsCore/ranking/_top_players_cups.html.twig', [
                'players' => $this->playerRankingProvider->getRankingCup($this->options($teamId, $limit)),
            ]),
        );
    }

    public function medals(?int $teamId = null, int $limit = 5, int $ttl = 0): Response
    {
        return $this->renderCachedBlock(
            'medals',
            $teamId,
            $limit,
            $ttl,
            fn (): string => $this->renderView('@VideoGamesRecordsCore/ranking/_top_players_medals.html.twig', [
                'players' => $this->playerRankingProvider->getRankingMedals($this->options($teamId, $limit)),
            ]),
        );
    }

    public function recordPoints(?int $teamId = null, int $limit = 5, bool $showNbChart = false, int $ttl = 0): Response
    {
        return $this->renderCachedBlock(
            'record_points_' . (int) $showNbChart,
            $teamId,
            $limit,
            $ttl,
            fn (): string => $this->renderView('@VideoGamesRecordsCore/ranking/_top_players_record_points.html.twig', [
                'players' => $this->playerRankingProvider->getRankingPointChart($this->options($teamId, $limit)),
                'showNbChart' => $showNbChart,
            ]),
        );
    }

    public function badges(?int $teamId = null, int $limit = 5, int $ttl = 0): Response
    {
        return $this->renderCachedBlock(
            'badges',
            $teamId,
            $limit,
            $ttl,
            fn (): string => $this->renderView('@VideoGamesRecordsCore/ranking/_top_players_badges.html.twig', [
                'players' => $this->playerRankingProvider->getRankingBadge($this->options($teamId, $limit)),
            ]),
        );
    }

    public function proofs(?int $teamId = null, int $limit = 5, bool $showPercentage = false, int $ttl = 0): Response
    {
        return $this->renderCachedBlock(
            'proofs_' . (int) $showPercentage,
            $teamId,
            $limit,
            $ttl,
            fn (): string => $this->renderView('@VideoGamesRecordsCore/ranking/_top_players_proofs.html.twig', [
                'players' => $this->playerRankingProvider->getRankingProof($this->options($teamId, $limit)),
                'showPercentage' => $showPercentage,
            ]),
        );
    }

    /**
     * @param \Closure(): string $render
     */
    private function renderCachedBlock(string $block, ?int $teamId, int $limit, int $ttl, \Closure $render): Response
    {
        if ($ttl <= 0) {
            return new Response($render());
        }

        $locale = $this->requestStack->getCurrentRequest()?->getLocale() ?? 'en';
        $cacheKey = \sprintf('%s_%s_%s_%d_%d', self::CACHE_KEY, $block, $locale, $teamId ?? 0, $limit);

        $html = $this->cache->get($cacheKey, function (ItemInterface $item) use ($ttl, $render): string {
            $item->expiresAfter($ttl);

            return $render();
        });

        return new Response($html);
    }

    /**
     * @return array{maxRank: int, limit: int, idTeam: int|null}
     */
    private function options(?int $teamId, int $limit): array
    {
        return [
            'maxRank' => $limit,
            'limit' => $limit,
            'idTeam' => $teamId,
        ];
    }
}
