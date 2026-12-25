<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Team\Unit\Application\MessageHandler;

use App\BoundedContext\VideoGamesRecords\Badge\Domain\Entity\MasterBadge;
use App\BoundedContext\VideoGamesRecords\Badge\Domain\Entity\TeamBadge;
use App\BoundedContext\VideoGamesRecords\Badge\Infrastructure\Doctrine\Repository\TeamBadgeRepository;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game;
use App\BoundedContext\VideoGamesRecords\Team\Application\Message\UpdateTeamGameRank;
use App\BoundedContext\VideoGamesRecords\Team\Application\MessageHandler\UpdateTeamGameRankHandler;
use App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\Team;
use App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\TeamGame;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[AllowMockObjectsWithoutExpectations]
class UpdateTeamGameRankHandlerTest extends TestCase
{
    /**
     * Teams 2 and 3 are tied on points, but the medal order (1, 2, 4, 3) separates them.
     */
    public function testTiedTeamsSeparatedByMedalOrderGetCorrectPoints(): void
    {
        $game = new Game();
        $game->setId(1);
        $game->setBadge(new MasterBadge());

        $badgeRepository = $this->createMock(TeamBadgeRepository::class);
        $badgeRepository->expects($this->once())
            ->method('updateBadge')
            ->with([1 => 0], $game->getBadge(), $game);

        $teamGames = $this->handle($game, $badgeRepository, [
            $this->makeRow(1, 1000, 10),
            $this->makeRow(2, 500, 8),
            $this->makeRow(3, 500, 0),
            $this->makeRow(4, 100, 5),
        ]);

        $this->assertSame([1, 2, 4, 3], array_keys($teamGames));
        $this->assertSame(4, $game->getNbTeam());

        $this->assertSame(2, $teamGames[2]->getRankPointChart());
        $this->assertSame(2, $teamGames[3]->getRankPointChart());
        $this->assertSame(4, $teamGames[4]->getRankPointChart());

        $this->assertSame($teamGames[2]->getPointGame(), $teamGames[3]->getPointGame());
        $this->assertGreaterThan($teamGames[2]->getPointGame(), $teamGames[1]->getPointGame());
        $this->assertLessThan($teamGames[3]->getPointGame(), $teamGames[4]->getPointGame());
    }

    /**
     * @param array<array<string, int|string>> $rows
     * @return array<int, TeamGame> persisted entities indexed by team id
     */
    private function handle(Game $game, TeamBadgeRepository $badgeRepository, array $rows): array
    {
        $gameRepository = $this->createMock(EntityRepository::class);
        $gameRepository->method('find')->willReturn($game);

        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn($rows);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('createQuery')->willReturn($query);
        $em->method('getRepository')->willReturnCallback(
            static fn (string $class): EntityRepository => $class === TeamBadge::class
                ? $badgeRepository
                : $gameRepository
        );
        $em->method('getReference')->willReturnCallback(
            static fn (string $class, int $id): Team => (new Team())->setId($id)
        );

        $teamGames = [];
        $em->method('persist')->willReturnCallback(
            static function (TeamGame $teamGame) use (&$teamGames): void {
                $teamGames[(int) $teamGame->getTeam()->getId()] = $teamGame;
            }
        );

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(
            static fn (object $message): Envelope => new Envelope($message)
        );

        (new UpdateTeamGameRankHandler($em, $bus))(new UpdateTeamGameRank(1));

        return $teamGames;
    }

    /**
     * @return array<string, int|string>
     */
    private function makeRow(int $id, int $pointChart, int $chartRank0): array
    {
        return [
            'id' => $id,
            'rankPointChart' => '',
            'rankMedal' => '',
            'chartRank0' => $chartRank0,
            'chartRank1' => 0,
            'chartRank2' => 0,
            'chartRank3' => 0,
            'pointChart' => $pointChart,
        ];
    }
}
