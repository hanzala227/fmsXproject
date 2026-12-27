<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\TradePartner;
use Illuminate\Http\Request;

class TradePartnerQuickController extends Controller
{
    /**
     * Return the small set of fields used by the quick add/edit modal.
     */
    public function show(TradePartner $tradePartner)
    {
        return response()->json([
            'success' => true,
            'data' => [
                'id' => $tradePartner->id,
                'code' => $tradePartner->code,
                'type' => $tradePartner->type,
                'name' => $tradePartner->name,
                'print_name' => $tradePartner->print_name,
                'alias' => $tradePartner->alias,
                'local_name' => $tradePartner->local_name,
                'local_address' => $tradePartner->local_address,
                'city' => $tradePartner->city,
                'state' => $tradePartner->state,
                'zip_code' => $tradePartner->zip_code,
                'country_id' => $tradePartner->country_id,
                'phone' => $tradePartner->phone,
                'fax' => $tradePartner->fax,
                'email' => $tradePartner->email,
                'url' => $tradePartner->url,
                'tax_id' => $tradePartner->tax_id,
                'status' => $tradePartner->status,
                'credit_term_days' => $tradePartner->credit_term_days,
                'credit_limit' => $tradePartner->credit_limit,
                'remark' => $tradePartner->remark,
            ],
        ]);
    }

    /**
     * Create a trade partner from the quick modal.
     */
    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        $data['type'] = $data['type'] ?? 'CS';
        $data['status'] = $data['status'] ?? 'BUSINESS';
        $data['print_name'] = $request->input('print_name') ?: $data['name'];
        $data['country_id'] = $data['country_id'] ?? Country::query()->value('id');

        $companyId = $this->getCompanyId();
        $data['company_id'] = $companyId;
        $data['code'] = $this->generateCode($data['type'], $companyId);

        $tradePartner = TradePartner::create($data);

        return response()->json([
            'success' => true,
            'id' => $tradePartner->id,
            'name' => $tradePartner->name,
            'code' => $tradePartner->code,
        ]);
    }

    /**
     * Update only the safe quick-edit fields. Relations are left untouched.
     */
    public function update(Request $request, TradePartner $tradePartner)
    {
        $data = $request->validate($this->rules(true));

        if (isset($data['name']) && !$request->filled('print_name')) {
            $data['print_name'] = $data['name'];
        }

        $tradePartner->update($data);

        return response()->json([
            'success' => true,
            'id' => $tradePartner->id,
            'name' => $tradePartner->name,
            'code' => $tradePartner->code,
        ]);
    }

    /**
     * Validation rules shared by store and update.
     */
    private function rules(bool $partial = false): array
    {
        $presence = $partial ? 'sometimes|' : '';

        return [
            'name' => $presence . 'required|string|max:255',
            'type' => $presence . 'nullable|string|max:50',
            'alias' => $presence . 'nullable|string|max:255',
            'local_name' => $presence . 'nullable|string|max:255',
            'local_address' => $presence . 'nullable|string',
            'city' => $presence . 'nullable|string|max:255',
            'state' => $presence . 'nullable|string|max:255',
            'zip_code' => $presence . 'nullable|string|max:50',
            'country_id' => $presence . 'nullable|integer|exists:countries,id',
            'phone' => $presence . 'nullable|string|max:50',
            'fax' => $presence . 'nullable|string|max:50',
            'email' => $presence . 'nullable|email|max:255',
            'url' => $presence . 'nullable|string|max:255',
            'tax_id' => $presence . 'nullable|string|max:100',
            'status' => $presence . 'nullable|in:BUSINESS,PRE_BUSINESS,INACTIVE',
            'credit_term_days' => $presence . 'nullable|integer|min:0',
            'credit_limit' => $presence . 'nullable|numeric|min:0',
            'remark' => $presence . 'nullable|string',
        ];
    }

    /**
     * Generate the next trade partner code for the tenant.
     */
    private function generateCode(string $type, int $companyId): string
    {
        $query = TradePartner::withoutGlobalScopes()
            ->withTrashed()
            ->where('company_id', $companyId);

        $maxCount = (clone $query)->count();
        $prefix = strtoupper(substr($type ?: 'TP', 0, 2));

        $code = $prefix . str_pad((string) ($maxCount + 1), 5, '0', STR_PAD_LEFT);
        while ((clone $query)->where('code', $code)->exists()) {
            $maxCount++;
            $code = $prefix . str_pad((string) ($maxCount + 1), 5, '0', STR_PAD_LEFT);
        }

        return $code;
    }
}
