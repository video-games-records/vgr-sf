<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Integration\Infrastructure\Doctrine\Repository;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerGame;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerGameRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GameFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GroupFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PlayerGameRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private PlayerGameRepository $repository;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $repository = static::getContainer()->get(PlayerGameRepository::class);
        $this->assertInstanceOf(PlayerGameRepository::class, $repository);
        $this->repository = $repository;

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
    }

    private function persistPlayerGame(Player $player, Game $game, int $nbChartWithoutDlc): PlayerGame
    {
        $playerGame = (new PlayerGame())
            ->setPlayer($player)
            ->setGame($game)
            ->setNbChartWithoutDlc($nbChartWithoutDlc)
            ->setLastUpdate(new DateTime());

        $this->em->persist($playerGame);
        $this->em->flush();

        return $playerGame;
    }

    public function testCountCompletedGamesCountsGameWithAllNonDlcChartsPosted(): void
    {
        $player = PlayerFactory::new()->create();
        $game = GameFactory::new()->create();
        GroupFactory::new()->forGame($game)->with(['nbChart' => 5])->create();
        GroupFactory::new()->forGame($game)->dlc()->with(['nbChart' => 3])->create();

        $this->persistPlayerGame($player, $game, 5);

        $this->assertSame(1, $this->repository->countCompletedGames($player));
    }

    public function testCountCompletedGamesIgnoresPartiallyCompletedGame(): void
    {
        $player = PlayerFactory::new()->create();
        $game = GameFactory::new()->create();
        GroupFactory::new()->forGame($game)->with(['nbChart' => 5])->create();

        $this->persistPlayerGame($player, $game, 4);

        $this->assertSame(0, $this->repository->countCompletedGames($player));
    }

    public function testCountCompletedGamesIgnoresGameWithNoChartPosted(): void
    {
        $player = PlayerFactory::new()->create();
        $game = GameFactory::new()->create();
        GroupFactory::new()->forGame($game)->with(['nbChart' => 5])->create();

        $this->persistPlayerGame($player, $game, 0);

        $this->assertSame(0, $this->repository->countCompletedGames($player));
    }

    public function testCountCompletedGamesCountsMultipleGames(): void
    {
        $player = PlayerFactory::new()->create();

        $gameA = GameFactory::new()->create();
        GroupFactory::new()->forGame($gameA)->with(['nbChart' => 2])->create();
        $this->persistPlayerGame($player, $gameA, 2);

        $gameB = GameFactory::new()->create();
        GroupFactory::new()->forGame($gameB)->with(['nbChart' => 10])->create();
        $this->persistPlayerGame($player, $gameB, 4);

        $this->assertSame(1, $this->repository->countCompletedGames($player));
    }
}
