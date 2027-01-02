<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Integration\Application\MessageHandler;

use App\BoundedContext\VideoGamesRecords\Badge\Domain\Entity\PlayerBadge;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerData;
use App\BoundedContext\VideoGamesRecords\Core\Application\MessageHandler\Player\UpdatePlayerDataHandler;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerGame;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\GameStatus;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GameFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

class UpdatePlayerDataHandlerTest extends KernelTestCase
{
    use Factories;

    public function testTotalsOnlyCountActiveGames(): void
    {
        $player = PlayerFactory::new()->create();
        $this->play($player, GameStatus::ACTIVE);
        $this->play($player, GameStatus::INACTIVE);

        $this->update($player);

        $this->assertSame(1, $player->getNbGame());
        $this->assertSame(10, $player->getNbChart());
        $this->assertSame(100, $player->getPointChart());
        $this->assertSame(1, $player->getGameRank1());
        $this->assertSame(1, $player->getNbMasterBadge());
        $this->assertSame(50, $player->getPointBadge());
    }

    public function testBadgeTotalsAreResetWhenTheOnlyBadgeBelongsToAnInactiveGame(): void
    {
        $player = PlayerFactory::new()->with(['nbMasterBadge' => 1, 'pointBadge' => 50])->create();
        $this->play($player, GameStatus::INACTIVE);

        $this->update($player);

        $this->assertSame(0, $player->getNbMasterBadge());
        $this->assertSame(0, $player->getPointBadge());
    }

    private function play(Player $player, GameStatus $status): void
    {
        $game = GameFactory::new()->withStatus($status->value)->create();
        $playerGame = (new PlayerGame())->setPlayer($player)->setGame($game)->setLastUpdate(new DateTime());
        $playerGame->setNbChart(10);
        $playerGame->setPointChart(100);
        $playerGame->setRankPointChart(1);
        $game->getBadge()->setValue(50);

        $playerBadge = new PlayerBadge();
        $playerBadge->setPlayer($player);
        $playerBadge->setBadge($game->getBadge());

        $em = $this->em();
        $em->persist($playerGame);
        $em->persist($playerBadge);
        $em->flush();
    }

    private function update(Player $player): void
    {
        $handler = static::getContainer()->get(UpdatePlayerDataHandler::class);
        $this->assertInstanceOf(UpdatePlayerDataHandler::class, $handler);
        $handler(new UpdatePlayerData((int) $player->getId()));
        $this->em()->refresh($player);
    }

    private function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }
}
