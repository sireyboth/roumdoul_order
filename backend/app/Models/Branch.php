<?php

namespace App\Models;

use App\Enums\StaffRole;
use App\Enums\Station;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Services\MenuSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Branch extends Model
{
    use Auditable, BelongsToCompany, SoftDeletes;

    protected $fillable = [
        'company_id', 'name', 'code', 'address', 'phone', 'latitude', 'longitude',
        'day_ends_at', 'opening_hours', 'is_active', 'sort_order', 'coreos_branch_id',
        'receipt_header', 'receipt_footer', 'auto_print_kitchen', 'uses_kitchen_screen', 'uses_bar_screen', 'require_location', 'order_radius_m',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'opening_hours' => 'array',
            'is_active' => 'boolean',
            'auto_print_kitchen' => 'boolean',
            'uses_kitchen_screen' => 'boolean',
            'uses_bar_screen' => 'boolean',
            'require_location' => 'boolean',
            'order_radius_m' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // A new branch starts with the whole company menu available.
        static::created(fn (self $branch) => app(MenuSync::class)->ensureRowsForBranch($branch));

        // Every branch has a counter "Sale" table for walk-in and takeaway orders.
        static::created(fn (self $branch) => $branch->counterTable());

        // The second branch: everyone who worked at the only branch so far stays there
        // (without this, branch limits would start with nobody assigned anywhere).
        static::created(function (self $branch) {
            $others = self::query()->where('company_id', $branch->company_id)->whereKeyNot($branch->id)->pluck('id');

            if ($others->count() !== 1) {
                return;
            }

            $assigned = DB::table('branch_user')->whereIn('branch_id', $others)->pluck('user_id');

            Membership::query()
                ->where('company_id', $branch->company_id)
                ->where('role', '!=', StaffRole::Owner->value)
                ->whereNotIn('user_id', $assigned)
                ->pluck('user_id')
                ->each(fn ($userId) => DB::table('branch_user')->insert(['branch_id' => $others->first(), 'user_id' => $userId]));
        });
    }

    public function tableAreas(): HasMany
    {
        return $this->hasMany(TableArea::class)->orderBy('sort_order');
    }

    /** Tables guests sit at (without the counter "Sale" table, see counterTable()). */
    public function diningTables(): HasMany
    {
        return $this->hasMany(DiningTable::class)->where('is_counter', false)->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Where an item's ticket really goes at this branch: its station if the branch uses that
     * screen, otherwise Counter (no screen; the item is made at the counter).
     */
    public function screenFor(Station $station): Station
    {
        return match ($station) {
            Station::Kitchen => $this->uses_kitchen_screen === false ? Station::Counter : Station::Kitchen,
            Station::Bar => $this->uses_bar_screen === false ? Station::Counter : Station::Bar,
            Station::Counter => Station::Counter,
        };
    }

    /**
     * The branch's counter table ("Sale"), made by the system on first use. Customers can't open
     * it by QR; staff order on it and take payment straight away. If the restaurant already has a
     * table called "Sale", the counter is called "Counter sale" instead.
     */
    public function counterTable(): DiningTable
    {
        $existing = DiningTable::query()->where('branch_id', $this->id)->where('is_counter', true)->first();
        if ($existing) {
            return $existing;
        }

        $taken = DiningTable::query()->where('branch_id', $this->id)->where('name', DiningTable::COUNTER_NAME)->exists();

        return DiningTable::query()->create([
            'company_id' => $this->company_id,
            'branch_id' => $this->id,
            'name' => $taken ? 'Counter sale' : DiningTable::COUNTER_NAME,
            'is_counter' => true,
            'is_active' => true,
        ]);
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(BranchMenuItem::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function serviceRequests(): HasMany
    {
        return $this->hasMany(ServiceRequest::class);
    }

    /**
     * Today's business date for this branch. A café open until 2 AM counts a
     * 01:30 sale toward the previous day, so daily totals match the shift.
     */
    public function businessDate(?\DateTimeInterface $at = null): string
    {
        $tz = $this->company?->timezone ?? 'Asia/Phnom_Penh';
        $local = Carbon::instance($at ?? now())->setTimezone($tz);
        $cutoff = substr((string) ($this->day_ends_at ?? '04:00:00'), 0, 5);

        return ($local->format('H:i') < $cutoff ? $local->subDay() : $local)->toDateString();
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }
}
