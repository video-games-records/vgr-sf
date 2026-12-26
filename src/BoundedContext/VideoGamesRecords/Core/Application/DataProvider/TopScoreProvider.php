<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\DataProvider;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Chart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Group;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Security\UserProvider;

class TopScoreProvider
{
    protected EntityManagerInterface $em;
    protected UserProvider $userProvider;

    public function __construct(
        EntityManagerInterface $em,
        UserProvider $userProvider
    ) {
        $this->em = $em;
        $this->userProvider = $userProvider;
    }

    /**
     * @throws ORMException
     */
    protected function getPlayer(): ?Player
    {
        if ($this->userProvider->getUser()) {
            return $this->userProvider->getPlayer();
        }
        return null;
    }

    /**
     * @return list<Chart>
     * @throws ORMException
     */
    public function load(Group $group, string $locale = 'en'): array
    {
        $player = $this->getPlayer();
        $query = $this->em->createQueryBuilder()
            ->select('ch')
            ->from('App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Chart', 'ch')
            ->join('ch.group', 'gr')
            ->addSelect('gr')
            ->addSelect('pc')
            ->addSelect('pl')
            ->andWhere('ch.group = :group')
            ->setParameter('group', $group);

        $column = ($locale == 'fr') ? 'libChartFr' : 'libChartEn';
        $query->orderBy("ch.$column", 'ASC')
            ->addOrderBy('pl.pseudo', 'ASC');

        if ($player !== null) {
            $query->leftJoin('ch.playerCharts', 'pc', 'WITH', 'pc.rank = 1 OR pc.player = :player')
                ->setParameter('player', $player);
        } else {
            $query->leftJoin('ch.playerCharts', 'pc', 'WITH', 'pc.rank = 1');
        }
        $query->leftJoin('pc.player', 'pl');
        /** @var list<Chart> $charts */
        $charts = $query->getQuery()->getResult();

        // Set top1 (all the tied players) and player score
        foreach ($charts as $chart) {
            $playerCharts1 = [];
            foreach ($chart->getPlayerCharts() as $playerChart) {
                if ($playerChart->getRank() == 1) {
                    $playerCharts1[] = $playerChart;
                }
                if (($player !== null) && ($playerChart->getPlayer()->getId() == $player->getId())) {
                    $chart->setPlayerChartP($playerChart);
                }
            }
            $chart->setPlayerCharts1($playerCharts1);
        }
        return $charts;
    }
}
