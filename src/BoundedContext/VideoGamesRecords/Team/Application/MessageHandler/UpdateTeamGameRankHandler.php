<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Team\Application\MessageHandler;

use App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\Team;
use App\SharedKernel\Domain\Exception\EntityNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game;
use App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\TeamGame;
use App\BoundedContext\VideoGamesRecords\Team\Application\Message\UpdateTeamData;
use App\BoundedContext\VideoGamesRecords\Team\Application\Message\UpdateTeamGameRank;
use App\BoundedContext\VideoGamesRecords\Team\Application\Message\UpdateTeamRank;
use App\BoundedContext\VideoGamesRecords\Team\Application\Message\UpdateTeamSerieRank;
use App\BoundedContext\VideoGamesRecords\Shared\Domain\Tools\RankingTools;
use Zenstruck\Messenger\Monitor\Stamp\DescriptionStamp;

#[AsMessageHandler]
readonly class UpdateTeamGameRankHandler
{
    private const int DELAY_SERIE_UPDATE = 3600000; // 1 heure

    public function __construct(
        private EntityManagerInterface $em,
        private MessageBusInterface $bus
    ) {
    }

    /**
     * @throws ORMException
     * @throws ExceptionInterface|EntityNotFoundException
     */
    public function __invoke(UpdateTeamGameRank $updateTeamGameRank): void
    {
        /** @var Game|null $game */
        $game = $this->em->getRepository('App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game')
        ->find($updateTeamGameRank->getGameId());

        if (null == $game) {
            throw new EntityNotFoundException('Game', $updateTeamGameRank->getGameId());
        }

        //----- delete
        $query = $this->em->createQuery(
            'DELETE App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\TeamGame tg WHERE tg.game = :game'
        );
        $query->setParameter('game', $game);
        $query->execute();

        //----- select ans save result in array
        $query = $this->em->createQuery("
            SELECT
                t.id,
                '' as rankPointChart,
                '' as rankMedal,
                SUM(tg.chartRank0) as chartRank0,
                SUM(tg.chartRank1) as chartRank1,
                SUM(tg.chartRank2) as chartRank2,
                SUM(tg.chartRank3) as chartRank3,
                SUM(tg.pointChart) as pointChart
            FROM App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\TeamGroup tg
            JOIN tg.group g
            JOIN tg.team t
            WHERE g.game = :game
            GROUP BY t.id
            ORDER BY pointChart DESC");


        $query->setParameter('game', $game);
        $result = $query->getResult();

        $list = [];
        foreach ($result as $row) {
            $list[] = $row;
        }

        $game->setNbTeam(count($list));

        //----- add some data
        $list = RankingTools::addRank($list, 'rankPointChart', ['pointChart'], true);
        // Must run before the medal sort: tied teams have to be contiguous
        $list = RankingTools::calculateGamePoints($list, ['rankPointChart', 'nbEqual'], 'pointGame', 'pointChart');
        $list = RankingTools::order(
            $list,
            [
            'chartRank0' => SORT_DESC,
            'chartRank1' => SORT_DESC,
            'chartRank2' => SORT_DESC,
            'chartRank3' => SORT_DESC
            ]
        );
        $list = RankingTools::addRank($list, 'rankMedal', ['chartRank0', 'chartRank1', 'chartRank2', 'chartRank3']);

        $normalizer = new ObjectNormalizer();
        $serializer = new Serializer([$normalizer]);

        foreach ($list as $row) {
            if (isset($row['id'])) {
                $teamGame = $serializer->denormalize(
                    $row,
                    'App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\TeamGame'
                );
                /** @var Team $team */
                $team =  $this->em->getReference(
                    'App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\Team',
                    $row['id']
                );
                $teamGame->setTeam($team);
                $teamGame->setGame($game);

                $this->em->persist($teamGame);
            }
        }

        // Stats
        $game->setNbTeam(count($list));

        $this->em->flush();

        if ($game->getSerie()) {
            $this->bus->dispatch(
                new UpdateTeamSerieRank((int) $game->getSerie()->getId()),
                [
                    new DelayStamp(self::DELAY_SERIE_UPDATE),
                    new DescriptionStamp(
                        sprintf('Update team-ranking for serie [%d]', $game->getSerie()->getId())
                    )
                ]
            );
        }

        /** @var TeamGame $teamGame */
        foreach ($game->getTeamGame() as $teamGame) {
            $this->bus->dispatch(new UpdateTeamData($teamGame->getTeam()->getId()));
        }

        $this->bus->dispatch(new UpdateTeamRank());

        // Update badges directly (was in TeamGameUpdatedSubscriber - now optimized)
        // Get first place teams from the ranking we just calculated
        $list = RankingTools::order($list, ['rankPointChart' => SORT_ASC]);
        $firstPlaceTeams = [];
        foreach ($list as $row) {
            if ($row['rankPointChart'] === 1) {
                $firstPlaceTeams[$row['id']] = 0;
            } else {
                break; // Rankings are ordered, so no more first places
            }
        }

        $this->em->getRepository('App\BoundedContext\VideoGamesRecords\Badge\Domain\Entity\TeamBadge')
            ->updateBadge($firstPlaceTeams, $game->getBadge(), $game);
    }
}
