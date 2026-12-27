<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Rules\IataMawbRule;
use App\Support\AirTactWeight;

class UpdateAirExportRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        $gross = floatval($this->input('gross_weight', 0));
        $cbm = floatval($this->input('volume') ?? $this->input('volume_cbm', 0));
        $chargeable = floatval($this->input('chargeable_weight', 0));
        $clampedMawb = AirTactWeight::clampChargeable($gross, $cbm, $chargeable);

        $merge = [];
        if ($this->has('is_ecommerce')) {
            $merge['is_ecommerce'] = filter_var($this->is_ecommerce, FILTER_VALIDATE_BOOLEAN);
        }
        if ($this->has('is_blocked')) {
            $merge['is_blocked'] = filter_var($this->is_blocked, FILTER_VALIDATE_BOOLEAN);
        }
        if ($this->has('is_direct_master')) {
            $merge['is_direct_master'] = filter_var($this->is_direct_master, FILTER_VALIDATE_BOOLEAN);
        }
        if ($this->has('internal_remark') || $this->has('memo')) {
            $merge['internal_remark'] = $this->internal_remark ?? $this->memo;
        }

        // IATA TACT Rule: Automatically guarantee chargeable weight >= max(gross, ceil_to_0.5(cbm * 166.6667))
        if ($clampedMawb > $chargeable || ($clampedMawb > 0 && $chargeable == 0)) {
            $merge['chargeable_weight'] = $clampedMawb;
        }

        if (is_array($this->input('hbls'))) {
            $merge['hbls'] = AirTactWeight::clampHbls($this->input('hbls'));
        }

        $this->merge($merge);
    }

    public function rules()
    {
        $companyId = auth()->user()?->company_id ?? 1;
        $param = $this->route('air_export');
        $id = is_object($param) ? ($param->id ?? null) : $param;

        return [
            'file_no' => [
                'required',
                'string',
                Rule::unique('air_exports', 'file_no')->where(fn($q) => $q->where('company_id', $companyId))->ignore($id),
            ],
            'mawb_no' => ['nullable', 'string', new IataMawbRule()],
            'booking_no' => 'nullable|string',
            'post_date' => 'nullable|date',
            'office_id' => 'nullable|exists:offices,id',
            'op_id' => 'nullable|exists:users,id',
            'forwarding_agent_id' => 'nullable|exists:trade_partners,id',
            'oversea_agent_id' => 'nullable|exists:trade_partners,id',
            'carrier_id' => 'nullable|exists:trade_partners,id',
            'acct_carrier_id' => 'nullable|exists:trade_partners,id',

            'flight_no' => 'nullable|string',
            'dep_port_id' => 'nullable|exists:ports,id',
            'dst_port_id' => 'nullable|exists:ports,id',
            'etd' => 'nullable|date',
            'eta' => 'nullable|date|after_or_equal:etd',
            'atd' => 'nullable|date',
            'ata' => 'nullable|date|after_or_equal:atd',

            'pkg_qty' => 'nullable|numeric',
            'pkg_unit_id' => 'nullable|exists:package_units,id',
            'gross_weight' => 'nullable|numeric',
            'chargeable_weight' => [
                'nullable',
                'numeric',
                function ($attribute, $value, $fail) {
                    $gross = floatval($this->input('gross_weight', 0));
                    $cbm = floatval($this->input('volume') ?? $this->input('volume_cbm', 0));
                    $minVolumetric = AirTactWeight::volumetricWeight($cbm);
                    $minRequired = AirTactWeight::minimumChargeable($gross, $cbm);
                    if ($minRequired > 0 && floatval($value) < ($minRequired - 0.05)) {
                        $fail("Chargeable weight cannot be less than {$minRequired} kg (Gross: {$gross} kg, IATA 1:6 Volumetric: {$minVolumetric} kg).");
                    }
                }
            ],
            'volume' => 'nullable|numeric',
            'buying_rate' => 'nullable|numeric',
            'selling_rate' => 'nullable|numeric',
            'buying_rate_unit' => 'nullable|string|max:10',
            'selling_rate_unit' => 'nullable|string|max:10',

            'freight_term' => 'nullable|string',
            'is_ecommerce' => 'boolean',
            'sales_type' => 'nullable|string',
            'is_blocked' => 'boolean',
            'is_direct_master' => 'boolean',
            'cargo_type' => 'nullable|string|max:100',
            'display_unit' => 'nullable|string|max:20',
            'internal_remark' => 'nullable|string',

            // Direct Master fields
            'agent_ref_no' => 'nullable|string',
            'dm_customer_id' => 'nullable|exists:trade_partners,id',
            'dm_shipper_id' => 'nullable|exists:trade_partners,id',
            'dm_bill_to_id' => 'nullable|exists:trade_partners,id',
            'dm_consignee_id' => 'nullable|exists:trade_partners,id',
            'dm_notify_id' => 'nullable|exists:trade_partners,id',
            'dm_sales_person_id' => 'nullable|exists:users,id',

            // MAWB party fields
            'shipper_id' => 'nullable|exists:trade_partners,id',
            'consignee_id' => 'nullable|exists:trade_partners,id',
            'notify_id' => 'nullable|exists:trade_partners,id',
            'actual_shipper_id' => 'nullable|exists:trade_partners,id',

            // Additional fields
            'incoterm_id' => 'nullable|max:255',
            'mark_number' => 'nullable|string',
            'service_term_from' => 'nullable|string',
            'service_term_to' => 'nullable|string',
            'agent_id' => 'nullable|exists:trade_partners,id',
            'co_loader_id' => 'nullable|exists:trade_partners,id',
            'trans_port_id' => 'nullable|exists:ports,id',
            'trans_port1_id' => 'nullable|exists:ports,id',
            'trans_port2_id' => 'nullable|exists:ports,id',
            'trans_port3_id' => 'nullable|exists:ports,id',
            'delivery_port_id' => 'nullable|exists:ports,id',
            'route_data' => 'nullable|array',
            'other_charges' => 'nullable|array',
            'accounting_info' => 'nullable|array',
            'commodities' => 'nullable|array',
            'itn_no' => 'nullable|string|max:255',
            'cers_no' => 'nullable|string|max:255',
            'reference_no' => 'nullable|string|max:255',
            'awb_date' => 'nullable|date',
            'cargo_ready_date' => 'nullable|date',
            'issuing_carrier' => 'nullable|string|max:255',
            'awb_type' => 'nullable|string|max:50',
            'dv_carriage' => 'nullable|string|max:255',
            'dv_customs' => 'nullable|string|max:255',
            'insurance' => 'nullable|string|max:255',
            'wt_val' => 'nullable|string|max:255',
            'other_term' => 'nullable|string|max:255',

            'hbls' => 'nullable|array',
            'hbls.*.id' => 'nullable|integer',
            'hbls.*.hawb_no' => 'nullable|string',
            'hbls.*.customer_id' => 'nullable|exists:trade_partners,id',
            'hbls.*.shipper_id' => 'nullable|exists:trade_partners,id',
            'hbls.*.consignee_id' => 'nullable|exists:trade_partners,id',
            'hbls.*.notify_party_id' => 'nullable|exists:trade_partners,id',
            'hbls.*.sales_person_id' => 'nullable|exists:users,id',
            'hbls.*.pkg_qty' => 'nullable|numeric',
            'hbls.*.pkg_unit_id' => 'nullable|exists:package_units,id',
            'hbls.*.gross_weight' => 'nullable|numeric',
            'hbls.*.chargeable_weight' => 'nullable|numeric',
            'hbls.*.volume' => 'nullable|numeric',
            'hbls.*.buying_rate' => 'nullable|numeric',
            'hbls.*.selling_rate' => 'nullable|numeric',
            'hbls.*.buying_rate_unit' => 'nullable|string|max:10',
            'hbls.*.selling_rate_unit' => 'nullable|string|max:10',
            'hbls.*.acct_carrier_id' => 'nullable|exists:trade_partners,id',
            'hbls.*.op_id' => 'nullable|exists:users,id',
            'hbls.*.is_blocked' => 'boolean',
            'hbls.*.commodity' => 'nullable|string',
            'hbls.*.incoterms_id' => 'nullable|string',
            'hbls.*.freight_term' => 'nullable|string',
            'hbls.*.sales_type' => 'nullable|string',
            'hbls.*.hbl_remark' => 'nullable|string',
            'hbls.*.booking_date' => 'nullable|date',
            'hbls.*.itn_no' => 'nullable|string',
            'hbls.*.departure' => 'nullable|string',
            'hbls.*.destination' => 'nullable|string',
            'hbls.*.feta' => 'nullable|date',
            'hbls.*.cargo_type' => 'nullable|string',
            'hbls.*.ship_type' => 'nullable|string',
            'hbls.*.display_unit' => 'nullable|string',
            'hbls.*.bill_to' => 'nullable|string',
            'hbls.*.cargo_pickup' => 'nullable|string',
            'hbls.*.delivery_to' => 'nullable|string',
            'hbls.*.oversea_agent_id' => 'nullable|exists:trade_partners,id',
            'hbls.*.quotation_no' => 'nullable|string',
            'hbls.*.issuing_carrier' => 'nullable|string',
            'hbls.*.booking_no' => 'nullable|string',
            'hbls.*.cargo_ready_date' => 'nullable|date',
            'hbls.*.dv_carriage' => 'nullable|numeric',
            'hbls.*.dv_customs' => 'nullable|numeric',
            'hbls.*.insurance' => 'nullable|numeric',
            'hbls.*.other_charge_term' => 'nullable|string',
            'hbls.*.mark' => 'nullable|string',
            'hbls.*.description' => 'nullable|string',
            'hbls.*.remark' => 'nullable|string',

            'charges' => 'nullable|array',
            
            'routes' => 'nullable|array',
            'routes.*.airport_id' => 'nullable|exists:ports,id',
            'routes.*.eta' => 'nullable|date',
            'routes.*.ata' => 'nullable|date',
            'routes.*.etd' => 'nullable|date',
            'routes.*.atd' => 'nullable|date',
            'routes.*.flight_no' => 'nullable|string|max:255',
            'routes.*.carrier_id' => 'nullable|exists:trade_partners,id',
        ];
    }
}
