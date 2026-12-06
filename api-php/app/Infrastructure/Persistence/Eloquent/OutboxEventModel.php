<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OutboxEventModel extends Model
{
    use HasUuids;

    protected $table = 'outbox_events';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'id', 'aggregate_type', 'aggregate_id', 'type', 'payload',
        'occurred_at', 'published_at', 'attempts', 'last_error',
    ];

    protected $casts = [
        'payload' => 'array',
        'occurred_at' => 'datetime',
        'published_at' => 'datetime',
        'attempts' => 'integer',
    ];
}
