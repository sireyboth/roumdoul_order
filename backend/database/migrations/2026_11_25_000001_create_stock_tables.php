<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock (inventory) with recipes and automatic deduction.
 *
 * Every quantity is an integer in THOUSANDTHS of the ingredient's base unit ("milli"):
 * 30 ml of milk (base ml) = 30000; 1 bottle of 500 ml = 500000. Exact, no floats.
 * Every money column is an integer in minor units, like the rest of the system.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('telegram', 64)->nullable();
            $table->string('note', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('company_id');
        });

        Schema::create('ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('default_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('name', 120);
            $table->string('name_km', 120)->nullable();
            $table->string('sku', 60)->nullable();
            $table->string('group', 60)->nullable(); // "Dairy", "Coffee", "Packaging"...
            $table->string('base_unit', 20); // the smallest unit counted: g, ml, pcs...
            $table->bigInteger('min_level')->default(0); // milli base units; below it = "running low"
            $table->boolean('track_expiry')->default(false);
            $table->unsignedInteger('shelf_life_days')->nullable(); // suggests the expiry date at stock-in
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'is_active']);
        });

        // Bigger units of one ingredient: bottle = 500 ml, box = 24 bottles = 12000 ml.
        Schema::create('ingredient_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->string('name', 20);
            $table->bigInteger('factor'); // milli base units in ONE of this unit (bottle of 500 ml = 500000)
            // As the owner typed it: 1 box = "24" "bottle" (size_unit null = the base unit).
            $table->string('size', 20)->nullable();
            $table->string('size_unit', 20)->nullable();
            $table->boolean('is_purchase')->default(false); // pre-selected when stocking in
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['ingredient_id', 'name']);
        });

        // What one menu item (or one chosen option) uses.
        Schema::create('recipe_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('option_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('quantity'); // milli base units for ONE item
            $table->foreignId('ingredient_unit_id')->nullable()->constrained()->nullOnDelete(); // unit the owner typed it in
            // Option lines only: "Oat milk" uses oat milk INSTEAD OF the item's milk.
            $table->foreignId('replaces_ingredient_id')->nullable()->constrained('ingredients')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index('menu_item_id');
            $table->index('option_id');
        });

        // How much of each ingredient a branch has now (can go below zero: selling never stops).
        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('quantity')->default(0);
            $table->bigInteger('value')->default(0); // what the stock on hand cost (minor units)
            $table->bigInteger('min_level')->nullable(); // this branch only; null = the ingredient's
            $table->timestamp('last_counted_at')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'ingredient_id']);
        });

        // One delivery / stock-in (header), so a retry is not counted twice and a supplier's
        // last delivery can be repeated with one tap.
        Schema::create('stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 60)->nullable(); // supplier invoice number
            $table->string('note', 255)->nullable();
            $table->bigInteger('total_cost')->default(0);
            $table->char('currency', 3);
            $table->date('business_date');
            $table->string('source', 20)->default('staff'); // staff, back_office, import
            $table->string('idempotency_key', 64)->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'idempotency_key']);
            $table->index(['branch_id', 'business_date']);
            $table->index(['supplier_id', 'id']);
        });

        // Each delivery of an ingredient with its own expiry date. Sales take the batch that
        // expires first (FEFO).
        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 20); // printed on the "Use by" label
            $table->date('received_on');
            $table->date('expires_on')->nullable();
            $table->bigInteger('quantity_in');
            $table->bigInteger('quantity_left');
            $table->bigInteger('cost')->default(0); // for quantity_in, minor units
            $table->timestamps();
            $table->index(['branch_id', 'ingredient_id', 'quantity_left']);
            $table->index(['branch_id', 'expires_on']);
        });

        // Every change to stock, never edited or deleted.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // purchase, sale, return, waste, count, opening
            $table->bigInteger('quantity'); // signed milli base units: + in, - out
            $table->bigInteger('value')->default(0); // signed, minor units
            $table->bigInteger('balance_after'); // branch level right after this row
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->date('business_date');
            $table->timestamps();
            $table->index(['branch_id', 'business_date', 'type']);
            $table->index(['ingredient_id', 'id']);
            $table->index(['order_id', 'type']);
        });

        Schema::table('companies', function (Blueprint $table) {
            // Alert tabs: Medium = expires within warn days, Low = within notice days.
            $table->unsignedSmallInteger('stock_warn_days')->default(3);
            $table->unsignedSmallInteger('stock_notice_days')->default(7);
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['stock_warn_days', 'stock_notice_days']);
        });
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_batches');
        Schema::dropIfExists('stock_receipts');
        Schema::dropIfExists('stock_levels');
        Schema::dropIfExists('recipe_lines');
        Schema::dropIfExists('ingredient_units');
        Schema::dropIfExists('ingredients');
        Schema::dropIfExists('suppliers');
    }
};
