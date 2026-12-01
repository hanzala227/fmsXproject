# FREIGHTX / FREXO FMS 2.0 - FREIGHT MANAGER COMPREHENSIVE AUDIT & ISSUES CATALOG

**Author:** Commercial Freight Forwarding Due Diligence Group  
**Document Status:** Complete Forensic Catalog  
**Target System:** FreightX / Frexo FMS 2.0 Multi-Tenant Freight Forwarding ERP  
**Audit Scope:** Operations (Ocean, Air, Trucking, Warehouse), Accounting (GL, AR, AP, Multi-Currency), Multi-Tenant Security, Regulatory Compliance  

---

## 1. EXECUTIVE SUMMARY & COMMERCIAL VALUATION

A rigorous, zero-sugarcoating technical and operational due diligence was conducted from the perspective of an acquiring commercial freight forwarding enterprise deploying its own capital. 

### Buyout Decision & Valuation
- **Enterprise As-Completed Valuation:** **$250,000 – $350,000 USD**
- **As-Is Distress Valuation:** **$25,000 – $35,000 USD**
- **Current Acquisition Offer:** **$30,000 USD Cash Upfront + $50,000 USD Performance Milestone Holdback in Escrow**
- **Decision:** **REJECT at full commercial asking price.** The core framework and data models are functional, but active multi-tenant data leaks, phantom quotation-based profit reports, and the complete absence of carrier AP reconciliation represent unacceptable operational, legal, and financial liabilities.

---

## 2. ISSUE SEVERITY MATRIX

| Category | Priority | Count | Financial & Operational Impact |
| :--- | :---: | :---: | :--- |
| **Multi-Tenant Security & Confidentiality** | **P0** | 4 | **Catastrophic** — Competitor access to rates, margins, client lists, and GL data |
| **Financial Integrity & Profit Reporting** | **P0** | 3 | **Severe** — Phantom BI profit figures, FX variance unbooked, no credit note audit trail |
| **Core Forwarding Operational Voids** | **P1** | 4 | **High** — 80% AP carrier bleed, unbilled warehouse storage, retroactive job tampering |
| **Regulatory, Safety & Portal Compliance** | **P2** | 5 | **Moderate to High** — FAA/CBP hazmat non-compliance, OFAC sanctions risk, portal blind spots |

---

## 3. P0: MULTI-TENANT SECURITY & CONFIDENTIALITY BREACHES

### Issue 1.1: Global Master Bill of Lading (MBL) List Has Zero Company Scoping
- **Files Affected:**
  - `app/Http/Controllers/OceanExportController.php` (line 631: `mblList`)
  - `app/Http/Controllers/OceanImportController.php` (line 773: `mblList`)
  - `app/Http/Controllers/AirExportController.php` (line 562: `mblList`)
  - `app/Http/Controllers/AirImportController.php` (line 382: `mblList`)
- **Vulnerability Description:**
  The `mblList` methods execute direct Eloquent queries without passing through `$this->scopeTenant()` or checking `company_id`.
  ```php
  public function mblList(Request $request)
  {
      $query = OceanExport::with([
          'office', 'operator', 'carrier',
          'vessel', 'portOfLoading', 'portOfDischarge',
          'overseaAgent', 'dmCustomer',
          'hbls', 'containers.containerType',
      ]);
      // No tenant scoping!
  }
  ```
- **Real-World Impact:**
  Any authenticated operator in Company B visiting `/ocean-export/list/mbl`, `/ocean-import/list/mbl`, `/air-export/list/mbl`, or `/air-import/list/mbl` sees every Master Bill of Lading, Carrier Booking Number, Vessel/Flight schedule, and customer name belonging to Company A.

---

### Issue 1.2: Global House Bill of Lading (HBL) List Leaks Confidential AR/AP Margins
- **Files Affected:**
  - `app/Http/Controllers/OceanExportController.php` (line 741: `hblList`)
  - `app/Http/Controllers/OceanImportController.php` (line 847: `hblList`)
  - `app/Http/Controllers/AirExportController.php` (line 657: `hblList`)
  - `app/Http/Controllers/AirImportController.php` (line 391: `hblList`)
- **Vulnerability Description:**
  The `hblList` methods query the House Bill models globally across all tenants and aggregate financial balances without tenant filters:
  ```php
  public function hblList(Request $request)
  {
      $query = \App\Models\OceanExportHbl::with([
          'oceanExport.portOfLoading', 'oceanExport.portOfDischarge',
          'customer', 'shipper', 'consignee',
      ])
      ->withSum(['charges as ar_balance' => fn($q) => $q->where('type', 'AR')], 'total_amount')
      ->withSum(['charges as ap_balance' => fn($q) => $q->where('type', 'AP')], 'total_amount')
      ->withSum(['charges as dc_balance' => fn($q) => $q->where('type', 'DC_NOTE')], 'total_amount');
  }
  ```
- **Real-World Impact:**
  Company B can inspect Company A's direct shippers and consignees, along with the exact dollar amounts Company A is charging clients (`ar_balance`) and paying carriers/vendors (`ap_balance`).

---

### Issue 1.3: Direct-ID Access to Profit Summary & Profit Detail Views
- **Files Affected:**
  - `app/Http/Controllers/OceanExportController.php` (lines 643-660: `profitSummaryView`, `profitDetailView`)
  - `app/Http/Controllers/OceanImportController.php` (lines 2855-2875: `profitSummaryView`, `profitDetailView`)
  - `app/Http/Controllers/AirExportController.php` (lines 1177-1205: `profitSummaryView`, `profitDetailView`)
  - `app/Http/Controllers/AirImportController.php` (lines 1007-1025: `profitSummaryView`, `profitDetailView`)
- **Vulnerability Description:**
  The shipment profit detail and summary controllers use direct `findOrFail($id)` without applying `$this->scopeTenant()`:
  ```php
  public function profitDetailView($id, Request $request)
  {
      $shipment = OceanExport::with([
          'office', 'operator', 'carrier', 'vessel',
          'portOfLoading', 'portOfDischarge',
          'containers', 'hbls', 'charges.currency'
      ])->findOrFail($id);

      return view('ocean-export.profit-detail', compact('shipment'));
  }
  ```
- **Real-World Impact:**
  An operator from Company B can guess or enumerate IDs via `/ocean-export/{id}/profit-detail` to view Company A's contracted ocean freight buy rates from carriers (e.g. Maersk, MSC), sell rates charged to customers, net dollar profit, and gross profit percentage.

---

### Issue 1.4: 46 Fail-Open `when($companyId)` Queries in Accounting Subledgers
- **Files Affected:**
  - `app/Http/Controllers/Accounting/GeneralLedgerController.php` (46 occurrences)
  - `app/Http/Controllers/Accounting/JournalEntryController.php` (12 occurrences)
  - `app/Http/Controllers/Accounting/JournalReportController.php` (10 occurrences)
  - `app/Http/Controllers/Accounting/IncomeStatementController.php` (6 occurrences)
  - `app/Http/Controllers/Accounting/AgentLocalStatementController.php` (4 occurrences)
  - `app/Http/Controllers/Accounting/OneZeroNineNineController.php` (4 occurrences)
  - `app/Http/Controllers/Accounting/ClearCheckByExcelController.php` (2 occurrences)
  - `app/Http/Controllers/Accounting/AgingReportController.php` (2 occurrences)
  - `app/Http/Controllers/Accounting/FreightStatementController.php` (2 occurrences)
- **Vulnerability Description:**
  Queries rely on `->when($companyId, fn($q) => $q->where('company_id', $companyId))`.
  If `$companyId` is null (e.g., session drop, API token misconfiguration, or SuperAdmin role without active tenant selector), the conditional evaluates to `false` and **omits the tenant filter completely**.
- **Real-World Impact:**
  General Ledger balances, journal entries, and income statements compute across all companies in the database, commingling financial records and exposing sensitive corporate balance sheets.

---

## 4. P0: FINANCIAL INTEGRITY & PROFIT REPORTING FAILURES

### Issue 2.1: Management "Volume & Profit Report" Calculated from Sales Quotes (Phantom Profit)
- **Files Affected:**
  - `app/Http/Controllers/ReportController.php` (lines 55-115: `volumeProfitData`)
- **Vulnerability Description:**
  The executive Volume & Profit BI engine queries `Quotation::query()` rather than actual booked shipments, actual invoices, or carrier payables:
  ```php
  $query = Quotation::query()
      ->with(['items.currency', 'customer', 'office', 'salesPerson', 'pol', 'pod'])
      ->whereNull('deleted_at');
  ```
- **Real-World Impact:**
  - If a salesperson issues prospective quotes that the customer rejects or cancels, the executive report still counts those amounts as earned revenue and profit.
  - Actual operational charges (demurrage, chassis splits, carrier detention, port storage) never appear. Management makes strategic cash flow decisions based on phantom quotations rather than realized ledger performance.

---

### Issue 2.2: Hardcoded Cross-Currency Settlement Ban & Missing Realized FX Gain/Loss
- **Files Affected:**
  - `app/Http/Controllers/AccountingPaymentController.php` (lines 833-835)
- **Vulnerability Description:**
  1. **Strict Settlement Currency Lock:**
     ```php
     if (!empty($data['currency_id']) && $invoice->currency_id && (int) $data['currency_id'] !== (int) $invoice->currency_id) {
         return ['currency_id', "Payment currency must match invoice currency ({$invoice->currency?->code})."];
     }
     ```
  2. **Missing Realized FX Gain/Loss Postings:**
     When payments are recorded at historical exchange rates differing from the booking rate, no realized foreign exchange variance entry (GL 4800 / 5800) is generated.
- **Real-World Impact:**
  - International forwarders routinely bill ocean and air freight in USD, but receive settlement from domestic clients via local currency wire transfer (PKR, EUR, AED, CAD) at the bank's daily TT rate. Frexo blocks these settlements.
  - Currency fluctuations between invoice date and payment date are not posted to FX Gain/Loss accounts, leaving Accounts Receivable and Bank reconciliation permanently out of balance.

---

### Issue 2.3: Absence of Dedicated Credit Note / Debit Note Workflow
- **Files Affected:**
  - `routes/web.php`
  - `app/Http/Controllers/InvoiceController.php`
- **Vulnerability Description:**
  There are zero dedicated Credit Note or Debit Note models, controllers, or sequences. Disputed invoices or billing corrections are handled by directly cancelling, voiding, or editing posted invoices.
- **Real-World Impact:**
  In audited commercial accounting, modifying or voiding posted invoices once issued to clients or reported to tax authorities violates statutory accounting rules. Disputed rates require formal Credit Notes (reducing AR) and Debit Notes (billing agents/vendors) linked to the parent invoice.

---

## 5. P1: CRITICAL OPERATIONAL FREIGHT FORWARDING VOIDS

### Issue 3.1: Zero Carrier AP Reconciliation Engine (The 80% Margin Black Hole)
- **Files Affected:**
  - Entire codebase (0 matches for CASS, carrier bill reconciliation, or ocean statement ingestion).
- **Vulnerability Description:**
  The system contains no workflow for reconciling monthly ocean carrier statements (Maersk, MSC, CMA CGM) or airline IATA CASS (Cargo Accounts Settlement System) electronic files against shipment-level buy-rate accruals.
- **Real-World Impact:**
  Carrier freight payables represent 75% to 85% of a forwarder's gross volume. Without automated 3-way matching (Carrier Invoice vs Master BL Accrual vs Operational Booking), accounting teams either overpay carrier detention/demurrage charges blindly or spend hundreds of man-hours manually vetting line items.

---

### Issue 3.2: Missing Operational & Financial Job Costing Closure (Retroactive Tampering Risk)
- **Files Affected:**
  - `app/Http/Controllers/OceanExportController.php`
  - `app/Http/Controllers/OceanImportController.php`
  - `app/Http/Controllers/AirExportController.php`
  - `app/Http/Controllers/AirImportController.php`
- **Vulnerability Description:**
  Shipments have no immutable "Job Closed / Financially Locked" state. 
- **Real-World Impact:**
  Operational staff or salespeople can reopen closed shipment files months after the voyage has sailed and invoices have been collected. They can edit container numbers, alter billable weights, modify buy rates, or adjust charges with zero financial lock or controller authorization, creating severe internal fraud vulnerability.

---

### Issue 3.3: Warehouse Management System (WMS) Decoupled from Invoicing (Unbilled Storage)
- **Files Affected:**
  - `app/Http/Controllers/WarehouseReceivingController.php`
  - `app/Http/Controllers/WarehouseShippingController.php`
  - `app/Http/Controllers/WarehouseReceiptController.php`
- **Vulnerability Description:**
  The warehouse controllers contain no integration with the billing or invoicing engine. There are no automated triggers to calculate inbound handling fees, recurring daily/monthly storage fees (e.g. 5 days free, then $15/pallet/month), or outbound pick-and-pack charges.
- **Real-World Impact:**
  Storage billing must be calculated manually on spreadsheets. In high-turnover 3PL and CFS facilities, unbilled storage represents the single largest source of uncollected warehouse revenue.

---

### Issue 3.4: Customer Portal Tracking Hardcoded Strictly to Ocean Import
- **Files Affected:**
  - `app/Http/Controllers/CustomerPortal/ShipmentTrackingController.php` (line 7: `use App\Models\OceanImport;`)
- **Vulnerability Description:**
  The customer portal tracking controller hardcodes its queries exclusively to the `OceanImport` model:
  ```php
  $shipments = OceanImport::with(['portOfLoading', 'portOfDischarge', 'vessel'])
      ->where('company_id', $companyId)
      ->where(function ($q) use ($tpId) {
          $q->where('dm_shipper_id', $tpId)
            ->orWhere('dm_consignee_id', $tpId)
            ->orWhere('dm_customer_id', $tpId);
      })->latest()->paginate(15);
  ```
- **Real-World Impact:**
  Customers shipping via Ocean Export, Air Export, Air Import, or Trucking who log into the portal see an empty shipment table.

---

## 6. P2: REGULATORY, SAFETY & COMPLIANCE BLIND SPOTS

### Issue 4.1: Dangerous Goods (Hazmat) Lacks UN Class, Packing Group, and IATA DGD Generation
- **Files Affected:**
  - `app/Http/Controllers/AirBookingController.php` (line 155)
- **Vulnerability Description:**
  Dangerous Goods is treated as a plain string dropdown (`GENERAL CARGO`, `DANGEROUS GOODS`).
  There is no schema support or form validation for:
  - UN Number (e.g., UN 3481, UN 1993)
  - IMO / IATA Hazard Class (Class 1 explosives through Class 9 miscellaneous)
  - Packing Group (I, II, III)
  - Flash point and Marine Pollutant flags
  - Automated IATA Dangerous Goods Declaration (DGD) generation
- **Real-World Impact:**
  Accepting hazardous air cargo without strict DGD documentation and UN validation causes airline ramp rejections, customs seizures, and severe regulatory fines from the FAA and DOT.

---

### Issue 4.2: Total Absence of Automated OFAC / Denied Party Sanctions Screening
- **Files Affected:**
  - Entire codebase (0 automated sanctions screening integrations).
- **Vulnerability Description:**
  The application lacks automated screening of trade partners, shippers, consignees, and notify parties against the US Treasury OFAC Specially Designated Nationals (SDN) or BIS Entity List.
- **Real-World Impact:**
  Processing international freight for sanctioned parties exposes the forwarder to vessel impoundment, asset forfeiture, and criminal prosecution under international trade law.

---

### Issue 4.3: Absence of US Customs House Brokerage (CHB) Entry Module
- **Files Affected:**
  - `routes/web.php`
- **Vulnerability Description:**
  While AMS and ISF 10+2 security filings exist, the system does not support full US Customs Brokerage entry operations:
  - No CBP Form 7501 (Entry Summary) or Form 3461 (Customs Release)
  - No Harmonized Tariff Schedule (HTS) code lookup engine
  - No automated duty, Merchandise Processing Fee (MPF), or Harbor Maintenance Fee (HMF) calculation
- **Real-World Impact:**
  Licensed customs brokers cannot utilize Frexo for customs entry clearances and duty disbursements to US Customs and Border Protection.

---

### Issue 4.4: Trucking Drayage Lacks Fuel Surcharge (FSC) Indexing and Dock Detention
- **Files Affected:**
  - `app/Http/Controllers/TruckShipmentController.php`
  - `database/migrations/2026_05_16_195530_create_truck_shipments_table.php`
- **Vulnerability Description:**
  Trucking shipments support flat rate charges, but lack:
  - Department of Energy (DOE) diesel fuel price index matrix for weekly Fuel Surcharge (FSC) calculation.
  - Shipper/Consignee loading dock detention billing (standard 2 free hours, hourly demurrage rate thereafter).
- **Real-World Impact:**
  With diesel volatility and persistent driver wait times at marine terminals, failing to bill FSC and dock detention directly erodes drayage gross margins.

---

### Issue 4.5: Automobile Export VIN Validation Lacks ISO 3779 17-Character Check Digit
- **Files Affected:**
  - `app/Http/Requests/StoreWarehouseAutomobileRequest.php`
- **Vulnerability Description:**
  The vehicle export request validates VINs merely as `string|max:50` without checking the 17-character ISO 3779 standard or position 9 check-digit algorithm.
- **Real-World Impact:**
  Vehicles exported with typographical errors in the VIN are flagged and rejected by US Customs 72 hours prior to vessel loading, resulting in missed sailings and storage penalties.

---

## 7. RECOMMENDED REMEDIATION ROADMAP

```mermaid
flowchart TD
    A["Phase 1: Multi-Tenant Lockdown (P0)"] --> B["Phase 2: Financial & FX Integrity (P0/P1)"]
    B --> C["Phase 3: Carrier AP & Job Closure (P1)"]
    C --> D["Phase 4: WMS Billing & Regulatory Compliance (P1/P2)"]

    A1["Fix mblList & hblList Scoping"] -.-> A
    A2["Fix profitSummary & profitDetail Scoping"] -.-> A
    A3["Refactor when($companyId) to Fail-Closed"] -.-> A

    B1["Correct Volume/Profit BI to Actuals"] -.-> B
    B2["Implement Cross-Currency Settlement & Realized FX"] -.-> B
    B3["Add Formal Credit / Debit Notes"] -.-> B

    C1["Build IATA CASS & Carrier AP Reconciliation"] -.-> C
    C2["Implement Financial Job Costing Lock"] -.-> C

    D1["Connect WMS to Recurring AR Storage Billing"] -.-> D
    D2["Add DG UN/Class Fields & IATA DGD"] -.-> D
    D3["Expand Customer Portal to All Modes"] -.-> D
```

---
*Catalog generated and certified for pre-acquisition technical audit records.*
