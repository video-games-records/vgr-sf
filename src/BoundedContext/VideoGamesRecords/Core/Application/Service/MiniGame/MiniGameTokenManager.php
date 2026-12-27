<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame;

use App\BoundedContext\User\Domain\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Signs what a mini-game holds on behalf of a player. These tokens are not JWTs on purpose: they are only
 * accepted by the mini-game endpoints and give no access to the rest of the API.
 *
 * The signature covers the password hash, so changing the password disconnects every mini-game.
 */
final readonly class MiniGameTokenManager
{
    private const string CODE = 'code';
    private const string ACCESS = 'access';
    private const int CODE_TTL = 60;
    private const int ACCESS_TTL = 7776000; // 90 days

    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire('%kernel.secret%')]
        private string $secret,
    ) {
    }

    /**
     * Short-lived code, useless without the verifier whose SHA-256 is $challenge (PKCE).
     */
    public function createCode(User $user, MiniGame $game, string $challenge): string
    {
        return $this->sign($user, self::CODE, $game, self::CODE_TTL, $challenge);
    }

    public function createAccessToken(User $user, MiniGame $game): string
    {
        return $this->sign($user, self::ACCESS, $game, self::ACCESS_TTL);
    }

    public function getUserFromCode(string $code, MiniGame $game, string $verifier): ?User
    {
        return $this->verify($code, self::CODE, $game, self::challenge($verifier));
    }

    public function getUserFromAccessToken(string $token, MiniGame $game): ?User
    {
        return $this->verify($token, self::ACCESS, $game);
    }

    public static function challenge(string $verifier): string
    {
        return self::encode(hash('sha256', $verifier, true));
    }

    private function sign(User $user, string $type, MiniGame $game, int $ttl, string $challenge = ''): string
    {
        $payload = self::encode(implode('|', [$type, $game->id, (string) $user->getId(), (string) (time() + $ttl), $challenge]));

        return $payload . '.' . $this->signature($payload, $user);
    }

    private function verify(string $token, string $type, MiniGame $game, string $challenge = ''): ?User
    {
        [$payload, $signature] = explode('.', $token, 2) + [1 => ''];
        $parts = explode('|', (string) base64_decode(strtr($payload, '-_', '+/'), true));

        if (count($parts) !== 5) {
            return null;
        }

        [$tokenType, $gameId, $userId, $expiresAt, $tokenChallenge] = $parts;
        $user = $this->entityManager->find(User::class, (int) $userId);

        if (
            $user === null
            || !hash_equals($this->signature($payload, $user), $signature)
            || $tokenType !== $type
            || $gameId !== $game->id
            || (int) $expiresAt < time()
            || !hash_equals($tokenChallenge, $challenge)
            || !$user->isEnabled()
        ) {
            return null;
        }

        return $user;
    }

    private function signature(string $payload, User $user): string
    {
        return self::encode(hash_hmac('sha256', 'mini-game|' . $payload . '|' . $user->getPassword(), $this->secret, true));
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
