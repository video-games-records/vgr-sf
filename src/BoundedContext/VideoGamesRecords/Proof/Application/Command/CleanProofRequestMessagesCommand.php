<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Proof\Application\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Proof request messages are now plain text (escaped on display). Older messages were written
 * with a rich text editor: convert their markup and HTML entities to plain text.
 */
#[AsCommand(
    name: 'vgr:proof-request:clean-messages',
    description: 'Convert legacy HTML proof request messages to plain text'
)]
class CleanProofRequestMessagesCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview changes without saving');
    }

    public static function toPlainText(string $html): string
    {
        // <a href="url">label</a> -> "label (url)" so the link is not lost
        $text = (string) preg_replace_callback(
            '#<a\s[^>]*href=\\\\?["\']([^"\'\\\\]+)\\\\?["\'][^>]*>(.*?)</a>#is',
            static function (array $m): string {
                $label = trim($m[2]);
                $sameAsUrl = strcasecmp((string) preg_replace('#^https?://#i', '', $m[1]), $label) === 0;

                return $label === '' || $label === $m[1] || $sameAsUrl ? $m[1] : $label . ' (' . $m[1] . ')';
            },
            $html
        );
        $text = (string) preg_replace('#<br\s*/?>#i', "\n", $text);
        $text = (string) preg_replace('#</p>\s*#i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = (string) preg_replace("/[ \t]+\n/", "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        if ($dryRun) {
            $io->note('Dry-run mode — no changes will be saved.');
        }

        /** @var list<array{id: int|string, message: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            "SELECT id, message FROM vgr_proof_request
             WHERE message LIKE '%<%' OR message REGEXP '&[a-zA-Z0-9#]+;'"
        );

        $updated = 0;
        foreach ($rows as $row) {
            $plain = self::toPlainText($row['message']);
            if ($plain === $row['message']) {
                continue;
            }

            ++$updated;
            if ($dryRun) {
                if ($output->isVerbose() || $updated <= 10) {
                    $io->section(sprintf('ProofRequest #%d', $row['id']));
                    $io->text('<fg=red>Before:</> ' . OutputFormatter::escape(mb_substr($row['message'], 0, 300)));
                    $io->text('<fg=green>After:</>  ' . OutputFormatter::escape(mb_substr($plain, 0, 300)));
                }
                continue;
            }

            $this->connection->update(
                'vgr_proof_request',
                ['message' => $plain === '' ? null : $plain],
                ['id' => $row['id']]
            );
        }

        $io->success(sprintf(
            '%d message(s) %s.',
            $updated,
            $dryRun ? 'would be converted (use -v to list them all)' : 'converted'
        ));

        return Command::SUCCESS;
    }
}
