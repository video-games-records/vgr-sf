<?php

declare(strict_types=1);

namespace App\Tests\SharedKernel\Functional\Web;

use PHPUnit\Framework\Attributes\DataProvider;

class StaticTest extends AbstractWebTestCase
{
    public function testFaq(): void
    {
        $this->client->request('GET', '/en/faq');

        $this->assertResponseIsSuccessful();
    }

    #[DataProvider('faqLocales')]
    public function testFaqExplainsTeamWorkflow(string $locale): void
    {
        $this->client->request('GET', sprintf('/%s/faq', $locale));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists(sprintf('#joinTeam a[href="/%s/teams?status=OPENED"]', $locale));
        $this->assertSelectorExists(sprintf('#joinTeam a[href="/%s/team/manage"]', $locale));
        $this->assertSelectorExists(sprintf('#recruitPlayer a[href="/%s/team/manage"]', $locale));
        $this->assertSelectorExists('#teamBadges');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function faqLocales(): iterable
    {
        yield 'english' => ['en'];
        yield 'french' => ['fr'];
        yield 'fallback to english' => ['de'];
    }

    public function testRules(): void
    {
        $this->client->request('GET', '/en/rules');

        $this->assertResponseIsSuccessful();
    }

    public function testAbout(): void
    {
        $this->client->request('GET', '/en/about');

        $this->assertResponseIsSuccessful();
    }

    public function testPrivacy(): void
    {
        $this->client->request('GET', '/en/privacy');

        $this->assertResponseIsSuccessful();
    }

    public function testTerms(): void
    {
        $this->client->request('GET', '/en/terms');

        $this->assertResponseIsSuccessful();
    }

    public function testContact(): void
    {
        $this->client->request('GET', '/en/contact');

        $this->assertResponseIsSuccessful();
    }
}
