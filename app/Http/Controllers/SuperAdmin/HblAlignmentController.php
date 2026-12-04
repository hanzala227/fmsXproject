<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\HblPrintPreset;
use Illuminate\Http\Request;

class HblAlignmentController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Only Super Admin can manage HBL alignment.');

        $presets = HblPrintPreset::orderBy('template_key')->orderBy('preset_name')->get();
        $companies = \App\Models\Company::orderBy('name')->get(['id', 'name']);
        $latestShipmentId = \App\Models\OceanExport::withoutGlobalScopes()->latest('id')->value('id');
        $templates = [
            ['key' => 'silk_container', 'name' => 'SILK CONTAINER LINES'],
            ['key' => 'ntg_air', 'name' => 'NTG AIR'],
            ['key' => 'united_american', 'name' => 'UNITED AMERICAN LINE'],
            ['key' => 'ocean_blue', 'name' => 'OCEAN BLUE EXPRESS'],
            ['key' => 'transamerica', 'name' => 'TRANSAMERICA LOGISTICS'],
        ];

        return view('super-admin.hbl-alignment.index', compact('presets', 'companies', 'latestShipmentId', 'templates'));
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Only Super Admin can manage HBL alignment.');

        $validated = $request->validate([
            'id'            => 'nullable|integer|exists:hbl_print_presets,id',
            'company_id'    => 'nullable|integer|exists:companies,id',
            'template_key'  => 'required|string|max:64',
            'preset_name'   => 'required|string|max:100',
            'offset_x_mm'   => 'required|numeric|min:-50|max:50',
            'offset_y_mm'   => 'required|numeric|min:-50|max:50',
            'scale_pct'     => 'required|numeric|min:70|max:130',
            'field_offsets' => 'nullable|array',
            'is_default'    => 'boolean',
        ]);

        $isDefault = (bool) ($validated['is_default'] ?? false);
        $companyId = $validated['company_id'] ?? null;

        if ($isDefault) {
            HblPrintPreset::where('template_key', $validated['template_key'])
                ->when($companyId, fn($q) => $q->where('company_id', $companyId), fn($q) => $q->whereNull('company_id'))
                ->update(['is_default' => false]);
        }

        $payload = [
            'company_id'    => $companyId,
            'template_key'  => $validated['template_key'],
            'preset_name'   => $validated['preset_name'],
            'offset_x_mm'   => $validated['offset_x_mm'],
            'offset_y_mm'   => $validated['offset_y_mm'],
            'scale_pct'     => $validated['scale_pct'],
            'field_offsets' => $validated['field_offsets'] ?? [],
            'is_default'    => $isDefault,
            'created_by'    => auth()->id(),
        ];

        if (!empty($validated['id'])) {
            $preset = HblPrintPreset::findOrFail($validated['id']);
            $preset->update($payload);
        } else {
            $preset = HblPrintPreset::create($payload);
        }

        return response()->json([
            'success' => true,
            'preset'  => $preset->fresh(),
        ]);
    }

    public function destroy(HblPrintPreset $preset)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403, 'Only Super Admin can manage HBL alignment.');

        $preset->delete();

        return response()->json(['success' => true]);
    }
}
