<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use App\Models\OceanImportContainer;
use App\Models\OceanExportContainer;
use App\Models\SystemAlert;
use Illuminate\Support\Facades\Log;

class CheckContainerReturnSlaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected ?int $companyId;
    protected int $thresholdHours;

    public function __construct(?int $companyId = null, int $thresholdHours = 48)
    {
        $this->companyId = $companyId;
        $this->thresholdHours = $thresholdHours;
    }

    /**
     * Execute the SLA check job.
     */
    public function handle(): int
    {
        $now = Carbon::now();
        $cutoff = $now->copy()->addHours($this->thresholdHours);
        $alertsCreated = 0;

        // 1. Scan Ocean Import Containers
        $importContainers = OceanImportContainer::with('oceanImport')
            ->where(function ($q) {
                $q->whereNotNull('empty_return_deadline')
                  ->orWhereNotNull('fdd');
            })
            ->whereNull('empty_ret_date')
            ->where('is_complete', false)
            ->when($this->companyId, fn($q) => $q->where('company_id', $this->companyId))
            ->get();

        foreach ($importContainers as $c) {
            $deadlineRaw = $c->empty_return_deadline ?: $c->fdd;
            if (!$deadlineRaw) continue;

            $deadline = Carbon::parse($deadlineRaw);
            if ($deadline->lte($cutoff)) {
                if ($this->createAlertIfNotExists($c, $deadline, $now, $c->oceanImport?->file_no)) {
                    $alertsCreated++;
                }
            }
        }

        // 2. Scan Ocean Export Containers
        $exportContainers = OceanExportContainer::with('oceanExport')
            ->where(function ($q) {
                $q->whereNotNull('empty_return_deadline')
                  ->orWhereNotNull('fdd');
            })
            ->whereNull('empty_ret_date')
            ->where('is_complete', false)
            ->when($this->companyId, fn($q) => $q->where('company_id', $this->companyId))
            ->get();

        foreach ($exportContainers as $c) {
            $deadlineRaw = $c->empty_return_deadline ?: $c->fdd;
            if (!$deadlineRaw) continue;

            $deadline = Carbon::parse($deadlineRaw);
            if ($deadline->lte($cutoff)) {
                if ($this->createAlertIfNotExists($c, $deadline, $now, $c->oceanExport?->file_no)) {
                    $alertsCreated++;
                }
            }
        }

        Log::info("CheckContainerReturnSlaJob finished. {$alertsCreated} new SLA alert(s) generated.");
        return $alertsCreated;
    }

    protected function createAlertIfNotExists($container, Carbon $deadline, Carbon $now, ?string $fileNo): bool
    {
        $existing = SystemAlert::where('type', 'CONTAINER_RETURN_SLA')
            ->where('source_type', get_class($container))
            ->where('source_id', $container->id)
            ->where('is_resolved', false)
            ->first();

        if ($existing) {
            return false;
        }

        $hoursLeft = round($now->diffInHours($deadline, false), 1);
        $containerNo = $container->container_no ?: 'UNKNOWN';

        SystemAlert::create([
            'company_id' => $container->company_id,
            'type' => 'CONTAINER_RETURN_SLA',
            'severity' => $hoursLeft <= 24 ? 'CRITICAL' : 'HIGH',
            'title' => "HIGH SLA ALERT: Empty container {$containerNo} return deadline in {$hoursLeft}h",
            'message' => "Container {$containerNo} (Shipment: {$fileNo}) has an empty equipment return deadline of " . $deadline->format('Y-m-d H:i') . ". Dispatch must return empty unit to avoid carrier detention per diem.",
            'source_type' => get_class($container),
            'source_id' => $container->id,
            'metadata' => [
                'container_no' => $containerNo,
                'shipment_file_no' => $fileNo,
                'empty_return_deadline' => $deadline->toIso8601String(),
                'hours_remaining' => $hoursLeft,
            ],
            'is_resolved' => false,
        ]);

        return true;
    }
}
