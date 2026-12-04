<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EdiConnection extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'company_id',
        'name',
        'provider',
        'endpoint_url',
        'auth_type',
        'api_key_header',
        'api_key',
        'api_secret',
        'webhook_secret',
        'sender_id',
        'sender_qualifier',
        'receiver_id_default',
        'receiver_qualifier',
        'timeout_seconds',
        'sandbox_mode',
        'is_active',
        'last_tested_at',
        'last_test_status',
    ];

    protected $hidden = [
        'api_key',
        'api_secret',
        'webhook_secret',
    ];

    protected $casts = [
        'api_key'         => 'encrypted',
        'api_secret'      => 'encrypted',
        'webhook_secret'  => 'encrypted',
        'sandbox_mode'    => 'boolean',
        'is_active'       => 'boolean',
        'timeout_seconds' => 'integer',
        'last_tested_at'  => 'datetime',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function transmissions()
    {
        return $this->hasMany(EdiTransmission::class);
    }
}
