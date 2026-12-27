<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Mini-games allowed to submit scores, declared in the MINI_GAMES env var. A game that is not declared does not exist.
 */
final readonly class MiniGameRegistry
{
    /**
     * @param array<string, array{name: string, url: string, charts: array<int, int>}> $miniGames
     */
    public function __construct(
        #[Autowire('%env(json:MINI_GAMES)%')]
        private array $miniGames,
    ) {
    }

    public function find(string $id): ?MiniGame
    {
        $config = $this->miniGames[$id] ?? null;

        return $config === null ? null : new MiniGame($id, $config['name'], $config['url'], $config['charts']);
    }
}
