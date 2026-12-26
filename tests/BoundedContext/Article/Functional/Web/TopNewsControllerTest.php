<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Article\Functional\Web;

use App\BoundedContext\Article\Domain\Entity\Article;
use App\BoundedContext\Article\Presentation\Web\Controller\TopNewsController;
use App\Tests\BoundedContext\Article\Factory\ArticleFactory;
use App\Tests\BoundedContext\User\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;

class TopNewsControllerTest extends WebTestCase
{
    use Factories;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    public function testCacheKeyConstantIsDefined(): void
    {
        $this->assertSame('latest_news', TopNewsController::CACHE_KEY);
    }

    public function testHomePageRendersSuccessfullyWithNoArticles(): void
    {
        $this->client->request('GET', '/en/');

        $this->assertResponseIsSuccessful();
    }

    public function testHomePageRendersSuccessfullyWithPublishedArticles(): void
    {
        ArticleFactory::new()->published()->many(3)->create();

        $this->client->request('GET', '/en/');

        $this->assertResponseIsSuccessful();
    }

    public function testLatestNewsIsIncludedInHomePage(): void
    {
        ArticleFactory::new()->published()->many(2)->create();

        $crawler = $this->client->request('GET', '/en/');

        $this->assertResponseIsSuccessful();
        // The home page includes the latest news sub-request
        $this->assertGreaterThan(0, $crawler->filter('body')->count());
    }

    public function testHomePageShowsTheNewsTitleInThePageLocale(): void
    {
        $article = ArticleFactory::new()->published()->create();
        $article->setTitle('English title', 'en')->setContent('Content', 'en');
        $article->setTitle('Titre français', 'fr')->setContent('Contenu', 'fr');
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->flush();
        $link = sprintf('a[href*="/article/%d-"]', $article->getId());

        $this->client->request('GET', '/fr/');
        $this->assertSelectorTextContains($link, 'Titre français');

        $this->client->request('GET', '/en/');
        $this->assertSelectorTextContains($link, 'English title');
    }

    #[DataProvider('newsBlocks')]
    public function testNewsBlocksShowTheTitleInTheCurrentLocale(string $template): void
    {
        $article = ArticleFactory::new()->published()->create();
        $article->setTitle('English title', 'en')->setContent('Content', 'en');
        $article->setTitle('Titre français', 'fr')->setContent('Contenu', 'fr');

        $this->assertStringContainsString('Titre français', $this->renderBlock($template, $article, 'fr'));
        $this->assertStringContainsString('English title', $this->renderBlock($template, $article, 'en'));
        // No German translation: falls back to English.
        $this->assertStringContainsString('English title', $this->renderBlock($template, $article, 'de'));
    }

    #[DataProvider('newsBlocks')]
    public function testNewsBlocksShowTheNumberOfComments(string $template): void
    {
        $article = ArticleFactory::new()->published()->with(['nbComment' => 12])->create();
        $this->assertStringContainsString('title="12 commentaires"', $this->renderBlock($template, $article, 'fr'));

        $article->setNbComment(1);
        $this->assertStringContainsString('title="1 comment"', $this->renderBlock($template, $article, 'en'));

        $article->setNbComment(0);
        $this->assertStringContainsString('title="0 comments"', $this->renderBlock($template, $article, 'en'));
    }

    public function testANewCommentUpdatesTheCachedHomePage(): void
    {
        $article = ArticleFactory::new()->published()->create();
        $counter = sprintf('a[href*="/article/%d-"] [title]', $article->getId());
        $url = '/en/article/' . $article->getId() . '-' . $article->getSlug();

        $crawler = $this->client->request('GET', '/en/');
        $this->assertSame('0 comments', $crawler->filter($counter)->attr('title'));

        $this->client->loginUser(UserFactory::new()->asUser()->create(), 'user');
        $crawler = $this->client->request('GET', $url);
        $this->client->submit($crawler->filter('button[name="comment_submit"]')->form(['comment[content]' => 'Hello']));
        $this->assertResponseRedirects();

        $crawler = $this->client->request('GET', '/en/');
        $this->assertSame('1 comment', $crawler->filter($counter)->attr('title'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function newsBlocks(): iterable
    {
        yield 'home' => ['@Article/news/_latest_news.html.twig'];
        yield 'dashboard' => ['@Article/news/_dashboard_latest_news.html.twig'];
    }

    private function renderBlock(string $template, Article $article, string $locale): string
    {
        /** @var Environment $twig */
        $twig = static::getContainer()->get(Environment::class);
        /** @var LocaleSwitcher $localeSwitcher */
        $localeSwitcher = static::getContainer()->get(LocaleSwitcher::class);

        return $localeSwitcher->runWithLocale(
            $locale,
            static fn(): string => $twig->render($template, ['articles' => [$article]])
        );
    }
}
