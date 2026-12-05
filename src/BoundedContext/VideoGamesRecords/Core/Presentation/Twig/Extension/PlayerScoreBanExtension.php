<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Twig\Extension;

use App\BoundedContext\User\Domain\Entity\User;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerScoreBanEnum;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Exposes the score submission ban of the logged-in player, to display a site-wide banner.
 */
class PlayerScoreBanExtension extends AbstractExtension
{
    public function __construct(
        private readonly PlayerRepository $playerRepository,
        private readonly Security $security,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('current_player_score_ban', [$this, 'getCurrentPlayerScoreBan']),
        ];
    }

    public function getCurrentPlayerScoreBan(): ?PlayerScoreBanEnum
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return null;
        }

        return $this->playerRepository->getPlayerFromUser($user)?->getScoreBan();
    }
}
