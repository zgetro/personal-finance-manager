<?php

namespace App\Enums;

enum AiCapability: string
{
    case Chat = 'chat';
    case StructuredJson = 'structured_json';
    case Classification = 'classification';
    case Embeddings = 'embeddings';

    public function label(): string
    {
        return match ($this) {
            self::Chat => 'Chat',
            self::StructuredJson => 'Structured JSON',
            self::Classification => 'Classification',
            self::Embeddings => 'Embeddings',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $capability) => $capability->value, self::cases());
    }
}
