<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Models\Company;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('companies', 'api_key')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->string('api_key', 64)->nullable()->after('subdomain')->index();
            });

            // Populate existing companies with secure API key
            foreach (Company::all() as $company) {
                if (empty($company->api_key)) {
                    $company->api_key = 'fms_' . Str::random(32);
                    $company->save();
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('companies', 'api_key')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->dropColumn('api_key');
            });
        }
    }
};
