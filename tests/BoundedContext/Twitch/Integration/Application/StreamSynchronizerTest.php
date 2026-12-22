<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Integration\Application;

use App\BoundedContext\Twitch\Application\Service\StreamSynchronizer;
use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Domain\Entity\Game;
use App\BoundedContext\Twitch\Domain\Entity\Stream;
use App\BoundedContext\Twitch\Infrastructure\Client\TwitchClient;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\ChannelRepository;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\GameRepository;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\StreamRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

class StreamSynchronizerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private string $unique;

    protected function setUp(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        $this->unique = substr(uniqid(), -8);
    }

    public function testRecordsTheLiveStreamsAndTheirGames(): void
    {
        $channel = $this->createChannel('Speedrunner');

        $result = $this->synchronize([
            $this->stream('s1', 'speedrunner', 'g1', 'Super Game', ['tags' => ['speedrun', 'Français']]),
        ]);

        $this->assertSame(['live' => 1, 'created' => 1, 'updated' => 0, 'skipped' => 0], $result);
        $stream = $this->findStream('s1');
        $this->assertNotNull($stream);
        $this->assertSame($channel->getId(), $stream->getChannel()->getId());
        $this->assertSame('Super Game', $stream->getGame()->getName());
        $this->assertSame('Title s1', $stream->getTitle());
        $this->assertSame('live', $stream->getType());
        $this->assertSame(42, $stream->getViewerCount());
        $this->assertSame('fr', $stream->getLanguage());
        $this->assertSame(['speedrun', 'Français'], $stream->getTags());
        $this->assertSame('2026-12-20 09:30:00', $stream->getStartedAt()?->format('Y-m-d H:i:s'));
    }

    public function testSkipsStreamsWithoutCategoryAndUnknownChannels(): void
    {
        $this->createChannel('known');

        $result = $this->synchronize([
            $this->stream('s1', 'known', '', ''),
            $this->stream('s2', 'stranger', 'g1', 'Super Game'),
        ]);

        $this->assertSame(['live' => 2, 'created' => 0, 'updated' => 0, 'skipped' => 2], $result);
        $this->assertNull($this->findStream('s1'));
        $this->assertNull($this->findStream('s2'));
        $this->assertNull($this->findGame(''));
    }

    public function testStampsTheLastSeenDateOfNewStreams(): void
    {
        $this->createChannel('fresh');

        $this->synchronize([$this->stream('s1', 'fresh', 'g1', 'Super Game')]);

        $lastSeenAt = $this->findStream('s1')?->getLastSeenAt();
        $this->assertNotNull($lastSeenAt);
        $this->assertGreaterThan(new DateTime('-1 minute'), $lastSeenAt);
    }

    public function testRefreshesTheTitleAndLastSeenDateOfAKnownStream(): void
    {
        $this->createChannel('known');
        $this->synchronize([$this->stream('s1', 'known', 'g1', 'Super Game')]);
        $stream = $this->findStream('s1');
        $this->assertNotNull($stream);
        $stream->setLastSeenAt(new DateTime('-1 hour'));
        $this->em->flush();
        $gameId = $stream->getGame()->getId();
        $this->em->clear();

        $this->synchronize([$this->stream('s1', 'known', 'g2', 'Other Game', ['title' => 'New title'])]);

        $stream = $this->findStream('s1');
        $this->assertNotNull($stream);
        $this->assertSame('New title', $stream->getTitle());
        $this->assertGreaterThan(new DateTime('-1 minute'), $stream->getLastSeenAt());
        $this->assertSame($gameId, $stream->getGame()->getId());
    }

    public function testIgnoresInactiveChannels(): void
    {
        $this->createChannel('active');
        $this->createChannel('banned')->setIsActive(false);
        $this->em->flush();

        $result = $this->synchronize([$this->stream('s1', 'banned', 'g1', 'Super Game')]);

        $this->assertSame(['live' => 1, 'created' => 0, 'updated' => 0, 'skipped' => 1], $result);
        $this->assertNull($this->findStream('s1'));
    }

    public function testKeepsThePeakAudienceOfAKnownStream(): void
    {
        $this->createChannel('known');
        $this->synchronize([$this->stream('s1', 'known', 'g1', 'Super Game', ['viewer_count' => 50])]);

        $this->synchronize([$this->stream('s1', 'known', 'g1', 'Super Game', ['viewer_count' => 80])]);
        $result = $this->synchronize([$this->stream('s1', 'known', 'g1', 'Super Game', ['viewer_count' => 30])]);

        $this->assertSame(['live' => 1, 'created' => 0, 'updated' => 1, 'skipped' => 0], $result);
        $this->assertSame(80, $this->findStream('s1')?->getViewerCount());
    }

    public function testTwoStreamsOfANewGameShareIt(): void
    {
        $this->createChannel('first');
        $this->createChannel('second');

        $this->synchronize([
            $this->stream('s1', 'first', 'g1', 'Super Game'),
            $this->stream('s2', 'second', 'g1', 'Super Game', ['tags' => null]),
        ]);

        $game = $this->findGame('g1');
        $this->assertNotNull($game);
        $this->assertSame($game->getId(), $this->findStream('s1')?->getGame()->getId());
        $this->assertSame($game->getId(), $this->findStream('s2')?->getGame()->getId());
        $this->assertSame([], $this->findStream('s2')?->getTags());
    }

    /**
     * @param list<array<string, mixed>> $streams
     * @return array{live: int, created: int, updated: int, skipped: int}
     */
    private function synchronize(array $streams): array
    {
        $httpClient = new MockHttpClient(static fn(string $method, string $url) => str_contains($url, 'oauth2/token')
            ? new JsonMockResponse(['access_token' => 'token'])
            : new JsonMockResponse(['data' => $streams]));
        $container = self::getContainer();
        /** @var ChannelRepository $channels */
        $channels = $container->get(ChannelRepository::class);
        /** @var GameRepository $games */
        $games = $container->get(GameRepository::class);
        /** @var StreamRepository $streamRepository */
        $streamRepository = $container->get(StreamRepository::class);

        $synchronizer = new StreamSynchronizer(
            new TwitchClient($httpClient, 'client-id', 'secret'),
            $channels,
            $games,
            $streamRepository,
            $this->em,
        );
        $result = $synchronizer->synchronize();
        $this->em->clear();

        return $result;
    }

    private function createChannel(string $login): Channel
    {
        $channel = (new Channel())->setName($login)->setUsername($this->login($login));
        $this->em->persist($channel);
        $this->em->flush();

        return $channel;
    }

    /**
     * Logins are made unique per test; Twitch returns them lowercased.
     */
    private function login(string $login): string
    {
        return $login . $this->unique;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function stream(string $id, string $login, string $gameId, string $gameName, array $overrides = []): array
    {
        return array_merge([
            'id' => $id === '' ? '' : $id . $this->unique,
            'user_login' => strtolower($this->login($login)),
            'game_id' => $gameId === '' ? '' : $gameId . $this->unique,
            'game_name' => $gameName,
            'type' => 'live',
            'title' => 'Title ' . $id,
            'viewer_count' => 42,
            'started_at' => '2026-12-20T09:30:00Z',
            'language' => 'fr',
            'tags' => [],
        ], $overrides);
    }

    private function findStream(string $id): ?Stream
    {
        return $this->em->getRepository(Stream::class)->findOneBy(['externalId' => $id . $this->unique]);
    }

    private function findGame(string $id): ?Game
    {
        return $this->em->getRepository(Game::class)->findOneBy(['externalId' => $id . $this->unique]);
    }
}
