<?php

namespace App\Services;

use Illuminate\Validation\DatabasePresenceVerifier;

class TenantAwarePresenceVerifier extends DatabasePresenceVerifier
{
    /**
     * Tables strictly partitioned by company_id.
     */
    protected static array $tenantTables = [
        'trade_partners',
        'invoices',
        'payments',
        'charges',
        'ocean_imports',
        'ocean_exports',
        'air_imports',
        'air_exports',
        'truck_shipments',
        'ocean_bookings',
        'air_bookings',
        'quotations',
        'work_orders',
        'schedules',
        'warehouse_receipts',
        'warehouse_receivings',
        'warehouse_shippings',
        'warehouse_automobiles',
        'warehouse_inventory_items',
        'banks',
        'billing_codes',
        'credit_limit_groups',
        'gl_codes',
        'hbl_templates',
        'trade_partner_mappings',
        'shipment_memo_configs',
        'currency_rates',
        'awb_numbers',
        'accounting_block_dates',
        'accounting_block_history',
        'activity_logs',
        'leads',
        'operations',
        'tickets',
        'todo_tasks',
        'year_end_closings',
        'documents',
        'shipment_status_logs',
    ];

    /**
     * Count the number of objects in a collection having the given value.
     */
    public function getCount($collection, $column, $value, $excludeId = null, $idColumn = null, array $extra = [])
    {
        $extra = $this->applyTenantScope($collection, $column, $extra);
        return parent::getCount($collection, $column, $value, $excludeId, $idColumn, $extra);
    }

    /**
     * Count the number of objects in a collection with the given values.
     */
    public function getMultiCount($collection, $column, array $values, array $extra = [])
    {
        $extra = $this->applyTenantScope($collection, $column, $extra);
        return parent::getMultiCount($collection, $column, $values, $extra);
    }

    /**
     * Automatically scope presence checks (exists/unique) to current tenant's company.
     */
    protected function applyTenantScope(string $collection, string $column, array $extra): array
    {
        // If company_id is already in $extra, don't override
        if (array_key_exists('company_id', $extra)) {
            return $extra;
        }

        $user = auth()->user();
        if (!$user || $user->isSuperAdmin() || empty($user->company_id)) {
            return $extra;
        }

        // For container_types and offices tables, allow system defaults (company_id is null) OR current company
        if ($collection === 'container_types' || $collection === 'offices') {
            $extra[] = function ($q) use ($user) {
                $q->whereNull('company_id')->orWhere('company_id', $user->company_id);
            };
            return $extra;
        }

        // Handle general tenant tables
        if (in_array($collection, self::$tenantTables, true)) {
            $extra['company_id'] = $user->company_id;
            return $extra;
        }

        // For users table, only scope when validating by id (e.g. employee assignment)
        if ($collection === 'users' && ($column === 'id' || $column === 'user_id')) {
            $extra['company_id'] = $user->company_id;
            return $extra;
        }

        return $extra;
    }
}
