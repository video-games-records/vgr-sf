<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Factory;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerConsole;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<PlayerConsole>
 */
final class PlayerConsoleFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return PlayerConsole::class;
    }

    /**
     * @see https://symfony.com/bundles/ZenstruckFoundryBundle/current/index.html#factories-as-services
     */
    protected function defaults(): array|callable
    {
        return [
            'player' => PlayerFactory::new(),
            'platform' => PlatformFactory::new()->active(),
            'position' => 1,
            'comment' => null,
            'picture' => null,
        ];
    }
}
