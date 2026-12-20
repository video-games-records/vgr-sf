<?php

declare(strict_types=1);

namespace App\BoundedContext\Partner\Domain\ValueObject;

enum PartnerStatus: string
{
    case ACTIVE = 'ACTIVE';
    case INACTIVE = 'INACTIVE';

    public function isActive(): bool
    {
        return $this === self::ACTIVE;
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusChoices(): array
    {
        return [
            self::ACTIVE->value => self::ACTIVE->value,
            self::INACTIVE->value => self::INACTIVE->value,
        ];
    }
}
