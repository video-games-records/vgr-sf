<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Badge\Integration\Infrastructure\Doctrine\Repository;

use App\BoundedContext\VideoGamesRecords\Badge\Domain\ValueObject\BadgeType;
use App\BoundedContext\VideoGamesRecords\Badge\Infrastructure\Doctrine\Repository\PlayerBadgeRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Badge\Factory\BadgeFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use App\BoundedContext\VideoGamesRecords\Badge\Domain\Event\PlayerMasterBadgeLost;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\GameStatus;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\GameFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;

class PlayerBadgeRepositoryTest extends KernelTestCase
{
    use Factories;

    private PlayerBadgeRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $repository = static::getContainer()->get(PlayerBadgeRepository::class);
        $this->assertInstanceOf(PlayerBadgeRepository::class, $repository);
        $this->repository = $repository;
    }

    public function testAssignSimpleBadgesAssignsOnlyReachedThresholds(): void
    {
        BadgeFactory::new()->withType(BadgeType::DON)->withValue(10)->create();
        BadgeFactory::new()->withType(BadgeType::DON)->withValue(50)->create();
        BadgeFactory::new()->withType(BadgeType::DON)->withValue(100)->create();
        $player = PlayerFactory::new()->with(['donation' => 60])->create();

        $assigned = $this->repository->assignSimpleBadges($player, BadgeType::DON, 60);

        $this->assertSame(2, $assigned);
        $this->assertCount(2, $this->repository->getDonationBadgesDataForPlayer($player));
    }

    public function testAssignSimpleBadgesIsIdempotent(): void
    {
        BadgeFactory::new()->withType(BadgeType::DON)->withValue(10)->create();
        $player = PlayerFactory::new()->with(['donation' => 10])->create();

        $this->repository->assignSimpleBadges($player, BadgeType::DON, 10);
        $assignedAgain = $this->repository->assignSimpleBadges($player, BadgeType::DON, 10);

        $this->assertSame(0, $assignedAgain);
        $this->assertCount(1, $this->repository->getDonationBadgesDataForPlayer($player));
    }

    public function testAssignSimpleBadgesIgnoresOtherBadgeTypes(): void
    {
        BadgeFactory::new()->connection()->withValue(10)->create();
        $player = PlayerFactory::new()->with(['donation' => 60])->create();

        $assigned = $this->repository->assignSimpleBadges($player, BadgeType::DON, 60);

        $this->assertSame(0, $assigned);
    }

    public function testSpecialBadgesGatherEverySpecialTypeExceptCountry(): void
    {
        $player = PlayerFactory::new()->create();
        $types = [BadgeType::VGR_SPECIAL_CUP, BadgeType::INSCRIPTION, BadgeType::SPECIAL_WEBMASTER, BadgeType::DON];
        foreach ($types as $type) {
            BadgeFactory::new()->withType($type)->withValue(0)->create();
            $this->repository->assignSimpleBadges($player, $type, 0);
        }
        BadgeFactory::new()->withType(BadgeType::VGR_SPECIAL_COUNTRY)->withValue(0)->create();
        $this->repository->assignSimpleBadges($player, BadgeType::VGR_SPECIAL_COUNTRY, 0);

        $types = array_values(array_unique(array_map(
            static fn(array $badge): string => $badge['badgeType']->value,
            $this->repository->getSpecialBadgesDataForPlayer($player)
        )));

        $this->assertEqualsCanonicalizing(['VgrSpecialCup', 'Inscription', 'SpecialWebmaster'], $types);
    }

    #[TestWith([GameStatus::ACTIVE, 1])]
    #[TestWith([GameStatus::INACTIVE, 0])]
    public function testLosingAMasterBadgeIsOnlyNotifiedForAnActiveGame(GameStatus $status, int $expected): void
    {
        $dispatcher = static::getContainer()->get(EventDispatcherInterface::class);
        $this->assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $lost = 0;
        $dispatcher->addListener(PlayerMasterBadgeLost::class, static function (PlayerMasterBadgeLost $event) use (&$lost): void {
            $lost++;
            $event->stopPropagation();
        }, 1000);

        $game = GameFactory::new()->withStatus($status->value)->create();
        $holder = PlayerFactory::new()->create();
        $this->repository->updateBadge([(int) $holder->getId() => 0], $game->getBadge(), $game);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);
        $em->flush();

        $this->repository->updateBadge([], $game->getBadge(), $game);

        $this->assertSame($expected, $lost);
    }
}
