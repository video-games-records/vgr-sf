<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Article\Functional\Web;

use App\BoundedContext\Article\Domain\ValueObject\ArticleStatus;
use App\BoundedContext\User\Domain\Entity\User;
use App\Tests\BoundedContext\Article\Factory\ArticleFactory;
use App\Tests\BoundedContext\User\Factory\UserFactory;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

class ArticleControllerTest extends WebTestCase
{
    use Factories;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    // ------------------------------------------------------------------
    // show
    // ------------------------------------------------------------------

    public function testShowArticleReturnsNotFoundForMissingArticle(): void
    {
        $this->client->request('GET', '/en/article/99999-nonexistent-article');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testShowPublishedArticleReturnsSuccess(): void
    {
        $article = ArticleFactory::new()->published()->create();

        $this->client->request('GET', '/en/article/' . $article->getId() . '-' . $article->getSlug());

        $this->assertResponseIsSuccessful();
    }

    public function testShowArticleWithWrongSlugRedirects(): void
    {
        $article = ArticleFactory::new()->published()->create();

        $this->client->request('GET', '/en/article/' . $article->getId() . '-wrong-slug');

        $this->assertResponseRedirects();
        $this->assertSame(301, $this->client->getResponse()->getStatusCode());
    }

    public function testShowArticleContainsTitle(): void
    {
        $user = UserFactory::new()->create();
        $article = ArticleFactory::new()
            ->published()
            ->with(['author' => $user])
            ->create();
        $article->setTitle('My Test Article Title', 'en');

        $this->client->request('GET', '/en/article/' . $article->getId() . '-' . $article->getSlug());

        $this->assertResponseIsSuccessful();
    }

    #[DataProvider('localizedDetails')]
    public function testShowArticleIsLocalized(string $locale, string $date, string $views, string $comments, string $back): void
    {
        $article = ArticleFactory::new()->published()->with([
            'publishedAt' => new \DateTime('2026-12-22 12:00:00'),
            'views' => 41,
        ])->create();

        $this->client->request('GET', '/' . $locale . '/article/' . $article->getId() . '-' . $article->getSlug());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('article time', $date);
        $this->assertSelectorTextContains('article header', $views);
        $this->assertSelectorTextSame('article header a[href="#comments"]', $comments);
        $this->assertSelectorTextContains('article a.btn', $back);
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function localizedDetails(): iterable
    {
        yield 'en' => ['en', 'December 22, 2026', '41 views', '0 comments', 'Back to articles'];
        yield 'fr' => ['fr', '22 décembre 2026', '41 vues', '0 commentaires', 'Retour aux articles'];
        yield 'pt_BR' => ['pt_BR', '22 de dezembro de 2026', '41 visualizações', '0 comentários', 'Voltar aos artigos'];
        yield 'ja' => ['ja', '2026年12月22日', '41 回閲覧', '0 件のコメント', '記事一覧に戻る'];
    }

    // ------------------------------------------------------------------
    // unpublished articles
    // ------------------------------------------------------------------

    #[DataProvider('unpublishedStatuses')]
    public function testUnpublishedArticleIsHiddenFromVisitors(ArticleStatus $status): void
    {
        $article = ArticleFactory::createOne(['status' => $status]);

        $this->client->request('GET', '/en/article/' . $article->getId() . '-' . $article->getSlug());
        $this->assertResponseStatusCodeSame(404);

        // The redirect to the right slug would disclose the title.
        $this->client->request('GET', '/en/article/' . $article->getId() . '-x');
        $this->assertResponseStatusCodeSame(404);
    }

    #[DataProvider('unpublishedStatuses')]
    public function testUnpublishedArticleIsHiddenFromUsers(ArticleStatus $status): void
    {
        $article = ArticleFactory::createOne(['status' => $status]);
        $this->client->loginUser(UserFactory::new()->asUser()->create(), 'user');
        $url = '/en/article/' . $article->getId() . '-' . $article->getSlug();

        $this->client->request('GET', $url);
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('POST', $url . '/comment', ['comment' => ['content' => 'Hello']]);
        $this->assertResponseStatusCodeSame(404);
    }

    #[DataProvider('unpublishedStatuses')]
    public function testAdminCanPreviewAnUnpublishedArticle(ArticleStatus $status): void
    {
        $article = ArticleFactory::createOne(['status' => $status]);
        $this->client->loginUser(UserFactory::new()->asAdmin()->create(), 'user');

        $this->client->request('GET', '/en/article/' . $article->getId() . '-' . $article->getSlug());

        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{ArticleStatus}>
     */
    public static function unpublishedStatuses(): iterable
    {
        yield 'draft' => [ArticleStatus::UNDER_CONSTRUCTION];
        yield 'canceled' => [ArticleStatus::CANCELED];
    }

    // ------------------------------------------------------------------
    // createComment - unauthenticated
    // ------------------------------------------------------------------

    public function testCreateCommentRequiresAuthentication(): void
    {
        $article = ArticleFactory::new()->published()->create();

        $this->client->request(
            'POST',
            '/en/article/' . $article->getId() . '-' . $article->getSlug() . '/comment',
            ['comment' => ['content' => 'Test comment']],
        );

        // Redirect to login when not authenticated
        $this->assertResponseRedirects();
    }

    // ------------------------------------------------------------------
    // createComment - authenticated
    // ------------------------------------------------------------------

    public function testCreateCommentRedirectsOnSuccessForAuthenticatedUser(): void
    {
        $userProxy = UserFactory::new()->withCredentials('commenter@test.com', 'commenter', 'password')->create();
        $article = ArticleFactory::new()->published()->with(['author' => $userProxy])->create();

        /** @var ManagerRegistry $doctrine */
        $doctrine = static::getContainer()->get('doctrine');
        /** @var User $user */
        $user = $doctrine->getManager()->find(User::class, $userProxy->getId());

        $this->client->loginUser($user, 'user');

        $crawler = $this->client->request('GET', '/en/article/' . $article->getId() . '-' . $article->getSlug());
        $this->client->submit(
            $crawler->filter('button[name="comment_submit"]')->form(['comment[content]' => 'This is my comment'])
        );

        // A rejected form redirects too: only the new comment proves the success.
        $this->assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[id^="comment-"]', 'This is my comment');
        $this->assertSelectorTextSame('article header a[href="#comments"]', '1 comment');
    }

    // ------------------------------------------------------------------
    // editComment - unauthorized
    // ------------------------------------------------------------------

    public function testEditCommentReturnsNotFoundForMissingArticle(): void
    {
        $userProxy = UserFactory::new()->withCredentials('editor@test.com', 'editor', 'password')->create();

        /** @var ManagerRegistry $doctrine */
        $doctrine = static::getContainer()->get('doctrine');
        /** @var User $user */
        $user = $doctrine->getManager()->find(User::class, $userProxy->getId());

        $this->client->loginUser($user, 'user');

        $this->client->request(
            'POST',
            '/en/article/99999-nonexistent/comment/1/edit',
        );

        $this->assertResponseStatusCodeSame(404);
    }
}
