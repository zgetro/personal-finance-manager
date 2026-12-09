<?php

namespace App\Enums;

enum AiRuleStatus: string
{
    case Candidate = 'candidate';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case DryRunPassed = 'dry_run_passed';
    case Published = 'published';
    case Disabled = 'disabled';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Candidate => 'Candidate',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::DryRunPassed => 'Dry-run passed',
            self::Published => 'Published',
            self::Disabled => 'Disabled',
            self::Superseded => 'Superseded',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Published, self::DryRunPassed => 'positive',
            self::Rejected => 'negative',
            self::Candidate, self::Approved => 'warning',
            default => 'default',
        };
    }

    public function isReviewable(): bool
    {
        return in_array($this, [self::Candidate, self::Rejected], true);
    }

    public function canBePublished(): bool
    {
        return in_array($this, [self::Approved, self::DryRunPassed], true);
    }
}
