<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Company;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\OceanExport;
use App\Models\TradePartner;
use App\Models\User;
use Tests\TestCase;

class ShipmentDeletionGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') === 'sqlite' || config('database.connections.mysql.database') === ':memory:') {
            config([
                'database.default' => 'mysql',
                'database.connections.mysql.database' => 'freightX2.0',
            ]);
            \Illuminate\Support\Facades\DB::purge('sqlite');
            \Illuminate\Support\Facades\DB::purge('mysql');
            \Illuminate\Support\Facades\DB::reconnect('mysql');
        }
    }

    public function test_cannot_delete_shipment_with_invoiced_charges()
    {
        $company = Company::firstOrCreate(['name' => 'Guard Test Logistics'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'guard_tester@example.com'], [
            'name' => 'Guard Tester',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $unique = uniqid();
        $shipment = OceanExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'EXP-GUARD-' . $unique,
            'booking_no' => 'BK-GUARD-' . $unique,
        ]);

        $partner = TradePartner::firstOrCreate(['name' => 'Guard Shipper'], [
            'code' => 'G-SHIP-' . $unique,
            'company_id' => $company->id,
        ]);

        $curr = Currency::first() ?? Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'exchange_rate' => 1.0]);

        $charge = Charge::withoutTenant()->create([
            'company_id' => $company->id,
            'chargeable_type' => OceanExport::class,
            'chargeable_id' => $shipment->id,
            'bill_to_id' => $partner->id,
            'currency_id' => $curr->id,
            'type' => 'AR',
            'amount' => 1500.0,
            'is_invoiced' => 1,
            'invoice_no' => 'INV-TEST-001',
        ]);

        try {
            // Attempting to delete via JSON should be blocked with 403
            $jsonResponse = $this->actingAs($user)->deleteJson(route('ocean-export.destroy', $shipment->id));
            $jsonResponse->assertStatus(403);
            $jsonResponse->assertJsonFragment(['success' => false]);

            // Attempting to delete via standard web request should redirect with error flash message
            $webResponse = $this->actingAs($user)->delete(route('ocean-export.destroy', $shipment->id));
            $webResponse->assertRedirect(route('ocean-export.index'));
            $webResponse->assertSessionHas('error');

            // Attempting model delete directly should throw Exception
            $exceptionThrown = false;
            try {
                $shipment->delete();
            } catch (\Exception $e) {
                $exceptionThrown = true;
                $this->assertStringContainsString('Active invoices or billed charges exist', $e->getMessage());
            }
            $this->assertTrue($exceptionThrown, 'Expected Exception was not thrown when deleting an invoiced shipment.');

            // Verify shipment still exists in database
            $this->assertDatabaseHas('ocean_exports', ['id' => $shipment->id]);
        } finally {
            $charge->forceDelete();
            $shipment->forceDelete();
        }
    }

    public function test_can_delete_un_invoiced_shipment_and_charges_are_cascade_cleaned()
    {
        $company = Company::firstOrCreate(['name' => 'Guard Test Logistics'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'guard_tester@example.com'], [
            'name' => 'Guard Tester',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $unique = uniqid();
        $shipment = OceanExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'EXP-DEL-' . $unique,
            'booking_no' => 'BK-DEL-' . $unique,
        ]);

        $partner = TradePartner::firstOrCreate(['name' => 'Guard Shipper'], [
            'code' => 'G-SHIP-' . $unique,
            'company_id' => $company->id,
        ]);

        $curr = Currency::first() ?? Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'exchange_rate' => 1.0]);

        $charge = Charge::withoutTenant()->create([
            'company_id' => $company->id,
            'chargeable_type' => OceanExport::class,
            'chargeable_id' => $shipment->id,
            'bill_to_id' => $partner->id,
            'currency_id' => $curr->id,
            'type' => 'AR',
            'amount' => 500.0,
            'is_invoiced' => 0,
        ]);

        // Attempting to delete via HTTP should succeed
        $response = $this->actingAs($user)->delete(route('ocean-export.destroy', $shipment->id));
        $response->assertRedirect(route('ocean-export.index'));

        // Verify child charge was cascade soft-deleted and no active orphan remains
        $this->assertSoftDeleted('charges', ['id' => $charge->id]);

        // Clean up soft-deleted records
        $charge->forceDelete();
        $shipment->forceDelete();
    }

    public function test_bulk_delete_blocked_when_any_shipment_is_invoiced()
    {
        $company = Company::firstOrCreate(['name' => 'Guard Test Logistics'], ['status' => 'active']);
        $user = User::firstOrCreate(['email' => 'guard_tester@example.com'], [
            'name' => 'Guard Tester',
            'password' => bcrypt('password123'),
            'company_id' => $company->id,
            'role' => 'Admin',
            'status' => 'Enable',
        ]);
        $user->status = 'Enable';
        $user->save();

        $u1 = uniqid();
        $u2 = uniqid();

        $s1 = OceanExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'EXP-B1-' . $u1,
            'booking_no' => 'BK-B1-' . $u1,
        ]);

        $s2 = OceanExport::withoutTenant()->create([
            'company_id' => $company->id,
            'file_no'    => 'EXP-B2-' . $u2,
            'booking_no' => 'BK-B2-' . $u2,
        ]);

        $partner = TradePartner::firstOrCreate(['name' => 'Guard Shipper'], [
            'code' => 'G-SHIP-' . $u1,
            'company_id' => $company->id,
        ]);

        $curr = Currency::first() ?? Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'exchange_rate' => 1.0]);

        // s2 has an invoiced charge
        $charge = Charge::withoutTenant()->create([
            'company_id' => $company->id,
            'chargeable_type' => OceanExport::class,
            'chargeable_id' => $s2->id,
            'bill_to_id' => $partner->id,
            'currency_id' => $curr->id,
            'type' => 'AR',
            'amount' => 1200.0,
            'is_invoiced' => 1,
            'invoice_no' => 'INV-TEST-B2',
        ]);

        try {
            $response = $this->actingAs($user)->postJson(route('ocean-export.bulk-delete'), [
                'ids' => [$s1->id, $s2->id],
            ]);

            $response->assertStatus(403);
            $response->assertJsonFragment(['success' => false]);

            // Both shipments must still exist in DB due to transaction rollback
            $this->assertDatabaseHas('ocean_exports', ['id' => $s1->id]);
            $this->assertDatabaseHas('ocean_exports', ['id' => $s2->id]);
        } finally {
            $charge->forceDelete();
            $s1->forceDelete();
            $s2->forceDelete();
        }
    }
}
