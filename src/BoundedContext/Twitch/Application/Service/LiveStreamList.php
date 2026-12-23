<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Application\Service;

use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\StreamRepository;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * The streams live now, most viewed first, as light cached data: the menu of every page reads it.
 */
class LiveStreamList
{
    public const string CACHE_KEY = 'twitch_live_streams';
    private const int TTL_SECONDS = 60;

    public function __construct(
        private readonly StreamRepository $streamRepository,
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @return list<array{login: string, name: string, game: string, viewers: int}>
     */
    public function get(): array
    {
        return $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): array {
            $item->expiresAfter(self::TTL_SECONDS);

            $live = [];
            foreach ($this->streamRepository->findLive() as $stream) {
                $live[] = [
                    'login' => $stream->getChannel()->getUsername(),
                    'name' => $stream->getChannel()->getName(),
                    'game' => $stream->getGame()->getName(),
                    'viewers' => $stream->getViewerCount(),
                ];
            }

            return $live;
        });
    }
}
