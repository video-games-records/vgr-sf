<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\DTO\Ranking;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;

final readonly class RankingZEntry
{
    public function __construct(
        public Player $player,
        public float $s1,
        public float $s2,
        public float $s3,
        public float $s4,
        public float $s5,
        public float $s6,
        public float $s7,
        public float $s8,
        public float $s9,
        public float $s10,
        public float $score,
    ) {
    }
}
