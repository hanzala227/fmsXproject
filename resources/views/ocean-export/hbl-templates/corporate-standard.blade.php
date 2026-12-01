{{-- Professional International Freight Corporate Standard Bill of Lading --}}
<style>
.corporate-bl-sheet {
    width: 794px;
    min-height: 1115px;
    max-height: 1120px;
    margin: 0 auto;
    background: #ffffff;
    color: #0f172a;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    font-size: 8.5px;
    line-height: 1.25;
    box-shadow: 0 4px 15px rgba(0,0,0,0.15);
    border: 1.5px solid #000;
    position: relative;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

.corporate-bl-sheet * {
    box-sizing: border-box;
}

/* Corporate Form Grid Structure */
.corp-border-bottom { border-bottom: 1px solid #000; }
.corp-border-top    { border-top: 1px solid #000; }
.corp-border-right  { border-right: 1px solid #000; }
.corp-border-left   { border-left: 1px solid #000; }

.corp-cell {
    padding: 3px 5px;
    position: relative;
    background: #fff;
}

.corp-label {
    font-size: 6.5px;
    font-weight: 700;
    text-transform: uppercase;
    color: #475569;
    letter-spacing: 0.4px;
    display: block;
    margin-bottom: 2px;
    line-height: 1;
}

.corp-input {
    width: 100%;
    border: none;
    outline: none;
    background: transparent;
    font-family: inherit;
    font-size: 8.5px;
    font-weight: 600;
    color: #000;
    padding: 1px 0;
    line-height: 1.2;
}

.corp-textarea {
    width: 100%;
    border: none;
    outline: none;
    background: transparent;
    font-family: inherit;
    font-size: 8px;
    font-weight: 600;
    color: #000;
    padding: 1px 0;
    resize: none;
    line-height: 1.25;
    overflow: hidden;
    white-space: pre-wrap;
}

/* Header Section */
.corp-header-row {
    display: flex;
    min-height: 68px;
    background: #ffffff;
}

.corp-header-left {
    flex: 1.15;
    padding: 6px 10px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.corp-header-right {
    flex: 0.85;
    padding: 4px 6px;
    background: #f8fafc;
}

.corp-org-title {
    font-size: 13px;
    font-weight: 900;
    color: #0f172a;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    margin-bottom: 1px;
}

.corp-doc-type {
    font-size: 9.5px;
    font-weight: 800;
    color: #1e3a8a;
    letter-spacing: 0.8px;
    text-transform: uppercase;
    margin-bottom: 2px;
}

.corp-doc-subtext {
    font-size: 6.5px;
    color: #64748b;
    line-height: 1.1;
    font-style: italic;
}

/* Party Addresses Grid */
.corp-party-row {
    display: flex;
    border-bottom: 1px solid #000;
}

.corp-party-col {
    flex: 1;
    min-height: 64px;
}

/* Transport & Routing Grid */
.corp-transport-row {
    display: flex;
    border-bottom: 1px solid #000;
}

.corp-transport-cell {
    flex: 1;
    padding: 3px 5px;
    min-height: 28px;
}

/* Cargo Grid Table */
.corp-cargo-header {
    display: flex;
    background: #f1f5f9;
    font-size: 7px;
    font-weight: 800;
    text-transform: uppercase;
    border-bottom: 1px solid #000;
    letter-spacing: 0.3px;
}

.corp-cargo-body {
    display: flex;
    flex: 1;
    min-height: 380px;
    max-height: 420px;
}

.corp-cargo-col {
    padding: 4px 5px;
    position: relative;
    overflow: hidden;
}

.corp-col-container { width: 20%; }
.corp-col-marks     { width: 18%; }
.corp-col-packages  { width: 10%; }
.corp-col-desc      { width: 32%; }
.corp-col-weight    { width: 10%; }
.corp-col-measure   { width: 10%; }

.corp-cargo-total-row {
    display: flex;
    border-top: 1px solid #000;
    border-bottom: 1px solid #000;
    background: #f8fafc;
    font-size: 7.5px;
    font-weight: 800;
    padding: 3px 6px;
    align-items: center;
}

/* Bottom Execution & Legal Block */
.corp-bottom-section {
    display: flex;
    min-height: 175px;
    background: #fff;
}

.corp-bottom-left {
    flex: 1.05;
    display: flex;
    flex-direction: column;
}

.corp-bottom-right {
    flex: 0.95;
    padding: 5px 8px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.corp-legal-clause {
    font-size: 6px;
    color: #475569;
    line-height: 1.15;
    text-align: justify;
    margin-bottom: 4px;
}

.corp-sig-box {
    border-top: 1px dashed #64748b;
    padding-top: 4px;
    margin-top: auto;
    text-align: center;
}

/* Print Overrides */
@media print {
    .corporate-bl-sheet {
        width: 100% !important;
        max-width: 196mm !important;
        height: 282mm !important;
        max-height: 282mm !important;
        margin: 0 auto !important;
        box-shadow: none !important;
        border: 1.5px solid #000 !important;
        page-break-inside: avoid !important;
        page-break-after: avoid !important;
        font-size: 8px !important;
    }
    .corp-cargo-body {
        min-height: 380px !important;
        max-height: 395px !important;
    }
}
</style>

<div class="corporate-bl-sheet" id="corporate-freight-doc">
    <!-- Top Header: Title & Document References -->
    <div class="corp-header-row corp-border-bottom">
        <div class="corp-header-left corp-border-right">
            <div class="corp-org-title">{{ $shipment->company->name ?? 'TRANS-GLOBAL FREIGHT FORWARDING CORP.' }}</div>
            <div class="corp-doc-type">MULTIMODAL TRANSPORT BILL OF LADING / OCEAN BILL OF LADING</div>
            <div class="corp-doc-subtext">Issued subject to FIATA / UNCTAD / ICC Uniform Rules for a Multimodal Transport Document. Non-Negotiable unless consigned to Order.</div>
        </div>
        <div class="corp-header-right">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2px;">
                <span class="corp-label" style="font-size:8px; font-weight:900; color:#0f172a;">BILL OF LADING NO.</span>
                <span style="font-family:monospace; font-size:12px; font-weight:900; color:#1e3a8a;">{{ $data['hbl_number'] ?: 'HOE-DRAFT' }}</span>
            </div>
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:2px; font-size:7px;">
                <div><span class="corp-label">BOOKING NO.</span><input class="corp-input" value="{{ $data['booking_number'] ?: '-' }}"></div>
                <div><span class="corp-label">MBL NO.</span><input class="corp-input" value="{{ $data['mbl_number'] ?: '-' }}"></div>
                <div><span class="corp-label">FILE NO.</span><input class="corp-input" value="{{ $shipment->file_no ?: '-' }}"></div>
                <div><span class="corp-label">EXPORT REF.</span><input class="corp-input" value="{{ $data['export_references'] ?: '-' }}"></div>
            </div>
        </div>
    </div>

    <!-- Row 1 Parties: Shipper & References Grid -->
    <div class="corp-party-row">
        <div class="corp-cell corp-border-right" style="flex:1.15; min-height:72px;">
            <span class="corp-label">SHIPPER / EXPORTER (Complete Name & Address)</span>
            <textarea class="corp-textarea" style="height:56px;">{{ $data['shipper'] ?? '' }}</textarea>
        </div>
        <div class="corp-cell" style="flex:0.85; min-height:72px; padding:3px 6px;">
            <span class="corp-label">DOCUMENTARY & TRADE REFERENCES</span>
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:2px; font-size:7px; margin-top:1px;">
                <div><span class="corp-label">QUOTATION NO.</span><input class="corp-input" value="{{ $data['quotation_no'] ?: '-' }}"></div>
                <div><span class="corp-label">S/CONTRACT NO.</span><input class="corp-input" value="{{ $data['sc_no'] ?: '-' }}"></div>
                <div><span class="corp-label">L/C NUMBER</span><input class="corp-input" value="{{ $data['lc_no'] ?: '-' }}"></div>
                <div><span class="corp-label">P.O. NUMBER</span><input class="corp-input" value="{{ $data['po_no'] ?: '-' }}"></div>
                <div><span class="corp-label">SERVICE TERM</span><input class="corp-input" value="{{ $data['service_term'] ?: 'CY/CY (FCL/FCL)' }}"></div>
                <div><span class="corp-label">INCOTERMS</span><input class="corp-input" value="{{ $data['incoterms'] ?: 'CIF' }}"></div>
            </div>
        </div>
    </div>

    <!-- Row 2 Parties: Consignee & Delivery Agent -->
    <div class="corp-party-row">
        <div class="corp-cell corp-border-right" style="flex:1.15; min-height:68px;">
            <span class="corp-label">CONSIGNEE (If "To Order" state To Order of...)</span>
            <textarea class="corp-textarea" style="height:52px;">{{ $data['consignee'] ?? '' }}</textarea>
        </div>
        <div class="corp-cell" style="flex:0.85; min-height:68px;">
            <span class="corp-label">DELIVERY / DESTINATION AGENT (For Cargo Release & Claims)</span>
            <textarea class="corp-textarea" style="height:52px;">{{ $data['delivery_agent'] ?? '' }}</textarea>
        </div>
    </div>

    <!-- Row 3 Parties: Notify Party & Forwarding Agent -->
    <div class="corp-party-row">
        <div class="corp-cell corp-border-right" style="flex:1.15; min-height:68px;">
            <span class="corp-label">NOTIFY PARTY / INTERMEDIATE CONSIGNEE (No responsibility for failure to notify)</span>
            <textarea class="corp-textarea" style="height:52px;">{{ $data['notify_party'] ?? '' }}</textarea>
        </div>
        <div class="corp-cell" style="flex:0.85; min-height:68px;">
            <span class="corp-label">ISSUING / FORWARDING AGENT REFERENCES</span>
            <textarea class="corp-textarea" style="height:52px;">{{ $data['forwarding_agent'] ?? ($data['delivery_agent'] ?? '') }}</textarea>
        </div>
    </div>

    <!-- Transport & Routing Rows -->
    <div class="corp-transport-row">
        <div class="corp-transport-cell corp-border-right" style="flex:1;">
            <span class="corp-label">PRE-CARRIAGE BY</span>
            <input class="corp-input" value="{{ $data['pre_carriage_by'] ?: 'DIRECT ROUTE' }}">
        </div>
        <div class="corp-transport-cell corp-border-right" style="flex:1;">
            <span class="corp-label">PLACE OF RECEIPT</span>
            <input class="corp-input" value="{{ $data['place_of_receipt'] ?: ($data['port_of_loading'] ?? '') }}">
        </div>
        <div class="corp-transport-cell" style="flex:0.85;">
            <span class="corp-label">FINAL DESTINATION (For the Merchant's Reference)</span>
            <input class="corp-input" value="{{ $data['final_destination'] ?: ($data['place_of_delivery'] ?? '') }}">
        </div>
    </div>

    <div class="corp-transport-row">
        <div class="corp-transport-cell corp-border-right" style="flex:1;">
            <span class="corp-label">OCEAN VESSEL & VOYAGE NO.</span>
            <input class="corp-input" value="{{ $data['shipped_on_board'] ?: ($data['vessel'] . ($data['voyage'] ? ' / ' . $data['voyage'] : '')) }}">
        </div>
        <div class="corp-transport-cell corp-border-right" style="flex:1;">
            <span class="corp-label">PORT OF LOADING (POL)</span>
            <input class="corp-input font-bold" value="{{ $data['port_of_loading'] ?? '' }}">
        </div>
        <div class="corp-transport-cell" style="flex:0.85;">
            <span class="corp-label">PORT OF DISCHARGE (POD)</span>
            <input class="corp-input font-bold" value="{{ $data['port_of_discharge'] ?? '' }}">
        </div>
    </div>

    <div class="corp-transport-row">
        <div class="corp-transport-cell corp-border-right" style="flex:1;">
            <span class="corp-label">PLACE OF DELIVERY</span>
            <input class="corp-input" value="{{ $data['place_of_delivery'] ?: ($data['port_of_discharge'] ?? '') }}">
        </div>
        <div class="corp-transport-cell corp-border-right" style="flex:1;">
            <span class="corp-label">TYPE OF MOVEMENT</span>
            <input class="corp-input" value="{{ $data['service_term'] ?: 'FCL / FCL (CY / CY)' }} | {{ $data['cargo_type'] ?: 'GENERAL CARGO' }}">
        </div>
        <div class="corp-transport-cell" style="flex:0.85;">
            <span class="corp-label">FREIGHT PAYABLE AT</span>
            <input class="corp-input font-bold" value="{{ $data['freight_payable_at'] ?: 'PREPAID' }}">
        </div>
    </div>

    <!-- Cargo Table Headers -->
    <div class="corp-cargo-header">
        <div class="corp-col-container corp-border-right" style="padding:3px 5px;">CONTAINER & SEAL NOS.</div>
        <div class="corp-col-marks corp-border-right" style="padding:3px 5px;">MARKS & NUMBERS</div>
        <div class="corp-col-packages corp-border-right" style="padding:3px 5px; text-align:center;">NO. OF PACKAGES</div>
        <div class="corp-col-desc corp-border-right" style="padding:3px 5px;">DESCRIPTION OF PACKAGES & GOODS</div>
        <div class="corp-col-weight corp-border-right" style="padding:3px 5px; text-align:right;">GROSS WEIGHT</div>
        <div class="corp-col-measure" style="padding:3px 5px; text-align:right;">MEASUREMENT</div>
    </div>

    <!-- Cargo Table Body -->
    <div class="corp-cargo-body">
        <!-- Container & Seal Column -->
        <div class="corp-cargo-col corp-col-container corp-border-right">
            @php
                $containerList = [];
                if ($shipment->containers && $shipment->containers->count() > 0) {
                    foreach ($shipment->containers as $cnt) {
                        $type = $cnt->containerType->code ?? ($cnt->containerType->name ?? '');
                        $cText = $cnt->container_no;
                        if ($cnt->seal_no) $cText .= "\nSEAL: " . $cnt->seal_no;
                        if ($type) $cText .= " (" . $type . ")";
                        $containerList[] = $cText;
                    }
                }
                $containerStr = count($containerList) > 0 ? implode("\n\n", $containerList) : ($data['container_numbers'] ?? '');
            @endphp
            <textarea class="corp-textarea" style="height:350px; font-family:monospace; font-size:7.5px;">{{ $containerStr }}</textarea>
        </div>

        <!-- Marks & Numbers Column -->
        <div class="corp-cargo-col corp-col-marks corp-border-right">
            <textarea class="corp-textarea" style="height:350px; font-family:monospace; font-size:7.5px;">{{ $data['marks_numbers'] ?? '' }}</textarea>
        </div>

        <!-- No. & Kind of Packages Column -->
        <div class="corp-cargo-col corp-col-packages corp-border-right" style="text-align:center;">
            <textarea class="corp-textarea" style="height:350px; text-align:center; font-weight:700;">{{ $data['no_of_packages'] ?? '' }}</textarea>
        </div>

        <!-- Description of Goods Column -->
        <div class="corp-cargo-col corp-col-desc corp-border-right">
            <div style="font-size:6.5px; font-weight:700; color:#64748b; margin-bottom:2px;">SAID TO CONTAIN (STC) / SHIPPER'S LOAD, STOW & COUNT:</div>
            <textarea class="corp-textarea" style="height:340px;">{{ $data['description'] ?? '' }}</textarea>
        </div>

        <!-- Gross Weight Column -->
        <div class="corp-cargo-col corp-col-weight corp-border-right" style="text-align:right;">
            <textarea class="corp-textarea" style="height:350px; text-align:right; font-weight:700;">{{ $data['gross_weight'] ?? '' }}</textarea>
        </div>

        <!-- Measurement Column -->
        <div class="corp-cargo-col corp-col-measure" style="text-align:right;">
            <textarea class="corp-textarea" style="height:350px; text-align:right; font-weight:700;">{{ $data['measurement'] ?? '' }}</textarea>
        </div>
    </div>

    <!-- Cargo Totals Summary Row -->
    <div class="corp-cargo-total-row">
        <div style="width:20%;"><span class="corp-label" style="display:inline; margin-right:4px;">TOTAL CONTAINERS:</span> {{ $shipment->containers ? $shipment->containers->count() : 1 }} UNIT(S)</div>
        <div style="width:18%;"><span class="corp-label" style="display:inline; margin-right:4px;">STATUS:</span> CLEAN ON BOARD</div>
        <div style="width:10%; text-align:center;">{{ $data['no_of_packages'] ?? '' }}</div>
        <div style="width:32%; font-size:7px; color:#334155;">TOTAL PACKAGES: {{ $data['no_of_packages'] ?? 'AS STATED ABOVE' }}</div>
        <div style="width:10%; text-align:right;">{{ $data['gross_weight'] ?? '' }}</div>
        <div style="width:10%; text-align:right;">{{ $data['measurement'] ?? '' }}</div>
    </div>

    <!-- Bottom Terms & Execution Block -->
    <div class="corp-bottom-section">
        <!-- Bottom Left: Freight Breakdown & Clauses -->
        <div class="corp-bottom-left corp-border-right">
            <div style="display:flex; border-bottom:1px solid #000;">
                <div class="corp-cell corp-border-right" style="flex:1;">
                    <span class="corp-label">FREIGHT & CHARGES</span>
                    <input class="corp-input" value="{{ $data['freight_charges'] ?: 'AS ARRANGED' }}">
                </div>
                <div class="corp-cell corp-border-right" style="flex:1;">
                    <span class="corp-label">FREIGHT TERMS</span>
                    <input class="corp-input font-bold" style="color:#1e3a8a;" value="{{ $data['prepaid_amount'] ?: ($data['collect_amount'] ?: $shipment->freight_term) }}">
                </div>
                <div class="corp-cell" style="flex:1;">
                    <span class="corp-label">NO. OF ORIGINAL B/Ls</span>
                    <input class="corp-input font-bold" value="THREE (3) ORIGINALS">
                </div>
            </div>

            <div class="corp-cell" style="flex:1; padding:3px 5px;">
                <span class="corp-label">SPECIAL INSTRUCTIONS / CARRIER CLAUSES</span>
                <textarea class="corp-textarea" style="height:55px; font-size:7.5px;">{{ $data['hbl_remark'] ?: 'CLEAN ON BOARD. CARRIER NOT RESPONSIBLE FOR CARGO STOWAGE, PACKING OR TEMPERATURE VARIATION INSIDE SHIPPER PACKED AND SEALED CONTAINERS.' }}</textarea>
            </div>
        </div>

        <!-- Bottom Right: Endorsement & Signature -->
        <div class="corp-bottom-right">
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:4px; margin-bottom:4px; border-bottom:1px solid #e2e8f0; padding-bottom:3px;">
                <div>
                    <span class="corp-label">SHIPPED ON BOARD DATE</span>
                    <input class="corp-input font-bold" value="{{ $data['on_board_date'] ?: $data['date_of_issue'] }}">
                </div>
                <div>
                    <span class="corp-label">PLACE & DATE OF ISSUE</span>
                    <input class="corp-input font-bold" value="{{ $data['place_of_receipt'] ?: 'KARACHI, PAKISTAN' }} | {{ $data['date_of_issue'] }}">
                </div>
            </div>

            <div class="corp-legal-clause">
                RECEIVED by the Carrier in apparent good order and condition unless otherwise stated herein, the Goods specified above for carriage from the Place of Receipt or Port of Loading to the Port of Discharge or Place of Delivery. IN WITNESS WHEREOF the Carrier by its authorized agent has signed the number of Original Bills of Lading stated above, one of which being accomplished, the others to be void.
            </div>

            <div class="corp-sig-box">
                <div class="corp-label" style="margin-bottom:1px;">FOR AND ON BEHALF OF THE CARRIER / ISSUING AGENT</div>
                <div style="font-weight:800; font-size:8px; color:#1e293b; text-transform:uppercase;">
                    {{ $data['forwarding_agent'] ? strtok($data['forwarding_agent'], "\n") : ($shipment->company->name ?? 'AUTHORIZED ISSUING CARRIER') }}
                </div>
                <div style="margin-top:10px; font-size:7px; color:#64748b;">
                    ____________________________________________________<br>
                    AUTHORIZED SIGNATURE & COMPANY STAMP
                </div>
            </div>
        </div>
    </div>
</div>
