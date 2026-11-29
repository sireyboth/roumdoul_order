<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Enums\Feature;
use App\Models\Concerns\Auditable;
use App\Support\Uploads;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model implements HasAvatar, HasName
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'email', 'phone', 'contact_telegram', 'logo_path', 'cover_path', 'tagline', 'khqr_image_path', 'timezone', 'currency', 'languages', 'khr_per_usd',
        'vat_bp', 'service_charge_bp', 'prices_include_vat', 'status', 'trial_ends_at',
        'telegram_chat_id', 'google_review_url', 'coreos_company_id', 'stock_warn_days', 'stock_notice_days',
    ];

    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'trial_ends_at' => 'datetime',
            'prices_include_vat' => 'boolean',
            'languages' => 'array',
            'stock_warn_days' => 'integer',
            'stock_notice_days' => 'integer',
        ];
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return Uploads::url($this->logo_path);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(Membership::class)
            ->withPivot(['id', 'role', 'is_active'])
            ->withTimestamps();
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function termsAcceptances(): HasMany
    {
        return $this->hasMany(TermsAcceptance::class);
    }

    public function planInvoices(): HasMany
    {
        return $this->hasMany(PlanInvoice::class);
    }

    /** Does the current plan include this feature? (docs/roadmap.md C1) */
    public function hasFeature(Feature $feature): bool
    {
        return (bool) $this->subscription?->plan?->hasFeature($feature);
    }

    /**
     * An unpaid renewal more than the grace days late: the back office turns read-only
     * (orders and staff screens keep working). Cached for the request.
     */
    public function overdueInvoice(): ?PlanInvoice
    {
        return once(fn () => $this->planInvoices()
            ->pending()
            ->where('kind', '!=', PlanInvoice::KIND_UPGRADE)
            ->where('due_at', '<', now()->subDays((int) config('tok.billing_grace_days')))
            ->orderBy('due_at')
            ->first());
    }

    public function isReadOnly(): bool
    {
        return $this->overdueInvoice() !== null;
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function tableAreas(): HasMany
    {
        return $this->hasMany(TableArea::class);
    }

    /** Tables guests sit at. The counter "Sale" table is left out: no QR, not in plan limits or the back office. */
    public function diningTables(): HasMany
    {
        return $this->hasMany(DiningTable::class)->where('is_counter', false);
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(Ingredient::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function stockBatches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function stockReceipts(): HasMany
    {
        return $this->hasMany(StockReceipt::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }

    public function optionGroups(): HasMany
    {
        return $this->hasMany(OptionGroup::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(Option::class);
    }

    public function branchMenuItems(): HasMany
    {
        return $this->hasMany(BranchMenuItem::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    public function dailyBranchSales(): HasMany
    {
        return $this->hasMany(DailyBranchSale::class);
    }

    public function dailyItemSales(): HasMany
    {
        return $this->hasMany(DailyItemSale::class);
    }

    public function floorPlans(): HasMany
    {
        return $this->hasMany(FloorPlan::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /** Can customers order right now? Trials count until their end date. */
    public function isOperational(): bool
    {
        return match ($this->status) {
            CompanyStatus::Active => true,
            CompanyStatus::Trial => $this->trial_ends_at === null || $this->trial_ends_at->isFuture(),
            default => false,
        };
    }

    /**
     * Plan limits (null = unlimited). Checked before creating branches, tables
     * or staff so going over the plan is a clear message, not a billing dispute.
     */
    public function limitFor(string $resource): ?int
    {
        $plan = $this->subscription?->plan;

        return match ($resource) {
            'branches' => $plan?->max_branches,
            'tables' => $plan?->max_tables,
            'staff' => $plan?->max_staff,
            default => null,
        };
    }

    public function hasReachedLimit(string $resource): bool
    {
        $limit = $this->limitFor($resource);

        if ($limit === null) {
            return false;
        }

        $count = match ($resource) {
            'branches' => $this->branches()->count(),
            'tables' => $this->diningTables()->count(),
            'staff' => $this->memberships()->count(),
            default => 0,
        };

        return $count >= $limit;
    }
}
