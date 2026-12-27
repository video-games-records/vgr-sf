<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame;

final readonly class MiniGame
{
    /**
     * @param array<int, int> $charts chart id by level id
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $url,
        public array $charts,
    ) {
    }
}
