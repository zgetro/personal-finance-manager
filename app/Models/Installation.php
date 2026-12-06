<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property CarbonImmutable|null $last_seen_at
 */
#[Fillable(['uuid', 'last_seen_at'])]
class Installation extends Model
{
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate(
            ['id' => 1],
            ['uuid' => (string) Str::uuid()],
        );
    }

    public function observeClock(CarbonInterface $now): void
    {
        if ($this->last_seen_at === null || $this->last_seen_at->lessThan($now)) {
            $this->forceFill(['last_seen_at' => $now])->save();
        }
    }
}
