<?php

use App\Models\Branch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Counter sales: every branch gets one "Sale" table made by the system (no QR code, cannot be
 * renamed or removed). Staff take walk-in / takeaway orders on it and take payment straight away.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->boolean('is_counter')->default(false)->after('is_active');
        });

        Branch::withTrashed()->each(fn (Branch $branch) => $branch->counterTable());
    }

    public function down(): void
    {
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->dropColumn('is_counter');
        });
    }
};
