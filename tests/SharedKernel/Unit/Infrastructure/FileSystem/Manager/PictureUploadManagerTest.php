<?php

declare(strict_types=1);

namespace App\Tests\SharedKernel\Unit\Infrastructure\FileSystem\Manager;

use App\SharedKernel\Infrastructure\FileSystem\Manager\PictureUploadManager;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem as SymfonyFilesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class PictureUploadManagerTest extends TestCase
{
    private string $directory;
    private Filesystem $storage;
    private PictureUploadManager $manager;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/picture-upload-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/source', recursive: true);
        $this->storage = new Filesystem(new LocalFilesystemAdapter($this->directory . '/storage'));
        $this->manager = new PictureUploadManager($this->storage);
    }

    protected function tearDown(): void
    {
        (new SymfonyFilesystem())->remove($this->directory);
    }

    public function testUploadKeepsTheOriginalNameByDefault(): void
    {
        $filename = $this->manager->upload($this->createPicture('my photo.png'), 'dir');

        $this->assertSame('my-photo.png', $filename);
        $this->assertTrue($this->storage->fileExists('dir/my-photo.png'));
    }

    public function testUploadUsesTheGivenBasename(): void
    {
        $filename = $this->manager->upload($this->createPicture('my photo.jpg'), 'dir', 'abc123');

        $this->assertSame('abc123.jpg', $filename);
        $this->assertTrue($this->storage->fileExists('dir/abc123.jpg'));
    }

    public function testUploadStripsExifMetadata(): void
    {
        $file = $this->createPicture('photo.jpg');
        $jpeg = $file->getContent();
        $exif = "Exif\0\0II*\0\x08\0\0\0\0\0\0\0\0\0";
        $segment = "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif;
        file_put_contents($file->getPathname(), substr($jpeg, 0, 2) . $segment . substr($jpeg, 2));
        $this->assertStringContainsString('Exif', $file->getContent());

        $filename = $this->manager->upload($file, 'dir', 'photo');

        $this->assertStringNotContainsString('Exif', $this->storage->read('dir/' . $filename));
    }

    public function testDeleteRemovesTheFile(): void
    {
        $this->storage->write('dir/photo.png', 'content');

        $this->manager->delete('dir', 'photo.png');

        $this->assertFalse($this->storage->fileExists('dir/photo.png'));
    }

    public function testDeleteIgnoresAMissingFile(): void
    {
        $this->manager->delete('dir', 'missing.png');

        $this->assertFalse($this->storage->fileExists('dir/missing.png'));
    }

    private function createPicture(string $name): UploadedFile
    {
        $path = $this->directory . '/source/' . $name;
        $image = imagecreatetruecolor(10, 10);
        str_ends_with($name, '.png') ? imagepng($image, $path) : imagejpeg($image, $path);

        return new UploadedFile($path, $name, test: true);
    }
}
