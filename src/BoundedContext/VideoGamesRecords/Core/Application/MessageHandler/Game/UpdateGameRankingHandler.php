<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\MessageHandler\Game;

use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Game\UpdateGameRanking;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerChartRank;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Chart;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Done in the worker: on a big game, dispatching one message per chart exceeds the PHP-FPM timeout.
 */
#[AsMessageHandler]
readonly class UpdateGameRankingHandler
{
    public function __construct(
        private EntityManagerInterface $em,
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * @throws ExceptionInterface
     */
    public function __invoke(UpdateGameRanking $message): void
    {
        /** @var list<int|string> $chartIds */
        $chartIds = $this->em->createQueryBuilder()
            ->select('c.id')
            ->from(Chart::class, 'c')
            ->join('c.group', 'g')
            ->where('g.game = :gameId')
            ->setParameter('gameId', $message->getGameId())
            ->orderBy('c.id', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();

        foreach ($chartIds as $chartId) {
            $this->bus->dispatch(new UpdatePlayerChartRank((int) $chartId));
        }
    }
}
