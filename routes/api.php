<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Standard Scaffolding created in Phase 1
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\BillOfLadingController;
use App\Http\Controllers\AmsFilingController;
use App\Http\Controllers\IsfFilingController;
use App\Http\Controllers\InvoiceController;

// FreightX Expanded Operations
use App\Http\Controllers\OceanImportController;
use App\Http\Controllers\OceanExportController;
use App\Http\Controllers\AirImportController;
use App\Http\Controllers\AirExportController;
use App\Http\Controllers\TruckShipmentController;

// Supply Chain & Financial
use App\Http\Controllers\OperationController;
use App\Http\Controllers\WarehouseReceiptController;
use App\Http\Controllers\AccountingPaymentController;
use App\Http\Controllers\AccountingJournalController;
use App\Http\Controllers\TradePartnerController;
use App\Http\Controllers\TradePartnerCreditController;
use App\Http\Controllers\PortController;
use App\Http\Controllers\VesselController;
use App\Http\Controllers\OfficeController;
use App\Http\Controllers\HouseBillOfLadingController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\QuotationController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Protected Operational & Financial API routes (requires authenticated session or token)
Route::middleware(['web', 'auth'])->group(function () {
    // Dashboard Stats API (dynamic data for Super Admin dashboard)
    Route::get('dashboard/stats', [App\Http\Controllers\Api\DashboardStatsController::class, 'index']);

    // ERP Notification Center API
    Route::get('notifications', [App\Http\Controllers\Api\NotificationController::class, 'index'])->name('api.notifications.index');
    Route::post('notifications/mark-read', [App\Http\Controllers\Api\NotificationController::class, 'markRead'])->name('api.notifications.mark-read');
    Route::post('notifications/mark-all-read', [App\Http\Controllers\Api\NotificationController::class, 'markAllRead'])->name('api.notifications.mark-all-read');
    Route::apiResource('ports', PortController::class);
    Route::apiResource('vessels', VesselController::class);
    Route::apiResource('offices', OfficeController::class);
    Route::apiResource('house-bills-of-lading', HouseBillOfLadingController::class);

    // Standard
    Route::apiResource('clients', ClientController::class);
    Route::apiResource('shipments', ShipmentController::class);
    Route::apiResource('bills-of-lading', BillOfLadingController::class);
    Route::apiResource('ams-filings', AmsFilingController::class);
    Route::post('ams-filings/{id}/submit', [AmsFilingController::class, 'submit'])->name('api.ams-filings.submit');
    Route::apiResource('isf-filings', IsfFilingController::class);
    Route::post('isf-filings/{id}/submit', [IsfFilingController::class, 'submit'])->name('api.isf-filings.submit');
    Route::apiResource('invoices', InvoiceController::class);

    // FreightX Comprehensive Mapping
    Route::apiResource('ocean-imports', OceanImportController::class);
    Route::apiResource('ocean-exports', OceanExportController::class);
    Route::apiResource('air-imports', AirImportController::class);
    Route::apiResource('air-exports', AirExportController::class);
    Route::post('/air-exports/{id}/hazmat', [AirExportController::class, 'attachHazmat'])->name('air-exports.hazmat.store');

    // Customs Brokerage & CBP Entries
    Route::post('/customs/calculate-duty', [\App\Http\Controllers\CustomsBrokerageController::class, 'calculateDuty'])->name('customs.calculate-duty');
    Route::post('/customs/entry-7501', [\App\Http\Controllers\CustomsBrokerageController::class, 'submitForm7501'])->name('customs.entry-7501');
    Route::post('/customs/release-3461', [\App\Http\Controllers\CustomsBrokerageController::class, 'submitForm3461'])->name('customs.release-3461');
    Route::apiResource('truck-shipments', TruckShipmentController::class);

    // Truck Shipment Sub-resources
    Route::prefix('truck-shipments/{truck_shipment}')->group(function () {
        Route::post('/documents', [TruckShipmentController::class, 'uploadDocument'])->name('truck-shipments.documents.store');
        Route::post('/memos', [TruckShipmentController::class, 'addMemo'])->name('truck-shipments.memos.store');
        Route::put('/memos/{memo}', [TruckShipmentController::class, 'updateMemo'])->name('truck-shipments.memos.update');
        Route::delete('/memos/{memo}', [TruckShipmentController::class, 'deleteMemo'])->name('truck-shipments.memos.destroy');
    });
    Route::delete('/truck-shipments/documents/{document}', [TruckShipmentController::class, 'deleteDocument'])->name('truck-shipments.documents.destroy');
    Route::get('/truck-shipments/documents/{document}/download', [TruckShipmentController::class, 'downloadDocument'])->name('truck-shipments.documents.download');

    // Truck Shipment Charge routes
    Route::prefix('truck-shipments/{truck_shipment}')->group(function () {
        Route::post('/charges', [TruckShipmentController::class, 'storeCharge'])->name('truck-shipments.charges.store');
        Route::put('/charges/{charge}', [TruckShipmentController::class, 'updateCharge'])->name('truck-shipments.charges.update');
        Route::delete('/charges/{charge}', [TruckShipmentController::class, 'deleteCharge'])->name('truck-shipments.charges.destroy');
        Route::post('/create-invoice', [TruckShipmentController::class, 'createInvoiceFromCharges'])->name('truck-shipments.charges.create-invoice');
        Route::post('/fsc', [TruckShipmentController::class, 'applyFsc'])->name('truck-shipments.apply-fsc');
        Route::post('/detention', [TruckShipmentController::class, 'recordDetention'])->name('truck-shipments.detention');
    });

    Route::apiResource('operations', OperationController::class);
    Route::apiResource('warehouse-receipts', WarehouseReceiptController::class);

    Route::apiResource('accounting-payments', AccountingPaymentController::class);
    Route::apiResource('accounting-journals', AccountingJournalController::class);

    Route::apiResource('trade-partners', TradePartnerController::class);
    Route::get('trade-partners/{tradePartner}/quick', [App\Http\Controllers\Api\TradePartnerQuickController::class, 'show'])->name('api.trade-partners.quick.show');
    Route::post('trade-partners/quick', [App\Http\Controllers\Api\TradePartnerQuickController::class, 'store'])->name('api.trade-partners.quick.store');
    Route::put('trade-partners/{tradePartner}/quick', [App\Http\Controllers\Api\TradePartnerQuickController::class, 'update'])->name('api.trade-partners.quick.update');
    Route::apiResource('trade-partner-credits', TradePartnerCreditController::class);

    Route::apiResource('bookings', BookingController::class);
    Route::apiResource('schedules', ScheduleController::class);
    Route::apiResource('quotations', QuotationController::class)->only(['index', 'show']);
    Route::get('/work-orders', [App\Http\Controllers\WorkOrderController::class, 'apiIndex']);

    // Truck Shipment Containers & Commodities API
    Route::prefix('truck-shipments/{id}')->group(function () {
        Route::get('/containers', [TruckShipmentController::class, 'getContainers']);
        Route::post('/containers', [TruckShipmentController::class, 'storeContainer']);
        Route::put('/containers/{container}', [TruckShipmentController::class, 'updateContainer']);
        Route::delete('/containers/{container}', [TruckShipmentController::class, 'deleteContainer']);
        
        Route::get('/commodities', [TruckShipmentController::class, 'getCommodities']);
        Route::post('/commodities', [TruckShipmentController::class, 'storeCommodity']);
        Route::put('/commodities/{commodity}', [TruckShipmentController::class, 'updateCommodity']);
        Route::delete('/commodities/{commodity}', [TruckShipmentController::class, 'deleteCommodity']);
        
        Route::post('/link-warehouse-receipts', [TruckShipmentController::class, 'linkWarehouseReceipts']);
        Route::post('/create-and-link-receipt', [TruckShipmentController::class, 'createAndLinkReceipt']);
    });
});


// Dropdown Options API
Route::prefix('dropdown-options')->middleware(['web', 'auth'])->group(function () {
    Route::get('/test', function() {
        return response()->json(['status' => 'ok', 'message' => 'API is working']);
    });
    Route::get('/agents', [App\Http\Controllers\Api\DropdownOptionsController::class, 'agents']);
    Route::get('/ports', [App\Http\Controllers\Api\DropdownOptionsController::class, 'ports']);
    Route::get('/offices', [App\Http\Controllers\Api\DropdownOptionsController::class, 'offices']);
    Route::get('/users', [App\Http\Controllers\Api\DropdownOptionsController::class, 'users']);
    Route::get('/locations', [App\Http\Controllers\Api\DropdownOptionsController::class, 'locations']);
    Route::get('/package-units', [App\Http\Controllers\Api\DropdownOptionsController::class, 'packageUnits']);
    Route::get('/container-types', [App\Http\Controllers\Api\DropdownOptionsController::class, 'containerTypes']);
    Route::get('/warehouses', [App\Http\Controllers\Api\DropdownOptionsController::class, 'warehouses']);
    Route::get('/countries', [App\Http\Controllers\Api\DropdownOptionsController::class, 'countries']);
    Route::get('/currencies', [App\Http\Controllers\Api\DropdownOptionsController::class, 'currencies']);
    Route::get('/quotations', [App\Http\Controllers\Api\DropdownOptionsController::class, 'quotations']);
    Route::get('/truckers', [App\Http\Controllers\Api\DropdownOptionsController::class, 'truckers']);
    Route::get('/vendors', [App\Http\Controllers\Api\DropdownOptionsController::class, 'vendors']);
});

// ShipmentBeat Tracking Webhook (Public HTTPS endpoint, supports GET for health check and POST for events)
Route::match(['get', 'post'], '/webhooks/shipmentbeat', [App\Http\Controllers\Api\ShipmentBeatWebhookController::class, 'handleWebhook']);

// Paddle Billing & AI Credits Webhook (Public HTTPS endpoint)
Route::post('/webhooks/paddle', [App\Http\Controllers\Api\PaddleWebhookController::class, 'handleWebhook'])->name('api.paddle.webhook');

// Paid EDI API Aggregator Inbound Webhook (CONTRL, APERAK, FMA, FNA)
Route::post('/webhooks/edi/{provider}', [App\Http\Controllers\EdiWebhookController::class, 'handle'])->name('api.edi.webhook');
