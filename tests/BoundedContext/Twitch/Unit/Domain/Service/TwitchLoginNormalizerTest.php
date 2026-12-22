<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Unit\Domain\Service;

use App\BoundedContext\Twitch\Domain\Service\TwitchLoginNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TwitchLoginNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function inputProvider(): iterable
    {
        yield 'login' => ['foo_bar', 'foo_bar'];
        yield 'spaces and case' => ['  Foo_Bar ', 'foo_bar'];
        yield 'at sign' => ['@foo_bar', 'foo_bar'];
        yield 'url without scheme' => ['twitch.tv/foo_bar', 'foo_bar'];
        yield 'full url' => ['https://www.twitch.tv/Foo_Bar/', 'foo_bar'];
        yield 'url with query' => ['http://twitch.tv/foo_bar?ref=x', 'foo_bar'];
        yield 'null' => [null, null];
        yield 'empty' => ['', null];
        yield 'too short' => ['ab', null];
        yield 'too long' => [str_repeat('a', 26), null];
        yield 'space inside' => ['foo bar', null];
        yield 'other site' => ['https://youtube.com/foo_bar', null];
    }

    #[DataProvider('inputProvider')]
    public function testNormalize(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, TwitchLoginNormalizer::normalize($input));
    }
}
