<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;

class YearEndClosing extends Model
{
    use BelongsToTenant;

    protected $table = 'year_end_closings';

    protected $fillable = [
        'company_id',
        'fiscal_year',
        'closing_date',
        'action',
        'office_id',
        'created_by',
        'summary',
        'entries_created',
    ];

    protected $casts = [
        'closing_date' => 'date',
        'fiscal_year' => 'integer',
        'entries_created' => 'integer',
    ];

    public function office()
    {
        return $this->belongsTo(Office::class, 'office_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
