<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Unit\Application\Service;

use App\BoundedContext\VideoGamesRecords\Core\Application\Service\PlayerScoreFormService;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Chart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\ChartLib;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\ChartType;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChartLib;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerChartStatusEnum;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\ChartRepository;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlatformRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[AllowMockObjectsWithoutExpectations]
class PlayerScoreFormServiceTest extends TestCase
{
    private EntityManagerInterface&MockObject $em;
    private ChartRepository&MockObject $chartRepository;
    private PlatformRepository&MockObject $platformRepository;
    private MessageBusInterface&MockObject $messageBus;
    private PlayerScoreFormService $service;

    protected function setUp(): void
    {
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->chartRepository = $this->createMock(ChartRepository::class);
        $this->platformRepository = $this->createMock(PlatformRepository::class);
        $this->messageBus = $this->createMock(MessageBusInterface::class);

        $this->service = new PlayerScoreFormService(
            $this->em,
            $this->chartRepository,
            $this->platformRepository,
            $this->messageBus
        );
    }

    public function testProcessSubmissionSkipsEntriesWithoutModifiedKey(): void
    {
        $player = $this->createMock(Player::class);
        $formData = [
            123 => ['libs' => [1 => ['values' => ['1000']]]],
        ];

        $this->chartRepository->expects($this->never())->method('find');
        $this->em->expects($this->never())->method('persist');
        $this->em->expects($this->never())->method('flush');

        $result = $this->service->processSubmission($player, $formData);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame([], $result['chartIds']);
    }

    public function testProcessSubmissionSkipsEntriesWithEmptyLibs(): void
    {
        $player = $this->createMock(Player::class);
        $formData = [
            123 => ['modified' => '1', 'libs' => []],
        ];

        $this->chartRepository->expects($this->never())->method('find');
        $this->em->expects($this->never())->method('flush');

        $result = $this->service->processSubmission($player, $formData);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame([], $result['chartIds']);
    }

    public function testProcessSubmissionSkipsEntriesWithNoLibsKey(): void
    {
        $player = $this->createMock(Player::class);
        $formData = [
            123 => ['modified' => '1'],
        ];

        $this->chartRepository->expects($this->never())->method('find');

        $result = $this->service->processSubmission($player, $formData);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $result['updated']);
    }

    public function testProcessSubmissionSkipsEntriesWithAllEmptyValues(): void
    {
        $player = $this->createMock(Player::class);
        $formData = [
            123 => ['modified' => '1', 'libs' => [1 => ['values' => ['', '']]]],
        ];

        $this->chartRepository->expects($this->never())->method('find');
        $this->em->expects($this->never())->method('flush');

        $result = $this->service->processSubmission($player, $formData);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $result['updated']);
    }

    public function testProcessSubmissionSkipsEntriesWhenChartNotFound(): void
    {
        $player = $this->createMock(Player::class);
        $formData = [
            999 => ['modified' => '1', 'libs' => [1 => ['values' => ['1000']]]],
        ];

        $this->chartRepository->method('find')->with(999)->willReturn(null);
        $this->em->expects($this->never())->method('flush');

        $result = $this->service->processSubmission($player, $formData);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $result['updated']);
    }

    public function testProcessSubmissionReturnsEmptyWhenNoFormData(): void
    {
        $player = $this->createMock(Player::class);

        $result = $this->service->processSubmission($player, []);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame([], $result['chartIds']);
    }

    public function testProcessSubmissionCreatesNewPlayerChartWhenChartFound(): void
    {
        $player = $this->createMock(Player::class);
        $player->method('getId')->willReturn(1);

        $chart = $this->createMock(Chart::class);
        $chart->method('getPlayerCharts')->willReturn(new ArrayCollection([]));
        $chart->method('getLibs')->willReturn(new ArrayCollection([]));

        $this->chartRepository->method('find')->with(10)->willReturn($chart);

        $this->em->expects($this->once())->method('persist');
        $this->em->expects($this->once())->method('flush');
        $this->messageBus->expects($this->once())->method('dispatch')
            ->willReturn(new Envelope(new \stdClass()));

        $result = $this->service->processSubmission($player, [
            10 => ['modified' => '1', 'libs' => [1 => ['values' => ['5000']]]],
        ]);

        $this->assertSame(1, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame([10], $result['chartIds']);
    }

    public function testProcessSubmissionHandlesMultipleEntries(): void
    {
        $player = $this->createMock(Player::class);
        $player->method('getId')->willReturn(1);

        $chart1 = $this->createMock(Chart::class);
        $chart1->method('getPlayerCharts')->willReturn(new ArrayCollection([]));
        $chart1->method('getLibs')->willReturn(new ArrayCollection([]));

        $chart2 = $this->createMock(Chart::class);
        $chart2->method('getPlayerCharts')->willReturn(new ArrayCollection([]));
        $chart2->method('getLibs')->willReturn(new ArrayCollection([]));

        $this->chartRepository->method('find')
            ->willReturnMap([
                [10, $chart1],
                [20, $chart2],
                [30, null],
            ]);

        $this->messageBus->method('dispatch')->willReturn(new Envelope(new \stdClass()));

        $result = $this->service->processSubmission($player, [
            10 => ['modified' => '1', 'libs' => [1 => ['values' => ['100']]]],
            20 => ['modified' => '1', 'libs' => [1 => ['values' => ['200']]]],
            30 => ['modified' => '1', 'libs' => [1 => ['values' => ['300']]]],
        ]);

        $this->assertSame(2, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertCount(2, $result['chartIds']);
    }

    public function testProcessSubmissionSkipsLibWithNonNumericValue(): void
    {
        $player = $this->createMock(Player::class);
        $player->method('getId')->willReturn(1);

        $chartLib = $this->createMock(ChartLib::class);
        $chartLib->method('getId')->willReturn(1);

        $chart = $this->createMock(Chart::class);
        $chart->method('getPlayerCharts')->willReturn(new ArrayCollection([]));
        $chart->method('getLibs')->willReturn(new ArrayCollection([$chartLib]));

        $this->chartRepository->method('find')->with(10)->willReturn($chart);
        $this->messageBus->method('dispatch')->willReturn(new Envelope(new \stdClass()));

        $capturedPlayerChart = null;
        $this->em->expects($this->once())->method('persist')
            ->with($this->callback(function (PlayerChart $playerChart) use (&$capturedPlayerChart) {
                $capturedPlayerChart = $playerChart;
                return true;
            }));

        // A lone "-" used to reach PlayerChartLib::value (a BIGINT column) and crash with
        // a DBAL DriverException instead of being rejected here.
        $this->service->processSubmission($player, [
            10 => ['modified' => '1', 'libs' => [1 => ['values' => ['-']]]],
        ]);

        $this->assertNotNull($capturedPlayerChart);
        $this->assertCount(0, $capturedPlayerChart->getLibs());
    }

    public function testProcessSubmissionAcceptsValidNumericValue(): void
    {
        $player = $this->createMock(Player::class);
        $player->method('getId')->willReturn(1);

        $chartType = $this->createMock(ChartType::class);
        $chartType->method('getMask')->willReturn('10~pts');

        $chartLib = $this->createMock(ChartLib::class);
        $chartLib->method('getId')->willReturn(1);
        $chartLib->method('getType')->willReturn($chartType);

        $chart = $this->createMock(Chart::class);
        $chart->method('getPlayerCharts')->willReturn(new ArrayCollection([]));
        $chart->method('getLibs')->willReturn(new ArrayCollection([$chartLib]));

        $this->chartRepository->method('find')->with(10)->willReturn($chart);
        $this->messageBus->method('dispatch')->willReturn(new Envelope(new \stdClass()));

        $capturedPlayerChart = null;
        $this->em->expects($this->once())->method('persist')
            ->with($this->callback(function (PlayerChart $playerChart) use (&$capturedPlayerChart) {
                $capturedPlayerChart = $playerChart;
                return true;
            }));

        $this->service->processSubmission($player, [
            10 => ['modified' => '1', 'libs' => [1 => ['values' => ['1234']]]],
        ]);

        $this->assertNotNull($capturedPlayerChart);
        $persistedLibs = $capturedPlayerChart->getLibs();
        $this->assertCount(1, $persistedLibs);
        $persistedLib = $persistedLibs->first();
        $this->assertInstanceOf(PlayerChartLib::class, $persistedLib);
        $this->assertSame('1234', $persistedLib->getValue());
    }

    /**
     * @return iterable<string, array{PlayerChartStatusEnum}>
     */
    public static function lockedStatuses(): iterable
    {
        yield 'unproved' => [PlayerChartStatusEnum::UNPROVED];
        yield 'request pending' => [PlayerChartStatusEnum::REQUEST_PENDING];
        yield 'request validated' => [PlayerChartStatusEnum::REQUEST_VALIDATED];
        yield 'request proof sent' => [PlayerChartStatusEnum::REQUEST_PROOF_SENT];
    }

    /**
     * A score under moderation (invalidated or under proof request) must not be reset to NONE by a re-submission.
     */
    #[DataProvider('lockedStatuses')]
    public function testProcessSubmissionSkipsScoreUnderModeration(PlayerChartStatusEnum $status): void
    {
        [$player, $playerChart] = $this->existingPlayerChart($status);

        $this->em->expects($this->never())->method('persist');
        $this->em->expects($this->never())->method('flush');
        $this->messageBus->expects($this->never())->method('dispatch');

        $result = $this->service->processSubmission($player, [
            10 => ['modified' => '1', 'libs' => [1 => ['values' => ['5000']]]],
        ]);

        $this->assertSame([], $result['chartIds']);
        $this->assertSame($status, $playerChart->getStatus());
    }

    /**
     * @return iterable<string, array{PlayerChartStatusEnum}>
     */
    public static function editableStatuses(): iterable
    {
        yield 'none' => [PlayerChartStatusEnum::NONE];
        yield 'proof sent' => [PlayerChartStatusEnum::PROOF_SENT];
        yield 'proved' => [PlayerChartStatusEnum::PROVED];
    }

    #[DataProvider('editableStatuses')]
    public function testProcessSubmissionUpdatesEditableScore(PlayerChartStatusEnum $status): void
    {
        [$player, $playerChart] = $this->existingPlayerChart($status);

        $this->messageBus->method('dispatch')->willReturn(new Envelope(new \stdClass()));

        $result = $this->service->processSubmission($player, [
            10 => ['modified' => '1', 'libs' => [1 => ['values' => ['5000']]]],
        ]);

        $this->assertSame(1, $result['updated']);
        $this->assertSame(PlayerChartStatusEnum::NONE, $playerChart->getStatus());
    }

    /**
     * @return array{Player&MockObject, PlayerChart}
     */
    private function existingPlayerChart(PlayerChartStatusEnum $status): array
    {
        $player = $this->createMock(Player::class);
        $player->method('getId')->willReturn(1);

        $playerChart = new PlayerChart();
        $playerChart->setPlayer($player);
        $playerChart->setStatus($status);
        (new \ReflectionProperty(PlayerChart::class, 'id'))->setValue($playerChart, 99);

        $chart = $this->createMock(Chart::class);
        $chart->method('getPlayerCharts')->willReturn(new ArrayCollection([$playerChart]));
        $chart->method('getLibs')->willReturn(new ArrayCollection([]));
        $this->chartRepository->method('find')->with(10)->willReturn($chart);

        return [$player, $playerChart];
    }
}
