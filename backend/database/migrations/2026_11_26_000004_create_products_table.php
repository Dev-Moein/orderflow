<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('sku', 100)->nullable();
            $table->unsignedBigInteger('price');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->string('active_sku', 100)
                ->nullable()
                ->virtualAs('IF(deleted_at IS NULL, sku, NULL)');
            $table->timestamps();

            $table->unique(['shop_id', 'active_sku'], 'products_shop_active_sku_unique');
            $table->index(['shop_id', 'deleted_at', 'is_active']);
            $table->index(['shop_id', 'deleted_at', 'name']);
            $table->index(['shop_id', 'deleted_at', 'sku']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
