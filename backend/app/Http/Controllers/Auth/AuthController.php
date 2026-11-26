<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $shopName = filled($validated['shop_name'] ?? null)
            ? $validated['shop_name']
            : 'فروشگاه '.$validated['name'];

        $deviceName = filled($validated['device_name'] ?? null)
            ? $validated['device_name']
            : 'web';

        [$user, $token] = DB::transaction(function () use ($validated, $shopName, $deviceName): array {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            $shop = $user->shop()->create([
                'name' => $shopName,
            ]);

            $shop->orderNumberSequence()->create([
                'last_number' => 0,
            ]);

            $token = $user->createToken($deviceName)->plainTextToken;

            $user->load('shop');

            return [$user, $token];
        });

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $deviceName = filled($validated['device_name'] ?? null)
            ? $validated['device_name']
            : 'web';

        $token = $user->createToken($deviceName)->plainTextToken;

        $user->load('shop');

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ], 200);
    }

    public function user(Request $request): JsonResponse
    {
        $user = $request->user()->load('shop');

        return response()->json([
            'user' => new UserResource($user),
        ], 200);
    }
}
