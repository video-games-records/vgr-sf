<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame;

use App\BoundedContext\VideoGamesRecords\Core\Application\Service\PlayerScoreFormService;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Chart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Submits a mini-game time, only when it beats the player's current one: submitting resets the proof status.
 */
final readonly class MiniGameScoreService
{
    /** Minutes, seconds, hundredths: the only chart format mini-games use. */
    private const string TIME_MASK = '30~:|2~.|2~';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PlayerScoreFormService $playerScoreFormService,
    ) {
    }

    /**
     * @param int $time in hundredths of a second
     */
    public function submit(Player $player, int $chartId, int $time): MiniGameScoreResult
    {
        $chart = $this->entityManager->find(Chart::class, $chartId);
        $lib = $chart?->getLibs()->first();

        if (
            $chart === null
            || !$lib
            || count($chart->getLibs()) !== 1
            || $lib->getType()->getMask() !== self::TIME_MASK
            || $lib->getType()->getOrderBy() !== 'ASC'
        ) {
            throw new \LogicException(sprintf('Chart %d must have a single "%s" ascending time.', $chartId, self::TIME_MASK));
        }

        $values = [
            (string) intdiv($time, 6000),
            sprintf('%02d', intdiv($time, 100) % 60),
            sprintf('%02d', $time % 100),
        ];

        $current = $this->entityManager->getRepository(PlayerChart::class)->findOneBy(['player' => $player, 'chart' => $chart]);

        if ($current !== null) {
            if (!$current->getStatus()->isEditableByPlayer()) {
                return MiniGameScoreResult::LOCKED;
            }

            $currentLib = $current->getLibs()->first();
            // Stored as the digits put together (1:05.10 is 10510), which keeps the order of the times
            if ($currentLib && (int) $currentLib->getValue() <= (int) implode('', $values)) {
                return MiniGameScoreResult::KEPT;
            }
        }

        $this->playerScoreFormService->processSubmission($player, [
            $chartId => ['modified' => '1', 'libs' => [(int) $lib->getId() => ['values' => $values]]],
        ]);

        return MiniGameScoreResult::SAVED;
    }
}
