<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Command;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerScoreBanEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Automatic score ban ("rule of three" from the legacy backoffice):
 * a player is banned when he has at least 30 unproved scores, or more than
 * 300 scores with less than 1% of them proven. The automatic ban is lifted as
 * soon as the player no longer matches the rule. Manual bans are never touched.
 */
#[AsCommand(
    name: 'vgr:player:update-score-ban',
    description: 'Ban/unban players from submitting scores based on their proof ratio'
)]
class UpdatePlayerScoreBanCommand extends Command
{
    private const int MAX_CHART_DISABLED = 30;
    private const int MIN_CHART_FOR_RATIO = 300;
    private const int MIN_PROVEN_PERCENT = 1;

    private const string BAN_CONDITION = '(p.nbChartDisabled >= :maxChartDisabled'
        . ' OR (p.nbChart > :minChart AND p.nbChartProven * 100 < p.nbChart * :minPercent))';

    public function __construct(
        private readonly EntityManagerInterface $em
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'List the changes without saving them');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $toBan = $this->findPlayers('p.scoreBan IS NULL AND ' . self::BAN_CONDITION);
        $toUnban = $this->findPlayers('p.scoreBan = :auto AND NOT ' . self::BAN_CONDITION, ['auto' => PlayerScoreBanEnum::AUTO]);

        foreach ($toBan as $player) {
            $player->setScoreBan(PlayerScoreBanEnum::AUTO);
        }
        foreach ($toUnban as $player) {
            $player->setScoreBan(null);
        }

        if ($output->isVerbose() || $dryRun) {
            $io->listing(array_map(fn (Player $p) => '[ban] ' . $p->getPseudo(), $toBan));
            $io->listing(array_map(fn (Player $p) => '[unban] ' . $p->getPseudo(), $toUnban));
        }

        if (!$dryRun) {
            $this->em->flush();
        }

        $io->success(sprintf(
            '%s%d player(s) banned, %d player(s) unbanned.',
            $dryRun ? '[dry-run] ' : '',
            count($toBan),
            count($toUnban)
        ));

        return Command::SUCCESS;
    }

    /**
     * @param array<string, mixed> $parameters
     * @return Player[]
     */
    private function findPlayers(string $where, array $parameters = []): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('p')
            ->from(Player::class, 'p')
            ->where($where)
            ->setParameter('maxChartDisabled', self::MAX_CHART_DISABLED)
            ->setParameter('minChart', self::MIN_CHART_FOR_RATIO)
            ->setParameter('minPercent', self::MIN_PROVEN_PERCENT);

        foreach ($parameters as $name => $value) {
            $qb->setParameter($name, $value);
        }

        return $qb->getQuery()->getResult();
    }
}
