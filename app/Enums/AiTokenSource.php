<?php

namespace App\Enums;

enum AiTokenSource: string
{
    case ProviderReported = 'provider_reported';
    case Estimated = 'estimated';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::ProviderReported => 'Provider reported',
            self::Estimated => 'Estimated',
            self::Unavailable => 'Unavailable',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $source) => [
            'value' => $source->value,
            'label' => $source->label(),
        ], self::cases());
    }
}
