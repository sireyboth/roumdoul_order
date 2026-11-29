<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which preparation screens a branch uses. A small café can switch the Kitchen and/or Bar screen
 * off: those items then skip the screens, and an order with nothing left for a screen is finished
 * as soon as it is sent (straight to the cashier). orders.skips_screens remembers that, so such an
 * order can still be cancelled while its bill is unpaid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->boolean('uses_kitchen_screen')->default(true)->after('auto_print_kitchen');
            $table->boolean('uses_bar_screen')->default(true)->after('uses_kitchen_screen');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('skips_screens')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('skips_screens'));
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn(['uses_kitchen_screen', 'uses_bar_screen']));
    }
};
