<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\MessageHandler\Player;

use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\DeletePlayerScores;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerChartRank;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerData;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerRank;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\SharedKernel\Domain\Exception\EntityNotFoundException;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Messenger\Monitor\Stamp\DescriptionStamp;

/**
 * Deletes a player's scores by batch, then lets the ranking chain recompute everything:
 * one UpdatePlayerChartRank per impacted chart (→ group → game → serie/platform/team/badges/player data).
 *
 * Scores are removed through the ORM so PlayerChartListener::preRemove keeps the nbPost counters
 * (chart/group/game/serie) and Player::nbChart consistent.
 * Once no score is left, ALL proofs of the player are deleted with their vgr_picture rows (database only:
 * the files stay on storage, under the "{playerId}/" folder, which can then be removed manually).
 */
#[AsMessageHandler]
readonly class DeletePlayerScoresHandler
{
    public const int BATCH_SIZE = 500;

    public function __construct(
        private EntityManagerInterface $em,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws ExceptionInterface
     */
    public function __invoke(DeletePlayerScores $message): void
    {
        $playerId = $message->getPlayerId();

        $player = $this->em->getRepository(Player::class)->find($playerId);
        if (null === $player) {
            throw new EntityNotFoundException('Player', $playerId);
        }

        /** @var list<array{id: int, chartId: int}> $rows */
        $rows = $this->em->createQuery(
            'SELECT pc.id, IDENTITY(pc.chart) AS chartId
            FROM App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart pc
            WHERE pc.player = :player'
        )
            ->setParameter('player', $player)
            ->setMaxResults(self::BATCH_SIZE)
            ->getArrayResult();

        if ([] === $rows) {
            $this->finalize($player);
            return;
        }

        $playerChartIds = array_map('intval', array_column($rows, 'id'));
        $chartIds = array_values(array_unique(array_map('intval', array_column($rows, 'chartId'))));

        $connection = $this->em->getConnection();

        // Deleting a score cascades to its proof requests (vgr_proof_request.player_chart_id ON DELETE CASCADE),
        // but vgr_proof.proof_request_id has no ON DELETE rule: detach those proofs first.
        $connection->executeStatement(
            'UPDATE vgr_proof SET proof_request_id = NULL
            WHERE proof_request_id IN (SELECT id FROM vgr_proof_request WHERE player_chart_id IN (:ids))',
            ['ids' => $playerChartIds],
            ['ids' => ArrayParameterType::INTEGER]
        );

        // Game::$lastScore mapping has no onDelete rule (the SET NULL only exists in some databases)
        $connection->executeStatement(
            'UPDATE vgr_game SET last_score_id = NULL WHERE last_score_id IN (:ids)',
            ['ids' => $playerChartIds],
            ['ids' => ArrayParameterType::INTEGER]
        );

        $playerCharts = $this->em->getRepository(PlayerChart::class)->findBy(['id' => $playerChartIds]);
        foreach ($playerCharts as $playerChart) {
            $this->em->remove($playerChart);
        }
        $this->em->flush();

        $this->em->clear();

        $this->logger->info('Deleted player scores batch', [
            'playerId' => $playerId,
            'batch' => $message->getBatch(),
            'scores' => count($playerChartIds),
        ]);

        foreach ($chartIds as $chartId) {
            $this->bus->dispatch(
                new UpdatePlayerChartRank($chartId),
                [new DescriptionStamp(sprintf('Update player-ranking for chart [%d]', $chartId))]
            );
        }

        $this->bus->dispatch(
            new DeletePlayerScores($playerId, $message->getBatch() + 1),
            [
                new DescriptionStamp(
                    sprintf('Delete scores of player [%d] (batch %d)', $playerId, $message->getBatch() + 1)
                )
            ]
        );
    }

    /**
     * @throws ExceptionInterface
     */
    private function finalize(Player $player): void
    {
        $this->deleteProofs($player);

        // Not recomputed by UpdatePlayerData (only maintained on PlayerChart status changes)
        $player->setNbChartDisabled(0);
        $this->em->flush();

        // The game ranking handler already refreshes players leaving a game, this is a safety net.
        // Uniqueness middleware: if one is already queued, it will run after the current state anyway.
        $this->bus->dispatch(
            new UpdatePlayerData((int) $player->getId()),
            [new DescriptionStamp(sprintf('Update player-data for player [%d]', $player->getId()))]
        );
        $this->bus->dispatch(new UpdatePlayerRank());

        $this->logger->info('All scores of player deleted', ['playerId' => $player->getId()]);
    }

    /**
     * Deletes all proofs of the player (current and historical) and all his pictures (vgr_picture.player_id).
     * Picture files are stored under "{playerId}/{gameId}/" and never shared between players.
     */
    private function deleteProofs(Player $player): void
    {
        $connection = $this->em->getConnection();
        $playerId = (int) $player->getId();

        $nbProof = $connection->executeStatement(
            'DELETE FROM vgr_proof WHERE player_id = :player',
            ['player' => $playerId]
        );

        // Safety net: keep a picture still used by a proof of another player
        $nbPicture = $connection->executeStatement(
            'DELETE FROM vgr_picture
            WHERE player_id = :player
            AND NOT EXISTS (SELECT 1 FROM vgr_proof p WHERE p.picture_id = vgr_picture.id)',
            ['player' => $playerId]
        );

        $this->logger->info('Deleted player proofs', [
            'playerId' => $playerId,
            'proofs' => $nbProof,
            'pictures' => $nbPicture,
        ]);
    }
}
