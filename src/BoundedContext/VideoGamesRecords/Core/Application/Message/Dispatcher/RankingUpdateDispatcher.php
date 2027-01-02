<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Message\Dispatcher;

use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerData;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerRank;
use App\BoundedContext\VideoGamesRecords\Team\Application\Message\UpdateTeamChartRank;
use Zenstruck\Messenger\Monitor\Stamp\DescriptionStamp;

readonly class RankingUpdateDispatcher
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * @param Player $player
     * @throws ExceptionInterface
     */
    public function updateTeamRankFromPlayer(Player $player): void
    {
        /** @var PlayerChart $playerChart */
        foreach ($player->getPlayerCharts() as $playerChart) {
            $this->bus->dispatch(new UpdateTeamChartRank((int) $playerChart->getChart()->getId()));
        }
    }

    /**
     * @param Player $player
     * @throws ExceptionInterface
     */
    public function updatePlayerRankFromPlayer(Player $player): void
    {
        $this->bus->dispatch(
            new UpdatePlayerData((int) $player->getId()),
            [
                new DescriptionStamp(
                    sprintf('Update player-data for player [%d]', $player->getId())
                )
            ]
        );
        $this->bus->dispatch(new UpdatePlayerRank());
    }
}
