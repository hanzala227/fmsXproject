<?php

namespace App\Traits;

use App\Models\ShipmentStatusLog;

trait LogsShipmentActivity
{
    /**
     * Automatically boot shipment activity logger.
     */
    public static function bootLogsShipmentActivity(): void
    {
        static::created(function ($model) {
            try {
                ShipmentStatusLog::create([
                    'company_id'    => $model->company_id ?? auth()->user()?->company_id,
                    'shipment_type' => get_class($model),
                    'shipment_id'   => $model->id,
                    'status_code'   => $model->status ?? 'CREATED',
                    'status_name'   => 'Shipment Created',
                    'details'       => 'File ' . ($model->file_no ?? $model->id) . ' created by ' . (auth()->user()?->name ?? 'System'),
                    'user_id'       => auth()->id() ?? $model->created_by ?? null,
                    'event_time'    => now(),
                ]);
            } catch (\Throwable $e) {
                // Fail-safe to guarantee zero breakage on transactions
            }
        });

        static::updated(function ($model) {
            try {
                $dirty = array_keys($model->getDirty());
                $meaningful = array_diff($dirty, ['updated_at']);
                if (empty($meaningful)) return;

                $fieldList = implode(', ', array_slice($meaningful, 0, 4));
                ShipmentStatusLog::create([
                    'company_id'    => $model->company_id ?? auth()->user()?->company_id,
                    'shipment_type' => get_class($model),
                    'shipment_id'   => $model->id,
                    'status_code'   => $model->status ?? 'UPDATED',
                    'status_name'   => 'Shipment Modified',
                    'details'       => 'Updated (' . $fieldList . ') by ' . (auth()->user()?->name ?? 'System'),
                    'user_id'       => auth()->id() ?? null,
                    'event_time'    => now(),
                ]);
            } catch (\Throwable $e) {
                // Fail-safe
            }
        });
    }
}
