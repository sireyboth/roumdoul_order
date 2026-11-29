<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Set menus (Feature::Combos). A set is a menu item with type "combo" and its own price; its
 * steps ("Pick a drink", "Pick a pastry") each offer a few normal menu items, some with an extra
 * charge. An order line for a set is one priced row plus one $0 row per chosen part
 * (order_items.parent_id), so each part goes to its own screen, uses its own recipe and is
 * counted in reports.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('type', 10)->default('single')->after('category_id'); // single, combo
        });

        Schema::create('combo_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained()->cascadeOnDelete(); // the set
            $table->json('name'); // {"km","en","zh"}: "Pick a drink"
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['menu_item_id', 'sort_order']);
        });

        Schema::create('combo_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('combo_step_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained()->cascadeOnDelete(); // a normal item offered in the step
            // Minor units on top of the set price, e.g. +$0.50 for a smoothie instead of a coffee.
            $table->unsignedInteger('extra_price')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['combo_step_id', 'menu_item_id']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            // A part of a set: points at the set's row; its own price is 0 (the set row carries the money).
            $table->foreignId('parent_id')->nullable()->after('order_id')->constrained('order_items')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
        Schema::dropIfExists('combo_choices');
        Schema::dropIfExists('combo_steps');
        Schema::table('menu_items', fn (Blueprint $table) => $table->dropColumn('type'));
    }
};
