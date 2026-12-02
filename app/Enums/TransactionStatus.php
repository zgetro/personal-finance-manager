<?php

namespace App\Enums;

enum TransactionStatus: string
{
    case Imported = 'imported';
    case NeedsReview = 'needs_review';
    case Suggested = 'suggested';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Reconciled = 'reconciled';

    public function label(): string
    {
        return match ($this) {
            self::Imported => 'Imported',
            self::NeedsReview => 'Needs review',
            self::Suggested => 'Suggested',
            self::Verified => 'Verified',
            self::Rejected => 'Rejected',
            self::Reconciled => 'Reconciled',
        };
    }

    public function isSettled(): bool
    {
        return in_array($this, [self::Verified, self::Reconciled], true);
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
