<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Application\Command;

use App\BoundedContext\Twitch\Application\Service\StreamSynchronizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'vgr:twitch:update-streams',
    description: 'Record the streams currently live on the followed Twitch channels'
)]
class UpdateStreamsCommand extends Command
{
    public function __construct(
        private readonly StreamSynchronizer $streamSynchronizer,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->streamSynchronizer->synchronize();

        (new SymfonyStyle($input, $output))->success(sprintf(
            '%d live stream(s): %d created, %d updated, %d skipped (no category or unknown channel).',
            $result['live'],
            $result['created'],
            $result['updated'],
            $result['skipped'],
        ));

        return Command::SUCCESS;
    }
}
