<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateShopRequest;
use App\Http\Requests\UploadShopLogoRequest;
use App\Http\Resources\ShopResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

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

    public function uploadLogo(UploadShopLogoRequest $request): JsonResponse
    {
        $shop = $this->currentShop();
        $file = $request->file('logo');

        $rawExtension = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension()));
        $extension = match ($rawExtension) {
            'jpeg', 'jpg' => 'jpg',
            'png' => 'png',
            'webp' => 'webp',
            default => 'png',
        };

        $filename = Str::uuid()->toString().'.'.$extension;
        $newPath = "logos/{$filename}";
        $disk = Storage::disk('local');

        $stored = $disk->putFileAs('logos', $file, $filename);
        if ($stored === false) {
            return response()->json([
                'message' => 'ذخیره فایل لوگو با خطا مواجه شد.',
            ], 500);
        }

        $oldPath = $shop->logo_path;

        try {
            $shop->logo_path = $newPath;
            $shop->save();
        } catch (Throwable $exception) {
            $disk->delete($newPath);
            throw $exception;
        }

        if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $newPath) {
            $disk->delete($oldPath);
        }

        return response()->json([
            'shop' => new ShopResource($shop->fresh()),
        ]);
    }

    public function deleteLogo(): JsonResponse
    {
        $shop = $this->currentShop();
        $this->authorize('update', $shop);

        $oldPath = $shop->logo_path;
        $shop->logo_path = null;
        $shop->save();

        if (is_string($oldPath) && $oldPath !== '') {
            Storage::disk('local')->delete($oldPath);
        }

        return response()->json([
            'shop' => new ShopResource($shop->fresh()),
        ]);
    }
}
