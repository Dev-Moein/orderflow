<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(DashboardService $dashboardService): JsonResponse
    {
        $shopId = $this->shopId();
        $this->authorize('viewAny', Order::class);

        return response()->json($dashboardService->execute($shopId));
    }
}
