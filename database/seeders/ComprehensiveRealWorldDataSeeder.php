<?php

namespace Database\Seeders;

use App\Models\AccountingJournal;
use App\Models\AccountingPayment;
use App\Models\AirExport;
use App\Models\AirExportHbl;
use App\Models\AirImport;
use App\Models\AirImportHbl;
use App\Models\Charge;
use App\Models\Company;
use App\Models\ContainerType;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Incoterm;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JournalEntryLine;
use App\Models\OceanExport;
use App\Models\OceanExportContainer;
use App\Models\OceanExportHbl;
use App\Models\OceanImport;
use App\Models\OceanImportContainer;
use App\Models\OceanImportHbl;
use App\Models\Office;
use App\Models\PackageUnit;
use App\Models\Port;
use App\Models\ServiceTerm;
use App\Models\TradePartner;
use App\Models\TruckShipment;
use App\Models\User;
use App\Models\Vessel;
use App\Services\AccountingAccountMap;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ComprehensiveRealWorldDataSeeder extends Seeder
{
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        $tables = [
            'charges', 'invoice_lines', 'invoices', 'payments', 'journal_entry_lines', 'journal_entries',
            'ocean_exports', 'ocean_export_hbls', 'ocean_export_containers', 'ocean_export_container_hbl',
            'ocean_imports', 'ocean_import_hbls', 'ocean_import_containers', 'container_hbl',
            'air_exports', 'air_export_hbls', 'air_imports', 'air_import_hbls', 'truck_shipments',
            'trade_partners', 'trade_partner_contacts', 'banks', 'gl_accounts', 'currency_rates',
            'currencies', 'ports', 'vessels', 'offices', 'countries', 'container_types', 'package_units',
            'incoterms', 'service_terms', 'billing_codes', 'users', 'companies', 'company_modules', 'document_sequences'
        ];

        foreach ($tables as $t) {
            if (DB::getSchemaBuilder()->hasTable($t)) {
                DB::table($t)->truncate();
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $now = Carbon::parse('2026-03-25 10:00:00');

        // ─────────────────────────────────────────────────────────────
        // 1. TENANTS (COMPANIES)
        // ─────────────────────────────────────────────────────────────
        $tenant1 = Company::create([
            'id' => 1,
            'name' => 'Pacific Rim Logistics Corp (PRLC)',
            'code' => 'PRLC',
            'subdomain' => 'prlc',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $tenant2 = Company::create([
            'id' => 2,
            'name' => 'Trans-Atlantic Freight Ltd',
            'code' => 'TAFL',
            'subdomain' => 'tafl',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Provision modules for both tenants
        $allModules = array_keys(config('modules', []));
        foreach ([$tenant1->id, $tenant2->id] as $cId) {
            foreach ($allModules as $mod) {
                DB::table('company_modules')->updateOrInsert(
                    ['company_id' => $cId, 'module_key' => $mod],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }

        // ─────────────────────────────────────────────────────────────
        // 2. USERS
        // ─────────────────────────────────────────────────────────────
        $adminUser = User::create([
            'company_id' => 1,
            'user_id' => 'USR001',
            'name' => 'John Bradley (Managing Director)',
            'first_name' => 'John',
            'last_name' => 'Bradley',
            'email' => 'admin@gmail.com',
            'password' => Hash::make('password'),
            'role' => 'Admin',
            'status' => 'Enable',
            'office_code' => 'LAX',
            'office_name' => 'Los Angeles HQ',
            'email_verified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        User::create([
            'company_id' => null,
            'user_id' => 'SA001',
            'name' => 'Super Administrator',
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

        $opUser = User::create([
            'company_id' => 1,
            'user_id' => 'OP001',
            'name' => 'Marcus Vance (Senior Freight Operator)',
            'first_name' => 'Marcus',
            'last_name' => 'Vance',
            'email' => 'operator@fms.com',
            'password' => Hash::make('password'),
            'role' => 'Operator',
            'status' => 'Enable',
            'office_code' => 'LAX',
            'office_name' => 'Los Angeles HQ',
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
            ['id' => 4, 'code' => 'DEU', 'name' => 'Germany', 'iso_alpha2' => 'DE'],
            ['id' => 5, 'code' => 'GBR', 'name' => 'United Kingdom', 'iso_alpha2' => 'GB'],
            ['id' => 6, 'code' => 'PAK', 'name' => 'Pakistan', 'iso_alpha2' => 'PK'],
            ['id' => 7, 'code' => 'ARE', 'name' => 'United Arab Emirates', 'iso_alpha2' => 'AE'],
            ['id' => 8, 'code' => 'JPN', 'name' => 'Japan', 'iso_alpha2' => 'JP'],
        ]);

        $usd = Currency::create(['id' => 1, 'code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.000000]);
        $eur = Currency::create(['id' => 2, 'code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'exchange_rate' => 0.925900]);
        $gbp = Currency::create(['id' => 3, 'code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'exchange_rate' => 0.790000]);
        $pkr = Currency::create(['id' => 4, 'code' => 'PKR', 'name' => 'Pakistani Rupee', 'symbol' => '₨', 'exchange_rate' => 278.500000]);

        foreach ([1, 2] as $cId) {
            DB::table('currency_rates')->insert([
                ['company_id' => $cId, 'from_currency' => 'USD', 'to_currency' => 'USD', 'as_of_date' => '2026-01-01', 'rate_internal' => 1.000000, 'rate_external' => 1.000000, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'from_currency' => 'EUR', 'to_currency' => 'USD', 'as_of_date' => '2026-01-01', 'rate_internal' => 0.925900, 'rate_external' => 0.925900, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'from_currency' => 'GBP', 'to_currency' => 'USD', 'as_of_date' => '2026-01-01', 'rate_internal' => 0.790000, 'rate_external' => 0.790000, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'from_currency' => 'PKR', 'to_currency' => 'USD', 'as_of_date' => '2026-01-01', 'rate_internal' => 278.500000, 'rate_external' => 278.500000, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        $officeLAX = Office::create(['company_id' => 1, 'code' => 'LAX', 'name' => 'Los Angeles HQ', 'address' => '300 World Way, Suite 400, Los Angeles, CA 90045']);
        $officeNYC = Office::create(['company_id' => 1, 'code' => 'NYC', 'name' => 'New York Station', 'address' => 'One World Trade Center, Floor 62, New York, NY 10007']);
        Office::create(['company_id' => 2, 'code' => 'LON', 'name' => 'London Branch', 'address' => 'Canary Wharf, London E14 5AB']);

        $portLAX = Port::create(['code' => 'USLAX', 'name' => 'Port of Los Angeles', 'country_id' => 1, 'type' => 'SEA']);
        $portNYC = Port::create(['code' => 'USNYC', 'name' => 'Port of New York / New Jersey', 'country_id' => 1, 'type' => 'SEA']);
        $portSHA = Port::create(['code' => 'CNSHA', 'name' => 'Port of Shanghai', 'country_id' => 2, 'type' => 'SEA']);
        $portRTM = Port::create(['code' => 'NLRTM', 'name' => 'Port of Rotterdam', 'country_id' => 3, 'type' => 'SEA']);
        $portHAM = Port::create(['code' => 'DEHAM', 'name' => 'Port of Hamburg', 'country_id' => 4, 'type' => 'SEA']);

        $airportJFK = Port::create(['code' => 'USJFK', 'name' => 'John F. Kennedy Intl Airport', 'country_id' => 1, 'type' => 'AIR']);
        $airportLAX = Port::create(['code' => 'KLAX', 'name' => 'Los Angeles Intl Airport', 'country_id' => 1, 'type' => 'AIR']);
        $airportPVG = Port::create(['code' => 'CNPVG', 'name' => 'Shanghai Pudong Intl Airport', 'country_id' => 2, 'type' => 'AIR']);
        $airportFRA = Port::create(['code' => 'EDDF', 'name' => 'Frankfurt Main Airport', 'country_id' => 4, 'type' => 'AIR']);

        $vesselMaersk = Vessel::create(['name' => 'MAERSK MC-KINNEY MOLLER', 'imo_no' => '9619907']);
        $vesselCosco  = Vessel::create(['name' => 'COSCO SHIPPING GEMINI', 'imo_no' => '9783526']);

        ContainerType::insert([
            ['code' => '20GP', 'name' => '20ft General Purpose'],
            ['code' => '40GP', 'name' => '40ft General Purpose'],
            ['code' => '40HC', 'name' => '40ft High Cube'],
            ['code' => '45HC', 'name' => '45ft High Cube'],
            ['code' => '40RF', 'name' => '40ft Reefer'],
        ]);

        PackageUnit::insert([
            ['code' => 'CTN', 'name' => 'Cartons'],
            ['code' => 'PLT', 'name' => 'Pallets'],
            ['code' => 'PCS', 'name' => 'Pieces'],
            ['code' => 'DRM', 'name' => 'Drums'],
        ]);

        Incoterm::insert([
            ['code' => 'FOB', 'name' => 'Free On Board'],
            ['code' => 'CIF', 'name' => 'Cost Insurance Freight'],
            ['code' => 'EXW', 'name' => 'Ex Works'],
            ['code' => 'DDP', 'name' => 'Delivered Duty Paid'],
            ['code' => 'CFR', 'name' => 'Cost and Freight'],
            ['code' => 'FCA', 'name' => 'Free Carrier'],
        ]);

        ServiceTerm::insert([
            ['code' => 'CY/CY', 'name' => 'Container Yard to Container Yard'],
            ['code' => 'CFS/CFS', 'name' => 'Container Freight Station to Container Freight Station'],
            ['code' => 'DOOR/CY', 'name' => 'Door to Container Yard'],
            ['code' => 'DOOR/DOOR', 'name' => 'Door to Door'],
        ]);

        // ─────────────────────────────────────────────────────────────
        // 4. CHART OF ACCOUNTS (Official 46 Standard GL Accounts)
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
                ['company_id' => $cId, 'code' => 'OFT', 'name_eng' => 'Ocean Freight', 'revenue' => '40101', 'cost' => '50101', 'ar' => 1, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'code' => 'AFT', 'name_eng' => 'Air Freight', 'revenue' => '40102', 'cost' => '50102', 'ar' => 1, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'code' => 'TRK', 'name_eng' => 'Trucking Drayage', 'revenue' => '40103', 'cost' => '50103', 'ar' => 1, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'code' => 'THC', 'name_eng' => 'Terminal Handling Charge', 'revenue' => '40106', 'cost' => '50105', 'ar' => 1, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'code' => 'DOC', 'name_eng' => 'Documentation Fee', 'revenue' => '40107', 'cost' => '50116', 'ar' => 1, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'code' => 'FSC', 'name_eng' => 'Fuel Surcharge', 'revenue' => '40104', 'cost' => '50104', 'ar' => 1, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'code' => 'DET', 'name_eng' => 'Demurrage & Detention', 'revenue' => '40109', 'cost' => '50107', 'ar' => 1, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'code' => 'CUST', 'name_eng' => 'Customs Clearance', 'revenue' => '40111', 'cost' => '50108', 'ar' => 1, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'code' => 'RENT', 'name_eng' => 'Facility Lease', 'revenue' => '40110', 'cost' => '60101', 'ar' => 0, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'code' => 'UTIL', 'name_eng' => 'Utilities & Power', 'revenue' => '40110', 'cost' => '60102', 'ar' => 0, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['company_id' => $cId, 'code' => 'INSR', 'name_eng' => 'Cargo Insurance', 'revenue' => '40108', 'cost' => '60106', 'ar' => 1, 'ap' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        // ─────────────────────────────────────────────────────────────
        // 6. BANK ACCOUNTS
        // ─────────────────────────────────────────────────────────────
        $bankChaseUSD = DB::table('banks')->insertGetId([
            'company_id' => 1,
            'bank_name' => 'JPMorgan Chase (USD Operating #8812)',
            'gl_no' => '10202',
            'initial_amount' => 0.00,
            'currency' => 'USD',
            'revenue_default' => 1,
            'cost_default' => 1,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $bankBofAUSD = DB::table('banks')->insertGetId([
            'company_id' => 1,
            'bank_name' => 'Bank of America (USD Payroll #4490)',
            'gl_no' => '10202',
            'initial_amount' => 0.00,
            'currency' => 'USD',
            'revenue_default' => 0,
            'cost_default' => 0,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ─────────────────────────────────────────────────────────────
        // 7. TRADE PARTNERS
        // ─────────────────────────────────────────────────────────────
        $tpApple = TradePartner::create([
            'company_id' => 1, 'code' => 'APPL01', 'name' => 'Apple Global Supply Inc.',
            'type' => 'CLIENT', 'country_id' => 1, 'status' => 'BUSINESS', 'credit_limit' => 250000.00,
            'billing_address' => 'One Apple Park Way, Cupertino, CA 95014', 'phone' => '+1-408-996-1010'
        ]);

        $tpTarget = TradePartner::create([
            'company_id' => 1, 'code' => 'TGT001', 'name' => 'Target Corporation Logistics',
            'type' => 'CLIENT', 'country_id' => 1, 'status' => 'BUSINESS', 'credit_limit' => 150000.00,
            'billing_address' => '1000 Nicollet Mall, Minneapolis, MN 55403', 'phone' => '+1-612-304-6073'
        ]);

        $tpBestBuy = TradePartner::create([
            'company_id' => 1, 'code' => 'BBY001', 'name' => 'Best Buy Retail Systems',
            'type' => 'CLIENT', 'country_id' => 1, 'status' => 'BUSINESS', 'credit_limit' => 100000.00,
            'billing_address' => '7601 Penn Ave S, Richfield, MN 55423', 'phone' => '+1-888-237-8289'
        ]);

        $tpIndus = TradePartner::create([
            'company_id' => 1, 'code' => 'INDUS01', 'name' => 'Indus Valley Trading Ltd',
            'type' => 'CLIENT', 'country_id' => 6, 'status' => 'BUSINESS', 'credit_limit' => 50000.00,
            'billing_address' => 'Plot 45, Sector 15, Korangi Industrial Area, Karachi', 'phone' => '+92-21-35061122'
        ]);

        $tpEuroLink = TradePartner::create([
            'company_id' => 1, 'code' => 'EURL01', 'name' => 'EuroLink Forwarding BV',
            'type' => 'AGENT', 'country_id' => 3, 'status' => 'BUSINESS', 'credit_limit' => 80000.00,
            'billing_address' => 'Waalhaven Z.z. 19, 3089 JH Rotterdam, Netherlands', 'phone' => '+31-10-429-1122'
        ]);

        $tpMaersk = TradePartner::create([
            'company_id' => 1, 'code' => 'MAEU01', 'name' => 'Maersk Line A/S',
            'type' => 'CARRIER', 'country_id' => 1, 'status' => 'BUSINESS',
            'billing_address' => 'Esplanaden 50, 1098 Copenhagen, Denmark'
        ]);

        $tpCosco = TradePartner::create([
            'company_id' => 1, 'code' => 'COSU01', 'name' => 'COSCO Shipping Lines (North America)',
            'type' => 'CARRIER', 'country_id' => 1, 'status' => 'BUSINESS',
            'billing_address' => '100 Lighting Way, Secaucus, NJ 07094'
        ]);

        $tpLufthansa = TradePartner::create([
            'company_id' => 1, 'code' => 'LH0001', 'name' => 'Lufthansa Cargo AG',
            'type' => 'CARRIER', 'country_id' => 4, 'status' => 'BUSINESS',
            'billing_address' => 'Frankfurt Airport, Gate 21, 60546 Frankfurt, Germany'
        ]);

        $tpDependable = TradePartner::create([
            'company_id' => 1, 'code' => 'DDL001', 'name' => 'Dependable Drayage & Intermodal LLC',
            'type' => 'TRUCKER', 'country_id' => 1, 'status' => 'BUSINESS',
            'billing_address' => '2555 E Olympic Blvd, Los Angeles, CA 90023'
        ]);

        $tpProLogis = TradePartner::create([
            'company_id' => 1, 'code' => 'PRLG01', 'name' => 'ProLogis Industrial Real Estate',
            'type' => 'VENDOR', 'country_id' => 1, 'status' => 'BUSINESS',
            'billing_address' => 'Pier 1, Bay 1, San Francisco, CA 94111'
        ]);

        $tpSoCalEdison = TradePartner::create([
            'company_id' => 1, 'code' => 'SCE001', 'name' => 'Southern California Edison',
            'type' => 'VENDOR', 'country_id' => 1, 'status' => 'BUSINESS',
            'billing_address' => 'PO Box 600, Rosemead, CA 91770'
        ]);

        $tpTravelers = TradePartner::create([
            'company_id' => 1, 'code' => 'TRAV01', 'name' => 'Travelers Property Casualty of America',
            'type' => 'VENDOR', 'country_id' => 1, 'status' => 'BUSINESS',
            'billing_address' => 'One Tower Square, Hartford, CT 06183'
        ]);

        // ─────────────────────────────────────────────────────────────
        // 8. SHIPMENTS ACROSS 5 MODES
        // ─────────────────────────────────────────────────────────────
        $cntr40HC = ContainerType::where('code', '40HC')->first();

        // 8.1 Ocean Export: FCL 1x40HC (Apple Global -> Shanghai Sino-Tech)
        $oceanExport = OceanExport::create([
            'company_id' => 1,
            'file_no' => 'OE-260001',
            'mbl_no' => 'MAEU987654321',
            'carrier_id' => $tpMaersk->id,
            'vessel_id' => $vesselMaersk->id,
            'voyage' => '2601E',
            'pol_id' => $portLAX->id,
            'pod_id' => $portSHA->id,
            'post_date' => '2026-03-01',
            'etd' => '2026-03-03',
            'eta' => '2026-03-18',
            'ship_mode' => 'FCL',
            'freight_term' => 'Prepaid',
            'cargo_type' => 'GENERAL CARGO',
            'office_id' => $officeLAX->id,
            'dm_sales_person_id' => $adminUser->id,
            'op_id' => $opUser->id,
            'dm_customer_id' => $tpApple->id,
            'dm_shipper_id' => $tpApple->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        OceanExportContainer::create([
            'company_id' => 1,
            'ocean_export_id' => $oceanExport->id,
            'container_no' => 'CSQU3054383',
            'container_type_id' => $cntr40HC?->id ?? 3,
            'seal_no' => 'ML-90812',
            'pkg_qty' => 550,
            'weight_kg' => 18500.00,
            'measure_cbm' => 55.40,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        OceanExportHbl::create([
            'company_id' => 1,
            'ocean_export_id' => $oceanExport->id,
            'hbl_no' => 'HOE-260001',
            'shipper_id' => $tpApple->id,
            'consignee_id' => $tpEuroLink->id,
            'pol_id' => $portLAX->id,
            'pod_id' => $portSHA->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 8.2 Ocean Import: FCL 1x40HC (Target Corporation from Shanghai)
        $oceanImport = OceanImport::create([
            'company_id' => 1,
            'file_no' => 'OI-260001',
            'mbl_no' => 'COSU887766554',
            'carrier_id' => $tpCosco->id,
            'vessel_id' => $vesselCosco->id,
            'voyage' => '2602W',
            'pol_id' => $portSHA->id,
            'pod_id' => $portLAX->id,
            'post_date' => '2026-03-05',
            'etd' => '2026-02-15',
            'eta' => '2026-03-05',
            'ship_mode' => 'FCL',
            'freight_term' => 'Collect',
            'office_id' => $officeLAX->id,
            'dm_sales_person_id' => $adminUser->id,
            'op_id' => $opUser->id,
            'dm_customer_id' => $tpTarget->id,
            'dm_consignee_id' => $tpTarget->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        OceanImportContainer::create([
            'company_id' => 1,
            'ocean_import_id' => $oceanImport->id,
            'container_no' => 'MSCU9876543',
            'container_type_id' => $cntr40HC?->id ?? 3,
            'seal_no' => 'TSD99182',
            'lfd' => '2026-03-10',
            'gate_out_date' => '2026-03-13',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        OceanImportHbl::create([
            'company_id' => 1,
            'ocean_import_id' => $oceanImport->id,
            'hbl_no' => 'HOI-260001',
            'consignee_id' => $tpTarget->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 8.3 Air Export: 1,250 KG to Frankfurt Main (Indus Valley)
        $airExport = AirExport::create([
            'company_id' => 1,
            'file_no' => 'AE-260001',
            'mawb_no' => '176-76543210',
            'issuing_carrier' => 'Lufthansa Cargo',
            'carrier_id' => $tpLufthansa->id,
            'dep_port_id' => $airportJFK->id,
            'dst_port_id' => $airportFRA->id,
            'post_date' => '2026-03-10',
            'etd' => '2026-03-11',
            'eta' => '2026-03-12',
            'flight_no' => 'LH8221',
            'gross_weight' => 1250.00,
            'chargeable_weight' => 1417.00,
            'office_id' => $officeNYC->id,
            'dm_sales_person_id' => $opUser->id,
            'op_id' => $opUser->id,
            'dm_customer_id' => $tpIndus->id,
            'shipper_id' => $tpIndus->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        AirExportHbl::create([
            'company_id' => 1,
            'air_export_id' => $airExport->id,
            'hawb_no' => 'HAE-260001',
            'shipper_id' => $tpIndus->id,
            'consignee_id' => $tpEuroLink->id,
            'gross_weight' => 1250.00,
            'chargeable_weight' => 1417.00,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 8.4 Air Import: 600 KG from Frankfurt Main (Best Buy)
        $airImport = AirImport::create([
            'company_id' => 1,
            'file_no' => 'AI-260001',
            'mawb_no' => '020-12345675',
            'carrier_id' => $tpLufthansa->id,
            'dep_port_id' => $airportFRA->id,
            'dst_port_id' => $airportJFK->id,
            'post_date' => '2026-03-12',
            'etd' => '2026-03-12',
            'eta' => '2026-03-13',
            'flight_no' => 'LH400',
            'office_id' => $officeNYC->id,
            'dm_sales_person_id' => $opUser->id,
            'op_id' => $opUser->id,
            'dm_customer_id' => $tpBestBuy->id,
            'consignee_id' => $tpBestBuy->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        AirImportHbl::create([
            'company_id' => 1,
            'air_import_id' => $airImport->id,
            'hawb_no' => 'HAI-260001',
            'consignee_id' => $tpBestBuy->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 8.5 Truck Shipment: Port of LA to Ontario Inland Empire (Target Corporation)
        $truckShipment = TruckShipment::create([
            'company_id' => 1,
            'file_no' => 'TRK-260001',
            'mbl_no' => 'COSU887766554',
            'hbl_no' => 'HOI-260001',
            'post_date' => '2026-03-14',
            'office_id' => $officeLAX->id,
            'sales_id' => $adminUser->id,
            'op_id' => $opUser->id,
            'customer_id' => $tpTarget->id,
            'trucker_id' => $tpDependable->id,
            'pol_id' => $portLAX->id,
            'pod_id' => $portLAX->id,
            'etd' => '2026-03-14',
            'eta' => '2026-03-14',
            'delivered_date' => '2026-03-14',
            'is_delivered' => 1,
            'detention_hours' => 2.0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ─────────────────────────────────────────────────────────────
        // 9. OPERATIONAL CHARGES (REVENUE & COST)
        // ─────────────────────────────────────────────────────────────
        // 9.1 Ocean Export Charges
        $chgOeAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\OceanExport', 'chargeable_id' => $oceanExport->id,
            'type' => 'AR', 'charge_code' => 'OFT', 'charge_name' => 'Ocean Freight', 'bill_to_id' => $tpApple->id,
            'pc' => 'PREPAID', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 12000.00,
            'amount' => 12000.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 12000.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-001', 'invoice_date' => '2026-03-01', 'mbl_no' => 'MAEU987654321',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgOeThcAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\OceanExport', 'chargeable_id' => $oceanExport->id,
            'type' => 'AR', 'charge_code' => 'THC', 'charge_name' => 'Terminal Handling Charge', 'bill_to_id' => $tpApple->id,
            'pc' => 'PREPAID', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 1800.00,
            'amount' => 1800.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 1800.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-001', 'invoice_date' => '2026-03-01', 'mbl_no' => 'MAEU987654321',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgOeDocAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\OceanExport', 'chargeable_id' => $oceanExport->id,
            'type' => 'AR', 'charge_code' => 'DOC', 'charge_name' => 'Export Documentation', 'bill_to_id' => $tpApple->id,
            'pc' => 'PREPAID', 'qty' => 1.0, 'unit' => 'SHIPMENT', 'currency_id' => $usd->id, 'rate' => 700.00,
            'amount' => 700.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 700.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-001', 'invoice_date' => '2026-03-01', 'mbl_no' => 'MAEU987654321',
            'created_at' => $now, 'updated_at' => $now
        ]);

        $chgOeAp = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\OceanExport', 'chargeable_id' => $oceanExport->id,
            'type' => 'AP', 'charge_code' => 'OFT', 'charge_name' => 'Carrier Ocean Freight', 'vendor_id' => $tpMaersk->id,
            'pc' => 'PREPAID', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 8500.00,
            'amount' => 8500.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 8500.00,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-001', 'invoice_date' => '2026-03-03', 'mbl_no' => 'MAEU987654321',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgOeThcAp = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\OceanExport', 'chargeable_id' => $oceanExport->id,
            'type' => 'AP', 'charge_code' => 'THC', 'charge_name' => 'Carrier Terminal THC', 'vendor_id' => $tpMaersk->id,
            'pc' => 'PREPAID', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 1300.00,
            'amount' => 1300.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 1300.00,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-001', 'invoice_date' => '2026-03-03', 'mbl_no' => 'MAEU987654321',
            'created_at' => $now, 'updated_at' => $now
        ]);

        // 9.2 Ocean Import Charges
        $chgOiAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\OceanImport', 'chargeable_id' => $oceanImport->id,
            'type' => 'AR', 'charge_code' => 'OFT', 'charge_name' => 'Ocean Freight Destination', 'bill_to_id' => $tpTarget->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 6500.00,
            'amount' => 6500.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 6500.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-002', 'invoice_date' => '2026-03-05', 'mbl_no' => 'COSU887766554',
            'created_at' => $now, 'updated_at' => $now
        ]);
        \App\Models\OceanImportCharge::create([
            'company_id' => 1, 'ocean_import_id' => $oceanImport->id,
            'type' => 'AR', 'charge_code' => 'OFT', 'charge_name' => 'Ocean Freight Destination', 'bill_to_id' => $tpTarget->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 6500.00,
            'amount' => 6500.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 6500.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-002', 'invoice_date' => '2026-03-05',
            'created_at' => $now, 'updated_at' => $now
        ]);

        $chgOiThcAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\OceanImport', 'chargeable_id' => $oceanImport->id,
            'type' => 'AR', 'charge_code' => 'THC', 'charge_name' => 'Terminal Handling Destination', 'bill_to_id' => $tpTarget->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 1175.00,
            'amount' => 1175.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 1175.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-002', 'invoice_date' => '2026-03-05', 'mbl_no' => 'COSU887766554',
            'created_at' => $now, 'updated_at' => $now
        ]);
        \App\Models\OceanImportCharge::create([
            'company_id' => 1, 'ocean_import_id' => $oceanImport->id,
            'type' => 'AR', 'charge_code' => 'THC', 'charge_name' => 'Terminal Handling Destination', 'bill_to_id' => $tpTarget->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 1175.00,
            'amount' => 1175.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 1175.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-002', 'invoice_date' => '2026-03-05',
            'created_at' => $now, 'updated_at' => $now
        ]);

        $chgOiDemAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\OceanImport', 'chargeable_id' => $oceanImport->id,
            'type' => 'AR', 'charge_code' => 'DET', 'charge_name' => 'Port Demurrage (3 Days)', 'bill_to_id' => $tpTarget->id,
            'pc' => 'COLLECT', 'qty' => 3.0, 'unit' => 'DAY', 'currency_id' => $usd->id, 'rate' => 175.00,
            'amount' => 525.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 525.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-002', 'invoice_date' => '2026-03-05', 'mbl_no' => 'COSU887766554',
            'created_at' => $now, 'updated_at' => $now
        ]);
        \App\Models\OceanImportCharge::create([
            'company_id' => 1, 'ocean_import_id' => $oceanImport->id,
            'type' => 'AR', 'charge_code' => 'DET', 'charge_name' => 'Port Demurrage (3 Days)', 'bill_to_id' => $tpTarget->id,
            'pc' => 'COLLECT', 'qty' => 3.0, 'unit' => 'DAY', 'currency_id' => $usd->id, 'rate' => 175.00,
            'amount' => 525.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 525.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-002', 'invoice_date' => '2026-03-05',
            'created_at' => $now, 'updated_at' => $now
        ]);

        $chgOiAp = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\OceanImport', 'chargeable_id' => $oceanImport->id,
            'type' => 'AP', 'charge_code' => 'OFT', 'charge_name' => 'Carrier Ocean Freight Collect', 'vendor_id' => $tpCosco->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 4200.00,
            'amount' => 4200.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 4200.00,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-002', 'invoice_date' => '2026-03-06', 'mbl_no' => 'COSU887766554',
            'created_at' => $now, 'updated_at' => $now
        ]);
        \App\Models\OceanImportCharge::create([
            'company_id' => 1, 'ocean_import_id' => $oceanImport->id,
            'type' => 'AP', 'charge_code' => 'OFT', 'charge_name' => 'Carrier Ocean Freight Collect', 'vendor_id' => $tpCosco->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 4200.00,
            'amount' => 4200.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 4200.00,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-002', 'invoice_date' => '2026-03-06',
            'created_at' => $now, 'updated_at' => $now
        ]);

        $chgOiThcAp = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\OceanImport', 'chargeable_id' => $oceanImport->id,
            'type' => 'AP', 'charge_code' => 'THC', 'charge_name' => 'Carrier Terminal Charge', 'vendor_id' => $tpCosco->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 900.00,
            'amount' => 900.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 900.00,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-002', 'invoice_date' => '2026-03-06', 'mbl_no' => 'COSU887766554',
            'created_at' => $now, 'updated_at' => $now
        ]);
        \App\Models\OceanImportCharge::create([
            'company_id' => 1, 'ocean_import_id' => $oceanImport->id,
            'type' => 'AP', 'charge_code' => 'THC', 'charge_name' => 'Carrier Terminal Charge', 'vendor_id' => $tpCosco->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'CONTAINER', 'currency_id' => $usd->id, 'rate' => 900.00,
            'amount' => 900.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 900.00,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-002', 'invoice_date' => '2026-03-06',
            'created_at' => $now, 'updated_at' => $now
        ]);

        // 9.3 Air Export Charges
        $chgAeAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\AirExport', 'chargeable_id' => $airExport->id,
            'type' => 'AR', 'charge_code' => 'AFT', 'charge_name' => 'Air Freight (1,417 KG Chargeable)', 'bill_to_id' => $tpIndus->id,
            'pc' => 'PREPAID', 'qty' => 1417.0, 'unit' => 'KG', 'currency_id' => $usd->id, 'rate' => 4.20,
            'amount' => 5951.40, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 5951.40,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-003', 'invoice_date' => '2026-03-10', 'mbl_no' => '176-76543210',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgAeFscAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\AirExport', 'chargeable_id' => $airExport->id,
            'type' => 'AR', 'charge_code' => 'FSC', 'charge_name' => 'Air Fuel Surcharge (FSC)', 'bill_to_id' => $tpIndus->id,
            'pc' => 'PREPAID', 'qty' => 1417.0, 'unit' => 'KG', 'currency_id' => $usd->id, 'rate' => 0.45,
            'amount' => 637.65, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 637.65,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-003', 'invoice_date' => '2026-03-10', 'mbl_no' => '176-76543210',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgAeDocAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\AirExport', 'chargeable_id' => $airExport->id,
            'type' => 'AR', 'charge_code' => 'DOC', 'charge_name' => 'Air Waybill Documentation', 'bill_to_id' => $tpIndus->id,
            'pc' => 'PREPAID', 'qty' => 1.0, 'unit' => 'SHIPMENT', 'currency_id' => $usd->id, 'rate' => 260.95,
            'amount' => 260.95, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 260.95,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-003', 'invoice_date' => '2026-03-10', 'mbl_no' => '176-76543210',
            'created_at' => $now, 'updated_at' => $now
        ]);

        $chgAeAp = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\AirExport', 'chargeable_id' => $airExport->id,
            'type' => 'AP', 'charge_code' => 'AFT', 'charge_name' => 'Airline Net Freight', 'vendor_id' => $tpLufthansa->id,
            'pc' => 'PREPAID', 'qty' => 1417.0, 'unit' => 'KG', 'currency_id' => $usd->id, 'rate' => 2.75,
            'amount' => 3896.75, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 3896.75,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-003', 'invoice_date' => '2026-03-11', 'mbl_no' => '176-76543210',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgAeFscAp = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\AirExport', 'chargeable_id' => $airExport->id,
            'type' => 'AP', 'charge_code' => 'FSC', 'charge_name' => 'Airline Net Fuel Surcharge', 'vendor_id' => $tpLufthansa->id,
            'pc' => 'PREPAID', 'qty' => 1417.0, 'unit' => 'KG', 'currency_id' => $usd->id, 'rate' => 0.35,
            'amount' => 495.95, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 495.95,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-003', 'invoice_date' => '2026-03-11', 'mbl_no' => '176-76543210',
            'created_at' => $now, 'updated_at' => $now
        ]);

        // 9.4 Air Import Charges
        $chgAiAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\AirImport', 'chargeable_id' => $airImport->id,
            'type' => 'AR', 'charge_code' => 'AFT', 'charge_name' => 'Air Freight Inbound (600 KG)', 'bill_to_id' => $tpBestBuy->id,
            'pc' => 'COLLECT', 'qty' => 600.0, 'unit' => 'KG', 'currency_id' => $usd->id, 'rate' => 5.25,
            'amount' => 3150.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 3150.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-004', 'invoice_date' => '2026-03-12', 'mbl_no' => '020-12345675',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgAiThcAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\AirImport', 'chargeable_id' => $airImport->id,
            'type' => 'AR', 'charge_code' => 'THC', 'charge_name' => 'Airport Handling & De-consolidation', 'bill_to_id' => $tpBestBuy->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'SHIPMENT', 'currency_id' => $usd->id, 'rate' => 300.00,
            'amount' => 300.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 300.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-004', 'invoice_date' => '2026-03-12', 'mbl_no' => '020-12345675',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgAiDocAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\AirImport', 'chargeable_id' => $airImport->id,
            'type' => 'AR', 'charge_code' => 'DOC', 'charge_name' => 'Import Customs Documentation', 'bill_to_id' => $tpBestBuy->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'SHIPMENT', 'currency_id' => $usd->id, 'rate' => 150.00,
            'amount' => 150.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 150.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-004', 'invoice_date' => '2026-03-12', 'mbl_no' => '020-12345675',
            'created_at' => $now, 'updated_at' => $now
        ]);

        $chgAiAp = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\AirImport', 'chargeable_id' => $airImport->id,
            'type' => 'AP', 'charge_code' => 'AFT', 'charge_name' => 'Airline Net Freight Inbound', 'vendor_id' => $tpLufthansa->id,
            'pc' => 'COLLECT', 'qty' => 600.0, 'unit' => 'KG', 'currency_id' => $usd->id, 'rate' => 3.35,
            'amount' => 2010.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 2010.00,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-004', 'invoice_date' => '2026-03-13', 'mbl_no' => '020-12345675',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgAiThcAp = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\AirImport', 'chargeable_id' => $airImport->id,
            'type' => 'AP', 'charge_code' => 'THC', 'charge_name' => 'Airport Handling Cost', 'vendor_id' => $tpLufthansa->id,
            'pc' => 'COLLECT', 'qty' => 1.0, 'unit' => 'SHIPMENT', 'currency_id' => $usd->id, 'rate' => 240.00,
            'amount' => 240.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 240.00,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-004', 'invoice_date' => '2026-03-13', 'mbl_no' => '020-12345675',
            'created_at' => $now, 'updated_at' => $now
        ]);

        // 9.5 Truck Drayage Charges
        $chgTrkAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\TruckShipment', 'chargeable_id' => $truckShipment->id,
            'type' => 'AR', 'charge_code' => 'TRK', 'charge_name' => 'Port Harbor Drayage (65 mi)', 'bill_to_id' => $tpTarget->id,
            'pc' => 'PREPAID', 'qty' => 1.0, 'unit' => 'TRIP', 'currency_id' => $usd->id, 'rate' => 950.00,
            'amount' => 950.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 950.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-005', 'invoice_date' => '2026-03-14', 'mbl_no' => 'COSU887766554',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgTrkFscAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\TruckShipment', 'chargeable_id' => $truckShipment->id,
            'type' => 'AR', 'charge_code' => 'FSC', 'charge_name' => 'Diesel Fuel Surcharge (FSC)', 'bill_to_id' => $tpTarget->id,
            'pc' => 'PREPAID', 'qty' => 1.0, 'unit' => 'TRIP', 'currency_id' => $usd->id, 'rate' => 200.00,
            'amount' => 200.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 200.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-005', 'invoice_date' => '2026-03-14', 'mbl_no' => 'COSU887766554',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgTrkDetAr = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\TruckShipment', 'chargeable_id' => $truckShipment->id,
            'type' => 'AR', 'charge_code' => 'DET', 'charge_name' => 'Driver Dock Wait Detention (2 hrs)', 'bill_to_id' => $tpTarget->id,
            'pc' => 'PREPAID', 'qty' => 2.0, 'unit' => 'HOUR', 'currency_id' => $usd->id, 'rate' => 150.00,
            'amount' => 300.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 300.00,
            'is_invoiced' => 1, 'invoice_no' => 'INV-2026-005', 'invoice_date' => '2026-03-14', 'mbl_no' => 'COSU887766554',
            'created_at' => $now, 'updated_at' => $now
        ]);

        $chgTrkAp = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\TruckShipment', 'chargeable_id' => $truckShipment->id,
            'type' => 'AP', 'charge_code' => 'TRK', 'charge_name' => 'Carrier Drayage Rate', 'vendor_id' => $tpDependable->id,
            'pc' => 'PREPAID', 'qty' => 1.0, 'unit' => 'TRIP', 'currency_id' => $usd->id, 'rate' => 750.00,
            'amount' => 750.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 750.00,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-005', 'invoice_date' => '2026-03-15', 'mbl_no' => 'COSU887766554',
            'created_at' => $now, 'updated_at' => $now
        ]);
        $chgTrkDetAp = Charge::create([
            'company_id' => 1, 'chargeable_type' => 'App\Models\TruckShipment', 'chargeable_id' => $truckShipment->id,
            'type' => 'AP', 'charge_code' => 'DET', 'charge_name' => 'Carrier Driver Wait Fee', 'vendor_id' => $tpDependable->id,
            'pc' => 'PREPAID', 'qty' => 2.0, 'unit' => 'HOUR', 'currency_id' => $usd->id, 'rate' => 100.00,
            'amount' => 200.00, 'tax_percent' => 0.0, 'tax_amount' => 0.0, 'total_amount' => 200.00,
            'is_invoiced' => 1, 'invoice_no' => 'BILL-2026-005', 'invoice_date' => '2026-03-15', 'mbl_no' => 'COSU887766554',
            'created_at' => $now, 'updated_at' => $now
        ]);

        // ─────────────────────────────────────────────────────────────
        // 10. INVOICES (AR) & BILLS (AP)
        // ─────────────────────────────────────────────────────────────
        // 10.1 AR Invoices
        // INV-001: $14,500.00 USD (Apple Global) - Full Payment Received -> Balance = 0.00
        $inv1 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'INV-2026-001', 'document_type' => 'INV', 'type' => 'AR',
            'invoice_date' => '2026-03-01', 'due_date' => '2026-03-31', 'bill_to_id' => $tpApple->id,
            'invoiceable_type' => 'App\Models\OceanExport', 'invoiceable_id' => $oceanExport->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 14500.00, 'tax_total' => 0.00, 'total_amount' => 14500.00, 'total_amount_usd' => 14500.00,
            'paid_amount' => 14500.00, 'balance_amount' => 0.00, 'status' => 'PAID', 'verification_status' => 'Verified',
            'mbl_no' => 'MAEU987654321', 'office_id' => $officeLAX->id, 'issued_by' => $adminUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $inv1->id, 'charge_id' => $chgOeAr->id, 'description' => 'Ocean Freight', 'qty' => 1.0, 'rate' => 12000.00, 'amount' => 12000.00, 'charge_code' => 'OFT', 'type' => 'AR']);
        InvoiceLine::create(['invoice_id' => $inv1->id, 'charge_id' => $chgOeThcAr->id, 'description' => 'Terminal Handling Charge', 'qty' => 1.0, 'rate' => 1800.00, 'amount' => 1800.00, 'charge_code' => 'THC', 'type' => 'AR']);
        InvoiceLine::create(['invoice_id' => $inv1->id, 'charge_id' => $chgOeDocAr->id, 'description' => 'Export Documentation', 'qty' => 1.0, 'rate' => 700.00, 'amount' => 700.00, 'charge_code' => 'DOC', 'type' => 'AR']);

        // INV-002: $8,200.00 USD (Target Corporation) - Partial $4,000 Paid -> Open AR = $4,200.00
        $inv2 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'INV-2026-002', 'document_type' => 'INV', 'type' => 'AR',
            'invoice_date' => '2026-03-05', 'due_date' => '2026-04-05', 'bill_to_id' => $tpTarget->id,
            'invoiceable_type' => 'App\Models\OceanImport', 'invoiceable_id' => $oceanImport->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 8200.00, 'tax_total' => 0.00, 'total_amount' => 8200.00, 'total_amount_usd' => 8200.00,
            'paid_amount' => 4000.00, 'balance_amount' => 4200.00, 'status' => 'PARTIAL', 'verification_status' => 'Verified',
            'mbl_no' => 'COSU887766554', 'office_id' => $officeLAX->id, 'issued_by' => $adminUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $inv2->id, 'charge_id' => $chgOiAr->id, 'description' => 'Ocean Freight Destination', 'qty' => 1.0, 'rate' => 6500.00, 'amount' => 6500.00, 'charge_code' => 'OFT', 'type' => 'AR']);
        InvoiceLine::create(['invoice_id' => $inv2->id, 'charge_id' => $chgOiThcAr->id, 'description' => 'Terminal Handling Destination', 'qty' => 1.0, 'rate' => 1175.00, 'amount' => 1175.00, 'charge_code' => 'THC', 'type' => 'AR']);
        InvoiceLine::create(['invoice_id' => $inv2->id, 'charge_id' => $chgOiDemAr->id, 'description' => 'Port Demurrage (3 Days)', 'qty' => 3.0, 'rate' => 175.00, 'amount' => 525.00, 'charge_code' => 'DET', 'type' => 'AR']);

        // INV-003: $6,850.00 USD (Indus Valley Trading) - Unpaid -> Open AR = $6,850.00
        $inv3 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'INV-2026-003', 'document_type' => 'INV', 'type' => 'AR',
            'invoice_date' => '2026-03-10', 'due_date' => '2026-04-10', 'bill_to_id' => $tpIndus->id,
            'invoiceable_type' => 'App\Models\AirExport', 'invoiceable_id' => $airExport->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 6850.00, 'tax_total' => 0.00, 'total_amount' => 6850.00, 'total_amount_usd' => 6850.00,
            'paid_amount' => 0.00, 'balance_amount' => 6850.00, 'status' => 'POSTED', 'verification_status' => 'Verified',
            'mbl_no' => '176-76543210', 'office_id' => $officeNYC->id, 'issued_by' => $opUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $inv3->id, 'charge_id' => $chgAeAr->id, 'description' => 'Air Freight (1,417 KG Chargeable)', 'qty' => 1417.0, 'rate' => 4.20, 'amount' => 5951.40, 'charge_code' => 'AFT', 'type' => 'AR']);
        InvoiceLine::create(['invoice_id' => $inv3->id, 'charge_id' => $chgAeFscAr->id, 'description' => 'Air Fuel Surcharge (FSC)', 'qty' => 1417.0, 'rate' => 0.45, 'amount' => 637.65, 'charge_code' => 'FSC', 'type' => 'AR']);
        InvoiceLine::create(['invoice_id' => $inv3->id, 'charge_id' => $chgAeDocAr->id, 'description' => 'Air Waybill Documentation', 'qty' => 1.0, 'rate' => 260.95, 'amount' => 260.95, 'charge_code' => 'DOC', 'type' => 'AR']);

        // INV-004: $3,600.00 USD (Best Buy Retail Systems) - Full Paid -> Balance = 0.00
        $inv4 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'INV-2026-004', 'document_type' => 'INV', 'type' => 'AR',
            'invoice_date' => '2026-03-12', 'due_date' => '2026-04-12', 'bill_to_id' => $tpBestBuy->id,
            'invoiceable_type' => 'App\Models\AirImport', 'invoiceable_id' => $airImport->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 3600.00, 'tax_total' => 0.00, 'total_amount' => 3600.00, 'total_amount_usd' => 3600.00,
            'paid_amount' => 3600.00, 'balance_amount' => 0.00, 'status' => 'PAID', 'verification_status' => 'Verified',
            'mbl_no' => '020-12345675', 'office_id' => $officeNYC->id, 'issued_by' => $opUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $inv4->id, 'charge_id' => $chgAiAr->id, 'description' => 'Air Freight Inbound (600 KG)', 'qty' => 600.0, 'rate' => 5.25, 'amount' => 3150.00, 'charge_code' => 'AFT', 'type' => 'AR']);
        InvoiceLine::create(['invoice_id' => $inv4->id, 'charge_id' => $chgAiThcAr->id, 'description' => 'Airport Handling & De-consolidation', 'qty' => 1.0, 'rate' => 300.00, 'amount' => 300.00, 'charge_code' => 'THC', 'type' => 'AR']);
        InvoiceLine::create(['invoice_id' => $inv4->id, 'charge_id' => $chgAiDocAr->id, 'description' => 'Import Customs Documentation', 'qty' => 1.0, 'rate' => 150.00, 'amount' => 150.00, 'charge_code' => 'DOC', 'type' => 'AR']);

        // INV-005: $1,450.00 USD (Target Corporation - Truck Drayage) - Unpaid -> Open AR = $1,450.00
        $inv5 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'INV-2026-005', 'document_type' => 'INV', 'type' => 'AR',
            'invoice_date' => '2026-03-14', 'due_date' => '2026-04-14', 'bill_to_id' => $tpTarget->id,
            'invoiceable_type' => 'App\Models\TruckShipment', 'invoiceable_id' => $truckShipment->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 1450.00, 'tax_total' => 0.00, 'total_amount' => 1450.00, 'total_amount_usd' => 1450.00,
            'paid_amount' => 0.00, 'balance_amount' => 1450.00, 'status' => 'POSTED', 'verification_status' => 'Verified',
            'mbl_no' => 'COSU887766554', 'office_id' => $officeLAX->id, 'issued_by' => $adminUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $inv5->id, 'charge_id' => $chgTrkAr->id, 'description' => 'Port Harbor Drayage (65 mi)', 'qty' => 1.0, 'rate' => 950.00, 'amount' => 950.00, 'charge_code' => 'TRK', 'type' => 'AR']);
        InvoiceLine::create(['invoice_id' => $inv5->id, 'charge_id' => $chgTrkFscAr->id, 'description' => 'Diesel Fuel Surcharge (FSC)', 'qty' => 1.0, 'rate' => 200.00, 'amount' => 200.00, 'charge_code' => 'FSC', 'type' => 'AR']);
        InvoiceLine::create(['invoice_id' => $inv5->id, 'charge_id' => $chgTrkDetAr->id, 'description' => 'Driver Dock Wait Detention (2 hrs)', 'qty' => 2.0, 'rate' => 150.00, 'amount' => 300.00, 'charge_code' => 'DET', 'type' => 'AR']);

        // 10.2 AP Vendor Bills
        // BILL-001: $9,800.00 USD (Maersk Line A/S) - Fully Paid -> Balance = 0.00
        $bill1 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'BILL-2026-001', 'document_type' => 'BILL', 'type' => 'AP',
            'invoice_date' => '2026-03-03', 'due_date' => '2026-04-03', 'bill_to_id' => $tpMaersk->id,
            'invoiceable_type' => 'App\Models\OceanExport', 'invoiceable_id' => $oceanExport->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 9800.00, 'tax_total' => 0.00, 'total_amount' => 9800.00, 'total_amount_usd' => 9800.00,
            'paid_amount' => 9800.00, 'balance_amount' => 0.00, 'status' => 'PAID', 'verification_status' => 'Verified',
            'mbl_no' => 'MAEU987654321', 'office_id' => $officeLAX->id, 'issued_by' => $adminUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $bill1->id, 'charge_id' => $chgOeAp->id, 'description' => 'Carrier Ocean Freight', 'qty' => 1.0, 'rate' => 8500.00, 'amount' => 8500.00, 'charge_code' => 'OFT', 'type' => 'AP']);
        InvoiceLine::create(['invoice_id' => $bill1->id, 'charge_id' => $chgOeThcAp->id, 'description' => 'Carrier Terminal THC', 'qty' => 1.0, 'rate' => 1300.00, 'amount' => 1300.00, 'charge_code' => 'THC', 'type' => 'AP']);

        // BILL-002: $5,100.00 USD (COSCO Shipping Lines) - Unpaid -> Open AP = $5,100.00
        $bill2 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'BILL-2026-002', 'document_type' => 'BILL', 'type' => 'AP',
            'invoice_date' => '2026-03-06', 'due_date' => '2026-04-06', 'bill_to_id' => $tpCosco->id,
            'invoiceable_type' => 'App\Models\OceanImport', 'invoiceable_id' => $oceanImport->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 5100.00, 'tax_total' => 0.00, 'total_amount' => 5100.00, 'total_amount_usd' => 5100.00,
            'paid_amount' => 0.00, 'balance_amount' => 5100.00, 'status' => 'POSTED', 'verification_status' => 'Verified',
            'mbl_no' => 'COSU887766554', 'office_id' => $officeLAX->id, 'issued_by' => $adminUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $bill2->id, 'charge_id' => $chgOiAp->id, 'description' => 'Carrier Ocean Freight Collect', 'qty' => 1.0, 'rate' => 4200.00, 'amount' => 4200.00, 'charge_code' => 'OFT', 'type' => 'AP']);
        InvoiceLine::create(['invoice_id' => $bill2->id, 'charge_id' => $chgOiThcAp->id, 'description' => 'Carrier Terminal Charge', 'qty' => 1.0, 'rate' => 900.00, 'amount' => 900.00, 'charge_code' => 'THC', 'type' => 'AP']);

        // BILL-003: $4,392.70 USD (Lufthansa Cargo AG - Air Export) - Unpaid -> Open AP = $4,392.70
        $bill3 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'BILL-2026-003', 'document_type' => 'BILL', 'type' => 'AP',
            'invoice_date' => '2026-03-11', 'due_date' => '2026-04-11', 'bill_to_id' => $tpLufthansa->id,
            'invoiceable_type' => 'App\Models\AirExport', 'invoiceable_id' => $airExport->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 4392.70, 'tax_total' => 0.00, 'total_amount' => 4392.70, 'total_amount_usd' => 4392.70,
            'paid_amount' => 0.00, 'balance_amount' => 4392.70, 'status' => 'POSTED', 'verification_status' => 'Verified',
            'mbl_no' => '176-76543210', 'office_id' => $officeNYC->id, 'issued_by' => $opUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $bill3->id, 'charge_id' => $chgAeAp->id, 'description' => 'Airline Net Freight', 'qty' => 1417.0, 'rate' => 2.75, 'amount' => 3896.75, 'charge_code' => 'AFT', 'type' => 'AP']);
        InvoiceLine::create(['invoice_id' => $bill3->id, 'charge_id' => $chgAeFscAp->id, 'description' => 'Airline Net Fuel Surcharge', 'qty' => 1417.0, 'rate' => 0.35, 'amount' => 495.95, 'charge_code' => 'FSC', 'type' => 'AP']);

        // BILL-004: $2,250.00 USD (Lufthansa Cargo AG - Air Import) - Fully Paid -> Balance = 0.00
        $bill4 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'BILL-2026-004', 'document_type' => 'BILL', 'type' => 'AP',
            'invoice_date' => '2026-03-13', 'due_date' => '2026-04-13', 'bill_to_id' => $tpLufthansa->id,
            'invoiceable_type' => 'App\Models\AirImport', 'invoiceable_id' => $airImport->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 2250.00, 'tax_total' => 0.00, 'total_amount' => 2250.00, 'total_amount_usd' => 2250.00,
            'paid_amount' => 2250.00, 'balance_amount' => 0.00, 'status' => 'PAID', 'verification_status' => 'Verified',
            'mbl_no' => '020-12345675', 'office_id' => $officeNYC->id, 'issued_by' => $opUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $bill4->id, 'charge_id' => $chgAiAp->id, 'description' => 'Airline Net Freight Inbound', 'qty' => 600.0, 'rate' => 3.35, 'amount' => 2010.00, 'charge_code' => 'AFT', 'type' => 'AP']);
        InvoiceLine::create(['invoice_id' => $bill4->id, 'charge_id' => $chgAiThcAp->id, 'description' => 'Airport Handling Cost', 'qty' => 1.0, 'rate' => 240.00, 'amount' => 240.00, 'charge_code' => 'THC', 'type' => 'AP']);

        // BILL-005: $950.00 USD (Dependable Drayage LLC - Trucking) - Fully Paid -> Balance = 0.00
        $bill5 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'BILL-2026-005', 'document_type' => 'BILL', 'type' => 'AP',
            'invoice_date' => '2026-03-15', 'due_date' => '2026-04-15', 'bill_to_id' => $tpDependable->id,
            'invoiceable_type' => 'App\Models\TruckShipment', 'invoiceable_id' => $truckShipment->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 950.00, 'tax_total' => 0.00, 'total_amount' => 950.00, 'total_amount_usd' => 950.00,
            'paid_amount' => 950.00, 'balance_amount' => 0.00, 'status' => 'PAID', 'verification_status' => 'Verified',
            'mbl_no' => 'COSU887766554', 'office_id' => $officeLAX->id, 'issued_by' => $adminUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $bill5->id, 'charge_id' => $chgTrkAp->id, 'description' => 'Carrier Drayage Rate', 'qty' => 1.0, 'rate' => 750.00, 'amount' => 750.00, 'charge_code' => 'TRK', 'type' => 'AP']);
        InvoiceLine::create(['invoice_id' => $bill5->id, 'charge_id' => $chgTrkDetAp->id, 'description' => 'Carrier Driver Wait Fee', 'qty' => 2.0, 'rate' => 100.00, 'amount' => 200.00, 'charge_code' => 'DET', 'type' => 'AP']);

        // 10.3 G&A Operating Expenses
        // EXP-001: $3,500.00 USD (Office Lease - ProLogis) - Paid -> Balance = 0.00
        $exp1 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'EXP-2026-001', 'document_type' => 'BILL', 'type' => 'AP',
            'invoice_date' => '2026-03-01', 'due_date' => '2026-03-31', 'bill_to_id' => $tpProLogis->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 3500.00, 'tax_total' => 0.00, 'total_amount' => 3500.00, 'total_amount_usd' => 3500.00,
            'paid_amount' => 3500.00, 'balance_amount' => 0.00, 'status' => 'PAID', 'verification_status' => 'Verified',
            'office_id' => $officeLAX->id, 'issued_by' => $adminUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $exp1->id, 'description' => 'Facility Lease - Los Angeles HQ', 'qty' => 1.0, 'rate' => 3500.00, 'amount' => 3500.00, 'charge_code' => 'RENT', 'type' => 'AP']);

        // EXP-002: $950.00 USD (Electric & Power - Southern California Edison) - Paid -> Balance = 0.00
        $exp2 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'EXP-2026-002', 'document_type' => 'BILL', 'type' => 'AP',
            'invoice_date' => '2026-03-05', 'due_date' => '2026-03-31', 'bill_to_id' => $tpSoCalEdison->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 950.00, 'tax_total' => 0.00, 'total_amount' => 950.00, 'total_amount_usd' => 950.00,
            'paid_amount' => 950.00, 'balance_amount' => 0.00, 'status' => 'PAID', 'verification_status' => 'Verified',
            'office_id' => $officeLAX->id, 'issued_by' => $adminUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $exp2->id, 'description' => 'Warehouse & Office Power Utilities', 'qty' => 1.0, 'rate' => 950.00, 'amount' => 950.00, 'charge_code' => 'UTIL', 'type' => 'AP']);

        // EXP-003: $1,200.00 USD (Commercial Freight Liability Insurance - Travelers) - Unpaid -> Open AP = $1,200.00
        $exp3 = Invoice::create([
            'company_id' => 1, 'invoice_no' => 'EXP-2026-003', 'document_type' => 'BILL', 'type' => 'AP',
            'invoice_date' => '2026-03-15', 'due_date' => '2026-04-15', 'bill_to_id' => $tpTravelers->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000,
            'subtotal' => 1200.00, 'tax_total' => 0.00, 'total_amount' => 1200.00, 'total_amount_usd' => 1200.00,
            'paid_amount' => 0.00, 'balance_amount' => 1200.00, 'status' => 'POSTED', 'verification_status' => 'Verified',
            'office_id' => $officeLAX->id, 'issued_by' => $adminUser->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        InvoiceLine::create(['invoice_id' => $exp3->id, 'description' => 'Commercial Marine Liability Policy', 'qty' => 1.0, 'rate' => 1200.00, 'amount' => 1200.00, 'charge_code' => 'INSR', 'type' => 'AP']);

        // ─────────────────────────────────────────────────────────────
        // 11. PAYMENTS & DISBURSEMENTS (BANK TRANSACTIONS)
        // ─────────────────────────────────────────────────────────────
        // 11.1 Customer Receipts (Inflow into JPMorgan Chase)
        AccountingPayment::create([
            'company_id' => 1, 'payment_no' => 'PAY-2026-001', 'payment_date' => '2026-03-08', 'type' => 'RECEIVED',
            'bank_id' => $bankChaseUSD, 'bank_name' => 'JPMorgan Chase (USD Operating #8812)', 'trade_partner_id' => $tpApple->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000, 'amount' => 14500.00, 'amount_usd' => 14500.00,
            'invoice_id' => $inv1->id, 'payment_method' => 'WIRE_TRANSFER', 'reference_no' => 'WIRE-APPL-9901',
            'remark' => 'Full settlement for Ocean Export INV-2026-001', 'office_id' => $officeLAX->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        AccountingPayment::create([
            'company_id' => 1, 'payment_no' => 'PAY-2026-002', 'payment_date' => '2026-03-12', 'type' => 'RECEIVED',
            'bank_id' => $bankChaseUSD, 'bank_name' => 'JPMorgan Chase (USD Operating #8812)', 'trade_partner_id' => $tpTarget->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000, 'amount' => 4000.00, 'amount_usd' => 4000.00,
            'invoice_id' => $inv2->id, 'payment_method' => 'ACH_TRANSFER', 'reference_no' => 'ACH-TGT-3312',
            'remark' => 'Partial payment for Ocean Import INV-2026-002', 'office_id' => $officeLAX->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        AccountingPayment::create([
            'company_id' => 1, 'payment_no' => 'PAY-2026-003', 'payment_date' => '2026-03-16', 'type' => 'RECEIVED',
            'bank_id' => $bankChaseUSD, 'bank_name' => 'JPMorgan Chase (USD Operating #8812)', 'trade_partner_id' => $tpBestBuy->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000, 'amount' => 3600.00, 'amount_usd' => 3600.00,
            'invoice_id' => $inv4->id, 'payment_method' => 'CHECK', 'reference_no' => 'CHK-9021',
            'remark' => 'Settlement for Air Import INV-2026-004', 'office_id' => $officeNYC->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        // 11.2 Vendor Disbursements (Outflow from JPMorgan Chase)
        AccountingPayment::create([
            'company_id' => 1, 'payment_no' => 'DISB-2026-001', 'payment_date' => '2026-03-10', 'type' => 'MADE',
            'bank_id' => $bankChaseUSD, 'bank_name' => 'JPMorgan Chase (USD Operating #8812)', 'trade_partner_id' => $tpMaersk->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000, 'amount' => 9800.00, 'amount_usd' => 9800.00,
            'invoice_id' => $bill1->id, 'payment_method' => 'WIRE_TRANSFER', 'reference_no' => 'WIRE-MAEU-4401',
            'remark' => 'Carrier payment for Ocean Export BILL-2026-001', 'office_id' => $officeLAX->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        AccountingPayment::create([
            'company_id' => 1, 'payment_no' => 'DISB-2026-002', 'payment_date' => '2026-03-14', 'type' => 'MADE',
            'bank_id' => $bankChaseUSD, 'bank_name' => 'JPMorgan Chase (USD Operating #8812)', 'trade_partner_id' => $tpLufthansa->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000, 'amount' => 2250.00, 'amount_usd' => 2250.00,
            'invoice_id' => $bill4->id, 'payment_method' => 'WIRE_TRANSFER', 'reference_no' => 'WIRE-LH-5512',
            'remark' => 'Carrier payment for Air Import BILL-2026-004', 'office_id' => $officeNYC->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        AccountingPayment::create([
            'company_id' => 1, 'payment_no' => 'DISB-2026-003', 'payment_date' => '2026-03-16', 'type' => 'MADE',
            'bank_id' => $bankChaseUSD, 'bank_name' => 'JPMorgan Chase (USD Operating #8812)', 'trade_partner_id' => $tpDependable->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000, 'amount' => 950.00, 'amount_usd' => 950.00,
            'invoice_id' => $bill5->id, 'payment_method' => 'ACH_TRANSFER', 'reference_no' => 'ACH-DDL-1102',
            'remark' => 'Trucking settlement for BILL-2026-005', 'office_id' => $officeLAX->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        AccountingPayment::create([
            'company_id' => 1, 'payment_no' => 'DISB-2026-004', 'payment_date' => '2026-03-02', 'type' => 'MADE',
            'bank_id' => $bankChaseUSD, 'bank_name' => 'JPMorgan Chase (USD Operating #8812)', 'trade_partner_id' => $tpProLogis->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000, 'amount' => 3500.00, 'amount_usd' => 3500.00,
            'invoice_id' => $exp1->id, 'payment_method' => 'ACH_TRANSFER', 'reference_no' => 'ACH-RENT-0301',
            'remark' => 'Monthly facility lease payment EXP-2026-001', 'office_id' => $officeLAX->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        AccountingPayment::create([
            'company_id' => 1, 'payment_no' => 'DISB-2026-005', 'payment_date' => '2026-03-07', 'type' => 'MADE',
            'bank_id' => $bankChaseUSD, 'bank_name' => 'JPMorgan Chase (USD Operating #8812)', 'trade_partner_id' => $tpSoCalEdison->id,
            'currency_id' => $usd->id, 'exchange_rate' => 1.000000, 'amount' => 950.00, 'amount_usd' => 950.00,
            'invoice_id' => $exp2->id, 'payment_method' => 'ONLINE_BILL_PAY', 'reference_no' => 'SCE-PAY-8821',
            'remark' => 'Power utility bill payment EXP-2026-002', 'office_id' => $officeLAX->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        // ─────────────────────────────────────────────────────────────
        // 12. GENERAL JOURNAL ENTRIES (EQUITY & DEPRECIATION)
        // ─────────────────────────────────────────────────────────────
        // 12.1 Opening Capital Equity Injection: $100,000 USD
        $glBankLocal = DB::table('gl_accounts')->where('code', '10202')->value('id');
        $glCapital   = DB::table('gl_accounts')->where('code', '30101')->value('id');

        $je1 = AccountingJournal::create([
            'company_id' => 1,
            'entry_no' => 'JE-2026-001',
            'entry_date' => '2026-01-01',
            'description' => 'Initial Shareholder Capital Equity Injection',
            'remark' => 'Authorized common capital paid into JPMorgan Chase operating account',
            'entry_type' => 'STANDARD',
            'office_id' => $officeLAX->id,
            'status' => 'POSTED',
            'created_by' => $adminUser->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        JournalEntryLine::create([
            'company_id' => 1, 'journal_entry_id' => $je1->id, 'line_no' => 1,
            'gl_account_id' => $glBankLocal, 'description' => 'Cash in Bank - Local Operating',
            'office_id' => $officeLAX->id, 'local_debit' => 100000.00, 'local_credit' => 0.00,
            'currency_id' => $usd->id, 'foreign_rate' => 1.0, 'foreign_debit' => 100000.00, 'foreign_credit' => 0.00,
            'created_at' => $now, 'updated_at' => $now
        ]);
        JournalEntryLine::create([
            'company_id' => 1, 'journal_entry_id' => $je1->id, 'line_no' => 2,
            'gl_account_id' => $glCapital, 'description' => 'Owner Capital / Common Stock',
            'office_id' => $officeLAX->id, 'local_debit' => 0.00, 'local_credit' => 100000.00,
            'currency_id' => $usd->id, 'foreign_rate' => 1.0, 'foreign_debit' => 0.00, 'foreign_credit' => 100000.00,
            'created_at' => $now, 'updated_at' => $now
        ]);

        // 12.2 Monthly Equipment Depreciation: $1,500 USD
        $glDepExp = DB::table('gl_accounts')->where('code', '50115')->value('id');
        $glAccDep = DB::table('gl_accounts')->where('code', '10502')->value('id');

        $je2 = AccountingJournal::create([
            'company_id' => 1,
            'entry_no' => 'JE-2026-002',
            'entry_date' => '2026-03-31',
            'description' => 'Monthly Office & Warehouse Equipment Depreciation',
            'remark' => 'Standard straight-line monthly asset depreciation',
            'entry_type' => 'STANDARD',
            'office_id' => $officeLAX->id,
            'status' => 'POSTED',
            'created_by' => $adminUser->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        JournalEntryLine::create([
            'company_id' => 1, 'journal_entry_id' => $je2->id, 'line_no' => 1,
            'gl_account_id' => $glDepExp, 'description' => 'Depreciation Expense',
            'office_id' => $officeLAX->id, 'local_debit' => 1500.00, 'local_credit' => 0.00,
            'currency_id' => $usd->id, 'foreign_rate' => 1.0, 'foreign_debit' => 1500.00, 'foreign_credit' => 0.00,
            'created_at' => $now, 'updated_at' => $now
        ]);
        JournalEntryLine::create([
            'company_id' => 1, 'journal_entry_id' => $je2->id, 'line_no' => 2,
            'gl_account_id' => $glAccDep, 'description' => 'Accumulated Depreciation - Office Equipment',
            'office_id' => $officeLAX->id, 'local_debit' => 0.00, 'local_credit' => 1500.00,
            'currency_id' => $usd->id, 'foreign_rate' => 1.0, 'foreign_debit' => 0.00, 'foreign_credit' => 1500.00,
            'created_at' => $now, 'updated_at' => $now
        ]);
    }
}
