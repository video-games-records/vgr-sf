<?php

declare(strict_types=1);

namespace App\SharedKernel\Presentation\Twig\Extension;

use Twig\Attribute\AsTwigFunction;

class StoragePictureExtension
{
    public function __construct(private readonly string $storagePublicUrl)
    {
    }

    #[AsTwigFunction('game_picture_url')]
    public function gamePictureUrl(?string $picture): string
    {
        return $this->storagePublicUrl . '/game/' . ($picture ?: 'default.png');
    }

    #[AsTwigFunction('serie_picture_url')]
    public function seriePictureUrl(?string $picture): string
    {
        return $this->storagePublicUrl . '/series/' . ($picture ?: 'default.png');
    }

    #[AsTwigFunction('badge_picture_url')]
    public function badgePictureUrl(string $directory, string $picture): string
    {
        return $this->storagePublicUrl . '/' . $directory . '/' . $picture;
    }

    #[AsTwigFunction('player_avatar_url')]
    public function playerAvatarUrl(?string $avatar): string
    {
        return $this->storagePublicUrl . '/user/' . ($avatar ?: 'default.jpg');
    }

    #[AsTwigFunction('team_avatar_url')]
    public function teamAvatarUrl(?string $logo): string
    {
        return $this->storagePublicUrl . '/team/' . ($logo ?: 'default.png');
    }

    #[AsTwigFunction('player_console_picture_url')]
    public function playerConsolePictureUrl(int $playerId, string $picture): string
    {
        return $this->storagePublicUrl . '/player-console/' . $playerId . '/' . $picture;
    }
}
