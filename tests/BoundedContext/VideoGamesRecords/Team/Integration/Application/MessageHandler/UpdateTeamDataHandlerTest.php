<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Team\Integration\Application\MessageHandler;

use App\BoundedContext\VideoGamesRecords\Badge\Domain\Entity\TeamBadge;
use App\BoundedContext\VideoGamesRecords\Badge\Infrastructure\Doctrine\Repository\TeamBadgeRepository;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\GameStatus;
use App\BoundedContext\VideoGamesRecords\Team\Application\Message\UpdateTeamData;
use App\BoundedContext\VideoGamesRecords\Team\Application\MessageHandler\UpdateTeamDataHandler;
use App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\Team;
use App\BoundedContext\VideoGamesRecords\Team\Domain\Entity\TeamGame;
use App\BoundedContext\VideoGamesRecords\Team\Infrastructure\Doctrine\Repository\TeamGameRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GameFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

class UpdateTeamDataHandlerTest extends KernelTestCase
{
    use Factories;

    private EntityManagerInterface $em;
    private Team $team;

    protected function setUp(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;

        $this->team = new Team();
        $this->team->setLibTeam('Visibility Team');
        $this->team->setTag('VIS');
        $this->team->setLeader(PlayerFactory::new()->create());
        $em->persist($this->team);
        $em->flush();
    }

    public function testOnlyActiveGamesAreListedAndCounted(): void
    {
        $this->play(GameStatus::ACTIVE);
        $this->play(GameStatus::INACTIVE);

        $this->update();

        $this->assertSame(1, $this->team->getNbGame());
        $this->assertSame(100, $this->team->getPointChart());
        $this->assertSame(1, $this->team->getGameRank1());
        $this->assertSame(1, $this->team->getNbMasterBadge());
        $this->assertSame(50, $this->team->getPointBadge());

        $badges = static::getContainer()->get(TeamBadgeRepository::class);
        $this->assertInstanceOf(TeamBadgeRepository::class, $badges);
        $this->assertCount(1, $badges->getMasterBadgesDataForTeam($this->team));
        $this->assertCount(1, $badges->getMasterBadgesForManagement($this->team));

        $games = static::getContainer()->get(TeamGameRepository::class);
        $this->assertInstanceOf(TeamGameRepository::class, $games);
        $this->assertCount(1, $games->findByTeamSorted($this->team));
    }

    public function testTotalsAreResetWhenTheOnlyGameIsInactive(): void
    {
        $this->team->setNbGame(1);
        $this->team->setNbMasterBadge(1);
        $this->team->setPointBadge(50);
        $this->play(GameStatus::INACTIVE);

        $this->update();

        $this->assertSame(0, $this->team->getNbGame());
        $this->assertSame(0, $this->team->getNbMasterBadge());
        $this->assertSame(0, $this->team->getPointBadge());
    }

    private function play(GameStatus $status): void
    {
        $game = GameFactory::new()->withStatus($status->value)->create();
        $game->getBadge()->setValue(50);

        $teamGame = new TeamGame();
        $teamGame->setTeam($this->team);
        $teamGame->setGame($game);
        $teamGame->setPointChart(100);
        $teamGame->setRankPointChart(1);

        $teamBadge = new TeamBadge();
        $teamBadge->setTeam($this->team);
        $teamBadge->setBadge($game->getBadge());

        $this->em->persist($teamGame);
        $this->em->persist($teamBadge);
        $this->em->flush();
    }

    private function update(): void
    {
        $handler = static::getContainer()->get(UpdateTeamDataHandler::class);
        $this->assertInstanceOf(UpdateTeamDataHandler::class, $handler);
        $handler(new UpdateTeamData((int) $this->team->getId()));
        $this->em->refresh($this->team);
    }
}
