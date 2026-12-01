<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\TradePartner;
use App\Models\Invoice;
use App\Models\Currency;
use App\Models\Office;
use Illuminate\Support\Facades\DB;

class GaExpenseMultiTenantTradePartnerTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $user1;
    protected $user2;
    protected $partner1;
    protected $partner2;
    protected $currency;
    protected $office1;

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

        $this->company1 = Company::firstOrCreate(
            ['name' => 'Company One GA Expense'],
            ['subdomain' => 'c1ga', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two GA Expense'],
            ['subdomain' => 'c2ga', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'admin_c1_ga@fms.com'],
            [
                'name' => 'Admin C1 GA',
                'password' => bcrypt('password123'),
                'company_id' => $this->company1->id,
                'status' => 'Enable',
            ]
        );
        $this->user1->update(['company_id' => $this->company1->id, 'status' => 'Enable']);

        $this->user2 = User::firstOrCreate(
            ['email' => 'admin_c2_ga@fms.com'],
            [
                'name' => 'Admin C2 GA',
                'password' => bcrypt('password123'),
                'company_id' => $this->company2->id,
                'status' => 'Enable',
            ]
        );
        $this->user2->update(['company_id' => $this->company2->id, 'status' => 'Enable']);

        $this->partner1 = TradePartner::withoutTenant()->firstOrCreate(
            ['code' => 'VEND-C1-' . uniqid()],
            [
                'name' => 'Vendor of Company 1 ' . uniqid(),
                'type' => 'VENDOR',
                'company_id' => $this->company1->id,
            ]
        );

        $this->partner2 = TradePartner::withoutTenant()->firstOrCreate(
            ['code' => 'VEND-C2-' . uniqid()],
            [
                'name' => 'Vendor of Company 2 ' . uniqid(),
                'type' => 'VENDOR',
                'company_id' => $this->company2->id,
            ]
        );

        $this->currency = Currency::firstOrCreate(
            ['code' => 'USD'],
            ['name' => 'US Dollar', 'exchange_rate' => 1.0]
        );

        $this->office1 = Office::firstOrCreate(
            ['name' => 'GA Office 1'],
            ['code' => 'GA1', 'is_active' => true]
        );
    }

    public function test_ga_expense_create_dropdown_only_contains_current_tenant_trade_partners()
    {
        $res = $this->actingAs($this->user1)
            ->get(route('accounting.ga-expense.create'));

        $res->assertStatus(200);
        $tradePartners = $res->viewData('tradePartners');
        $partnerIds = $tradePartners->pluck('id')->toArray();

        $this->assertContains($this->partner1->id, $partnerIds);
        $this->assertNotContains($this->partner2->id, $partnerIds);
    }

    public function test_creating_ga_expense_with_other_tenant_trade_partner_is_rejected()
    {
        // User 1 tries to submit a G&A expense with bill_to_id belonging to Company 2
        $res = $this->actingAs($this->user1)
            ->postJson(route('accounting.ga-expense.store'), [
                'type' => 'AP',
                'invoice_date' => now()->format('Y-m-d'),
                'bill_to_id' => $this->partner2->id,
                'currency_id' => $this->currency->id,
                'office_id' => $this->office1->id,
                'total_amount' => 1250.00,
            ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['bill_to_id']);
    }

    public function test_creating_ga_expense_with_own_tenant_trade_partner_succeeds()
    {
        $res = $this->actingAs($this->user1)
            ->postJson(route('accounting.ga-expense.store'), [
                'type' => 'AP',
                'invoice_date' => now()->format('Y-m-d'),
                'bill_to_id' => $this->partner1->id,
                'currency_id' => $this->currency->id,
                'office_id' => $this->office1->id,
                'total_amount' => 500.00,
            ]);

        $res->assertStatus(200)
            ->assertJson(['success' => true]);

        $created = Invoice::withoutTenant()
            ->where('company_id', $this->company1->id)
            ->where('bill_to_id', $this->partner1->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($created);
        $this->assertEquals($this->company1->id, $created->company_id);
    }

    public function test_cross_tenant_ga_expense_access_is_blocked()
    {
        $c2Expense = Invoice::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'type' => 'AP',
            'invoice_no' => 'GA-C2-' . uniqid(),
            'invoice_date' => now()->format('Y-m-d'),
            'bill_to_id' => $this->partner2->id,
            'currency_id' => $this->currency->id,
            'total_amount' => 700.00,
            'paid_amount' => 0,
            'balance_amount' => 700.00,
            'status' => 'DRAFT',
            'verification_status' => 'Pending Verification',
        ]);

        // User 1 cannot edit User 2's G&A expense
        $resEdit = $this->actingAs($this->user1)
            ->get(route('accounting.ga-expense.edit', $c2Expense->id));
        $resEdit->assertStatus(404);

        // User 1 cannot duplicate User 2's G&A expense
        $resDup = $this->actingAs($this->user1)
            ->get(route('accounting.ga-expense.duplicate', $c2Expense->id));
        $resDup->assertStatus(404);
    }
}
