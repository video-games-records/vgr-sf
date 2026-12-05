<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player;

/**
 * Deletes all scores of a player, one batch per message (the handler re-dispatches itself
 * with batch + 1 until no score is left).
 */
readonly class DeletePlayerScores
{
    public function __construct(
        private int $playerId,
        private int $batch = 1,
    ) {
    }

    public function getPlayerId(): int
    {
        return $this->playerId;
    }

    public function getBatch(): int
    {
        return $this->batch;
    }

    public function getUniqueIdentifier(): string
    {
        // The batch number is part of the key: the next batch is dispatched while the current
        // one is still being consumed (its uniqueness key is not released yet).
        return 'DeletePlayerScores' . $this->playerId . '_' . $this->batch;
    }
}
