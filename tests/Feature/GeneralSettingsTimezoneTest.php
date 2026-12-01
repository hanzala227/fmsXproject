<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeneralSettingsTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::create([
            'name' => 'TransGlobal Logistics Ltd',
            'legal_name' => 'TransGlobal Logistics International Co.',
            'code' => 'TGL',
            'country' => 'Bangladesh',
            'email' => 'info@transglobal.com',
            'phone' => '+880 2 9876543',
            'address' => 'House 12, Road 5, Mirpur-11, Dhaka',
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);

        $this->adminUser = User::factory()->create([
            'company_id' => $this->company->id,
            'role' => 'Admin',
            'email_verified_at' => now(),
        ]);
    }

    public function test_general_settings_page_is_displayed_with_timezone_dropdown(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('settings.general'));
        
        $response->assertOk();
        $response->assertSee('General Configuration', false);
        $response->assertSee('System Timezone');
        $response->assertSee('name="timezone"', false);
        $response->assertSee('Asia/Dhaka');
        $response->assertSee('Asia/Karachi');
        $response->assertSee('Asia/Dubai');
        $response->assertSee('UTC');
    }

    public function test_general_settings_can_update_timezone_and_company_profile(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('settings.general.update'), [
            'name' => 'TransGlobal Freight Solutions',
            'legal_name' => 'TransGlobal Freight Corp',
            'timezone' => 'Asia/Karachi',
            'base_currency' => 'USD',
            'date_format' => 'Y-m-d',
            'email' => 'admin@transglobal.com',
            'phone' => '+92 21 34567890',
            'country' => 'Pakistan',
            'address' => 'Main Clifton Road, Karachi',
        ]);

        $response->assertRedirect(route('settings.general'));
        $response->assertSessionHas('success');

        $this->company->refresh();
        $this->assertSame('Asia/Karachi', $this->company->timezone);
        $this->assertSame('TransGlobal Freight Solutions', $this->company->name);
        $this->assertSame('Asia/Karachi', $this->adminUser->getSetting('timezone'));
    }

    public function test_settings_root_redirects_to_general_settings(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/settings');
        
        $response->assertRedirect(route('settings.general'));
    }

    public function test_profile_page_displays_timezone_dropdown_and_updates_preference(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/profile');
        
        $response->assertOk();
        $response->assertSee('Preferred Timezone');
        $response->assertSee('name="timezone"', false);

        $updateResponse = $this->actingAs($this->adminUser)->patch('/profile', [
            'name' => $this->adminUser->name,
            'email' => $this->adminUser->email,
            'timezone' => 'Asia/Dubai',
        ]);

        $updateResponse->assertRedirect('/profile');
        $updateResponse->assertSessionHas('status', 'profile-updated');

        $this->assertSame('Asia/Dubai', $this->adminUser->getSetting('timezone'));
        $this->company->refresh();
        $this->assertSame('Asia/Dubai', $this->company->timezone);
    }
}
