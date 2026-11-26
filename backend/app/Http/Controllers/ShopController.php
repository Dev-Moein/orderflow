<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateShopRequest;
use App\Http\Resources\ShopResource;
use Illuminate\Http\JsonResponse;

class ShopController extends Controller
{
    public function show(): JsonResponse
    {
        $shop = $this->currentShop();
        $this->authorize('view', $shop);

        return response()->json([
            'shop' => new ShopResource($shop),
        ]);
    }

    public function update(UpdateShopRequest $request): JsonResponse
    {
        $shop = $this->currentShop();
        $this->authorize('update', $shop);

        $shop->update($request->validated());

        return response()->json([
            'shop' => new ShopResource($shop->fresh()),
        ]);
    }
}
