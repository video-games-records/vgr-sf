<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\MessageHandler\Player;

use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\GameStatus;
use App\SharedKernel\Domain\Exception\EntityNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerCountryRank;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerData;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerRank;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerGameRepository;
use Zenstruck\Messenger\Monitor\Stamp\DescriptionStamp;

#[AsMessageHandler]
readonly class UpdatePlayerDataHandler
{
    public function __construct(
        private EntityManagerInterface $em,
        private MessageBusInterface $bus,
        private PlayerGameRepository $playerGameRepository,
    ) {
    }

    public function __invoke(UpdatePlayerData $updatePlayerData): void
    {
        /** @var Player|null $player */
        $player = $this->em->getRepository(Player::class)
            ->find($updatePlayerData->getPlayerId());

        if (null === $player) {
            throw new EntityNotFoundException('Player', $updatePlayerData->getPlayerId());
        }

        $query = $this->em->createQuery("
            SELECT
                 p.id,
                 round(AVG(pg.rankPointChart),2) as averageGameRank,
                 SUM(pg.chartRank0) as chartRank0,
                 SUM(pg.chartRank1) as chartRank1,
                 SUM(pg.chartRank2) as chartRank2,
                 SUM(pg.chartRank3) as chartRank3,
                 SUM(pg.pointChart) as pointChart,
                 SUM(pg.pointGame) as pointGame,
                 COUNT(DISTINCT pg.game) as nbGame
            FROM App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerGame pg
            JOIN pg.player p
            JOIN pg.game g
            WHERE pg.player = :player
            AND g.status = :gameStatus
            AND g.isRank = 1
            GROUP BY p.id");
        $query->setParameter('player', $player);
        $query->setParameter('gameStatus', GameStatus::ACTIVE);
        $row = $query->getOneOrNullResult();

        $player->setAverageGameRank((float) ($row['averageGameRank'] ?? 0));
        $player->setChartRank0((int) ($row['chartRank0'] ?? 0));
        $player->setChartRank1((int) ($row['chartRank1'] ?? 0));
        $player->setChartRank2((int) ($row['chartRank2'] ?? 0));
        $player->setChartRank3((int) ($row['chartRank3'] ?? 0));
        $player->setPointChart((int) ($row['pointChart'] ?? 0));
        $player->setPointGame((int) ($row['pointGame'] ?? 0));

        $query = $this->em->createQuery("
            SELECT
                 p.id,
                 SUM(g.nbChart) as nbChartMax,
                 SUM(pg.nbChart) as nbChart,
                 SUM(pg.nbChartProven) as nbChartProven,
                 COUNT(DISTINCT pg.game) as nbGame
            FROM App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerGame pg
            JOIN pg.player p
            JOIN pg.game g
            WHERE pg.player = :player
            AND g.status = :gameStatus
            GROUP BY p.id");
        $query->setParameter('player', $player);
        $query->setParameter('gameStatus', GameStatus::ACTIVE);
        $row = $query->getOneOrNullResult();

        $player->setNbChartMax((int) ($row['nbChartMax'] ?? 0));
        $player->setNbChart((int) ($row['nbChart'] ?? 0));
        $player->setNbChartProven((int) ($row['nbChartProven'] ?? 0));
        $player->setNbGame($row['nbGame'] ?? 0);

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
                 p.id,
                 COUNT(pg.game) as nb
            FROM App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerGame pg
            JOIN pg.game g
            JOIN pg.player p
            WHERE pg.rankPointChart = 1
            AND pg.player = :player
            AND g.status = :gameStatus
            AND g.nbPlayer > 1
            AND g.isRank = 1
            AND pg.nbEqual = 1
            GROUP BY p.id");

        $query->setParameter('player', $player);
        $query->setParameter('gameStatus', GameStatus::ACTIVE);
        $row = $query->getOneOrNullResult();
        if ($row) {
            $data['gameRank0'] = $row['nb'];
        }
        //----- data rank1 to rank3
        $query = $this->em->createQuery("
            SELECT
                 p.id,
                 COUNT(pg.game) as nb
            FROM App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerGame pg
            JOIN pg.game g
            JOIN pg.player p
            WHERE pg.rankPointChart = :rank
            AND pg.player = :player
            AND g.status = :gameStatus
            AND g.isRank = 1
            GROUP BY p.id");

        $query->setParameter('player', $player);
        $query->setParameter('gameStatus', GameStatus::ACTIVE);
        for ($i = 1; $i <= 3; $i++) {
            $query->setParameter('rank', $i);
            $row = $query->getOneOrNullResult();
            if ($row) {
                $data['gameRank' . $i] = $row['nb'];
            }
        }

        $player->setGameRank0($data['gameRank0'] ?? 0);
        $player->setGameRank1($data['gameRank1'] ?? 0);
        $player->setGameRank2($data['gameRank2'] ?? 0);
        $player->setGameRank3($data['gameRank3'] ?? 0);

        // 3 Badge Ranking
        $query = $this->em->createQuery("
            SELECT
                 p.id,
                 COUNT(pb.badge) as nbMasterBadge,
                 SUM(mb.value) as pointBadge
            FROM App\BoundedContext\VideoGamesRecords\Badge\Domain\Entity\MasterBadge mb
            JOIN mb.game g
            JOIN App\BoundedContext\VideoGamesRecords\Badge\Domain\Entity\PlayerBadge pb WITH pb.badge = mb
            JOIN pb.player p
            WHERE pb.player = :player
            AND g.status = :gameStatus
            AND pb.endedAt IS NULL
            AND g.isRank = 1
            GROUP BY p.id");
        $query->setParameter('player', $player);
        $query->setParameter('gameStatus', GameStatus::ACTIVE);

        /** @var array{nbMasterBadge: int|string, pointBadge: int|string|null}|null $row */
        $row = $query->getOneOrNullResult();
        $player->setNbMasterBadge((int) ($row['nbMasterBadge'] ?? 0));
        $player->setPointBadge((int) ($row['pointBadge'] ?? 0));

        // 4 nbChartWithPlatform
        $query = $this->em->createQuery("
            SELECT COUNT(pc) as nb
            FROM App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart pc
            JOIN pc.chart c
            JOIN c.group gr
            JOIN gr.game g
            WHERE pc.player = :player
            AND g.status = :gameStatus
            AND pc.platform IS NOT NULL");
        $query->setParameter('player', $player);
        $query->setParameter('gameStatus', GameStatus::ACTIVE);

        $nb = $query->getSingleScalarResult();
        $player->setNbChartWithPlatform((int) $nb);

        // 5 nbGameCompleted
        $player->setNbGameCompleted($this->playerGameRepository->countCompletedGames($player));

        $this->em->persist($player);
        $this->em->flush();

        if ($player->getCountry()) {
            $this->bus->dispatch(
                new UpdatePlayerCountryRank((int) $player->getCountry()->getId()),
                [
                    new DescriptionStamp(
                        sprintf('Update country-ranking for country [%d]', $player->getCountry()->getId())
                    )
                ]
            );
        }
    }
}
