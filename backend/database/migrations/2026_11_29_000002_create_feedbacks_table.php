<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stars and a comment from the guest after the bill is paid. One per bill, so no fake reviews:
 * only a phone that was at the table during that visit can send it (Services/Feedback/FeedbackService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bill_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('dining_table_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rating'); // 1-5
            $table->string('comment', 500)->nullable();
            $table->string('language', 5)->nullable(); // the guest's menu language
            $table->date('business_date');
            $table->timestamps();

            $table->index(['company_id', 'branch_id', 'business_date']);
        });

        Schema::table('companies', function (Blueprint $table) {
            // 4-5 stars: the thank-you screen offers "Review us on Google".
            $table->string('google_review_url', 500)->nullable()->after('telegram_chat_id');
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('google_review_url'));
        Schema::dropIfExists('feedbacks');
    }
};
