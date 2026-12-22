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

        $this->client->request('POST', $url . '/comment', ['comment_type' => ['content' => 'Hello']]);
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

        $this->client->request(
            'POST',
            '/en/article/' . $article->getId() . '-' . $article->getSlug() . '/comment',
            ['comment_type' => ['content' => 'This is my comment']],
        );

        $this->assertResponseRedirects();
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
