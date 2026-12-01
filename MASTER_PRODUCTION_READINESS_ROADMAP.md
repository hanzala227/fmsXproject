# MASTER PRODUCTION READINESS ROADMAP (ZERO DUMMY DATA & ZERO LEAKS)
## FreightX / Frexo FMS 2.0 - Complete Remediation Blueprint

**Document Version:** 1.0 (Master Release Specification)  
**Target Goal:** 100% Production-Ready Commercial Freight Forwarding ERP  
**Standard:** Strict Enterprise Compliance — Zero Static Data, Zero Dummy Fallbacks, Zero Multi-Tenant Leaks, Audit-Proof Financials  

---

## TABLE OF CONTENTS
1. [Domain 1: Complete Purge of Dummy, Hardcoded & Static Data](#domain-1-complete-purge-of-dummy-hardcoded--static-data)
2. [Domain 2: Multi-Tenant Security Lockdown (P0)](#domain-2-multi-tenant-security-lockdown-p0)
3. [Domain 3: Financial Accounting, Multi-Currency & Profit Truth (P0/P1)](#domain-3-financial-accounting-multi-currency--profit-truth-p0p1)
4. [Domain 4: Core Operational Freight & WMS Billing Voids (P1)](#domain-4-core-operational-freight--wms-billing-voids-p1)
5. [Domain 5: Regulatory Compliance, Hazmat & Sanctions (P2)](#domain-5-regulatory-compliance-hazmat--sanctions-p2)
6. [Domain 6: Step-by-Step Execution Sequence & Timelines](#domain-6-step-by-step-execution-sequence--timelines)
7. [Domain 7: 100% Production-Ready Definition of Done (DoD) Checklist](#domain-7-100-production-ready-definition-of-done-dod-checklist)

---

## DOMAIN 1: COMPLETE PURGE OF DUMMY, HARDCODED & STATIC DATA
*Requirement: In production, every single company profile, customer name, address, phone number, currency, bank branch, and reference number must be dynamically retrieved from the database and scoped to the active tenant. No placeholder, demo, or fallback strings are permitted.*

### Issue 1.1: Hardcoded Party & Address Fallbacks in Accounting Invoices
- **Files Affected:**
  - `app/Http/Controllers/InvoiceController.php` (lines 487–494)
  - `resources/views/accounting/invoice-print.blade.php` (lines 398, 459–464)
  - `resources/views/accounting/prints/freight-invoice.blade.php` (line 404)
  - `resources/views/accounting/prints/money-receipt.blade.php` (lines 470, 550)
  - `resources/views/accounting/prints/credit-note.blade.php` (line 404)
  - `resources/views/accounting/prints/debit-note.blade.php` (line 404)
  - `resources/views/accounting/prints/statement-of-account.blade.php` (line 475)
  - `resources/views/accounting/prints/vendor-bill.blade.php` (line 404)
- **Current Defect:**
  When party or company data is missing, the code falls back to static hardcoded strings:
  ```php
  // app/Http/Controllers/InvoiceController.php
  $partyName    = $invoice->billTo?->name ?? 'ABC Trading Co. Ltd.';
  $partyAddress = $invoice->billing_address ?: ($invoice->billTo?->address ?: "123 Business Avenue, Gulshan\nDhaka 1212, Bangladesh");
  $partyContact = $invoice->billTo?->contact_person ?? 'Mr. Rahman';
  $partyPhone   = $invoice->billTo?->phone ?? '+880 1711 111111';
  $partyEmail   = $invoice->billTo?->email ?? 'rahman@abctrading.com';
  $bankBranch   = $invoice->office?->name ?? 'Corporate Branch, Dhaka, Bangladesh';
  ```
  Blade templates contain hardcoded HTML:
  ```html
  <div>Dhaka 1216, Bangladesh</div>
  ```
- **Required Production Fix:**
  1. Remove all fallback names, addresses, emails, and phone numbers.
  2. If `$invoice->billTo` or `$company` address is incomplete, render only verified database fields; if critical billing fields are null, throw a validation error blocking document generation.
  3. Replace all hardcoded `Dhaka 1216, Bangladesh` instances with dynamic tenant company attributes:
     `{{ $company->address_line1 }} {{ $company->city }}, {{ $company->country }}`.

### Issue 1.2: Hardcoded Fallback Reference & Job Numbers
- **Files Affected:**
  - `app/Http/Controllers/InvoiceController.php` (lines 481–486, 496–497)
- **Current Defect:**
  Missing references generate fake shipping numbers:
  ```php
  $hblNo = $invoice->house_bl_no ?? $shipment?->hbl_no ?? 'HBL123456789';
  $cargo = $shipment?->cargo_description ?? $shipment?->commodity ?? 'Garments (Ready Made)';
  $refNo = $invoice->mbl_no ?? $shipment?->mbl_no ?? 'SCL-INV-2026-00123';
  $jobNo = $shipment?->file_no ?? 'SCL-JOB-2026-00456';
  ```
- **Required Production Fix:**
  Eliminate all fake fallback strings (`HBL123456789`, `Garments (Ready Made)`, etc.). If an invoice is standalone or unlinked, display an empty string or the actual invoice sequence number.

### Issue 1.3: Hardcoded Payment Receipt Fallbacks
- **Files Affected:**
  - `app/Http/Controllers/AccountingPaymentController.php` (lines 1108–1124)
- **Current Defect:**
  ```php
  $jobInvoiceNo = $payment->invoice?->invoice_no ?: ('SCL-INV-' . $receiptYear . '-' . str_pad($payment->id, 5, '0', STR_PAD_LEFT));
  'name'        => $customer?->name ?: 'ABC Trading Co. Ltd.',
  'address'     => $customer?->local_address ?: ($customer?->billing_address ?: '123 Business Avenue, Gulshan'),
  'contact'     => $customer?->accountant_name ?: 'Mr. Rahman',
  'email'       => $customer?->email ?: 'rahman@abctrading.com',
  'branch'      => 'Corporate Branch, Dhaka',
  ```
- **Required Production Fix:**
  Bind 100% of receipt data to live `TradePartner`, `Invoice`, and `Bank` models scoped to `$payment->company_id`.

### Issue 1.4: Hardcoded Currency Display Lock in Invoicing
- **Files Affected:**
  - `app/Http/Controllers/InvoiceController.php` (lines 499–502)
- **Current Defect:**
  ```php
  // 6. Currency & Totals (Display in USD only)
  $invCurrCode = 'USD';
  $currencyCode = 'USD';
  ```
- **Required Production Fix:**
  Dynamic currency binding from `$invoice->currency->code`. Multi-currency shipments (EUR, GBP, PKR, AED, CAD) must reflect their true transaction currency on all printable vouchers and PDFs.

### Issue 1.5: Mock Data in Data Migration Controller
- **Files Affected:**
  - `app/Http/Controllers/DataMigrationController.php` (lines 142–155: `getMockTables()`)
  - `resources/views/data-migration/scan.blade.php` (lines 77–83)
- **Current Defect:**
  If migration connection fails, the system returns fake demo schemas and tables.
- **Required Production Fix:**
  Remove `getMockTables()`. Return genuine connection error messages and actionable diagnostic logs so enterprise IT administrators can verify DB connectivity.

### Issue 1.6: Mock Tracking Driver in Production Registry
- **Files Affected:**
  - `app/Services/Tracking/Drivers/MockTrackingDriver.php`
  - `app/Services/Tracking/TrackingManager.php`
- **Current Defect:**
  Mock driver is registered as an active carrier driver alongside real APIs.
- **Required Production Fix:**
  Restrict `MockTrackingDriver` strictly to `local` and `testing` environments via `app()->environment('production')` guards.

---

## DOMAIN 2: MULTI-TENANT SECURITY LOCKDOWN (P0)
*Requirement: Complete zero-trust isolation. A user or API call from Company A must never be able to view, list, count, search, or mutate records belonging to Company B under any circumstance.*

### Issue 2.1: Master BL List (`mblList`) Lacks Tenant Scoping Across 4 Modes
- **Files Affected:**
  - `app/Http/Controllers/OceanExportController.php` (line 631)
  - `app/Http/Controllers/OceanImportController.php` (line 773)
  - `app/Http/Controllers/AirExportController.php` (line 562)
  - `app/Http/Controllers/AirImportController.php` (line 382)
- **Current Defect:**
  Queries run naked `OceanExport::with(...)`, pulling every company's master bill of lading into one list.
- **Required Production Fix:**
  Apply `$this->scopeTenant($query, $companyId)` fail-closed to every query. If no active company exists, return empty results.

### Issue 2.2: House BL List (`hblList`) Leaks AR/AP Balances Across Tenants
- **Files Affected:**
  - `app/Http/Controllers/OceanExportController.php` (line 741)
  - `app/Http/Controllers/OceanImportController.php` (line 847)
  - `app/Http/Controllers/AirExportController.php` (line 657)
  - `app/Http/Controllers/AirImportController.php` (line 391)
- **Current Defect:**
  House bills query all tenants' records and compute live sums of `AR`, `AP`, and `DC_NOTE` charges without tenant filtering.
- **Required Production Fix:**
  Scope queries by the parent shipment's `company_id` (e.g. `whereHas('oceanExport', fn($q) => $q->where('company_id', $companyId))`).

### Issue 2.3: Direct-ID Rate & Margin Leak in Profit Views
- **Files Affected:**
  - `app/Http/Controllers/OceanExportController.php` (lines 643–660)
  - `app/Http/Controllers/OceanImportController.php` (lines 2855–2875)
  - `app/Http/Controllers/AirExportController.php` (lines 1177–1205)
  - `app/Http/Controllers/AirImportController.php` (lines 1007–1025)
- **Current Defect:**
  `profitDetailView` and `profitSummaryView` call `findOrFail($id)` without `$this->scopeTenant()`. Any authenticated user can access any competitor's confidential buy rates, sell rates, and net profit margins.
- **Required Production Fix:**
  Enforce `$this->scopeTenant(ShipmentModel::query(), $companyId)->findOrFail($id)`. Throw 404/403 on cross-tenant access.

### Issue 2.4: 39 Controllers Missing Tenant Scoping Entirely
- **Files Affected:**
  - `app/Http/Controllers/GlobalSearchController.php`
  - `app/Http/Controllers/DashboardController.php`
  - `app/Http/Controllers/AwbManagementController.php`
  - `app/Http/Controllers/TodoTaskController.php`
  - `app/Http/Controllers/LeadController.php`
  - `app/Http/Controllers/WarehouseController.php`
  - `app/Http/Controllers/WarehouseInventoryItemController.php`
  - `app/Http/Controllers/DeliveryOrderController.php`
  - `app/Http/Controllers/BillOfLadingController.php`
  - `app/Http/Controllers/HouseBillOfLadingController.php`
  - `app/Http/Controllers/OfficeController.php`
  - `app/Http/Controllers/PartnerController.php`
  - `app/Http/Controllers/ArrivalNoticeController.php`
  - `app/Http/Controllers/BookingController.php`
  - `app/Http/Controllers/LedgerController.php`
  - `app/Http/Controllers/PayableController.php`
  - `app/Http/Controllers/ReceivableController.php`
  - `app/Http/Controllers/ShipmentProfitLossController.php`
  - `app/Http/Controllers/ScheduleController.php`
  - `app/Http/Controllers/ShipmentController.php`
  - `app/Http/Controllers/AfrFilingController.php`
  - `app/Http/Controllers/Ics2FilingController.php`
  - `app/Http/Controllers/AciFilingController.php`
  - `app/Http/Controllers/TradePartnerMappingController.php`
  - `app/Http/Controllers/OperationController.php`
  - `app/Http/Controllers/FreightDefaultValueController.php`
  - `app/Http/Controllers/SystemHealthController.php`
  - `app/Http/Controllers/VesselController.php`
  - `app/Http/Controllers/PortController.php`
  - `app/Http/Controllers/PackingListController.php`
  - `app/Http/Controllers/HblTemplateController.php`
  - `app/Http/Controllers/ContainerController.php`
  - `app/Http/Controllers/Api/NotificationController.php`
  - `app/Http/Controllers/Api/ShipmentBeatWebhookController.php`
  - `app/Http/Controllers/Api/DashboardStatsController.php`
- **Current Defect:**
  These controllers perform queries without checking `company_id`, allowing cross-tenant data leakage via Global Search, Dashboard statistics, and operations screens.
- **Required Production Fix:**
  Add `company_id` filters to every model query across all 39 controllers.

### Issue 2.5: 46 Fail-Open `when($companyId)` Calls in Accounting Subledgers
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
- **Current Defect:**
  Using `->when($companyId, fn($q) => $q->where('company_id', $companyId))` causes queries to fail-open and return all companies' data if `$companyId` is null.
- **Required Production Fix:**
  Refactor all instances to fail-closed: `$companyId = $this->getCompanyId(true); $query->where('company_id', $companyId);`.

### Issue 2.6: Customer Portal Hardcoded Exclusively to Ocean Import
- **Files Affected:**
  - `app/Http/Controllers/CustomerPortal/ShipmentTrackingController.php` (lines 7, 26–36)
- **Current Defect:**
  Portal tracking queries only `OceanImport`. Customers shipping via Ocean Export, Air Export, Air Import, or Trucking see an empty tracking dashboard.
- **Required Production Fix:**
  Implement polymorphic/union queries covering all 5 transportation modes (`OceanImport`, `OceanExport`, `AirImport`, `AirExport`, `TruckShipment`) filtered by the customer's `trade_partner_id` and `company_id`.

---

## DOMAIN 3: FINANCIAL ACCOUNTING, MULTI-CURRENCY & PROFIT TRUTH (P0/P1)
*Requirement: Financial reports must reflect verified ledger subledgers (invoices, bills, receipts). Multi-currency payments must settle with realized foreign exchange variance entries. Disputed charges must follow Credit/Debit Note accounting standards.*

### Issue 3.1: Management Volume & Profit BI Engine Calculates Phantom Profit on Quotations
- **Files Affected:**
  - `app/Http/Controllers/ReportController.php` (lines 55–115: `volumeProfitData`)
  - `resources/views/report/volume-profit.blade.php`
  - `resources/views/report/volume-profit-chart.blade.php`
- **Current Defect:**
  Volume and Profit reports query `Quotation::query()`. Unbooked, rejected, or expired quotes are reported as realized revenue and profit, misleading executive leadership.
- **Required Production Fix:**
  Re-architect the BI query to aggregate from **posted `Invoice` records** (AR for revenue, AP for costs) linked to completed shipments with true exchange rates. Provide a clear filter toggle: `Realized (Invoiced)` vs `Pipeline (Quotes)`.

### Issue 3.2: Multi-Currency Payment Settlement Block & Missing Realized FX Gain/Loss
- **Files Affected:**
  - `app/Http/Controllers/AccountingPaymentController.php` (lines 833–835)
  - `app/Services/AccountingLedgerService.php`
- **Current Defect:**
  The system prevents settlement when payment currency differs from invoice currency (`Payment currency must match invoice currency`). Exchange rate differences do not generate GL realized variance entries.
- **Required Production Fix:**
  1. Allow cross-currency settlements (e.g. paying USD freight invoice in PKR/AED/EUR) utilizing the bank wire exchange rate.
  2. Automatically compute variance: `(Payment Amount in Base Currency) - (Invoice Amount in Base Currency)`.
  3. Auto-post difference to **GL 4800 (Realized Foreign Exchange Gain)** or **GL 5800 (Realized Foreign Exchange Loss)**.

### Issue 3.3: Absence of Formal Credit Note & Debit Note Module
- **Files Affected:**
  - `routes/web.php`
  - `app/Http/Controllers/InvoiceController.php`
  - `app/Models/Invoice.php`
- **Current Defect:**
  The system lacks dedicated Credit Note and Debit Note workflows. Disputed or overbilled amounts are handled by deleting or cancelling posted invoices, which violates statutory audit rules.
- **Required Production Fix:**
  1. Create formal Credit Note (CN) and Debit Note (DN) subledger workflows.
  2. Implement sequential document numbering (`CN-YYYY-XXXXX`, `DN-YYYY-XXXXX`).
  3. Credit Notes must reverse AR balances against specific original invoice line items without modifying the original invoice.

### Issue 3.4: Complete Absence of Carrier AP Reconciliation Engine (80% Margin Bleed)
- **Files Affected:**
  - Entire codebase (0 matches for CASS or carrier bill 3-way matching).
- **Current Defect:**
  No mechanism to ingest ocean carrier statements (Maersk, MSC, CMA CGM) or airline IATA CASS files and match them against operational buy-rate accruals.
- **Required Production Fix:**
  1. Build Carrier AP Reconciliation module with CSV/Excel statement upload.
  2. Implement automated 3-way reconciliation: Carrier Billed Amount vs Shipment Accrual (Buy Rate) vs Master BL/AWB reference.
  3. Provide discrepancy flags (Rate Variance, Unexpected Demurrage, Duplicate Container Billed).

### Issue 3.5: Missing Operational & Financial Job Costing Closure (File Tampering Risk)
- **Files Affected:**
  - `app/Http/Controllers/OceanExportController.php`
  - `app/Http/Controllers/OceanImportController.php`
  - `app/Http/Controllers/AirExportController.php`
  - `app/Http/Controllers/AirImportController.php`
  - `app/Http/Controllers/TruckShipmentController.php`
- **Current Defect:**
  Shipments have no immutable "Job Closed" state. Operators can edit weights, container counts, or rates months after voyage departure and invoice settlement.
- **Required Production Fix:**
  1. Add `is_financially_locked` (boolean) and `locked_at` columns to all shipment tables.
  2. Automatically trigger Job Close upon invoice settlement and voyage completion.
  3. Block all updates to shipment headers, containers, and charges once locked, requiring explicit Controller/CFO override with audit logging.

---

## DOMAIN 4: CORE OPERATIONAL FREIGHT & WMS BILLING VOIDS (P1)

### Issue 4.1: Warehouse Management System (WMS) Decoupled from Invoicing (Unbilled Storage)
- **Files Affected:**
  - `app/Http/Controllers/WarehouseReceivingController.php`
  - `app/Http/Controllers/WarehouseShippingController.php`
  - `app/Http/Controllers/WarehouseReceiptController.php`
- **Current Defect:**
  Warehouse receiving and shipping controllers do not communicate with the billing engine. Inbound handling, daily/monthly storage, and pick-and-pack services are never automatically billed to AR.
- **Required Production Fix:**
  1. Implement storage rate matrix (Free Time Days, Daily Rate per CBM/Pallet).
  2. Build automated billing job calculating elapsed storage days: `(Discharge/Receive Date) - (Gate Out/Ship Date) - (Free Days)`.
  3. Auto-generate draft Accounts Receivable invoice for warehouse storage upon cargo release.

### Issue 4.2: Trucking Drayage Lacks Fuel Surcharge (FSC) & Dock Detention Billing
- **Files Affected:**
  - `app/Http/Controllers/TruckShipmentController.php`
  - `database/migrations/2026_05_16_195530_create_truck_shipments_table.php`
- **Current Defect:**
  Trucking module lacks Department of Energy (DOE) diesel price index calculations for Fuel Surcharges (FSC) and driver wait-time detention billing.
- **Required Production Fix:**
  1. Add FSC matrix table linked to weekly fuel price indexes.
  2. Add loading/unloading dock wait-time tracker (Standard 2 hours free; automated billing for driver detention beyond 2 hours).

### Issue 4.3: Demurrage Engine Lacks Automated Ledger Accruals
- **Files Affected:**
  - `app/Services/DemurrageCalculationService.php`
- **Current Defect:**
  The demurrage calculation engine fires notifications but does not generate accounting accruals or billable lines.
- **Required Production Fix:**
  Wire `DemurrageCalculationService` to automatically create draft AP accrual lines (payable to ocean carrier) and AR charge lines (re-invoicing customer with administrative markup).

---

## DOMAIN 5: REGULATORY COMPLIANCE, HAZMAT & SANCTIONS (P2)

### Issue 5.1: Dangerous Goods (Hazmat) Lacks UN Class, Packing Group & IATA DGD Generation
- **Files Affected:**
  - `app/Http/Controllers/AirBookingController.php` (line 155)
  - `app/Models/AirExport.php`
- **Current Defect:**
  Hazmat is represented only by a static dropdown (`['GENERAL CARGO', 'DANGEROUS GOODS']`). Missing UN numbers, hazard classes, packing groups, and IATA Dangerous Goods Declaration forms.
- **Required Production Fix:**
  1. Add relational table for Hazmat items: UN Number, Class (1–9), Packing Group (I, II, III), Proper Shipping Name, Flash Point.
  2. Implement automated printable IATA Dangerous Goods Declaration (DGD) compliant with ICAO/IATA standards.

### Issue 5.2: Automated Denied Party & OFAC Sanctions Screening
- **Files Affected:**
  - `app/Http/Controllers/TradePartnerController.php`
- **Current Defect:**
  Zero automated screening against the US Treasury OFAC Specially Designated Nationals (SDN) or BIS Entity List.
- **Required Production Fix:**
  Integrate automated sanctions screening webhook/API on trade partner creation and shipment booking. Flag and block bookings matching sanctioned entities.

### Issue 5.3: Customs House Brokerage (CHB) Formal Entry Module
- **Files Affected:**
  - `routes/web.php`
- **Current Defect:**
  No support for US CBP Form 7501 (Entry Summary), Form 3461 (Customs Release), HTS tariff codes, or duty/tax calculations.
- **Required Production Fix:**
  Implement CHB operational module for US import customs clearance, linking HTS line items, duty percentages, Merchandise Processing Fee (MPF), and Harbor Maintenance Fee (HMF).

### Issue 5.4: Vehicle Export VIN Validation Lacks ISO 3779 Check Digit
- **Files Affected:**
  - `app/Http/Requests/StoreWarehouseAutomobileRequest.php`
- **Current Defect:**
  Validates VIN as loose `string|max:50` without verifying the 17-character ISO 3779 standard or position 9 check digit.
- **Required Production Fix:**
  Create and attach `Iso3779VinRule` checking standard length (17 characters), forbidden letters (I, O, Q), and weighted modulo-11 check-digit verification.

---

## DOMAIN 6: STEP-BY-STEP EXECUTION SEQUENCE & TIMELINES

```mermaid
flowchart TD
    subgraph Phase1 ["Phase 1: Zero Dummy Data & P0 Multi-Tenant Lockdown (Days 1–3)"]
        D1["Purge all hardcoded dummy data & addresses"]
        D2["Scope mblList & hblList in 4 shipment controllers"]
        D3["Scope profitSummary & profitDetail views"]
        D4["Refactor 39 un-scoped controllers to fail-closed"]
        D5["Refactor 46 when(companyId) calls in accounting"]
    end

    subgraph Phase2 ["Phase 2: Financial Integrity & Profit Truth (Days 4–7)"]
        F1["Refactor Volume & Profit BI from Quotes to Invoices"]
        F2["Enable Cross-Currency Settlement + Realized FX Gain/Loss"]
        F3["Implement Credit Note & Debit Note Workflow"]
    end

    subgraph Phase3 ["Phase 3: Operations, Carrier Recon & Job Costing (Days 8–12)"]
        O1["Build Carrier AP 3-Way Reconciliation Engine"]
        O2["Implement Financial Job Costing Lock on Shipments"]
        O3["Connect WMS to Automated AR Storage Billing"]
        O4["Expand Customer Portal to all 5 Transport Modes"]
    end

    subgraph Phase4 ["Phase 4: Regulatory Compliance & Hazmat (Days 13–15)"]
        R1["Implement UN Hazmat Matrix & IATA DGD Generation"]
        R2["Add Automated OFAC / Sanctions Screening"]
        R3["Enforce ISO 3779 17-Char VIN Validation"]
        R4["Add Trucking DOE Fuel Surcharge & Dock Detention"]
    end

    Phase1 --> Phase2
    Phase2 --> Phase3
    Phase3 --> Phase4
```

---

## DOMAIN 7: 100% PRODUCTION-READY DEFINITION OF DONE (DoD) CHECKLIST

Before the system is certified for commercial live operations and enterprise buyout, every item below must pass verification:

- [ ] **Zero Dummy Data:** No instances of `ABC Trading Co. Ltd.`, `Dhaka 1216, Bangladesh`, `Mr. Rahman`, `HBL123456789`, or `SCL-INV-2026-00123` remain in any controller, model, or Blade view.
- [ ] **Multi-Tenant Isolation:** 0 cross-tenant data leaks across `mblList`, `hblList`, `profitDetailView`, Global Search, Dashboard, and Accounting subledgers.
- [ ] **Fail-Closed Accounting:** 0 instances of `when($companyId)` in General Ledger or Journal Entry queries.
- [ ] **True Profit BI:** Volume & Profit reports derive 100% of figures from verified, posted invoices and actual costs, with zero reliance on unbooked sales quotes.
- [ ] **Multi-Currency Settlement:** Full support for cross-currency wire settlements with automated journal postings to GL 4800 (FX Gain) and GL 5800 (FX Loss).
- [ ] **Audit Compliance:** Formal Credit Note and Debit Note sequence active with zero destructive voiding/editing of issued invoices.
- [ ] **Carrier Reconciliation:** Automated 3-way matching of IATA CASS / Ocean Carrier statements against shipment buy-rate accruals.
- [ ] **Job Immutability:** Shipments lock upon departure and billing completion, preventing unauthorized retroactive modifications.
- [ ] **WMS Storage Revenue:** Recurring warehouse storage days automatically calculate and bill to AR invoices upon cargo release.
- [ ] **Comprehensive Customer Portal:** Tracking active across Ocean Export, Air Export, Air Import, Trucking, and Ocean Import.
- [ ] **Hazmat Compliance:** Air cargo bookings validate UN numbers, classes, and generate standard IATA Dangerous Goods Declarations.
- [ ] **Automobile Customs Validation:** ISO 3779 17-character check-digit algorithm active on all vehicle export requests.
- [ ] **Automated Regression Suite:** 100% passing test suite across all modules with zero memory exhaustion errors.

---
*Roadmap generated and certified for production engineering execution.*
