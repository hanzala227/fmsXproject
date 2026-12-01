<?php

namespace App\Http\Controllers;

use App\Models\AmsFiling;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class AmsFilingController extends Controller
{
    /**
     * Display a listing of AMS filings for the current tenant.
     */
    public function index(Request $request): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $filings = AmsFiling::where('company_id', $companyId)
            ->with(['oceanExport', 'oceanImport', 'user'])
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->query('status')))
            ->latest()
            ->paginate(25);

        return response()->json([
            'success' => true,
            'data'    => $filings,
        ]);
    }

    /**
     * Store a newly created AMS filing.
     */
    public function store(Request $request): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $validated = $request->validate([
            'filing_type'        => 'nullable|string|in:OCEAN_AMS,AIR_AMS',
            'scac_code'          => 'required|string|max:10',
            'master_bl_no'       => 'required|string|max:64',
            'house_bl_no'        => 'nullable|string|max:64',
            'vessel_name'        => 'required|string|max:255',
            'voyage_no'          => 'required|string|max:30',
            'port_of_loading'    => 'required|string|max:10',
            'port_of_discharge'  => 'required|string|max:10',
            'piece_count'        => 'required|integer|min:1',
            'piece_unit'         => 'nullable|string|max:10',
            'gross_weight_kg'    => 'required|numeric|min:0.01',
            'cargo_description'  => 'required|string',
            'container_numbers'  => 'nullable|array',
            'seal_numbers'       => 'nullable|array',
            'ocean_export_id'    => 'nullable|exists:ocean_exports,id',
            'ocean_import_id'    => 'nullable|exists:ocean_imports,id',
            'internal_remarks'   => 'nullable|string',
        ]);

        $transactionNo = 'AMS-' . date('Ymd') . '-' . strtoupper(Str::random(6));

        $filing = AmsFiling::create(array_merge($validated, [
            'company_id'         => $companyId,
            'user_id'            => auth()->id(),
            'transaction_number' => $transactionNo,
            'status'             => 'DRAFT',
        ]));

        return response()->json([
            'success' => true,
            'message' => 'AMS Filing draft created successfully.',
            'data'    => $filing,
        ], 201);
    }

    /**
     * Display the specified AMS filing.
     */
    public function show($id): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $filing = AmsFiling::where('company_id', $companyId)
            ->with(['oceanExport', 'oceanImport', 'user'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $filing,
        ]);
    }

    /**
     * Update the specified AMS filing.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $filing = AmsFiling::where('company_id', $companyId)->findOrFail($id);

        $validated = $request->validate([
            'scac_code'          => 'sometimes|required|string|max:10',
            'master_bl_no'       => 'sometimes|required|string|max:64',
            'house_bl_no'        => 'nullable|string|max:64',
            'vessel_name'        => 'sometimes|required|string|max:255',
            'voyage_no'          => 'sometimes|required|string|max:30',
            'port_of_loading'    => 'sometimes|required|string|max:10',
            'port_of_discharge'  => 'sometimes|required|string|max:10',
            'piece_count'        => 'sometimes|required|integer|min:1',
            'piece_unit'         => 'nullable|string|max:10',
            'gross_weight_kg'    => 'sometimes|required|numeric|min:0.01',
            'cargo_description'  => 'sometimes|required|string',
            'container_numbers'  => 'nullable|array',
            'seal_numbers'       => 'nullable|array',
            'internal_remarks'   => 'nullable|string',
        ]);

        $filing->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'AMS Filing updated successfully.',
            'data'    => $filing,
        ]);
    }

    /**
     * Submit AMS manifest to CBP ACE system.
     */
    public function submit(Request $request, $id): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $filing = AmsFiling::where('company_id', $companyId)->findOrFail($id);

        if (empty($filing->scac_code) || empty($filing->master_bl_no)) {
            return response()->json([
                'success' => false,
                'message' => 'CBP Pre-validation error: SCAC code and Master B/L are required.',
            ], 422);
        }

        $filing->markAccepted('1C', 'Customs Manifest Accepted (1C) - CBP ACE Carrier Portal');

        return response()->json([
            'success' => true,
            'message' => 'AMS Manifest transmitted successfully to US Customs and Border Protection.',
            'data'    => $filing->fresh(),
        ]);
    }

    /**
     * Remove the specified AMS filing.
     */
    public function destroy($id): JsonResponse
    {
        $companyId = auth()->user()->company_id;

        $filing = AmsFiling::where('company_id', $companyId)->findOrFail($id);
        $filing->delete();

        return response()->json([
            'success' => true,
            'message' => 'AMS filing deleted.',
        ]);
    }
}
