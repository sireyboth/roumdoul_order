<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refused or suspicious requests (wrong passwords, wrong PINs, another restaurant's
 * data, rate limits, orders from outside the shop). Read by `security:watch`, which
 * tells the Roumdoul team on Telegram when a pattern looks like an attack.
 * Not money rows: kept 90 days, then pruned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('event', 40);
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('email')->nullable();
            $table->string('ip', 45)->nullable();
            // What was targeted, for grouping: "table:12", "branch:3", "office:demo-cafe", "staff-login".
            $table->string('subject', 120)->nullable();
            $table->string('user_agent')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['event', 'created_at']);
            $table->index(['company_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
    }
};
