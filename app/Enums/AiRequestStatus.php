<?php

namespace App\Enums;

enum AiRequestStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Success = 'success';
    case Failed = 'failed';
    case TimedOut = 'timed_out';
    case BlockedByPolicy = 'blocked_by_policy';
    case Cancelled = 'cancelled';
    case NoProvider = 'no_provider';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Running => 'Running',
            self::Success => 'Success',
            self::Failed => 'Failed',
            self::TimedOut => 'Timed out',
            self::BlockedByPolicy => 'Blocked by policy',
            self::Cancelled => 'Cancelled',
            self::NoProvider => 'No provider',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Success => 'positive',
            self::TimedOut, self::NoProvider => 'warning',
            self::Failed, self::BlockedByPolicy => 'negative',
            default => 'default',
        };
    }

    public function isPending(): bool
    {
        return in_array($this, [self::Queued, self::Running], true);
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $status) => [
            'value' => $status->value,
            'label' => $status->label(),
        ], self::cases());
    }
}
