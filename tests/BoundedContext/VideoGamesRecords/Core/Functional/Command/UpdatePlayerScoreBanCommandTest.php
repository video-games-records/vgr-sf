<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Command;

use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerScoreBanEnum;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

class UpdatePlayerScoreBanCommandTest extends KernelTestCase
{
    use Factories;

    #[DataProvider('proofRatios')]
    public function testAutomaticBanFollowsTheProofRatio(
        int $nbChart,
        int $nbChartProven,
        ?PlayerScoreBanEnum $before,
        ?PlayerScoreBanEnum $expected
    ): void {
        $kernel = self::bootKernel();
        $id = PlayerFactory::new()->with([
            'nbChart' => $nbChart,
            'nbChartProven' => $nbChartProven,
            'scoreBan' => $before,
        ])->create()->getId();

        $commandTester = new CommandTester((new Application($kernel))->find('vgr:player:update-score-ban'));
        $commandTester->execute([]);
        $commandTester->assertCommandIsSuccessful();

        $repository = static::getContainer()->get(PlayerRepository::class);
        $this->assertInstanceOf(PlayerRepository::class, $repository);
        $this->assertSame($expected, $repository->find($id)?->getScoreBan());
    }

    /**
     * @return iterable<string, array{int, int, ?PlayerScoreBanEnum, ?PlayerScoreBanEnum}>
     */
    public static function proofRatios(): iterable
    {
        yield 'below 3% is banned' => [400, 11, null, PlayerScoreBanEnum::AUTO];
        yield 'exactly 3% is not banned' => [400, 12, null, null];
        yield 'ratio ignored up to 300 scores' => [300, 0, null, null];
        yield 'automatic ban lifted at 3%' => [400, 12, PlayerScoreBanEnum::AUTO, null];
        yield 'manual ban untouched' => [400, 400, PlayerScoreBanEnum::MANUAL, PlayerScoreBanEnum::MANUAL];
    }
}
