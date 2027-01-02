<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Integration\Application\MessageHandler;

use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Game\UpdateGameRanking;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerChartRank;
use App\BoundedContext\VideoGamesRecords\Core\Application\MessageHandler\Game\UpdateGameRankingHandler;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\ChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GameFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GroupFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

class UpdateGameRankingHandlerTest extends KernelTestCase
{
    use Factories;

    public function testDispatchesOneMessagePerChartOfTheGame(): void
    {
        self::bootKernel();

        $game = GameFactory::createOne();
        $group1 = GroupFactory::createOne(['game' => $game]);
        $group2 = GroupFactory::createOne(['game' => $game]);
        $expected = [
            (int) ChartFactory::createOne(['group' => $group1])->getId(),
            (int) ChartFactory::createOne(['group' => $group1])->getId(),
            (int) ChartFactory::createOne(['group' => $group2])->getId(),
        ];
        ChartFactory::createOne(); // chart of another game

        $this->assertSame($expected, $this->handle((int) $game->getId()));
    }

    public function testDispatchesNothingForAGameWithoutChart(): void
    {
        self::bootKernel();

        $this->assertSame([], $this->handle((int) GameFactory::createOne()->getId()));
    }

    /**
     * @return list<int> ids of the charts whose ranking update was dispatched
     */
    private function handle(int $gameId): array
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);

        $chartIds = [];
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(
            function (object $message) use (&$chartIds): Envelope {
                $this->assertInstanceOf(UpdatePlayerChartRank::class, $message);
                $chartIds[] = $message->getChartId();

                return new Envelope($message);
            }
        );

        (new UpdateGameRankingHandler($em, $bus))(new UpdateGameRanking($gameId));

        return $chartIds;
    }
}
