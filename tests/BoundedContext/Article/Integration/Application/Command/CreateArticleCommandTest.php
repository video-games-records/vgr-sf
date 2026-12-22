<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Article\Integration\Application\Command;

use App\BoundedContext\Article\Domain\Entity\Article;
use App\BoundedContext\Article\Domain\ValueObject\ArticleStatus;
use App\Tests\BoundedContext\User\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

class CreateArticleCommandTest extends KernelTestCase
{
    use Factories;

    private const string VALID_EN = '{"en": {"title": "Hello World", "content": "<p>Hi</p>"}}';

    private CommandTester $tester;
    private EntityManagerInterface $em;
    private string $username;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        $this->tester = new CommandTester((new Application($kernel))->find('app:article:create'));
        $this->username = 'author' . uniqid();
        UserFactory::createOne(['username' => $this->username]);
    }

    public function testCreatesADraftFromStdin(): void
    {
        $json = '{"en": {"title": "Hello World", "content": "<p>Hi</p>"},'
            . ' "fr": {"title": "Bonjour à tous", "content": "<p>Salut</p>"}}';

        $this->submit($json);

        $this->tester->assertCommandIsSuccessful();
        $this->em->clear();
        $article = $this->lastArticle();
        $this->assertSame(ArticleStatus::UNDER_CONSTRUCTION, $article->getStatus());
        $this->assertNull($article->getPublishedAt());
        $this->assertSame('hello-world', $article->getSlug());
        $this->assertSame($this->username, $article->getAuthor()?->getUsername());
        $this->assertCount(2, $article->getTranslations());
        $this->assertSame('Bonjour à tous', $article->getTitle('fr'));
        $this->assertSame('<p>Salut</p>', $article->getContent('fr'));
        $this->assertStringContainsString((string) $article->getId(), $this->tester->getDisplay());
    }

    public function testCreatesADraftFromAFile(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'article');
        file_put_contents($file, self::VALID_EN);

        try {
            $this->tester->execute(['file' => $file, '--author' => $this->username]);
        } finally {
            unlink($file);
        }

        $this->tester->assertCommandIsSuccessful();
        $this->assertSame('Hello World', $this->lastArticle()->getTitle('en'));
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInput(string $json, string $message): void
    {
        $this->assertRejected($json, $this->username, $message);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'invalid json' => ['{', 'Invalid JSON'];
        yield 'not an object' => ['"text"', 'Invalid JSON'];
        yield 'missing english' => ['{"fr": {"title": "T", "content": "C"}}', '"en"'];
        yield 'unknown locale' => [
            '{"en": {"title": "T", "content": "C"}, "xx": {"title": "T", "content": "C"}}',
            '"xx"',
        ];
        yield 'blank title' => ['{"en": {"title": " ", "content": "C"}}', 'title'];
        yield 'missing content' => ['{"en": {"title": "T"}}', 'content'];
        yield 'content is not a string' => ['{"en": {"title": "T", "content": ["C"]}}', 'content'];
        yield 'title too long' => [
            '{"en": {"title": "' . str_repeat('a', 256) . '", "content": "C"}}',
            '255',
        ];
    }

    public function testRejectsAnUnknownAuthor(): void
    {
        $this->assertRejected(self::VALID_EN, 'nobody' . uniqid(), 'nobody');
    }

    public function testRejectsAMissingAuthor(): void
    {
        $this->assertRejected(self::VALID_EN, null, '--author');
    }

    private function assertRejected(string $json, ?string $author, string $message): void
    {
        $before = $this->em->getRepository(Article::class)->count();

        $this->submit($json, $author);

        $this->assertSame(Command::FAILURE, $this->tester->getStatusCode());
        $this->assertStringContainsString($message, $this->tester->getDisplay());
        $this->assertSame($before, $this->em->getRepository(Article::class)->count());
    }

    private function submit(string $json, ?string $author = ''): void
    {
        $author = $author === '' ? $this->username : $author;
        $this->tester->setInputs([$json]);
        $this->tester->execute($author === null ? [] : ['--author' => $author]);
    }

    private function lastArticle(): Article
    {
        $article = $this->em->getRepository(Article::class)->findOneBy([], ['id' => 'DESC']);
        $this->assertInstanceOf(Article::class, $article);

        return $article;
    }
}
