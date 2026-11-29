<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Branch menus: a category, menu item or option group with branch_id belongs to that branch
 * only (made by its manager). Empty branch_id = a company item the owner manages and ticks
 * "Sold at" per branch (branch_menu_items.is_available). Existing rows stay company items.
 */
return new class extends Migration
{
    private const TABLES = ['categories', 'menu_items', 'option_groups'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('branch_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('branch_id');
            });
        }
    }
};
