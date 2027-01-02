<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Message\Game;

/**
 * Recomputes the player ranking of every chart of a game (one UpdatePlayerChartRank per chart).
 */
readonly class UpdateGameRanking
{
    public function __construct(
        private int $gameId,
    ) {
    }

    public function getGameId(): int
    {
        return $this->gameId;
    }

    public function getUniqueIdentifier(): string
    {
        return 'UpdateGameRanking' . $this->gameId;
    }
}
