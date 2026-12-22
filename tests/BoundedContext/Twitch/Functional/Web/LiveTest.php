<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Functional\Web;

use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Domain\Entity\Game;
use App\BoundedContext\Twitch\Domain\Entity\Stream;
use App\Tests\SharedKernel\Functional\Web\AbstractWebTestCase;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

class LiveTest extends AbstractWebTestCase
{
    private EntityManagerInterface $em;
    private string $unique;
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        $this->unique = substr(uniqid(), -8);
    }

    public function testShowsTheLiveStreamsMostViewedFirst(): void
    {
        $this->live($this->channel('small'), viewers: 10);
        $this->live($this->channel('big'), viewers: 50000);

        $crawler = $this->client->request('GET', '/en/twitch/live');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('channel=' . $this->login('big'), (string) $crawler->filter('iframe')->attr('src'));
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertLessThan(
            strpos($content, 'live_user_' . $this->login('small')),
            strpos($content, 'live_user_' . $this->login('big'))
        );
    }

    public function testHidesOldStreamsAndInactiveChannels(): void
    {
        $this->live($this->channel('old'), lastSeen: '-30 minutes');
        $this->live($this->channel('banned', active: false));

        $this->client->request('GET', '/en/twitch/live');

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringNotContainsString($this->login('old'), $content);
        $this->assertStringNotContainsString($this->login('banned'), $content);
    }

    public function testShowsAChannelOnceWhenItRestarted(): void
    {
        $channel = $this->channel('restart');
        $this->live($channel, startedAt: '-2 hours');
        $this->live($channel, startedAt: '-5 minutes');

        $this->client->request('GET', '/en/twitch/live');

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertSame(1, substr_count($content, 'live_user_' . $this->login('restart') . '-'));
    }

    public function testPreselectsTheRequestedChannel(): void
    {
        $this->live($this->channel('chosen'), viewers: 1);
        $this->live($this->channel('top'), viewers: 99999);

        $crawler = $this->client->request('GET', '/en/twitch/live?channel=' . $this->login('chosen'));
        $this->assertStringContainsString('channel=' . $this->login('chosen'), (string) $crawler->filter('iframe')->attr('src'));

        foreach (['unknown' . $this->unique, '<script>alert(1)</script>'] as $requested) {
            $crawler = $this->client->request('GET', '/en/twitch/live?channel=' . rawurlencode($requested));
            $this->assertResponseIsSuccessful();
            $this->assertStringNotContainsString('<script>alert(1)', (string) $this->client->getResponse()->getContent());
            $this->assertStringNotContainsString('channel=' . $this->login('chosen'), (string) $crawler->filter('iframe')->attr('src'));
        }
    }

    public function testLinksToTheTwitchChannelOfTheSelectedStream(): void
    {
        $this->live($this->channel('chosen'), viewers: 1);
        $this->live($this->channel('top'), viewers: 99999);

        $crawler = $this->client->request('GET', '/en/twitch/live?channel=' . $this->login('chosen'));

        $link = $crawler->filter('a[data-twitch-player-target="channel"]');
        $this->assertCount(1, $link);
        $this->assertSame('https://www.twitch.tv/' . $this->login('chosen'), $link->attr('href'));
    }

    public function testMalformedChannelParameterGivesAValidPage(): void
    {
        $this->live($this->channel('robust'));

        $this->client->request('GET', '/en/twitch/live?channel[]=x');

        $this->assertResponseIsSuccessful();
    }

    public function testShowsAMessageWhenNobodyIsLive(): void
    {
        $this->em->getConnection()->executeStatement('UPDATE pnt_channel SET is_active = 0');

        $crawler = $this->client->request('GET', '/en/twitch/live');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('.alert-info'));
        $this->assertCount(1, $crawler->filter('.alert-info a[href="/en/twitch/channels"]'));
        $this->assertCount(0, $crawler->filter('iframe'));
    }

    public function testPageIsTranslated(): void
    {
        $this->live($this->channel('french'));

        $this->client->request('GET', '/fr/twitch/live');

        $this->assertResponseIsSuccessful();
        $this->assertDoesNotMatchRegularExpression('/\blive\.[a-z_]+\b/', (string) $this->client->getResponse()->getContent());
    }

    private function channel(string $name, bool $active = true): Channel
    {
        $channel = (new Channel())->setName($name)->setUsername($this->login($name))->setIsActive($active);
        $this->em->persist($channel);

        return $channel;
    }

    private function live(
        Channel $channel,
        int $viewers = 100,
        string $lastSeen = 'now',
        string $startedAt = '-1 hour',
    ): Stream {
        $id = $this->unique . ++$this->sequence;
        $game = (new Game())->setExternalId('g' . $id)->setName('Game ' . $id)
            ->setLastStreamAt(new DateTime());
        $stream = (new Stream())->setChannel($channel)->setGame($game)->setExternalId('s' . $id)
            ->setTitle('Title ' . $id)->setLanguage('en')->setViewerCount($viewers)
            ->setStartedAt(new DateTime($startedAt))->setLastSeenAt(new DateTime($lastSeen));
        $this->em->persist($game);
        $this->em->persist($stream);
        $this->em->flush();

        return $stream;
    }

    private function login(string $name): string
    {
        return $name . $this->unique;
    }
}
