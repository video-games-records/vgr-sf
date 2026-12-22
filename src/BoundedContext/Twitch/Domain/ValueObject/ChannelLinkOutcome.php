<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Domain\ValueObject;

/**
 * What linking a player's Twitch field to a channel did.
 */
enum ChannelLinkOutcome: string
{
    case Unchanged = 'unchanged';
    case Created = 'created';
    case Attached = 'attached';
    case Renamed = 'renamed';
    case Detached = 'detached';
    case Conflict = 'conflict';
    case Invalid = 'invalid';
}
