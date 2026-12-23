<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Functional\Web;

use App\BoundedContext\Twitch\Application\Service\LiveStreamList;
use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Domain\Entity\Game;
use App\BoundedContext\Twitch\Domain\Entity\Stream;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\Tests\SharedKernel\Functional\Web\AbstractWebTestCase;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The Twitch channel in the header of the player profile.
 */
class PlayerProfileChannelTest extends AbstractWebTestCase
{
    private EntityManagerInterface $em;
    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        $this->em->getConnection()->executeStatement('UPDATE pnt_channel SET player_id = NULL, is_active = 0');
        $player = $this->em->getRepository(Player::class)->findOneBy([]);
        $this->assertNotNull($player);
        $this->player = $player;
        $this->clearCache();
    }

    protected function tearDown(): void
    {
        // The database is rolled back after each test, the cache is not.
        $this->clearCache();
        parent::tearDown();
    }

    public function testNothingIsShownWithoutAChannel(): void
    {
        $this->assertCount(0, $this->profile()->filter('[data-twitch-channel]'));
    }

    public function testNothingIsShownForAnInactiveChannel(): void
    {
        $this->channel(active: false);

        $this->assertCount(0, $this->profile()->filter('[data-twitch-channel]'));
    }

    public function testLinksToTheChannelWhenOffline(): void
    {
        $this->channel();

        $header = $this->profile()->filter('[data-twitch-channel]');

        $this->assertCount(1, $header->filter('a[href="https://www.twitch.tv/profilechan"]'));
        $this->assertCount(0, $header->filter('a[href*="/twitch/live"]'));
    }

    public function testLinksToTheLiveStreamWhenLive(): void
    {
        $channel = $this->channel();
        $game = (new Game())->setExternalId('gprofile')->setName('Game')->setLastStreamAt(new DateTime());
        $stream = (new Stream())->setChannel($channel)->setGame($game)->setExternalId('sprofile')
            ->setTitle('Title')->setLanguage('en')->setViewerCount(5)
            ->setStartedAt(new DateTime('-1 hour'))->setLastSeenAt(new DateTime());
        $this->em->persist($game);
        $this->em->persist($stream);
        $this->em->flush();

        $header = $this->profile()->filter('[data-twitch-channel]');

        $this->assertCount(1, $header->filter('a[href="https://www.twitch.tv/profilechan"]'));
        $this->assertCount(1, $header->filter('a[href="/en/twitch/live?channel=profilechan"]'));
    }

    private function profile(): Crawler
    {
        $crawler = $this->client->request(
            'GET',
            sprintf('/en/player/%d-%s', $this->player->getId(), $this->player->getSlug())
        );
        $this->assertResponseIsSuccessful();

        return $crawler;
    }

    private function channel(bool $active = true): Channel
    {
        $channel = (new Channel())->setName('ProfileChan')->setUsername('profilechan')
            ->setIsActive($active)->setPlayer($this->player);
        $this->em->persist($channel);
        $this->em->flush();

        return $channel;
    }

    private function clearCache(): void
    {
        /** @var CacheInterface $cache */
        $cache = static::getContainer()->get(CacheInterface::class);
        $cache->delete(LiveStreamList::CACHE_KEY);
    }
}
