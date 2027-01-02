<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Integration\Infrastructure\Doctrine\Repository;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerChartRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\ChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GameFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GroupFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

class PlayerChartRepositoryTest extends KernelTestCase
{
    use Factories;

    private PlayerChartRepository $repository;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $repository = static::getContainer()->get(PlayerChartRepository::class);
        $this->assertInstanceOf(PlayerChartRepository::class, $repository);
        $this->repository = $repository;

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
    }

    /**
     * @return iterable<string, array{int, int, int, bool}>
     */
    public static function platinumProvider(): iterable
    {
        yield 'first ahead of another player' => [1, 1, 2, true];
        yield 'alone on the chart' => [1, 1, 1, false];
        yield 'tied for first' => [1, 2, 2, false];
        yield 'second' => [2, 1, 2, false];
    }

    #[DataProvider('platinumProvider')]
    public function testSearchPlatinumOnly(int $rank, int $nbEqual, int $nbPost, bool $isPlatinum): void
    {
        $player = PlayerFactory::new()->create();
        $chart = ChartFactory::new()
            ->forGroup(GroupFactory::new()->forGame(GameFactory::new()->published()->create())->create())
            ->create();
        $playerChart = PlayerChartFactory::new()
            ->forPlayer($player)
            ->forChart($chart)
            ->withRank($rank)
            ->with(['nbEqual' => $nbEqual])
            ->create();

        // Set last: posting a score may update the chart counters
        $chart->setNbPost($nbPost);
        $this->em->flush();

        $playerIds = [(int) $player->getId()];
        $all = $this->repository->search(playerIds: $playerIds);
        $platinum = $this->repository->search(playerIds: $playerIds, platinumOnly: true);

        $this->assertSame([$playerChart->getId()], $this->ids($all['items']));
        $this->assertSame($isPlatinum ? [$playerChart->getId()] : [], $this->ids($platinum['items']));
        $this->assertSame($isPlatinum ? 1 : 0, $platinum['total']);
    }

    /**
     * @param array<PlayerChart> $playerCharts
     * @return list<int|null>
     */
    private function ids(array $playerCharts): array
    {
        return array_values(array_map(static fn (PlayerChart $pc): ?int => $pc->getId(), $playerCharts));
    }
}
