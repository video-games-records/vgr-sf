<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerConsole;
use App\SharedKernel\Infrastructure\Doctrine\Repository\DefaultRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends DefaultRepository<PlayerConsole>
 */
class PlayerConsoleRepository extends DefaultRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PlayerConsole::class);
    }

    /**
     * @return list<PlayerConsole> in the order chosen by the player
     */
    public function findByPlayer(Player $player): array
    {
        /** @var list<PlayerConsole> */
        return $this->createQueryBuilder('pc')
            ->addSelect('platform')
            ->join('pc.platform', 'platform')
            ->where('pc.player = :player')
            ->setParameter('player', $player)
            ->orderBy('pc.position', 'ASC')
            ->addOrderBy('pc.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneForPlayer(int $id, Player $player): ?PlayerConsole
    {
        return $this->findOneBy(['id' => $id, 'player' => $player]);
    }
}
