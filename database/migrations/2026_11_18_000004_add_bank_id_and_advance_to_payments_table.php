<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Fulfills Chunk 6 Task 1: Match payments to banks by bank_id foreign key.
     * Also adds is_advance flag for Chunk 6 Task 3.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('payments', 'bank_id')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->unsignedBigInteger('bank_id')->nullable()->after('office_id');
                $table->foreign('bank_id')->references('id')->on('banks')->nullOnDelete();
            });
        }

        if (!Schema::hasColumn('payments', 'is_advance')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->boolean('is_advance')->default(false)->after('is_blocked');
            });
        }

        // Resolve bank_id from bank_name for existing payments
        $payments = DB::table('payments')->whereNotNull('bank_name')->where('bank_name', '!=', '')->get();
        $unmatched = [];

        foreach ($payments as $p) {
            $name = trim($p->bank_name);
            // 1. Match within same company
            $bank = DB::table('banks')
                ->where('company_id', $p->company_id)
                ->where(function ($q) use ($name) {
                    $q->where('bank_name', $name)->orWhere('gl_no', $name);
                })
                ->first();

            // 2. Fallback: match by bank_name globally across banks
            if (!$bank) {
                $bank = DB::table('banks')
                    ->where(function ($q) use ($name) {
                        $q->where('bank_name', $name)
                          ->orWhere('gl_no', $name)
                          ->orWhere('bank_name', 'like', "%{$name}%");
                    })
                    ->first();
            }

            if ($bank) {
                DB::table('payments')->where('id', $p->id)->update(['bank_id' => $bank->id]);
            } else {
                $unmatched[] = [
                    'payment_id' => $p->id,
                    'payment_no' => $p->payment_no,
                    'company_id' => $p->company_id,
                    'bank_name'  => $p->bank_name,
                ];
            }
        }

        if (!empty($unmatched)) {
            Log::warning('Chunk 6 Migration: Unmatched payment bank_name records', ['count' => count($unmatched), 'records' => $unmatched]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('payments', 'bank_id')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropForeign(['bank_id']);
                $table->dropColumn('bank_id');
            });
        }

        if (Schema::hasColumn('payments', 'is_advance')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('is_advance');
            });
        }
    }
};
