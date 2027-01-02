<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Integration\Presentation\Admin;

use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerGameRank;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\GameStatus;
use App\BoundedContext\VideoGamesRecords\Core\Presentation\Admin\GameAdmin;
use App\BoundedContext\VideoGamesRecords\Team\Application\Message\UpdateTeamGameRank;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GameFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

class GameAdminTest extends KernelTestCase
{
    use Factories;

    /**
     * @param list<class-string> $expected
     */
    #[TestWith([GameStatus::INACTIVE, GameStatus::ACTIVE, [UpdatePlayerGameRank::class, UpdateTeamGameRank::class]])]
    #[TestWith([GameStatus::ACTIVE, GameStatus::INACTIVE, [UpdatePlayerGameRank::class, UpdateTeamGameRank::class]])]
    #[TestWith([GameStatus::ACTIVE, GameStatus::ACTIVE, []])]
    #[TestWith([GameStatus::ADD_SCORE, GameStatus::INACTIVE, []])]
    public function testChangingVisibilityRecomputesTheRankings(GameStatus $from, GameStatus $to, array $expected): void
    {
        $admin = static::getContainer()->get('sonata.admin.vgr.game');
        $this->assertInstanceOf(GameAdmin::class, $admin);

        $dispatched = [];
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (object $message) use (&$dispatched): Envelope {
            $dispatched[] = $message::class;

            return new Envelope($message);
        });
        $admin->setBus($bus);

        $game = GameFactory::new()->withStatus($from->value)->create();
        $game->setStatus($to);
        $admin->update($game);

        $this->assertSame($expected, $dispatched);
    }
}
