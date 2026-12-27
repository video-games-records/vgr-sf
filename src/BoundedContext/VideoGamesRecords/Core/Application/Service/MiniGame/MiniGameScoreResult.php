<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame;

enum MiniGameScoreResult: string
{
    case SAVED = 'saved';
    /** The player already has an equal or better time. */
    case KEPT = 'kept';
    /** The current score is under moderation. */
    case LOCKED = 'locked';
}
