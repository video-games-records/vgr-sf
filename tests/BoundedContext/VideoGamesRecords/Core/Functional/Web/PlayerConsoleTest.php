<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Web;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Platform;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerConsole;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerConsoleRepository;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlatformFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerConsoleFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;

class PlayerConsoleTest extends AbstractWebFunctionalTestCase
{
    private const string URL = '/en/my-consoles';

    private Player $player;

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $user = $this->getPlayerUser();
        $playerRepository = self::getContainer()->get(PlayerRepository::class);
        $this->assertInstanceOf(PlayerRepository::class, $playerRepository);
        $player = $playerRepository->getPlayerFromUser($user);
        $this->assertInstanceOf(Player::class, $player);
        $this->player = $player;
    }

    protected function tearDown(): void
    {
        $storage = self::getContainer()->get('picture.storage');
        $this->assertInstanceOf(FilesystemOperator::class, $storage);
        $storage->deleteDirectory('player-console');
        array_map(unlink(...), array_filter($this->temporaryFiles, is_file(...)));
        parent::tearDown();
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', self::URL);

        $this->assertResponseRedirects();
        $this->assertStringContainsString('login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAddConsoleWithCommentAndPicture(): void
    {
        $platform = $this->createPlatform('Test Console');
        $form = $this->openAddForm();
        $form['player_console[platform]'] = (string) $platform->getId();
        $form['player_console[comment]'] = 'Bought in 1998';
        $this->attachPicture($form, $this->createPng());

        $this->client->submit($form);

        $this->assertResponseRedirects(self::URL);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[data-console-id]', 'Test Console');
        $this->assertSelectorTextContains('[data-console-id]', 'Bought in 1998');
        $this->assertSelectorExists('[data-console-id] img[src*="/player-console/' . $this->player->getId() . '/"]');
    }

    public function testAddWithoutPlatformIsRejected(): void
    {
        $this->client->submit($this->openAddForm());

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame([], $this->consoles());
    }

    public function testOwnedPlatformIsNotOffered(): void
    {
        $platform = $this->createPlatform('Test Console');
        $this->createConsole(1, $platform);
        $form = $this->openAddForm();
        $this->assertSelectorNotExists('option[value="' . $platform->getId() . '"]');

        $form->disableValidation();
        $form['player_console[platform]'] = (string) $platform->getId();
        $this->client->submit($form);

        $this->assertResponseStatusCodeSame(422);
        $this->assertCount(1, $this->consoles());
    }

    #[DataProvider('invalidPictures')]
    public function testInvalidPictureIsRejected(string $content, string $extension, string $message): void
    {
        $platform = $this->createPlatform('Test Console');
        $form = $this->openAddForm();
        $form['player_console[platform]'] = (string) $platform->getId();
        $this->attachPicture($form, $this->createFile($content, $extension));

        $this->client->submit($form);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.invalid-feedback', $message);
        $this->assertSame([], $this->consoles());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidPictures(): iterable
    {
        $gif = (string) base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true);
        yield 'gif' => [$gif, 'gif', 'Only JPG and PNG images are accepted.'];
        yield 'text renamed to png' => ['not an image', 'png', 'Only JPG and PNG images are accepted.'];
        yield 'truncated png' => [substr(self::pngContent(), 0, 60), 'png', 'This image cannot be read.'];
        yield 'truncated jpeg' => [
            substr(self::jpegContent(), 0, intdiv(strlen(self::jpegContent()), 2)),
            'jpg',
            'This image cannot be read.',
        ];
        yield 'huge dimensions' => [
            self::pngHeader(20_000, 20_000),
            'png',
            'The dimensions of this image are too large.',
        ];
        yield 'over 5 MB' => [self::pngContent() . str_repeat("\0", 5_000_001), 'png', 'The photo must not exceed 5 MB.'];
    }

    public function testEditChangesCommentAndRemovesPicture(): void
    {
        $console = $this->createConsole(1, $this->createPlatform('Test Console'), 'Old comment', 'photo.png');
        $id = (int) $console->getId();
        $this->client->loginUser($this->getPlayerUser(), 'user');

        $this->client->request('GET', self::URL . '/' . $id . '/edit');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('[name="player_console[platform]"]');
        $form = $this->client->getCrawler()->filter('form[name="player_console"]')->form();
        $form['player_console[comment]'] = 'New comment';
        $form['player_console[removePicture]'] = '1';
        $this->client->submit($form);

        $this->assertResponseRedirects(self::URL);
        $consoles = $this->consoles();
        $this->assertCount(1, $consoles);
        $this->assertSame('New comment', $consoles[0]->getComment());
        $this->assertNull($consoles[0]->getPicture());
    }

    public function testRemoveConsole(): void
    {
        $this->createConsole(1);
        $this->openPage();

        $this->client->submit($this->client->getCrawler()->filter('form[action$="/remove"]')->form());

        $this->assertResponseRedirects(self::URL);
        $this->assertSame([], $this->consoles());
    }

    public function testRemoveWithBadTokenDoesNothing(): void
    {
        $id = (int) $this->createConsole(1)->getId();
        $this->openPage();

        $this->client->request('POST', self::URL . '/' . $id . '/remove', ['_token' => 'bad']);

        $this->assertResponseRedirects(self::URL);
        $this->assertCount(1, $this->consoles());
    }

    public function testReorder(): void
    {
        $first = (int) $this->createConsole(1)->getId();
        $second = (int) $this->createConsole(2)->getId();

        $this->reorder([$second, $first], $this->openPageAndGetReorderToken());

        $this->assertResponseStatusCodeSame(204);
        $this->assertSame([$second, $first], $this->consoleIds());
    }

    public function testReorderWithIncompleteList(): void
    {
        $first = (int) $this->createConsole(1)->getId();
        $second = (int) $this->createConsole(2)->getId();

        $this->reorder([$second], $this->openPageAndGetReorderToken());

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame([$first, $second], $this->consoleIds());
    }

    #[DataProvider('malformedBodies')]
    public function testReorderWithMalformedBody(string $body): void
    {
        $this->createConsole(1);

        $this->postReorder($body, $this->openPageAndGetReorderToken());

        $this->assertResponseStatusCodeSame(400);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedBodies(): iterable
    {
        yield 'invalid json' => ['{'];
        yield 'empty' => [''];
        yield 'not a list' => ['{"ids": "1"}'];
        yield 'not integers' => ['{"ids": [["1"]]}'];
    }

    public function testReorderWithBadToken(): void
    {
        $first = (int) $this->createConsole(1)->getId();
        $second = (int) $this->createConsole(2)->getId();
        $this->openPage();

        $this->reorder([$second, $first], 'bad');

        $this->assertResponseStatusCodeSame(403);
        $this->assertSame([$first, $second], $this->consoleIds());
    }

    public function testAnotherPlayersConsoleIsNotAccessible(): void
    {
        $id = (int) PlayerConsoleFactory::createOne()->getId();
        $this->client->loginUser($this->getPlayerUser(), 'user');

        $this->client->request('GET', self::URL . '/' . $id . '/edit');
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('POST', self::URL . '/' . $id . '/remove');
        $this->assertResponseStatusCodeSame(404);
    }

    private function openPage(): void
    {
        $this->client->loginUser($this->getPlayerUser(), 'user');
        $this->client->request('GET', self::URL);
        $this->assertResponseIsSuccessful();
    }

    private function openAddForm(): Form
    {
        $this->openPage();

        return $this->client->getCrawler()->filter('form[name="player_console"]')->form();
    }

    private function openPageAndGetReorderToken(): string
    {
        $this->openPage();

        return (string) $this->client->getCrawler()
            ->filter('[data-console-sort-token-value]')
            ->attr('data-console-sort-token-value');
    }

    /**
     * @param list<int> $ids
     */
    private function reorder(array $ids, string $token): void
    {
        $this->postReorder(json_encode(['ids' => $ids], JSON_THROW_ON_ERROR), $token);
    }

    private function postReorder(string $body, string $token): void
    {
        $this->client->request('POST', self::URL . '/reorder', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
        ], content: $body);
    }

    private function createPlatform(string $name): Platform
    {
        return PlatformFactory::new()->withName($name)->active()->create();
    }

    private function createConsole(
        int $position,
        ?Platform $platform = null,
        ?string $comment = null,
        ?string $picture = null
    ): PlayerConsole {
        return PlayerConsoleFactory::createOne([
            'player' => $this->player,
            'platform' => $platform ?? PlatformFactory::new()->active(),
            'position' => $position,
            'comment' => $comment,
            'picture' => $picture,
        ]);
    }

    /**
     * @return list<PlayerConsole> as stored in the database
     */
    private function consoles(): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();
        $repository = self::getContainer()->get(PlayerConsoleRepository::class);
        $this->assertInstanceOf(PlayerConsoleRepository::class, $repository);

        return $repository->findByPlayer($this->player);
    }

    /**
     * @return list<int>
     */
    private function consoleIds(): array
    {
        return array_map(static fn (PlayerConsole $console): int => (int) $console->getId(), $this->consoles());
    }

    private function attachPicture(Form $form, string $path): void
    {
        $field = $form['player_console[picture]'];
        $this->assertInstanceOf(FileFormField::class, $field);
        $field->upload($path);
    }

    private function createPng(): string
    {
        return $this->createFile(self::pngContent(), 'png');
    }

    private function createFile(string $content, string $extension): string
    {
        $path = sys_get_temp_dir() . '/console-' . bin2hex(random_bytes(6)) . '.' . $extension;
        file_put_contents($path, $content);
        $this->temporaryFiles[] = $path;

        return $path;
    }

    private static function pngContent(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(50, 50));

        return (string) ob_get_clean();
    }

    private static function jpegContent(): string
    {
        // Big enough for the cut to fall in the image data, after the headers
        ob_start();
        imagejpeg(imagecreatetruecolor(1000, 1000));

        return (string) ob_get_clean();
    }

    private static function pngHeader(int $width, int $height): string
    {
        $header = 'IHDR' . pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1A\n" . pack('N', 13) . $header . pack('N', crc32($header));
    }
}
