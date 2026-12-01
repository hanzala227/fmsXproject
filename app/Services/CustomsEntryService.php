<?php

namespace App\Services;

use App\Models\CbpFormalEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomsEntryService
{
    public const DEFAULT_MPF_RATE = 0.3464; // 0.3464% Ad Valorem
    public const DEFAULT_HMF_RATE = 0.125;  // 0.125% Ad Valorem (Ocean only)

    /**
     * Calculate HTS duty, MPF, and HMF fees for formal customs entry.
     */
    public function calculateCustomsFees(
        float $enteredValue,
        float $dutyRatePercent = 3.50,
        bool $isOcean = false,
        bool $applyMpf = true
    ): array {
        $enteredValue = max(0.0, round($enteredValue, 2));
        $dutyRatePercent = max(0.0, (float) $dutyRatePercent);

        $dutyAmount = round($enteredValue * ($dutyRatePercent / 100.0), 2);
        $mpfAmount = $applyMpf ? round($enteredValue * (self::DEFAULT_MPF_RATE / 100.0), 2) : 0.00;
        $hmfAmount = $isOcean ? round($enteredValue * (self::DEFAULT_HMF_RATE / 100.0), 2) : 0.00;
        $totalDue = round($dutyAmount + $mpfAmount + $hmfAmount, 2);

        return [
            'entered_value'     => $enteredValue,
            'duty_rate_percent' => $dutyRatePercent,
            'duty_amount'       => $dutyAmount,
            'mpf_amount'        => $mpfAmount,
            'hmf_amount'        => $hmfAmount,
            'total_customs_due' => $totalDue,
        ];
    }

    /**
     * Create CBP Form 7501 Entry Summary.
     */
    public function createEntrySummary(array $data): CbpFormalEntry
    {
        $calc = $this->calculateCustomsFees(
            (float) ($data['entered_value_cif'] ?? 0),
            (float) ($data['duty_rate_percent'] ?? 0),
            !empty($data['is_ocean']),
            $data['apply_mpf'] ?? true
        );

        $entryNo = $data['entry_no'] ?? ('7501-' . date('ymd') . '-' . strtoupper(Str::random(4)));

        return CbpFormalEntry::create([
            'company_id'            => $data['company_id'] ?? auth()->user()?->company_id ?? 1,
            'entry_no'              => $entryNo,
            'entry_type'            => $data['entry_type'] ?? '01',
            'form_type'             => '7501',
            'importer_of_record_no' => $data['importer_of_record_no'] ?? '12-345678900',
            'port_of_entry'         => $data['port_of_entry'] ?? 'USLAX',
            'entry_date'            => $data['entry_date'] ?? now()->toDateString(),
            'hts_code'              => $data['hts_code'] ?? '8504.40',
            'entered_value_cif'     => $calc['entered_value'],
            'duty_rate_percent'     => $calc['duty_rate_percent'],
            'duty_amount'           => $calc['duty_amount'],
            'mpf_amount'            => $calc['mpf_amount'],
            'hmf_amount'            => $calc['hmf_amount'],
            'total_customs_due'     => $calc['total_customs_due'],
            'status'                => 'SUBMITTED',
            'ace_release_status'    => 'PENDING_DOCUMENT_REVIEW',
            'ocean_import_id'       => $data['ocean_import_id'] ?? null,
            'air_import_id'         => $data['air_import_id'] ?? null,
        ]);
    }

    /**
     * Create CBP Form 3461 Customs Release.
     */
    public function createCustomsRelease(array $data): CbpFormalEntry
    {
        $entryNo = $data['entry_no'] ?? ('3461-' . date('ymd') . '-' . strtoupper(Str::random(4)));

        return CbpFormalEntry::create([
            'company_id'            => $data['company_id'] ?? auth()->user()?->company_id ?? 1,
            'entry_no'              => $entryNo,
            'entry_type'            => $data['entry_type'] ?? '01',
            'form_type'             => '3461',
            'importer_of_record_no' => $data['importer_of_record_no'] ?? '12-345678900',
            'port_of_entry'         => $data['port_of_entry'] ?? 'USLAX',
            'entry_date'            => $data['entry_date'] ?? now()->toDateString(),
            'hts_code'              => $data['hts_code'] ?? 'GENERAL',
            'entered_value_cif'     => $data['entered_value_cif'] ?? 0.00,
            'duty_rate_percent'     => 0,
            'duty_amount'           => 0,
            'mpf_amount'            => 0,
            'hmf_amount'            => 0,
            'total_customs_due'     => 0,
            'status'                => 'RELEASED',
            'ace_release_status'    => '1C RELEASE PERMITTED',
            'ocean_import_id'       => $data['ocean_import_id'] ?? null,
            'air_import_id'         => $data['air_import_id'] ?? null,
        ]);
    }
}
