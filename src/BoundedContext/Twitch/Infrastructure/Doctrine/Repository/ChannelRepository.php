<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository;

use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Channel>
 */
class ChannelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Channel::class);
    }

    /**
     * Case-insensitive: channels added in the admin may keep their original case.
     */
    public function findOneByLogin(string $login): ?Channel
    {
        /** @var Channel|null */
        return $this->createQueryBuilder('c')
            ->where('LOWER(c.username) = :login')
            ->setParameter('login', strtolower($login))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneByPlayer(Player $player): ?Channel
    {
        return $this->findOneBy(['player' => $player]);
    }

    /**
     * @return list<Channel>
     */
    public function findActive(): array
    {
        /** @var list<Channel> */
        return $this->createQueryBuilder('c')
            ->addSelect('p')
            ->leftJoin('c.player', 'p')
            ->where('c.isActive = true')
            ->getQuery()
            ->getResult();
    }
}
