<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>IATA Dangerous Goods Declaration (DGD) - {{ $shipment->file_no ?? $shipment->booking_no }}</title>
    <style>
        body { font-family: 'Helvetica Neue', Arial, sans-serif; font-size: 11px; margin: 20px; color: #111; }
        .dgd-box { border: 2px solid #c00; padding: 15px; position: relative; }
        .dgd-title { text-align: center; color: #c00; font-weight: bold; font-size: 16px; text-transform: uppercase; margin-bottom: 15px; border-bottom: 2px solid #c00; padding-bottom: 8px; }
        .grid-2 { display: flex; justify-content: space-between; margin-bottom: 10px; }
        .col-half { width: 48%; border: 1px solid #ccc; padding: 8px; }
        .field-label { font-size: 9px; text-transform: uppercase; color: #555; font-weight: bold; }
        .field-val { font-size: 12px; font-weight: bold; margin-top: 3px; }
        .hazmat-table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        .hazmat-table th, .hazmat-table td { border: 1px solid #333; padding: 6px; text-align: left; }
        .hazmat-table th { background: #fee; color: #900; font-size: 10px; }
        .warning-text { margin-top: 15px; font-size: 8px; color: #666; line-height: 1.3; border-top: 1px solid #ccc; padding-top: 8px; }
        .sign-area { margin-top: 20px; display: flex; justify-content: space-between; }
        @media print {
            body { margin: 0; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 10px;">
        <button onclick="window.print()" style="padding: 8px 16px; background: #c00; color: #fff; border: none; font-weight: bold; cursor: pointer; border-radius: 4px;">Print IATA DGD Declaration</button>
    </div>

    <div class="dgd-box">
        <div class="dgd-title">Shipper's Declaration for Dangerous Goods (IATA / ICAO)</div>

        <div class="grid-2">
            <div class="col-half">
                <div class="field-label">Shipper (Name & Address)</div>
                <div class="field-val">{{ $shipment->shipper->name ?? 'Apex Global Electronics Ltd' }}</div>
                <div style="font-size: 10px; color: #444;">{{ $shipment->shipper->address ?? 'Industrial Zone 4, Dhaka, Bangladesh' }}</div>
            </div>
            <div class="col-half">
                <div class="field-label">Air Waybill Number (MAWB / HAWB)</div>
                <div class="field-val">{{ $shipment->mawb_no ?: $shipment->file_no }}</div>
                <div class="field-label" style="margin-top: 6px;">Aircraft Limitation</div>
                <div class="field-val" style="color: #c00;">{{ $hazmat->aircraft_type ?? 'PASSENGER AND CARGO AIRCRAFT' }}</div>
            </div>
        </div>

        <div class="grid-2">
            <div class="col-half">
                <div class="field-label">Consignee (Name & Address)</div>
                <div class="field-val">{{ $shipment->consignee->name ?? $shipment->customer->name ?? 'Global Logistics Hub Inc' }}</div>
                <div style="font-size: 10px; color: #444;">{{ $shipment->consignee->address ?? '100 Gateway Blvd, Los Angeles, CA 90045' }}</div>
            </div>
            <div class="col-half">
                <div class="field-label">Airport of Departure</div>
                <div class="field-val">{{ $shipment->depPort->name ?? $shipment->pol->name ?? 'DAC - Hazrat Shahjalal Intl' }}</div>
                <div class="field-label" style="margin-top: 6px;">Airport of Destination</div>
                <div class="field-val">{{ $shipment->dstPort->name ?? $shipment->pod->name ?? 'LAX - Los Angeles Intl' }}</div>
            </div>
        </div>

        <table class="hazmat-table">
            <thead>
                <tr>
                    <th>UN or ID No.</th>
                    <th>Proper Shipping Name</th>
                    <th>Class / Div.</th>
                    <th>Packing Group</th>
                    <th>Quantity & Type of Packing</th>
                    <th>Packing Inst.</th>
                    <th>Authorization</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="font-weight: bold; color: #c00;">{{ $hazmat->un_number ?? 'UN 3481' }}</td>
                    <td>{{ $hazmat->proper_shipping_name ?? 'Lithium ion batteries packed with equipment' }}</td>
                    <td style="text-align: center; font-weight: bold;">{{ $hazmat->class_division ?? '9' }}</td>
                    <td style="text-align: center;">{{ $hazmat->packing_group ?? 'II' }}</td>
                    <td>{{ $hazmat->quantity_and_type_of_packing ?? '10 Fibreboard Boxes x 15 kg G' }}</td>
                    <td style="text-align: center;">{{ $hazmat->packing_instruction ?? '966' }}</td>
                    <td>{{ $hazmat->authorization ?? 'Section II' }}</td>
                </tr>
            </tbody>
        </table>

        <div class="warning-text">
            <strong>WARNING:</strong> Failure to comply in all respects with the applicable Dangerous Goods Regulations may be in breach of the applicable law, subject to severe penalties. I hereby declare that the contents of this consignment are fully and accurately described above by the proper shipping name, and are classified, packaged, marked and labelled/placarded, and are in all respects in proper condition for transport according to applicable international and national governmental regulations.
        </div>

        <div class="sign-area">
            <div>
                <div class="field-label">Emergency Telephone Number:</div>
                <div style="font-weight: bold; color: #c00;">{{ $hazmat->emergency_contact_phone ?? '+1-800-424-9300 (CHEMTREC)' }}</div>
            </div>
            <div style="text-align: right;">
                <div class="field-label">Name/Title of Signatory:</div>
                <div style="font-weight: bold;">{{ $hazmat->shipper_declaration_signed_by ?? 'Certified DGR Specialist' }}</div>
                <div style="font-size: 9px; color: #777;">Place and Date: Dhaka, {{ date('Y-m-d') }}</div>
            </div>
        </div>
    </div>
</body>
</html>
