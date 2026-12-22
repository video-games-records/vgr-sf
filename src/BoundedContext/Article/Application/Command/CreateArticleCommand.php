<?php

declare(strict_types=1);

namespace App\BoundedContext\Article\Application\Command;

use App\BoundedContext\Article\Application\Service\ArticleDraftCreator;
use App\BoundedContext\User\Domain\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:article:create',
    description: 'Create a draft article from JSON, to be reviewed and published from the admin'
)]
class CreateArticleCommand extends Command
{
    public function __construct(
        private readonly ArticleDraftCreator $articleDraftCreator,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::OPTIONAL, 'JSON file, or - for the standard input', '-')
            ->addOption('author', null, InputOption::VALUE_REQUIRED, 'Username of the author')
            ->setHelp(<<<'HELP'
                Expected JSON ("en" is required, the other locales are optional):

                  {"en": {"title": "...", "content": "<p>...</p>"}, "fr": {"title": "...", "content": "..."}}
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $author = $this->findAuthor($input->getOption('author'));
            $article = $this->articleDraftCreator->create($author, $this->readTranslations($input));
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('Draft article #%d created: %s', $article->getId(), $article->getDefaultTitle()));

        return Command::SUCCESS;
    }

    private function findAuthor(?string $username): User
    {
        if ($username === null || $username === '') {
            throw new \InvalidArgumentException('The --author option is required.');
        }

        return $this->em->getRepository(User::class)->findOneBy(['username' => $username])
            ?? throw new \InvalidArgumentException(sprintf('Unknown author "%s".', $username));
    }

    /**
     * @return array<mixed>
     */
    private function readTranslations(InputInterface $input): array
    {
        $file = $input->getArgument('file');
        if ($file === '-') {
            $stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
            $json = stream_get_contents($stream ?? \STDIN);
        } else {
            $json = is_file($file) ? file_get_contents($file) : false;
        }
        if ($json === false) {
            throw new \InvalidArgumentException(sprintf('Cannot read "%s".', $file));
        }

        try {
            $translations = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Invalid JSON: ' . $e->getMessage(), previous: $e);
        }

        return is_array($translations)
            ? $translations
            : throw new \InvalidArgumentException('Invalid JSON: an object indexed by locale is expected.');
    }
}
