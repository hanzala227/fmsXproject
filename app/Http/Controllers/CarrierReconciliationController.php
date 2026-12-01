<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Charge;
use App\Models\Invoice;
use App\Models\OceanExport;
use App\Models\OceanImport;
use App\Models\AirExport;
use App\Models\AirImport;

class CarrierReconciliationController extends Controller
{
    /**
     * Display the Carrier AP 3-Way Reconciliation dashboard.
     */
    public function index(Request $request)
    {
        $companyId = $this->getCompanyId(true);
        $carriers = DB::table('trade_partners')
            ->where('company_id', $companyId)
            ->whereIn('type', ['CARRIER', 'SHIPPING_LINE', 'AIRLINE', 'VENDOR', 'AGENT'])
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return view('accounting.carrier-recon.index', compact('carriers'));
    }

    /**
     * Process an uploaded carrier statement (CSV) or JSON array of lines
     * and perform 3-way reconciliation against shipment AP accruals and posted AP bills.
     */
    public function reconcile(Request $request)
    {
        $companyId = $this->getCompanyId(true);

        $request->validate([
            'carrier_name' => 'nullable|string|max:150',
            'statement_file' => 'nullable|file|mimes:csv,txt|max:10240',
            'rows' => 'nullable|array',
            'rows.*.bl_no' => 'required_with:rows|string',
            'rows.*.amount' => 'required_with:rows|numeric',
            'rows.*.charge_name' => 'nullable|string',
            'rows.*.currency' => 'nullable|string',
        ]);

        $rawRows = [];

        if ($request->hasFile('statement_file')) {
            $file = $request->file('statement_file');
            $handle = fopen($file->getRealPath(), 'r');
            if ($handle !== false) {
                $header = null;
                while (($row = fgetcsv($handle, 4096, ',')) !== false) {
                    if (!$header) {
                        $header = array_map(fn($h) => strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '', str_replace(' ', '_', $h)))), $row);
                        continue;
                    }
                    if (empty(array_filter($row))) {
                        continue;
                    }
                    $rowData = @array_combine($header, $row);
                    if ($rowData) {
                        $rawRows[] = [
                            'bl_no' => trim($rowData['bl_no'] ?? $rowData['mbl_no'] ?? $rowData['master_bl'] ?? $rowData['awb_no'] ?? $rowData['booking_no'] ?? $row[0] ?? ''),
                            'charge_name' => trim($rowData['charge_name'] ?? $rowData['charge_type'] ?? $rowData['description'] ?? $rowData['charge_code'] ?? $row[1] ?? 'Freight'),
                            'amount' => (float) preg_replace('/[^\d.]/', '', (string) ($rowData['amount'] ?? $rowData['billed_amount'] ?? $rowData['total'] ?? $row[2] ?? 0)),
                            'currency' => strtoupper(trim($rowData['currency'] ?? $row[3] ?? 'USD')),
                            'carrier_invoice_no' => trim($rowData['carrier_invoice_no'] ?? $rowData['invoice_no'] ?? $row[4] ?? ''),
                        ];
                    }
                }
                fclose($handle);
            }
        } elseif ($request->filled('rows')) {
            $rawRows = $request->input('rows');
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Please provide either a CSV statement file or structured reconciliation rows.',
            ], 422);
        }

        if (empty($rawRows)) {
            return response()->json([
                'success' => false,
                'message' => 'The provided carrier statement contains no valid data rows.',
            ], 422);
        }

        $results = [];
        $totalBilled = 0.0;
        $totalAccrued = 0.0;
        $matchedCount = 0;
        $discrepancyCount = 0;
        $unaccruedCount = 0;
        $missingRefCount = 0;

        foreach ($rawRows as $idx => $r) {
            $blNo = trim((string) ($r['bl_no'] ?? ''));
            $billedAmt = round((float) ($r['amount'] ?? 0), 2);
            $chargeName = trim((string) ($r['charge_name'] ?? 'Freight'));
            $currency = strtoupper(trim((string) ($r['currency'] ?? 'USD')));
            $carrierInv = trim((string) ($r['carrier_invoice_no'] ?? ''));

            $totalBilled += $billedAmt;

            if (empty($blNo)) {
                continue;
            }

            // 1. Check if shipment or AP accrual exists for this Master BL/AWB
            $apCharges = Charge::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('type', 'AP')
                ->where(function($q) use ($blNo) {
                    $q->where('mbl_no', $blNo)
                      ->orWhereHasMorph('chargeable', [
                          OceanExport::class,
                          OceanImport::class,
                          AirExport::class,
                          AirImport::class,
                      ], function($sub, $type) use ($blNo) {
                          if (str_contains($type, 'Air')) {
                              $sub->where('mawb_no', $blNo)->orWhere('file_no', $blNo);
                          } else {
                              $sub->where('mbl_no', $blNo)->orWhere('file_no', $blNo);
                          }
                      });
                })
                ->get();

            // Check if any shipment exists even if no AP charges were entered
            $shipmentExists = OceanExport::where('company_id', $companyId)->where(fn($q) => $q->where('mbl_no', $blNo)->orWhere('file_no', $blNo))->exists()
                || OceanImport::where('company_id', $companyId)->where(fn($q) => $q->where('mbl_no', $blNo)->orWhere('file_no', $blNo))->exists()
                || AirExport::where('company_id', $companyId)->where(fn($q) => $q->where('mawb_no', $blNo)->orWhere('file_no', $blNo))->exists()
                || AirImport::where('company_id', $companyId)->where(fn($q) => $q->where('mawb_no', $blNo)->orWhere('file_no', $blNo))->exists();

            // 2. Check posted AP Invoices (3-way check)
            $postedApInvoices = Invoice::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('type', 'AP')
                ->where('mbl_no', $blNo)
                ->whereNotIn('status', ['VOID', 'CANCELLED'])
                ->get();

            $invoicedAmount = round((float) $postedApInvoices->sum('total_amount'), 2);
            $internalInvoiceNo = $postedApInvoices->pluck('invoice_no')->filter()->join(', ') ?: null;

            if ($apCharges->isEmpty() && !$shipmentExists) {
                $status = 'MISSING_REFERENCE';
                $accruedAmt = 0.0;
                $variance = $billedAmt;
                $reason = "Master BL / AWB reference '{$blNo}' does not exist in your organization's shipment records.";
                $missingRefCount++;
            } elseif ($apCharges->isEmpty() && $shipmentExists) {
                $isDemurrage = str_contains(strtolower($chargeName), 'demurrage') || str_contains(strtolower($chargeName), 'detention');
                $status = $isDemurrage ? 'UNACCRUED_DEMURRAGE' : 'UNACCRUED_CHARGE';
                $accruedAmt = 0.0;
                $variance = $billedAmt;
                $reason = "Shipment exists, but no AP charge was accrued for '{$chargeName}'. Potential carrier unaccrued fee.";
                $unaccruedCount++;
            } else {
                // If specific charge matches
                $specificCharge = $apCharges->filter(function($c) use ($chargeName) {
                    return strcasecmp($c->charge_code ?? '', $chargeName) === 0
                        || strcasecmp($c->charge_name ?? '', $chargeName) === 0
                        || stripos($c->charge_name ?? '', $chargeName) !== false;
                });

                if ($specificCharge->isNotEmpty()) {
                    $accruedAmt = round((float) $specificCharge->sum('amount'), 2);
                } else {
                    $accruedAmt = round((float) $apCharges->sum('amount'), 2);
                }

                $totalAccrued += $accruedAmt;
                $variance = round($billedAmt - $accruedAmt, 2);

                if (abs($variance) < 0.05) {
                    $status = 'MATCHED';
                    $variance = 0.00;
                    $reason = "Carrier billed amount matches internal AP accrual.";
                    $matchedCount++;
                } else {
                    $status = 'RATE_DISCREPANCY';
                    $reason = "Carrier billed \${$billedAmt}, but internal AP accrual is \${$accruedAmt} (Variance: \${$variance}).";
                    $discrepancyCount++;
                }
            }

            $results[] = [
                'line_no' => $idx + 1,
                'bl_no' => $blNo,
                'charge_name' => $chargeName,
                'currency' => $currency,
                'carrier_invoice_no' => $carrierInv,
                'billed_amount' => $billedAmt,
                'accrued_amount' => $accruedAmt,
                'invoiced_amount' => $invoicedAmount,
                'internal_invoice_no' => $internalInvoiceNo,
                'variance' => $variance,
                'status' => $status,
                'reason' => $reason,
            ];
        }

        $summary = [
            'total_rows' => count($results),
            'total_billed' => round($totalBilled, 2),
            'total_accrued' => round($totalAccrued, 2),
            'net_variance' => round($totalBilled - $totalAccrued, 2),
            'matched_count' => $matchedCount,
            'discrepancy_count' => $discrepancyCount,
            'unaccrued_count' => $unaccruedCount,
            'missing_ref_count' => $missingRefCount,
        ];

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'summary' => $summary,
                'results' => $results,
            ]);
        }

        $carriers = DB::table('trade_partners')
            ->where('company_id', $companyId)
            ->whereIn('type', ['CARRIER', 'SHIPPING_LINE', 'AIRLINE', 'VENDOR', 'AGENT'])
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return view('accounting.carrier-recon.index', compact('carriers', 'summary', 'results'));
    }
}
