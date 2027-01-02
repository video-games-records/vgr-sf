<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Infrastructure\ApiPlatform\Game;

use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\GameRepository;
use App\BoundedContext\VideoGamesRecords\Core\Application\Service\GameVisibilityChecker;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\BoundedContext\VideoGamesRecords\Core\Application\DTO\Group\GroupDTO;
use App\BoundedContext\VideoGamesRecords\Core\Application\Mapper\GroupMapper;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\GroupRepository;

/** @implements ProviderInterface<GroupDTO> */
class GameGroupDataProvider implements ProviderInterface
{
    public function __construct(
        private readonly GroupRepository $groupRepository,
        private readonly GroupMapper $groupMapper,
        private readonly GameRepository $gameRepository,
        private readonly GameVisibilityChecker $gameVisibilityChecker,
    ) {
    }

    /**
     * @return array<GroupDTO>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $id = $uriVariables['id'] ?? null;

        if ($id === null) {
            return [];
        }

        $gameId = (int) $id;
        $this->gameVisibilityChecker->denyUnlessVisible($this->gameRepository->find($gameId));

        $groups = $this->groupRepository->findByGameId($gameId);

        return array_map(
            fn ($group) => $this->groupMapper->toDTO($group),
            $groups
        );
    }
}
