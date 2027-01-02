<?php

declare(strict_types=1);

namespace App\SharedKernel\Infrastructure\FileSystem;

/**
 * GD decodes a truncated JPEG without any error and fills the missing part with grey.
 */
final class JpegInspector
{
    private const int START_OF_IMAGE = 0xD8;
    private const int END_OF_IMAGE = 0xD9;
    private const int START_OF_SCAN = 0xDA;

    /**
     * Whether the image goes up to its end marker. The segments are walked one by one, because the marker can also
     * appear in an embedded thumbnail, or in data appended after the image (motion photos).
     */
    public static function isComplete(string $content): bool
    {
        if (!str_starts_with($content, "\xFF" . chr(self::START_OF_IMAGE))) {
            return false;
        }

        $length = strlen($content);
        $offset = 2;
        while ($offset + 1 < $length && $content[$offset] === "\xFF") {
            $marker = ord($content[$offset + 1]);

            if ($marker === self::END_OF_IMAGE) {
                return true;
            }
            if ($marker === 0xFF) { // padding
                $offset++;
                continue;
            }
            if ($offset + 3 >= $length) {
                return false;
            }

            $offset += 2 + (ord($content[$offset + 2]) << 8) + ord($content[$offset + 3]);
            if ($marker === self::START_OF_SCAN) {
                $offset = self::skipImageData($content, $offset);
            }
        }

        return false;
    }

    /**
     * @return int offset of the next marker; in image data, 0xFF is followed by 0x00 or by a restart marker (D0-D7)
     */
    private static function skipImageData(string $content, int $offset): int
    {
        $found = preg_match('/\xFF[^\x00\xD0-\xD7\xFF]/', $content, $matches, PREG_OFFSET_CAPTURE, min($offset, strlen($content)));

        return $found === 1 ? $matches[0][1] : strlen($content);
    }
}
