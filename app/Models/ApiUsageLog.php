<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $plugin_key
 * @property string $dependency_key
 * @property string $method
 * @property string $endpoint
 * @property int|null $status_code
 * @property bool $success
 * @property int|null $duration_ms
 * @property string|null $api_key_fingerprint
 * @property string|null $error
 * @property Carbon $created_at
 */
#[Fillable([
    'plugin_key', 'dependency_key', 'method', 'endpoint', 'status_code',
    'success', 'duration_ms', 'api_key_fingerprint', 'error',
])]
class ApiUsageLog extends Model
{
    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'success' => 'boolean',
            'duration_ms' => 'integer',
        ];
    }
}
