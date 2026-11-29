<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A guest's stars (1-5) and comment after paying. Created only by Services/Feedback/FeedbackService. */
class Feedback extends Model
{
    use BelongsToCompany;

    /** 1-3 stars: shown to the restaurant only (Telegram alert), never sent on to Google. */
    public const LOW = 3;

    protected $table = 'feedbacks';

    protected $fillable = ['company_id', 'branch_id', 'bill_id', 'dining_table_id', 'rating', 'comment', 'language', 'business_date'];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'business_date' => 'date',
        ];
    }

    public function isLow(): bool
    {
        return $this->rating <= self::LOW;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }
}
