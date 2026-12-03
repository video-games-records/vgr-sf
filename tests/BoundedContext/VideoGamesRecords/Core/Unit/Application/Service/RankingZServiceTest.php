<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Unit\Application\Service;

use App\BoundedContext\VideoGamesRecords\Core\Application\Service\RankingZService;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class RankingZServiceTest extends TestCase
{
    private PlayerRepository&MockObject $playerRepository;
    private RankingZService $service;

    protected function setUp(): void
    {
        $this->playerRepository = $this->createMock(PlayerRepository::class);
        $this->service = new RankingZService($this->playerRepository);
    }

    /**
     * @param array<string, int|float> $stats
     */
    private function makePlayer(array $stats): Player&MockObject
    {
        $player = $this->createMock(Player::class);
        $player->method('getRankMedal')->willReturn($stats['rankMedal']);
        $player->method('getRankPointChart')->willReturn($stats['rankPointChart']);
        $player->method('getRankBadge')->willReturn($stats['rankBadge']);
        $player->method('getNbChartProven')->willReturn($stats['nbChartProven']);
        $player->method('getNbChart')->willReturn($stats['nbChart']);
        $player->method('getChartRank0')->willReturn($stats['chartRank0']);
        $player->method('getChartRank1')->willReturn($stats['chartRank1']);
        $player->method('getChartRank2')->willReturn($stats['chartRank2']);
        $player->method('getChartRank3')->willReturn($stats['chartRank3']);
        $player->method('getNbMasterBadge')->willReturn($stats['nbMasterBadge']);
        $player->method('getNbGame')->willReturn($stats['nbGame']);
        $player->method('getAverageGameRank')->willReturn($stats['averageGameRank']);
        $player->method('getPointGame')->willReturn($stats['pointGame']);
        $player->method('getRankPointGame')->willReturn($stats['rankPointGame']);

        return $player;
    }

    public function testComputeRanksDominantCandidateFirst(): void
    {
        $a = $this->makePlayer([
            'rankMedal' => 1, 'rankPointChart' => 10, 'rankBadge' => 10,
            'nbChartProven' => 90, 'nbChart' => 100,
            'chartRank0' => 50, 'chartRank1' => 10, 'chartRank2' => 5, 'chartRank3' => 5,
            'nbMasterBadge' => 10, 'nbGame' => 20,
            'averageGameRank' => 1.0, 'pointGame' => 1000, 'rankPointGame' => 5,
        ]);
        $b = $this->makePlayer([
            'rankMedal' => 2, 'rankPointChart' => 20, 'rankBadge' => 20,
            'nbChartProven' => 50, 'nbChart' => 100,
            'chartRank0' => 30, 'chartRank1' => 5, 'chartRank2' => 2, 'chartRank3' => 2,
            'nbMasterBadge' => 5, 'nbGame' => 20,
            'averageGameRank' => 2.0, 'pointGame' => 500, 'rankPointGame' => 10,
        ]);
        $c = $this->makePlayer([
            'rankMedal' => 3, 'rankPointChart' => 30, 'rankBadge' => 30,
            'nbChartProven' => 10, 'nbChart' => 100,
            'chartRank0' => 10, 'chartRank1' => 1, 'chartRank2' => 1, 'chartRank3' => 1,
            'nbMasterBadge' => 1, 'nbGame' => 20,
            'averageGameRank' => 3.0, 'pointGame' => 100, 'rankPointGame' => 15,
        ]);

        $this->playerRepository->method('countRankedByMedal')->willReturn(3);
        $this->playerRepository->method('findRankingZCandidates')->willReturn([$a, $b, $c]);

        $result = $this->service->compute();

        $this->assertCount(3, $result);
        $this->assertSame($a, $result[0]->player);
        $this->assertSame($b, $result[1]->player);
        $this->assertSame($c, $result[2]->player);
        $this->assertSame(1.0, $result[0]->s1);
        $this->assertSame(1.0, $result[0]->s4, 'highest proof ratio must get local rank 1');
        $this->assertSame(2.6, $result[0]->score);
        $this->assertSame(12.6, $result[1]->score);
        $this->assertSame(22.6, $result[2]->score);
    }

    public function testComputeLocalRanksFollowRatioNotGlobalRank(): void
    {
        // X has the better global ranks everywhere, but Y has the better proof ratio.
        $x = $this->makePlayer([
            'rankMedal' => 1, 'rankPointChart' => 1, 'rankBadge' => 1,
            'nbChartProven' => 10, 'nbChart' => 100, // ratio 0.1 (worse)
            'chartRank0' => 1, 'chartRank1' => 0, 'chartRank2' => 0, 'chartRank3' => 0,
            'nbMasterBadge' => 1, 'nbGame' => 10,
            'averageGameRank' => 1.0, 'pointGame' => 10, 'rankPointGame' => 1,
        ]);
        $y = $this->makePlayer([
            'rankMedal' => 2, 'rankPointChart' => 2, 'rankBadge' => 2,
            'nbChartProven' => 90, 'nbChart' => 100, // ratio 0.9 (better)
            'chartRank0' => 1, 'chartRank1' => 0, 'chartRank2' => 0, 'chartRank3' => 0,
            'nbMasterBadge' => 1, 'nbGame' => 10,
            'averageGameRank' => 2.0, 'pointGame' => 10, 'rankPointGame' => 2,
        ]);

        $this->playerRepository->method('countRankedByMedal')->willReturn(2);
        $this->playerRepository->method('findRankingZCandidates')->willReturn([$x, $y]);

        $result = $this->service->compute();

        $xEntry = $result[0]->player === $x ? $result[0] : $result[1];
        $yEntry = $result[0]->player === $y ? $result[0] : $result[1];

        $this->assertSame(2.0, $xEntry->s4, 'X has the worse proof ratio: local rank 2');
        $this->assertSame(1.0, $yEntry->s4, 'Y has the better proof ratio: local rank 1');
    }

    public function testComputeTreatsZeroChartOrGameCountAsZeroRatio(): void
    {
        $player = $this->makePlayer([
            'rankMedal' => 1, 'rankPointChart' => 1, 'rankBadge' => 1,
            'nbChartProven' => 0, 'nbChart' => 0,
            'chartRank0' => 0, 'chartRank1' => 0, 'chartRank2' => 0, 'chartRank3' => 0,
            'nbMasterBadge' => 0, 'nbGame' => 0,
            'averageGameRank' => 1.0, 'pointGame' => 0, 'rankPointGame' => 1,
        ]);

        $this->playerRepository->method('countRankedByMedal')->willReturn(1);
        $this->playerRepository->method('findRankingZCandidates')->willReturn([$player]);

        $result = $this->service->compute();

        $this->assertSame(1.0, $result[0]->s4);
        $this->assertSame(1.0, $result[0]->s7);
        $this->assertSame(1.0, $result[0]->s9);
    }

    public function testComputeReturnsEmptyArrayWhenNoCandidates(): void
    {
        $this->playerRepository->method('countRankedByMedal')->willReturn(0);
        $this->playerRepository->method('findRankingZCandidates')->willReturn([]);

        $this->assertSame([], $this->service->compute());
    }

    public function testComputeKeepsOnlyTop50ByScore(): void
    {
        $players = [];
        for ($i = 1; $i <= 60; $i++) {
            $players[] = $this->makePlayer([
                'rankMedal' => $i, 'rankPointChart' => $i, 'rankBadge' => $i,
                'nbChartProven' => 100 - $i, 'nbChart' => 100,
                'chartRank0' => 100 - $i, 'chartRank1' => 60 - $i, 'chartRank2' => 0, 'chartRank3' => 0,
                'nbMasterBadge' => 61 - $i, 'nbGame' => 10,
                'averageGameRank' => (float) $i, 'pointGame' => (61 - $i) * 10, 'rankPointGame' => $i,
            ]);
        }
        // The 60th (last) candidate strictly dominates every locally-ranked ratio
        // (proof/platinum/medal/master-badge/points-per-game) over the whole pool,
        // with no ties against the other 59 (whose values above are all distinct
        // and strictly decreasing with $i). If the implementation ever sliced the
        // candidate array to 50 before scoring/sorting, this candidate would be
        // dropped and this assertion would fail.
        $players[59] = $this->makePlayer([
            'rankMedal' => 1, 'rankPointChart' => 1, 'rankBadge' => 1,
            'nbChartProven' => 100, 'nbChart' => 100,
            'chartRank0' => 100, 'chartRank1' => 100, 'chartRank2' => 0, 'chartRank3' => 0,
            'nbMasterBadge' => 100, 'nbGame' => 10,
            'averageGameRank' => 1.0, 'pointGame' => 2000, 'rankPointGame' => 1,
        ]);

        $this->playerRepository->method('countRankedByMedal')->willReturn(60);
        $this->playerRepository->method('findRankingZCandidates')->willReturn($players);

        $result = $this->service->compute();

        $this->assertCount(50, $result);
        $this->assertSame(
            $players[59],
            $result[0]->player,
            'the best-scoring candidate must survive even though it was last in the candidate list'
        );
    }
}
