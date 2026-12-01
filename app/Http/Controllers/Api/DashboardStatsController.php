<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\DashboardStatsService;

class DashboardStatsController extends Controller
{
    /**
     * Return dashboard statistics as JSON.
     * Optional query param `date` (YYYY-MM-DD) provides an as‑of snapshot.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (!$user || !$user->isSuperAdmin()) {
            abort(403, 'Unauthorized access to platform statistics.');
        }

        $date = $request->query('date');
        $service = new DashboardStatsService();
        $stats = $service->getStats($date);
        return response()->json([
            'success' => true,
            'stats'   => $stats,
        ]);
    }
}
?>