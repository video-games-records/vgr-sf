<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository;

use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use App\SharedKernel\Infrastructure\Doctrine\Repository\DefaultRepository;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Platform;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerConsole;

/**
 * @extends DefaultRepository<Platform>
 */
class PlatformRepository extends DefaultRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Platform::class);
    }

    /**
     * Finds all entities in the repository.
     * @return array<Platform> The entities.
     */
    public function findAll(): array
    {
        return $this->findBy([], ['name' => 'ASC']);
    }

    /**
     * @param string $q
     * @return mixed
     */
    public function autocomplete(string $q): mixed
    {
        $query = $this->createQueryBuilder('p');

        $query
            ->where("p.name LIKE :q")
            ->setParameter('q', '%' . $q . '%')
            ->orderBy("p.name", 'ASC');

        return $query->getQuery()->getResult();
    }

    /**
     * Active platforms that the player has not added to their console collection yet.
     */
    public function createAvailableForPlayerQueryBuilder(Player $player): QueryBuilder
    {
        $owned = $this->getEntityManager()->createQueryBuilder()
            ->select('1')
            ->from(PlayerConsole::class, 'pc')
            ->where('pc.platform = p')
            ->andWhere('pc.player = :player');

        $qb = $this->createQueryBuilder('p');

        return $qb
            ->where('p.status = :status')
            ->andWhere($qb->expr()->not($qb->expr()->exists($owned->getDQL())))
            ->setParameter('status', 'ACTIF')
            ->setParameter('player', $player)
            ->orderBy('p.name', 'ASC');
    }
}
