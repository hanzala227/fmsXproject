<?php

namespace App\Http\Controllers;

use App\Models\ContainerType;
use App\Services\SafeError;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContainerTypeController extends Controller
{
    public function index()
    {
        $containerTypes = ContainerType::forCurrentTenant()->orderBy('code')->paginate(25);
        return view('settings.container-types', compact('containerTypes'));
    }

    public function store(Request $request)
    {
        try {
            $companyId = auth()->user()?->company_id;

            $validated = $request->validate([
                'code' => [
                    'required',
                    'string',
                    'max:20',
                    Rule::unique('container_types', 'code')->where(function ($q) use ($companyId) {
                        return $companyId ? $q->where('company_id', $companyId) : $q->whereNull('company_id');
                    }),
                ],
                'name' => 'nullable|string|max:255',
                'description' => 'required|string|max:255',
                'ams_type_code' => 'nullable|string|max:50',
                'type' => 'nullable|string|max:50',
                'teu' => 'nullable|numeric|min:0|max:99.99',
                'is_active' => 'nullable|boolean'
            ]);

            $validated['name'] = $validated['name'] ?? $validated['code'];
            $validated['teu'] = $validated['teu'] ?? 1.00;
            $validated['is_active'] = $validated['is_active'] ?? true;
            $validated['company_id'] = $companyId;

            $containerType = ContainerType::create($validated);

            return response()->json([
                'success' => true,
                'message' => 'Container type created successfully',
                'containerType' => $containerType
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: ' . implode(', ', \Illuminate\Support\Arr::flatten($e->errors())),
                'errors' => $e->errors()
            ], 422);
        } catch (\Illuminate\Database\QueryException $e) {
            if (($e->errorInfo[1] ?? 0) == 1062 || str_contains($e->getMessage(), '1062')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Container type code "' . ($request->input('code')) . '" already exists. Code must be unique.'
                ], 422);
            }
            return response()->json([
                'success' => false,
                'message' => 'Database error occurred while saving.'
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => SafeError::message($e, 'Failed to create container type.')
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $containerType = ContainerType::findOrFail($id);
            $user = auth()->user();

            if ($containerType->isSystemDefault() && (!$user || !$user->isSuperAdmin())) {
                return response()->json([
                    'success' => false,
                    'message' => 'System default container types cannot be modified.'
                ], 403);
            }

            if ($containerType->company_id && (!$user || (!$user->isSuperAdmin() && $containerType->company_id !== $user->company_id))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access to this container type.'
                ], 403);
            }

            $companyId = $containerType->company_id;

            $validated = $request->validate([
                'code' => [
                    'required',
                    'string',
                    'max:20',
                    Rule::unique('container_types', 'code')
                        ->where(function ($q) use ($companyId) {
                            return $companyId ? $q->where('company_id', $companyId) : $q->whereNull('company_id');
                        })
                        ->ignore($id),
                ],
                'name' => 'nullable|string|max:255',
                'description' => 'required|string|max:255',
                'ams_type_code' => 'nullable|string|max:50',
                'type' => 'nullable|string|max:50',
                'teu' => 'nullable|numeric|min:0|max:99.99',
                'is_active' => 'nullable|boolean'
            ]);

            $validated['name'] = $validated['name'] ?? $validated['code'];

            $containerType->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Container type updated successfully',
                'containerType' => $containerType
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: ' . implode(', ', \Illuminate\Support\Arr::flatten($e->errors())),
                'errors' => $e->errors()
            ], 422);
        } catch (\Illuminate\Database\QueryException $e) {
            if (($e->errorInfo[1] ?? 0) == 1062 || str_contains($e->getMessage(), '1062')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Container type code "' . ($request->input('code')) . '" already exists. Code must be unique.'
                ], 422);
            }
            return response()->json([
                'success' => false,
                'message' => 'Database error occurred while updating.'
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => SafeError::message($e, 'Failed to update container type.')
            ], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $containerType = ContainerType::findOrFail($id);
            $user = auth()->user();

            if ($containerType->isSystemDefault() && (!$user || !$user->isSuperAdmin())) {
                return response()->json([
                    'success' => false,
                    'message' => 'System default container types cannot be deleted.'
                ], 403);
            }

            if ($containerType->company_id && (!$user || (!$user->isSuperAdmin() && $containerType->company_id !== $user->company_id))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access to this container type.'
                ], 403);
            }

            $containerType->delete();

            return response()->json([
                'success' => true,
                'message' => 'Container type deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => SafeError::message($e, 'Failed to delete container type.')
            ], 500);
        }
    }

    public function bulkSave(Request $request)
    {
        try {
            $types = $request->input('types', []);
            $savedTypes = [];
            $user = auth()->user();
            $companyId = $this->getCompanyId();

            foreach ($types as $typeData) {
                $id = $typeData['id'] ?? null;
                $code = trim($typeData['code'] ?? '');
                $description = trim($typeData['description'] ?? '');

                if (empty($code) || empty($description)) {
                    continue; // Skip invalid entries
                }

                // If updating existing, verify tenant ownership
                if ($id && is_numeric($id) && intval($id) > 0) {
                    $existing = ContainerType::find($id);
                    if ($existing) {
                        if ($existing->isSystemDefault() && (!$user || !$user->isSuperAdmin())) {
                            return response()->json([
                                'success' => false,
                                'message' => "Cannot modify system default container type: {$code}"
                            ], 403);
                        }
                        if ($existing->company_id && (!$user || (!$user->isSuperAdmin() && $existing->company_id !== $companyId))) {
                            abort(403, "Unauthorized access to container type: {$code}");
                        }
                    }

                    $exists = ContainerType::where('code', $code)
                        ->where('company_id', $companyId)
                        ->where('id', '!=', $id)
                        ->exists();
                } else {
                    $exists = ContainerType::where('code', $code)
                        ->where('company_id', $companyId)
                        ->exists();
                }

                if ($exists) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Container type code "' . $code . '" already exists for your company.'
                    ], 422);
                }

                $payload = [
                    'code' => $code,
                    'name' => !empty($typeData['name']) ? trim($typeData['name']) : $code,
                    'description' => $description,
                    'ams_type_code' => !empty($typeData['ams_type_code']) ? trim($typeData['ams_type_code']) : null,
                    'type' => !empty($typeData['type']) ? trim($typeData['type']) : null,
                    'teu' => isset($typeData['teu']) ? floatval($typeData['teu']) : 1.00,
                    'is_active' => filter_var($typeData['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    'company_id' => $companyId,
                ];

                if ($id && is_numeric($id) && intval($id) > 0) {
                    $type = ContainerType::find($id);
                    if ($type) {
                        $type->update($payload);
                        $savedTypes[] = $type;
                    }
                } else {
                    $type = ContainerType::create($payload);
                    $savedTypes[] = $type;
                }
            }

            return response()->json([
                'success' => true,
                'message' => count($savedTypes) . ' container type(s) saved successfully',
                'types' => $savedTypes
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (($e->errorInfo[1] ?? 0) == 1062 || str_contains($e->getMessage(), '1062')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Duplicate container type code detected. Each code must be unique.'
                ], 422);
            }
            return response()->json([
                'success' => false,
                'message' => 'Database query error occurred.'
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => SafeError::message($e, 'Failed to save container types.')
            ], 500);
        }
    }

    public function exportCsv(Request $request)
    {
        $query = ContainerType::forCurrentTenant()->orderBy('code');
        
        if ($request->has('filter_code')) {
            $query->where('code', 'like', '%' . $request->filter_code . '%');
        }
        if ($request->has('filter_description')) {
            $query->where('description', 'like', '%' . $request->filter_description . '%');
        }
        if ($request->has('filter_type')) {
            $query->where('type', 'like', '%' . $request->filter_type . '%');
        }
        
        $types = $query->get();

        $filename = 'container-types-' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($types) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Code', 'Name', 'Description', 'AMS Type Code', 'Type', 'TEU', 'Active']);

            foreach ($types as $type) {
                fputcsv($file, [
                    $type->code,
                    $type->name,
                    $type->description,
                    $type->ams_type_code,
                    $type->type,
                    $type->teu,
                    $type->is_active ? 'Yes' : 'No',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
