<?php

namespace App\Enums;

enum AiConnectionStatus: string
{
    case NotConfigured = 'not_configured';
    case NotTested = 'not_tested';
    case Connected = 'connected';
    case Failed = 'failed';
    case Disabled = 'disabled';
    case Unlinked = 'unlinked';

    public function label(): string
    {
        return match ($this) {
            self::NotConfigured => 'Not configured',
            self::NotTested => 'Not tested',
            self::Connected => 'Connected',
            self::Failed => 'Failed',
            self::Disabled => 'Disabled',
            self::Unlinked => 'Unlinked',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Connected => 'positive',
            self::Failed => 'negative',
            self::NotConfigured, self::NotTested => 'warning',
            default => 'default',
        };
    }
}
