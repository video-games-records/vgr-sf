<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Dwh\Infrastructure\Doctrine\Repository;

use DateTime;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\DependencyInjection\Attribute\Target;
use App\BoundedContext\VideoGamesRecords\Dwh\Domain\Entity\Player;

/**
 * Bound to the "dwh" entity manager explicitly: with entity auto-discovery the "default" manager also
 * claims Dwh classes, so a ManagerRegistry-based repository would query the main database.
 *
 * @extends EntityRepository<Player>
 */
class PlayerRepository extends EntityRepository
{
    public function __construct(#[Target('dwh')] EntityManagerInterface $em)
    {
        parent::__construct($em, $em->getClassMetadata(Player::class));
    }

    /**
     * @return array<int, Player>
     */
    public function findByPlayerSince(int $playerId, \DateTime $since): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.id = :id')
            ->andWhere('p.date >= :since')
            ->setParameter('id', $playerId)
            ->setParameter('since', $since)
            ->orderBy('p.date', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findLatestForPlayer(int $playerId): ?Player
    {
        return $this->findOneBy(['id' => $playerId], ['date' => 'DESC']);
    }

    public function findForPlayerAtDate(int $playerId, string $date): ?Player
    {
        return $this->findOneBy(['id' => $playerId, 'date' => $date]);
    }

    /** @return array<int, array<string, mixed>> */
    public function getTop(DateTime $begin, DateTime $end, int $limit = 20): array
    {
        $query = $this->getEntityManager()->createQuery("
            SELECT p.id,
                   SUM(p.nbPostDay) as nb
            FROM App\BoundedContext\VideoGamesRecords\Dwh\Domain\Entity\Player p
            WHERE p.date BETWEEN :begin AND :end
            GROUP BY p.id
            HAVING nb > 0
            ORDER BY nb DESC");

        $query->setParameter('begin', $begin);
        $query->setParameter('end', $end);
        $query->setMaxResults($limit);

        return $query->getArrayResult();
    }

    /**
     * @param DateTime $begin
     * @param DateTime $end
     * @return mixed
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function getTotalNbPlayer(DateTime $begin, DateTime $end): mixed
    {
        $query = $this->getEntityManager()->createQuery("
            SELECT COUNT(DISTINCT(p.id)) as nb
            FROM App\BoundedContext\VideoGamesRecords\Dwh\Domain\Entity\Player p
            WHERE p.date BETWEEN :begin AND :end
            AND p.nbPostDay > 0");

        $query->setParameter('begin', $begin);
        $query->setParameter('end', $end);

        return $query->getSingleScalarResult();
    }

    /**
     * @param DateTime $begin
     * @param DateTime $end
     * @return mixed
     * @throws NoResultException
     * @throws NonUniqueResultException
     */
    public function getTotalNbPostDay(DateTime $begin, DateTime $end): mixed
    {
        $query = $this->getEntityManager()->createQuery("
            SELECT SUM(p.nbPostDay) as nb
            FROM App\BoundedContext\VideoGamesRecords\Dwh\Domain\Entity\Player p
            WHERE p.date BETWEEN :begin AND :end");

        $query->setParameter('begin', $begin);
        $query->setParameter('end', $end);

        return $query->getSingleScalarResult();
    }
}
