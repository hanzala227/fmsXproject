<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CbpFormalEntry extends Model
{
    protected $table = 'cbp_formal_entries';

    protected $fillable = [
        'company_id',
        'entry_no',
        'entry_type',
        'form_type',
        'importer_of_record_no',
        'port_of_entry',
        'entry_date',
        'hts_code',
        'entered_value_cif',
        'duty_rate_percent',
        'duty_amount',
        'mpf_amount',
        'hmf_amount',
        'total_customs_due',
        'status',
        'ace_release_status',
        'ocean_import_id',
        'air_import_id',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'entered_value_cif' => 'decimal:2',
        'duty_rate_percent' => 'decimal:4',
        'duty_amount' => 'decimal:2',
        'mpf_amount' => 'decimal:2',
        'hmf_amount' => 'decimal:2',
        'total_customs_due' => 'decimal:2',
    ];
}
