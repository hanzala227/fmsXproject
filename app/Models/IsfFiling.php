<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class IsfFiling extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'company_id',
        'ocean_import_id',
        'ocean_import_hbl_id',
        'user_id',
        'filing_type',
        'transaction_number',
        'action_code',
        'status',
        'importer_of_record_no',
        'consignee_no',
        'buyer_name',
        'buyer_address',
        'seller_name',
        'seller_address',
        'manufacturer_name',
        'manufacturer_address',
        'ship_to_name',
        'ship_to_address',
        'container_stuffing_location',
        'consolidator_name',
        'country_of_origin',
        'hts_code',
        'bill_of_lading_no',
        'carrier_scac',
        'cbp_response_code',
        'cbp_response_message',
        'submitted_at',
        'accepted_at',
        'internal_remarks',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'accepted_at'  => 'datetime',
    ];

    public function oceanImport()
    {
        return $this->belongsTo(OceanImport::class);
    }

    public function oceanImportHbl()
    {
        return $this->belongsTo(OceanImportHbl::class, 'ocean_import_hbl_id');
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
     * Transition filing to SUBMITTED state.
     */
    public function markSubmitted(string $responseCode = '3Z', ?string $responseMsg = 'Accepted by CBP - On File'): void
    {
        $this->update([
            'status'               => 'ACCEPTED',
            'cbp_response_code'    => $responseCode,
            'cbp_response_message' => $responseMsg,
            'submitted_at'         => Carbon::now(),
            'accepted_at'          => Carbon::now(),
        ]);

        if ($this->ocean_import_id && $this->oceanImport) {
            $this->oceanImport->update([
                'isf_no'           => $this->transaction_number,
                'isf_matched_date' => Carbon::now()->toDateString(),
            ]);
        }
    }
}
