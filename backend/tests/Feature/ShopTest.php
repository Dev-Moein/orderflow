<?php

namespace Tests\Feature;

use App\Models\User;
use App\Policies\ShopPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_view_own_shop(): void
    {
        $user = User::factory()->create();
        $shop = $user->shop()->create([
            'name' => 'فروشگاه اول',
            'description' => 'توضیحات فروشگاه',
        ]);
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/shop')
            ->assertStatus(200)
            ->assertJson([
                'shop' => [
                    'id' => $shop->id,
                    'name' => 'فروشگاه اول',
                    'description' => 'توضیحات فروشگاه',
                ],
            ]);
    }

    public function test_authenticated_user_can_update_own_shop(): void
    {
        $user = User::factory()->create();
        $shop = $user->shop()->create([
            'name' => 'نام قدیم',
            'description' => null,
        ]);
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->putJson('/api/shop', [
                'name' => '  نام جدید فروشگاه  ',
                'description' => '  فروش محصولات دست‌ساز  ',
            ])
            ->assertStatus(200)
            ->assertJson([
                'shop' => [
                    'id' => $shop->id,
                    'name' => 'نام جدید فروشگاه',
                    'description' => 'فروش محصولات دست‌ساز',
                ],
            ]);

        $this->assertDatabaseHas('shops', [
            'id' => $shop->id,
            'user_id' => $user->id,
            'name' => 'نام جدید فروشگاه',
            'description' => 'فروش محصولات دست‌ساز',
        ]);
    }

    public function test_unauthenticated_requests_to_shop_endpoints_are_rejected(): void
    {
        $this->getJson('/api/shop')->assertStatus(401);
        $this->putJson('/api/shop', ['name' => 'Test'])->assertStatus(401);
    }

    public function test_user_cannot_access_or_update_another_users_shop_even_with_spoofed_ids(): void
    {
        $userA = User::factory()->create();
        $shopA = $userA->shop()->create(['name' => 'فروشگاه الف', 'description' => 'الف']);

        $userB = User::factory()->create();
        $shopB = $userB->shop()->create(['name' => 'فروشگاه ب', 'description' => 'ب']);

        $tokenA = $userA->createToken('web')->plainTextToken;

        // Spoofed shop_id/id/user_id in query or body must never access or mutate Shop B
        $this->withToken($tokenA)
            ->getJson('/api/shop?shop_id='.$shopB->id)
            ->assertStatus(200)
            ->assertJsonPath('shop.id', $shopA->id)
            ->assertJsonPath('shop.name', 'فروشگاه الف');

        $this->withToken($tokenA)
            ->putJson('/api/shop', [
                'id' => $shopB->id,
                'shop_id' => $shopB->id,
                'user_id' => $userB->id,
                'name' => 'تغییر غیرمجاز',
                'description' => 'تغییر',
            ])
            ->assertStatus(200)
            ->assertJsonPath('shop.id', $shopA->id)
            ->assertJsonPath('shop.user_id', null);

        $this->assertDatabaseHas('shops', [
            'id' => $shopB->id,
            'user_id' => $userB->id,
            'name' => 'فروشگاه ب',
            'description' => 'ب',
        ]);

        $this->assertDatabaseHas('shops', [
            'id' => $shopA->id,
            'user_id' => $userA->id,
            'name' => 'تغییر غیرمجاز',
        ]);

        // Policy rejects cross-tenant shop instances directly
        $policy = new ShopPolicy();
        $this->assertFalse($policy->view($userA, $shopB));
        $this->assertFalse($policy->update($userA, $shopB));
        $this->assertTrue($policy->view($userA, $shopA));
        $this->assertTrue($policy->update($userA, $shopA));
    }

    public function test_user_without_shop_fails_safely(): void
    {
        $userWithoutShop = User::factory()->create();
        $token = $userWithoutShop->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/shop')
            ->assertStatus(403);

        $this->withToken($token)
            ->putJson('/api/shop', ['name' => 'تلاش'])
            ->assertStatus(403);
    }

    public function test_update_shop_validates_fields(): void
    {
        $user = User::factory()->create();
        $user->shop()->create(['name' => 'فروشگاه']);
        $token = $user->createToken('web')->plainTextToken;

        $this->withToken($token)
            ->putJson('/api/shop', [
                'name' => '   ',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        $this->withToken($token)
            ->putJson('/api/shop', [
                'name' => str_repeat('a', 256),
                'description' => str_repeat('b', 256),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'description']);
    }
}
