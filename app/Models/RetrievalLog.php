<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetrievalLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'query', 'filters', 'results', 'result_count', 'mode', 'latency_ms'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'results' => 'array', 'result_count' => 'integer', 'latency_ms' => 'integer'];
    }
}
