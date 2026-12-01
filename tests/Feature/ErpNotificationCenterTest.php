<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OceanImport;
use App\Models\UserSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

class ErpNotificationCenterTest extends TestCase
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

    public function test_unauthenticated_user_cannot_access_notifications_api()
    {
        $response = $this->getJson('/api/notifications');
        $response->assertStatus(401);
    }

    public function test_authenticated_staff_can_fetch_operational_notifications()
    {
        $company = Company::create(['name' => 'Notif Test Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        $response = $this->actingAs($user)->getJson('/api/notifications');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'total_count',
            'unread_count',
            'counts' => ['all', 'approvals', 'shipments', 'system'],
            'notifications',
        ]);
        $this->assertTrue($response->json('success'));
    }

    public function test_staff_can_mark_single_notification_as_read()
    {
        $company = Company::create(['name' => 'Notif Read Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        $currency = \App\Models\Currency::firstOrCreate(
            ['code' => 'USD'],
            ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1.0]
        );

        // Create an unapproved G&A expense so we have guaranteed notifications
        Invoice::create([
            'company_id' => $user->company_id,
            'currency_id' => $currency->id,
            'type' => 'AP',
            'invoice_no' => 'TEST-GA-' . uniqid(),
            'invoice_date' => now()->toDateString(),
            'total_amount' => 150.00,
            'status' => 'DRAFT',
            'verification_status' => 'Pending Verification',
            'exchange_rate' => 1.0,
        ]);

        $initial = $this->actingAs($user)->getJson('/api/notifications');
        $initial->assertStatus(200);
        $this->assertGreaterThan(0, $initial->json('total_count'));

        $firstId = $initial->json('notifications.0.id');
        $this->assertNotEmpty($firstId);

        // Mark as read
        $markResponse = $this->actingAs($user)->postJson('/api/notifications/mark-read', [
            'id' => $firstId,
        ]);
        $markResponse->assertStatus(200);
        $markResponse->assertJson(['success' => true]);

        // Verify unread count decreased or item is marked as read
        $after = $this->actingAs($user)->getJson('/api/notifications');
        $firstItem = collect($after->json('notifications'))->firstWhere('id', $firstId);
        $this->assertNotNull($firstItem);
        $this->assertTrue($firstItem['is_read']);
    }

    public function test_staff_can_mark_all_notifications_as_read()
    {
        $company = Company::create(['name' => 'Notif MarkAll Co ' . uniqid(), 'status' => 'active']);
        $user = User::factory()->create(['company_id' => $company->id]);

        // Mark all as read
        $markAll = $this->actingAs($user)->postJson('/api/notifications/mark-all-read');
        $markAll->assertStatus(200);
        $markAll->assertJson(['success' => true]);

        // After mark-all, unread_count must be 0
        $after = $this->actingAs($user)->getJson('/api/notifications');
        $this->assertEquals(0, $after->json('unread_count'));
    }

    public function test_navbar_blade_component_renders_dynamic_notification_bell()
    {
        $company = Company::firstOrCreate(['subdomain' => 'erp-test'], ['name' => 'ERP Test Corp', 'status' => 'active']);
        $user = User::factory()->create(['role' => 'Admin', 'company_id' => $company->id]);

        $response = $this->actingAs($user)->get('/settings/general');
        $response->assertStatus(200);
        $response->assertSee('erpNotificationCenter()', false);
        $response->assertSee('Activity & Notifications', false);
        $response->assertSee('unreadCount > 0', false);
    }
}
