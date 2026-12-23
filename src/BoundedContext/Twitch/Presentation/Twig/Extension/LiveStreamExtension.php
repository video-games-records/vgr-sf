<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Presentation\Twig\Extension;

use App\BoundedContext\Twitch\Application\Service\LiveStreamList;
use Twig\Attribute\AsTwigFunction;

class LiveStreamExtension
{
    public function __construct(
        private readonly LiveStreamList $liveStreamList,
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
}
