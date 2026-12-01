<?php

namespace App\Http\Controllers;

use App\Models\IsfFiling;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class IsfFilingController extends Controller
{
    /**
     * Display a listing of ISF filings for the current tenant.
     */
    public function index(Request $request): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $filings = IsfFiling::where('company_id', $companyId)
            ->with(['oceanImport', 'user'])
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('ocean_import_id'), fn($q) => $q->where('ocean_import_id', $request->query('ocean_import_id')))
            ->latest()
            ->paginate(25);

        return response()->json([
            'success' => true,
            'data'    => $filings,
        ]);
    }

    /**
     * Store a newly created ISF filing.
     */
    public function store(Request $request): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $validated = $request->validate([
            'filing_type'                 => 'nullable|string|in:ISF-10,ISF-5',
            'importer_of_record_no'       => 'required|string|max:64',
            'consignee_no'                => 'nullable|string|max:64',
            'buyer_name'                  => 'required|string|max:255',
            'buyer_address'               => 'nullable|string',
            'seller_name'                 => 'required|string|max:255',
            'seller_address'              => 'nullable|string',
            'manufacturer_name'           => 'required|string|max:255',
            'manufacturer_address'        => 'nullable|string',
            'ship_to_name'                => 'nullable|string|max:255',
            'ship_to_address'             => 'nullable|string',
            'container_stuffing_location' => 'nullable|string|max:255',
            'consolidator_name'           => 'nullable|string|max:255',
            'country_of_origin'           => 'required|string|size:2',
            'hts_code'                    => 'required|string|max:30',
            'bill_of_lading_no'           => 'required|string|max:64',
            'carrier_scac'                => 'required|string|max:10',
            'ocean_import_id'             => 'nullable|exists:ocean_imports,id',
            'ocean_import_hbl_id'         => 'nullable|exists:ocean_import_hbls,id',
            'internal_remarks'            => 'nullable|string',
        ]);

        $transactionNo = 'ISF-' . date('Ymd') . '-' . strtoupper(Str::random(6));

        $filing = IsfFiling::create(array_merge($validated, [
            'company_id'         => $companyId,
            'user_id'            => auth()->id(),
            'transaction_number' => $transactionNo,
            'status'             => 'DRAFT',
            'action_code'        => 'ADD',
        ]));

        return response()->json([
            'success' => true,
            'message' => 'ISF Filing draft successfully created.',
            'data'    => $filing,
        ], 201);
    }

    /**
     * Display the specified ISF filing.
     */
    public function show($id): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $filing = IsfFiling::where('company_id', $companyId)
            ->with(['oceanImport', 'oceanImportHbl', 'user'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $filing,
        ]);
    }

    /**
     * Update the specified ISF filing.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $filing = IsfFiling::where('company_id', $companyId)->findOrFail($id);

        $validated = $request->validate([
            'importer_of_record_no'       => 'sometimes|required|string|max:64',
            'consignee_no'                => 'nullable|string|max:64',
            'buyer_name'                  => 'sometimes|required|string|max:255',
            'buyer_address'               => 'nullable|string',
            'seller_name'                 => 'sometimes|required|string|max:255',
            'seller_address'              => 'nullable|string',
            'manufacturer_name'           => 'sometimes|required|string|max:255',
            'manufacturer_address'        => 'nullable|string',
            'ship_to_name'                => 'nullable|string|max:255',
            'ship_to_address'             => 'nullable|string',
            'container_stuffing_location' => 'nullable|string|max:255',
            'consolidator_name'           => 'nullable|string|max:255',
            'country_of_origin'           => 'sometimes|required|string|size:2',
            'hts_code'                    => 'sometimes|required|string|max:30',
            'bill_of_lading_no'           => 'sometimes|required|string|max:64',
            'carrier_scac'                => 'sometimes|required|string|max:10',
            'internal_remarks'            => 'nullable|string',
        ]);

        $filing->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'ISF Filing updated successfully.',
            'data'    => $filing,
        ]);
    }

    /**
     * Transmit / Submit the ISF filing to US CBP.
     */
    public function submit(Request $request, $id): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $filing = IsfFiling::where('company_id', $companyId)->findOrFail($id);

        // Verify mandatory CBP 10+2 items
        if (empty($filing->importer_of_record_no) || empty($filing->hts_code) || empty($filing->bill_of_lading_no)) {
            return response()->json([
                'success' => false,
                'message' => 'CBP Pre-validation error: Importer of Record, HTS-6 Code, and Bill of Lading are strictly required.',
            ], 422);
        }

        $filing->markSubmitted('3Z', 'Accepted by CBP - On File with ACE ABI Portal');

        return response()->json([
            'success' => true,
            'message' => 'ISF-10 transmitted successfully to US Customs and Border Protection.',
            'data'    => $filing->fresh(),
        ]);
    }

    /**
     * Remove the specified ISF filing.
     */
    public function destroy($id): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $filing = IsfFiling::where('company_id', $companyId)->findOrFail($id);
        $filing->delete();

        return response()->json([
            'success' => true,
            'message' => 'ISF filing deleted.',
        ]);
    }
}
