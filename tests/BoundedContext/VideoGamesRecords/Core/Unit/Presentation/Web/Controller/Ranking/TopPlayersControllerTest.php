<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Unit\Presentation\Web\Controller\Ranking;

use App\BoundedContext\VideoGamesRecords\Core\Application\DataProvider\Ranking\PlayerRankingProvider;
use App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\Ranking\TopPlayersController;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class TopPlayersControllerTest extends TestCase
{
    private PlayerRankingProvider&MockObject $provider;
    private RequestStack $requestStack;
    private TopPlayersController $controller;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(PlayerRankingProvider::class);
        $this->requestStack = new RequestStack();
        $this->pushRequest('en');

        $this->controller = new TopPlayersController($this->provider, new ArrayAdapter(), $this->requestStack);

        $twig = new Environment(new ArrayLoader([
            '@VideoGamesRecordsCore/ranking/_top_players_medals.html.twig' => '{{ players|length }} players',
        ]));
        $container = new Container();
        $container->set('twig', $twig);
        $this->controller->setContainer($container);
    }

    private function pushRequest(string $locale): void
    {
        $request = new Request();
        $request->setLocale($locale);
        $this->requestStack->push($request);
    }

    public function testWithoutTtlRendersEveryTime(): void
    {
        $this->provider->expects($this->exactly(2))->method('getRankingMedals')->willReturn([]);

        $this->controller->medals();
        $response = $this->controller->medals();

        $this->assertSame('0 players', $response->getContent());
    }

    public function testWithTtlRendersOnceAndServesTheCachedHtml(): void
    {
        $this->provider->expects($this->once())->method('getRankingMedals')->willReturn([]);

        $this->controller->medals(ttl: 3600);
        $response = $this->controller->medals(ttl: 3600);

        $this->assertSame('0 players', $response->getContent());
    }

    public function testCachesEachLocaleSeparately(): void
    {
        $this->provider->expects($this->exactly(2))->method('getRankingMedals')->willReturn([]);

        $this->controller->medals(ttl: 3600);
        $this->pushRequest('fr');
        $this->controller->medals(ttl: 3600);
    }

    public function testCachesEachTeamSeparately(): void
    {
        $this->provider->expects($this->exactly(2))->method('getRankingMedals')->willReturn([]);

        $this->controller->medals(teamId: 1, ttl: 3600);
        $this->controller->medals(teamId: 2, ttl: 3600);
    }

    public function testDoesNotSendHttpCacheHeaders(): void
    {
        $this->provider->expects($this->once())->method('getRankingMedals')->willReturn([]);

        $response = $this->controller->medals(ttl: 3600);

        $this->assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
        $this->assertFalse($response->headers->hasCacheControlDirective('public'));
    }
}
