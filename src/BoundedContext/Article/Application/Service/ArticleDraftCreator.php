<?php

declare(strict_types=1);

namespace App\BoundedContext\Article\Application\Service;

use App\BoundedContext\Article\Domain\Entity\Article;
use App\BoundedContext\Article\Domain\ValueObject\ArticleStatus;
use App\BoundedContext\User\Domain\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates an article as a draft. Publishing stays a human decision, made from the admin.
 */
readonly class ArticleDraftCreator
{
    private const string REQUIRED_LOCALE = 'en';
    private const array LOCALES = ['en', 'fr', 'de', 'it', 'ja', 'es', 'pt_BR', 'zh_CN'];
    private const int TITLE_MAX_LENGTH = 255;

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * @param array<mixed> $translations title and HTML content, indexed by locale
     *
     * @throws \InvalidArgumentException when a translation is invalid; nothing is written
     */
    public function create(User $author, array $translations): Article
    {
        if (!isset($translations[self::REQUIRED_LOCALE])) {
            throw new \InvalidArgumentException(sprintf('The "%s" translation is required.', self::REQUIRED_LOCALE));
        }

        $article = new Article();
        $article->setAuthor($author);
        $article->setStatus(ArticleStatus::UNDER_CONSTRUCTION);

        foreach ($translations as $locale => $translation) {
            if (!in_array($locale, self::LOCALES, true)) {
                throw new \InvalidArgumentException(sprintf('Unknown locale "%s".', $locale));
            }
            $title = trim($this->text($translation, 'title', $locale));
            if (mb_strlen($title) > self::TITLE_MAX_LENGTH) {
                throw new \InvalidArgumentException(
                    sprintf('The "%s" title is over %d characters.', $locale, self::TITLE_MAX_LENGTH)
                );
            }
            $article->setTitle($title, $locale);
            $article->setContent($this->text($translation, 'content', $locale), $locale);
        }

        $this->em->persist($article);
        $this->em->flush();

        return $article;
    }

    private function text(mixed $translation, string $field, string $locale): string
    {
        $value = is_array($translation) ? ($translation[$field] ?? null) : null;
        if (!is_string($value) || trim($value) === '') {
            throw new \InvalidArgumentException(
                sprintf('The "%s" translation needs a non-empty %s.', $locale, $field)
            );
        }

        return $value;
    }
}
