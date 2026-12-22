<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Functional\Web;

use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Domain\Entity\Game;
use App\BoundedContext\Twitch\Domain\Entity\Stream;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use App\Tests\SharedKernel\Functional\Web\AbstractWebTestCase;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

class ChannelListTest extends AbstractWebTestCase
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
        // Only the channels of the test are listed.
        $this->em->getConnection()->executeStatement('UPDATE pnt_channel SET is_active = 0');
    }

    public function testListsActiveChannelsLiveFirst(): void
    {
        $this->stream($this->channel('aaold'), startedAt: '-2 days', lastSeen: '-2 days');
        $this->stream($this->channel('bblive'), startedAt: '-1 hour', lastSeen: 'now');
        $this->channel('ccnever');
        $this->stream($this->channel('ddoff', active: false), startedAt: '-1 hour', lastSeen: 'now');

        $crawler = $this->client->request('GET', '/en/twitch/channels');

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $live = strpos($content, $this->login('bblive'));
        $old = strpos($content, $this->login('aaold'));
        $never = strpos($content, $this->login('ccnever'));
        $this->assertNotFalse($live);
        $this->assertLessThan($old, $live);
        $this->assertLessThan($never, $old);
        $this->assertStringNotContainsString($this->login('ddoff'), $content);
        $this->assertCount(1, $crawler->filter('a[href="/en/twitch/live?channel=' . $this->login('bblive') . '"]'));
    }

    public function testFiltersPlayersAndCommunity(): void
    {
        $this->channel('player')->setPlayer(PlayerFactory::createOne());
        $this->channel('community')->setIsCommunity(true);
        $this->em->flush();

        $this->client->request('GET', '/en/twitch/channels?type=players');
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString($this->login('player'), $content);
        $this->assertStringNotContainsString($this->login('community'), $content);

        $this->client->request('GET', '/en/twitch/channels?type=community');
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringNotContainsString($this->login('player'), $content);
        $this->assertStringContainsString($this->login('community'), $content);

        $this->client->request('GET', '/en/twitch/channels?type=bogus');
        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString($this->login('player'), $content);
        $this->assertStringContainsString($this->login('community'), $content);
    }

    public function testLinksToThePlayerProfile(): void
    {
        $player = PlayerFactory::createOne();
        $this->channel('owned')->setPlayer($player);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/en/twitch/channels');

        $this->assertCount(1, $crawler->filter(sprintf('a[href="/en/player/%d-%s"]', $player->getId(), $player->getSlug())));
    }

    public function testPageOutOfRangeIsValid(): void
    {
        $this->channel('alone');

        $this->client->request('GET', '/en/twitch/channels?page=999');

        $this->assertResponseIsSuccessful();
    }

    public function testMalformedParametersGiveAValidPage(): void
    {
        $this->channel('robust');

        foreach (['page=abc', 'page=2x', 'page=99999999999999999999', 'type[]=x', 'page[]=1'] as $query) {
            $this->client->request('GET', '/en/twitch/channels?' . $query);
            $this->assertResponseIsSuccessful($query);
        }
    }

    public function testLastStreamLabelUsesTheLocalePunctuation(): void
    {
        $this->stream($this->channel('dated'), startedAt: '-1 day', lastSeen: '-1 day');

        $this->client->request('GET', '/en/twitch/channels');

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Last stream:', $content);
        $this->assertStringNotContainsString('Last stream :', $content);
    }

    public function testPageIsTranslated(): void
    {
        $this->channel('french');

        $this->client->request('GET', '/fr/twitch/channels');

        $this->assertResponseIsSuccessful();
        $this->assertDoesNotMatchRegularExpression('/\bchannels\.[a-z_.]+\b/', (string) $this->client->getResponse()->getContent());
    }

    private function channel(string $name, bool $active = true): Channel
    {
        $channel = (new Channel())->setName($name)->setUsername($this->login($name))->setIsActive($active);
        $this->em->persist($channel);
        $this->em->flush();

        return $channel;
    }

    private function stream(Channel $channel, string $startedAt, string $lastSeen): void
    {
        $id = $this->unique . ++$this->sequence;
        $game = (new Game())->setExternalId('g' . $id)->setName('Game ' . $id)
            ->setLastStreamAt(new DateTime());
        $stream = (new Stream())->setChannel($channel)->setGame($game)->setExternalId('s' . $id)
            ->setTitle('Title ' . $id)->setLanguage('en')
            ->setStartedAt(new DateTime($startedAt))->setLastSeenAt(new DateTime($lastSeen));
        $this->em->persist($game);
        $this->em->persist($stream);
        $this->em->flush();
    }

    private function login(string $name): string
    {
        return $name . $this->unique;
    }
}
