<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;

class CurrencyRate extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'currency_rates';

    protected $fillable = [
        'company_id',
        'from_currency',
        'to_currency',
        'as_of_date',
        'rate_internal',
        'rate_external',
        'created_by',
        'modified_by',
        'generated_by',
        'remark',
    ];

    protected $casts = [
        'as_of_date'    => 'date',
        'rate_internal' => 'decimal:6',
        'rate_external' => 'decimal:6',
    ];
}
