<?php

namespace App\Console\Commands;

use App\Models\ShipmentTracking;
use App\Services\Tracking\TrackingManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PollActiveShipmentTrackings extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tracking:poll-active
                            {--limit=50 : Max shipments to poll per run}
                            {--hours=4 : Min hours since last poll before re-polling}
                            {--dry-run : Print what would be polled without calling the API}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Poll ShipmentBeat API for all active (not-delivered) shipment trackings to keep status fresh.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $limit   = (int) $this->option('limit');
        $hours   = (int) $this->option('hours');
        $dryRun  = (bool) $this->option('dry-run');

        $this->info("Polling active shipment trackings (limit={$limit}, min_stale_hours={$hours}" . ($dryRun ? ', DRY-RUN' : '') . ')...');

        // Find trackings that are not delivered and haven't been polled recently
        $staleAt = now()->subHours($hours);

        $trackings = ShipmentTracking::withoutTenant()
            ->whereNotIn(\Illuminate\Support\Facades\DB::raw('LOWER(current_status)'), ['delivered', 'completed'])
            ->where(function ($q) use ($staleAt) {
                $q->whereNull('last_polled_at')
                  ->orWhere('last_polled_at', '<', $staleAt);
            })
            ->whereNotNull('tracking_number')
            ->orderBy('last_polled_at', 'asc')
            ->limit($limit)
            ->get();

        if ($trackings->isEmpty()) {
            $this->info('No stale trackings found. All up to date.');
            return self::SUCCESS;
        }

        $this->info("Found {$trackings->count()} stale trackings to poll.");

        $synced  = 0;
        $failed  = 0;
        $skipped = 0;

        foreach ($trackings as $tracking) {
            $number = $tracking->tracking_number;
            $carrier = $tracking->carrier_code ?? null;

            if ($dryRun) {
                $this->line("  [DRY-RUN] Would poll: {$number}" . ($carrier ? " ({$carrier})" : ''));
                continue;
            }

            try {
                TrackingManager::syncTracking(
                    trackingNumber: $number,
                    type: 'container',
                    options: [
                        'carrier_code'  => $carrier,
                        'company_id'    => $tracking->company_id,
                    ]
                );

                $synced++;
                $this->line("  ✓ Synced: {$number}");
            } catch (\Throwable $e) {
                $failed++;
                $this->warn("  ✗ Failed: {$number} — {$e->getMessage()}");

                Log::warning('PollActiveShipmentTrackings: sync failed', [
                    'tracking_id'     => $tracking->id,
                    'tracking_number' => $number,
                    'carrier'         => $carrier,
                    'error'           => $e->getMessage(),
                ]);
            }

            // Small delay to respect API rate limits (ShipmentBeat paid plan)
            usleep(300_000); // 300ms between requests
        }

        $this->newLine();
        $this->info("Done. Synced: {$synced} | Failed: {$failed}" . ($skipped ? " | Skipped: {$skipped}" : ''));

        Log::info('PollActiveShipmentTrackings completed', [
            'total'   => $trackings->count(),
            'synced'  => $synced,
            'failed'  => $failed,
        ]);

        return self::SUCCESS;
    }
}
