<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\NotificationCenterService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class NotificationController extends Controller
{
    protected NotificationCenterService $notificationService;

    public function __construct(NotificationCenterService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * Get real-time operational notifications for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $data = $this->notificationService->getNotificationsForUser($user);
        return response()->json($data);
    }

    /**
     * Mark a single notification as read.
     */
    public function markRead(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $id = $request->input('id');
        if ($id) {
            $this->notificationService->markAsRead($user, (string) $id);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Mark all notifications as read.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $ids = $request->input('ids', []);
        $this->notificationService->markAllAsRead($user, is_array($ids) ? $ids : []);

        return response()->json(['success' => true]);
    }
}
