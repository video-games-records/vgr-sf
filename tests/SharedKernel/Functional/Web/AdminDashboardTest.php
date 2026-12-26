<?php

declare(strict_types=1);

namespace App\Tests\SharedKernel\Functional\Web;

use App\Tests\BoundedContext\User\Functional\Web\AbstractWebFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class AdminDashboardTest extends AbstractWebFunctionalTestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function roleProvider(): iterable
    {
        yield 'super admin' => ['ROLE_SUPER_ADMIN', 1];
        yield 'admin' => ['ROLE_ADMIN', 0];
    }

    #[DataProvider('roleProvider')]
    public function testMessengerMonitorLinkIsOnlyShownToSuperAdmins(string $role, int $expectedCount): void
    {
        $admin = $this->createUser();
        $admin->setRoles([$role]);
        $this->client->loginUser($admin, 'user');

        $this->client->request('GET', '/admin/dashboard');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorCount($expectedCount, '.box-body a[href$="/admin/messenger"]');
    }
}
