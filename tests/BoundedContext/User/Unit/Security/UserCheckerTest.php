<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\User\Unit\Security;

use App\BoundedContext\User\Domain\Entity\User;
use App\BoundedContext\User\Infrastructure\Security\UserChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\DisabledException;

class UserCheckerTest extends TestCase
{
    public function testEnabledUserPasses(): void
    {
        $user = (new User())->setEnabled(true);

        (new UserChecker())->checkPreAuth($user);

        $this->addToAssertionCount(1);
    }

    public function testDisabledUserIsRejected(): void
    {
        $user = (new User())->setEnabled(false);

        $this->expectException(DisabledException::class);

        (new UserChecker())->checkPreAuth($user);
    }
}
