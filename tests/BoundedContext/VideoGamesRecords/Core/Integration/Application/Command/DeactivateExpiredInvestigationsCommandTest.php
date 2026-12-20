<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Integration\Application\Command;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerChartStatusEnum;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\ChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;
use Zenstruck\Foundry\Test\Factories;

class DeactivateExpiredInvestigationsCommandTest extends KernelTestCase
{
    use Factories;

    private KernelInterface $bootedKernel;

    protected function setUp(): void
    {
        $this->bootedKernel = self::bootKernel();
    }

    public function testOnlyExpiredInvestigationsWithoutProofBecomeUnproved(): void
    {
        $expired = $this->createPlayerChart(PlayerChartStatusEnum::REQUEST_VALIDATED, '-15 days');
        $recent = $this->createPlayerChart(PlayerChartStatusEnum::REQUEST_VALIDATED, '-3 days');
        $proofSent = $this->createPlayerChart(PlayerChartStatusEnum::REQUEST_PROOF_SENT, '-15 days');

        $tester = new CommandTester((new Application($this->bootedKernel))->find('vgr:player-chart:deactivate-investigations'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $this->assertSame(PlayerChartStatusEnum::UNPROVED, $this->reload($expired)->getStatus());
        $this->assertSame(PlayerChartStatusEnum::REQUEST_VALIDATED, $this->reload($recent)->getStatus());
        $this->assertSame(PlayerChartStatusEnum::REQUEST_PROOF_SENT, $this->reload($proofSent)->getStatus());
    }

    /**
     * A new score always starts as NONE (PlayerChartListener::prePersist): the status is set afterwards.
     */
    private function createPlayerChart(PlayerChartStatusEnum $status, string $investigationStart): int
    {
        $id = (int) PlayerChartFactory::new()
            ->forPlayer(PlayerFactory::createOne())
            ->forChart(ChartFactory::createOne())
            ->create()
            ->getId();

        $playerChart = $this->reload($id);
        $playerChart->setStatus($status);
        $playerChart->setDateInvestigation(new DateTime($investigationStart));
        $this->em()->flush();

        return $id;
    }

    private function reload(int $id): PlayerChart
    {
        $em = $this->em();
        $em->clear();
        $playerChart = $em->find(PlayerChart::class, $id);
        $this->assertNotNull($playerChart);

        return $playerChart;
    }

    private function em(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        return $em;
    }
}
