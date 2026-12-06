<?php

namespace App\Enums;

enum AccountHolderRole: string
{
    case Primary = 'primary';
    case Joint = 'joint';

    public function label(): string
    {
        return match ($this) {
            self::Primary => 'Primary',
            self::Joint => 'Joint',
        };
    }
}
