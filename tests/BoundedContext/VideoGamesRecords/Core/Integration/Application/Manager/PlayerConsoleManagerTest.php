<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Integration\Application\Manager;

use App\BoundedContext\VideoGamesRecords\Core\Application\Manager\PlayerConsoleManager;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Platform;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerConsole;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerConsoleRepository;
use App\SharedKernel\Infrastructure\FileSystem\Manager\PictureUploadManager;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlatformFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerConsoleFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Test\Factories;

class PlayerConsoleManagerTest extends KernelTestCase
{
    use Factories;

    private PlayerConsoleManager $manager;
    private PlayerConsoleRepository $repository;
    private FilesystemOperator $storage;

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $repository = static::getContainer()->get(PlayerConsoleRepository::class);
        $this->assertInstanceOf(PlayerConsoleRepository::class, $repository);
        $this->repository = $repository;

        $storage = static::getContainer()->get('picture.storage');
        $this->assertInstanceOf(FilesystemOperator::class, $storage);
        $this->storage = $storage;
        $this->storage->deleteDirectory('player-console');

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);
        $this->manager = new PlayerConsoleManager(
            $em,
            $this->repository,
            new PictureUploadManager($this->storage),
            new NullLogger()
        );
    }

    protected function tearDown(): void
    {
        $this->storage->deleteDirectory('player-console');
        array_map(unlink(...), array_filter($this->temporaryFiles, is_file(...)));
        parent::tearDown();
    }

    public function testAddAppendsAtTheEnd(): void
    {
        $player = PlayerFactory::createOne();
        $first = $this->newConsole($player);
        $second = $this->newConsole($player);

        $this->manager->add($first, null);
        $this->manager->add($second, null);

        $this->assertSame([$first->getId(), $second->getId()], $this->orderedIds($player));
        $this->assertSame([1, 2], [$first->getPosition(), $second->getPosition()]);
    }

    public function testAddStoresThePictureUnderAGeneratedName(): void
    {
        $player = PlayerFactory::createOne();
        $console = $this->newConsole($player);

        $this->manager->add($console, $this->createPicture());

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}\.png$/', (string) $console->getPicture());
        $this->assertSame([$console->getPicture()], $this->storedPictures($player));
    }

    public function testAddTwiceTheSamePlatformLeavesNoOrphanFile(): void
    {
        $player = PlayerFactory::createOne();
        $platform = PlatformFactory::new()->active()->create();
        $console = $this->newConsole($player, $platform);
        $this->manager->add($console, $this->createPicture());

        try {
            $this->manager->add($this->newConsole($player, $platform), $this->createPicture());
            $this->fail('The unique constraint should have been violated.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame([$console->getPicture()], $this->storedPictures($player));
        }
    }

    public function testUpdateReplacesThePicture(): void
    {
        $player = PlayerFactory::createOne();
        $console = $this->newConsole($player);
        $this->manager->add($console, $this->createPicture());
        $oldPicture = $console->getPicture();

        $this->manager->update($console, $this->createPicture(), true);

        $this->assertNotNull($console->getPicture());
        $this->assertNotSame($oldPicture, $console->getPicture());
        $this->assertSame([$console->getPicture()], $this->storedPictures($player));
    }

    public function testUpdateRemovesThePicture(): void
    {
        $player = PlayerFactory::createOne();
        $console = $this->newConsole($player);
        $this->manager->add($console, $this->createPicture());

        $this->manager->update($console, null, true);

        $this->assertNull($console->getPicture());
        $this->assertSame([], $this->storedPictures($player));
    }

    public function testUpdateKeepsThePictureByDefault(): void
    {
        $player = PlayerFactory::createOne();
        $console = $this->newConsole($player);
        $this->manager->add($console, $this->createPicture());

        $this->manager->update($console->setComment('New comment'), null, false);

        $this->assertSame([$console->getPicture()], $this->storedPictures($player));
    }

    public function testRemoveDeletesThePictureAndRenumbers(): void
    {
        $player = PlayerFactory::createOne();
        $consoles = [$this->newConsole($player), $this->newConsole($player), $this->newConsole($player)];
        $this->manager->add($consoles[0], null);
        $this->manager->add($consoles[1], $this->createPicture());
        $this->manager->add($consoles[2], null);

        $this->manager->remove($consoles[1]);

        $this->assertSame([$consoles[0]->getId(), $consoles[2]->getId()], $this->orderedIds($player));
        $this->assertSame([1, 2], [$consoles[0]->getPosition(), $consoles[2]->getPosition()]);
        $this->assertSame([], $this->storedPictures($player));
    }

    public function testReorder(): void
    {
        $player = PlayerFactory::createOne();
        [$a, $b, $c] = $this->createThreeConsoles($player);

        $this->manager->reorder($player, [$c, $a, $b]);

        $this->assertSame([$c, $a, $b], $this->orderedIds($player));
    }

    /**
     * @param callable(int, int, int, int): list<int> $buildIds
     */
    #[DataProvider('invalidOrders')]
    public function testReorderRejectsAnInvalidList(callable $buildIds): void
    {
        $player = PlayerFactory::createOne();
        [$a, $b, $c] = $this->createThreeConsoles($player);
        $foreign = (int) PlayerConsoleFactory::createOne()->getId();

        try {
            $this->manager->reorder($player, $buildIds($a, $b, $c, $foreign));
            $this->fail('The order should have been rejected.');
        } catch (InvalidArgumentException) {
            $this->assertSame([$a, $b, $c], $this->orderedIds($player));
        }
    }

    /**
     * @return iterable<string, array{callable(int, int, int, int): list<int>}>
     */
    public static function invalidOrders(): iterable
    {
        yield 'missing id' => [static fn (int $a, int $b, int $c, int $foreign): array => [$c, $a]];
        yield 'duplicated id' => [static fn (int $a, int $b, int $c, int $foreign): array => [$c, $a, $b, $a]];
        yield 'duplicate hiding a missing id' => [
            static fn (int $a, int $b, int $c, int $foreign): array => [$c, $a, $a],
        ];
        yield 'id of another player' => [
            static fn (int $a, int $b, int $c, int $foreign): array => [$c, $b, $foreign],
        ];
    }

    private function newConsole(Player $player, ?Platform $platform = null): PlayerConsole
    {
        return (new PlayerConsole())
            ->setPlayer($player)
            ->setPlatform($platform ?? PlatformFactory::new()->active()->create());
    }

    /**
     * @return array{int, int, int}
     */
    private function createThreeConsoles(Player $player): array
    {
        $create = static fn (int $position): int => (int) PlayerConsoleFactory::createOne([
            'player' => $player,
            'position' => $position,
        ])->getId();

        return [$create(1), $create(2), $create(3)];
    }

    /**
     * @return list<int|null>
     */
    private function orderedIds(Player $player): array
    {
        return array_map(
            static fn (PlayerConsole $console): ?int => $console->getId(),
            $this->repository->findByPlayer($player)
        );
    }

    /**
     * @return list<string>
     */
    private function storedPictures(Player $player): array
    {
        $names = [];
        foreach ($this->storage->listContents('player-console/' . $player->getId()) as $file) {
            $names[] = basename($file->path());
        }

        return $names;
    }

    private function createPicture(): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'console');
        imagepng(imagecreatetruecolor(10, 10), $path);
        $this->temporaryFiles[] = $path;

        return new UploadedFile($path, 'console.png', test: true);
    }
}
