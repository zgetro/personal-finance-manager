<?php

namespace App\Models;

use App\Enums\BudgetPeriod;
use App\Services\CurrencyExchange;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $household_id
 * @property int|null $member_id
 * @property int|null $category_id
 * @property string $name
 * @property int $amount_minor
 * @property string|null $currency_code
 * @property BudgetPeriod $period
 * @property Carbon $starts_on
 * @property bool $is_active
 */
#[Fillable([
    'household_id', 'member_id', 'category_id', 'name', 'amount_minor', 'currency_code',
    'period', 'starts_on', 'ends_on', 'is_active',
])]
class Budget extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'period' => BudgetPeriod::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_active' => 'boolean',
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function currentPeriod(): array
    {
        $now = now();

        return match ($this->period) {
            BudgetPeriod::Weekly => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
            BudgetPeriod::Yearly => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            BudgetPeriod::Custom => [
                $this->starts_on->copy()->startOfDay(),
                ($this->ends_on ?? $now)->copy()->endOfDay(),
            ],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };
    }

    public function resolvedCurrency(): string
    {
        return $this->currency_code ?? $this->household->currency_code;
    }

    /**
     * @param  array<int, int>|null  $memberIds
     */
    public function spentMinor(?array $memberIds = null): int
    {
        [$start, $end] = $this->currentPeriod();

        $spentBase = (int) Transaction::query()
            ->where('household_id', $this->household_id)
            ->when($this->member_id, fn ($query) => $query->where('member_id', $this->member_id))
            ->when($memberIds !== null && $memberIds !== [], fn ($query) => $query->whereIn('member_id', $memberIds))
            ->when($this->category_id, fn ($query) => $query->where('category_id', $this->category_id))
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->where('type', 'expense')
            ->whereIn('status', ['verified', 'reconciled'])
            ->sum('base_amount_minor');

        $baseCurrency = $this->household->currency_code;
        $budgetCurrency = $this->resolvedCurrency();

        if ($baseCurrency === $budgetCurrency) {
            return $spentBase;
        }

        return app(CurrencyExchange::class)
            ->convert($spentBase, $baseCurrency, $budgetCurrency) ?? $spentBase;
    }
}
