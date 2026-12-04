<?php

namespace App\Http\Controllers;

use App\Models\OceanExport;
use App\Models\AirExport;
use App\Models\EdiConnection;
use App\Models\EdiTransmission;
use App\Services\Edi\Ocean\IftminGenerator;
use App\Services\Edi\Ocean\VermasGenerator;
use App\Services\Edi\Air\CargoImpGenerator;
use App\Services\Edi\Transmission\CarrierEdiDispatcher;
use App\Services\Edi\Validation\EdiPayloadValidator;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EdiController extends Controller
{
    protected CarrierEdiDispatcher $dispatcher;

    public function __construct(CarrierEdiDispatcher $dispatcher)
    {
        $this->dispatcher = $dispatcher;
    }

    /**
     * EDI Transmission Hub Dashboard.
     */
    public function hub(Request $request)
    {
        $companyId = $this->getCompanyId();

        $oceanExports = OceanExport::where('company_id', $companyId)
            ->with(['carrier', 'vessel', 'pol', 'pod', 'containers'])
            ->latest()
            ->paginate(15, ['*'], 'ocean_page');

        $airExports = AirExport::where('company_id', $companyId)
            ->with(['carrier', 'depPort', 'dstPort', 'hbls'])
            ->latest()
            ->paginate(15, ['*'], 'air_page');

        $transmissions = EdiTransmission::where('company_id', $companyId)
            ->latest()
            ->take(20)
            ->get();

        $activeConnection = EdiConnection::where('company_id', $companyId)
            ->where('is_active', true)
            ->latest('id')
            ->first();

        return view('edi.hub', compact('oceanExports', 'airExports', 'transmissions', 'activeConnection'));
    }

    /**
     * Preview IFTMIN Shipping Instructions EDIFACT text.
     */
    public function previewIftmin(int $id): JsonResponse
    {
        $companyId = $this->getCompanyId();
        $shipment = OceanExport::where('company_id', $companyId)->findOrFail($id);
        $ediMessage = IftminGenerator::forShipment($shipment)->generate();

        return response()->json([
            'success'       => true,
            'message_type'  => 'IFTMIN (UN/EDIFACT D96A)',
            'file_name'     => 'IFTMIN_' . ($shipment->booking_no ?: $shipment->file_no) . '.edi',
            'control_ref'   => $ediMessage->getControlReference(),
            'segment_count' => $ediMessage->totalInterchangeSegmentsCount(),
            'raw_edi'       => $ediMessage->compile(true),
        ]);
    }

    /**
     * Download IFTMIN Shipping Instructions as .edi file.
     */
    public function downloadIftmin(int $id): StreamedResponse
    {
        $companyId = $this->getCompanyId();
        $shipment = OceanExport::where('company_id', $companyId)->findOrFail($id);
        $ediMessage = IftminGenerator::forShipment($shipment)->generate();
        $fileName = 'IFTMIN_' . ($shipment->booking_no ?: $shipment->file_no) . '.edi';

        return response()->streamDownload(function () use ($ediMessage) {
            echo $ediMessage->compile(true);
        }, $fileName, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    /**
     * Transmit IFTMIN Shipping Instructions via Carrier Mailbox Pipeline.
     */
    public function transmitIftmin(int $id, Request $request): JsonResponse
    {
        $companyId = $this->getCompanyId();
        $shipment = OceanExport::where('company_id', $companyId)->findOrFail($id);

        if ($this->shouldValidateStrictly($companyId, $request)) {
            $errors = (new EdiPayloadValidator())->validateIftmin($shipment);
            if (!empty($errors)) {
                return response()->json([
                    'success' => false,
                    'message' => $errors[0],
                    'errors'  => $errors,
                ], 422);
            }
        }

        $connection = $this->getActiveConnection($companyId);
        $ediMessage = IftminGenerator::forShipment(
            $shipment,
            $connection?->sender_id ?: null,
            $connection?->receiver_id_default ?: null,
            $connection?->sender_qualifier ?: 'ZZZ',
            $connection?->receiver_qualifier ?: 'ZZZ'
        )->generate();
        $payload = $ediMessage->compile(true);
        $fileName = 'IFTMIN_' . ($shipment->booking_no ?: $shipment->file_no) . '.edi';
        $scac = $shipment->carrier?->code ?: $shipment->carrier?->scac_code ?: 'GENU';
        $protocol = $request->input('protocol', 'SFTP');

        $transmission = $this->dispatcher->dispatch(
            'IFTMIN',
            $payload,
            $fileName,
            $scac,
            $shipment,
            $protocol,
            $companyId
        );

        return response()->json([
            'success'      => true,
            'message'      => "IFTMIN successfully transmitted to {$scac} carrier mailbox via {$protocol}.",
            'transmission' => $transmission,
        ]);
    }

    /**
     * Preview SOLAS VGM (VERMAS) EDIFACT text.
     */
    public function previewVermas(int $id, Request $request): JsonResponse
    {
        $companyId = $this->getCompanyId();
        $shipment = OceanExport::where('company_id', $companyId)->findOrFail($id);
        $containerId = $request->query('container_id');
        $container = $containerId ? $shipment->containers()->find($containerId) : null;
        $weight = $request->query('weight') ? (float) $request->query('weight') : null;
        $method = $request->query('method', 'SM1');

        $connection = $this->getActiveConnection($companyId);
        $vermas = VermasGenerator::forContainer(
            $shipment,
            $container,
            $weight,
            $method,
            null,
            $connection?->sender_id ?: null,
            $connection?->receiver_id_default ?: null,
            $connection?->sender_qualifier ?: 'ZZZ',
            $connection?->receiver_qualifier ?: 'ZZZ'
        )->generate();

        return response()->json([
            'success'       => true,
            'message_type'  => 'VERMAS (UN/EDIFACT D16A - SOLAS VGM)',
            'file_name'     => 'VERMAS_' . ($container?->container_no ?: $shipment->booking_no) . '.edi',
            'control_ref'   => $vermas->getControlReference(),
            'segment_count' => $vermas->totalInterchangeSegmentsCount(),
            'raw_edi'       => $vermas->compile(true),
        ]);
    }

    /**
     * Download SOLAS VGM (VERMAS) as .edi file.
     */
    public function downloadVermas(int $id, Request $request): StreamedResponse
    {
        $companyId = $this->getCompanyId();
        $shipment = OceanExport::where('company_id', $companyId)->findOrFail($id);
        $containerId = $request->query('container_id');
        $container = $containerId ? $shipment->containers()->find($containerId) : null;
        $weight = $request->query('weight') ? (float) $request->query('weight') : null;
        $method = $request->query('method', 'SM1');

        $connection = $this->getActiveConnection($companyId);
        $vermas = VermasGenerator::forContainer(
            $shipment,
            $container,
            $weight,
            $method,
            null,
            $connection?->sender_id ?: null,
            $connection?->receiver_id_default ?: null,
            $connection?->sender_qualifier ?: 'ZZZ',
            $connection?->receiver_qualifier ?: 'ZZZ'
        )->generate();
        $fileName = 'VERMAS_' . ($container?->container_no ?: $shipment->booking_no) . '.edi';

        return response()->streamDownload(function () use ($vermas) {
            echo $vermas->compile(true);
        }, $fileName, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    /**
     * Transmit SOLAS VGM (VERMAS) via Carrier Mailbox Pipeline.
     */
    public function transmitVermas(int $id, Request $request): JsonResponse
    {
        $companyId = $this->getCompanyId();
        $shipment = OceanExport::where('company_id', $companyId)->findOrFail($id);
        $containerId = $request->input('container_id');
        $container = $containerId ? $shipment->containers()->find($containerId) : null;
        $weight = $request->input('weight') ? (float) $request->input('weight') : null;
        $method = $request->input('method', 'SM1');

        if ($this->shouldValidateStrictly($companyId, $request)) {
            $errors = (new EdiPayloadValidator())->validateVermas($shipment, $container, $weight);
            if (!empty($errors)) {
                return response()->json([
                    'success' => false,
                    'message' => $errors[0],
                    'errors'  => $errors,
                ], 422);
            }
        }

        $connection = $this->getActiveConnection($companyId);
        $vermas = VermasGenerator::forContainer(
            $shipment,
            $container,
            $weight,
            $method,
            null,
            $connection?->sender_id ?: null,
            $connection?->receiver_id_default ?: null,
            $connection?->sender_qualifier ?: 'ZZZ',
            $connection?->receiver_qualifier ?: 'ZZZ'
        )->generate();
        $payload = $vermas->compile(true);
        $fileName = 'VERMAS_' . ($container?->container_no ?: $shipment->booking_no) . '.edi';
        $scac = $shipment->carrier?->code ?: 'GENU';
        $protocol = $request->input('protocol', 'SFTP');

        $transmission = $this->dispatcher->dispatch(
            'VERMAS',
            $payload,
            $fileName,
            $scac,
            $shipment,
            $protocol,
            $companyId
        );

        return response()->json([
            'success'      => true,
            'message'      => "SOLAS VGM (VERMAS) transmitted to {$scac} mailbox.",
            'transmission' => $transmission,
        ]);
    }

    /**
     * Download IATA e-MAWB (FWB/16) as text file.
     */
    public function downloadFwb(int $id): StreamedResponse
    {
        $companyId = $this->getCompanyId();
        $shipment = AirExport::where('company_id', $companyId)->findOrFail($id);
        $fwb = CargoImpGenerator::forShipment($shipment)->generateFwb();
        $fileName = 'FWB_' . ($shipment->mawb_no ?: $shipment->file_no) . '.txt';

        return response()->streamDownload(function () use ($fwb) {
            echo $fwb;
        }, $fileName, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    /**
     * Transmit IATA e-MAWB (FWB/16) via Airline EDI Pipeline.
     */
    public function transmitFwb(int $id, Request $request): JsonResponse
    {
        $companyId = $this->getCompanyId();
        $shipment = AirExport::where('company_id', $companyId)->findOrFail($id);

        if ($this->shouldValidateStrictly($companyId, $request)) {
            $errors = (new EdiPayloadValidator())->validateAirCargoImp($shipment, 'FWB');
            if (!empty($errors)) {
                return response()->json([
                    'success' => false,
                    'message' => $errors[0],
                    'errors'  => $errors,
                ], 422);
            }
        }

        $fwb = CargoImpGenerator::forShipment($shipment)->generateFwb();
        $fileName = 'FWB_' . ($shipment->mawb_no ?: $shipment->file_no) . '.txt';
        $airlineCode = $shipment->carrier?->code ?: 'AIRLINE';
        $protocol = $request->input('protocol', 'AS2');

        $transmission = $this->dispatcher->dispatch(
            'FWB',
            $fwb,
            $fileName,
            $airlineCode,
            $shipment,
            $protocol,
            $companyId
        );

        return response()->json([
            'success'      => true,
            'message'      => "IATA e-MAWB (FWB) transmitted to airline mailbox ({$airlineCode}).",
            'transmission' => $transmission,
        ]);
    }

    /**
     * Download IATA e-HAWB Consolidation List (FHL/4) as text file.
     */
    public function downloadFhl(int $id): StreamedResponse
    {
        $companyId = $this->getCompanyId();
        $shipment = AirExport::where('company_id', $companyId)->findOrFail($id);
        $fhl = CargoImpGenerator::forShipment($shipment)->generateFhl();
        $fileName = 'FHL_' . ($shipment->mawb_no ?: $shipment->file_no) . '.txt';

        return response()->streamDownload(function () use ($fhl) {
            echo $fhl;
        }, $fileName, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    /**
     * Transmit IATA e-HAWB Consolidation List (FHL/4).
     */
    public function transmitFhl(int $id, Request $request): JsonResponse
    {
        $companyId = $this->getCompanyId();
        $shipment = AirExport::where('company_id', $companyId)->findOrFail($id);

        if ($this->shouldValidateStrictly($companyId, $request)) {
            $errors = (new EdiPayloadValidator())->validateAirCargoImp($shipment, 'FHL');
            if (!empty($errors)) {
                return response()->json([
                    'success' => false,
                    'message' => $errors[0],
                    'errors'  => $errors,
                ], 422);
            }
        }

        $fhl = CargoImpGenerator::forShipment($shipment)->generateFhl();
        $fileName = 'FHL_' . ($shipment->mawb_no ?: $shipment->file_no) . '.txt';
        $airlineCode = $shipment->carrier?->code ?: 'AIRLINE';
        $protocol = $request->input('protocol', 'AS2');

        $transmission = $this->dispatcher->dispatch(
            'FHL',
            $fhl,
            $fileName,
            $airlineCode,
            $shipment,
            $protocol,
            $companyId
        );

        return response()->json([
            'success'      => true,
            'message'      => "IATA e-HAWB (FHL) transmitted to airline mailbox ({$airlineCode}).",
            'transmission' => $transmission,
        ]);
    }

    /**
     * List transmission history for tenant.
     */
    public function transmissions(Request $request): JsonResponse
    {
        $companyId = $this->getCompanyId();

        $logs = EdiTransmission::where('company_id', $companyId)
            ->when($request->filled('message_type'), fn($q) => $q->where('message_type', $request->query('message_type')))
            ->latest()
            ->paginate(25);

        return response()->json([
            'success' => true,
            'data'    => $logs,
        ]);
    }

    /**
     * Save or update the tenant's EDI API Aggregator connection settings.
     */
    public function saveConnection(Request $request): JsonResponse
    {
        $user = auth()->user();
        if (!$user || (!in_array($user->role, ['Admin', 'SuperAdmin', 'Manager'], true) && !$user->isAdmin() && !$user->isSuperAdmin())) {
            abort(403, 'Only Admin or Manager users can modify EDI API connection settings.');
        }

        $companyId = $this->getCompanyId();

        $validated = $request->validate([
            'provider'            => 'required|string|max:50',
            'name'                => 'nullable|string|max:120',
            'endpoint_url'        => 'nullable|url|max:500',
            'auth_type'           => 'required|in:bearer,basic,api_key_header',
            'api_key_header'      => 'nullable|string|max:80',
            'sender_id'           => 'nullable|string|max:35',
            'sender_qualifier'    => 'nullable|string|max:10',
            'receiver_id_default' => 'nullable|string|max:35',
            'receiver_qualifier'  => 'nullable|string|max:10',
            'timeout_seconds'     => 'nullable|integer|min:5|max:60',
            'sandbox_mode'        => 'boolean',
            'is_active'           => 'boolean',
        ]);

        $connection = EdiConnection::where('company_id', $companyId)->latest('id')->first()
            ?? new EdiConnection(['company_id' => $companyId]);

        $connection->fill([
            'company_id'          => $companyId,
            'provider'            => $validated['provider'],
            'name'                => !empty($validated['name']) ? $validated['name'] : (config('edi.providers.' . $validated['provider']) ?? 'EDI Aggregator'),
            'endpoint_url'        => $validated['endpoint_url'] ?? null,
            'auth_type'           => $validated['auth_type'],
            'api_key_header'      => !empty($validated['api_key_header']) ? $validated['api_key_header'] : 'X-API-Key',
            'sender_id'           => !empty($validated['sender_id']) ? strtoupper(trim($validated['sender_id'])) : null,
            'sender_qualifier'    => !empty($validated['sender_qualifier']) ? strtoupper(trim($validated['sender_qualifier'])) : 'ZZZ',
            'receiver_id_default' => !empty($validated['receiver_id_default']) ? strtoupper(trim($validated['receiver_id_default'])) : null,
            'receiver_qualifier'  => !empty($validated['receiver_qualifier']) ? strtoupper(trim($validated['receiver_qualifier'])) : 'ZZZ',
            'timeout_seconds'     => $validated['timeout_seconds'] ?? 20,
            'sandbox_mode'        => $request->boolean('sandbox_mode', true),
            'is_active'           => $request->boolean('is_active', true),
        ]);

        if ($request->filled('api_key')) {
            $connection->api_key = $request->input('api_key');
        }
        if ($request->filled('api_secret')) {
            $connection->api_secret = $request->input('api_secret');
        }
        if ($request->filled('webhook_secret')) {
            $connection->webhook_secret = $request->input('webhook_secret');
        }

        $connection->save();

        return response()->json([
            'success'    => true,
            'message'    => 'EDI API Aggregator connection saved.',
            'connection' => $connection->makeHidden(['api_key', 'api_secret', 'webhook_secret']),
        ]);
    }

    /**
     * Retry a failed or queued EDI transmission for the current tenant.
     */
    public function retryTransmission(int $id): JsonResponse
    {
        $companyId = $this->getCompanyId();
        $transmission = EdiTransmission::where('company_id', $companyId)->findOrFail($id);
        $updated = $this->dispatcher->retry($transmission);

        return response()->json([
            'success'      => true,
            'message'      => 'EDI transmission re-queued for delivery.',
            'transmission' => $updated,
        ]);
    }

    protected function getActiveConnection(int $companyId): ?EdiConnection
    {
        return EdiConnection::where('company_id', $companyId)
            ->where('is_active', true)
            ->latest('id')
            ->first();
    }

    protected function shouldValidateStrictly(int $companyId, Request $request): bool
    {
        if ($request->boolean('strict')) {
            return true;
        }
        $conn = $this->getActiveConnection($companyId);
        return $conn !== null && !$conn->sandbox_mode;
    }
}
