<?php

declare(strict_types=1);

namespace App\Tests\SharedKernel\Unit\Infrastructure\FileSystem;

use App\SharedKernel\Infrastructure\FileSystem\JpegInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class JpegInspectorTest extends TestCase
{
    #[DataProvider('completeFiles')]
    public function testCompleteFile(string $content): void
    {
        $this->assertTrue(JpegInspector::isComplete($content));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function completeFiles(): iterable
    {
        $jpeg = self::jpeg();
        yield 'baseline' => [$jpeg];
        yield 'progressive' => [self::jpeg(progressive: true)];
        yield 'with an embedded thumbnail' => [self::withThumbnail($jpeg)];
        // Motion photos: phones append a video, whose bytes can look like JPEG markers
        yield 'followed by other data' => [$jpeg . "\0\0ftypmp42\xFF\xDA\x12\x34"];
    }

    #[DataProvider('incompleteFiles')]
    public function testIncompleteFile(string $content): void
    {
        $this->assertFalse(JpegInspector::isComplete($content));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function incompleteFiles(): iterable
    {
        yield 'empty' => [''];
        yield 'not a jpeg' => ['not an image'];
        $files = [
            'baseline' => self::jpeg(),
            'progressive' => self::jpeg(progressive: true),
            'thumbnail' => self::withThumbnail(self::jpeg()),
        ];
        foreach ($files as $name => $jpeg) {
            foreach ([1, 10, 30, 50, 80, 95, 99] as $percent) {
                yield "$name cut at $percent%" => [substr($jpeg, 0, intdiv(strlen($jpeg) * $percent, 100))];
            }
            yield "$name without its last byte" => [substr($jpeg, 0, -1)];
        }
    }

    private static function jpeg(bool $progressive = false): string
    {
        $image = imagecreatetruecolor(120, 120);
        mt_srand(1);
        for ($i = 0; $i < 400; $i++) {
            imagesetpixel($image, mt_rand(0, 119), mt_rand(0, 119), mt_rand(0, 0xFFFFFF));
        }
        imageinterlace($image, $progressive);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    private static function withThumbnail(string $jpeg): string
    {
        $exif = "Exif\0\0" . $jpeg;

        return "\xFF\xD8\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
    }
}
