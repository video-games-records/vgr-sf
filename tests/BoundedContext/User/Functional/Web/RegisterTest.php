<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\User\Functional\Web;

class RegisterTest extends AbstractWebFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The rate limiter storage outlives a test: each test gets its own visitor IP
        $this->client->setServerParameter('REMOTE_ADDR', long2ip(random_int(0x0A000000, 0x0AFFFFFF)));
    }

    public function testShowRegisterPage(): void
    {
        $this->client->request('GET', '/en/register');

        $this->assertResponseIsSuccessful();
    }

    public function testRegisterSuccess(): void
    {
        $this->client->request('GET', '/en/register');

        $unique = uniqid();
        $this->client->submitForm('Create Account', [
            'registration_form[email]' => "newuser{$unique}@test.com",
            'registration_form[username]' => "NewUser{$unique}",
            'registration_form[plainPassword][first]' => 'SecurePass1',
            'registration_form[plainPassword][second]' => 'SecurePass1',
        ]);

        $this->assertResponseRedirects('/en/login');
    }

    public function testRegisterWithExistingEmail(): void
    {
        $this->createUser(['email' => 'existing@test.com']);

        $this->client->request('GET', '/en/register');
        $this->client->submitForm('Create Account', [
            'registration_form[email]' => 'existing@test.com',
            'registration_form[username]' => 'uniqueuser123',
            'registration_form[plainPassword][first]' => 'SecurePass1',
            'registration_form[plainPassword][second]' => 'SecurePass1',
        ]);

        // Symfony 7 returns 422 Unprocessable Content when form validation fails
        $this->assertResponseStatusCodeSame(422);
    }

    public function testRegisterWithInvalidPassword(): void
    {
        $this->client->request('GET', '/en/register');

        $this->client->submitForm('Create Account', [
            'registration_form[email]' => 'valid@test.com',
            'registration_form[username]' => 'validuser123',
            'registration_form[plainPassword][first]' => 'short',
            'registration_form[plainPassword][second]' => 'short',
        ]);

        // Symfony 7 returns 422 Unprocessable Content when form validation fails
        $this->assertResponseStatusCodeSame(422);
    }

    public function testRejectedFormsDoNotUseUpTheAccountLimit(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->submitRegistration('short');
            $this->assertResponseStatusCodeSame(422);
        }

        $this->submitRegistration('SecurePass1');
        $this->assertResponseRedirects('/en/login');
    }

    public function testAccountsAreLimitedPerIp(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->submitRegistration('SecurePass1');
            $this->assertResponseRedirects('/en/login');
        }

        $this->submitRegistration('SecurePass1');
        $this->assertResponseStatusCodeSame(429);
    }

    public function testRejectedFormsAreLimitedPerIp(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->client->request('POST', '/en/register');
            $this->assertResponseIsSuccessful();
        }

        $this->client->request('POST', '/en/register');
        $this->assertResponseStatusCodeSame(429);
    }

    private function submitRegistration(string $password): void
    {
        $unique = uniqid();
        $this->client->request('GET', '/en/register');
        $this->client->submitForm('Create Account', [
            'registration_form[email]' => "limit{$unique}@test.com",
            'registration_form[username]' => "Limit{$unique}",
            'registration_form[plainPassword][first]' => $password,
            'registration_form[plainPassword][second]' => $password,
        ]);
    }
}
