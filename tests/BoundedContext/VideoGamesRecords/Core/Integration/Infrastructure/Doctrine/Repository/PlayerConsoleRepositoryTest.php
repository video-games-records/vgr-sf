<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Integration\Infrastructure\Doctrine\Repository;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Platform;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerConsole;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlatformRepository;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerConsoleRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlatformFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerConsoleFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

class PlayerConsoleRepositoryTest extends KernelTestCase
{
    use Factories;

    private PlayerConsoleRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $repository = static::getContainer()->get(PlayerConsoleRepository::class);
        $this->assertInstanceOf(PlayerConsoleRepository::class, $repository);
        $this->repository = $repository;
    }

    public function testFindByPlayerIsOrderedByPosition(): void
    {
        $player = PlayerFactory::createOne();
        $second = PlayerConsoleFactory::createOne(['player' => $player, 'position' => 2]);
        $first = PlayerConsoleFactory::createOne(['player' => $player, 'position' => 1]);
        $third = PlayerConsoleFactory::createOne(['player' => $player, 'position' => 3]);
        PlayerConsoleFactory::createOne(); // console of another player

        $ids = array_map(
            static fn (PlayerConsole $console): ?int => $console->getId(),
            $this->repository->findByPlayer($player)
        );

        $this->assertSame([$first->getId(), $second->getId(), $third->getId()], $ids);
    }

    public function testFindOneForPlayerIgnoresAnotherPlayersConsole(): void
    {
        $player = PlayerFactory::createOne();
        $console = PlayerConsoleFactory::createOne(['player' => $player]);
        $id = (int) $console->getId();

        $this->assertSame($id, $this->repository->findOneForPlayer($id, $player)?->getId());
        $this->assertNull($this->repository->findOneForPlayer($id, PlayerFactory::createOne()));
    }

    public function testAvailablePlatformsExcludeInactiveAndOwned(): void
    {
        $player = PlayerFactory::createOne();
        $owned = PlatformFactory::new()->active()->create();
        $free = PlatformFactory::new()->active()->create();
        $inactive = PlatformFactory::new()->inactive()->create();
        PlayerConsoleFactory::createOne(['player' => $player, 'platform' => $owned]);
        PlayerConsoleFactory::createOne(['platform' => $free]); // owned by someone else only

        $platformRepository = static::getContainer()->get(PlatformRepository::class);
        $this->assertInstanceOf(PlatformRepository::class, $platformRepository);
        /** @var list<Platform> $platforms */
        $platforms = $platformRepository->createAvailableForPlayerQueryBuilder($player)->getQuery()->getResult();
        $ids = array_map(static fn (Platform $platform): ?int => $platform->getId(), $platforms);

        $this->assertContains($free->getId(), $ids);
        $this->assertNotContains($owned->getId(), $ids);
        $this->assertNotContains($inactive->getId(), $ids);
    }
}
