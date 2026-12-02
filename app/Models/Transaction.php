<?php

namespace App\Models;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $household_id
 * @property int $account_id
 * @property int $member_id
 * @property int|null $category_id
 * @property int|null $suggested_category_id
 * @property Carbon $transaction_date
 * @property string $description
 * @property string|null $merchant
 * @property int $amount_minor
 * @property int|null $base_amount_minor
 * @property string $currency_code
 * @property string $direction
 * @property TransactionType $type
 * @property TransactionStatus $status
 */
#[Fillable([
    'household_id', 'account_id', 'member_id', 'category_id', 'suggested_category_id',
    'import_batch_id', 'transaction_date', 'value_date', 'description', 'merchant',
    'amount_minor', 'base_amount_minor', 'exchange_rate', 'currency_code', 'direction',
    'type', 'status', 'suggestion_source', 'suggestion_confidence', 'external_reference',
    'fingerprint', 'notes', 'transfer_group', 'related_transaction_id', 'created_by',
    'verified_by', 'verified_at',
])]
class Transaction extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'value_date' => 'date',
            'amount_minor' => 'integer',
            'base_amount_minor' => 'integer',
            'exchange_rate' => 'decimal:8',
            'type' => TransactionType::class,
            'status' => TransactionStatus::class,
            'verified_at' => 'datetime',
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
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function suggestedCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'suggested_category_id');
    }

    /**
     * @return BelongsTo<ImportBatch, $this>
     */
    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return HasMany<TransactionSplit, $this>
     */
    public function splits(): HasMany
    {
        return $this->hasMany(TransactionSplit::class);
    }

    /**
     * @param  Builder<Transaction>  $query
     */
    public function scopeForHousehold(Builder $query, Household $household): void
    {
        $query->where('household_id', $household->id);
    }

    /**
     * @param  Builder<Transaction>  $query
     */
    public function scopeReviewQueue(Builder $query): void
    {
        $query->whereIn('status', [
            TransactionStatus::NeedsReview->value,
            TransactionStatus::Suggested->value,
            TransactionStatus::Imported->value,
        ]);
    }

    public function signedAmountMinor(): int
    {
        return $this->direction === 'credit' ? $this->amount_minor : -$this->amount_minor;
    }

    public function isIncome(): bool
    {
        return $this->type === TransactionType::Income;
    }

    public function isExpense(): bool
    {
        return $this->type->isOperatingExpense();
    }

    public function isTransfer(): bool
    {
        return $this->type === TransactionType::Transfer;
    }
}
