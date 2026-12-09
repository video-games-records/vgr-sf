<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Twig\Extension;

use App\BoundedContext\User\Domain\Entity\User;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerScoreBanEnum;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

/**
 * Exposes the score submission ban of the logged-in player, to display a site-wide banner.
 */
class PlayerScoreBanExtension
{
    public function __construct(
        private readonly PlayerRepository $playerRepository,
        private readonly Security $security,
    ) {
    }

    #[AsTwigFunction('current_player_score_ban')]
    public function getCurrentPlayerScoreBan(): ?PlayerScoreBanEnum
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return null;
        }

        return $this->playerRepository->getPlayerFromUser($user)?->getScoreBan();
    }
}
