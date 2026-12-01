<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Fulfills Chunk 5 Task 4: Save USD amount and locked exchange rate at posting time.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('invoices', 'total_amount_usd')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->decimal('total_amount_usd', 15, 2)->nullable()->after('total_amount');
            });
        }

        if (!Schema::hasColumn('payments', 'amount_usd')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->decimal('amount_usd', 15, 2)->nullable()->after('amount');
            });
        }

        // Backfill invoices
        $invoices = DB::table('invoices')
            ->leftJoin('currencies', 'invoices.currency_id', '=', 'currencies.id')
            ->select('invoices.id', 'invoices.total_amount', 'currencies.code as curr_code', 'invoices.exchange_rate')
            ->get();

        foreach ($invoices as $inv) {
            $amt = (float) $inv->total_amount;
            $curr = $inv->curr_code ? strtoupper(trim($inv->curr_code)) : 'USD';
            $rate = (float) ($inv->exchange_rate ?: 1.0);
            if ($curr === 'USD') {
                $usd = round($amt, 2);
            } elseif ($rate > 0 && abs($rate - 1.0) > 0.000001) {
                $usd = round($amt / $rate, 2);
            } else {
                // Lookup currency default rate
                $defRate = (float) DB::table('currencies')->where('code', $curr)->value('exchange_rate');
                $usd = ($defRate > 0 && abs($defRate - 1.0) > 0.000001) ? round($amt / $defRate, 2) : round($amt, 2);
            }
            DB::table('invoices')->where('id', $inv->id)->update(['total_amount_usd' => $usd]);
        }

        // Backfill payments
        $payments = DB::table('payments')
            ->leftJoin('currencies', 'payments.currency_id', '=', 'currencies.id')
            ->select('payments.id', 'payments.amount', 'currencies.code as curr_code', 'payments.exchange_rate')
            ->get();

        foreach ($payments as $p) {
            $amt = (float) $p->amount;
            $curr = $p->curr_code ? strtoupper(trim($p->curr_code)) : 'USD';
            $rate = (float) ($p->exchange_rate ?: 1.0);
            if ($curr === 'USD') {
                $usd = round($amt, 2);
            } elseif ($rate > 0 && abs($rate - 1.0) > 0.000001) {
                $usd = round($amt / $rate, 2);
            } else {
                $defRate = (float) DB::table('currencies')->where('code', $curr)->value('exchange_rate');
                $usd = ($defRate > 0 && abs($defRate - 1.0) > 0.000001) ? round($amt / $defRate, 2) : round($amt, 2);
            }
            DB::table('payments')->where('id', $p->id)->update(['amount_usd' => $usd]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('invoices', 'total_amount_usd')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropColumn('total_amount_usd');
            });
        }

        if (Schema::hasColumn('payments', 'amount_usd')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('amount_usd');
            });
        }
    }
};
