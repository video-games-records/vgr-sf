<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Application\Service;

use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Domain\Entity\Game;
use App\BoundedContext\Twitch\Domain\Entity\Stream;
use App\BoundedContext\Twitch\Infrastructure\Client\TwitchClient;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\ChannelRepository;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\GameRepository;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\StreamRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Records the streams currently live on the active followed Twitch channels.
 */
class StreamSynchronizer
{
    public function __construct(
        private readonly TwitchClient $twitchClient,
        private readonly ChannelRepository $channelRepository,
        private readonly GameRepository $gameRepository,
        private readonly StreamRepository $streamRepository,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array{live: int, created: int, updated: int, skipped: int}
     */
    public function synchronize(): array
    {
        $result = ['live' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0];

        $channels = [];
        foreach ($this->channelRepository->findActive() as $channel) {
            $channels[strtolower($channel->getUsername())] = $channel;
        }
        if ($channels === []) {
            return $result;
        }

        /** @var array<string, Game> $games games seen in this run, so that two streams of a new game share it */
        $games = [];
        $now = new DateTime();

        foreach ($this->twitchClient->getLiveStreams(array_keys($channels)) as $data) {
            $result['live']++;
            $channel = $channels[strtolower($this->string($data, 'user_login'))] ?? null;
            $gameId = trim($this->string($data, 'game_id'));
            $streamId = $this->string($data, 'id');

            // A stream without a category has no game: it is not recorded.
            if ($channel === null || $gameId === '' || $streamId === '') {
                $result['skipped']++;
                continue;
            }

            $game = $games[$gameId] ??= $this->findOrCreateGame($gameId, $this->string($data, 'game_name'));
            $game->setLastStreamAt($now);

            $viewerCount = (int) ($data['viewer_count'] ?? 0);
            $stream = $this->streamRepository->findOneBy(['externalId' => $streamId]);
            if ($stream !== null) {
                // Keep the peak audience; the game stays the one the stream started with.
                $stream->setViewerCount(max($stream->getViewerCount(), $viewerCount))
                    ->setLastSeenAt($now);
                $title = mb_substr($this->string($data, 'title'), 0, 255);
                if (trim($title) !== '') {
                    $stream->setTitle($title);
                }
                $result['updated']++;
                continue;
            }

            $stream = (new Stream())
                ->setChannel($channel)
                ->setGame($game)
                ->setExternalId($streamId)
                ->setTitle(mb_substr($this->string($data, 'title'), 0, 255))
                ->setType($this->string($data, 'type') ?: null)
                ->setStartedAt($this->date($data['started_at'] ?? null))
                ->setViewerCount($viewerCount)
                ->setLastSeenAt($now)
                ->setLanguage(mb_substr($this->string($data, 'language'), 0, 10))
                ->setTags($this->tags($data['tags'] ?? null));
            $this->em->persist($stream);
            $result['created']++;
        }

        $this->em->flush();

        return $result;
    }

    private function findOrCreateGame(string $externalId, string $name): Game
    {
        $game = $this->gameRepository->findOneBy(['externalId' => $externalId]);
        if ($game === null) {
            $game = (new Game())->setExternalId($externalId);
            $this->em->persist($game);
        }
        // Twitch may rename a category; an empty name never replaces a known one.
        if (trim($name) !== '') {
            $game->setName($name);
        } elseif ($game->getId() === null) {
            $game->setName($externalId);
        }

        return $game;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function string(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    private function date(mixed $value): ?DateTime
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $date = DateTime::createFromFormat(DateTime::ATOM, $value)
            ?: DateTime::createFromFormat('Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC'));

        return $date ?: null;
    }

    /**
     * @return list<string>
     */
    private function tags(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, 'is_string'));
    }
}
