<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Infrastructure\ApiPlatform\Game;

use App\BoundedContext\VideoGamesRecords\Core\Application\Service\GameVisibilityChecker;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\BoundedContext\VideoGamesRecords\Core\Application\DTO\Game\GameDTO;
use App\BoundedContext\VideoGamesRecords\Core\Application\Mapper\GameMapper;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\GameRepository;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @implements ProviderInterface<GameDTO> */
class GameDataProvider implements ProviderInterface
{
    public function __construct(
        private readonly GameRepository $gameRepository,
        private readonly GameMapper $gameMapper,
        private readonly GameVisibilityChecker $gameVisibilityChecker,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?GameDTO
    {
        $id = $uriVariables['id'] ?? null;

        if ($id === null) {
            return null;
        }

        $game = $this->gameRepository->find((int) $id);

        if ($game === null) {
            throw new NotFoundHttpException('Game not found');
        }
        $this->gameVisibilityChecker->denyUnlessVisible($game);

        return $this->gameMapper->toDTO($game);
    }
}
