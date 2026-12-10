<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Dwh\Functional;

use App\BoundedContext\VideoGamesRecords\Dwh\Domain\Entity\Game;
use App\BoundedContext\VideoGamesRecords\Dwh\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Dwh\Domain\Entity\Team;
use App\BoundedContext\VideoGamesRecords\Dwh\Infrastructure\Doctrine\Repository\GameRepository;
use App\BoundedContext\VideoGamesRecords\Dwh\Infrastructure\Doctrine\Repository\PlayerRepository;
use App\BoundedContext\VideoGamesRecords\Dwh\Infrastructure\Doctrine\Repository\TeamRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * With entity auto-discovery the "default" manager also claims the Dwh classes (any #[Entity] class), so a
 * registry-based repository would query the main database (vgr.dwh_player doesn't exist). Dwh repositories
 * must always use the "dwh" entity manager.
 */
class DwhRepositoryEntityManagerTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{class-string, class-string}>
     */
    public static function repositories(): iterable
    {
        yield 'player' => [PlayerRepository::class, Player::class];
        yield 'game' => [GameRepository::class, Game::class];
        yield 'team' => [TeamRepository::class, Team::class];
    }

    /**
     * @param class-string $repositoryClass
     * @param class-string $entityClass
     */
    #[DataProvider('repositories')]
    public function testRepositoryUsesDwhEntityManager(string $repositoryClass, string $entityClass): void
    {
        self::bootKernel();
        $container = self::getContainer();
        /** @var EntityManagerInterface $dwhEm */
        $dwhEm = $container->get('doctrine.orm.dwh_entity_manager');

        // Repositories never injected anywhere are removed from the compiled container
        if ($container->has($repositoryClass)) {
            $injected = $container->get($repositoryClass);
            $this->assertInstanceOf(EntityRepository::class, $injected);
            $this->assertSame($dwhEm, $injected->createQueryBuilder('x')->getEntityManager(), 'Injected repository');
        }

        $fromDwhEm = $dwhEm->getRepository($entityClass);
        $this->assertSame($dwhEm, $fromDwhEm->createQueryBuilder('x')->getEntityManager(), 'Repository from the dwh EM');
    }
}
