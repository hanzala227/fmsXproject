{{-- Silk Container Lines Template --}}
<style>
#silk-container-template {
    position: relative;
    width: 794px;
    height: 1123px;
    margin: 0 auto;
    background: #fff;
    overflow: hidden;
}
#silk-container-template img {
    width: 100%;
    height: 100%;
    display: block;
}

/* Precision Alignment for Silk Container Lines Pre-Printed Stationery */
#silk_shipper {
    top: 3.6%;
    left: 2.8%;
    width: 44.5%;
    height: 7.6%;
    font-size: 9.5px;
    font-weight: 600;
    line-height: 1.35;
}

#silk_consignee {
    top: 12.8%;
    left: 2.8%;
    width: 44.5%;
    height: 7.8%;
    font-size: 9.5px;
    font-weight: 600;
    line-height: 1.35;
}

#silk_notify {
    top: 22.5%;
    left: 2.8%;
    width: 44.5%;
    height: 7.4%;
    font-size: 9.5px;
    font-weight: 600;
    line-height: 1.35;
}

#silk_date_issue {
    top: 23.2%;
    left: 49.0%;
    width: 22.5%;
    height: 3.4%;
    font-size: 10px;
    font-weight: 700;
    font-family: monospace;
}

#silk_bl_no {
    top: 23.2%;
    left: 73.0%;
    width: 22.5%;
    height: 3.4%;
    font-size: 11px;
    font-weight: 800;
    font-family: monospace;
    letter-spacing: 0.5px;
}

#silk_delivery_agent {
    top: 28.0%;
    left: 49.0%;
    width: 46.5%;
    height: 9.5%;
    font-size: 9px;
    font-weight: 600;
    line-height: 1.3;
}

/* Routing Grid */
#silk_receipt {
    top: 31.6%;
    left: 2.8%;
    width: 22.2%;
    height: 2.4%;
    font-size: 9px;
    font-weight: 600;
}

#silk_pol {
    top: 31.6%;
    left: 25.8%;
    width: 22.0%;
    height: 2.4%;
    font-size: 9px;
    font-weight: 700;
}

#silk_vessel {
    top: 35.6%;
    left: 2.8%;
    width: 22.2%;
    height: 2.4%;
    font-size: 9px;
    font-weight: 600;
}

#silk_voyage {
    top: 35.6%;
    left: 25.8%;
    width: 22.0%;
    height: 2.4%;
    font-size: 9px;
    font-weight: 700;
}

#silk_pod {
    top: 39.8%;
    left: 2.8%;
    width: 22.2%;
    height: 2.4%;
    font-size: 9px;
    font-weight: 700;
}

#silk_del {
    top: 39.8%;
    left: 25.8%;
    width: 22.0%;
    height: 2.4%;
    font-size: 9px;
    font-weight: 600;
}

#silk_final_dest {
    top: 39.8%;
    left: 48.8%;
    width: 15.5%;
    height: 2.4%;
    font-size: 8.5px;
    font-weight: 600;
}

#silk_freight_pay {
    top: 39.8%;
    left: 65.0%;
    width: 15.5%;
    height: 2.4%;
    font-size: 8.5px;
    font-weight: 700;
}

#silk_orig_bl {
    top: 39.8%;
    left: 81.0%;
    width: 14.5%;
    height: 2.4%;
    font-size: 8.5px;
    font-weight: 700;
    text-align: center;
}

/* Cargo Columns */
#silk_marks {
    top: 46.2%;
    left: 2.8%;
    width: 22.2%;
    height: 28.5%;
    font-size: 8.5px;
    font-weight: 600;
    line-height: 1.35;
    white-space: pre-wrap;
}

#silk_pkgs {
    top: 46.2%;
    left: 25.8%;
    width: 12.0%;
    height: 28.5%;
    font-size: 9.5px;
    font-weight: 700;
    text-align: center;
    line-height: 1.35;
}

#silk_desc {
    top: 46.2%;
    left: 38.6%;
    width: 34.0%;
    height: 28.5%;
    font-size: 8.5px;
    font-weight: 600;
    line-height: 1.35;
    white-space: pre-wrap;
}

#silk_weight {
    top: 46.2%;
    left: 73.4%;
    width: 10.8%;
    height: 28.5%;
    font-size: 9px;
    font-weight: 700;
    text-align: right;
    line-height: 1.35;
}

#silk_measure {
    top: 46.2%;
    left: 84.9%;
    width: 10.4%;
    height: 28.5%;
    font-size: 9px;
    font-weight: 700;
    text-align: right;
    line-height: 1.35;
}

/* Shipped on Board & Bottom Execution */
#silk_shipped_on_board {
    top: 76.5%;
    left: 23.5%;
    width: 28%;
    height: 2.2%;
    font-size: 9px;
    font-weight: 700;
}

#silk_dated {
    top: 79.2%;
    left: 7.5%;
    width: 44.5%;
    height: 2.2%;
    font-size: 9px;
    font-weight: 700;
}

#silk_freight_charges {
    top: 85.0%;
    left: 2.8%;
    width: 23.0%;
    height: 9.0%;
    font-size: 8.5px;
    font-weight: 700;
}

#silk_prepaid {
    top: 85.0%;
    left: 27.0%;
    width: 13.0%;
    height: 9.0%;
    text-align: center;
    font-size: 9px;
    font-weight: 800;
}

#silk_collect {
    top: 85.0%;
    left: 40.5%;
    width: 13.0%;
    height: 9.0%;
    text-align: center;
    font-size: 9px;
    font-weight: 800;
}

/* Print Specific Rules for Precision Laser/Typewriter Alignment */
@media print {
    /* Fixed A4 box so % coordinates never stretch on other paper sizes */
    body.stationery-text-mode #silk-container-template {
        width: 210mm !important;
        height: 297mm !important;
        margin: 0 !important;
    }
}
/* Stationery fonts. Outside @media print (the class is only set while printing) so the
   pre-print fit step in hbl-print measures text in the same font that will print. */
body.stationery-text-mode .hbl-field {
    font-family: "Courier New", Courier, "Lucida Console", monospace !important;
    font-weight: 700 !important;
    color: #000 !important;
    letter-spacing: 0.2px !important;
}
/* This stylesheet is global: keep the forced size for the other templates only.
   Silk fields use their own sizes (or calibration) so narrow boxes don't clip. */
body.stationery-text-mode .template-container:not(#tpl-silk_container) .hbl-field {
    font-size: 9.5px !important;
}
body.stationery-text-mode #silk_bl_no {
    font-size: 11px !important;
    font-weight: 800 !important;
}
</style>

<div id="silk-container-template">
    <img src="/hbl-backgrounds/silk-container-page-1.png" alt="Silk Container Lines">
    
    <textarea id="silk_shipper" class="hbl-field">{{ $data['shipper'] ?? '' }}</textarea>
    <textarea id="silk_consignee" class="hbl-field">{{ $data['consignee'] ?? '' }}</textarea>
    <textarea id="silk_notify" class="hbl-field">{{ $data['notify_party'] ?? '' }}</textarea>
    
    <input type="text" id="silk_date_issue" class="hbl-field" value="{{ $data['date_of_issue'] ?? '' }}">
    <input type="text" id="silk_bl_no" class="hbl-field" value="{{ $data['hbl_number'] ?? '' }}">
    
    <textarea id="silk_delivery_agent" class="hbl-field">{{ $data['delivery_agent'] ?? '' }}</textarea>
    
    <input type="text" id="silk_receipt" class="hbl-field" value="{{ $data['place_of_receipt'] ?? '' }}">
    <input type="text" id="silk_pol" class="hbl-field" value="{{ $data['port_of_loading'] ?? '' }}">
    <input type="text" id="silk_vessel" class="hbl-field" value="{{ $data['vessel'] ?? '' }}">
    <input type="text" id="silk_voyage" class="hbl-field" value="{{ $data['voyage'] ?? '' }}">
    
    <input type="text" id="silk_pod" class="hbl-field" value="{{ $data['port_of_discharge'] ?? '' }}">
    <input type="text" id="silk_del" class="hbl-field" value="{{ $data['place_of_delivery'] ?? '' }}">
    <input type="text" id="silk_final_dest" class="hbl-field" value="{{ $data['final_destination'] ?? '' }}">
    <input type="text" id="silk_freight_pay" class="hbl-field" value="{{ $data['freight_payable_at'] ?? '' }}">
    <input type="text" id="silk_orig_bl" class="hbl-field" value="THREE (3)">
    
    <textarea id="silk_marks" class="hbl-field">{{ $data['marks_numbers'] ?? '' }}</textarea>
    <textarea id="silk_pkgs" class="hbl-field">{{ $data['no_of_packages'] ?? '' }}</textarea>
    <textarea id="silk_desc" class="hbl-field">{{ $data['description'] ?? '' }}</textarea>
    <textarea id="silk_weight" class="hbl-field">{{ $data['gross_weight'] ?? '' }}</textarea>
    <textarea id="silk_measure" class="hbl-field">{{ $data['measurement'] ?? '' }}</textarea>
    
    <input type="text" id="silk_shipped_on_board" class="hbl-field" value="{{ $data['shipped_on_board'] ?? $data['vessel'] ?? '' }}">
    <input type="text" id="silk_dated" class="hbl-field" value="{{ $data['date_of_issue'] ?? '' }}">
    <textarea id="silk_freight_charges" class="hbl-field">{{ $data['freight_payable_at'] ?? '' }}</textarea>
    <input type="text" id="silk_prepaid" class="hbl-field" value="{{ $data['prepaid_amount'] ?? '' }}">
    <input type="text" id="silk_collect" class="hbl-field" value="{{ $data['collect_amount'] ?? '' }}">
</div>
