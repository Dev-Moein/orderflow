<?php

namespace App\Http\Controllers;

use App\Http\Resources\PublicOrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

class PublicOrderController extends Controller
{
    public function show(string $public_token): JsonResponse
    {
        $order = Order::with(['shop', 'items'])
            ->where('public_token', $public_token)
            ->firstOrFail();

        return response()->json([
            'order' => new PublicOrderResource($order),
        ]);
    }
}
