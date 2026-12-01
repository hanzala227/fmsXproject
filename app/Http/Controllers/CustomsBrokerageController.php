<?php

namespace App\Http\Controllers;

use App\Services\CustomsEntryService;
use App\Models\CbpFormalEntry;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class CustomsBrokerageController extends Controller
{
    protected CustomsEntryService $customsService;

    public function __construct(CustomsEntryService $customsService)
    {
        $this->customsService = $customsService;
    }

    /**
     * Calculate HTS customs duty, MPF, and HMF.
     */
    public function calculateDuty(Request $request): JsonResponse
    {
        $data = $request->validate([
            'entered_value'     => 'required|numeric|min:0',
            'duty_rate_percent' => 'nullable|numeric|min:0',
            'hts_code'          => 'nullable|string|max:30',
            'is_ocean'          => 'nullable|boolean',
            'apply_mpf'         => 'nullable|boolean',
        ]);

        $res = $this->customsService->calculateCustomsFees(
            (float) $data['entered_value'],
            (float) ($data['duty_rate_percent'] ?? 3.50),
            !empty($data['is_ocean']),
            $data['apply_mpf'] ?? true
        );

        return response()->json([
            'success' => true,
            'data'    => $res,
        ]);
    }

    /**
     * Submit CBP Form 7501 Entry Summary.
     */
    public function submitForm7501(Request $request): JsonResponse
    {
        $companyId = $this->getCompanyId(true);

        $data = $request->validate([
            'entry_no'              => 'nullable|string|max:30',
            'importer_of_record_no' => 'required|string|max:50',
            'hts_code'              => 'required|string|max:30',
            'entered_value_cif'     => 'required|numeric|min:0',
            'duty_rate_percent'     => 'nullable|numeric|min:0',
            'port_of_entry'         => 'nullable|string|max:20',
            'entry_date'            => 'nullable|date',
            'is_ocean'              => 'nullable|boolean',
            'apply_mpf'             => 'nullable|boolean',
            'ocean_import_id'       => 'nullable|integer',
            'air_import_id'         => 'nullable|integer',
        ]);

        $data['company_id'] = $companyId;
        $entry = $this->customsService->createEntrySummary($data);

        return response()->json([
            'success' => true,
            'message' => 'CBP Form 7501 Entry Summary submitted successfully.',
            'data'    => $entry,
        ], 201);
    }

    /**
     * Submit CBP Form 3461 Customs Release.
     */
    public function submitForm3461(Request $request): JsonResponse
    {
        $companyId = $this->getCompanyId(true);

        $data = $request->validate([
            'entry_no'              => 'nullable|string|max:30',
            'importer_of_record_no' => 'required|string|max:50',
            'port_of_entry'         => 'nullable|string|max:20',
            'entered_value_cif'     => 'nullable|numeric|min:0',
            'ocean_import_id'       => 'nullable|integer',
            'air_import_id'         => 'nullable|integer',
        ]);

        $data['company_id'] = $companyId;
        $release = $this->customsService->createCustomsRelease($data);

        return response()->json([
            'success' => true,
            'message' => 'CBP Form 3461 Customs Release granted (1C Release Permitted).',
            'data'    => $release,
        ], 201);
    }
}
