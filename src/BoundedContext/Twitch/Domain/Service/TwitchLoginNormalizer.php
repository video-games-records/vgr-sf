<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Domain\Service;

/**
 * Turns what a player typed as their Twitch channel (login, @login or channel URL)
 * into a lowercase Twitch login.
 */
final class TwitchLoginNormalizer
{
    private const string LOGIN_PATTERN = '/^[a-z0-9_]{4,25}$/';

    /**
     * @return string|null the login, or null when the input is empty or not a Twitch login
     */
    public static function normalize(?string $input): ?string
    {
        $value = strtolower(trim((string) $input));
        $value = ltrim($value, '@');
        $value = (string) preg_replace('#^(https?://)?(www\.)?twitch\.tv/#', '', $value);
        $value = (string) preg_replace('#[/?\#].*$#', '', $value);

        return preg_match(self::LOGIN_PATTERN, $value) === 1 ? $value : null;
    }
}
