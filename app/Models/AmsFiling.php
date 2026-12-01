<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class AmsFiling extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'company_id',
        'ocean_export_id',
        'ocean_import_id',
        'user_id',
        'filing_type',
        'transaction_number',
        'status',
        'scac_code',
        'master_bl_no',
        'house_bl_no',
        'vessel_name',
        'voyage_no',
        'port_of_loading',
        'port_of_discharge',
        'piece_count',
        'piece_unit',
        'gross_weight_kg',
        'cargo_description',
        'container_numbers',
        'seal_numbers',
        'cbp_status_code',
        'cbp_response_message',
        'submitted_at',
        'accepted_at',
        'internal_remarks',
    ];

    protected $casts = [
        'container_numbers' => 'array',
        'seal_numbers'      => 'array',
        'submitted_at'      => 'datetime',
        'accepted_at'       => 'datetime',
        'gross_weight_kg'   => 'decimal:2',
    ];

    public function oceanExport()
    {
        return $this->belongsTo(OceanExport::class);
    }

    public function oceanImport()
    {
        return $this->belongsTo(OceanImport::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Transition AMS filing to ACCEPTED state.
     */
    public function markAccepted(string $statusCode = '1C', ?string $responseMsg = 'Customs Manifest Accepted (1C)'): void
    {
        $this->update([
            'status'               => 'ACCEPTED',
            'cbp_status_code'      => $statusCode,
            'cbp_response_message' => $responseMsg,
            'submitted_at'         => Carbon::now(),
            'accepted_at'          => Carbon::now(),
        ]);

        if ($this->ocean_export_id && $this->oceanExport) {
            $this->oceanExport->update([
                'ams_no' => $this->transaction_number,
            ]);
        }
        if ($this->ocean_import_id && $this->oceanImport) {
            $this->oceanImport->update([
                'ams_no' => $this->transaction_number,
            ]);
        }
    }
}
