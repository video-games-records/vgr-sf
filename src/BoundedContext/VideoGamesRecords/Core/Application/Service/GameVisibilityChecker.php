<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Service;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * A game that is not active has no public page: only admins can open it, as a preview.
 */
readonly class GameVisibilityChecker
{
    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    public function isVisible(Game $game): bool
    {
        return $game->getStatus()->isActive() || $this->authorizationChecker->isGranted('ROLE_ADMIN');
    }

    /**
     * @throws NotFoundHttpException same answer for a hidden game and a missing one
     */
    public function denyUnlessVisible(?Game $game): void
    {
        if ($game === null || !$this->isVisible($game)) {
            throw new NotFoundHttpException('Game not found');
        }
    }
}
