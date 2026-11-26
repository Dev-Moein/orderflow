<?php

namespace Tests\Feature;

use App\Models\OrderNumberSequence;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('register|127.0.0.1');
    }

    public function test_user_can_register_with_shop_name(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'علی رضایی',
            'email' => 'Ali@Example.com',
            'password' => 'Secret1234!',
            'password_confirmation' => 'Secret1234!',
            'shop_name' => 'گالری علی',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'token',
                'user' => [
                    'id',
                    'name',
                    'email',
                    'created_at',
                    'shop' => [
                        'id',
                        'name',
                        'description',
                        'created_at',
                    ],
                ],
            ])
            ->assertJsonPath('user.email', 'ali@example.com')
            ->assertJsonPath('user.shop.name', 'گالری علی')
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.remember_token');

        $user = User::where('email', 'ali@example.com')->firstOrFail();
        $shop = Shop::where('user_id', $user->id)->firstOrFail();

        $this->assertSame('گالری علی', $shop->name);
        $this->assertDatabaseHas('order_number_sequences', [
            'shop_id' => $shop->id,
            'last_number' => 0,
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_user_can_register_without_shop_name_and_gets_default_shop_name(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'سارا محمدی',
            'email' => 'sara@example.com',
            'password' => 'Secret1234!',
            'password_confirmation' => 'Secret1234!',
            'shop_name' => '   ',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('user.shop.name', 'فروشگاه سارا محمدی');
    }

    public function test_registration_validates_duplicate_email_and_invalid_inputs(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->postJson('/api/auth/register', [
            'name' => '',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'mismatch',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_registration_ignores_injected_user_id_and_shop_id(): void
    {
        $existingUser = User::factory()->create();
        $existingShop = $existingUser->shop()->create(['name' => 'فروشگاه قبلی']);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'مریم کریمی',
            'email' => 'maryam@example.com',
            'password' => 'Secret1234!',
            'password_confirmation' => 'Secret1234!',
            'user_id' => $existingUser->id,
            'shop_id' => $existingShop->id,
        ]);

        $response->assertStatus(201);

        $newUser = User::where('email', 'maryam@example.com')->firstOrFail();
        $this->assertNotSame($existingUser->id, $newUser->id);
        $this->assertNotSame($existingShop->id, $newUser->shop->id);
        $this->assertSame($newUser->id, $newUser->shop->user_id);
    }

    public function test_registration_rolls_back_completely_when_sequence_creation_fails(): void
    {
        OrderNumberSequence::creating(function (): void {
            throw new RuntimeException('Simulated sequence creation failure');
        });

        try {
            $response = $this->postJson('/api/auth/register', [
                'name' => 'رضا احمدی',
                'email' => 'reza@example.com',
                'password' => 'Secret1234!',
                'password_confirmation' => 'Secret1234!',
            ]);

            $response->assertStatus(500);
        } finally {
            OrderNumberSequence::flushEventListeners();
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('shops', 0);
        $this->assertDatabaseCount('order_number_sequences', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'Secret1234!',
        ]);
        $user->shop()->create(['name' => 'فروشگاه تست']);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'LOGIN@example.com',
            'password' => 'Secret1234!',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'token',
                'user' => ['id', 'name', 'email', 'shop' => ['id', 'name']],
            ])
            ->assertJsonPath('user.email', 'login@example.com')
            ->assertJsonPath('user.shop.name', 'فروشگاه تست')
            ->assertJsonMissingPath('user.password');
    }

    public function test_failed_login_returns_identical_response_for_wrong_email_and_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'real@example.com',
            'password' => 'Secret1234!',
        ]);

        $wrongEmailResponse = $this->postJson('/api/auth/login', [
            'email' => 'missing@example.com',
            'password' => 'Secret1234!',
        ]);

        $wrongPasswordResponse = $this->postJson('/api/auth/login', [
            'email' => 'real@example.com',
            'password' => 'WrongPassword!',
        ]);

        $wrongEmailResponse->assertStatus(422);
        $wrongPasswordResponse->assertStatus(422);

        $this->assertSame(
            $wrongEmailResponse->json(),
            $wrongPasswordResponse->json()
        );
    }

    public function test_auth_user_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/auth/user')->assertStatus(401);

        $user = User::factory()->create();
        $user->shop()->create(['name' => 'فروشگاه من']);
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/auth/user')
            ->assertStatus(200)
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.shop.name', 'فروشگاه من')
            ->assertJsonMissingPath('user.password');
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $user->shop()->create(['name' => 'فروشگاه من']);

        $tokenOne = $user->createToken('web')->plainTextToken;
        $tokenTwo = $user->createToken('mobile')->plainTextToken;

        $this->withToken($tokenOne)
            ->postJson('/api/auth/logout')
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $this->withToken($tokenOne)
            ->getJson('/api/auth/user')
            ->assertStatus(401);

        $this->app['auth']->forgetGuards();

        $this->withToken($tokenTwo)
            ->getJson('/api/auth/user')
            ->assertStatus(200)
            ->assertJsonPath('user.id', $user->id);

        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->count());
    }

    public function test_login_and_register_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'throttle@example.com',
                'password' => 'wrong',
            ])->assertStatus(422);
        }

        $this->postJson('/api/auth/login', [
            'email' => 'throttle@example.com',
            'password' => 'wrong',
        ])->assertStatus(429);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/register', [
                'name' => '',
                'email' => 'invalid',
                'password' => '123',
            ])->assertStatus(422);
        }

        $this->postJson('/api/auth/register', [
            'name' => 'Test',
            'email' => 'new@example.com',
            'password' => 'Secret1234!',
            'password_confirmation' => 'Secret1234!',
        ])->assertStatus(429);
    }
}
