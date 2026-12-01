<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\Office;
use App\Models\AirBooking;
use App\Models\OceanBooking;
use App\Models\WorkOrder;
use App\Models\WarehouseReceipt;
use App\Models\Quotation;
use App\Models\HblTemplate;

class OperationalDocumentMultiTenantUniquenessTest extends TestCase
{
    protected $company1;
    protected $company2;
    protected $user1;
    protected $user2;
    protected $office;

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

        $this->company1 = Company::firstOrCreate(
            ['name' => 'Company One Test'],
            ['subdomain' => 'c1test', 'status' => 'active']
        );

        $this->company2 = Company::firstOrCreate(
            ['name' => 'Company Two Test'],
            ['subdomain' => 'c2test', 'status' => 'active']
        );

        $this->user1 = User::firstOrCreate(
            ['email' => 'tenant1_ops@fms.com'],
            [
                'name' => 'Tenant 1 Ops',
                'company_id' => $this->company1->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'password' => bcrypt('password'),
            ]
        );
        $this->user1->company_id = $this->company1->id;
        $this->user1->status = 'Enable';
        $this->user1->save();

        $this->user2 = User::firstOrCreate(
            ['email' => 'tenant2_ops@fms.com'],
            [
                'name' => 'Tenant 2 Ops',
                'company_id' => $this->company2->id,
                'role' => 'Admin',
                'status' => 'Enable',
                'password' => bcrypt('password'),
            ]
        );
        $this->user2->company_id = $this->company2->id;
        $this->user2->status = 'Enable';
        $this->user2->save();

        $this->office = Office::firstOrCreate(
            ['code' => 'TEST_OFFICE'],
            ['name' => 'Test Office', 'is_active' => true]
        );
    }

    public function test_two_companies_can_use_the_same_air_booking_number()
    {
        $bookingNo = 'AB-COLLIDE-' . uniqid();

        $b1 = AirBooking::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'booking_no' => $bookingNo,
            'booking_date' => now()->toDateString(),
            'office_id' => $this->office->id,
        ]);

        $b2 = AirBooking::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'booking_no' => $bookingNo,
            'booking_date' => now()->toDateString(),
            'office_id' => $this->office->id,
        ]);

        try {
            $this->assertEquals($bookingNo, $b1->booking_no);
            $this->assertEquals($bookingNo, $b2->booking_no);
            $this->assertNotEquals($b1->company_id, $b2->company_id);

            $this->assertDatabaseHas('air_bookings', ['id' => $b1->id, 'company_id' => $this->company1->id, 'booking_no' => $bookingNo]);
            $this->assertDatabaseHas('air_bookings', ['id' => $b2->id, 'company_id' => $this->company2->id, 'booking_no' => $bookingNo]);
        } finally {
            $b1->forceDelete();
            $b2->forceDelete();
        }
    }

    public function test_two_companies_can_use_the_same_ocean_booking_number()
    {
        $bookingNo = 'OB-COLLIDE-' . uniqid();

        $b1 = OceanBooking::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'booking_no' => $bookingNo,
            'booking_date' => now()->toDateString(),
            'office_id' => $this->office->id,
        ]);

        $b2 = OceanBooking::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'booking_no' => $bookingNo,
            'booking_date' => now()->toDateString(),
            'office_id' => $this->office->id,
        ]);

        try {
            $this->assertEquals($bookingNo, $b1->booking_no);
            $this->assertEquals($bookingNo, $b2->booking_no);
            $this->assertNotEquals($b1->company_id, $b2->company_id);

            $this->assertDatabaseHas('ocean_bookings', ['id' => $b1->id, 'company_id' => $this->company1->id, 'booking_no' => $bookingNo]);
            $this->assertDatabaseHas('ocean_bookings', ['id' => $b2->id, 'company_id' => $this->company2->id, 'booking_no' => $bookingNo]);
        } finally {
            $b1->forceDelete();
            $b2->forceDelete();
        }
    }

    public function test_two_companies_can_use_the_same_work_order_number()
    {
        $woNo = 'WO-COLLIDE-' . uniqid();

        $wo1 = WorkOrder::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'work_order_no' => $woNo,
            'workable_type' => 'App\Models\AirBooking',
            'workable_id' => 1,
            'status' => 'PENDING',
        ]);

        $wo2 = WorkOrder::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'work_order_no' => $woNo,
            'workable_type' => 'App\Models\AirBooking',
            'workable_id' => 1,
            'status' => 'PENDING',
        ]);

        try {
            $this->assertEquals($woNo, $wo1->work_order_no);
            $this->assertEquals($woNo, $wo2->work_order_no);
            $this->assertNotEquals($wo1->company_id, $wo2->company_id);

            $this->assertDatabaseHas('work_orders', ['id' => $wo1->id, 'company_id' => $this->company1->id, 'work_order_no' => $woNo]);
            $this->assertDatabaseHas('work_orders', ['id' => $wo2->id, 'company_id' => $this->company2->id, 'work_order_no' => $woNo]);
        } finally {
            $wo1->forceDelete();
            $wo2->forceDelete();
        }
    }

    public function test_two_companies_can_use_the_same_warehouse_receipt_number()
    {
        $receiptNo = 'WR-COLLIDE-' . uniqid();

        $wr1 = WarehouseReceipt::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'receipt_no' => $receiptNo,
            'receipt_date' => now()->toDateString(),
            'office_id' => $this->office->id,
        ]);

        $wr2 = WarehouseReceipt::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'receipt_no' => $receiptNo,
            'receipt_date' => now()->toDateString(),
            'office_id' => $this->office->id,
        ]);

        try {
            $this->assertEquals($receiptNo, $wr1->receipt_no);
            $this->assertEquals($receiptNo, $wr2->receipt_no);
            $this->assertNotEquals($wr1->company_id, $wr2->company_id);

            $this->assertDatabaseHas('warehouse_receipts', ['id' => $wr1->id, 'company_id' => $this->company1->id, 'receipt_no' => $receiptNo]);
            $this->assertDatabaseHas('warehouse_receipts', ['id' => $wr2->id, 'company_id' => $this->company2->id, 'receipt_no' => $receiptNo]);
        } finally {
            $wr1->forceDelete();
            $wr2->forceDelete();
        }
    }

    public function test_two_companies_can_use_the_same_quotation_number()
    {
        $quoteNo = 'QT-COLLIDE-' . uniqid();

        $q1 = Quotation::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'quote_no' => $quoteNo,
            'quote_date' => now()->toDateString(),
            'status' => 'DRAFT',
        ]);

        $q2 = Quotation::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'quote_no' => $quoteNo,
            'quote_date' => now()->toDateString(),
            'status' => 'DRAFT',
        ]);

        try {
            $this->assertEquals($quoteNo, $q1->quote_no);
            $this->assertEquals($quoteNo, $q2->quote_no);
            $this->assertNotEquals($q1->company_id, $q2->company_id);

            $this->assertDatabaseHas('quotations', ['id' => $q1->id, 'company_id' => $this->company1->id, 'quote_no' => $quoteNo]);
            $this->assertDatabaseHas('quotations', ['id' => $q2->id, 'company_id' => $this->company2->id, 'quote_no' => $quoteNo]);
        } finally {
            $q1->forceDelete();
            $q2->forceDelete();
        }
    }

    public function test_two_companies_can_use_the_same_hbl_template_name()
    {
        $tplName = 'Template-' . uniqid();

        $t1 = HblTemplate::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'name' => $tplName,
            'title' => 'Standard Form',
            'content' => '<p>Template Content</p>',
            'is_active' => true,
        ]);

        $t2 = HblTemplate::withoutTenant()->create([
            'company_id' => $this->company2->id,
            'name' => $tplName,
            'title' => 'Standard Form',
            'content' => '<p>Template Content</p>',
            'is_active' => true,
        ]);

        try {
            $this->assertEquals($tplName, $t1->name);
            $this->assertEquals($tplName, $t2->name);
            $this->assertNotEquals($t1->company_id, $t2->company_id);

            $this->assertDatabaseHas('hbl_templates', ['id' => $t1->id, 'company_id' => $this->company1->id, 'name' => $tplName]);
            $this->assertDatabaseHas('hbl_templates', ['id' => $t2->id, 'company_id' => $this->company2->id, 'name' => $tplName]);
        } finally {
            $t1->forceDelete();
            $t2->forceDelete();
        }
    }

    public function test_same_company_duplicate_air_booking_is_rejected_by_validation()
    {
        $bookingNo = 'AB-DUP-' . uniqid();

        $b = AirBooking::withoutTenant()->create([
            'company_id' => $this->company1->id,
            'booking_no' => $bookingNo,
            'booking_date' => now()->toDateString(),
            'office_id' => $this->office->id,
        ]);

        try {
            // Attempt duplicate in same company via controller should fail validation
            $response = $this->actingAs($this->user1)->post(route('air-bookings.store'), [
                'booking_no' => $bookingNo,
                'booking_date' => now()->toDateString(),
            ]);

            $response->assertSessionHasErrors('booking_no');
        } finally {
            $b->forceDelete();
        }
    }
}
