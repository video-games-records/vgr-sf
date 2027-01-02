<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Team\Application\MessageHandler;

use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\GameStatus;
use App\SharedKernel\Domain\Exception\EntityNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Exception;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\Team;
use App\BoundedContext\VideoGamesRecords\Team\Application\Message\UpdateTeamData;

#[AsMessageHandler]
readonly class UpdateTeamDataHandler
{
    public function __construct(
        private EntityManagerInterface $em
    ) {
    }

    /**
     * @throws ORMException|Exception
     */
    public function __invoke(UpdateTeamData $updateTeamData): void
    {
        /** @var Team|null $team */
        $team = $this->em->getRepository('App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\Team')
            ->find($updateTeamData->getTeamId());

        if (null == $team) {
            throw new EntityNotFoundException('Team', $updateTeamData->getTeamId());
        }

        $query = $this->em->createQuery("
            SELECT
                 t.id,
                 round(AVG(tg.rankPointChart),2) as averageGameRank,
                 SUM(tg.chartRank0) as chartRank0,
                 SUM(tg.chartRank1) as chartRank1,
                 SUM(tg.chartRank2) as chartRank2,
                 SUM(tg.chartRank3) as chartRank3,
                 SUM(tg.pointChart) as pointChart,
                 SUM(tg.pointGame) as pointGame,
                 COUNT(DISTINCT tg.game) as nbGame
            FROM App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\TeamGame tg
            JOIN tg.game g
            JOIN tg.team t
            WHERE tg.team = :team
            AND g.status = :gameStatus
            GROUP BY t.id");

        $query->setParameter('team', $team);
        $query->setParameter('gameStatus', GameStatus::ACTIVE);
        $row = $query->getOneOrNullResult();

        $team->setAverageGameRank((float) ($row['averageGameRank'] ?? 0));
        $team->setChartRank0((int) ($row['chartRank0'] ?? 0));
        $team->setChartRank1((int) ($row['chartRank1'] ?? 0));
        $team->setChartRank2((int) ($row['chartRank2'] ?? 0));
        $team->setChartRank3((int) ($row['chartRank3'] ?? 0));
        $team->setPointChart((int) ($row['pointChart'] ?? 0));
        $team->setPointGame((int) ($row['pointGame'] ?? 0));
        $team->setNbGame((int) ($row['nbGame'] ?? 0));

        // 2 game Ranking
        $data = [
            'gameRank0' => 0,
            'gameRank1' => 0,
            'gameRank2' => 0,
            'gameRank3' => 0,
        ];

        //----- data rank0
        $query = $this->em->createQuery("
            SELECT
                 t.id,
                 COUNT(tg.game) as nb
            FROM App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\TeamGame tg
            JOIN tg.game g
            JOIN tg.team t
            WHERE g.nbTeam > 1
            AND tg.rankPointChart = 1
            AND tg.nbEqual = 1
            AND tg.team = :team
            AND g.status = :gameStatus
            GROUP BY t.id");

        $query->setParameter('team', $team);
        $query->setParameter('gameStatus', GameStatus::ACTIVE);
        $row = $query->getOneOrNullResult();
        if ($row) {
            $data['gameRank0'] = $row['nb'];
        }

        //----- data rank1 to rank3
        $query = $this->em->createQuery("
            SELECT
                 t.id,
                 COUNT(tg.game) as nb
            FROM App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\TeamGame tg
            JOIN tg.game g
            JOIN tg.team t
            WHERE tg.rankPointChart = :rank
            AND tg.team = :team
            AND g.status = :gameStatus
            GROUP BY t.id");

        $query->setParameter('team', $team);
        $query->setParameter('gameStatus', GameStatus::ACTIVE);

        for ($i = 1; $i <= 3; $i++) {
            $query->setParameter('rank', $i);
            $row = $query->getOneOrNullResult();
            if ($row) {
                $data['gameRank' . $i] = $row['nb'];
            }
        }

        $team->setGameRank0($data['gameRank0']);
        $team->setGameRank1($data['gameRank1']);
        $team->setGameRank2($data['gameRank2']);
        $team->setGameRank3($data['gameRank3']);

        // 3 Badge Ranking
        $query = $this->em->createQuery("
            SELECT
                 t.id,
                 COUNT(tb.badge) as nbMasterBadge,
                 SUM(mb.value) as pointBadge
            FROM App\BoundedContext\VideoGamesRecords\Badge\Domain\Entity\MasterBadge mb
            JOIN mb.game g
            JOIN App\BoundedContext\VideoGamesRecords\Badge\Domain\Entity\TeamBadge tb WITH tb.badge = mb
            JOIN tb.team t
            WHERE tb.team = :team
            AND g.status = :gameStatus
            AND tb.endedAt IS NULL
            GROUP BY t.id");
        $query->setParameter('team', $team);
        $query->setParameter('gameStatus', GameStatus::ACTIVE);

        /** @var array{nbMasterBadge: int|string, pointBadge: int|string|null}|null $row */
        $row = $query->getOneOrNullResult();
        $team->setNbMasterBadge((int) ($row['nbMasterBadge'] ?? 0));
        $team->setPointBadge((int) ($row['pointBadge'] ?? 0));

        $this->em->flush();
    }
}
