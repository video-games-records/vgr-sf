<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Application\Service;

use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Domain\Entity\Stream;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\ChannelRepository;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\StreamRepository;

/**
 * The active channels for the public directory: live ones first, then by last stream.
 * Channels are few (tens), so sorting and paging happen in memory.
 */
class ChannelDirectory
{
    public const int PER_PAGE = 50;
    public const array TYPES = ['all', 'players', 'community'];

    public function __construct(
        private readonly ChannelRepository $channelRepository,
        private readonly StreamRepository $streamRepository,
    ) {
    }

    /**
     * @return array{items: list<array{channel: Channel, lastStream: ?Stream, live: bool}>, type: string, page: int, pages: int}
     */
    public function list(string $type, int $page): array
    {
        $type = in_array($type, self::TYPES, true) ? $type : 'all';

        $live = [];
        foreach ($this->streamRepository->findLive() as $stream) {
            $live[(int) $stream->getChannel()->getId()] = true;
        }
        $lastStreams = $this->streamRepository->findLastByChannel();

        $items = [];
        foreach ($this->channelRepository->findActive() as $channel) {
            if (
                ($type === 'players' && $channel->getPlayer() === null)
                || ($type === 'community' && !$channel->isCommunity())
            ) {
                continue;
            }
            $id = (int) $channel->getId();
            $items[] = ['channel' => $channel, 'lastStream' => $lastStreams[$id] ?? null, 'live' => isset($live[$id])];
        }

        usort($items, static fn(array $a, array $b) => [
            $b['live'],
            $b['lastStream']?->getStartedAt()?->getTimestamp() ?? PHP_INT_MIN,
            strtolower($a['channel']->getName()),
        ] <=> [
            $a['live'],
            $a['lastStream']?->getStartedAt()?->getTimestamp() ?? PHP_INT_MIN,
            strtolower($b['channel']->getName()),
        ]);

        $pages = max(1, (int) ceil(count($items) / self::PER_PAGE));
        $page = min(max(1, $page), $pages);

        return [
            'items' => array_slice($items, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'type' => $type,
            'page' => $page,
            'pages' => $pages,
        ];
    }
}
