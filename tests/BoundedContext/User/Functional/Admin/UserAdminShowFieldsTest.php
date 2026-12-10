<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\User\Functional\Admin;

use App\BoundedContext\User\Domain\Entity\User;
use App\BoundedContext\User\Presentation\Admin\UserAdmin;
use PHPUnit\Framework\Attributes\DataProvider;
use Sonata\AdminBundle\Admin\Pool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The user show page must not expose credentials: the password hash, the reset token and the TOTP secret
 * would let any staff member with SHOW access take over any account (super admin included).
 */
class UserAdminShowFieldsTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function secretFields(): iterable
    {
        yield 'password hash' => ['password'];
        yield 'reset token' => ['confirmationToken'];
        yield 'TOTP secret' => ['totpSecret'];
    }

    #[DataProvider('secretFields')]
    public function testSecretIsNotShown(string $field): void
    {
        self::bootKernel();
        /** @var Pool $pool */
        $pool = self::getContainer()->get('sonata.admin.pool');
        $admin = $pool->getAdminByClass(User::class);
        $this->assertInstanceOf(UserAdmin::class, $admin);
        $admin->setSubject(new User());

        $this->assertFalse($admin->getShow()->has($field), sprintf('"%s" must not be on the user show page', $field));
    }
}
