# Classement Z (Ranking Z) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Recreate the old website-v6 "Classement Z" — a composite ranking that blends 10 sub-scores (medals, points, badges, proof/platinum/medal/master-badge ratios, average game rank, points-per-game) into one golf-style score (lower is better) — as a staff-only page in vgr-sf, reusing fields already precomputed on `Player`.

**Architecture:** One repository query builds a small candidate pool (≈√N best-medal-ranked players, filtered to a proof-rank cutoff). One application service computes the 10 sub-scores per candidate — 5 are read directly from existing `Player` rank fields, 5 are ranked locally within the pool by sorting precomputed ratios — sums them, and returns the top 50. A front controller gated by `Player::isAdmin()` renders the result in a Twig table. No new entity, no new table, no Doctrine migration.

**Tech Stack:** Symfony 8 / Doctrine ORM / Twig / PHPUnit / Zenstruck Foundry (test factories) — existing project stack, no new dependency.

**Spec:** This plan's own "Design" section below (no separate spec file — the design was worked out and approved in conversation with the user; this plan carries the full decision log).

## Design (approved)

**Access:** staff only, via `Player::isAdmin()` (PlayerStatusEnum: WEBMASTER, ADMINISTRATOR, PROOF_ADMIN, GAME_AND_PROOF_ADMIN, CHIEF_PROOF_ADMIN, CHIEF_STAFF) — not the old hardcoded 3-pseudo list, not Symfony `ROLE_ADMIN` (that gates Sonata backoffice, a different concept).

**Candidate pool:** players where `rankMedal != 0` AND `rankMedal <= N` AND `rankProof != 0` AND `rankProof <= 100`, where `N = ceil(sqrt(count of players with rankMedal != 0))`. (Filtering by `rankMedal <= N` reproduces the original's "top N by medal rank" exactly, since `rankMedal` is already a dense precomputed rank column.)

**Sub-score mapping** (verified against the original `Model_Vgr_Membre` queries in `_trash/website-v6` — field names below are `Player` getters):

| # | Sub-score | Formula | Re-ranked locally? |
|---|---|---|---|
| S1 | medal rank | `rankMedal` | no (global) |
| S2 | points rank /10 | `rankPointChart / 10` | no (global) |
| S3 | badge rank /10 | `rankBadge / 10` | no (global) |
| S4 | proof ratio rank | `nbChartProven / nbChart`, ranked **descending** within the pool | yes (local) |
| S5 | platinum ratio rank | `chartRank0 / nbChart`, ranked descending within the pool | yes (local) |
| S6 | medal ratio rank | `(chartRank1 + chartRank2 + chartRank3) / nbChart`, ranked descending within the pool | yes (local) |
| S7 | master badge ratio rank | `nbMasterBadge / nbGame`, ranked descending within the pool | yes (local) |
| S8 | average game rank | `averageGameRank` (used as-is, already an average rank, not re-ranked) | no (global, already an average) |
| S9 | points-per-game rank | `pointGame / nbGame`, ranked descending within the pool | yes (local) |
| S10 | points-game rank /5 | `rankPointGame / 5` | no (global) |

A "local rank" of a ratio = 1 + the candidate's 0-based position when the pool is sorted by that ratio **descending** (highest ratio = local rank 1 = best). Ties keep the order `usort`/`array` produces (stable enough for this feature — no tie-break rule in the original either).

**Final score** = `round(S1+S2+...+S10 - 7.4, 2)`. Lower is better. Sort the pool ascending by this score, keep the top 50.

**Division-by-zero guard** (not present as a risk in the original because its SQL columns were never zero for pool members, but our pool construction does not itself guarantee `nbChart`/`nbGame` > 0): if `nbChart` is 0, treat every `nbChart`-denominator ratio (S4, S5, S6) as `0.0`; if `nbGame` is 0, treat S7 and S9 as `0.0`. This can only matter for a candidate with `rankMedal != 0` but no games/charts recorded, which should not occur in practice but must not crash the page.

**Caching:** 1 hour, via `Symfony\Contracts\Cache\CacheInterface`, same pattern as `LatestMessagesController`. Single cache key (`ranking_z`), not localized — the data itself (pseudos, numbers) doesn't change by locale, only the surrounding template text does.

**Translations:** full 8-locale set in `VgrCore.*.yml` (this is a front page, not a Sonata `*Admin` backoffice domain, so the CLAUDE.md 8-language rule applies, not the 2-language admin exception).

**Discoverability:** a link in the Sonata admin dashboard (`src/SharedKernel/Presentation/Resources/views/admin/dashboard.html.twig`), same pattern as the existing "Proof Validation Stats" / "FlowBoard" links.

## Global Constraints

- No Doctrine migrations. This feature needs none (all data already exists on `Player`); if that changes, the SQL goes in `migration.sql` at the project root, not a migration class.
- Project is in "final version" mode: favor the simplest correct implementation over extensibility. No new entity, no cron/Messenger precomputation — compute on request behind a 1h cache.
- Every Web (non-API) controller class carries `#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]` directly on the concrete class (CLAUDE.md rule; not inherited from an abstract parent in Symfony 8).
- CSS: Bootstrap classes only, no inline `style=`, no new SCSS partial.
- All 8 locale files get every new `VgrCore` translation key (CLAUDE.md rule for front domains).
- **Confirm with the user before any git command** (`git add`, `commit`, `push`, etc.) — do not run them unattended even though the step list below includes a "Commit" step per task.
- End of session: run `make qa` (phpcs + phpstan) and fix everything it reports before calling the work done.
- Keep `.claude/feature-status/etude-site-v6.md` current: update "Fichiers modifiés" and "État" as files are touched.

## Review Focus

- **Empty candidate pool** (no player currently satisfies `rankProof <= 100`, e.g. on a fresh/small dataset): the service must return an empty list and the template must show an empty state, not crash on `array_slice`/`usort` of an empty array or on a division. → pinned in Task 2's `testComputeReturnsEmptyArrayWhenNoCandidates` and Task 4's template empty-state markup.
- **Zero denominators** (`nbChart = 0` or `nbGame = 0` for a pool member): must yield ratio `0.0`, not a PHP division warning or `NAN`/`INF` propagating into the sort and the displayed score. → pinned in Task 2's `testComputeTreatsZeroChartOrGameCountAsZeroRatio`.
- **Non-admin and anonymous access**: a logged-in non-staff player must get 403, an anonymous visitor must be redirected to login — the page must never leak the table to either. → pinned in Task 3's two access tests.
- **Pool larger than 50**: with enough candidates, only the top 50 by final score must render/be returned — the slice must happen *after* the full sort, not truncate the candidate pool before scoring (which would silently drop legitimate top scorers). → pinned in Task 2's `testComputeKeepsOnlyTop50ByScore`.
- **Missing translation in one of the 8 locales**: a key added to `en` but forgotten in another locale is the exact mistake the CLAUDE.md rule exists to prevent, and nothing else in the stack catches it automatically. → pinned in Task 4's translation-parity verification step.

---

## Task 1: Player repository — candidate pool query

**Files:**
- Modify: `src/BoundedContext/VideoGamesRecords/Core/Infrastructure/Doctrine/Repository/PlayerRepository.php`
- Test: `tests/BoundedContext/VideoGamesRecords/Core/Integration/Infrastructure/Doctrine/Repository/PlayerRepositoryTest.php` (new file)

**Interfaces:**
- Produces: `PlayerRepository::countRankedByMedal(): int` — count of players with `rankMedal != 0`.
- Produces: `PlayerRepository::findRankingZCandidates(int $maxMedalRank): array` — returns `Player[]`, ordered by `rankMedal` ASC, where `rankMedal != 0 AND rankMedal <= $maxMedalRank AND rankProof != 0 AND rankProof <= 100`.

- [ ] **Step 1: Write the failing integration tests**

```php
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
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/BoundedContext/VideoGamesRecords/Core/Integration/Infrastructure/Doctrine/Repository/PlayerRepositoryTest.php`
Expected: FAIL — `countRankedByMedal`/`findRankingZCandidates` do not exist on `PlayerRepository`.

- [ ] **Step 3: Implement the two methods in `PlayerRepository`**

Add, following the existing `countActivePlayers()`/`createQueryBuilder('p')` style already in the file:

```php
public function countRankedByMedal(): int
{
    $qb = $this->createQueryBuilder('p')
        ->select('COUNT(p.id)')
        ->where('p.rankMedal != 0');

    return (int) $qb->getQuery()->getSingleScalarResult();
}

/**
 * @return array<Player>
 */
public function findRankingZCandidates(int $maxMedalRank): array
{
    $qb = $this->createQueryBuilder('p')
        ->where('p.rankMedal != 0')
        ->andWhere('p.rankMedal <= :maxMedalRank')
        ->andWhere('p.rankProof != 0')
        ->andWhere('p.rankProof <= 100')
        ->orderBy('p.rankMedal', 'ASC')
        ->setParameter('maxMedalRank', $maxMedalRank);

    return $qb->getQuery()->getResult();
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `php bin/phpunit tests/BoundedContext/VideoGamesRecords/Core/Integration/Infrastructure/Doctrine/Repository/PlayerRepositoryTest.php`
Expected: PASS

- [ ] **Step 5: Commit** (ask the user to confirm before running)

```bash
git add src/BoundedContext/VideoGamesRecords/Core/Infrastructure/Doctrine/Repository/PlayerRepository.php tests/BoundedContext/VideoGamesRecords/Core/Integration/Infrastructure/Doctrine/Repository/PlayerRepositoryTest.php
git commit -m "feat(core): add Ranking Z candidate-pool query to PlayerRepository"
```

---

## Task 2: Ranking Z computation service

**Files:**
- Create: `src/BoundedContext/VideoGamesRecords/Core/Application/DTO/Ranking/RankingZEntry.php`
- Create: `src/BoundedContext/VideoGamesRecords/Core/Application/Service/RankingZService.php`
- Test: `tests/BoundedContext/VideoGamesRecords/Core/Unit/Application/Service/RankingZServiceTest.php`

**Interfaces:**
- Consumes: `PlayerRepository::countRankedByMedal(): int` and `PlayerRepository::findRankingZCandidates(int $maxMedalRank): array` (Task 1).
- Produces: `RankingZEntry` readonly DTO with public properties `Player $player`, `float $s1` … `float $s10`, `float $score`.
- Produces: `RankingZService::compute(): array` returning `RankingZEntry[]`, sorted ascending by `score`, capped at 50 entries (empty array if the pool is empty).

- [ ] **Step 1: Write the failing unit tests**

```php
<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Unit\Application\Service;

use App\BoundedContext\VideoGamesRecords\Core\Application\Service\RankingZService;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RankingZServiceTest extends TestCase
{
    private PlayerRepository&MockObject $playerRepository;
    private RankingZService $service;

    protected function setUp(): void
    {
        $this->playerRepository = $this->createMock(PlayerRepository::class);
        $this->service = new RankingZService($this->playerRepository);
    }

    /**
     * @param array<string, int|float> $stats
     */
    private function makePlayer(array $stats): Player&MockObject
    {
        $player = $this->createMock(Player::class);
        $player->method('getRankMedal')->willReturn($stats['rankMedal']);
        $player->method('getRankPointChart')->willReturn($stats['rankPointChart']);
        $player->method('getRankBadge')->willReturn($stats['rankBadge']);
        $player->method('getNbChartProven')->willReturn($stats['nbChartProven']);
        $player->method('getNbChart')->willReturn($stats['nbChart']);
        $player->method('getChartRank0')->willReturn($stats['chartRank0']);
        $player->method('getChartRank1')->willReturn($stats['chartRank1']);
        $player->method('getChartRank2')->willReturn($stats['chartRank2']);
        $player->method('getChartRank3')->willReturn($stats['chartRank3']);
        $player->method('getNbMasterBadge')->willReturn($stats['nbMasterBadge']);
        $player->method('getNbGame')->willReturn($stats['nbGame']);
        $player->method('getAverageGameRank')->willReturn($stats['averageGameRank']);
        $player->method('getPointGame')->willReturn($stats['pointGame']);
        $player->method('getRankPointGame')->willReturn($stats['rankPointGame']);

        return $player;
    }

    public function testComputeRanksDominantCandidateFirst(): void
    {
        $a = $this->makePlayer([
            'rankMedal' => 1, 'rankPointChart' => 10, 'rankBadge' => 10,
            'nbChartProven' => 90, 'nbChart' => 100,
            'chartRank0' => 50, 'chartRank1' => 10, 'chartRank2' => 5, 'chartRank3' => 5,
            'nbMasterBadge' => 10, 'nbGame' => 20,
            'averageGameRank' => 1.0, 'pointGame' => 1000, 'rankPointGame' => 5,
        ]);
        $b = $this->makePlayer([
            'rankMedal' => 2, 'rankPointChart' => 20, 'rankBadge' => 20,
            'nbChartProven' => 50, 'nbChart' => 100,
            'chartRank0' => 30, 'chartRank1' => 5, 'chartRank2' => 2, 'chartRank3' => 2,
            'nbMasterBadge' => 5, 'nbGame' => 20,
            'averageGameRank' => 2.0, 'pointGame' => 500, 'rankPointGame' => 10,
        ]);
        $c = $this->makePlayer([
            'rankMedal' => 3, 'rankPointChart' => 30, 'rankBadge' => 30,
            'nbChartProven' => 10, 'nbChart' => 100,
            'chartRank0' => 10, 'chartRank1' => 1, 'chartRank2' => 1, 'chartRank3' => 1,
            'nbMasterBadge' => 1, 'nbGame' => 20,
            'averageGameRank' => 3.0, 'pointGame' => 100, 'rankPointGame' => 15,
        ]);

        $this->playerRepository->method('countRankedByMedal')->willReturn(3);
        $this->playerRepository->method('findRankingZCandidates')->willReturn([$a, $b, $c]);

        $result = $this->service->compute();

        $this->assertCount(3, $result);
        $this->assertSame($a, $result[0]->player);
        $this->assertSame($b, $result[1]->player);
        $this->assertSame($c, $result[2]->player);
        $this->assertSame(1.0, $result[0]->s1);
        $this->assertSame(1.0, $result[0]->s4, 'highest proof ratio must get local rank 1');
        $this->assertSame(2.6, $result[0]->score);
        $this->assertSame(12.6, $result[1]->score);
        $this->assertSame(22.6, $result[2]->score);
    }

    public function testComputeLocalRanksFollowRatioNotGlobalRank(): void
    {
        // X has the better global ranks everywhere, but Y has the better proof ratio.
        $x = $this->makePlayer([
            'rankMedal' => 1, 'rankPointChart' => 1, 'rankBadge' => 1,
            'nbChartProven' => 10, 'nbChart' => 100, // ratio 0.1 (worse)
            'chartRank0' => 1, 'chartRank1' => 0, 'chartRank2' => 0, 'chartRank3' => 0,
            'nbMasterBadge' => 1, 'nbGame' => 10,
            'averageGameRank' => 1.0, 'pointGame' => 10, 'rankPointGame' => 1,
        ]);
        $y = $this->makePlayer([
            'rankMedal' => 2, 'rankPointChart' => 2, 'rankBadge' => 2,
            'nbChartProven' => 90, 'nbChart' => 100, // ratio 0.9 (better)
            'chartRank0' => 1, 'chartRank1' => 0, 'chartRank2' => 0, 'chartRank3' => 0,
            'nbMasterBadge' => 1, 'nbGame' => 10,
            'averageGameRank' => 2.0, 'pointGame' => 10, 'rankPointGame' => 2,
        ]);

        $this->playerRepository->method('countRankedByMedal')->willReturn(2);
        $this->playerRepository->method('findRankingZCandidates')->willReturn([$x, $y]);

        $result = $this->service->compute();

        $byPlayer = static fn ($entry) => $entry->player;
        $xEntry = $result[0]->player === $x ? $result[0] : $result[1];
        $yEntry = $result[0]->player === $y ? $result[0] : $result[1];

        $this->assertSame(2.0, $xEntry->s4, 'X has the worse proof ratio: local rank 2');
        $this->assertSame(1.0, $yEntry->s4, 'Y has the better proof ratio: local rank 1');
    }

    public function testComputeTreatsZeroChartOrGameCountAsZeroRatio(): void
    {
        $player = $this->makePlayer([
            'rankMedal' => 1, 'rankPointChart' => 1, 'rankBadge' => 1,
            'nbChartProven' => 0, 'nbChart' => 0,
            'chartRank0' => 0, 'chartRank1' => 0, 'chartRank2' => 0, 'chartRank3' => 0,
            'nbMasterBadge' => 0, 'nbGame' => 0,
            'averageGameRank' => 1.0, 'pointGame' => 0, 'rankPointGame' => 1,
        ]);

        $this->playerRepository->method('countRankedByMedal')->willReturn(1);
        $this->playerRepository->method('findRankingZCandidates')->willReturn([$player]);

        $result = $this->service->compute();

        $this->assertSame(1.0, $result[0]->s4);
        $this->assertSame(1.0, $result[0]->s7);
        $this->assertSame(1.0, $result[0]->s9);
    }

    public function testComputeReturnsEmptyArrayWhenNoCandidates(): void
    {
        $this->playerRepository->method('countRankedByMedal')->willReturn(0);
        $this->playerRepository->method('findRankingZCandidates')->willReturn([]);

        $this->assertSame([], $this->service->compute());
    }

    public function testComputeKeepsOnlyTop50ByScore(): void
    {
        $players = [];
        for ($i = 1; $i <= 60; $i++) {
            $players[] = $this->makePlayer([
                'rankMedal' => $i, 'rankPointChart' => $i, 'rankBadge' => $i,
                'nbChartProven' => 100 - $i, 'nbChart' => 100,
                'chartRank0' => 1, 'chartRank1' => 0, 'chartRank2' => 0, 'chartRank3' => 0,
                'nbMasterBadge' => 1, 'nbGame' => 10,
                'averageGameRank' => (float) $i, 'pointGame' => 10, 'rankPointGame' => $i,
            ]);
        }
        // The 60th (last) candidate actually has the best possible stats. If the
        // implementation ever sliced the candidate array to 50 before scoring/sorting,
        // this candidate would be dropped and this assertion would fail.
        $players[59] = $this->makePlayer([
            'rankMedal' => 1, 'rankPointChart' => 1, 'rankBadge' => 1,
            'nbChartProven' => 99, 'nbChart' => 100,
            'chartRank0' => 1, 'chartRank1' => 0, 'chartRank2' => 0, 'chartRank3' => 0,
            'nbMasterBadge' => 1, 'nbGame' => 10,
            'averageGameRank' => 1.0, 'pointGame' => 10, 'rankPointGame' => 1,
        ]);

        $this->playerRepository->method('countRankedByMedal')->willReturn(60);
        $this->playerRepository->method('findRankingZCandidates')->willReturn($players);

        $result = $this->service->compute();

        $this->assertCount(50, $result);
        $this->assertSame(
            $players[59],
            $result[0]->player,
            'the best-scoring candidate must survive even though it was last in the candidate list'
        );
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/BoundedContext/VideoGamesRecords/Core/Unit/Application/Service/RankingZServiceTest.php`
Expected: FAIL — `RankingZService` does not exist.

- [ ] **Step 3: Implement `RankingZEntry` in `src/BoundedContext/VideoGamesRecords/Core/Application/DTO/Ranking/RankingZEntry.php`**

```php
final readonly class RankingZEntry
{
    public function __construct(
        public Player $player,
        public float $s1,
        public float $s2,
        public float $s3,
        public float $s4,
        public float $s5,
        public float $s6,
        public float $s7,
        public float $s8,
        public float $s9,
        public float $s10,
        public float $score,
    ) {
    }
}
```

(Namespace `App\BoundedContext\VideoGamesRecords\Core\Application\DTO\Ranking`, `use ...Domain\Entity\Player`, `declare(strict_types=1)`.)

- [ ] **Step 4: Implement `RankingZService::compute(): array` in `src/BoundedContext/VideoGamesRecords/Core/Application/Service/RankingZService.php`**

Constructor takes `PlayerRepository $playerRepository` (autowired). Algorithm for `compute()`:

1. `$count = $this->playerRepository->countRankedByMedal();` if `$count === 0`, return `[]`.
2. `$maxMedalRank = (int) ceil(sqrt($count));`
3. `$candidates = $this->playerRepository->findRankingZCandidates($maxMedalRank);` if empty, return `[]`.
4. For each candidate, compute the raw ratios used by S4/S5/S6/S7/S9 (dividing by `nbChart` or `nbGame`, substituting `0.0` per the zero-denominator rule above), and the 5 global values (S1/S2/S3/S8/S10) from the formulas in the Design table. Keep these per-candidate in an array keyed by the candidate's position (or spl_object_id) so step 5 can look them back up.
5. For each of the 4 `nbChart`-ratios and the 1 `nbGame`-ratio used by S4/S5/S6/S7/S9: sort the candidates by that raw ratio descending, and assign local rank = 1-based position in that sort.
6. Build one `RankingZEntry` per candidate with all 10 sub-scores and `score = round($s1+...+$s10 - 7.4, 2)`.
7. `usort` the entries ascending by `score`.
8. Return `array_slice($entries, 0, 50)`.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php bin/phpunit tests/BoundedContext/VideoGamesRecords/Core/Unit/Application/Service/RankingZServiceTest.php`
Expected: PASS

- [ ] **Step 6: Commit** (ask the user to confirm before running)

```bash
git add src/BoundedContext/VideoGamesRecords/Core/Application/DTO/Ranking/RankingZEntry.php src/BoundedContext/VideoGamesRecords/Core/Application/Service/RankingZService.php tests/BoundedContext/VideoGamesRecords/Core/Unit/Application/Service/RankingZServiceTest.php
git commit -m "feat(core): add RankingZService computing the composite Ranking Z score"
```

---

## Task 3: Controller with staff-only access

**Files:**
- Create: `src/BoundedContext/VideoGamesRecords/Core/Presentation/Web/Controller/Ranking/RankingZController.php`
- Test: `tests/BoundedContext/VideoGamesRecords/Core/Functional/Web/RankingZControllerTest.php`

**Interfaces:**
- Consumes: `RankingZService::compute(): array` (Task 2), `UserProvider::getPlayer(): ?Player` (existing, `App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Security\UserProvider`), `Symfony\Contracts\Cache\CacheInterface` (autowired, same as `LatestMessagesController`).
- Produces: route `vgr_ranking_z` at `/{_locale}/ranking/z`, rendering `@VideoGamesRecordsCore/ranking/ranking_z.html.twig` with variable `entries` (a `RankingZEntry[]`, possibly empty), computed through a 1h cache (key `ranking_z`).

- [ ] **Step 1: Write the failing functional tests**

```php
<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Web;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerStatusEnum;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use Doctrine\ORM\EntityManagerInterface;

class RankingZControllerTest extends AbstractWebFunctionalTestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/en/ranking/z');

        $this->assertResponseRedirects();
        $this->assertStringContainsString('login', $this->client->getResponse()->headers->get('Location') ?? '');
    }

    public function testNonAdminPlayerGetsForbidden(): void
    {
        $user = $this->getPlayerUser();
        $this->client->loginUser($user, 'user');

        $this->client->request('GET', '/en/ranking/z');

        $this->assertResponseStatusCodeSame(403);
    }

    public function testAdminPlayerSeesThePage(): void
    {
        $user = $this->getPlayerUser();

        /** @var PlayerRepository $playerRepository */
        $playerRepository = static::getContainer()->get(PlayerRepository::class);
        $player = $playerRepository->getPlayerFromUser($user);
        $this->assertInstanceOf(Player::class, $player);
        $player->setStatus(PlayerStatusEnum::ADMINISTRATOR);

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->flush();

        $this->client->loginUser($user, 'user');
        $this->client->request('GET', '/en/ranking/z');

        $this->assertResponseIsSuccessful();
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/BoundedContext/VideoGamesRecords/Core/Functional/Web/RankingZControllerTest.php`
Expected: FAIL — route `vgr_ranking_z` does not exist (404), or class not found.

- [ ] **Step 3: Implement `RankingZController` in `src/BoundedContext/VideoGamesRecords/Core/Presentation/Web/Controller/Ranking/RankingZController.php`**

Follow the `MyProofs` pattern (`App\BoundedContext\VideoGamesRecords\Proof\Presentation\Web\Controller\Player\MyProofs`): `extends AbstractController`, class-level `#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]`, constructor takes `UserProvider $userProvider`, `RankingZService $rankingZService` and `CacheInterface $cache` (all autowired). Method, caching the computed entries for 1h the way `LatestMessagesController` caches its rendered output:

```php
private const string CACHE_KEY = 'ranking_z';

#[Route('/ranking/z', name: 'vgr_ranking_z')]
#[IsGranted('ROLE_USER')]
public function __invoke(): Response
{
    $player = $this->userProvider->getPlayer();

    if ($player === null || !$player->isAdmin()) {
        throw $this->createAccessDeniedException();
    }

    $entries = $this->cache->get(self::CACHE_KEY, function (ItemInterface $item) {
        $item->expiresAfter(3600);

        return $this->rankingZService->compute();
    });

    return $this->render('@VideoGamesRecordsCore/ranking/ranking_z.html.twig', [
        'entries' => $entries,
    ]);
}
```

- [ ] **Step 4: Create a minimal placeholder template so the functional tests can pass**

`src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/views/ranking/ranking_z.html.twig`:

```twig
{% extends '@SharedKernel/base.html.twig' %}
{% block body %}<div class="container py-4"></div>{% endblock %}
```

(Task 4 replaces this with the real table + translations.)

- [ ] **Step 5: Run tests to verify they pass**

Run: `php bin/phpunit tests/BoundedContext/VideoGamesRecords/Core/Functional/Web/RankingZControllerTest.php`
Expected: PASS

- [ ] **Step 6: Commit** (ask the user to confirm before running)

```bash
git add src/BoundedContext/VideoGamesRecords/Core/Presentation/Web/Controller/Ranking/RankingZController.php src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/views/ranking/ranking_z.html.twig tests/BoundedContext/VideoGamesRecords/Core/Functional/Web/RankingZControllerTest.php
git commit -m "feat(core): add staff-only Ranking Z controller and route"
```

---

## Task 4: Table template, 8-locale translations, admin dashboard link

**Files:**
- Modify: `src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/views/ranking/ranking_z.html.twig`
- Modify: `src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/translations/VgrCore.en.yml`
- Modify: `src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/translations/VgrCore.fr.yml`
- Modify: `src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/translations/VgrCore.de.yml`
- Modify: `src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/translations/VgrCore.es.yml`
- Modify: `src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/translations/VgrCore.it.yml`
- Modify: `src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/translations/VgrCore.ja.yml`
- Modify: `src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/translations/VgrCore.pt_BR.yml`
- Modify: `src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/translations/VgrCore.zh_CN.yml`
- Modify: `src/SharedKernel/Presentation/Resources/views/admin/dashboard.html.twig`

**Interfaces:**
- Consumes: `entries` (`RankingZEntry[]`) passed by `RankingZController` (Task 3); each entry exposes `player` (use the existing `component('player_link', {player: entry.player, ...})` seen in `top_ranking.html.twig`), `s1`..`s10`, `score`.
- Consumes: route name `vgr_ranking_z` (Task 3) for the dashboard link's `path()`.

- [ ] **Step 1: Add the `ranking_z` key block to `VgrCore.en.yml`**

Insert near the existing `top_ranking:` block, with this English content (other 7 files get the same structure translated):

```yaml
ranking_z:
  title: Ranking Z
  page_title: Ranking Z - Video Games Records
  meta_description: Composite ranking blending medals, points, badges and proof ratios into a single score.
  intro: Experimental composite ranking reserved for staff. Lower total score is better.
  columns:
    rank: Rank
    player: Player
    s1: Medals
    s2: Points
    s3: Badges
    s4: Proof ratio
    s5: Platinum ratio
    s6: Medal ratio
    s7: Master Badge ratio
    s8: Avg. game rank
    s9: Points/game ratio
    s10: Game points
    score: Z score
  legend:
    s1: "S1: medal ranking rank. Minimum: 1"
    s2: "S2: points ranking rank / 10. Minimum: 0.1"
    s3: "S3: badge ranking rank / 10. Minimum: 0.1"
    s4: "S4: local rank (within the candidate pool) on the proof ratio. Minimum: 1"
    s5: "S5: local rank on the platinum ratio. Minimum: 1"
    s6: "S6: local rank on the medal ratio (gold/silver/bronze). Minimum: 1"
    s7: "S7: local rank on the Master Badge ratio. Minimum: 1"
    s8: "S8: average rank across all games, rounded to 2 decimals. Minimum: 1"
    s9: "S9: local rank on the game-points-per-game ratio. Minimum: 1"
    s10: "S10: game points ranking rank / 5. Minimum: 0.2"
    score: "Z score: sum of S1 to S10, minus 7.4"
  no_candidates: No eligible candidates found for Ranking Z.
```

- [ ] **Step 2: Add the same `ranking_z` key structure, translated, to the other 7 locale files**

`VgrCore.fr.yml`, `VgrCore.de.yml`, `VgrCore.es.yml`, `VgrCore.it.yml`, `VgrCore.ja.yml`, `VgrCore.pt_BR.yml`, `VgrCore.zh_CN.yml` — same keys as Step 1, values translated to each language, same column/legend semantics.

- [ ] **Step 3: Verify key parity across the 8 files**

Run:
```bash
for f in src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/translations/VgrCore.*.yml; do
  php -r '$y = yaml_parse_file($argv[1]); echo $argv[1] . ": " . implode(",", array_keys($y["ranking_z"] ?? [])) . "\n";' "$f"
done
```
Expected: every line lists the same comma-separated key set (`title,page_title,meta_description,intro,columns,legend,no_candidates`) — a short or missing list on any file means that file is missing the block.

- [ ] **Step 4: Build the real template in `ranking_z.html.twig`**

Replace the Task 3 placeholder, following `top_ranking.html.twig`'s structure (`{% extends '@SharedKernel/base.html.twig' %}`, `{% trans_default_domain 'VgrCore' %}`, `{% block title %}`/`{% block meta_description %}` using the new keys, a Bootstrap `card`/`table table-hover` with columns Rank / Player (`component('player_link', {player: entry.player, bold: false, showTeam: false, showCountry: true, showAvatar: true})`) / S1..S10 / Z score, each `<th>` using `'ranking_z.columns.sX'|trans`, a `<tfoot>` legend row per `'ranking_z.legend.sX'|trans`, and the `{% else %}` empty-state card using `'ranking_z.no_candidates'|trans` when `entries` is empty — mirroring `top_ranking.html.twig`'s own empty-state block).

- [ ] **Step 5: Add the staff dashboard link**

In `src/SharedKernel/Presentation/Resources/views/admin/dashboard.html.twig`, next to the existing "Proof Validation Stats" / "FlowBoard" buttons, add:

```twig
<a href="{{ path('vgr_ranking_z') }}" class="btn btn-default">
    <i class="fa fa-balance-scale"></i> Ranking Z
</a>
```

- [ ] **Step 6: Re-run the Task 3 functional tests plus a quick manual smoke check**

Run: `php bin/phpunit tests/BoundedContext/VideoGamesRecords/Core/Functional/Web/RankingZControllerTest.php`
Expected: still PASS (the richer template must not break the 200/403/redirect assertions).

- [ ] **Step 7: Commit** (ask the user to confirm before running)

```bash
git add src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/views/ranking/ranking_z.html.twig src/BoundedContext/VideoGamesRecords/Core/Presentation/Resources/translations/VgrCore.*.yml src/SharedKernel/Presentation/Resources/views/admin/dashboard.html.twig
git commit -m "feat(core): add Ranking Z table template, 8-locale translations and dashboard link"
```

---

## Task 5: Quality gate and feature tracking wrap-up

**Files:**
- Modify: `.claude/feature-status/etude-site-v6.md`

**Interfaces:**
- Consumes: nothing new — this task only verifies and documents the work of Tasks 1-4.

- [ ] **Step 1: Run the full project test suite for the touched areas**

Run: `php bin/phpunit tests/BoundedContext/VideoGamesRecords/Core`
Expected: PASS (no regression in the wider Core test suite).

- [ ] **Step 2: Run `make qa`**

Run: `make qa`
Expected: phpcs and phpstan both exit clean. Fix any reported issue in the new files (common culprits: missing return-type docblocks on the DTO/service, unused imports) and re-run until clean.

- [ ] **Step 3: Update `.claude/feature-status/etude-site-v6.md`**

Add the new files to "Fichiers modifiés" (the 2 repository methods, the DTO, the service, the controller, the template, the 8 translation files, the dashboard link, and the 3 new test files) and mark the Ranking Z implementation as done in "État", alongside the existing study notes already in that file.

- [ ] **Step 4: Commit** (ask the user to confirm before running)

```bash
git add .claude/feature-status/etude-site-v6.md
git commit -m "docs: mark Ranking Z implementation as complete in feature status"
```
