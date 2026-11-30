<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One refused or suspicious request. Written only by App\Support\SecurityLog. */
class SecurityEvent extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Days kept before `model:prune` removes them. */
    public const KEEP_DAYS = 90;

    protected $fillable = [
        'event', 'company_id', 'user_id', 'email', 'ip', 'subject', 'user_agent', 'context',
    ];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
