<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\User\Functional\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

class AuditAccessTest extends AbstractWebFunctionalTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function auditPathProvider(): iterable
    {
        yield 'list, without trailing slash' => ['/audit'];
        yield 'transaction' => ['/audit/transaction/abc'];
    }

    #[DataProvider('auditPathProvider')]
    public function testAnonymousIsRejected(string $path): void
    {
        $this->client->request('GET', $path);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    #[DataProvider('auditPathProvider')]
    public function testUserWithoutAdminRoleIsRejected(string $path): void
    {
        $this->client->loginUser($this->createUser(), 'user');

        $this->client->request('GET', $path);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testAdminCanListAudits(): void
    {
        $admin = $this->createUser();
        $admin->setRoles(['ROLE_ADMIN']);
        $this->client->loginUser($admin, 'user');

        $this->client->request('GET', '/audit');

        $this->assertResponseIsSuccessful();
    }
}
