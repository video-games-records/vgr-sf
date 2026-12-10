<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\User\Functional\Web;

use App\Tests\BoundedContext\User\Factory\UserFactory;

/**
 * Recipient autocomplete of the private message form: members only, no account enumeration for visitors.
 */
class UserAutocompleteTest extends AbstractWebFunctionalTestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/en/users/autocomplete?query=a');

        $this->assertResponseRedirects();
        $this->assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testMemberGetsEnabledMatchingUsers(): void
    {
        $unique = uniqid();
        $this->createUser(['username' => "acenabled{$unique}"]);
        UserFactory::new()->withCredentials("acdisabled{$unique}@test.com", "acdisabled{$unique}")->disabled()->create();
        $this->client->loginUser($this->createUser(), 'user');

        $this->client->request('GET', '/en/users/autocomplete?query=' . $unique);

        $this->assertResponseIsSuccessful();
        $names = array_column(json_decode((string) $this->client->getResponse()->getContent(), true), 'text');
        $this->assertContains("acenabled{$unique}", $names);
        $this->assertNotContains("acdisabled{$unique}", $names);
    }

    public function testEmptyQueryReturnsNothing(): void
    {
        $this->client->loginUser($this->createUser(), 'user');

        $this->client->request('GET', '/en/users/autocomplete?query=');

        $this->assertResponseIsSuccessful();
        $this->assertSame('[]', $this->client->getResponse()->getContent());
    }

    public function testApiEndpointRequiresAuthentication(): void
    {
        $this->client->request('GET', '/api/users/autocomplete?query=a');

        $this->assertResponseStatusCodeSame(401);
    }
}
