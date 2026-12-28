<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Web;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\GameStatus;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerChartRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\ChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GameFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GroupFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;

class LatestScoresTest extends AbstractWebFunctionalTestCase
{
    public function testLatestScores(): void
    {
        $this->client->request('GET', '/en/scores/latest');

        $this->assertResponseIsSuccessful();
    }

    public function testScoresOfNonActiveGamesAreHidden(): void
    {
        $this->createScore('Opened Game', GameStatus::ACTIVE);
        $this->createScore('Unopened Game', GameStatus::ADD_SCORE);
        $this->createScore('Closed Game', GameStatus::INACTIVE);

        $this->client->request('GET', '/en/scores/latest');

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Opened Game', $content);
        $this->assertStringNotContainsString('Unopened Game', $content);
        $this->assertStringNotContainsString('Closed Game', $content);

        // Home page block
        $repository = static::getContainer()->get(PlayerChartRepository::class);
        $this->assertInstanceOf(PlayerChartRepository::class, $repository);
        $names = array_map(
            static fn (PlayerChart $score): string => $score->getChart()->getGroup()->getGame()->getLibGameEn(),
            $repository->findLatest(50),
        );
        $this->assertContains('Opened Game', $names);
        $this->assertNotContains('Unopened Game', $names);
        $this->assertNotContains('Closed Game', $names);
    }

    private function createScore(string $gameName, GameStatus $status): void
    {
        $game = GameFactory::new()->withNames($gameName)->withStatus($status->value)->create();
        $group = GroupFactory::createOne(['game' => $game]);

        PlayerChartFactory::createOne([
            'player' => PlayerFactory::createOne(),
            'chart' => ChartFactory::createOne(['group' => $group]),
        ]);
    }
}
