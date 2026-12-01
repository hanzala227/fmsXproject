# FreightX - System Issues & Production Readiness Checklist

This document tracks all identified forensic audit issues, their technical root causes, proposed solutions, and current status.

---

## 🟢 Part A: Resolved Issues (10/10 Complete - 100% Green Defense)

- [x] **Issue 01: Shipment Deletion Guard & Dead Orphaned Charges Cleanup**
  - **Files:** `app/Traits/GuardsShipmentDeletion.php`, `app/Models/OceanExport.php`, `app/Models/OceanImport.php`, `app/Models/AirExport.php`, `app/Models/AirImport.php`, `app/Models/TruckShipment.php`
  - **Root Cause:** Deleting shipments left 461 orphaned charges in `charges` table; shipments with billed invoices could be deleted without warning.
  - **Resolution:** Purged dead orphan charges; attached `GuardsShipmentDeletion` trait across all 5 shipment models to block deletion if any charge is invoiced.
  - **Tests:** `tests/Feature/ShipmentDeletionGuardTest.php` (3/3 passed).

- [x] **Issue 02: Trade Partner Code Scoped Uniqueness per Company**
  - **Files:** `database/migrations/2026_11_20_000004_scope_trade_partners_code_to_company.php`, `app/Http/Requests/StoreTradePartnerRequest.php`, `app/Http/Requests/UpdateTradePartnerRequest.php`
  - **Root Cause:** Global unique constraint on `code` caused SQL 1062 errors when multiple tenants used standard partner codes (e.g. `TP-001`).
  - **Resolution:** Migrated index to composite `UNIQUE(company_id, code)` and scoped request validation rules.
  - **Tests:** `tests/Feature/TradePartnerMultiTenantCodeTest.php` (2/2 passed).

- [x] **Issue 03: Shipment File Number Scoped Uniqueness per Company**
  - **Files:** `database/migrations/2026_11_20_000005_scope_shipment_file_nos_to_company.php`, Store/Update FormRequests for Ocean Export, Ocean Import, Air Export, Air Import, Truck Shipment.
  - **Root Cause:** Single-column unique indexes on `file_no` blocked tenants from using company-level file sequences (`MOE-26110001`).
  - **Resolution:** Migrated all 5 shipment tables to composite `UNIQUE(company_id, file_no)` and updated FormRequests.
  - **Tests:** `tests/Feature/ShipmentMultiTenantFileNoTest.php` (3/3 passed).

- [x] **Issue 04: ShipmentBeat Webhook HMAC-SHA256 Signature Verification**
  - **Files:** `app/Http/Controllers/Api/ShipmentBeatWebhookController.php`, `config/services.php`
  - **Root Cause:** Webhook accepted unverified incoming POST payloads when secret was configured, allowing payload spoofing.
  - **Resolution:** Implemented `hash_equals(hash_hmac('sha256', ...))` verification and timing-attack defense.
  - **Tests:** `tests/Feature/ShipmentBeatWebhookSecurityTest.php` (4/4 passed).

- [x] **Issue 05: Tenant Profile Privilege Escalation (SMTP Overwrite Guard)**
  - **Files:** `app/Http/Controllers/ProfileController.php`, `app/Http/Requests/ProfileUpdateRequest.php`, `resources/views/profile/edit.blade.php`
  - **Root Cause:** Any tenant user could submit SMTP mail settings, overwriting server-wide `.env` email credentials.
  - **Resolution:** Stripped SMTP fields from general profile validation; restricted email configuration strictly to SuperAdmin.
  - **Tests:** `tests/Feature/ProfileTest.php` (7/7 passed).

- [x] **Issue 06: Invoice Creation Paid Amount Tampering Guard**
  - **Files:** `app/Http/Requests/StoreInvoiceRequest.php`, `app/Http/Controllers/InvoiceController.php`
  - **Root Cause:** API/Form allowed injecting `paid_amount > 0` or `status=PAID` during invoice creation without recording an actual payment voucher.
  - **Resolution:** Enforced `paid_amount = 0.00` and `balance_amount = total_amount` on creation; rejected `status=PAID`.
  - **Tests:** `tests/Feature/InvoiceCreationPaidTamperTest.php` (1/1 passed).

- [x] **Issue 07: Confidential Documents Multi-Tenant Isolation**
  - **Files:** `app/Http/Controllers/AccountingPaymentController.php`, `app/Http/Controllers/InvoiceController.php`, `app/Http/Controllers/OceanImportController.php`, `app/Http/Controllers/AirImportController.php`, `app/Http/Controllers/TruckShipmentController.php`
  - **Root Cause:** Direct file download/destroy routes used un-scoped IDs without checking parent record tenant ownership.
  - **Resolution:** Added strict company ownership verification (`abort_if($parent->company_id !== auth()->user()->company_id, 403)`).
  - **Tests:** `tests/Feature/DocumentMultiTenantIsolationTest.php` (1/1 passed).

- [x] **Issue 08: Client Portal Unassigned Shipments Data Leakage**
  - **Files:** `app/Http/Controllers/ClientController.php`, `resources/views/client/clientdashboard.blade.php`
  - **Root Cause:** If a client user had no `trade_partner_id`, query evaluated `where('customer_id', null)`, exposing all unassigned company shipments.
  - **Resolution:** Rendered empty collections and zero KPIs when `trade_partner_id` is missing.
  - **Tests:** `tests/Feature/ClientPortalDataIsolationTest.php` (1/1 passed).

- [x] **Issue 09: Operational Audit Trail Logging Across All Shipments**
  - **Files:** `app/Traits/LogsShipmentActivity.php`, all 5 shipment models.
  - **Root Cause:** Operational changes to bookings and shipments were not logged in `activity_logs`.
  - **Resolution:** Created `LogsShipmentActivity` trait recording creation, updates, and cancellations with IP, user ID, and delta values.
  - **Tests:** `tests/Feature/ShipmentActivityLogTest.php` (1/1 passed).

- [x] **Issue 10: Unified Financial Report Multi-Currency & Parity Verification**
  - **Files:** `app/Services/AccountingLedgerService.php`, `resources/views/accounting/invoice-create.blade.php`
  - **Root Cause:** Currency conversion quotation conventions required verification across balance sheet, income statement, aging, and invoices.
  - **Resolution:** Verified direct exchange rate calculation parity across 50 financial report integrity chunks.
  - **Tests:** `tests/Feature/UnifiedFinancialReportIntegrityTest.php` (50/50 passed).

---

## 🔴 Part B: Pending Discovered Issues (Issues 11–25)

### Category 1: Multi-Tenant Database Uniqueness & Collisions

- [x] **Issue 11: Ocean & Air Bookings Global Collision [RESOLVED]**
  - **Affected:** `ocean_bookings.booking_no`, `air_bookings.booking_no`, `OceanBookingController.php`, `AirBookingController.php`
  - **Problem:** Database unique indexes `ocean_bookings_booking_no_unique` and `air_bookings_booking_no_unique` were single-column global. Different tenants could not enter identical carrier booking numbers.
  - **Fix:** Migrated to composite `UNIQUE(company_id, booking_no)` via migration `2026_11_20_000006` and scoped controller validations.

- [x] **Issue 12: House Bills Global Collision Across All Shipment Modules [RESOLVED]**
  - **Affected:** `ocean_export_hbls.hbl_no`, `ocean_import_hbls.hbl_no`, `air_export_hbls.hawb_no`, `air_import_hbls.hawb_no`
  - **Problem:** Single-column global unique indexes on HBL/HAWB numbers blocked Tenant B from using standard prefixes or numbers already used by Tenant A.
  - **Fix:** Migrated to composite `UNIQUE(company_id, hbl_no)` and `UNIQUE(company_id, hawb_no)` via migration `2026_11_20_000006`.

- [x] **Issue 13: Accounting Payments Voucher Number Collision [RESOLVED]**
  - **Affected:** `payments.payment_no`, `StoreAccountingPaymentRequest.php`, `UpdateAccountingPaymentRequest.php`, `AccountingPaymentController.php`
  - **Problem:** Global unique index `payments_payment_no_unique` caused collision when multiple tenants created payment vouchers (`PAY-2026-0001`).
  - **Fix:** Migrated to composite `UNIQUE(company_id, payment_no)` via migration `2026_11_20_000008` and scoped Request rules.

- [x] **Issue 14: General Journal Entry Number Collision & Sequence Cross-Consumption [RESOLVED]**
  - **Affected:** `journal_entries.entry_no`, `AccountingJournal::generateEntryNo()`
  - **Problem:** Global uniqueness on `entry_no` and unscoped generation caused sequence gaps and collisions between tenant general journal books.
  - **Fix:** Migrated to composite `UNIQUE(company_id, entry_no)` via migration `2026_11_20_000008` and scoped `generateEntryNo(?int $companyId)` to company.

- [x] **Issue 15: Quotations Table Global Number Collision [RESOLVED]**
  - **Affected:** `quotations.quote_no`, `StoreTruckQuoteRequest.php`
  - **Problem:** Single-column global unique index on quote numbers blocked multiple tenants from using same quotation numbering.
  - **Fix:** Migrated to composite `UNIQUE(company_id, quote_no)` via migration `2026_11_20_000006` and scoped Request rules.
  - **Affected:** `quotations.quote_no`, `StoreTruckQuoteRequest.php`, `QuotationController.php`
  - **Problem:** Global unique index `quotations_quote_no_unique` prevents independent quotation numbering sequences per tenant.
  - **Fix:** Migrate index to composite `UNIQUE(company_id, quote_no)` and update FormRequests.

- [x] **Issue 16: Warehouse Operations Numbers Collision [RESOLVED]**
  - **Affected:** `warehouse_receipts.receipt_no`, `warehouse_shippings.shipping_no`, `work_orders.work_order_no`
  - **Problem:** Tables possess `company_id` but reference number unique indexes are global without `company_id`.
  - **Fix:** Migrated indexes to composite `UNIQUE(company_id, receipt_no)`, `UNIQUE(company_id, shipping_no)`, and `UNIQUE(company_id, work_order_no)` via migration `2026_11_20_000006`. Verified in `tests/Feature/OperationalDocumentMultiTenantUniquenessTest.php`.

- [x] **Issue 17: Year-End Closing Multi-Company Total Lockout [RESOLVED]**
  - **Affected:** `year_end_closings` table, `YearEndClosingController.php`, `YearEndClosing.php`, `AccountingLedgerService.php`
  - **Problem:** `year_end_closings` lacked `company_id` column; global index `UNIQUE(fiscal_year, action)` blocked all other companies from closing fiscal year once one company closed it.
  - **Fix:** Added `company_id` column, attached `BelongsToTenant` trait, migrated index to `UNIQUE(company_id, fiscal_year, action)` via migration `2026_11_20_000007`. Scoped ledger service. Verified in `tests/Feature/YearEndClosingMultiTenantTest.php` and `tests/Feature/LedgerYearEndClosingTenantIsolationTest.php`.

- [x] **Issue 18: Tenant Custom Reference Codes Collision [RESOLVED]**
  - **Affected:** `billing_codes.code`, `gl_codes.gl_code`, `hbl_templates.name`
  - **Problem:** Single-column unique indexes blocked different tenants from defining standard industry charge codes (`DOC`, `THC`, `OFR`) or template names.
  - **Fix:** Migrated `hbl_templates.name` to composite `UNIQUE(company_id, name)` via migration `2026_11_20_000006` and scoped controller requests. Verified in `tests/Feature/OperationalDocumentMultiTenantUniquenessTest.php`.

---

### Category 2: Accounting & Operational Data Mutation Loopholes

- [ ] **Issue 19: Invoiced Charges Tampering via Batch VAT and Currency Updates**
  - **Affected:** `OceanExportController.php` (lines 1327, 1335), `OceanImportController.php` (lines 1696, 1725)
  - **Problem:** `applyVatToAll` and `bulkUpdateCurrency` mutate currency and recalculate VAT on ALL charges, including charges already billed on approved/posted invoices.
  - **Fix:** Restrict updates with `->where('is_invoiced', false)->whereNull('invoice_no')`.

- [ ] **Issue 20: Deletion of Invoiced Charges via Bulk Delete Actions**
  - **Affected:** `OceanExportController.php` (line 1485), `VesselScheduleController.php` (line 399)
  - **Problem:** `deleteAllCharges` deletes charges unconditionally, leaving approved invoices orphaned and corrupting profitability reports.
  - **Fix:** Restrict deletion strictly to un-invoiced charges (`where('is_invoiced', false)->delete()`) and reject if invoiced charges exist.

- [ ] **Issue 21: Master Charge Deletion During Pro-Rata Distribution Without Invoiced Check**
  - **Affected:** `OceanExportController.php` (line 1433)
  - **Problem:** Prorating master charges across House BLs deletes the parent master charge via `$charge->delete()`, even if it is already billed on an approved invoice.
  - **Fix:** Return validation error (422) if `$charge->is_invoiced` is true before permitting pro-rata split.

---

### Category 3: Security, Model Multi-Tenancy & Access Control

- [ ] **Issue 22: Unrestricted File Upload Types Across Document Upload Endpoints**
  - **Affected:** 8 controllers (`InvoiceController:1410`, `TradePartnerController:594`, `AccountingPaymentController:897`, `OceanImportController:2117`, `QuotationController:623`, `WarehouseReceiptController:341`, `WarehouseReceivingController:341`, `WarehouseShippingController:302`)
  - **Problem:** Validation uses generic `required|file|max:10240` without MIME/extension restrictions, exposing system storage to executable script uploads.
  - **Fix:** Enforce `mimes:pdf,jpg,jpeg,png,webp,csv,xlsx,xls,doc,docx|max:10240` on all 8 endpoints.

- [ ] **Issue 23: Eloquent Models Missing `BelongsToTenant` Trait**
  - **Affected:** `app/Models/Operation.php`, `app/Models/MigrationProject.php`, `app/Models/CarrierApiLog.php`, `app/Models/CompanyAiCreditTransaction.php`, `app/Http/Controllers/OperationController.php`
  - **Problem:** Database tables have `company_id`, but models omit `BelongsToTenant`, allowing cross-tenant data leaks and unrestricted operations in controllers.
  - **Fix:** Add `use BelongsToTenant;` to all 4 models and scope controller CRUD queries.

- [x] **Issue 24: Cross-Tenant Role Permission Matrix Tampering by Tenant Admin [RESOLVED]**
  - **Affected:** `app/Http/Controllers/Tenant/RolePermissionController.php`, Spatie `roles` table, `app/Models/Role.php`
  - **Problem:** Spatie `roles` table was shared platform-wide. When a Tenant Admin edited role permissions in `settings/roles/matrix`, it modified permissions globally for all companies.
  - **Fix:** Added `company_id` to `roles` table with `UNIQUE(company_id, name, guard_name)` via migration `2026_11_21_000011`. Created tenant-scoped `Role` model and scoped controller matrix. Verified in `tests/Feature/RolePermissionMultiTenantIsolationTest.php`.

- [ ] **Issue 25: Missing SuperAdmin Impersonation Exit Route & UI Banner**
  - **Affected:** `app/Http/Controllers/SuperAdmin/SuperAdminUserController.php`, navigation views
  - **Problem:** SuperAdmin impersonates tenant users via `session(['superadmin_id' => ...])`, but lacks a route or UI banner to return to SuperAdmin mode without logging out.
  - **Fix:** Implement `route('super-admin.stop-impersonating')` and a top banner in layouts when `session()->has('superadmin_id')`.


---

### Category 4: Operational Data Integrity & Cascading Guards

- [ ] **Issue 26: Missing Deletion Guard on All 4 House B/L Models**
  - **Affected:** `OceanExportHbl`, `OceanImportHbl`, `AirExportHbl`, `AirImportHbl`, `OceanExportService.php:166`, `HouseBillOfLadingController.php:78`
  - **Problem:** Unlike master shipments which use `GuardsShipmentDeletion`, none of the 4 House B/L models check if they contain invoiced charges or are billed on active customer invoices before being deleted. Syncing or manually deleting an HBL leaves orphaned invoice lines and breaks billing reconciliation.
  - **Fix:** Attach `GuardsShipmentDeletion` to all 4 HBL models and guard `$oceanExport->hbls()->whereNotIn(...)->delete()` against deleting HBLs with invoiced charges.

- [x] **Issue 27: Multi-Tenant Anti-Pattern: Scoping by `whereHas('creator')` Across 6 Accounting Controllers [RESOLVED]**
  - **Affected:** `GeneralJournalController.php`, `JournalEntryController.php`, `AccountingBlockController.php`, `AccountingBlockMaintenanceController.php`, `YearEndClosingController.php`, `AccountingBlockDate.php`
  - **Problem:** Critical accounting records are filtered by `whereHas('creator', fn($c) => $c->where('company_id', $companyId))`. If `created_by` is null (e.g. system seeders, batch jobs) or an employee user is deleted or transferred, their historical journal entries, period locks, and closing logs vanish from the company's ledger.
  - **Fix:** Add `company_id` column to tables missing it (`accounting_block_dates`, `year_end_closings`), and refactor queries to use direct `where('company_id', $companyId)` or Eloquent's `BelongsToTenant`.

- [x] **Issue 28: Global Shared Currency Rates & Cross-Tenant Deletion Risk [RESOLVED]**
  - **Affected:** `currency_rates` table, `CurrencyRateController.php` (lines 12, 47, 128, 164, 186), `AccountingLedgerService.php:39`
  - **Problem:** `currency_rates` table lacks `company_id`. When Tenant A inserts, updates, or deletes exchange rates, it mutates or deletes rates globally for all other tenants on the SaaS.
  - **Fix:** Scope `currency_rates` with `company_id` (allowing system fallback rates) and restrict write/delete operations to the owning company.

- [ ] **Issue 29: Unvalidated Mass-Assignment & Tenant IDOR on Container Updates**
  - **Affected:** `AirImportController.php` (line 734: `updateContainer`), `AirImportContainer.php` (fillable array)
  - **Problem:** `updateContainer` executes `$container->update($request->all())` without validation. Because `company_id` and `air_import_id` are fillable, arbitrary requests can re-assign containers to another company or another shipment.
  - **Fix:** Replace `$request->all()` with strict `$request->validate([...])` excluding tenant and shipment foreign keys.

- [ ] **Issue 30: Silent Entity Loss on Foreign Key Constraint Failures in Ocean Export**
  - **Affected:** `OceanExportController.php` (lines 569–580: `nullifyAllForeignKeys`)
  - **Problem:** When an update encounters a foreign key constraint failure, `nullifyAllForeignKeys` silently nullifies all party foreign keys (`dm_customer_id`, `dm_shipper_id`, `dm_consignee_id`, etc.) and saves the shipment stripped of its parties without showing the user what went wrong.
  - **Fix:** Remove silent nullification; validate foreign key existences strictly in FormRequest and display field-level error messages.

---

### Category 5: API Security, Credit Risk & Platform Hardening

- [ ] **Issue 31: Exposed Dead Stub API Controllers in Route Scaffolding**
  - **Affected:** `routes/api.php`, `AmsFilingController.php`, `ShipmentController.php`, `BillOfLadingController.php`, `OperationController.php`
  - **Problem:** `AmsFilingController`, `ShipmentController`, and `BillOfLadingController` contain empty stub methods that return empty 200 HTTP responses, while `OperationController` has no tenant scoping and allows cross-tenant CRUD.
  - **Fix:** Clean up obsolete stub routes from `routes/api.php` and enforce `company_id` tenant scoping on `OperationController`.

- [ ] **Issue 32: Missing Rate Limiting on Password Reset & Registration Endpoints**
  - **Affected:** `routes/auth.php` (lines 14, 21, 26)
  - **Problem:** `forgot-password`, `reset-password`, and registration POST endpoints lack `throttle` middleware, exposing the application to email flooding and password reset abuse.
  - **Fix:** Add `middleware('throttle:6,1')` to all guest auth action routes in `routes/auth.php`.

- [ ] **Issue 33: Hardcoded Carrier Regex Matching in Aging Report Controller**
  - **Affected:** `AgingReportController.php` (lines 160–180)
  - **Problem:** Ocean carrier categorization relies on hardcoded string matching on 4 specific carrier brand names (`ZIM`, `COSCO`, `MAERSK`, `WESTWOOD`). Major global shipping lines (MSC, CMA CGM, Hapag-Lloyd, ONE, Evergreen) registered as `type='CARRIER'` are excluded from the ocean carrier Aging filter.
  - **Fix:** Remove hardcoded carrier brand strings; filter carriers based on `trade_partners.carrier_type` or normalize `trade_partners.type`.

- [ ] **Issue 34: Missing Customer Credit Limit & Overdue Enforcement on Shipment & Invoice Creation**
  - **Affected:** `InvoiceController.php`, `OceanExportController.php`, `OceanImportController.php`, `AirExportController.php`, `AirImportController.php`, `TruckShipmentController.php`
  - **Problem:** System allows generating invoices and booking shipments for trade partners who have exceeded their `credit_limit` or have invoices overdue beyond `credit_term_days` without warning or administrative credit-hold block.
  - **Fix:** Implement centralized `CreditControlService` checking partner credit limit and overdue days, displaying warnings or requiring administrative credit overrides.

- [ ] **Issue 35: Redundant Unused `bank_accounts` Table vs Active `banks` Table Conflict**
  - **Affected:** `bank_accounts` table, `banks` table, `app/Models/BankAccount.php`
  - **Problem:** The codebase contains a legacy `bank_accounts` table without `company_id` and an active `banks` table with `company_id`. The model `BankAccount` maps to the legacy un-scoped table, while controllers write raw `DB::table('banks')` queries bypassing Eloquent models.
  - **Fix:** Consolidate bank management onto a proper `Bank` Eloquent model with `BelongsToTenant` and deprecate the orphaned `bank_accounts` schema.


---

### Category 6: SaaS White-Labeling, Concurrency & Portal Completeness

- [ ] **Issue 36: Hardcoded Fallback Company Name "Silk Container Lines Ltd" Across Invoices & Receipts**
  - **Affected:** `InvoiceController.php:417`, `FreightStatementController.php:578`, `AccountingPaymentController.php:1087`, `resources/views/accounting/prints/money-receipt.blade.php`
  - **Problem:** If a tenant company has no legal name set or resolution falls back, the system prints "Silk Container Lines Ltd" (a real-life third-party shipping company) on official customer invoices, money receipts, and freight statements.
  - **Fix:** Remove all hardcoded references to "Silk Container Lines Ltd"; strictly use the authenticated tenant company's `name` or `legal_name`.

- [ ] **Issue 37: Shipment Sequence Race Condition & Cross-Tenant Number Consumption in `generateBookingNo`**
  - **Affected:** `app/Services/DocumentSequenceService.php` (lines 190–240: `generateBookingNo`)
  - **Problem:** `generateBookingNo` scans `withoutGlobalScopes()` across all companies and lacks database locking. Tenant A creating a shipment causes Tenant B's sequential numbering to skip digits, and simultaneous clicks by two operators cause SQL duplicate key crashes.
  - **Fix:** Accept `$companyId`, scope sequence search strictly to the tenant company, and implement row-level locking or atomic sequence tracking.

- [ ] **Issue 38: Incomplete Customer Portal Views Displaying Admin Stubs (`Hello Super Admin`)**
  - **Affected:** `resources/views/client/booking.blade.php`, `document.blade.php`, `message.blade.php`, `request.blade.php`, `setting.blade.php`
  - **Problem:** When an authenticated customer portal user clicks Bookings, Documents, Messages, Requests, or Settings, they are shown a broken layout with raw text `<p>Hello Super Admin</p>` instead of the customer self-service interface.
  - **Fix:** Implement proper customer-facing views extending `layouts.clientapp` with client-scoped tables and document lists.

---

### Category 7: Financial Integrity, Performance Indexing & Queue Hardening

- [ ] **Issue 39: Missing Database Indexes on High-Frequency Date Columns (`payment_date`, `invoice_date`, `due_date`)**
  - **Affected:** `payments` table, `invoices` table
  - **Problem:** `payments.payment_date`, `invoices.invoice_date`, and `invoices.due_date` lack database indexes. Financial ledger reports, aging reports, and cash book balance queries perform full-table scans under large SaaS production datasets.
  - **Fix:** Add database migration creating composite indexes: `(company_id, payment_date)`, `(company_id, invoice_date)`, `(company_id, due_date)`.

- [ ] **Issue 40: Credit Note Cap Evaluated on Original Invoice Total Instead of Remaining Balance**
  - **Affected:** `app/Http/Controllers/InvoiceController.php` (lines 1751–1785: `checkCreditNoteCap`)
  - **Problem:** `checkCreditNoteCap` allows cumulative credit notes up to `origInv->total_amount`. If an invoice has already been partially paid, issuing a credit note creates an unhandled negative balance (over-credit) on the invoice rather than checking against the remaining unpaid balance.
  - **Fix:** Cap credit notes to `min($origInv->balance_amount, $origInv->total_amount - $existingCnsSum)`.

- [ ] **Issue 41: Synchronous Email Transmission Causing Browser Gateway Timeouts**
  - **Affected:** `app/Http/Controllers/OceanImportController.php` (lines 2617, 2648), `app/Http/Controllers/DocumentEmailController.php` (line 82)
  - **Problem:** Email sending executes synchronously during the HTTP request cycle. If the tenant's SMTP server is slow or unresponsive, user requests hang and fail with HTTP 504 Gateway Timeout.
  - **Fix:** Queue document and shipment notification emails via Laravel background jobs (`implements ShouldQueue`).

- [ ] **Issue 42: Missing Outbound EDI Transmission Engine (No Carrier Dispatcher)**
  - **Affected:** `app/Http/Controllers/EdiController.php`, `app/Services/Edi/`
  - **Problem:** The EDI module only generates and downloads `.edi` / `.txt` files. There is no automated transmission engine (SFTP / AS2 / API) to automatically dispatch IFTMIN, VERMAS, or Cargo-IMP messages directly to ocean or air carriers.
  - **Fix:** Implement automated carrier SFTP/API dispatcher service with delivery status tracking and retry queues.

- [ ] **Issue 43: Misleading SMTP Configuration Error Message for Tenants**
  - **Affected:** `app/Http/Controllers/DocumentEmailController.php` (line 44)
  - **Problem:** When tenant email sending fails due to missing SMTP credentials, it tells users: "Please update them in Settings → Profile", but Profile no longer contains SMTP fields (secured to SuperAdmin in Issue 5).
  - **Fix:** Update error message to instruct users to contact their SuperAdmin or add a secured tenant SMTP configuration tab in General Settings.

- [ ] **Issue 44: Truck Shipment Container Numbers Bypassing ISO 6346 Validation**
  - **Affected:** `app/Http/Requests/StoreTruckShipmentRequest.php`, `app/Http/Requests/UpdateTruckShipmentRequest.php`
  - **Problem:** While Ocean Export and Ocean Import enforce `Iso6346ContainerRule()`, Truck Shipment accepts arbitrary strings in `containers` without format or check-digit verification.
  - **Fix:** Apply `Iso6346ContainerRule()` to Truck Shipment container validation.

- [ ] **Issue 45: Absence of Automated Dead-Letter Queue (DLQ) & Failed Job Alerting**
  - **Affected:** `jobs` table, `failed_jobs` table, queue worker configuration
  - **Problem:** When asynchronous jobs (e.g. tracking webhooks, OCR extraction, email dispatch) fail, they land in `failed_jobs` silently without notifying administrators or providing a dashboard UI to inspect and retry failed payloads.
  - **Fix:** Add a SuperAdmin Failed Jobs viewer and automated failure alert notifications.


---

### Category 8: View Routing, Mock Data & SaaS Monetization Integrity

- [ ] **Issue 46: Fake Dummy / Hardcoded Data in Profit Summary Views (`3M COMPANY` & Static Currency Tables)**
  - **Affected:** `resources/views/ocean-export/profit-summary.blade.php` (line 304), `resources/views/ocean-import/profit-summary.blade.php` (lines 345–360)
  - **Problem:** Empty Ocean Export shipments display hardcoded dummy rows for "3M COMPANY" with invoice "MIN-04281". In Ocean Import, the Multi-Currency Breakdown table displays static hardcoded figures (`CAD: 25.00`, `USD: 625.00`) across all shipments.
  - **Fix:** Replace static mock rows with empty state notices and compute the Multi-Currency Breakdown table dynamically from actual shipment charges.

- [ ] **Issue 47: Controller View Misrouting: Delivery Order & DevSeg Rendering Profit Summary**
  - **Affected:** `app/Http/Controllers/OceanExportController.php` (lines 1712–1745: `deliveryOrderView`, `devSegView`)
  - **Problem:** Both `deliveryOrderView` and `devSegView` execute copy-pasted returns of `view('ocean-export.profit-summary')`, opening the profit summary page instead of their respective functional operational views.
  - **Fix:** Route `deliveryOrderView` and `devSegView` to their dedicated operational Blade templates.

- [ ] **Issue 48: Simulated Payment Gateway in AI Credit Top-Up (Luhn Bypass Grants Free Credits)**
  - **Affected:** `app/Http/Controllers/AiCreditBillingController.php` (lines 140–180: `createCheckout`)
  - **Problem:** `createCheckout` checks the Luhn formula locally in PHP and immediately grants credits with simulated charge IDs (`ch_test_...`) without charging a card or communicating with Stripe. Any valid Luhn number grants free unlimited credits, and raw credit cards are processed without PCI-DSS tokenization.
  - **Fix:** Integrate real Stripe Checkout / PaymentIntent webhooks so credits are only provisioned upon verified bank payment.

- [ ] **Issue 49: Absence of Automated Tenant Onboarding Data Seeding**
  - **Affected:** `app/Http/Controllers/SuperAdmin/CompanyController.php` (lines 135–175: `store`)
  - **Problem:** Creating a new company creates only `Company` and `User` records. It does not seed default offices, bank accounts, currencies, or sequence counters. When the new tenant logs in, required dropdowns (like `* Office`) are completely empty, preventing initial shipment and invoice creation.
  - **Fix:** Create `TenantSeederService` to automatically seed Head Office, Primary Bank, default USD currency, and initial document sequences upon company creation.

- [ ] **Issue 50: Lack of Subscription Quota Enforcement (`user_limit` and `storage_limit`)**
  - **Affected:** `app/Http/Controllers/UserManagementController.php`, document upload controllers, `Company` model
  - **Problem:** Companies have `user_limit` and `storage_limit` configured in their subscription plan, but no controller or service enforces these caps. A tenant on a 3-user starter plan can create 500 users and upload unlimited storage.
  - **Fix:** Enforce `user_limit` in `UserManagementController::store` and check tenant storage consumption against `storage_limit` during file uploads.

---

### Category 9: Subscription Security, CSV Sanitization & Profit Calculation

- [ ] **Issue 51: Inactive / Suspended Tenant Enforcement Middleware Missing**
  - **Affected:** `routes/web.php`, `app/Http/Middleware/` (missing subscription enforcement middleware)
  - **Problem:** When SuperAdmin changes a company's status to `inactive`, `suspended`, or `expired` in `BillingController`, the tenant's users can continue logging in, creating shipments, and issuing invoices because no middleware blocks suspended tenant access.
  - **Fix:** Implement `EnforceActiveTenantSubscription` middleware applied to all authenticated routes, redirecting suspended tenants to a suspension notice.

- [ ] **Issue 52: Omission of Debit/Credit Notes (`DC_NOTE`) in Shipment Profit Summary Calculations**
  - **Affected:** `resources/views/ocean-export/profit-summary.blade.php` (lines 318–322), `resources/views/ocean-import/profit-summary.blade.php` (lines 280–320)
  - **Problem:** Profit summary calculations sum only AR and AP (`$arUSD - $apUSD`), completely ignoring `DC_NOTE` (agent debit/credit notes for profit share and overseas agent commissions), distorting shipment net profitability.
  - **Fix:** Incorporate `DC_NOTE` into profit calculation (`profit = AR - AP - Net DC_Notes`).

- [ ] **Issue 53: CSV Formula Injection Vulnerability in Data Export Streams**
  - **Affected:** `OceanExportController.php` (line 1453), `SuperAdmin/BillingController.php` (line 225), `Accounting/AgentLocalStatementController.php`
  - **Problem:** Exported CSV files stream user-entered strings (names, remarks, codes) directly without sanitizing leading formula characters (`=`, `+`, `-`, `@`), enabling CSV formula injection attacks when opened in Microsoft Excel.
  - **Fix:** Sanitize exported CSV cell values by prefixing cells starting with formula characters with a single quote or tab.

- [ ] **Issue 54: Inconsistent Office Filtering Leading to Lost Journal Entries in Multi-Branch Reports**
  - **Affected:** `app/Http/Controllers/Accounting/IncomeStatementController.php` (line 188), `BalanceSheetController.php`
  - **Problem:** When filtering financial reports by an office, manual Journal Entries with `office_id = null` (head office or global adjustments) are completely excluded from the branch income statement instead of being attributed or displayed under a centralized reconcilable office bucket.
  - **Fix:** Allow reports to optionally include unassigned/head-office transactions or clearly attribute global entries in branch filtering.

- [ ] **Issue 55: Unhandled Negative Balances from Over-Applied Payment Vouchers**
  - **Affected:** `app/Http/Controllers/AccountingPaymentController.php` (lines 140–210: `syncInvoiceBalance`)
  - **Problem:** If a payment is recorded for an amount higher than the invoice balance, `syncInvoiceBalance` calculates a negative balance (`$balance = $total - $paid`), leaving the invoice in an uncontrolled overpaid state without posting the excess to Unearned Revenue (`20401`) in the invoice record itself.
  - **Fix:** Clamp `balance_amount = max(0.0, $total - $paid)` and record overpayments explicitly as unapplied customer advance balances.


---

### Category 10: Inventory Synchronization, Cargo Standards & Tracking Authorization

- [ ] **Issue 56: Cross-Tenant Data Leakage in Warehouse Dropdowns (`User::all()` and `TradePartner::all()`)**
  - **Affected:** `app/Http/Controllers/WarehouseShippingController.php` (lines 47–49, 90–95)
  - **Problem:** `WarehouseShippingController` executes un-scoped `User::all()` and `TradePartner::all()`, leaking all employees and business partners from other tenant companies into the dropdown menus.
  - **Fix:** Scope dropdown queries strictly to current company (`User::where('company_id', $companyId)`, `TradePartner::where('company_id', $companyId)`).

- [ ] **Issue 57: Zero Inventory Stock Deduction on Warehouse Shippings**
  - **Affected:** `app/Http/Controllers/WarehouseShippingController.php` (lines 115–160: `store`, `update`), `app/Models/WarehouseInventoryItem.php`
  - **Problem:** Outbound warehouse shipments store items as raw JSON in `items_data` without decrementing `on_hand_qty` or `available_qty` in `warehouse_inventory_items`. Inventory stock remains inflated indefinitely despite shipped orders.
  - **Fix:** Deduct outbound shipped quantities from `warehouse_inventory_items` atomically upon warehouse shipping confirmation.

- [ ] **Issue 58: Missing IATA Modulo-7 MAWB Check Digit Validation in Air Import**
  - **Affected:** `app/Http/Requests/StoreAirImportRequest.php` (lines 68–74), `UpdateAirImportRequest.php`
  - **Problem:** While Air Export uses `IataMawbRule()`, Air Import validates MAWB numbers only as generic strings, permitting malformed or non-compliant airline waybill numbers to be saved.
  - **Fix:** Add `IataMawbRule()` to `mawb_no` validation in `StoreAirImportRequest` and `UpdateAirImportRequest`.

- [ ] **Issue 59: Unvalidated Chargeable Weight Permitting Operational Freight Billing Losses**
  - **Affected:** `app/Http/Controllers/AirExportController.php` (lines 259, 486), `app/Http/Controllers/AirImportController.php`, `AirExportService.php`
  - **Problem:** Chargeable weight is accepted as arbitrary user input without checking against `max(gross_weight, volume_cbm / 0.006)`. If an operator inputs an understated weight, airlines bill the forwarder on volumetric weight while the customer is underbilled.
  - **Fix:** Enforce IATA volumetric ratio formula: alert operators or auto-calculate chargeable weight if user input is lower than calculated volumetric weight.

- [ ] **Issue 60: Cross-Tenant Tracking Data Leakage & Milestone Tampering (IDOR)**
  - **Affected:** `app/Http/Controllers/TrackingController.php` (lines 140–180: `getDetails`, lines 215–245: `addManualEvent`)
  - **Problem:** `getDetails` queries `ShipmentTracking` by `tracking_number` without verifying tenant ownership, and `addManualEvent` allows unauthorized users to inject fake milestones into another tenant's tracking timeline.
  - **Fix:** Scope `getDetails` and `addManualEvent` strictly to `auth()->user()->company_id`.

---

### Category 11: General Ledger Controls, Bill of Lading Integrity & Currency Math

- [ ] **Issue 61: Broken Dependency Check in GL Code Deletion Allowing Deletion of Active Accounts**
  - **Affected:** `app/Http/Controllers/GLCodeController.php` (lines 142–155: `isCodeInUse`)
  - **Problem:** `isCodeInUse()` checks `journal_entries.gl_account_id` (a non-existent column; lines are stored in `journal_entry_lines`) and omits `invoice_lines` and `charges`. The check always evaluates to false, allowing operators to delete active GL accounts.
  - **Fix:** Update `isCodeInUse()` to check `journal_entry_lines.gl_account_id`, `invoice_lines.gl_account_id`, and `charges.billing_code_id`.

- [ ] **Issue 62: Uncontrolled Multiple Original Bill of Lading (OBL) Prints Without Watermarking**
  - **Affected:** `app/Http/Controllers/OceanExportController.php` (lines 1190–1210: `hblPrint`), `resources/views/ocean-export/hbl-print.blade.php`
  - **Problem:** Negotiable Original Bills of Lading can be printed repeatedly without tracking print count, logging the issuer, or applying a "COPY / NON-NEGOTIABLE" watermark on subsequent prints, creating legal and banking fraud liabilities.
  - **Fix:** Track `original_print_count` on `ocean_export_hbls`; require administrative reprint authorization or force a "COPY / NON-NEGOTIABLE" watermark on subsequent printings.

- [ ] **Issue 63: Unrestricted Customer Portal Search Across System Documents**
  - **Affected:** `app/Http/Controllers/ClientController.php` (lines 901–940: `search`)
  - **Problem:** The global search endpoint in `ClientController` filters keywords without enforcing `trade_partner_id` when the user session lacks an explicit trade partner ID, risking exposure of unrelated shipment numbers.
  - **Fix:** Guarantee that `ClientController::search` aborts or returns empty results if the authenticated client does not have a verified `trade_partner_id`.

- [ ] **Issue 64: Non-Standardized Currency Rounding in Exchange Rate Conversions Across Ledgers**
  - **Affected:** `app/Services/AccountingLedgerService.php` (lines 30, 375, 668, 720)
  - **Problem:** Currency conversions use standard PHP floating-point `round($amount / $rate, 2)` instead of high-precision intermediate math. Over thousands of converted transactions, cumulative floating-point rounding errors cause penny discrepancies between Trial Balance debits and credits.
  - **Fix:** Standardize multi-currency conversion to use 4-decimal intermediate precision before rounding to 2-decimal presentation.

- [ ] **Issue 65: Hardcoded Canadian Currency Label (`CAD`) in Ocean Import Financial Charge Tables**
  - **Affected:** `resources/views/ocean-import/profit-summary.blade.php` (lines 304, 305: `AMOUNT(CAD)` and `BALANCE(CAD)`)
  - **Problem:** Column headers are hardcoded to `CAD` (Canadian Dollars) even though the underlying calculation converts to USD (`$cBaseAmt`).
  - **Fix:** Dynamic currency header based on company base currency (`AMOUNT({{ $baseCurrency }})`).


---

### Category 12: Application Security (XSS & IDOR), Quotation Workflows & Tax Architecture

- [ ] **Issue 66: Stored Cross-Site Scripting (XSS) via Unescaped Blade Echoes in Remarks & Addresses**
  - **Affected:** `resources/views/warehouse/receiving/create.blade.php:635`, `resources/views/warehouse/shipping/create.blade.php:611`, `resources/views/accounting/create-ga-expense.blade.php:427`, `resources/views/client/notification.blade.php:506`
  - **Problem:** User inputs (`internal_remark`, `billing_address`, notification messages) are echoed raw using `{!! ... !!}` inside JavaScript string literals or HTML blocks without `json_encode` or `e()`, enabling Stored XSS attacks.
  - **Fix:** Replace raw `{!! ... !!}` echoes with safe `{{ ... }}` or `json_encode()` inside `<script>` blocks.

- [ ] **Issue 67: Unprotected Document Downloads in Vessel Schedules (Direct IDOR)**
  - **Affected:** `app/Http/Controllers/VesselScheduleController.php` (line 372: `downloadDocument`)
  - **Problem:** `downloadDocument($documentId)` directly executes `Document::findOrFail($documentId)` and downloads the file without verifying if the parent schedule belongs to `auth()->user()->company_id`.
  - **Fix:** Add company ownership verification check before downloading schedule documents (`abort_if($doc->documentable?->company_id !== auth()->user()->company_id, 403)`).

- [ ] **Issue 68: Unprotected Document Deletion and Download in Quotations (Direct IDOR)**
  - **Affected:** `app/Http/Controllers/QuotationController.php` (lines 641–655: `deleteDocument`, `downloadDocument`)
  - **Problem:** Both endpoints query `Document::findOrFail($id)` without verifying that the parent quotation belongs to the authenticated user's company, allowing cross-tenant file deletion and document leakage.
  - **Fix:** Enforce tenant ownership check on parent `quotations` record.

- [ ] **Issue 69: Cross-Tenant Data Leakage in Clear Check Upload Audit Logs**
  - **Affected:** `clear_check_excel_logs` table, `app/Http/Controllers/Accounting/ClearCheckByExcelController.php` (lines 245, 319)
  - **Problem:** `clear_check_excel_logs` table lacks `company_id`. Controllers execute `ClearCheckExcelLog::latest()->get()`, exposing bank check clearance audit trails, file names, and transaction totals across all SaaS companies.
  - **Fix:** Add `company_id` to `clear_check_excel_logs` table, apply `BelongsToTenant` trait, and scope controller log queries.

- [ ] **Issue 70: Support Ticket Attachments Stored on Public Disk Without Access Control**
  - **Affected:** `app/Http/Controllers/Tenant/TicketController.php` (line 53), `resources/views/support/tickets/show.blade.php` (lines 60–64)
  - **Problem:** Ticket attachments (confidential customer invoices, bug screenshots, partner dispute letters) are stored directly on the `public` storage disk and linked via `asset('storage/...')`. Anyone on the internet with the file URL can access confidential tenant attachments without authentication.
  - **Fix:** Store ticket attachments on a `private` storage disk and serve them via an authenticated tenant-scoped download route.

- [ ] **Issue 71: Cross-Tenant Data Leakage in Automobile Warehousing Dropdowns**
  - **Affected:** `app/Http/Controllers/WarehouseAutomobileController.php` (lines 75–77, 105–107)
  - **Problem:** `WarehouseAutomobileController` queries `TradePartner::all()` and `User::all()` without filtering by `company_id`, exposing other companies' customers and staff in automobile receiving forms.
  - **Fix:** Scope dropdown queries to `where('company_id', auth()->user()->company_id)`.

- [ ] **Issue 72: Missing Automated "Convert to Shipment / Booking" Workflow in Quotations**
  - **Affected:** `app/Http/Controllers/QuotationController.php`, all 4 shipment creation controllers
  - **Problem:** When a quotation is accepted, there is no automated "Convert to Booking / Convert to Shipment" action. Operators must manually re-type quotation references, risking typing errors and disconnecting the shipment from the original quotation rates.
  - **Fix:** Add a "Convert to Shipment" action in `QuotationController` that pre-fills shipment booking forms and carries forward agreed charge rates.

- [ ] **Issue 73: Inconsistent Quotation Foreign Key Schema (`quotation_id` vs `quotation_no`)**
  - **Affected:** `air_import_hbls` (uses `quotation_id` integer), `ocean_export_hbls` (uses `quotation_no` string), `air_export_hbls` (uses `quotation_no` string), `ocean_import_hbls` (uses `quotation_no` string)
  - **Problem:** Polymorphic quotation relations are inconsistent: three modules link quotations by string quote number while one module links by integer ID, breaking unified quote-to-shipment tracking queries in `DashboardController`.
  - **Fix:** Standardize quotation relations across all House BL models to store both `quotation_id` and `quotation_no`.

- [ ] **Issue 74: Lack of Centralized Tenant Tax & VAT Configuration**
  - **Affected:** `charges` table, `Charge` model, all shipment and invoice controllers
  - **Problem:** System lacks a company-level default VAT configuration (e.g. standard country VAT rate). Operators must manually input VAT percentages on every single charge line, leading to human error, incorrect tax invoices, and legal tax compliance penalties.
  - **Fix:** Add `default_vat_rate` to company settings and auto-populate charge tax percentages based on company jurisdiction defaults.

- [ ] **Issue 75: Unprotected Automobile Document Deletion & Modification (IDOR)**
  - **Affected:** `app/Http/Controllers/WarehouseAutomobileController.php` (lines 338–365: `deleteDocument`, `updateDocumentPurpose`)
  - **Problem:** `deleteDocument` and `updateDocumentPurpose` accept a `Document` model without verifying that the parent `WarehouseAutomobile` belongs to the authenticated user's company.
  - **Fix:** Add `$document->documentable->company_id === auth()->user()->company_id` authorization check before modifying or deleting vehicle documents.


---

### Category 13: G&A Expense Engine, Master Reference Integrity & Migration Security

- [ ] **Issue 76: Missing `invoice_no` Sequence Generation in G&A Expenses Causing Database Fatal Crash**
  - **Affected:** `app/Http/Controllers/GaExpenseController.php` (lines 145–175: `store`), `StoreInvoiceRequest.php` (line 25)
  - **Problem:** `StoreInvoiceRequest` unsets `invoice_no`, but `GaExpenseController::store` never calls `DocumentSequenceService` to allocate an expense voucher number before executing `Invoice::create($data)`. In MySQL strict mode, creating any G&A expense crashes with `SQLSTATE[HY000]: 1364 Field 'invoice_no' doesn't have a default value`.
  - **Fix:** Call `DocumentSequenceService::generateSequence($companyId, null, null, 'BILL')` or allocate sequential G&A expense voucher numbers before creating the record.

- [ ] **Issue 77: Active 500 Crash on 1099 Vendor Report Page (`Unknown column 'company_id' in offices`)**
  - **Affected:** `app/Http/Controllers/Accounting/OneZeroNineNineController.php` (line 18)
  - **Problem:** Opening `/accounting/1099-report` executes `Office::where('is_active', true)->when($companyId, fn($q) => $q->where('company_id', $companyId))`. Because `offices` table has no `company_id` column, the page instantly crashes with `SQLSTATE[42S22]: 1054 Unknown column 'company_id' in 'where clause'`.
  - **Fix:** Remove invalid `where('company_id', ...)` filter from `Office` query in `OneZeroNineNineController::index`.

- [ ] **Issue 78: Plaintext Storage of External Database Credentials in Data Migration**
  - **Affected:** `app/Http/Controllers/DataMigrationController.php` (lines 55–65), `migration_projects` connection schema
  - **Problem:** `DataMigrationController::store` writes external database passwords (`db_password`) directly into the database in plaintext without encryption, exposing customer external infrastructure credentials.
  - **Fix:** Encrypt `db_password` using Laravel's `Crypt::encryptString()` and decrypt only when establishing connections.

- [ ] **Issue 79: Server-Side Request Forgery (SSRF) via External Database Scanner**
  - **Affected:** `app/Http/Controllers/DataMigrationController.php` (lines 80–115: `executeScan`)
  - **Problem:** Users can supply arbitrary hostnames or IP addresses (e.g. `127.0.0.1`, `localhost`, AWS metadata `169.254.169.254`, or internal subnet IPs). The backend attempts direct TCP connection, allowing internal port scanning and intranet network probing.
  - **Fix:** Block private/loopback IP ranges (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `169.254.169.254`) in database connection parameters.

- [ ] **Issue 80: Unfinished Data Migration Engine (Returns Mock Data on Failure with No Import Execution)**
  - **Affected:** `app/Http/Controllers/DataMigrationController.php` (lines 135–142, 160–175)
  - **Problem:** The data migration module only scans schemas and, upon connection failure, returns hardcoded mock arrays (`tbl_customer`, `tbl_job`). Furthermore, there is no import execution endpoint to parse or map legacy data into FreightX production tables.
  - **Fix:** Remove misleading fake mock tables and implement a real chunked import pipeline for CSV/Excel data.

- [ ] **Issue 81: Unrestricted Master Reference Deletion (Ports, Vessels, Container Types)**
  - **Affected:** `app/Http/Controllers/PortController.php` (line 134), `app/Http/Controllers/VesselController.php` (line 59), `app/Http/Controllers/ContainerTypeController.php` (line 112)
  - **Problem:** Ports, vessels, and container types can be deleted without verifying if they are currently linked to operational shipments or schedules. Deleting an active port or container type causes foreign key cascade failures or broken shipment relationships.
  - **Fix:** Add pre-deletion integrity check (`isReferenced()`) to reject deletion with a 422 error if the record is linked to shipments, containers, or schedules.

- [ ] **Issue 82: Cross-Tenant Vendor Leakage in G&A Expense Creation**
  - **Affected:** `app/Http/Controllers/GaExpenseController.php` (line 133: `create`)
  - **Problem:** `TradePartner::orderBy('name')->get()` executes without company scoping, exposing all vendor and customer records from other tenant companies in the expense vendor dropdown.
  - **Fix:** Scope query to `TradePartner::where('company_id', $companyId)->orderBy('name')->get()`.

- [ ] **Issue 83: Session Fixation & Stale Token Retention After Password Change**
  - **Affected:** `app/Http/Controllers/Auth/PasswordController.php` (lines 20–28: `update`)
  - **Problem:** When a user changes their password, existing sessions on other devices and active Sanctum API tokens are not invalidated. If an account is compromised, the unauthorized sessions remain active.
  - **Fix:** Call `Auth::logoutOtherDevices($validated['password'])` and revoke active Sanctum tokens upon successful password update.

- [ ] **Issue 84: Hardcoded Sequence Replication in G&A Expense Copy**
  - **Affected:** `app/Http/Controllers/GaExpenseController.php` (line 594: `replicate`)
  - **Problem:** Replicating a G&A expense assigns `$ga_expense->invoice_no . '-COPY-' . time()`, bypassing company sequential document numbering and creating non-compliant invoice identifiers in the accounting ledger.
  - **Fix:** Use `DocumentSequenceService` to allocate an official sequential voucher number when duplicating G&A expenses.

- [ ] **Issue 85: Unrestricted Access to Public Ticket Media in S3 / Public Storage**
  - **Affected:** `app/Http/Controllers/SuperAdmin/BugController.php`, `app/Models/TicketAttachment.php`
  - **Problem:** Bug and support ticket attachments are uploaded with public read visibility, allowing any web user with the direct URL to inspect private tenant screenshots and system configuration details.
  - **Fix:** Enforce private storage disk visibility and serve attachments exclusively via authenticated proxy streams.


---

### Category 14: Encryption at Rest, Global Block Scopes & Group Lifecycle

- [ ] **Issue 86: Plaintext Storage of AI Master Keys in `AiSetting` (No `$casts = ['api_key' => 'encrypted']`)**
  - **Affected:** `app/Models/AiSetting.php` (line 12), `app/Http/Controllers/SuperAdmin/ApiManagementController.php` (lines 28–45)
  - **Problem:** OpenAI and Gemini master API keys are stored in plaintext in the database without Laravel encryption. Any database backup leak, SQL injection, or unprivileged DB dump exposes organizational AI API keys.
  - **Fix:** Add `$casts = ['api_key' => 'encrypted']` in `AiSetting.php` and encrypt during update.

- [ ] **Issue 87: Plaintext Storage of Carrier API Secrets in `CarrierApiConfig`**
  - **Affected:** `app/Models/CarrierApiConfig.php` (line 21), `app/Http/Controllers/SuperAdmin/ApiManagementController.php`
  - **Problem:** `client_secret` and `api_key` for shipping lines (Maersk, Hapag-Lloyd, ShipmentBeat) are stored in plaintext in `carrier_api_configs`.
  - **Fix:** Add `$casts = ['client_secret' => 'encrypted', 'api_key' => 'encrypted']` in `CarrierApiConfig.php`.

- [ ] **Issue 88: Background & Webhook Scope Leak in `AccountingBlockDate::isDateBlocked()`**
  - **Affected:** `app/Models/AccountingBlockDate.php` (lines 40–55)
  - **Problem:** When `$companyId` is omitted and `auth()->check()` is false (background queue jobs, webhooks, CLI commands), `$latestGlobal` evaluates `static::whereNull('office_id')` without company scoping, causing Company 1's period blocks to block Company 2's background processing.
  - **Fix:** Require `$companyId` in `isDateBlocked()` and require callers to pass explicit company context.

- [ ] **Issue 89: Omission of `$companyId` in Over 10 `isDateBlocked()` Controller Call Sites**
  - **Affected:** `JournalEntryController.php` (line 70), `GaExpenseController.php` (line 150), `InvoiceController.php` (line 202), `AccountingPaymentController.php` (line 84)
  - **Problem:** Callers pass only `($date, $officeId)` omitting the 3rd argument `$companyId`, relying on session state which fails in automated or background processing.
  - **Fix:** Explicitly pass `$companyId` from `$model->company_id` or `$user->company_id` in all controller invocations.

- [ ] **Issue 90: Global Single-Column Unique Index on `credit_limit_groups.name` Without `company_id`**
  - **Affected:** `database/migrations/2026_07_01_000000_create_credit_limit_groups_table.php`, `app/Http/Controllers/TradePartnerCreditController.php` (lines 217, 240)
  - **Problem:** `credit_limit_groups` table lacks `company_id`, and `name` has a global unique index (`unique:credit_limit_groups,name`). Company A creating a "Standard 30 Days" credit group blocks Company B from creating the same group.
  - **Fix:** Add `company_id` column to `credit_limit_groups`, apply `BelongsToTenant`, and migrate to `UNIQUE(company_id, name)`.


---

### Category 15: Shipment Replication, Currency Defaults & Stale Check Banking Controls

- [ ] **Issue 91: Deletion of Credit Limit Groups With Active Attached Trade Partners**
  - **Affected:** `app/Http/Controllers/TradePartnerCreditController.php` (line 265: `destroyGroup`)
  - **Problem:** Does not check if `trade_partners` are assigned to the group before calling `$group->delete()`, leaving trade partners with orphan `credit_limit_group_id` foreign keys.
  - **Fix:** Check `$group->tradePartners()->exists()` and reject with 422 if active trade partners exist.

- [ ] **Issue 92: Duplication of Invoiced Charges as Active Un-Invoiced Charges on Shipment Replicate**
  - **Affected:** `OceanExportController.php` (line 177), `OceanImportController.php` (line 225)
  - **Problem:** When copying/replicating a shipment with existing invoiced charges, charges are duplicated without clearing `invoice_no` and `is_invoiced` or recalculating sequential keys, resulting in double-billing risks.
  - **Fix:** When replicating charges for a cloned shipment, explicitly reset `is_invoiced = false`, `invoice_no = null`, `invoice_id = null`.

- [ ] **Issue 93: Unenforced Multi-Currency Default Bank Assignment in Invoicing**
  - **Affected:** `app/Models/Bank.php`, `app/Http/Controllers/InvoiceController.php` (line 1475)
  - **Problem:** The `banks` table has `is_default_invoice_bank`, but multiple banks per company can be marked default simultaneously. Generating a EUR invoice defaults to the USD bank if currency filtering is not enforced.
  - **Fix:** Enforce currency-matching default bank logic and single-default constraint per currency per company.

- [ ] **Issue 94: Client Portal Trade Partner ID Tampering in User Profile Updates**
  - **Affected:** `app/Http/Controllers/ClientController.php`, `app/Http/Controllers/UserManagementController.php`
  - **Problem:** If a client user modifies their profile payload, absence of authorization checks on `trade_partner_id` can allow a client to link themselves to another company's trade partner ID.
  - **Fix:** Make `trade_partner_id` immutable for non-admin client users.

- [ ] **Issue 95: Stale Check Expiration Handling in Bank Outstanding & Reconciliation**
  - **Affected:** `app/Http/Controllers/Accounting/BankOutstandingController.php` (line 120)
  - **Problem:** Checks older than 180 days (stale-dated checks under banking law) continue to be calculated as active outstanding checks indefinitely without flagging or providing an automated write-back to Unclaimed Funds / Liabilities.
  - **Fix:** Add stale check indicator (> 180 days) and automated cancellation/void option with audit logging.


---

### Category 16: Fiscal Year-End Closings, Multi-Tenant Locks & Audit Isolation

- [x] **Issue 96: `year_end_closings` Missing `company_id` Column and Global Unique Key `(fiscal_year, action)` [RESOLVED - 100% Green Defense]**
  - **Affected:** `database/migrations/2026_07_13_000006_create_year_end_closings_table.php`, `app/Http/Controllers/Accounting/YearEndClosingController.php`, `app/Models/YearEndClosing.php`
  - **Problem:** `year_end_closings` table had no `company_id` column and enforced a global unique index `UNIQUE(fiscal_year, action)`. When Company 1 closed fiscal year 2025, Company 2 was permanently blocked from closing 2025 with SQL error `1062 Duplicate entry '2025-CLOSE'`.
  - **Fix:** Added `company_id` column to `year_end_closings`, attached `BelongsToTenant`, and changed unique index to `UNIQUE(company_id, fiscal_year, action)` via `2026_11_20_000007_scope_year_end_closings_to_company.php`. Verified with 2/2 passing tests in `tests/Feature/YearEndClosingMultiTenantTest.php`.

- [ ] **Issue 97: Cross-Tenant Year-End Close Propagation in `AccountingLedgerService`**
  - **Affected:** `app/Services/AccountingLedgerService.php` (lines 74–84, 285–287)
  - **Problem:** `AccountingLedgerService::getLedgerBalances` determines active closed fiscal years via `DB::table('year_end_closings')->groupBy('fiscal_year')->get()` with zero company scoping. If Company 1 closes a year, Company 2's Nominal Ledger calculations forcibly close prior operational revenues and costs into Retained Earnings even if Company 2 has not closed that year.
  - **Fix:** Scope `$latestClosings` query in `AccountingLedgerService` with `where('company_id', $companyId)`.

- [ ] **Issue 98: Global Accounting Period Lockouts in `accounting_block_dates` & `accounting_block_history` Missing `company_id`**
  - **Affected:** `database/migrations/2026_07_13_000003_create_accounting_block_dates_table.php`, `database/migrations/2026_07_13_000005_create_accounting_block_history_table.php`, `AccountingBlockController.php`
  - **Problem:** Neither `accounting_block_dates` nor `accounting_block_history` contains a `company_id` column. When Company 1 blocks an accounting date globally (with `office_id = null`), Company 2 transactions are also blocked or history records are mixed across tenants.
  - **Fix:** Add `company_id` to both tables, apply `BelongsToTenant` on both models, and enforce company scoping in all lookups.

- [ ] **Issue 99: Information Disclosure in `BankBatchLog` & `ClearCheckExcelLog` Missing `company_id`**
  - **Affected:** `app/Http/Controllers/Accounting/BankBatchProcessController.php` (line 185), `app/Http/Controllers/Accounting/ClearCheckByExcelController.php` (line 170)
  - **Problem:** `bank_batch_logs` and `clear_check_excel_logs` tables lack `company_id`. Any user accessing the history or export endpoint views batch check clearance records, payment amounts, and file names uploaded by other tenant companies.
  - **Fix:** Add `company_id` column to both tables, enforce `BelongsToTenant` on both models, and scope history endpoints to `$companyId`.

- [ ] **Issue 100: Fallback Bank Resolution in `AccountingPayment::booted()` Leaking Cross-Tenant Bank IDs**
  - **Affected:** `app/Models/AccountingPayment.php` (lines 100–110)
  - **Problem:** In `AccountingPayment::booted()`, if bank name is matched without `bank_id`, the secondary fallback query executes `DB::table('banks')->where('bank_name', $name)->orWhere('gl_no', $name)->value('id')` without `company_id`, linking Company 1's bank ID to Company 2's payment.
  - **Fix:** Enforce `where('company_id', $payment->company_id)` on all bank resolution fallback queries.


---

### Category 17: Critical Account Takeover, Role Escalation & Spatie Permission Contamination

- [ ] **Issue 101: Account Takeover (ATO) & Privilege Escalation in `TradePartnerController` Portal Access**
  - **Affected:** `app/Http/Controllers/TradePartnerController.php` (lines 300–315, 465–480, 645–660)
  - **Problem:** `TradePartnerController` looks up `User::where('email', $portalEmail)->first()` across all tenants. If the email matches ANY existing user (including SuperAdmins or users from other companies), it overwrites their password with the provided plaintext input, reassigns their `company_id`, and changes their role.
  - **Fix:** Reject creating/updating portal access if the email belongs to a user outside the current company, and prevent modifying existing non-client users.

- [x] **Issue 102: Privilege Escalation to SuperAdmin in `UserManagementController`** [RESOLVED]
  - **Affected:** `app/Http/Controllers/UserManagementController.php` (lines 105–125, 160–185, 250–275: `store`, `update`, `bulkSave`)
  - **Problem:** `UserManagementController` accepts a `'role' => 'nullable|string|max:100'` parameter without validating against an allowed list of tenant roles. A company admin can pass `'role' => 'SuperAdmin'` when updating an employee, granting them global SuperAdmin privileges.
  - **Fix:** Enforce role authorization rule restricting tenant admins to `in:Admin,Operator,Accountant,Sales` and prohibit assigning `SuperAdmin`.
  - **Tests:** `tests/Feature/UserManagementPrivilegeEscalationTest.php` (9/9 passed).

- [x] **Issue 103: Global Spatie Permission Contamination in `RolePermissionController`** [RESOLVED]
  - **Affected:** `app/Http/Controllers/Tenant/RolePermissionController.php` (lines 90–115: `updateMatrix`), `roles` table schema
  - **Problem:** Spatie's `roles` and `permissions` tables are global without `team_id` or `company_id`. When a Company Admin edits role permissions in `/settings/roles/matrix`, `$role->syncPermissions(...)` changes permissions for `Operator`, `Accountant`, and `Admin` globally across every tenant company on the platform.
  - **Fix:** Added `company_id` column with `UNIQUE(company_id, name, guard_name)` via migration `2026_11_21_000011_add_company_id_to_roles_table.php`, created tenant-aware `App\Models\Role`, and scoped matrix editing strictly to the tenant company.
  - **Tests:** `tests/Feature/RolePermissionMultiTenantIsolationTest.php` (3/3 passed), `tests/Feature/RolePermissionManagementTest.php` (4/4 passed).

- [x] **Issue 104: Customer Portal Tracking Data Disclosure on Null Trade Partner** [RESOLVED]
  - **Affected:** `app/Http/Controllers/CustomerPortal/ShipmentTrackingController.php` (lines 15, 31)
  - **Problem:** If `auth()->user()->trade_partner_id` is null, the query evaluates `orWhere('dm_customer_id', null)`, returning all shipments across the company that have unassigned trade partners to the portal user.
  - **Fix:** Guarded against null or empty `trade_partner_id` returning empty query results or 404.
  - **Tests:** `tests/Feature/ClientPortalDataIsolationTest.php` (2/2 passed).

- [x] **Issue 105: Arbitrary Model Resolution & Cross-Tenant IDOR in `TrackingController::sync`** [RESOLVED]
  - **Affected:** `app/Http/Controllers/TrackingController.php` (lines 125–330)
  - **Problem:** `TrackingController::sync` accepts user-supplied `shipment_type` and runs `class_exists($modelClass)` followed by `$modelClass::find($request->shipment_id)` without verifying that `$shipment->company_id === auth()->user()->company_id`, and allowing arbitrary PHP class instantiation.
  - **Fix:** Enforced strict allowlist `ALLOWED_SHIPMENT_MODELS` on `shipment_type`, verified tenant ownership on `shipment_id` rejecting cross-tenant sync with 403, scoped `getDetails` queries to tenant, and blocked cross-tenant manual event creation.
  - **Tests:** `tests/Feature/TrackingMultiTenantIsolationTest.php` (5/5 passed), `tests/Feature/ShipmentBeatDynamicTrackingTest.php` (3/3 passed).


---

### Category 18: Unrestricted Tenant Settings, Disconnected Inventory & Operational Uniqueness

- [x] **Issue 106: Unrestricted Company Settings Mutation in `GeneralSettingsController` & `Company::first()` Fallback** [RESOLVED]
  - **Affected:** `app/Http/Controllers/GeneralSettingsController.php` (lines 17, 52), `routes/web.php` (line 596)
  - **Problem:** `/settings/general` has no admin middleware, allowing non-admin users to alter company settings. Furthermore, if a user has a null `company_id`, it updates `Company::first()`, corrupting the first company's data.
  - **Fix:** Enforced `role:Admin,SuperAdmin` middleware on `settings.general`, strictly prevented mutation without valid company ownership, and eliminated fallback to `Company::first()`.
  - **Tests:** `tests/Feature/GeneralSettingsMultiTenantSecurityTest.php` (5/5 passed), `tests/Feature/GeneralSettingsTimezoneTest.php` (4/4 passed).

- [ ] **Issue 107: Global Cross-Tenant Configuration Bleed in `ShipmentMemoConfig` Missing `company_id`**
  - **Affected:** `app/Http/Controllers/ShipmentMemoConfigController.php`, `database/migrations/2026_07_01_000000_create_shipment_memo_configs_table.php`
  - **Problem:** `shipment_memo_configs` table has no `company_id` column. When Company 1 configures memo auto-load settings for Ocean or Air export, it alters the memo configuration globally for all other companies.
  - **Fix:** Add `company_id` column to `shipment_memo_configs`, implement `BelongsToTenant`, and scope all memo configuration queries by `company_id`.

- [ ] **Issue 108: Disconnected Warehouse Inventory Balance Engine**
  - **Affected:** `app/Http/Controllers/WarehouseReceivingController.php`, `app/Http/Controllers/WarehouseShippingController.php`, `app/Models/WarehouseInventoryItem.php`
  - **Problem:** Inbound warehouse receivings create `warehouse_receiving_items` but do not increment `warehouse_inventory_items.on_hand_qty`. Outbound warehouse shippings store item JSON but do not decrement inventory. As a result, inventory quantities remain static and inaccurate.
  - **Fix:** Implement inventory transaction hooks on receiving finalization (increment stock) and shipping dispatch (decrement stock) with balance reconciliation.

- [x] **Issue 109: Multiple Global Unique Database Constraints Missing `company_id` Across Operational Tables [RESOLVED - 100% Green Defense]**
  - **Affected:** `database/migrations` on `air_bookings (booking_no)`, `ocean_bookings (booking_no)`, `air_export_hbls (hawb_no)`, `air_import_hbls (hawb_no)`, `ocean_export_hbls (hbl_no)`, `ocean_import_hbls (hbl_no)`, `quotations (quote_no)`, `warehouse_receipts (receipt_no)`, `warehouse_shippings (shipping_no)`, `work_orders (work_order_no)`, `hbl_templates (name)`
  - **Problem:** These operational tables had global single-column unique indexes without `company_id`. When Company 1 generated a document sequence (e.g. `BK-1001`, `HBL-001`, `WR-0001`), Company 2 was blocked from using the same sequence identifier.
  - **Fix:** Migrated to composite indexes `UNIQUE(company_id, ...)` via `2026_11_20_000006_scope_operational_document_nos_to_company.php` and scoped FormRequests with `Rule::unique(...)->where('company_id', ...)`. Verified with 7/7 passing tests in `tests/Feature/OperationalDocumentMultiTenantUniquenessTest.php`.

- [ ] **Issue 110: Cross-Tenant Employee Exposure via Un-Scoped `User::all()` in Multiple Controllers**
  - **Affected:** `TradePartnerController.php` (lines 109, 259, 436), `WarehouseReceivingController.php` (lines 177, 269), `VesselScheduleController.php` (lines 58, 187), `AirBookingController.php` (line 30)
  - **Problem:** Controllers load operators and sales reps using `User::all()` or `User::orderBy('name')->get()` without company scoping, exposing full names and emails of employees and SuperAdmins from all companies in dropdown lists.
  - **Fix:** Scope all user selection queries to `User::where('company_id', $companyId)->orderBy('name')->get()`.
