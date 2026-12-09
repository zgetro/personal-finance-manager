<?php

namespace App\Models;

use App\Enums\AiTokenSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $ai_request_id
 * @property int $household_id
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $total_tokens
 * @property AiTokenSource $token_source
 * @property int|null $cost_minor
 * @property string|null $currency_code
 */
#[Fillable([
    'ai_request_id', 'household_id', 'input_tokens', 'output_tokens', 'total_tokens',
    'token_source', 'cost_minor', 'currency_code', 'meta',
])]
class AiUsageRecord extends Model
{
    protected function casts(): array
    {
        return [
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'total_tokens' => 'integer',
            'token_source' => AiTokenSource::class,
            'cost_minor' => 'integer',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<AiRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(AiRequest::class, 'ai_request_id');
    }
}
