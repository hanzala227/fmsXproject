<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\TradePartner;
use App\Models\AiSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\AiExtractionController;
use App\Services\AiExtractionService;
use App\Services\FrexoAiCreditService;

class FrexoPhase1SecurityAndLeakRemediationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') === 'sqlite' || config('database.connections.mysql.database') === ':memory:') {
            config([
                'database.default' => 'mysql',
                'database.connections.mysql.database' => 'freightX2.0',
            ]);
            DB::purge('sqlite');
            DB::purge('mysql');
            DB::reconnect('mysql');
        }
    }

    /**
     * Test 1: getOrCreateTradePartner strictly isolates by company_id,
     * never leaks a cross-tenant partner, never creates junk records on unmatched strings,
     * and never attaches an arbitrary TradePartner::first() fallback.
     */
    public function test_get_or_create_trade_partner_strict_isolation_and_no_auto_create()
    {
        $companyA = Company::firstOrCreate(['id' => 1], ['name' => 'Company A']);
        $companyB = Company::firstOrCreate(['id' => 2], ['name' => 'Company B']);

        // Create a trade partner belonging exclusively to Company B
        $partnerB = TradePartner::firstOrCreate(
            ['company_id' => $companyB->id, 'name' => 'Exclusive Company B Carrier Ltd'],
            ['type' => 'CARRIER', 'code' => 'ECB-99', 'status' => 'BUSINESS']
        );

        // Authenticate as a user from Company A
        $userA = User::where('company_id', $companyA->id)->first() ?? User::factory()->create(['company_id' => $companyA->id]);
        $this->actingAs($userA);

        $controller = app(AiExtractionController::class);
        $method = new \ReflectionMethod(AiExtractionController::class, 'getOrCreateTradePartner');
        $method->setAccessible(true);

        $initialPartnerCount = TradePartner::count();

        // 1. Searching for Company B's partner from Company A MUST return null (NO cross-tenant leak)
        $resolvedId = $method->invoke($controller, 'Exclusive Company B Carrier Ltd');
        $this->assertNull($resolvedId, 'Cross-tenant leak detected: partner from company B was returned to company A!');

        // 2. Searching for a non-existent OCR typo string MUST return null (NO auto-create)
        $typoResolvedId = $method->invoke($controller, 'MED1TERRANEAN SH1PPING C0 TYPO XYZ');
        $this->assertNull($typoResolvedId, 'Auto-create detected: system generated a junk partner instead of returning null!');

        // 3. Confirm trade_partners table count did not increase (Zero CRM pollution)
        $finalPartnerCount = TradePartner::count();
        $this->assertEquals($initialPartnerCount, $finalPartnerCount, 'TradePartner record was unexpectedly created!');

        // 4. Searching for Company A's own partner DOES resolve correctly
        $partnerA = TradePartner::firstOrCreate(
            ['company_id' => $companyA->id, 'name' => 'Company A Valid Partner Corp'],
            ['type' => 'AGENT', 'code' => 'CVA-01', 'status' => 'BUSINESS']
        );
        $resolvedOwnId = $method->invoke($controller, 'Company A Valid Partner Corp');
        $this->assertEquals($partnerA->id, $resolvedOwnId, 'Own tenant trade partner failed to resolve.');
    }

    /**
     * Test 2: Reproduce and execute the cross-tenant integrity audit query.
     * Asserts ZERO cross-tenant links across all operational and shipment tables.
     */
    public function test_cross_tenant_audit_query_returns_zero_leaks()
    {
        $auditSqlPath = database_path('queries/audit_trade_partner_cross_tenant_leaks.sql');
        $this->assertFileExists($auditSqlPath);

        $sql = file_get_contents($auditSqlPath);
        $results = DB::select($sql);

        $this->assertEmpty($results, 'Cross-tenant partner linkages found in database: ' . json_encode($results));
    }

    /**
     * Test 3: Verify AiSetting base_url points to the official Google OpenAI-compatible endpoint.
     */
    public function test_ai_settings_endpoint_is_official_google_url()
    {
        $settings = AiSetting::current();
        $this->assertNotNull($settings, 'AiSetting record not found');
        $this->assertEquals('https://generativelanguage.googleapis.com/v1beta/openai', $settings->base_url);
        $this->assertEquals('gemini-3.5-flash-lite', $settings->model_name);
    }

    /**
     * Test 4: Verify dynamic pdftoppm binary resolution returns executable path or null gracefully.
     */
    public function test_dynamic_pdftoppm_binary_resolution()
    {
        $path1 = AiExtractionService::getPdftoppmPath();
        $path2 = \App\Services\FrexoAi\Pipeline\Stage1IngestClassify::getPdftoppmPath();

        $this->assertEquals($path1, $path2);
        if ($path1 !== null) {
            $this->assertFileExists($path1);
            $this->assertTrue(is_executable($path1));
        }
    }
}
