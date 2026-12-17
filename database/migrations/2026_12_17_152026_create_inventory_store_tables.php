<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('item_code', 50);
            $table->string('name');
            $table->string('category', 40)->default('furniture');
            $table->string('unit', 30)->default('পিস');
            $table->string('location', 120)->nullable();
            $table->string('brand_model', 120)->nullable();
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->unsignedInteger('min_stock_level')->default(5);
            $table->unsignedInteger('damaged_quantity')->default(0);
            $table->unsignedInteger('lost_quantity')->default(0);
            $table->string('condition_status', 20)->default('good');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'category']);
            $table->index(['institution_id', 'stock_quantity']);
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained()->cascadeOnDelete();
            $table->string('reference_no', 50);
            $table->string('movement_type', 20);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('party_name')->nullable();
            $table->string('payment_method', 30)->nullable();
            $table->date('movement_date');
            $table->foreignId('account_transaction_id')->nullable()->constrained('account_transactions')->nullOnDelete();
            $table->string('recorded_by')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'movement_type']);
            $table->index(['institution_id', 'movement_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventory_items');
    }
};
