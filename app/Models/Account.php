<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $household_id
 * @property int $member_id
 * @property string $name
 * @property string|null $institution
 * @property AccountType $type
 * @property string $currency_code
 * @property int $opening_balance_minor
 * @property string $status
 */
#[Fillable([
    'household_id', 'member_id', 'name', 'institution', 'type', 'currency_code',
    'masked_number', 'opening_balance_minor', 'opening_balance_date', 'status', 'notes', 'archived_at',
])]
class Account extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'opening_balance_minor' => 'integer',
            'opening_balance_date' => 'date',
            'archived_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * @param  Builder<Account>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    public function isLiability(): bool
    {
        return $this->type->isLiability();
    }

    public function balanceMinor(): int
    {
        $credits = $this->transactions()->where('direction', 'credit')->sum('amount_minor');
        $debits = $this->transactions()->where('direction', 'debit')->sum('amount_minor');

        if ($this->isLiability()) {
            return (int) $this->opening_balance_minor + $debits - $credits;
        }

        return (int) $this->opening_balance_minor + $credits - $debits;
    }

    public function isTransferAccount(): bool
    {
        return $this->type === AccountType::Investment;
    }

    public function investmentTransactionType(): TransactionType
    {
        return TransactionType::Investment;
    }
}
