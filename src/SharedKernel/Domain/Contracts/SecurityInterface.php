<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain\Contracts;

interface SecurityInterface
{
    public const string ROLE_SUPER_ADMIN = 'ROLE_SUPER_ADMIN';
    public const string ROLE_GAME_COPY = 'ROLE_GAME_COPY';
    public const string ROLE_GAME_SEND_MESSAGE = 'ROLE_GAME_SEND_MESSAGE';
    /** Not inherited by ROLE_SUPER_ADMIN: grant it explicitly (user or group roles). */
    public const string ROLE_PICTURE_DELETE = 'ROLE_PICTURE_DELETE';
}
