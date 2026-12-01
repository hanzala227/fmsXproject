<?php

namespace Database\Seeders;

use App\Models\AccountingPayment;
use App\Models\Charge;
use App\Models\Company;
use App\Models\ContainerType;
use App\Models\Country;
use App\Models\Currency;
use App\Models\GLCode;
use App\Models\Incoterm;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Office;
use App\Models\PackageUnit;
use App\Models\Port;
use App\Models\ServiceTerm;
use App\Models\TradePartner;
use App\Models\User;
use App\Models\Vessel;
use App\Services\AccountingAccountMap;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuditCleanDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        $tables = [
            'charges', 'invoice_lines', 'invoices', 'payments', 'ocean_exports', 'ocean_export_hbls',
            'ocean_export_containers', 'air_exports', 'air_export_hbls', 'ocean_imports',
            'ocean_import_hbls', 'air_imports', 'air_import_hbls', 'trade_partners',
            'banks', 'gl_accounts', 'currency_rates', 'currencies', 'ports', 'vessels',
            'offices', 'countries', 'container_types', 'package_units', 'incoterms',
            'service_terms', 'billing_codes', 'users', 'companies'
        ];

        foreach ($tables as $t) {
            if (DB::getSchemaBuilder()->hasTable($t)) {
                DB::table($t)->truncate();
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $now = Carbon::now();

        // ─────────────────────────────────────────────────────────────
        // 1. TENANTS (COMPANIES)
        // ─────────────────────────────────────────────────────────────
        $tenant1 = Company::create([
            'id' => 1,
            'name' => 'Atlantic Pacific Freight Line',
            'code' => 'APFL',
            'subdomain' => 'apfl',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $tenant2 = Company::create([
            'id' => 2,
            'name' => 'Apex Cargo Ltd',
            'code' => 'APEX',
            'subdomain' => 'apex',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ─────────────────────────────────────────────────────────────
        // 2. USERS
        // ─────────────────────────────────────────────────────────────
        // Primary Tenant 1 Admin (familiar credentials for browser testing)
        User::create([
            'company_id' => 1,
            'user_id' => 'USR001',
            'name' => 'APFL Admin',
            'first_name' => 'APFL',
            'last_name' => 'Admin',
            'email' => 'admin@gmail.com',
            'password' => Hash::make('password'),
            'role' => 'Admin',
            'status' => 'Enable',
            'office_code' => 'NYC',
            'office_name' => 'New York HQ',
            'email_verified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Super Admin (Cross-tenant management)
        User::create([
            'company_id' => null,
            'user_id' => 'SA001',
            'name' => 'Super Admin',
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'superadmin@fms.com',
            'password' => Hash::make('SuperAdmin@123'),
            'role' => 'SuperAdmin',
            'status' => 'Enable',
            'email_verified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Tenant 2 Admin
        User::create([
            'company_id' => 2,
            'user_id' => 'APX001',
            'name' => 'Apex Admin',
            'first_name' => 'Apex',
            'last_name' => 'Admin',
            'email' => 'admin@apexlogistics.com',
            'password' => Hash::make('password123'),
            'role' => 'Admin',
            'status' => 'Enable',
            'email_verified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ─────────────────────────────────────────────────────────────
        // 3. MASTER DATA (Countries, Currencies, Offices, Ports, Vessels)
        // ─────────────────────────────────────────────────────────────
        Country::insert([
            ['id' => 1, 'code' => 'USA', 'name' => 'United States', 'iso_alpha2' => 'US'],
            ['id' => 2, 'code' => 'CHN', 'name' => 'China', 'iso_alpha2' => 'CN'],
            ['id' => 3, 'code' => 'NLD', 'name' => 'Netherlands', 'iso_alpha2' => 'NL'],
            ['id' => 4, 'code' => 'PAK', 'name' => 'Pakistan', 'iso_alpha2' => 'PK'],
            ['id' => 5, 'code' => 'ARE', 'name' => 'United Arab Emirates', 'iso_alpha2' => 'AE'],
            ['id' => 6, 'code' => 'GBR', 'name' => 'United Kingdom', 'iso_alpha2' => 'GB'],
        ]);

        $usd = Currency::create(['id' => 1, 'code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.000000]);
        $eur = Currency::create(['id' => 2, 'code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'exchange_rate' => 0.925900]);
        $pkr = Currency::create(['id' => 3, 'code' => 'PKR', 'name' => 'Pakistani Rupee', 'symbol' => '₨', 'exchange_rate' => 278.500000]);
        $gbp = Currency::create(['id' => 4, 'code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'exchange_rate' => 0.790000]);

        // Currency Rates for both tenants
        foreach ([1, 2] as $cId) {
            DB::table('currency_rates')->insert([
                [
                    'company_id' => $cId,
                    'from_currency' => 'USD',
                    'to_currency' => 'USD',
                    'as_of_date' => '2026-01-01',
                    'rate_internal' => 1.000000,
                    'rate_external' => 1.000000,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'company_id' => $cId,
                    'from_currency' => 'EUR',
                    'to_currency' => 'USD',
                    'as_of_date' => '2026-01-01',
                    'rate_internal' => 0.925900,
                    'rate_external' => 0.925900,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'company_id' => $cId,
                    'from_currency' => 'PKR',
                    'to_currency' => 'USD',
                    'as_of_date' => '2026-01-01',
                    'rate_internal' => 278.500000,
                    'rate_external' => 278.500000,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'company_id' => $cId,
                    'from_currency' => 'GBP',
                    'to_currency' => 'USD',
                    'as_of_date' => '2026-01-01',
                    'rate_internal' => 0.790000,
                    'rate_external' => 0.790000,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        $office1 = Office::create(['company_id' => 1, 'code' => 'NYC', 'name' => 'New York HQ', 'address' => 'One World Trade Center, NY']);
        $office2 = Office::create(['company_id' => 2, 'code' => 'LON', 'name' => 'London Branch', 'address' => 'Canary Wharf, London']);

        $portNYC = Port::create(['code' => 'USNYC', 'name' => 'New York Port', 'country_id' => 1, 'type' => 'SEA']);
        $portSHA = Port::create(['code' => 'CNSHA', 'name' => 'Shanghai Port', 'country_id' => 2, 'type' => 'SEA']);
        $portRTM = Port::create(['code' => 'NLRTM', 'name' => 'Rotterdam Port', 'country_id' => 3, 'type' => 'SEA']);
        $portKHI = Port::create(['code' => 'PKKHI', 'name' => 'Karachi Port', 'country_id' => 4, 'type' => 'SEA']);
        $portJEA = Port::create(['code' => 'AEJEA', 'name' => 'Jebel Ali Port', 'country_id' => 5, 'type' => 'SEA']);
        $airportJFK = Port::create(['code' => 'USJFK', 'name' => 'John F. Kennedy Airport', 'country_id' => 1, 'type' => 'AIR']);
        $airportPVG = Port::create(['code' => 'CNPVG', 'name' => 'Shanghai Pudong Airport', 'country_id' => 2, 'type' => 'AIR']);

        $vessel = Vessel::create(['name' => 'MAERSK MC-KINNEY MOLLER', 'imo_no' => '9619907']);

        ContainerType::insert([
            ['code' => '20GP', 'name' => '20ft General Purpose'],
            ['code' => '40GP', 'name' => '40ft General Purpose'],
            ['code' => '40HC', 'name' => '40ft High Cube'],
        ]);

        PackageUnit::insert([
            ['code' => 'CTN', 'name' => 'Cartons'],
            ['code' => 'PLT', 'name' => 'Pallets'],
            ['code' => 'PCS', 'name' => 'Pieces'],
        ]);

        Incoterm::insert([
            ['code' => 'FOB', 'name' => 'Free On Board'],
            ['code' => 'CIF', 'name' => 'Cost Insurance Freight'],
            ['code' => 'EXW', 'name' => 'Ex Works'],
            ['code' => 'DAP', 'name' => 'Delivered At Place'],
        ]);

        ServiceTerm::insert([
            ['code' => 'CY/CY', 'name' => 'Container Yard to Container Yard'],
            ['code' => 'CFS/CFS', 'name' => 'Container Freight Station to Container Freight Station'],
        ]);

        // ─────────────────────────────────────────────────────────────
        // 4. CHART OF ACCOUNTS (Official 46 GL Accounts)
        // ─────────────────────────────────────────────────────────────
        $officialDefs = AccountingAccountMap::getOfficialAccountDefinitions();
        foreach ($officialDefs as $code => $def) {
            $typeEnum = match ($def['group']) {
                'Assets' => 'ASSET',
                'Liabilities' => 'LIABILITY',
                'Equity' => 'EQUITY',
                'Revenue' => 'REVENUE',
                'Expenses' => 'EXPENSE',
                default => 'ASSET',
            };

            DB::table('gl_accounts')->insert([
                'code' => $def['code'],
                'name' => $def['name'],
                'type' => $typeEnum,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // ─────────────────────────────────────────────────────────────
        // 5. BILLING CODES
        // ─────────────────────────────────────────────────────────────
        foreach ([1, 2] as $cId) {
            DB::table('billing_codes')->insert([
                [
                    'company_id' => $cId,
                    'code' => 'OFT',
                    'name_eng' => 'Ocean Freight',
                    'revenue' => '40101',
                    'cost' => '50101',
                    'ar' => 1,
                    'ap' => 1,
                    'is_active' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'company_id' => $cId,
                    'code' => 'AFT',
                    'name_eng' => 'Air Freight',
                    'revenue' => '40102',
                    'cost' => '50102',
                    'ar' => 1,
                    'ap' => 1,
                    'is_active' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'company_id' => $cId,
                    'code' => 'THC',
                    'name_eng' => 'Terminal Handling Charge',
                    'revenue' => '40106',
                    'cost' => '50105',
                    'ar' => 1,
                    'ap' => 1,
                    'is_active' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'company_id' => $cId,
                    'code' => 'DOC',
                    'name_eng' => 'Documentation Fee',
                    'revenue' => '40107',
                    'cost' => '50116',
                    'ar' => 1,
                    'ap' => 1,
                    'is_active' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        // ─────────────────────────────────────────────────────────────
        // 6. BANK ACCOUNTS
        // ─────────────────────────────────────────────────────────────
        $bankChaseUSD = DB::table('banks')->insertGetId([
            'company_id' => 1,
            'bank_name' => 'JPMorgan Chase (USD Operating)',
            'gl_no' => '10202',
            'initial_amount' => 0.00,
            'currency' => 'USD',
            'revenue_default' => 1,
            'cost_default' => 1,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $bankHBLPKR = DB::table('banks')->insertGetId([
            'company_id' => 1,
            'bank_name' => 'Habib Bank Ltd (PKR Operating)',
            'gl_no' => '10203',
            'initial_amount' => 0.00,
            'currency' => 'PKR',
            'revenue_default' => 0,
            'cost_default' => 0,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $bankHSBCUSD = DB::table('banks')->insertGetId([
            'company_id' => 2,
            'bank_name' => 'HSBC London (USD Main)',
            'gl_no' => '10202',
            'initial_amount' => 0.00,
            'currency' => 'USD',
            'revenue_default' => 1,
            'cost_default' => 1,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ─────────────────────────────────────────────────────────────
        // 7. TRADE PARTNERS
        // ─────────────────────────────────────────────────────────────
        // Tenant 1 Partners
        $tpMaersk = TradePartner::create([
            'company_id' => 1,
            'code' => 'MAEU01',
            'name' => 'Maersk Line A/S',
            'type' => 'CARRIER',
            'country_id' => 1,
            'status' => 'BUSINESS',
        ]);

        $tpEmirates = TradePartner::create([
            'company_id' => 1,
            'code' => 'EK001',
            'name' => 'Emirates SkyCargo',
            'type' => 'CARRIER',
            'country_id' => 5,
            'status' => 'BUSINESS',
        ]);

        $tpAcme = TradePartner::create([
            'company_id' => 1,
            'code' => 'ACME01',
            'name' => 'Acme Global Logistics Inc.',
            'type' => 'CLIENT',
            'country_id' => 1,
            'status' => 'BUSINESS',
        ]);

        $tpIndus = TradePartner::create([
            'company_id' => 1,
            'code' => 'INDUS01',
            'name' => 'Indus Valley Trading Ltd',
            'type' => 'CLIENT',
            'country_id' => 4,
            'status' => 'BUSINESS',
        ]);

        $tpEuroLink = TradePartner::create([
            'company_id' => 1,
            'code' => 'EUROLNK',
            'name' => 'EuroLink Forwarding BV',
            'type' => 'AGENT',
            'country_id' => 3,
            'status' => 'BUSINESS',
        ]);

        // Tenant 2 Partners
        $tpApexCust = TradePartner::create([
            'company_id' => 2,
            'code' => 'APXRET',
            'name' => 'Apex Retail Solutions',
            'type' => 'CLIENT',
            'country_id' => 6,
            'status' => 'BUSINESS',
        ]);

        $tpCMACGM = TradePartner::create([
            'company_id' => 2,
            'code' => 'CMACGM',
            'name' => 'CMA CGM SA',
            'type' => 'CARRIER',
            'country_id' => 6,
            'status' => 'BUSINESS',
        ]);

        // ─────────────────────────────────────────────────────────────
        // 8. OPERATIONAL SHIPMENTS
        // ─────────────────────────────────────────────────────────────
        // Tenant 1 Ocean Export Shipment
        $oceanShipment = DB::table('ocean_exports')->insertGetId([
            'company_id' => 1,
            'file_no' => 'OE-260001',
            'mbl_no' => 'MAEU123456789',
            'carrier_id' => $tpMaersk->id,
            'vessel_id' => $vessel->id,
            'voyage' => '2601E',
            'pol_id' => $portNYC->id,
            'pod_id' => $portRTM->id,
            'etd' => '2026-03-05',
            'eta' => '2026-03-20',
            'atd' => '2026-03-05',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $cntr40HC = ContainerType::where('code', '40HC')->first();

        // Valid ISO 6346 Container CSQU3054383 (Check Digit Mod-11 = 3)
        DB::table('ocean_export_containers')->insert([
            'company_id' => 1,
            'ocean_export_id' => $oceanShipment,
            'container_no' => 'CSQU3054383',
            'container_type_id' => $cntr40HC?->id ?? 1,
            'seal_no' => 'SL-88391',
            'pkg_qty' => 500,
            'weight_kg' => 18500.00,
            'measure_cbm' => 55.40,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Tenant 1 Air Export Shipment
        // Valid IATA Mod-7 MAWB 176-12345675 (1234567 % 7 = 5)
        $airShipment = DB::table('air_exports')->insertGetId([
            'company_id' => 1,
            'file_no' => 'AE-260001',
            'mawb_no' => '176-12345675',
            'issuing_carrier' => 'Emirates SkyCargo',
            'dep_port_id' => $airportJFK->id,
            'dst_port_id' => $airportPVG->id,
            'etd' => '2026-03-10',
            'eta' => '2026-03-12',
            'flight_no' => 'EK921',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Tenant 2 Ocean Shipment
        $tenant2Ocean = DB::table('ocean_exports')->insertGetId([
            'company_id' => 2,
            'file_no' => 'OE-260002',
            'mbl_no' => 'CMAU987654321',
            'carrier_id' => $tpCMACGM->id,
            'pol_id' => $portSHA->id,
            'pod_id' => $portNYC->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ─────────────────────────────────────────────────────────────
        // 9. INVOICES & REVENUE (Exact Ground-Truth Round Numbers)
        // ─────────────────────────────────────────────────────────────
        // INV-001: $10,000 USD Ocean Freight (Acme Global)
        // Settled $5,000 via PAY-001 -> Open AR = $5,000 USD
        $inv1 = Invoice::create([
            'company_id' => 1,
            'invoice_no' => 'INV-2026-001',
            'document_type' => 'INV',
            'type' => 'AR',
            'invoice_date' => '2026-03-01',
            'due_date' => '2026-03-31',
            'bill_to_id' => $tpAcme->id,
            'invoiceable_type' => 'App\Models\OceanExport',
            'invoiceable_id' => $oceanShipment,
            'currency_id' => $usd->id,
            'exchange_rate' => 1.000000,
            'subtotal' => 10000.00,
            'tax_total' => 0.00,
            'total_amount' => 10000.00,
            'total_amount_usd' => 10000.00,
            'paid_amount' => 5000.00,
            'balance_amount' => 5000.00,
            'status' => 'PARTIAL',
            'verification_status' => 'Verified',
            'mbl_no' => 'MAEU123456789',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $chg1 = Charge::create([
            'company_id' => 1,
            'invoice_id' => $inv1->id,
            'chargeable_type' => 'App\Models\OceanExport',
            'chargeable_id' => $oceanShipment,
            'type' => 'AR',
            'charge_code' => 'OFT',
            'charge_name' => 'Ocean Freight',
            'bill_to_id' => $tpAcme->id,
            'pc' => 'COLLECT',
            'qty' => 1.000,
            'unit' => 'CONTAINER',
            'currency_id' => $usd->id,
            'rate' => 10000.00,
            'amount' => 10000.00,
            'tax_percent' => 0.00,
            'tax_amount' => 0.00,
            'total_amount' => 10000.00,
            'is_invoiced' => 1,
            'invoice_no' => 'INV-2026-001',
            'invoice_date' => '2026-03-01',
            'mbl_no' => 'MAEU123456789',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        InvoiceLine::create([
            'invoice_id' => $inv1->id,
            'charge_id' => $chg1->id,
            'description' => 'Ocean Freight',
            'qty' => 1.00,
            'rate' => 10000.00,
            'amount' => 10000.00,
            'charge_code' => 'OFT',
            'type' => 'AR',
        ]);

        // INV-002: ₨278,500 PKR ($1,000 USD at 278.50) Ocean Freight (Indus Valley)
        // Fully settled via PAY-002 -> Balance = 0.00
        $inv2 = Invoice::create([
            'company_id' => 1,
            'invoice_no' => 'INV-2026-002',
            'document_type' => 'INV',
            'type' => 'AR',
            'invoice_date' => '2026-03-05',
            'due_date' => '2026-04-05',
            'bill_to_id' => $tpIndus->id,
            'invoiceable_type' => 'App\Models\OceanExport',
            'invoiceable_id' => $oceanShipment,
            'currency_id' => $pkr->id,
            'exchange_rate' => 278.500000,
            'subtotal' => 278500.00,
            'tax_total' => 0.00,
            'total_amount' => 278500.00,
            'total_amount_usd' => 1000.00,
            'paid_amount' => 278500.00,
            'balance_amount' => 0.00,
            'status' => 'PAID',
            'verification_status' => 'Verified',
            'mbl_no' => 'MAEU123456789',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $chg2 = Charge::create([
            'company_id' => 1,
            'invoice_id' => $inv2->id,
            'chargeable_type' => 'App\Models\OceanExport',
            'chargeable_id' => $oceanShipment,
            'type' => 'AR',
            'charge_code' => 'OFT',
            'charge_name' => 'Ocean Freight (PKR)',
            'bill_to_id' => $tpIndus->id,
            'pc' => 'COLLECT',
            'qty' => 1.000,
            'unit' => 'SHIPMENT',
            'currency_id' => $pkr->id,
            'rate' => 278500.00,
            'amount' => 278500.00,
            'tax_percent' => 0.00,
            'tax_amount' => 0.00,
            'total_amount' => 278500.00,
            'is_invoiced' => 1,
            'invoice_no' => 'INV-2026-002',
            'invoice_date' => '2026-03-05',
            'mbl_no' => 'MAEU123456789',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        InvoiceLine::create([
            'invoice_id' => $inv2->id,
            'charge_id' => $chg2->id,
            'description' => 'Ocean Freight (PKR)',
            'qty' => 1.00,
            'rate' => 278500.00,
            'amount' => 278500.00,
            'charge_code' => 'OFT',
            'type' => 'AR',
        ]);

        // INV-003: €925.90 EUR ($1,000 USD at 0.925900) Air Freight (EuroLink)
        // Fully settled via PAY-003 (€1,111.08 = $1,200 USD: €925.90 settled + €185.18 ($200 USD) Advance)
        $inv3 = Invoice::create([
            'company_id' => 1,
            'invoice_no' => 'INV-2026-003',
            'document_type' => 'INV',
            'type' => 'AR',
            'invoice_date' => '2026-03-10',
            'due_date' => '2026-04-10',
            'bill_to_id' => $tpEuroLink->id,
            'invoiceable_type' => 'App\Models\AirExport',
            'invoiceable_id' => $airShipment,
            'currency_id' => $eur->id,
            'exchange_rate' => 0.925900,
            'subtotal' => 925.90,
            'tax_total' => 0.00,
            'total_amount' => 925.90,
            'total_amount_usd' => 1000.00,
            'paid_amount' => 925.90,
            'balance_amount' => 0.00,
            'status' => 'PAID',
            'verification_status' => 'Verified',
            'mbl_no' => '176-12345675',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $chg3 = Charge::create([
            'company_id' => 1,
            'invoice_id' => $inv3->id,
            'chargeable_type' => 'App\Models\AirExport',
            'chargeable_id' => $airShipment,
            'type' => 'AR',
            'charge_code' => 'AFT',
            'charge_name' => 'Air Freight (EUR)',
            'bill_to_id' => $tpEuroLink->id,
            'pc' => 'PREPAID',
            'qty' => 1.000,
            'unit' => 'SHIPMENT',
            'currency_id' => $eur->id,
            'rate' => 925.90,
            'amount' => 925.90,
            'tax_percent' => 0.00,
            'tax_amount' => 0.00,
            'total_amount' => 925.90,
            'is_invoiced' => 1,
            'invoice_no' => 'INV-2026-003',
            'invoice_date' => '2026-03-10',
            'mbl_no' => '176-12345675',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        InvoiceLine::create([
            'invoice_id' => $inv3->id,
            'charge_id' => $chg3->id,
            'description' => 'Air Freight (EUR)',
            'qty' => 1.00,
            'rate' => 925.90,
            'amount' => 925.90,
            'charge_code' => 'AFT',
            'type' => 'AR',
        ]);

        // Tenant 2 Invoice: $5,000 USD (Apex Retail Solutions)
        $inv4 = Invoice::create([
            'company_id' => 2,
            'invoice_no' => 'INV-2026-T2-001',
            'document_type' => 'INV',
            'type' => 'AR',
            'invoice_date' => '2026-03-15',
            'due_date' => '2026-04-15',
            'bill_to_id' => $tpApexCust->id,
            'invoiceable_type' => 'App\Models\OceanExport',
            'invoiceable_id' => $tenant2Ocean,
            'currency_id' => $usd->id,
            'exchange_rate' => 1.000000,
            'subtotal' => 5000.00,
            'tax_total' => 0.00,
            'total_amount' => 5000.00,
            'total_amount_usd' => 5000.00,
            'paid_amount' => 0.00,
            'balance_amount' => 5000.00,
            'status' => 'POSTED',
            'verification_status' => 'Verified',
            'mbl_no' => 'CMAU987654321',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $chg4 = Charge::create([
            'company_id' => 2,
            'invoice_id' => $inv4->id,
            'chargeable_type' => 'App\Models\OceanExport',
            'chargeable_id' => $tenant2Ocean,
            'type' => 'AR',
            'charge_code' => 'OFT',
            'charge_name' => 'Ocean Freight',
            'bill_to_id' => $tpApexCust->id,
            'pc' => 'COLLECT',
            'qty' => 1.000,
            'unit' => 'CONTAINER',
            'currency_id' => $usd->id,
            'rate' => 5000.00,
            'amount' => 5000.00,
            'tax_percent' => 0.00,
            'tax_amount' => 0.00,
            'total_amount' => 5000.00,
            'is_invoiced' => 1,
            'invoice_no' => 'INV-2026-T2-001',
            'invoice_date' => '2026-03-15',
            'mbl_no' => 'CMAU987654321',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        InvoiceLine::create([
            'invoice_id' => $inv4->id,
            'charge_id' => $chg4->id,
            'description' => 'Ocean Freight',
            'qty' => 1.00,
            'rate' => 5000.00,
            'amount' => 5000.00,
            'charge_code' => 'OFT',
            'type' => 'AR',
        ]);

        // ─────────────────────────────────────────────────────────────
        // 10. PAYMENTS (Receipts & Settlements)
        // ─────────────────────────────────────────────────────────────
        // PAY-001: $5,000 USD from Acme Global to BankChaseUSD -> Applied to INV-001
        AccountingPayment::create([
            'company_id' => 1,
            'payment_no' => 'PAY-2026-001',
            'payment_date' => '2026-03-15',
            'type' => 'RECEIVED',
            'bank_id' => $bankChaseUSD,
            'bank_name' => 'JPMorgan Chase (USD Operating)',
            'trade_partner_id' => $tpAcme->id,
            'currency_id' => $usd->id,
            'exchange_rate' => 1.000000,
            'amount' => 5000.00,
            'amount_usd' => 5000.00,
            'invoice_id' => $inv1->id,
            'payment_method' => 'WIRE_TRANSFER',
            'reference_no' => 'WIRE-ACME-001',
            'remark' => 'Partial payment for INV-2026-001',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // PAY-002: ₨278,500 PKR ($1,000 USD) from Indus Valley to BankHBLPKR -> Applied to INV-002
        AccountingPayment::create([
            'company_id' => 1,
            'payment_no' => 'PAY-2026-002',
            'payment_date' => '2026-03-20',
            'type' => 'RECEIVED',
            'bank_id' => $bankHBLPKR,
            'bank_name' => 'Habib Bank Ltd (PKR Operating)',
            'trade_partner_id' => $tpIndus->id,
            'currency_id' => $pkr->id,
            'exchange_rate' => 278.500000,
            'amount' => 278500.00,
            'amount_usd' => 1000.00,
            'invoice_id' => $inv2->id,
            'payment_method' => 'BANK_TRANSFER',
            'reference_no' => 'FT-HBL-9921',
            'remark' => 'Full settlement for INV-2026-002',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // PAY-003: €1,111.08 EUR ($1,200 USD) from EuroLink to BankChaseUSD -> Applied to INV-003 (€925.90 = $1,000 USD + €185.18 = $200 USD Advance)
        AccountingPayment::create([
            'company_id' => 1,
            'payment_no' => 'PAY-2026-003',
            'payment_date' => '2026-03-25',
            'type' => 'RECEIVED',
            'bank_id' => $bankChaseUSD,
            'bank_name' => 'JPMorgan Chase (USD Operating)',
            'trade_partner_id' => $tpEuroLink->id,
            'currency_id' => $eur->id,
            'exchange_rate' => 0.925900,
            'amount' => 1111.08,
            'amount_usd' => 1200.00,
            'invoice_id' => $inv3->id,
            'payment_method' => 'SEPA_TRANSFER',
            'reference_no' => 'SEPA-EUR-771',
            'remark' => 'Settlement for INV-2026-003 plus EUR 185.18 advance',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
