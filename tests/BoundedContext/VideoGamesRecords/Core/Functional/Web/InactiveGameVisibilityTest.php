<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Web;

use App\BoundedContext\VideoGamesRecords\Badge\Domain\Entity\PlayerBadge;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Chart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerGame;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\GameStatus;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\ChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\ChartLibFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GameFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GroupFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Story\DefaultPlatformStory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A game that is not active must not appear anywhere on the public site.
 */
class InactiveGameVisibilityTest extends AbstractWebFunctionalTestCase
{
    private Player $player;
    private Game $hidden;
    private Chart $hiddenChart;
    private PlayerChart $hiddenScore;

    protected function setUp(): void
    {
        parent::setUp();

        $this->player = PlayerFactory::new()->create();
        $this->createPlayedGame('Released Game', GameStatus::ACTIVE);
        [$this->hidden, $this->hiddenChart, $this->hiddenScore] = $this->createPlayedGame('Secret Game', GameStatus::INACTIVE);

        // The first request shares the test's kernel: forget the entities built by the factories
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();
    }

    #[DataProvider('profileTabs')]
    public function testProfileHidesInactiveGame(string $tab): void
    {
        $this->client->request('GET', sprintf('/en/player/%d-%s/%s', $this->player->getId(), $this->player->getSlug(), $tab));

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Released Game', $content);
        $this->assertStringNotContainsString('Secret Game', $content);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function profileTabs(): iterable
    {
        yield 'badges' => ['badges'];
        yield 'games' => ['games'];
        yield 'last scores' => ['last-scores'];
    }

    public function testPlatformHidesInactiveGame(): void
    {
        $platform = DefaultPlatformStory::nintendoSwitch();
        $this->client->request('GET', sprintf('/en/platform/%d-%s', $platform->getId(), $platform->getSlug()));

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Released Game', $content);
        $this->assertStringNotContainsString('Secret Game', $content);
    }

    public function testPagesOfInactiveGameReturn404ForVisitors(): void
    {
        foreach ($this->hiddenUrls() as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseStatusCodeSame(404, $url);
        }
    }

    public function testPagesOfInactiveGameAreAccessibleToAdmins(): void
    {
        $this->client->loginUser($this->getAdminUser(), 'user');

        foreach ($this->hiddenUrls() as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
        }
    }

    public function testScoreFormOfInactiveGameReturns404ForPlayers(): void
    {
        $this->client->loginUser($this->getPlayerUser(), 'user');
        $group = $this->hiddenChart->getGroup();
        $gameUrl = sprintf('/en/game/%d-%s', $this->hidden->getId(), $this->hidden->getSlug());
        $groupUrl = sprintf('%s/group/%d-%s', $gameUrl, $group->getId(), $group->getSlug());
        $chartUrl = sprintf('%s/chart/%d-%s', $groupUrl, $this->hiddenChart->getId(), $this->hiddenChart->getSlug());

        foreach ([$gameUrl . '/scores', $groupUrl . '/scores', $chartUrl . '/score'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseStatusCodeSame(404, $url);
        }
    }

    public function testApiHidesInactiveGame(): void
    {
        $gameId = $this->hidden->getId();
        $groupId = $this->hiddenChart->getGroup()->getId();
        $chartId = $this->hiddenChart->getId();

        $urls = [
            "/api/games/$gameId",
            "/api/games/$gameId/groups",
            "/api/games/$gameId/player-ranking",
            "/api/groups/$groupId",
            "/api/groups/$groupId/charts",
            "/api/charts/$chartId",
            "/api/charts/$chartId/player-ranking",
        ];
        foreach ($urls as $url) {
            $this->client->request('GET', $url, server: ['HTTP_ACCEPT' => 'application/ld+json']);
            $this->assertResponseStatusCodeSame(404, $url);
            $this->assertStringContainsString('Game not found', (string) $this->client->getResponse()->getContent(), $url);
        }
    }

    /**
     * @return list<string>
     */
    private function hiddenUrls(): array
    {
        $group = $this->hiddenChart->getGroup();
        $gameUrl = sprintf('/en/game/%d-%s', $this->hidden->getId(), $this->hidden->getSlug());
        $groupUrl = sprintf('%s/group/%d-%s', $gameUrl, $group->getId(), $group->getSlug());
        $chartUrl = sprintf('%s/chart/%d-%s', $groupUrl, $this->hiddenChart->getId(), $this->hiddenChart->getSlug());

        return [$gameUrl, $gameUrl . '/videos', $groupUrl, $chartUrl, $chartUrl . '/score/' . $this->hiddenScore->getId()];
    }

    /**
     * @return array{Game, Chart, PlayerChart}
     */
    private function createPlayedGame(string $name, GameStatus $status): array
    {
        $game = GameFactory::new()->withNames($name)->withStatus($status->value)
            ->create(['platforms' => [DefaultPlatformStory::nintendoSwitch()]]);
        $group = GroupFactory::new()->forGame($game)->create();
        $chart = ChartFactory::new()->forGroup($group)->create();
        ChartLibFactory::new()->create(['chart' => $chart]);
        $score = PlayerChartFactory::new()->forPlayer($this->player)->forChart($chart)->withRank(1)->create();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);

        $playerGame = (new PlayerGame())->setPlayer($this->player)->setGame($game)->setLastUpdate(new DateTime());
        $em->persist($playerGame);

        $playerBadge = new PlayerBadge();
        $playerBadge->setPlayer($this->player);
        $playerBadge->setBadge($game->getBadge());
        $em->persist($playerBadge);
        $em->flush();

        return [$game, $chart, $score];
    }
}
