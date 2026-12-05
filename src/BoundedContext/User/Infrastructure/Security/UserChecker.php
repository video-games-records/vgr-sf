<?php

declare(strict_types=1);

namespace App\BoundedContext\User\Infrastructure\Security;

use App\BoundedContext\User\Domain\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Rejects disabled accounts (User::$enabled = false).
 *
 * Runs on login (form, json, remember_me), on every stateless API request (JWT),
 * and on every session refresh of the stateful firewalls (user_checker_on_refresh),
 * so disabling a user logs them out on their next request. Must stay cheap.
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof User) {
            return;
        }

        if (!$user->isEnabled()) {
            $exception = new DisabledException('Account is disabled.');
            $exception->setUser($user);

            throw $exception;
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
