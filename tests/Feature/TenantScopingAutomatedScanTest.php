<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Company;
use App\Services\BankService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;

class TenantScopingAutomatedScanTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $dbName = 'freightX_audit';
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => $dbName,
        ]);
        DB::purge('sqlite');
        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    public function test_bank_service_strictly_isolates_by_tenant_company(): void
    {
        $tenantA = Company::create(['name' => 'Tenant A Security Test']);
        $tenantB = Company::create(['name' => 'Tenant B Security Test']);

        // Insert bank for Tenant A
        $bankAId = DB::table('banks')->insertGetId([
            'company_id' => $tenantA->id,
            'bank_name' => 'Tenant A National Bank',
            'is_default_invoice_bank' => true,
            'is_active' => true,
            'display_information' => 'Tenant A Wire Instructions 1111',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Insert bank for Tenant B
        $bankBId = DB::table('banks')->insertGetId([
            'company_id' => $tenantB->id,
            'bank_name' => 'Tenant B International Bank',
            'is_default_invoice_bank' => true,
            'is_active' => true,
            'display_information' => 'Tenant B Wire Instructions 2222',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = new BankService();

        // 1. Tenant A fetching default invoice bank must ONLY receive Tenant A's bank
        $defaultA = $service->getDefaultInvoiceBank($tenantA->id);
        $this->assertNotNull($defaultA);
        $this->assertEquals($bankAId, $defaultA->id);
        $this->assertEquals($tenantA->id, $defaultA->company_id);

        // 2. Tenant B fetching default invoice bank must ONLY receive Tenant B's bank
        $defaultB = $service->getDefaultInvoiceBank($tenantB->id);
        $this->assertNotNull($defaultB);
        $this->assertEquals($bankBId, $defaultB->id);
        $this->assertEquals($tenantB->id, $defaultB->company_id);

        // 3. Cross-tenant display info probe: Tenant B trying to fetch Tenant A's bank details must be blocked
        $crossInfo = $service->getBankDisplayInfo($bankAId, $tenantB->id);
        $this->assertNull($crossInfo, 'Cross-tenant probe must return null to prevent data leakage');
    }

    public function test_automated_codebase_scanner_finds_no_unscoped_tenant_queries_in_tenant_controllers(): void
    {
        $tables = DB::select('SHOW TABLES');
        $dbName = DB::getDatabaseName();
        $prop = 'Tables_in_' . $dbName;
        $tenantTables = [];
        foreach ($tables as $t) {
            $tableName = $t->$prop;
            if (Schema::hasColumn($tableName, 'company_id')) {
                $tenantTables[$tableName] = true;
            }
        }

        $controllerDir = app_path('Http/Controllers');
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($controllerDir));

        $violations = [];

        foreach ($files as $file) {
            if ($file->isDir() || $file->getExtension() !== 'php') continue;
            $filePath = $file->getRealPath();
            $relPath = str_replace(base_path() . '/', '', $filePath);

            // Skip SuperAdmin controllers as they are platform-wide by architecture
            if (str_contains($relPath, 'SuperAdmin/')) {
                continue;
            }

            $content = file_get_contents($filePath);

            if (preg_match_all('/(?:\\\\Illuminate\\\\Support\\\\Facades\\\\)?DB::table\(\s*[\x27\x22]([a-zA-Z0-9_]+)[\x27\x22]\s*\)([^;]+);/s', $content, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[1] as $idx => $match) {
                    $tableName = $match[0];
                    $chain = $matches[2][$idx][0];
                    $offset = $matches[0][$idx][1];

                    if (isset($tenantTables[$tableName])) {
                        if (!str_contains($chain, 'company_id')) {
                            // If this is an insert/insertGetId passing an array variable, check if company_id is assigned in the payload
                            if (preg_match('/->(?:insert|insertGetId)\s*\(\s*\$([a-zA-Z0-9_]+)\s*\)/', $chain, $varMatch)) {
                                $precedingCode = substr($content, max(0, $offset - 1500), 1500);
                                if (str_contains($precedingCode, "'company_id'") || str_contains($precedingCode, '"company_id"')) {
                                    continue;
                                }
                            }

                            $line = substr_count(substr($content, 0, $offset), PHP_EOL) + 1;
                            $snippet = preg_replace('/\s+/', ' ', trim($matches[0][$idx][0]));
                            $violations[] = "{$relPath}:{$line} Table '{$tableName}' query lacks company_id constraint: {$snippet}";
                        }
                    }
                }
            }
        }

        $this->assertEmpty($violations, "Found unscoped tenant queries in tenant controllers:\n" . implode("\n", $violations));
    }
}
