<?php

namespace Subodh\SmartAiAssistant\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One value of a fact from a point in time on. Append-only: see the migration.
 */
class Fact extends Model
{
    protected $table = 'smart_ai_facts';

    protected $fillable = [
        'key',
        'texts',
        'starts_at',
        'set_by',
    ];

    protected $casts = [
        'texts'     => 'array',
        'starts_at' => 'datetime',
    ];
}
