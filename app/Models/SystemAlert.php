<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;

class SystemAlert extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'company_id',
        'type',
        'severity',
        'title',
        'message',
        'source_type',
        'source_id',
        'metadata',
        'is_resolved',
        'resolved_at',
        'resolved_by',
    ];

    protected $casts = [
        'metadata' => 'array',
        'is_resolved' => 'boolean',
        'resolved_at' => 'datetime',
    ];

    public function source()
    {
        return $this->morphTo();
    }
}
