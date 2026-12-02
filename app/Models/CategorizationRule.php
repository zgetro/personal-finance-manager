<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $household_id
 * @property string $name
 * @property string $match_field
 * @property string $match_type
 * @property string $match_value
 * @property int $category_id
 * @property int $priority
 * @property bool $is_active
 */
#[Fillable([
    'household_id', 'member_id', 'name', 'match_field', 'match_type', 'match_value',
    'category_id', 'transaction_type', 'priority', 'is_active', 'times_applied',
])]
class CategorizationRule extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'priority' => 'integer',
            'times_applied' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function matches(string $description, string $merchant = ''): bool
    {
        $haystack = strtolower($this->match_field === 'merchant' ? $merchant : $description);
        $needle = strtolower($this->match_value);

        return match ($this->match_type) {
            'equals' => $haystack === $needle,
            'starts_with' => str_starts_with($haystack, $needle),
            'regex' => @preg_match('/'.$this->match_value.'/i', $haystack) === 1,
            default => str_contains($haystack, $needle),
        };
    }
}
