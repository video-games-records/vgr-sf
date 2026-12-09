<?php

declare(strict_types=1);

namespace App\SharedKernel\Presentation\Twig\Extension;

use App\BoundedContext\VideoGamesRecords\Shared\Domain\Tools\ScoreTools;
use Twig\Attribute\AsTwigFilter;

class ScoreExtension
{
    #[AsTwigFilter('format_score')]
    public function formatScore(string|int|null $value, string $mask): string
    {
        return ScoreTools::formatScore($value, $mask);
    }
}
