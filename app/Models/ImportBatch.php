<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $import_batch_id
 * @property string $status
 */
#[Fillable([
    'household_id', 'account_id', 'user_id', 'original_filename', 'stored_path',
    'file_hash', 'format', 'status', 'rows_total', 'rows_committed', 'rows_duplicate',
    'rows_failed', 'error_report', 'committed_at',
])]
class ImportBatch extends Model
{
    protected function casts(): array
    {
        return [
            'error_report' => 'array',
            'committed_at' => 'datetime',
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<RawImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(RawImportRow::class);
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
