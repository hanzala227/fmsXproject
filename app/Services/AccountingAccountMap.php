<?php

namespace App\Services;

class AccountingAccountMap
{
    /**
     * Primary 5-Digit Balance Sheet & Subledger Account Constants
     */
    public const OTHER_AR_INPUT_TAX      = '10101'; // OTHER ACCOUNTS RECEIVABLE (Recoverable Input Tax & TDS Receivable)
    public const AR_TRADE                = '10102'; // ACCOUNTS RECEIVABLE - TRADE
    public const CASH_ON_HAND            = '10201'; // CASH ON HAND (Operating Cash / Undeposited Funds)
    public const BANK_LOCAL              = '10202'; // CASH IN BANK - LOCAL (USD Bank Accounts)
    public const BANK_FOREIGN            = '10203'; // CASH IN BANK - FOREIGN (Foreign Currency Bank Accounts)
    public const PREPAID_EXPENSES        = '10301'; // PREPAID EXPENSES
    public const PREPAID_INSURANCE       = '10302'; // PREPAID INSURANCE
    public const SECURITY_DEPOSITS       = '10401'; // SECURITY DEPOSITS
    public const FIXED_ASSETS_EQUIPMENT  = '10501'; // FIXED ASSETS - EQUIPMENT
    public const ACCUM_DEPRECIATION      = '10502'; // ACCUMULATED DEPRECIATION

    public const AP_TRADE                = '20101'; // ACCOUNTS PAYABLE - TRADE
    public const AP_OTHER                = '20102'; // ACCOUNTS PAYABLE - OTHER
    public const ACCRUED_EXPENSES        = '20201'; // ACCRUED EXPENSES
    public const ACCRUED_WAGES           = '20202'; // ACCRUED WAGES
    public const TAXES_PAYABLE           = '20301'; // TAXES PAYABLE (Withholding Tax / TDS Payable)
    public const VAT_PAYABLE             = '20302'; // VAT PAYABLE (Output Tax)
    public const UNEARNED_REVENUE        = '20401'; // UNEARNED REVENUE

    public const PAID_IN_CAPITAL         = '30101'; // PAID-IN CAPITAL (Owner's Opening Equity)
    public const RETAINED_EARNINGS       = '30102'; // RETAINED EARNINGS (Prior Periods Net Income)
    public const CURRENT_YEAR_EARNINGS   = '30103'; // CURRENT YEAR EARNINGS

    /**
     * 5-Digit Revenue Accounts (40101 - 40110)
     */
    public const REV_OCEAN               = '40101'; // OCEAN FREIGHT REVENUE
    public const REV_AIR                 = '40102'; // AIR FREIGHT REVENUE
    public const REV_TRUCKING            = '40103'; // TRUCKING REVENUE
    public const REV_WAREHOUSING         = '40104'; // WAREHOUSING REVENUE
    public const REV_COMMISSION          = '40105'; // COMMISSION REVENUE
    public const REV_HANDLING            = '40106'; // HANDLING FEE REVENUE
    public const REV_DOCUMENTATION       = '40107'; // DOCUMENTATION FEE REVENUE
    public const REV_CUSTOMS             = '40108'; // CUSTOMS BROKERAGE REVENUE
    public const REV_INSURANCE           = '40109'; // INSURANCE REVENUE
    public const REV_OTHER               = '40110'; // OTHER REVENUE (and Sales Discounts Allowed contra-revenue)

    /**
     * 5-Digit Cost & Expense Accounts (50101 - 50116)
     */
    public const COST_OCEAN              = '50101'; // OCEAN FREIGHT COST
    public const COST_AIR                = '50102'; // AIR FREIGHT COST
    public const COST_TRUCKING           = '50103'; // TRUCKING COST
    public const COST_WAREHOUSING        = '50104'; // WAREHOUSING COST
    public const COST_CARRIER            = '50105'; // CARRIER CHARGES (and general freight costs)
    public const COST_CUSTOMS            = '50106'; // CUSTOMS DUTIES & TAXES
    public const COST_INSURANCE          = '50107'; // INSURANCE EXPENSE
    public const EXP_RENT                = '50108'; // OFFICE RENT
    public const EXP_SALARIES            = '50109'; // SALARIES & WAGES
    public const EXP_UTILITIES           = '50110'; // UTILITIES
    public const EXP_TELECOM             = '50111'; // TELECOMMUNICATION
    public const EXP_TRAVEL              = '50112'; // TRAVEL & ENTERTAINMENT
    public const EXP_PROFESSIONAL        = '50113'; // PROFESSIONAL FEES
    public const EXP_BANK_CHARGES        = '50114'; // BANK CHARGES
    public const EXP_DEPRECIATION        = '50115'; // DEPRECIATION EXPENSE
    public const EXP_OTHER               = '50116'; // OTHER EXPENSE (and Purchase Discounts Earned contra-expense)

    /**
     * Charge code classification rules
     */
    protected static array $chargeCodeRules = [
        'OCEAN' => [
            'exact' => ['OFT', 'OFR', 'OFX', 'OCEAN', 'FREIGHT', 'FRT', 'FRT-EXP', 'BAF'],
            'prefix' => ['CNTR'],
            'rev' => self::REV_OCEAN,
            'cost' => self::COST_OCEAN,
        ],
        'AIR' => [
            'exact' => ['AFT', 'AIR', 'AFC', 'AFX'],
            'prefix' => [],
            'rev' => self::REV_AIR,
            'cost' => self::COST_AIR,
        ],
        'TRUCKING' => [
            'exact' => ['TRK_FRT', 'CARTAGE', 'TRK', 'TRUCKING', 'VEH', 'DRV', 'FUEL'],
            'prefix' => [],
            'rev' => self::REV_TRUCKING,
            'cost' => self::COST_TRUCKING,
        ],
        'WAREHOUSING' => [
            'exact' => ['WH', 'WAREHOUSE', 'STORAGE'],
            'prefix' => [],
            'rev' => self::REV_WAREHOUSING,
            'cost' => self::COST_WAREHOUSING,
        ],
        'COMMISSION' => [
            'exact' => ['COMMISSION', 'COMM', 'AGT'],
            'prefix' => [],
            'rev' => self::REV_COMMISSION,
            'cost' => self::COST_CARRIER,
        ],
        'HANDLING' => [
            'exact' => ['THC', 'HDL', 'CFS', 'LOAD'],
            'prefix' => [],
            'rev' => self::REV_HANDLING,
            'cost' => self::COST_CARRIER,
        ],
        'DOCUMENTATION' => [
            'exact' => ['DOC', 'DOCSD', 'DOCUMENTATION'],
            'prefix' => [],
            'rev' => self::REV_DOCUMENTATION,
            'cost' => self::EXP_OTHER,
        ],
        'CUSTOMS' => [
            'exact' => ['CUS', 'CUSTOMS', 'DUTY'],
            'prefix' => [],
            'rev' => self::REV_CUSTOMS,
            'cost' => self::COST_CUSTOMS,
        ],
        'INSURANCE' => [
            'exact' => ['INS', 'INSURANCE'],
            'prefix' => [],
            'rev' => self::REV_INSURANCE,
            'cost' => self::COST_INSURANCE,
        ],
        'CARRIER_DEMURRAGE' => [
            'exact' => ['DEMURRAGE', 'CARRIER', 'PRT'],
            'prefix' => [],
            'rev' => self::REV_OTHER,
            'cost' => self::COST_CARRIER,
        ],
    ];

    /**
     * Map a bank to 10202 (Local) or 10203 (Foreign) based on bank currency.
     */
    public static function mapBankToGl(?string $currencyCode): string
    {
        return strtoupper(trim((string) $currencyCode)) === 'USD' ? self::BANK_LOCAL : self::BANK_FOREIGN;
    }

    /**
     * Map an invoice line charge code to a 5-digit GL revenue or cost account.
     *
     * @param string|null $rawCode
     * @param string $invType ('AR' or 'AP')
     * @param array|null $unmatchedCollector (Optional collector to record unmatched codes)
     * @return string 5-digit GL code
     */
    public static function mapChargeCodeToGl(?string $rawCode, string $invType, ?array &$unmatchedCollector = null): string
    {
        $code = strtoupper(trim((string) $rawCode));
        $isAR = strtoupper($invType) === 'AR';

        if (empty($code)) {
            return $isAR ? self::REV_OTHER : self::EXP_OTHER;
        }

        foreach (self::$chargeCodeRules as $rule) {
            if (in_array($code, $rule['exact'], true)) {
                return $isAR ? $rule['rev'] : $rule['cost'];
            }
            foreach ($rule['prefix'] as $pfx) {
                if (str_starts_with($code, $pfx)) {
                    return $isAR ? $rule['rev'] : $rule['cost'];
                }
            }
        }

        // Unmatched code: default to 40110 (AR) or 50116 (AP)
        if ($unmatchedCollector !== null && !in_array($code, $unmatchedCollector, true)) {
            $unmatchedCollector[] = $code;
        }

        return $isAR ? self::REV_OTHER : self::EXP_OTHER;
    }

    /**
     * Map operational document to its receivable/payable control account.
     */
    public static function mapControlAccount(string $docType, string $invType): string
    {
        $d = strtoupper(trim($docType));
        $t = strtoupper(trim($invType));

        if ($d === 'AGENT_DN' || ($t === 'AR' && $d === 'DN')) {
            return self::AR_TRADE;
        }
        if ($d === 'AGENT_CN' || ($t === 'AP' && $d === 'CN')) {
            return self::AP_TRADE;
        }

        return ($t === 'AR') ? self::AR_TRADE : self::AP_TRADE;
    }

    /**
     * Map old 4-digit virtual codes to 5-digit official GL codes.
     */
    public static function virtualToOfficial(string $code): string
    {
        return match (trim($code)) {
            '1200' => self::AR_TRADE,
            '2000' => self::AP_TRADE,
            '1300' => self::OTHER_AR_INPUT_TAX,
            '2100' => self::TAXES_PAYABLE,
            '3000' => self::PAID_IN_CAPITAL,
            '3100', '3200' => self::RETAINED_EARNINGS,
            '1010' => self::CASH_ON_HAND,
            '4900' => self::REV_OTHER,
            '5900' => self::EXP_OTHER,
            '4000' => self::REV_OTHER,
            '5000' => self::EXP_OTHER,
            default => $code,
        };
    }

    /**
     * Return the 46 official GL Accounts metadata definitions.
     */
    public static function getOfficialAccountDefinitions(): array
    {
        return [
            // Assets (10)
            self::OTHER_AR_INPUT_TAX     => ['code' => '10101', 'name' => 'OTHER ACCOUNTS RECEIVABLE', 'group' => 'Assets', 'sub_group' => 'Current Assets', 'type' => 'debit'],
            self::AR_TRADE               => ['code' => '10102', 'name' => 'ACCOUNTS RECEIVABLE - TRADE', 'group' => 'Assets', 'sub_group' => 'Current Assets', 'type' => 'debit'],
            self::CASH_ON_HAND           => ['code' => '10201', 'name' => 'CASH ON HAND', 'group' => 'Assets', 'sub_group' => 'Cash and Cash Equivalents', 'type' => 'debit'],
            self::BANK_LOCAL             => ['code' => '10202', 'name' => 'CASH IN BANK - LOCAL', 'group' => 'Assets', 'sub_group' => 'Cash and Cash Equivalents', 'type' => 'debit'],
            self::BANK_FOREIGN           => ['code' => '10203', 'name' => 'CASH IN BANK - FOREIGN', 'group' => 'Assets', 'sub_group' => 'Cash and Cash Equivalents', 'type' => 'debit'],
            self::PREPAID_EXPENSES       => ['code' => '10301', 'name' => 'PREPAID EXPENSES', 'group' => 'Assets', 'sub_group' => 'Current Assets', 'type' => 'debit'],
            self::PREPAID_INSURANCE      => ['code' => '10302', 'name' => 'PREPAID INSURANCE', 'group' => 'Assets', 'sub_group' => 'Current Assets', 'type' => 'debit'],
            self::SECURITY_DEPOSITS      => ['code' => '10401', 'name' => 'SECURITY DEPOSITS', 'group' => 'Assets', 'sub_group' => 'Current Assets', 'type' => 'debit'],
            self::FIXED_ASSETS_EQUIPMENT => ['code' => '10501', 'name' => 'FIXED ASSETS - EQUIPMENT', 'group' => 'Assets', 'sub_group' => 'Non-Current Assets', 'type' => 'debit'],
            self::ACCUM_DEPRECIATION     => ['code' => '10502', 'name' => 'ACCUMULATED DEPRECIATION', 'group' => 'Assets', 'sub_group' => 'Non-Current Assets', 'type' => 'credit'],

            // Liabilities (7)
            self::AP_TRADE               => ['code' => '20101', 'name' => 'ACCOUNTS PAYABLE - TRADE', 'group' => 'Liabilities', 'sub_group' => 'Current Liabilities', 'type' => 'credit'],
            self::AP_OTHER               => ['code' => '20102', 'name' => 'ACCOUNTS PAYABLE - OTHER', 'group' => 'Liabilities', 'sub_group' => 'Current Liabilities', 'type' => 'credit'],
            self::ACCRUED_EXPENSES       => ['code' => '20201', 'name' => 'ACCRUED EXPENSES', 'group' => 'Liabilities', 'sub_group' => 'Current Liabilities', 'type' => 'credit'],
            self::ACCRUED_WAGES          => ['code' => '20202', 'name' => 'ACCRUED WAGES', 'group' => 'Liabilities', 'sub_group' => 'Current Liabilities', 'type' => 'credit'],
            self::TAXES_PAYABLE          => ['code' => '20301', 'name' => 'TAXES PAYABLE', 'group' => 'Liabilities', 'sub_group' => 'Current Liabilities', 'type' => 'credit'],
            self::VAT_PAYABLE            => ['code' => '20302', 'name' => 'VAT PAYABLE', 'group' => 'Liabilities', 'sub_group' => 'Current Liabilities', 'type' => 'credit'],
            self::UNEARNED_REVENUE       => ['code' => '20401', 'name' => 'UNEARNED REVENUE', 'group' => 'Liabilities', 'sub_group' => 'Current Liabilities', 'type' => 'credit'],

            // Equity (3)
            self::PAID_IN_CAPITAL        => ['code' => '30101', 'name' => 'PAID-IN CAPITAL', 'group' => 'Equity', 'sub_group' => 'Owner Equity', 'type' => 'credit'],
            self::RETAINED_EARNINGS      => ['code' => '30102', 'name' => 'RETAINED EARNINGS', 'group' => 'Equity', 'sub_group' => 'Owner Equity', 'type' => 'credit'],
            self::CURRENT_YEAR_EARNINGS  => ['code' => '30103', 'name' => 'CURRENT YEAR EARNINGS', 'group' => 'Equity', 'sub_group' => 'Owner Equity', 'type' => 'credit'],

            // Revenue (10)
            self::REV_OCEAN              => ['code' => '40101', 'name' => 'OCEAN FREIGHT REVENUE', 'group' => 'Revenue', 'sub_group' => 'Operating Revenue', 'type' => 'credit'],
            self::REV_AIR                => ['code' => '40102', 'name' => 'AIR FREIGHT REVENUE', 'group' => 'Revenue', 'sub_group' => 'Operating Revenue', 'type' => 'credit'],
            self::REV_TRUCKING           => ['code' => '40103', 'name' => 'TRUCKING REVENUE', 'group' => 'Revenue', 'sub_group' => 'Operating Revenue', 'type' => 'credit'],
            self::REV_WAREHOUSING        => ['code' => '40104', 'name' => 'WAREHOUSING REVENUE', 'group' => 'Revenue', 'sub_group' => 'Operating Revenue', 'type' => 'credit'],
            self::REV_COMMISSION         => ['code' => '40105', 'name' => 'COMMISSION REVENUE', 'group' => 'Revenue', 'sub_group' => 'Operating Revenue', 'type' => 'credit'],
            self::REV_HANDLING           => ['code' => '40106', 'name' => 'HANDLING FEE REVENUE', 'group' => 'Revenue', 'sub_group' => 'Operating Revenue', 'type' => 'credit'],
            self::REV_DOCUMENTATION      => ['code' => '40107', 'name' => 'DOCUMENTATION FEE REVENUE', 'group' => 'Revenue', 'sub_group' => 'Operating Revenue', 'type' => 'credit'],
            self::REV_CUSTOMS            => ['code' => '40108', 'name' => 'CUSTOMS BROKERAGE REVENUE', 'group' => 'Revenue', 'sub_group' => 'Operating Revenue', 'type' => 'credit'],
            self::REV_INSURANCE          => ['code' => '40109', 'name' => 'INSURANCE REVENUE', 'group' => 'Revenue', 'sub_group' => 'Operating Revenue', 'type' => 'credit'],
            self::REV_OTHER              => ['code' => '40110', 'name' => 'OTHER REVENUE', 'group' => 'Revenue', 'sub_group' => 'Operating Revenue', 'type' => 'credit'],

            // Expenses (16)
            self::COST_OCEAN             => ['code' => '50101', 'name' => 'OCEAN FREIGHT COST', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::COST_AIR               => ['code' => '50102', 'name' => 'AIR FREIGHT COST', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::COST_TRUCKING          => ['code' => '50103', 'name' => 'TRUCKING COST', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::COST_WAREHOUSING       => ['code' => '50104', 'name' => 'WAREHOUSING COST', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::COST_CARRIER           => ['code' => '50105', 'name' => 'CARRIER CHARGES', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::COST_CUSTOMS           => ['code' => '50106', 'name' => 'CUSTOMS DUTIES & TAXES', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::COST_INSURANCE         => ['code' => '50107', 'name' => 'INSURANCE EXPENSE', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::EXP_RENT               => ['code' => '50108', 'name' => 'OFFICE RENT', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::EXP_SALARIES           => ['code' => '50109', 'name' => 'SALARIES & WAGES', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::EXP_UTILITIES          => ['code' => '50110', 'name' => 'UTILITIES', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::EXP_TELECOM            => ['code' => '50111', 'name' => 'TELECOMMUNICATION', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::EXP_TRAVEL             => ['code' => '50112', 'name' => 'TRAVEL & ENTERTAINMENT', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::EXP_PROFESSIONAL       => ['code' => '50113', 'name' => 'PROFESSIONAL FEES', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::EXP_BANK_CHARGES       => ['code' => '50114', 'name' => 'BANK CHARGES', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::EXP_DEPRECIATION       => ['code' => '50115', 'name' => 'DEPRECIATION EXPENSE', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
            self::EXP_OTHER              => ['code' => '50116', 'name' => 'OTHER EXPENSE', 'group' => 'Expenses', 'sub_group' => 'Operating Expenses', 'type' => 'debit'],
        ];
    }
}

