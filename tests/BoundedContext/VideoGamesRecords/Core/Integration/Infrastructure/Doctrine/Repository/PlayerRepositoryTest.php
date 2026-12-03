<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Integration\Infrastructure\Doctrine\Repository;

use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PlayerRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private PlayerRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $repository = static::getContainer()->get(PlayerRepository::class);
        $this->assertInstanceOf(PlayerRepository::class, $repository);
        $this->repository = $repository;
    }

    public function testCountRankedByMedalIgnoresUnrankedPlayers(): void
    {
        PlayerFactory::new()->with(['rankMedal' => 1])->create();
        PlayerFactory::new()->with(['rankMedal' => 2])->create();
        PlayerFactory::new()->with(['rankMedal' => 0])->create();

        $this->assertSame(2, $this->repository->countRankedByMedal());
    }

    public function testFindRankingZCandidatesFiltersByMedalRankAndProofRank(): void
    {
        PlayerFactory::new()->withPseudo('in-pool')->with(['rankMedal' => 1, 'rankProof' => 50])->create();
        PlayerFactory::new()->withPseudo('medal-rank-too-high')->with(['rankMedal' => 5, 'rankProof' => 50])->create();
        PlayerFactory::new()->withPseudo('proof-rank-too-high')->with(['rankMedal' => 1, 'rankProof' => 150])->create();
        PlayerFactory::new()->withPseudo('proof-rank-zero')->with(['rankMedal' => 1, 'rankProof' => 0])->create();
        PlayerFactory::new()->withPseudo('medal-rank-zero')->with(['rankMedal' => 0, 'rankProof' => 50])->create();

        $candidates = $this->repository->findRankingZCandidates(2);

        $pseudos = array_map(static fn ($p) => $p->getPseudo(), $candidates);
        $this->assertSame(['in-pool'], $pseudos);
    }

    public function testFindRankingZCandidatesOrdersByMedalRankAscending(): void
    {
        PlayerFactory::new()->withPseudo('third')->with(['rankMedal' => 3, 'rankProof' => 1])->create();
        PlayerFactory::new()->withPseudo('first')->with(['rankMedal' => 1, 'rankProof' => 1])->create();
        PlayerFactory::new()->withPseudo('second')->with(['rankMedal' => 2, 'rankProof' => 1])->create();

        $candidates = $this->repository->findRankingZCandidates(10);

        $pseudos = array_map(static fn ($p) => $p->getPseudo(), $candidates);
        $this->assertSame(['first', 'second', 'third'], $pseudos);
    }
}
