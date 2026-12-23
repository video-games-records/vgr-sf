<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Functional\Web;

use App\BoundedContext\Twitch\Application\Service\LiveStreamList;
use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Domain\Entity\Game;
use App\BoundedContext\Twitch\Domain\Entity\Stream;
use App\Tests\SharedKernel\Functional\Web\AbstractWebTestCase;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The banner of the home page and the badge of the menu.
 */
class LiveIndicatorTest extends AbstractWebTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        $this->em->getConnection()->executeStatement('UPDATE pnt_channel SET is_active = 0');
        $this->clearCache();
    }

    protected function tearDown(): void
    {
        // The database is rolled back after each test, the cache is not.
        $this->clearCache();
        parent::tearDown();
    }

    public function testNothingIsShownWhenNobodyIsLive(): void
    {
        $crawler = $this->client->request('GET', '/en/');

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('[data-twitch-live-banner]'));
        $this->assertCount(0, $crawler->filter('[data-twitch-live-count]'));
    }

    public function testASingleStreamIsLinkedDirectly(): void
    {
        $this->live('solo', 5);

        $crawler = $this->client->request('GET', '/en/');

        $banner = $crawler->filter('[data-twitch-live-banner]');
        $this->assertCount(1, $banner);
        $this->assertStringContainsString('solo', $banner->text());
        $this->assertStringContainsString('Game solo', $banner->text());
        $this->assertCount(1, $banner->filter('a[href="/en/twitch/live?channel=solo"]'));
    }

    public function testSeveralStreamsShowTheThreeMostViewed(): void
    {
        foreach (['aaa' => 10, 'bbb' => 50, 'ccc' => 40, 'ddd' => 30, 'eee' => 20] as $login => $viewers) {
            $this->live($login, $viewers);
        }

        $crawler = $this->client->request('GET', '/fr/');

        $banner = $crawler->filter('[data-twitch-live-banner]');
        $this->assertStringContainsString('5 lives en cours', $banner->text());
        $this->assertStringContainsString('bbb, ccc, ddd +2', $banner->text());
        $this->assertStringNotContainsString('eee', $banner->text());
        $this->assertCount(1, $banner->filter('a[href="/fr/twitch/live"]'));
    }

    public function testTheMenuShowsTheCountOutsideTheHomePage(): void
    {
        $this->live('one', 5);
        $this->live('two', 6);

        $crawler = $this->client->request('GET', '/en/twitch/channels');

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('[data-twitch-live-banner]'));
        $badges = $crawler->filter('[data-twitch-live-count]');
        $this->assertCount(2, $badges, 'desktop and mobile menus');
        $this->assertStringContainsString('2', $badges->first()->text());
    }

    private function live(string $login, int $viewers): void
    {
        $id = substr(uniqid(), -8) . $login;
        $channel = (new Channel())->setName($login)->setUsername($login)->setIsActive(true);
        $game = (new Game())->setExternalId('g' . $id)->setName('Game ' . $login)->setLastStreamAt(new DateTime());
        $stream = (new Stream())->setChannel($channel)->setGame($game)->setExternalId('s' . $id)
            ->setTitle('Title')->setLanguage('en')->setViewerCount($viewers)
            ->setStartedAt(new DateTime('-1 hour'))->setLastSeenAt(new DateTime());
        $this->em->persist($channel);
        $this->em->persist($game);
        $this->em->persist($stream);
        $this->em->flush();
    }

    private function clearCache(): void
    {
        /** @var CacheInterface $cache */
        $cache = static::getContainer()->get(CacheInterface::class);
        $cache->delete(LiveStreamList::CACHE_KEY);
    }
}
