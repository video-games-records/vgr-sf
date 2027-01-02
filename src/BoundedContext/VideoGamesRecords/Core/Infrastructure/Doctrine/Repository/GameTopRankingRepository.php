<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository;

use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\GameStatus;
use Doctrine\Persistence\ManagerRegistry;
use App\SharedKernel\Infrastructure\Doctrine\Repository\DefaultRepository;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\GameTopRanking;

/**
 * @extends DefaultRepository<GameTopRanking>
 */
class GameTopRankingRepository extends DefaultRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GameTopRanking::class);
    }

    /**
     * @return array<GameTopRanking>
     */
    public function findByPeriod(string $periodType, string $periodValue): array
    {
        /** @var list<GameTopRanking> $rankings */
        $rankings = $this->createQueryBuilder('gtr')
            ->addSelect('g')
            ->join('gtr.game', 'g')
            ->where('gtr.periodType = :periodType')
            ->andWhere('gtr.periodValue = :periodValue')
            ->andWhere('g.status = :gameStatus')
            ->setParameter('periodType', $periodType)
            ->setParameter('periodValue', $periodValue)
            ->setParameter('gameStatus', GameStatus::ACTIVE)
            ->orderBy('gtr.rank', 'ASC')
            ->getQuery()
            ->getResult();

        return $rankings;
    }

    public function deleteOldRankings(string $periodType, string $beforePeriodValue): int
    {
        return $this->createQueryBuilder('gtr')
            ->delete()
            ->andWhere('gtr.periodType = :periodType')
            ->andWhere('gtr.periodValue < :beforePeriodValue')
            ->setParameter('periodType', $periodType)
            ->setParameter('beforePeriodValue', $beforePeriodValue)
            ->getQuery()
            ->execute();
    }
}
