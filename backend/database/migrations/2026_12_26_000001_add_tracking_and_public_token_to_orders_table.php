<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('tracking_code', 100)->nullable()->after('notes');
            $table->string('shipping_address', 1000)->nullable()->after('tracking_code');
            $table->string('public_token', 64)->nullable()->after('shipping_address');
        });

        DB::table('orders')
            ->whereNull('public_token')
            ->orderBy('id')
            ->select(['id'])
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('orders')
                        ->where('id', $row->id)
                        ->update(['public_token' => Str::random(36)]);
                }
            });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('public_token', 64)->nullable(false)->change();
            $table->unique('public_token');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn(['tracking_code', 'shipping_address', 'public_token']);
        });
    }
};
