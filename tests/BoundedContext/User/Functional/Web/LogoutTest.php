<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\User\Functional\Web;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Environment;

class LogoutTest extends AbstractWebFunctionalTestCase
{
    public function testMenuLogsOutWithAPostForm(): void
    {
        $this->client->loginUser($this->createUser(), 'user');

        $crawler = $this->client->request('GET', '/en/');
        $form = $crawler->filter('form[action="/en/logout"]');

        $this->assertGreaterThan(0, $form->count(), 'The user menu should render a logout form');
        $this->assertSame('post', strtolower((string) $form->first()->attr('method')));
        $this->assertCount(0, $crawler->filter('a[href="/en/logout"]'), 'No GET logout link should remain');

        $this->client->submit($form->first()->form(), [], ['HTTP_ORIGIN' => 'http://localhost']);

        $this->assertResponseRedirects('/en/login');
        $tokenStorage = $this->client->getContainer()->get('security.token_storage');
        $this->assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
        $this->assertNull($tokenStorage->getToken());
    }

    /**
     * 2FA is disabled in the test env (scheb_two_factor.security_tokens: []), so the 2FA page is rendered directly.
     */
    public function testTwoFactorCancelIsALogoutPostForm(): void
    {
        $request = Request::create('/en/2fa');
        $request->setLocale('en');
        $requestStack = static::getContainer()->get(RequestStack::class);
        $this->assertInstanceOf(RequestStack::class, $requestStack);
        $requestStack->push($request);

        $twig = static::getContainer()->get('twig');
        $this->assertInstanceOf(Environment::class, $twig);
        $html = $twig->render('@User/2fa_login.html.twig', [
            'authenticationError' => null,
            'authenticationErrorData' => [],
            'checkPathUrl' => '/2fa_check',
            'authCodeParameterName' => '_auth_code',
            'isCsrfProtectionEnabled' => false,
            'csrfParameterName' => '_csrf_token',
            'csrfTokenId' => 'two_factor',
        ]);
        $crawler = new Crawler($html, 'http://localhost/en/2fa');

        $cancelForm = $crawler->filter('form[action="/en/logout"]');
        $this->assertCount(1, $cancelForm, 'The 2FA cancel button should be a logout form');
        $this->assertSame('post', strtolower((string) $cancelForm->attr('method')));
        $this->assertCount(1, $cancelForm->filter('input[name="_csrf_token"]'));
        $this->assertCount(0, $crawler->filter('form form'), 'The logout form must not be nested in the 2FA form');
    }

    public function testGetLogoutIsRejected(): void
    {
        $this->client->loginUser($this->createUser(), 'user');

        $this->client->request('GET', '/en/logout');

        $this->assertResponseStatusCodeSame(405);
    }

    public function testPostLogoutWithoutCsrfTokenIsRejected(): void
    {
        $this->client->loginUser($this->createUser(), 'user');

        $this->client->request('POST', '/en/logout');

        $this->assertResponseStatusCodeSame(403);
    }
}
