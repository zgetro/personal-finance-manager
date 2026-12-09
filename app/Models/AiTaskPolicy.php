<?php

namespace App\Models;

use App\Enums\AiTask;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $household_id
 * @property AiTask $task
 * @property string $policy_version
 * @property string $data_class
 * @property bool $allow_hosted
 * @property bool $allow_transaction_detail
 * @property array<int, string> $allowed_fields
 * @property bool $is_enabled
 */
#[Fillable([
    'household_id', 'task', 'policy_version', 'data_class', 'allow_hosted',
    'allow_transaction_detail', 'allowed_fields', 'is_enabled', 'notes',
])]
class AiTaskPolicy extends Model
{
    protected function casts(): array
    {
        return [
            'task' => AiTask::class,
            'allow_hosted' => 'boolean',
            'allow_transaction_detail' => 'boolean',
            'allowed_fields' => 'array',
            'is_enabled' => 'boolean',
        ];
    }
}
