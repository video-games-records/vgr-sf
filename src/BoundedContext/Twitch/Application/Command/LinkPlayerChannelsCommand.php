<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Application\Command;

use App\BoundedContext\Twitch\Application\Service\ChannelLinker;
use App\BoundedContext\Twitch\Domain\ValueObject\ChannelLinkOutcome;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One-shot: links the Twitch channels players declared before channels were linked to players.
 * Safe to run again: already linked players are left unchanged.
 */
#[AsCommand(
    name: 'vgr:twitch:link-player-channels',
    description: 'Link the Twitch channel of every player who filled the Twitch field of their profile'
)]
class LinkPlayerChannelsCommand extends Command
{
    private const int BATCH_SIZE = 100;

    public function __construct(
        private readonly ChannelLinker $channelLinker,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var list<int> $ids */
        $ids = $this->em->createQueryBuilder()
            ->select('p.id')
            ->from(Player::class, 'p')
            ->where("p.twitch IS NOT NULL AND p.twitch <> ''")
            ->orderBy('p.id')
            ->getQuery()
            ->getSingleColumnResult();

        $counts = array_fill_keys(array_map(static fn(ChannelLinkOutcome $o) => $o->value, ChannelLinkOutcome::cases()), 0);
        $problems = [];

        foreach ($ids as $i => $id) {
            $player = $this->em->find(Player::class, $id);
            if ($player === null) {
                continue;
            }
            $outcome = $this->channelLinker->link($player);
            $counts[$outcome->value]++;
            if ($outcome === ChannelLinkOutcome::Conflict || $outcome === ChannelLinkOutcome::Invalid) {
                $problems[] = [$player->getId(), $player->getPseudo(), (string) $player->getTwitch(), $outcome->value];
            }
            // Flushed one by one, so that the next player sees the channel just created.
            $this->em->flush();
            if (($i + 1) % self::BATCH_SIZE === 0) {
                $this->em->clear();
            }
        }

        $io->definitionList(...array_map(static fn(string $k, int $v) => [$k => $v], array_keys($counts), $counts));
        if ($problems !== []) {
            $io->warning(sprintf('%d player(s) to handle by hand:', count($problems)));
            $io->table(['Player id', 'Pseudo', 'Twitch field', 'Outcome'], $problems);
        }
        $io->success(sprintf('%d player(s) processed.', count($ids)));

        return Command::SUCCESS;
    }
}
