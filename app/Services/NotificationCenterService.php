<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSetting;
use App\Models\Invoice;
use App\Models\OceanImport;
use App\Models\OceanExport;
use App\Models\AirImport;
use App\Models\AccountingJournal;
use App\Models\Company;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class NotificationCenterService
{
    /**
     * Retrieve all prioritized operational notifications for the authenticated staff/admin.
     */
    public function getNotificationsForUser(User $user): array
    {
        $companyId = $user->company_id;

        if (!$user->isSuperAdmin() && empty($companyId)) {
            return [
                'count' => 0,
                'items' => [],
            ];
        }

        // Fetch stored read notification IDs from UserSetting
        $setting = UserSetting::where('user_id', $user->id)
            ->where('key', 'read_notifications')
            ->first();

        $readIds = ($setting && !empty($setting->value))
            ? (json_decode($setting->value, true) ?: [])
            : [];

        $notifications = collect();

        // 1. AP G&A Expenses awaiting Admin Approval
        try {
            $unapprovedExpenses = Invoice::where('type', 'AP')
                ->where('verification_status', '!=', 'Verified')
                ->when($companyId, fn($q) => $q->where('company_id', $companyId))
                ->latest()
                ->take(6)
                ->get();

            foreach ($unapprovedExpenses as $exp) {
                $id = 'ga-pending-' . $exp->id;
                $expNo = $exp->invoice_no ?: ('EXP-' . $exp->id);
                $curr = $exp->currency?->code ?: 'USD';
                $amt = number_format((float)$exp->total_amount, 2) . ' ' . $curr;

                $notifications->push([
                    'id' => $id,
                    'category' => 'approvals',
                    'type' => 'AP Approval',
                    'ref_no' => $expNo,
                    'status_note' => 'Approval Required',
                    'badge_bg' => '#fef3c7',
                    'badge_color' => '#b45309',
                    'icon' => 'fa-file-text-o',
                    'icon_color' => '#d97706',
                    'icon_bg' => '#fffbeb',
                    'title' => 'G&A Expense • ' . $expNo,
                    'message' => $amt . ' • Awaiting Admin approval before payment voucher.',
                    'link' => route('accounting.ga-expense.index'),
                    'time' => $exp->created_at ?? now(),
                    'is_read' => in_array($id, $readIds),
                ]);
            }
        } catch (\Throwable $e) {
            \Log::warning('NotificationCenter: failed to load ga expenses: ' . $e->getMessage());
        }

        // 2. Invoices Requiring Verification before Payment
        try {
            $unverifiedInvoices = Invoice::where('type', 'AR')
                ->where('verification_status', '!=', 'Verified')
                ->whereIn('status', ['POSTED', 'PARTIAL'])
                ->when($companyId, fn($q) => $q->where('company_id', $companyId))
                ->latest()
                ->take(6)
                ->get();

            foreach ($unverifiedInvoices as $inv) {
                $id = 'inv-unverified-' . $inv->id;
                $invNo = $inv->invoice_no ?: ('INV-' . $inv->id);
                $curr = $inv->currency?->code ?: 'USD';
                $amt = number_format((float)$inv->total_amount, 2) . ' ' . $curr;

                $notifications->push([
                    'id' => $id,
                    'category' => 'approvals',
                    'type' => 'Verification',
                    'ref_no' => $invNo,
                    'status_note' => 'Pending Verification',
                    'badge_bg' => '#eff6ff',
                    'badge_color' => '#1d4ed8',
                    'icon' => 'fa-shield',
                    'icon_color' => '#2563eb',
                    'icon_bg' => '#eff6ff',
                    'title' => 'Invoice • ' . $invNo,
                    'message' => $amt . ' • Verification required before payment voucher.',
                    'link' => route('accounting.invoices.index'),
                    'time' => $inv->created_at ?? now(),
                    'is_read' => in_array($id, $readIds),
                ]);
            }
        } catch (\Throwable $e) {
            \Log::warning('NotificationCenter: failed to load invoices: ' . $e->getMessage());
        }

        // 3. Draft Journal Entries Pending Review
        try {
            if (Schema::hasTable('accounting_journals')) {
                $unapprovedJournals = AccountingJournal::where('status', 'DRAFT')
                    ->when($companyId, fn($q) => $q->where('company_id', $companyId))
                    ->latest()
                    ->take(4)
                    ->get();

                foreach ($unapprovedJournals as $j) {
                    $id = 'journal-pending-' . $j->id;
                    $jNo = $j->entry_number ?: ('JV-' . $j->id);
                    $notifications->push([
                        'id' => $id,
                        'category' => 'approvals',
                        'type' => 'Journal Draft',
                        'ref_no' => $jNo,
                        'status_note' => 'Draft Review',
                        'badge_bg' => '#f5f3ff',
                        'badge_color' => '#6d28d9',
                        'icon' => 'fa-book',
                        'icon_color' => '#7c3aed',
                        'icon_bg' => '#f5f3ff',
                        'title' => 'Journal • ' . $jNo,
                        'message' => 'Draft journal entry requires approval to post to General Ledger.',
                        'link' => route('accounting.journal.list'),
                        'time' => $j->created_at ?? now(),
                        'is_read' => in_array($id, $readIds),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('NotificationCenter: failed to load journals: ' . $e->getMessage());
        }

        // 3.5. Demurrage & Detention (D&D) Last Free Day (LFD) Expiration Alerts
        try {
            $demurrageService = app(\App\Services\DemurrageCalculationService::class);
            $atRiskContainers = $demurrageService->getContainersAtRisk($companyId, 2);

            foreach ($atRiskContainers->take(6) as $cRisk) {
                $id = 'dd-risk-' . strtolower(str_replace(' ', '-', $cRisk['type'])) . '-' . $cRisk['container_id'];
                $isCritical = ($cRisk['status'] === 'CRITICAL');
                $days = $cRisk['days_to_lfd'];
                $statusMsg = $days < 0 ? (abs($days) . ' days overdue') : ($days === 0 ? 'Today' : ($days . ' days remaining'));
                $amtStr = $cRisk['demurrage_amount'] > 0 ? (' • Accrued: $' . number_format($cRisk['demurrage_amount'], 2)) : '';

                $editRoute = ($cRisk['type'] === 'Ocean Import')
                    ? route('ocean-import.edit', $cRisk['shipment_id'])
                    : route('ocean-export.edit', $cRisk['shipment_id']);

                $notifications->push([
                    'id' => $id,
                    'category' => 'shipments',
                    'type' => 'D&D Alert',
                    'ref_no' => $cRisk['container_no'],
                    'status_note' => $isCritical ? 'Demurrage Overdue' : 'LFD Expiring Soon',
                    'badge_bg' => $isCritical ? '#fee2e2' : '#fef3c7',
                    'badge_color' => $isCritical ? '#b91c1c' : '#b45309',
                    'icon' => 'fa-clock-o',
                    'icon_color' => $isCritical ? '#dc2626' : '#d97706',
                    'icon_bg' => $isCritical ? '#fee2e2' : '#fef3c7',
                    'title' => 'LFD Alert • ' . $cRisk['container_no'] . ' (' . $cRisk['file_no'] . ')',
                    'message' => 'LFD: ' . $cRisk['lfd'] . ' (' . $statusMsg . ')' . $amtStr . '. Dispatch drayage immediately.',
                    'link' => $editRoute,
                    'time' => $cRisk['created_at'] ?? now(),
                    'is_read' => in_array($id, $readIds),
                ]);
            }
        } catch (\Throwable $e) {
            \Log::warning('NotificationCenter: failed to check demurrage risk: ' . $e->getMessage());
        }

        // 4. Ocean Import Shipments
        try {
            $oceanImports = OceanImport::with(['portOfLoading', 'portOfDischarge'])
                ->when($companyId, fn($q) => $q->where('company_id', $companyId))
                ->latest()
                ->take(5)
                ->get();

            foreach ($oceanImports as $oi) {
                $id = 'oi-shipment-' . $oi->id;
                $fileNo = $oi->file_no ?: ('MOI-' . $oi->id);
                $statusLabel = $oi->status ?: 'Booking Created';
                $pol = $oi->portOfLoading?->code ?: $oi->portOfLoading?->name;
                $pod = $oi->portOfDischarge?->code ?: $oi->portOfDischarge?->name;
                $routeStr = ($pol && $pod) ? ($pol . ' → ' . $pod) : null;
                $etaStr = $oi->eta ? (' • ETA ' . Carbon::parse($oi->eta)->format('M d')) : '';
                $mblStr = $oi->mbl_no ? ('MB/L: ' . $oi->mbl_no) : 'Booking Created';

                $msg = $mblStr . ($routeStr ? (' • ' . $routeStr) : '') . $etaStr;

                $notifications->push([
                    'id' => $id,
                    'category' => 'shipments',
                    'type' => 'Ocean Import',
                    'ref_no' => $fileNo,
                    'status_note' => $statusLabel,
                    'badge_bg' => '#e0f2fe',
                    'badge_color' => '#0369a1',
                    'icon' => 'fa-ship',
                    'icon_color' => '#0284c7',
                    'icon_bg' => '#eff6ff',
                    'title' => $fileNo,
                    'message' => $msg,
                    'link' => route('ocean-import.edit', $oi->id),
                    'time' => $oi->created_at ?? now(),
                    'is_read' => in_array($id, $readIds),
                ]);
            }
        } catch (\Throwable $e) {
            \Log::warning('NotificationCenter: failed to load ocean imports: ' . $e->getMessage());
        }

        // 5. Ocean Export Shipments
        try {
            $oceanExports = OceanExport::with(['portOfLoading', 'portOfDischarge', 'carrier'])
                ->when($companyId, fn($q) => $q->where('company_id', $companyId))
                ->latest()
                ->take(4)
                ->get();

            foreach ($oceanExports as $oe) {
                $id = 'oe-shipment-' . $oe->id;
                $fileNo = $oe->file_no ?: ('MOE-' . $oe->id);
                $pol = $oe->portOfLoading?->code ?: $oe->portOfLoading?->name;
                $pod = $oe->portOfDischarge?->code ?: $oe->portOfDischarge?->name;
                $routeStr = ($pol && $pod) ? ($pol . ' → ' . $pod) : null;
                $bkgStr = $oe->booking_no ? ('Booking #' . $oe->booking_no) : 'Outbound Booking';
                $carrierStr = $oe->carrier?->name ? ('Carrier: ' . $oe->carrier->name) : 'Confirmed';

                $msg = $bkgStr . ($routeStr ? (' • ' . $routeStr) : '') . ' • ' . $carrierStr;

                $notifications->push([
                    'id' => $id,
                    'category' => 'shipments',
                    'type' => 'Ocean Export',
                    'ref_no' => $fileNo,
                    'status_note' => $oe->status ?: 'Confirmed',
                    'badge_bg' => '#ecfdf5',
                    'badge_color' => '#047857',
                    'icon' => 'fa-anchor',
                    'icon_color' => '#059669',
                    'icon_bg' => '#ecfdf5',
                    'title' => $fileNo,
                    'message' => $msg,
                    'link' => route('ocean-export.edit', $oe->id),
                    'time' => $oe->created_at ?? now(),
                    'is_read' => in_array($id, $readIds),
                ]);
            }
        } catch (\Throwable $e) {
            \Log::warning('NotificationCenter: failed to load ocean exports: ' . $e->getMessage());
        }

        // 6. Air Freight Shipments
        try {
            $airImports = AirImport::when($companyId, fn($q) => $q->where('company_id', $companyId))
                ->latest()
                ->take(4)
                ->get();

            foreach ($airImports as $ai) {
                $id = 'ai-shipment-' . $ai->id;
                $fileNo = $ai->file_no ?: ('MAI-' . $ai->id);
                $mawbStr = $ai->mawb_no ? ('MAWB: ' . $ai->mawb_no) : 'Air Waybill TBA';
                $fltStr = $ai->flight_no ? ('Flight: ' . $ai->flight_no) : 'Scheduled';

                $notifications->push([
                    'id' => $id,
                    'category' => 'shipments',
                    'type' => 'Air Freight',
                    'ref_no' => $fileNo,
                    'status_note' => $ai->flight_no ? 'Flight ' . $ai->flight_no : 'Scheduled',
                    'badge_bg' => '#eef2ff',
                    'badge_color' => '#4338ca',
                    'icon' => 'fa-plane',
                    'icon_color' => '#6366f1',
                    'icon_bg' => '#eef2ff',
                    'title' => $fileNo,
                    'message' => $mawbStr . ' • ' . $fltStr,
                    'link' => route('air-import.edit', $ai->id),
                    'time' => $ai->created_at ?? now(),
                    'is_read' => in_array($id, $readIds),
                ]);
            }
        } catch (\Throwable $e) {
            \Log::warning('NotificationCenter: failed to load air imports: ' . $e->getMessage());
        }

        // 7. Frexo AI Credits Low Warning
        try {
            $company = $user->company ?: Company::first();
            if ($company && !$company->frexo_ai_unlimited && (float)($company->frexo_ai_credits ?? 0) < 50) {
                $id = 'sys-low-credits-' . date('Ymd');
                $notifications->push([
                    'id' => $id,
                    'category' => 'system',
                    'type' => 'System Alert',
                    'ref_no' => 'Frexo AI',
                    'status_note' => 'Low Credits',
                    'badge_bg' => '#fee2e2',
                    'badge_color' => '#b91c1c',
                    'icon' => 'fa-bolt',
                    'icon_color' => '#dc2626',
                    'icon_bg' => '#fef2f2',
                    'title' => 'Low AI Credits Warning',
                    'message' => 'Only ' . number_format((float)$company->frexo_ai_credits, 0) . ' credits remaining. Top up to continue document extraction.',
                    'link' => route('settings.ai-credits'),
                    'time' => now(),
                    'is_read' => in_array($id, $readIds),
                ]);
            }
        } catch (\Throwable $e) {
            \Log::warning('NotificationCenter: failed to check ai credits: ' . $e->getMessage());
        }

        // Sort reverse-chronologically (newest first)
        $sorted = $notifications->sortByDesc(function ($item) {
            $t = $item['time'];
            return $t instanceof Carbon ? $t->timestamp : strtotime((string)$t);
        })->values();

        $formatted = $sorted->map(function ($item) {
            $time = $item['time'] instanceof Carbon ? $item['time'] : Carbon::parse($item['time']);
            $item['time_ago'] = $time->diffForHumans();
            $item['formatted_time'] = $time->format('M d, H:i');
            return $item;
        });

        $unreadCount = $formatted->where('is_read', false)->count();

        return [
            'success' => true,
            'total_count' => $formatted->count(),
            'unread_count' => $unreadCount,
            'counts' => [
                'all' => $formatted->count(),
                'approvals' => $formatted->where('category', 'approvals')->count(),
                'shipments' => $formatted->where('category', 'shipments')->count(),
                'system' => $formatted->where('category', 'system')->count(),
            ],
            'notifications' => $formatted->all(),
        ];
    }

    /**
     * Mark a single notification item as read.
     */
    public function markAsRead(User $user, string $id): bool
    {
        $setting = UserSetting::firstOrNew([
            'user_id' => $user->id,
            'key' => 'read_notifications',
        ]);

        $readIds = !empty($setting->value) ? (json_decode($setting->value, true) ?: []) : [];
        if (!in_array($id, $readIds)) {
            $readIds[] = $id;
            $setting->value = json_encode(array_values(array_slice($readIds, -150)));
            $setting->save();
        }

        return true;
    }

    /**
     * Mark all active notification items as read.
     */
    public function markAllAsRead(User $user, array $ids = []): bool
    {
        $setting = UserSetting::firstOrNew([
            'user_id' => $user->id,
            'key' => 'read_notifications',
        ]);

        $readIds = !empty($setting->value) ? (json_decode($setting->value, true) ?: []) : [];

        if (empty($ids)) {
            $current = $this->getNotificationsForUser($user);
            $ids = collect($current['notifications'])->pluck('id')->all();
        }

        $merged = array_values(array_unique(array_merge($readIds, $ids)));
        $setting->value = json_encode(array_slice($merged, -200));
        $setting->save();

        return true;
    }
}
