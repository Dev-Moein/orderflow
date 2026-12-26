<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Policies\CustomerPolicy;
use App\Policies\OrderPolicy;
use App\Policies\ProductPolicy;
use App\Policies\ShopPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Shop::class, ShopPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);

        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) $request->ip());
        });

        RateLimiter::for('login', function (Request $request): array {
            $rawEmail = $request->input('email');
            $email = is_string($rawEmail) ? mb_strtolower(trim($rawEmail)) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by($email.'|'.$ip),
                Limit::perMinute(20)->by('login-ip:'.$ip),
            ];
        });

        RateLimiter::for('api', function (Request $request): Limit {
            $userId = $request->user()?->id;

            return Limit::perMinute(120)->by(
                $userId !== null ? 'user:'.$userId : 'ip:'.$request->ip()
            );
        });

        RateLimiter::for('ai-parse', function (Request $request): Limit {
            $userId = $request->user()?->id;

            return Limit::perMinute(15)->by(
                $userId !== null ? 'ai-parse:user:'.$userId : 'ai-parse:ip:'.$request->ip()
            );
        });

        RateLimiter::for('public-tracking', function (Request $request): Limit {
            return Limit::perMinute(60)->by('public-track:'.$request->ip());
        });
    }
}
