<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Presentation\Twig\Extension;

use App\BoundedContext\Twitch\Application\Service\LiveStreamList;
use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\ChannelRepository;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use Twig\Attribute\AsTwigFunction;

class LiveStreamExtension
{
    public function __construct(
        private readonly LiveStreamList $liveStreamList,
        private readonly ChannelRepository $channelRepository,
    ) {
    }

    /**
     * @return list<array{login: string, name: string, game: string, viewers: int}>
     */
    #[AsTwigFunction('twitch_live_streams')]
    public function getLiveStreams(): array
    {
        return $this->liveStreamList->get();
    }

    /**
     * The channel of the player, unless the admin deactivated it.
     */
    #[AsTwigFunction('twitch_player_channel')]
    public function getPlayerChannel(Player $player): ?Channel
    {
        $channel = $this->channelRepository->findOneByPlayer($player);

        return $channel?->isActive() === true ? $channel : null;
    }

    #[AsTwigFunction('twitch_is_live')]
    public function isLive(Channel $channel): bool
    {
        return in_array($channel->getUsername(), array_column($this->liveStreamList->get(), 'login'), true);
    }
}
