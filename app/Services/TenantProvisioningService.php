<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use App\Models\Office;
use App\Models\GLCode;
use App\Models\BillingCode;
use App\Models\CurrencyRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TenantProvisioningService
{
    /**
     * Automatically provisions a newly created tenant company with:
     * 1. Default Head Office (HQ)
     * 2. Full 5-Digit Standard Chart of Accounts (Assets, Liabilities, Equity, Revenue, Expense)
     * 3. Standard FIATA/IATA operational Billing Codes
     * 4. Multi-Currency FX Base Exchange Rates
     *
     * @param Company $company
     * @param User|null $adminUser
     * @return array Summary of provisioned entities
     */
    public function provisionTenant(Company $company, ?User $adminUser = null): array
    {
        return DB::transaction(function () use ($company, $adminUser) {
            $companyId = $company->id;

            // 1. Provision Default Head Office
            $office = Office::firstOrCreate(
                [
                    'company_id' => $companyId,
                    'code' => 'HQ',
                ],
                [
                    'name' => 'Head Office',
                    'address' => $company->address ?? 'Main Headquarters',
                    'phone' => $company->phone ?? null,
                    'email' => $company->email ?? null,
                    'is_active' => true,
                ]
            );

            // 2. Provision Standard 5-Digit Chart of Accounts (GL Codes & Core GL Accounts)
            \App\Models\GlAccount::firstOrCreate(['code' => '40800'], ['name' => 'REALIZED FX GAIN', 'type' => 'REVENUE', 'is_active' => true]);
            \App\Models\GlAccount::firstOrCreate(['code' => '50800'], ['name' => 'REALIZED FX LOSS', 'type' => 'EXPENSE', 'is_active' => true]);

            $standardGlCodes = $this->getStandardGlCodes();
            $provisionedGlCount = 0;
            foreach ($standardGlCodes as $codeData) {
                GLCode::firstOrCreate(
                    [
                        'company_id' => $companyId,
                        'gl_code' => $codeData['gl_code'],
                    ],
                    array_merge($codeData, [
                        'company_id' => $companyId,
                        'is_active' => true,
                    ])
                );
                $provisionedGlCount++;
            }

            // 3. Provision Standard FIATA/IATA Billing Codes
            $standardBillingCodes = $this->getStandardBillingCodes();
            $provisionedBillingCount = 0;
            foreach ($standardBillingCodes as $bData) {
                BillingCode::firstOrCreate(
                    [
                        'company_id' => $companyId,
                        'code' => $bData['code'],
                    ],
                    array_merge($bData, [
                        'company_id' => $companyId,
                        'is_active' => true,
                    ])
                );
                $provisionedBillingCount++;
            }

            // 4. Provision Base Currency Rates
            $baseRates = [
                ['from_currency' => 'USD', 'to_currency' => 'USD', 'rate_internal' => 1.000000, 'rate_external' => 1.000000],
                ['from_currency' => 'EUR', 'to_currency' => 'USD', 'rate_internal' => 0.925900, 'rate_external' => 0.925900],
                ['from_currency' => 'GBP', 'to_currency' => 'USD', 'rate_internal' => 0.790000, 'rate_external' => 0.790000],
                ['from_currency' => 'PKR', 'to_currency' => 'USD', 'rate_internal' => 278.500000, 'rate_external' => 278.500000],
            ];

            $provisionedRateCount = 0;
            foreach ($baseRates as $rate) {
                CurrencyRate::firstOrCreate(
                    [
                        'company_id' => $companyId,
                        'from_currency' => $rate['from_currency'],
                        'to_currency' => $rate['to_currency'],
                    ],
                    [
                        'as_of_date' => now()->startOfYear(),
                        'rate_internal' => $rate['rate_internal'],
                        'rate_external' => $rate['rate_external'],
                        'generated_by' => 'Auto-Provisioner',
                        'remark' => 'Default system baseline rate',
                    ]
                );
                $provisionedRateCount++;
            }

            // 5. Provision All Standard Operational Modules
            $allModules = array_keys(config('modules', []));
            foreach ($allModules as $mod) {
                DB::table('company_modules')->updateOrInsert(
                    ['company_id' => $companyId, 'module_key' => $mod],
                    ['created_at' => now(), 'updated_at' => now()]
                );
            }

            Log::info("Tenant company [{$company->name}] (ID: {$companyId}) provisioned successfully: {$provisionedGlCount} GL accounts, {$provisionedBillingCount} billing codes, {$provisionedRateCount} currency rates, and " . count($allModules) . " modules.");

            return [
                'company_id' => $companyId,
                'office_id' => $office->id,
                'gl_codes_count' => $provisionedGlCount,
                'billing_codes_count' => $provisionedBillingCount,
                'currency_rates_count' => $provisionedRateCount,
            ];
        });
    }

    /**
     * Get list of standard 5-digit GL Accounts for Freight Forwarding ERP.
     */
    protected function getStandardGlCodes(): array
    {
        return [
            // ASSETS (10000 - 19999)
            ['gl_code' => '10101', 'gl_name_eng' => 'OTHER ACCOUNTS RECEIVABLE', 'gl_name_local' => 'OTHER ACCOUNTS RECEIVABLE', 'name_type' => 'ASSET', 'sub' => 'RECEIVABLES', 'transaction' => true],
            ['gl_code' => '10102', 'gl_name_eng' => 'ACCOUNTS RECEIVABLE - TRADE', 'gl_name_local' => 'ACCOUNTS RECEIVABLE - TRADE', 'name_type' => 'ASSET', 'sub' => 'TRADE RECEIVABLE', 'aire_ap_code' => true, 'transaction' => true],
            ['gl_code' => '10201', 'gl_name_eng' => 'CASH ON HAND', 'gl_name_local' => 'CASH ON HAND', 'name_type' => 'ASSET', 'sub' => 'CASH', 'deposit' => true],
            ['gl_code' => '10202', 'gl_name_eng' => 'CASH IN BANK - LOCAL', 'gl_name_local' => 'CASH IN BANK - LOCAL', 'name_type' => 'ASSET', 'sub' => 'BANK', 'deposit' => true, 'detail' => true],
            ['gl_code' => '10203', 'gl_name_eng' => 'CASH IN BANK - FOREIGN', 'gl_name_local' => 'CASH IN BANK - FOREIGN', 'name_type' => 'ASSET', 'sub' => 'FOREIGN BANK', 'deposit' => true, 'detail' => true],
            ['gl_code' => '10301', 'gl_name_eng' => 'PREPAID EXPENSES', 'gl_name_local' => 'PREPAID EXPENSES', 'name_type' => 'ASSET', 'sub' => 'PREPAID'],
            ['gl_code' => '10302', 'gl_name_eng' => 'PREPAID INSURANCE', 'gl_name_local' => 'PREPAID INSURANCE', 'name_type' => 'ASSET', 'sub' => 'INSURANCE'],
            ['gl_code' => '10401', 'gl_name_eng' => 'SECURITY DEPOSITS', 'gl_name_local' => 'SECURITY DEPOSITS', 'name_type' => 'ASSET', 'sub' => 'DEPOSIT'],
            ['gl_code' => '10501', 'gl_name_eng' => 'FIXED ASSETS - EQUIPMENT', 'gl_name_local' => 'FIXED ASSETS - EQUIPMENT', 'name_type' => 'ASSET', 'sub' => 'FIXED ASSET'],
            ['gl_code' => '10502', 'gl_name_eng' => 'ACCUMULATED DEPRECIATION', 'gl_name_local' => 'ACCUMULATED DEPRECIATION', 'name_type' => 'ASSET', 'sub' => 'DEPRECIATION'],

            // LIABILITIES (20000 - 29999)
            ['gl_code' => '20101', 'gl_name_eng' => 'ACCOUNTS PAYABLE - TRADE', 'gl_name_local' => 'ACCOUNTS PAYABLE - TRADE', 'name_type' => 'LIABILITY', 'sub' => 'TRADE PAYABLE', 'aire_ap_code' => true, 'transaction' => true],
            ['gl_code' => '20102', 'gl_name_eng' => 'ACCOUNTS PAYABLE - OTHER', 'gl_name_local' => 'ACCOUNTS PAYABLE - OTHER', 'name_type' => 'LIABILITY', 'sub' => 'OTHER PAYABLE'],
            ['gl_code' => '20201', 'gl_name_eng' => 'ACCRUED EXPENSES', 'gl_name_local' => 'ACCRUED EXPENSES', 'name_type' => 'LIABILITY', 'sub' => 'ACCRUAL'],
            ['gl_code' => '20202', 'gl_name_eng' => 'ACCRUED WAGES', 'gl_name_local' => 'ACCRUED WAGES', 'name_type' => 'LIABILITY', 'sub' => 'PAYROLL'],
            ['gl_code' => '20301', 'gl_name_eng' => 'TAXES PAYABLE', 'gl_name_local' => 'TAXES PAYABLE', 'name_type' => 'LIABILITY', 'sub' => 'TAX'],
            ['gl_code' => '20302', 'gl_name_eng' => 'VAT PAYABLE', 'gl_name_local' => 'VAT PAYABLE', 'name_type' => 'LIABILITY', 'sub' => 'VAT'],
            ['gl_code' => '20401', 'gl_name_eng' => 'UNEARNED REVENUE', 'gl_name_local' => 'UNEARNED REVENUE', 'name_type' => 'LIABILITY', 'sub' => 'DEFERRED'],

            // EQUITY (30000 - 39999)
            ['gl_code' => '30101', 'gl_name_eng' => 'PAID-IN CAPITAL', 'gl_name_local' => 'PAID-IN CAPITAL', 'name_type' => 'EQUITY', 'sub' => 'CAPITAL'],
            ['gl_code' => '30102', 'gl_name_eng' => 'RETAINED EARNINGS', 'gl_name_local' => 'RETAINED EARNINGS', 'name_type' => 'EQUITY', 'sub' => 'RETAINED'],
            ['gl_code' => '30103', 'gl_name_eng' => 'CURRENT YEAR EARNINGS', 'gl_name_local' => 'CURRENT YEAR EARNINGS', 'name_type' => 'EQUITY', 'sub' => 'EARNINGS'],

            // REVENUE (40000 - 49999)
            ['gl_code' => '40101', 'gl_name_eng' => 'OCEAN FREIGHT REVENUE', 'gl_name_local' => 'OCEAN FREIGHT REVENUE', 'name_type' => 'REVENUE', 'sub' => 'OCEAN REVENUE', 'transaction' => true],
            ['gl_code' => '40102', 'gl_name_eng' => 'AIR FREIGHT REVENUE', 'gl_name_local' => 'AIR FREIGHT REVENUE', 'name_type' => 'REVENUE', 'sub' => 'AIR REVENUE', 'transaction' => true],
            ['gl_code' => '40103', 'gl_name_eng' => 'TRUCKING REVENUE', 'gl_name_local' => 'TRUCKING REVENUE', 'name_type' => 'REVENUE', 'sub' => 'LAND REVENUE', 'transaction' => true],
            ['gl_code' => '40104', 'gl_name_eng' => 'WAREHOUSING REVENUE', 'gl_name_local' => 'WAREHOUSING REVENUE', 'name_type' => 'REVENUE', 'sub' => 'WMS REVENUE', 'transaction' => true],
            ['gl_code' => '40105', 'gl_name_eng' => 'COMMISSION REVENUE', 'gl_name_local' => 'COMMISSION REVENUE', 'name_type' => 'REVENUE', 'sub' => 'COMMISSION'],
            ['gl_code' => '40106', 'gl_name_eng' => 'HANDLING FEE REVENUE', 'gl_name_local' => 'HANDLING FEE REVENUE', 'name_type' => 'REVENUE', 'sub' => 'FEES'],
            ['gl_code' => '40107', 'gl_name_eng' => 'DOCUMENTATION FEE REVENUE', 'gl_name_local' => 'DOCUMENTATION FEE REVENUE', 'name_type' => 'REVENUE', 'sub' => 'DOC FEES'],
            ['gl_code' => '40108', 'gl_name_eng' => 'CUSTOMS BROKERAGE REVENUE', 'gl_name_local' => 'CUSTOMS BROKERAGE REVENUE', 'name_type' => 'REVENUE', 'sub' => 'CUSTOMS'],
            ['gl_code' => '40109', 'gl_name_eng' => 'INSURANCE REVENUE', 'gl_name_local' => 'INSURANCE REVENUE', 'name_type' => 'REVENUE', 'sub' => 'INSURANCE'],
            ['gl_code' => '40110', 'gl_name_eng' => 'OTHER REVENUE', 'gl_name_local' => 'OTHER REVENUE', 'name_type' => 'REVENUE', 'sub' => 'MISC REVENUE'],
            ['gl_code' => '40800', 'gl_name_eng' => 'REALIZED FX GAIN', 'gl_name_local' => 'REALIZED FX GAIN', 'name_type' => 'REVENUE', 'sub' => 'FX GAIN', 'transaction' => true],

            // EXPENSES & DIRECT COSTS (50000 - 69999)
            ['gl_code' => '50101', 'gl_name_eng' => 'OCEAN FREIGHT COST', 'gl_name_local' => 'OCEAN FREIGHT COST', 'name_type' => 'EXPENSE', 'sub' => 'OCEAN DIRECT COST', 'transaction' => true],
            ['gl_code' => '50102', 'gl_name_eng' => 'AIR FREIGHT COST', 'gl_name_local' => 'AIR FREIGHT COST', 'name_type' => 'EXPENSE', 'sub' => 'AIR DIRECT COST', 'transaction' => true],
            ['gl_code' => '50103', 'gl_name_eng' => 'TRUCKING COST', 'gl_name_local' => 'TRUCKING COST', 'name_type' => 'EXPENSE', 'sub' => 'LAND DIRECT COST', 'transaction' => true],
            ['gl_code' => '50104', 'gl_name_eng' => 'WAREHOUSING COST', 'gl_name_local' => 'WAREHOUSING COST', 'name_type' => 'EXPENSE', 'sub' => 'WMS DIRECT COST', 'transaction' => true],
            ['gl_code' => '50105', 'gl_name_eng' => 'CARRIER CHARGES', 'gl_name_local' => 'CARRIER CHARGES', 'name_type' => 'EXPENSE', 'sub' => 'CARRIER COST', 'transaction' => true],
            ['gl_code' => '50106', 'gl_name_eng' => 'CUSTOMS DUTIES & TAXES', 'gl_name_local' => 'CUSTOMS DUTIES & TAXES', 'name_type' => 'EXPENSE', 'sub' => 'CUSTOMS COST'],
            ['gl_code' => '50107', 'gl_name_eng' => 'INSURANCE EXPENSE', 'gl_name_local' => 'INSURANCE EXPENSE', 'name_type' => 'EXPENSE', 'sub' => 'INSURANCE COST'],
            ['gl_code' => '50108', 'gl_name_eng' => 'OFFICE RENT', 'gl_name_local' => 'OFFICE RENT', 'name_type' => 'EXPENSE', 'sub' => 'FACILITY'],
            ['gl_code' => '50109', 'gl_name_eng' => 'SALARIES & WAGES', 'gl_name_local' => 'SALARIES & WAGES', 'name_type' => 'EXPENSE', 'sub' => 'PAYROLL'],
            ['gl_code' => '50110', 'gl_name_eng' => 'UTILITIES', 'gl_name_local' => 'UTILITIES', 'name_type' => 'EXPENSE', 'sub' => 'OVERHEAD'],
            ['gl_code' => '50111', 'gl_name_eng' => 'TELECOMMUNICATION', 'gl_name_local' => 'TELECOMMUNICATION', 'name_type' => 'EXPENSE', 'sub' => 'OVERHEAD'],
            ['gl_code' => '50112', 'gl_name_eng' => 'TRAVEL & ENTERTAINMENT', 'gl_name_local' => 'TRAVEL & ENTERTAINMENT', 'name_type' => 'EXPENSE', 'sub' => 'OVERHEAD'],
            ['gl_code' => '50113', 'gl_name_eng' => 'PROFESSIONAL FEES', 'gl_name_local' => 'PROFESSIONAL FEES', 'name_type' => 'EXPENSE', 'sub' => 'OVERHEAD'],
            ['gl_code' => '50114', 'gl_name_eng' => 'BANK CHARGES', 'gl_name_local' => 'BANK CHARGES', 'name_type' => 'EXPENSE', 'sub' => 'FINANCIAL'],
            ['gl_code' => '50115', 'gl_name_eng' => 'DEPRECIATION EXPENSE', 'gl_name_local' => 'DEPRECIATION EXPENSE', 'name_type' => 'EXPENSE', 'sub' => 'FINANCIAL'],
            ['gl_code' => '50116', 'gl_name_eng' => 'OTHER EXPENSE', 'gl_name_local' => 'OTHER EXPENSE', 'name_type' => 'EXPENSE', 'sub' => 'MISC EXPENSE'],
            ['gl_code' => '50800', 'gl_name_eng' => 'REALIZED FX LOSS', 'gl_name_local' => 'REALIZED FX LOSS', 'name_type' => 'EXPENSE', 'sub' => 'FX LOSS', 'transaction' => true],
        ];
    }

    /**
     * Get list of standard FIATA/IATA Billing Codes for Freight Forwarding ERP.
     */
    protected function getStandardBillingCodes(): array
    {
        return [
            [
                'code' => 'OFR',
                'name_eng' => 'OCEAN FREIGHT',
                'name_local' => 'OCEAN FREIGHT',
                'revenue' => '40101',
                'cost' => '50101',
                'credit' => '40101',
                'debit' => '50101',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true,
            ],
            [
                'code' => 'AFR',
                'name_eng' => 'AIR FREIGHT',
                'name_local' => 'AIR FREIGHT',
                'revenue' => '40102',
                'cost' => '50102',
                'credit' => '40102',
                'debit' => '50102',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'aim' => true, 'aie' => true,
            ],
            [
                'code' => 'TRK',
                'name_eng' => 'TRUCKING CHARGE',
                'name_local' => 'TRUCKING CHARGE',
                'revenue' => '40103',
                'cost' => '50103',
                'credit' => '40103',
                'debit' => '50103',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'tk' => true,
            ],
            [
                'code' => 'THC',
                'name_eng' => 'TERMINAL HANDLING CHARGE',
                'name_local' => 'TERMINAL HANDLING CHARGE',
                'revenue' => '40106',
                'cost' => '50105',
                'credit' => '40106',
                'debit' => '50105',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true, 'aim' => true, 'aie' => true,
            ],
            [
                'code' => 'DOC',
                'name_eng' => 'DOCUMENTATION FEE',
                'name_local' => 'DOCUMENTATION FEE',
                'revenue' => '40107',
                'cost' => '50105',
                'credit' => '40107',
                'debit' => '50105',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true, 'aim' => true, 'aie' => true,
            ],
            [
                'code' => 'CUS',
                'name_eng' => 'CUSTOMS CLEARANCE',
                'name_local' => 'CUSTOMS CLEARANCE',
                'revenue' => '40108',
                'cost' => '50106',
                'credit' => '40108',
                'debit' => '50106',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true, 'aim' => true, 'aie' => true,
            ],
            [
                'code' => 'FSC',
                'name_eng' => 'FUEL SURCHARGE',
                'name_local' => 'FUEL SURCHARGE',
                'revenue' => '40101',
                'cost' => '50101',
                'credit' => '40101',
                'debit' => '50101',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true, 'aim' => true, 'aie' => true, 'tk' => true,
            ],
            [
                'code' => 'SEC',
                'name_eng' => 'SECURITY CHARGE',
                'name_local' => 'SECURITY CHARGE',
                'revenue' => '40102',
                'cost' => '50102',
                'credit' => '40102',
                'debit' => '50102',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'aim' => true, 'aie' => true,
            ],
            [
                'code' => 'WAR',
                'name_eng' => 'WAREHOUSE STORAGE',
                'name_local' => 'WAREHOUSE STORAGE',
                'revenue' => '40104',
                'cost' => '50104',
                'credit' => '40104',
                'debit' => '50104',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'wh' => true,
            ],
            [
                'code' => 'DGD',
                'name_eng' => 'DANGEROUS GOODS FEE',
                'name_local' => 'DANGEROUS GOODS FEE',
                'revenue' => '40106',
                'cost' => '50105',
                'credit' => '40106',
                'debit' => '50105',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true, 'aim' => true, 'aie' => true,
            ],
            [
                'code' => 'INS',
                'name_eng' => 'CARGO INSURANCE',
                'name_local' => 'CARGO INSURANCE',
                'revenue' => '40109',
                'cost' => '50107',
                'credit' => '40109',
                'debit' => '50107',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true, 'aim' => true, 'aie' => true,
            ],
            [
                'code' => 'HDL',
                'name_eng' => 'HANDLING FEE',
                'name_local' => 'HANDLING FEE',
                'revenue' => '40106',
                'cost' => '50105',
                'credit' => '40106',
                'debit' => '50105',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true, 'aim' => true, 'aie' => true, 'tk' => true, 'wh' => true,
            ],
            [
                'code' => 'AMS',
                'name_eng' => 'AMS / ACI / AFR FILING FEE',
                'name_local' => 'AMS / ACI / AFR FILING FEE',
                'revenue' => '40107',
                'cost' => '50105',
                'credit' => '40107',
                'debit' => '50105',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true, 'aim' => true, 'aie' => true,
            ],
            [
                'code' => 'DET',
                'name_eng' => 'DETENTION / DEMURRAGE',
                'name_local' => 'DETENTION / DEMURRAGE',
                'revenue' => '40110',
                'cost' => '50105',
                'credit' => '40110',
                'debit' => '50105',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true, 'tk' => true,
            ],
            [
                'code' => 'MISC',
                'name_eng' => 'MISCELLANEOUS CHARGES',
                'name_local' => 'MISCELLANEOUS CHARGES',
                'revenue' => '40110',
                'cost' => '50116',
                'credit' => '40110',
                'debit' => '50116',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'misc' => true,
            ],
            [
                'code' => 'CHG',
                'name_eng' => 'CARRIER CHARGES',
                'name_local' => 'CARRIER CHARGES',
                'revenue' => '40110',
                'cost' => '50105',
                'credit' => '40110',
                'debit' => '50105',
                'department' => 'All',
                'ar' => true, 'ap' => true, 'oim' => true, 'oem' => true, 'aim' => true, 'aie' => true,
            ],
        ];
    }
}
