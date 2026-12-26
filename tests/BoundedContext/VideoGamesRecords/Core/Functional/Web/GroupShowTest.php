<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Web;

use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Story\DefaultChartStory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Story\DefaultGameStory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Story\DefaultGroupStory;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DomCrawler\Crawler;

class GroupShowTest extends AbstractWebFunctionalTestCase
{
    public function testShowGroup(): void
    {
        $game = DefaultGameStory::mario();
        $group = DefaultGroupStory::marioMainGame();

        $url = sprintf(
            '/en/game/%d-%s/group/%d-%s',
            $game->getId(),
            $game->getSlug(),
            $group->getId(),
            $group->getSlug()
        );
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
    }

    public function testShowGroupNotFound(): void
    {
        $game = DefaultGameStory::mario();

        $url = sprintf('/en/game/%d-%s/group/99999-nonexistent-group', $game->getId(), $game->getSlug());
        $this->client->request('GET', $url);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testShowGroupWithWrongSlug(): void
    {
        $game = DefaultGameStory::mario();
        $group = DefaultGroupStory::marioMainGame();

        $url = sprintf(
            '/en/game/%d-%s/group/%d-wrong-slug',
            $game->getId(),
            $game->getSlug(),
            $group->getId()
        );
        $this->client->request('GET', $url);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testTopScoresListsEveryPlayerTiedForFirstPlace(): void
    {
        $tiedChart = DefaultChartStory::mario100Percent();
        foreach (['TiedZoe' => 1, 'TiedAda' => 1, 'RunnerUp' => 3] as $pseudo => $rank) {
            PlayerChartFactory::new()
                ->forPlayer(PlayerFactory::new()->withPseudo($pseudo)->create())
                ->forChart($tiedChart)
                ->withRank($rank)
                ->create();
        }

        $crawler = $this->requestMarioMainGame();

        $this->assertResponseIsSuccessful();
        $list = $crawler->filter('#top-players-' . $tiedChart->getId());
        $this->assertCount(1, $list);
        $this->assertSame(
            ['TiedAda', 'TiedZoe'],
            $list->filter('a')->each(static fn ($link) => trim($link->text()))
        );
        $this->assertSelectorTextContains(
            sprintf('[aria-controls="top-players-%d"]', $tiedChart->getId()),
            '2 players'
        );
    }

    public function testTopScoresShowsSingleFirstPlayerWithoutList(): void
    {
        $chart = DefaultChartStory::mario100Percent();
        PlayerChartFactory::new()
            ->forPlayer(PlayerFactory::new()->withPseudo('LonelyFirst')->create())
            ->forChart($chart)
            ->withRank(1)
            ->create();

        $crawler = $this->requestMarioMainGame();

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#top-scores-pane', 'LonelyFirst');
        $this->assertCount(0, $crawler->filter('#top-players-' . $chart->getId()));
    }

    private function requestMarioMainGame(): Crawler
    {
        $game = DefaultGameStory::mario();
        $group = DefaultGroupStory::marioMainGame();
        $url = sprintf(
            '/en/game/%d-%s/group/%d-%s',
            $game->getId(),
            $game->getSlug(),
            $group->getId(),
            $group->getSlug()
        );

        // The first request shares the test's kernel: forget the entities built by the factories
        /** @var ManagerRegistry $doctrine */
        $doctrine = self::getContainer()->get('doctrine');
        $doctrine->getManager()->clear();

        return $this->client->request('GET', $url);
    }
}
