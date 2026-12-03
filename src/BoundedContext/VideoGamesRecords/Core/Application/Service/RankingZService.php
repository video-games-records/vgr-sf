<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Service;

use App\BoundedContext\VideoGamesRecords\Core\Application\DTO\Ranking\RankingZEntry;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;

class RankingZService
{
    private const int POOL_LIMIT = 50;
    private const float SCORE_OFFSET = 7.4;

    public function __construct(
        private readonly PlayerRepository $playerRepository,
    ) {
    }

    /**
     * @return array<RankingZEntry>
     */
    public function compute(): array
    {
        $count = $this->playerRepository->countRankedByMedal();
        if ($count === 0) {
            return [];
        }

        $maxMedalRank = (int) ceil(sqrt($count));
        $candidates = $this->playerRepository->findRankingZCandidates($maxMedalRank);
        if ($candidates === []) {
            return [];
        }

        $globals = [];
        $rawRatios = [
            'proof' => [],
            'platinum' => [],
            'medal' => [],
            'masterBadge' => [],
            'pointsPerGame' => [],
        ];

        foreach ($candidates as $index => $player) {
            $globals[$index] = [
                's1' => (float) $player->getRankMedal(),
                's2' => $player->getRankPointChart() / 10,
                's3' => $player->getRankBadge() / 10,
                's8' => (float) $player->getAverageGameRank(),
                's10' => $player->getRankPointGame() / 5,
            ];

            $nbChart = $player->getNbChart();
            $nbGame = $player->getNbGame();

            $rawRatios['proof'][$index] = $nbChart > 0 ? $player->getNbChartProven() / $nbChart : 0.0;
            $rawRatios['platinum'][$index] = $nbChart > 0 ? $player->getChartRank0() / $nbChart : 0.0;
            $rawRatios['medal'][$index] = $nbChart > 0
                ? ($player->getChartRank1() + $player->getChartRank2() + $player->getChartRank3()) / $nbChart
                : 0.0;
            $rawRatios['masterBadge'][$index] = $nbGame > 0 ? $player->getNbMasterBadge() / $nbGame : 0.0;
            $rawRatios['pointsPerGame'][$index] = $nbGame > 0 ? $player->getPointGame() / $nbGame : 0.0;
        }

        $localRanks = [];
        foreach ($rawRatios as $key => $values) {
            $localRanks[$key] = $this->toLocalRanks($values);
        }

        $entries = [];
        foreach ($candidates as $index => $player) {
            $s1 = $globals[$index]['s1'];
            $s2 = $globals[$index]['s2'];
            $s3 = $globals[$index]['s3'];
            $s4 = $localRanks['proof'][$index];
            $s5 = $localRanks['platinum'][$index];
            $s6 = $localRanks['medal'][$index];
            $s7 = $localRanks['masterBadge'][$index];
            $s8 = $globals[$index]['s8'];
            $s9 = $localRanks['pointsPerGame'][$index];
            $s10 = $globals[$index]['s10'];

            $score = round($s1 + $s2 + $s3 + $s4 + $s5 + $s6 + $s7 + $s8 + $s9 + $s10 - self::SCORE_OFFSET, 2);

            $entries[] = new RankingZEntry($player, $s1, $s2, $s3, $s4, $s5, $s6, $s7, $s8, $s9, $s10, $score);
        }

        usort($entries, static fn (RankingZEntry $a, RankingZEntry $b) => $a->score <=> $b->score);

        return array_slice($entries, 0, self::POOL_LIMIT);
    }

    /**
     * @param array<int, float> $values raw ratio keyed by candidate index
     * @return array<int, float> local rank (1-based, highest value = rank 1) keyed by the same candidate index
     */
    private function toLocalRanks(array $values): array
    {
        $sortedIndexes = array_keys($values);
        usort($sortedIndexes, static fn (int $a, int $b) => $values[$b] <=> $values[$a]);

        $ranks = [];
        foreach ($sortedIndexes as $position => $index) {
            $ranks[$index] = (float) ($position + 1);
        }

        return $ranks;
    }
}
