<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $import_batch_id
 * @property int $row_number
 * @property array<string, mixed> $raw_values
 * @property array<string, mixed>|null $normalized
 * @property string $status
 */
#[Fillable(['import_batch_id', 'row_number', 'raw_values', 'normalized', 'status', 'error', 'transaction_id'])]
class RawImportRow extends Model
{
    protected function casts(): array
    {
        return [
            'raw_values' => 'array',
            'normalized' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ImportBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function isReady(): bool
    {
        return $this->status === 'ready';
    }
}
