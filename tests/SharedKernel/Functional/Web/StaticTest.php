<?php

declare(strict_types=1);

namespace App\Tests\SharedKernel\Functional\Web;

use PHPUnit\Framework\Attributes\DataProvider;

class StaticTest extends AbstractWebTestCase
{
    private const array LOCALES = ['en', 'fr', 'de', 'es', 'it', 'ja', 'pt_BR', 'zh_CN'];
    private const array PAGES = ['about', 'contact', 'faq', 'privacy', 'rules', 'terms'];

    #[DataProvider('localizedPages')]
    public function testPageIsTranslated(string $locale, string $page): void
    {
        $this->client->request('GET', sprintf('/%s/%s', $locale, $page));

        $this->assertResponseIsSuccessful();
        // The controller silently falls back to English: make sure each locale has its own template
        $this->assertFileExists(sprintf(
            '%s/src/SharedKernel/Presentation/Resources/views/static/%s.%s.html.twig',
            dirname(__DIR__, 4),
            $page,
            $locale
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function localizedPages(): iterable
    {
        foreach (self::LOCALES as $locale) {
            foreach (self::PAGES as $page) {
                yield "$locale $page" => [$locale, $page];
            }
        }
    }

    #[DataProvider('translatedLegalPages')]
    public function testTranslatedLegalPageLinksToFrenchVersion(string $locale, string $page): void
    {
        $this->client->request('GET', sprintf('/%s/%s', $locale, $page));

        $this->assertSelectorExists(sprintf('a[hreflang="fr"][href="/fr/%s"]', $page));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function translatedLegalPages(): iterable
    {
        foreach (array_diff(self::LOCALES, ['en', 'fr']) as $locale) {
            yield "$locale privacy" => [$locale, 'privacy'];
            yield "$locale terms" => [$locale, 'terms'];
        }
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
        foreach (self::LOCALES as $locale) {
            yield $locale => [$locale];
        }
    }
}
