<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table): void {
            $table->unsignedBigInteger('supplier_id')->change();
            $table->unsignedBigInteger('category_id')->change();
            $table->unsignedBigInteger('product_id')->change();
        });

        Schema::table('purchases', function (Blueprint $table): void {
            $table->foreign('supplier_id')
                ->references('id')
                ->on('suppliers')
                ->restrictOnDelete();
            $table->foreign('category_id')
                ->references('id')
                ->on('categories')
                ->restrictOnDelete();
            $table->foreign('product_id')
                ->references('id')
                ->on('products')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table): void {
            $table->dropForeign(['supplier_id']);
            $table->dropForeign(['category_id']);
            $table->dropForeign(['product_id']);
        });
    }
};
