<?php

namespace App\Enums;

enum LicenseTerm: string
{
    case Perpetual = 'perpetual';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Perpetual => 'One-time purchase',
            self::Fixed => 'Fixed term',
        };
    }
}
