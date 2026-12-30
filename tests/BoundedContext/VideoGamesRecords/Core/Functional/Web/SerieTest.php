<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Web;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Serie;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GameFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\SerieFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Story\DefaultSerieStory;

class SerieTest extends AbstractWebFunctionalTestCase
{
    public function testSerieIndex(): void
    {
        $this->client->request('GET', '/en/series');

        $this->assertResponseIsSuccessful();
    }

    public function testSerieShow(): void
    {
        $serie = DefaultSerieStory::mario();

        $url = sprintf('/en/serie/%d-%s', $serie->getId(), $serie->getSlug());
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
    }

    public function testSerieNotFound(): void
    {
        $this->client->request('GET', '/en/serie/99999-nonexistent-serie');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testInactiveSerieAsAnonymousReturns404(): void
    {
        $this->client->request('GET', $this->urlOf(SerieFactory::new()->inactive()->create()));

        $this->assertResponseStatusCodeSame(404);
    }

    public function testInactiveSerieAsAdminIsAccessibleWithBanner(): void
    {
        $serie = SerieFactory::new()->inactive()->create();
        $this->client->loginUser($this->getAdminUser(), 'user');

        $this->client->request('GET', $this->urlOf($serie));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-warning', 'administrator');
    }

    public function testUnpublishedGamesAreHiddenFromVisitors(): void
    {
        $serie = $this->createSerieWithUnpublishedGame();

        $this->client->request('GET', $this->urlOf($serie));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#games', 'Released Game');
        $this->assertSelectorTextNotContains('#games', 'Secret Game');
    }

    public function testUnpublishedGamesAreVisibleToAdmins(): void
    {
        $serie = $this->createSerieWithUnpublishedGame();
        $this->client->loginUser($this->getAdminUser(), 'user');

        $this->client->request('GET', $this->urlOf($serie));

        $this->assertSelectorTextContains('#games', 'Secret Game');
    }

    public function testGameOnlyLinksToAnActiveSerie(): void
    {
        foreach ([true, false] as $active) {
            $serie = $active ? SerieFactory::new()->active()->create() : SerieFactory::new()->inactive()->create();
            $game = GameFactory::new()->published()->create(['serie' => $serie]);

            $this->client->request('GET', sprintf('/en/game/%d-%s', $game->getId(), $game->getSlug()));

            $this->assertResponseIsSuccessful();
            $link = sprintf('a[href="%s"]', $this->urlOf($serie));
            $active ? $this->assertSelectorExists($link) : $this->assertSelectorNotExists($link);
        }
    }

    private function createSerieWithUnpublishedGame(): Serie
    {
        $serie = SerieFactory::new()->active()->create();
        GameFactory::new()->withNames('Released Game', 'Released Game')->published()->create(['serie' => $serie]);
        GameFactory::new()->withNames('Secret Game', 'Secret Game')->draft()->create(['serie' => $serie]);

        return $serie;
    }

    private function urlOf(Serie $serie): string
    {
        return sprintf('/en/serie/%d-%s', $serie->getId(), $serie->getSlug());
    }
}
