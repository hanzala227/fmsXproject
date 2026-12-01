<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Hardening documents table for multi-tenancy
        if (Schema::hasTable('documents') && !Schema::hasColumn('documents', 'company_id')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->unsignedBigInteger('company_id')->nullable()->after('id');
            });

            // Backfill company_id from parent documentable or uploader
            $docs = DB::table('documents')->whereNull('company_id')->get();
            foreach ($docs as $doc) {
                $cid = null;
                if (!empty($doc->documentable_type) && !empty($doc->documentable_id) && class_exists($doc->documentable_type)) {
                    try {
                        $parent = ($doc->documentable_type)::withoutGlobalScopes()->find($doc->documentable_id);
                        if ($parent && !empty($parent->company_id)) {
                            $cid = (int) $parent->company_id;
                        }
                    } catch (\Throwable $e) {}
                }

                if (!$cid && !empty($doc->uploaded_by)) {
                    $u = DB::table('users')->where('id', $doc->uploaded_by)->first();
                    if ($u && !empty($u->company_id)) {
                        $cid = (int) $u->company_id;
                    }
                }

                DB::table('documents')->where('id', $doc->id)->update([
                    'company_id' => $cid ?: 1,
                ]);
            }

            Schema::table('documents', function (Blueprint $table) {
                $table->index('company_id');
                $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            });
        }

        // 2. Hardening shipment_status_logs table for multi-tenancy
        if (Schema::hasTable('shipment_status_logs') && !Schema::hasColumn('shipment_status_logs', 'company_id')) {
            Schema::table('shipment_status_logs', function (Blueprint $table) {
                $table->unsignedBigInteger('company_id')->nullable()->after('id');
            });

            // Backfill company_id from parent shipment or logger user
            $logs = DB::table('shipment_status_logs')->whereNull('company_id')->get();
            foreach ($logs as $log) {
                $cid = null;
                if (!empty($log->shipment_type) && !empty($log->shipment_id) && class_exists($log->shipment_type)) {
                    try {
                        $parent = ($log->shipment_type)::withoutGlobalScopes()->find($log->shipment_id);
                        if ($parent && !empty($parent->company_id)) {
                            $cid = (int) $parent->company_id;
                        }
                    } catch (\Throwable $e) {}
                }

                if (!$cid && !empty($log->user_id)) {
                    $u = DB::table('users')->where('id', $log->user_id)->first();
                    if ($u && !empty($u->company_id)) {
                        $cid = (int) $u->company_id;
                    }
                }

                DB::table('shipment_status_logs')->where('id', $log->id)->update([
                    'company_id' => $cid ?: 1,
                ]);
            }

            Schema::table('shipment_status_logs', function (Blueprint $table) {
                $table->index('company_id');
                $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            });
        }

        // 3. Scoping offices table to tenant and enabling identical office codes per company
        if (Schema::hasTable('offices') && !Schema::hasColumn('offices', 'company_id')) {
            Schema::table('offices', function (Blueprint $table) {
                $table->unsignedBigInteger('company_id')->nullable()->after('id');
            });

            // Drop global unique index on code if present
            try {
                Schema::table('offices', function (Blueprint $table) {
                    $table->dropUnique('offices_code_unique');
                });
            } catch (\Throwable $e) {}

            Schema::table('offices', function (Blueprint $table) {
                try {
                    $table->unique(['company_id', 'code'], 'offices_company_id_code_unique');
                } catch (\Throwable $e) {}
                $table->index('company_id');
                $table->foreign('company_id')->references('id')->on('companies')->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('offices') && Schema::hasColumn('offices', 'company_id')) {
            Schema::table('offices', function (Blueprint $table) {
                $table->dropForeign(['company_id']);
                $table->dropUnique('offices_company_id_code_unique');
                $table->dropColumn('company_id');
                $table->unique('code', 'offices_code_unique');
            });
        }

        if (Schema::hasTable('shipment_status_logs') && Schema::hasColumn('shipment_status_logs', 'company_id')) {
            Schema::table('shipment_status_logs', function (Blueprint $table) {
                $table->dropForeign(['company_id']);
                $table->dropIndex(['company_id']);
                $table->dropColumn('company_id');
            });
        }

        if (Schema::hasTable('documents') && Schema::hasColumn('documents', 'company_id')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->dropForeign(['company_id']);
                $table->dropIndex(['company_id']);
                $table->dropColumn('company_id');
            });
        }
    }
};
