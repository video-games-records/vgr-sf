<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Web;

use App\BoundedContext\VideoGamesRecords\Badge\Domain\ValueObject\BadgeType;
use App\BoundedContext\VideoGamesRecords\Badge\Infrastructure\Doctrine\Repository\PlayerBadgeRepository;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\Tests\BoundedContext\VideoGamesRecords\Badge\Factory\BadgeFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlatformFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerConsoleFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Story\DefaultPlayerStory;

class PlayerProfileTest extends AbstractWebFunctionalTestCase
{
    public function testPlayerProfileOverview(): void
    {
        DefaultPlayerStory::load();
        $player = DefaultPlayerStory::topPlayer();

        $url = sprintf('/en/player/%d-%s', $player->getId(), $player->getSlug());
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
    }

    public function testPlayerProfileGames(): void
    {
        DefaultPlayerStory::load();
        $player = DefaultPlayerStory::topPlayer();

        $url = sprintf('/en/player/%d-%s/games', $player->getId(), $player->getSlug());
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
    }

    public function testPlayerProfileBadges(): void
    {
        DefaultPlayerStory::load();
        $player = DefaultPlayerStory::topPlayer();

        $url = sprintf('/en/player/%d-%s/badges', $player->getId(), $player->getSlug());
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
    }

    public function testBadgesTabShowsSpecialBadges(): void
    {
        $player = PlayerFactory::createOne();
        BadgeFactory::new()->withType(BadgeType::VGR_SPECIAL_CUP)->withPicture('cup2014.gif')->withValue(2014)->create();
        $repository = static::getContainer()->get(PlayerBadgeRepository::class);
        $this->assertInstanceOf(PlayerBadgeRepository::class, $repository);
        $repository->assignSimpleBadges($player, BadgeType::VGR_SPECIAL_CUP, 2014);

        $this->client->request('GET', sprintf('/en/player/%d-%s/badges', $player->getId(), $player->getSlug()));

        $this->assertResponseIsSuccessful();
        $this->assertAnySelectorTextContains('h5.card-title', 'Special Badges');
        $this->assertSelectorExists('img[src$="/badge/VgrSpecialCup/cup2014.gif"]');
    }

    public function testPlayerProfileNotFound(): void
    {
        $this->client->request('GET', '/en/player/99999-nonexistent-player');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testConsolesTabShowsConsolesInOrder(): void
    {
        $player = PlayerFactory::createOne();
        PlayerConsoleFactory::createOne([
            'player' => $player,
            'platform' => PlatformFactory::new()->active()->withName('Second Console'),
            'position' => 2,
        ]);
        PlayerConsoleFactory::createOne([
            'player' => $player,
            'platform' => PlatformFactory::new()->active()->withName('First Console'),
            'position' => 1,
            'comment' => 'Bought in 1998',
            'picture' => 'photo.png',
        ]);

        $this->openConsolesTab($player);

        $names = $this->client->getCrawler()->filter('.card-title')->each(
            static fn ($node): string => trim($node->text())
        );
        $this->assertSame(['First Console', 'Second Console'], $names);
        $this->assertSelectorTextContains('.nav-tabs .active', 'Consoles');
        $this->assertAnySelectorTextContains('.card-text', 'Bought in 1998');
        $this->assertSelectorExists('a[href$="/player-console/' . $player->getId() . '/photo.png"] img');
    }

    public function testConsolesTabKeepsInactivePlatforms(): void
    {
        $player = PlayerFactory::createOne();
        PlayerConsoleFactory::createOne([
            'player' => $player,
            'platform' => PlatformFactory::new()->inactive()->withName('Old Console'),
        ]);

        $this->openConsolesTab($player);

        $this->assertSelectorTextContains('.card-title', 'Old Console');
    }

    public function testConsolesTabEscapesTheComment(): void
    {
        $player = PlayerFactory::createOne();
        PlayerConsoleFactory::createOne(['player' => $player, 'comment' => '<script>alert(1)</script>']);

        $this->openConsolesTab($player);

        $html = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function testConsolesTabEmpty(): void
    {
        $this->openConsolesTab(PlayerFactory::createOne());

        $this->assertAnySelectorTextContains('p', 'This player has not added any console yet.');
    }

    private function openConsolesTab(Player $player): void
    {
        $url = sprintf('/en/player/%d-%s/consoles', $player->getId(), $player->getSlug());
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
    }
}
