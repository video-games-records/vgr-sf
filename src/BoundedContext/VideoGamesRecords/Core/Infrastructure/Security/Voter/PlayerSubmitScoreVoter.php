<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Security\Voter;

use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\DataTransformer\UserToPlayerTransformer;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants score/video submission to the current user's player unless it is banned
 * (Player::$scoreBan). Evaluated on every request, so a ban applies immediately,
 * even to an active session or a not-yet-expired JWT.
 *
 * @extends Voter<string, mixed>
 */
class PlayerSubmitScoreVoter extends Voter
{
    public const string SUBMIT_SCORE = 'PLAYER_SUBMIT_SCORE';

    public function __construct(
        private readonly UserToPlayerTransformer $userToPlayerTransformer,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::SUBMIT_SCORE;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $player = $this->userToPlayerTransformer->transform($token->getUser());

        return $player !== null && $player->canSubmitScores();
    }
}
