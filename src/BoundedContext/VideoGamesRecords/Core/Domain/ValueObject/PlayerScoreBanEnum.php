<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject;

/**
 * Reason why a player is not allowed to submit scores.
 * A player without ban (null) can submit scores.
 */
enum PlayerScoreBanEnum: string
{
    /** Set by staff from the admin, only lifted by staff */
    case MANUAL = 'manual';

    /** Set and lifted by the daily `vgr:player:update-score-ban` command (not enough proofs) */
    case AUTO = 'auto';

    public function getLabel(): string
    {
        return match ($this) {
            self::MANUAL => 'Manual',
            self::AUTO => 'Auto',
        };
    }
}
