<?php

namespace App\Http\Controllers\Office;

use App\Enums\Feature;
use App\Enums\StaffRole;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Membership;
use App\Models\TableArea;
use App\Models\User;
use App\Services\Ordering\LocationCheck;
use App\Support\BranchScope;
use App\Support\FeatureGate;
use App\Support\MapLink;
use App\Support\MenuLanguages;
use App\Support\QrCode;
use App\Support\Uploads;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Setup menu: branches (areas, branch menu), tables & QR codes, staff, restaurant settings. */
class SetupController extends OfficeController
{
    // ------------------------------------------------------------------ branches

    private function branchQuery(): Builder
    {
        return BranchScope::branches(Branch::query());
    }

    private function findBranch(int $id): Branch
    {
        return $this->branchQuery()->findOrFail($id);
    }

    public function branches(): JsonResponse
    {
        $rows = $this->branchQuery()->withCount(['diningTables' => fn ($q) => $q->where('is_counter', false)])->orderBy('sort_order')->get();

        return $this->ok([
            'rows' => $rows->map(fn (Branch $b) => $this->branchRow($b))->values()->all(),
            'can_create' => $this->isOwner() && ! $this->company()->hasReachedLimit('branches'),
            'at_limit' => $this->company()->hasReachedLimit('branches'),
            'can_reorder' => $this->isOwner(),
        ]);
    }

    private function branchRow(Branch $b): array
    {
        return [
            'id' => $b->id,
            'name' => $b->name,
            'code' => $b->code,
            'phone' => $b->phone,
            'address' => $b->address,
            'tables' => $b->dining_tables_count ?? $b->diningTables()->where('is_counter', false)->count(),
            'is_active' => $b->is_active,
            'day_ends_at' => substr((string) $b->day_ends_at, 0, 5),
            'screens' => collect(['Kitchen' => $b->uses_kitchen_screen, 'Bar' => $b->uses_bar_screen])->filter()->keys()->join(' + ') ?: 'None (all at the counter)',
            'location' => LocationCheck::required($b) ? "On, within {$b->order_radius_m} m" : 'Off',
        ];
    }

    public function branch(int $id): JsonResponse
    {
        $b = $this->findBranch($id);

        return $this->ok($this->branchRow($b) + [
            'receipt_header' => $b->receipt_header,
            'receipt_footer' => $b->receipt_footer,
            'auto_print_kitchen' => (bool) $b->auto_print_kitchen,
            'uses_kitchen_screen' => (bool) $b->uses_kitchen_screen,
            'uses_bar_screen' => (bool) $b->uses_bar_screen,
            'latitude' => $b->latitude !== null ? (float) $b->latitude : null,
            'longitude' => $b->longitude !== null ? (float) $b->longitude : null,
            'require_location' => (bool) $b->require_location,
            'order_radius_m' => (int) ($b->order_radius_m ?? 150),
        ]);
    }

    public function saveBranch(Request $request, ?int $id = null): JsonResponse
    {
        $branch = $id ? $this->findBranch($id) : null;
        if (! $branch) {
            $this->ownerOnly();
            abort_if($this->company()->hasReachedLimit('branches'), 422, 'Your plan has no room for another branch. Upgrade on the "Your plan" page.');
        }
        $companyId = $this->company()->id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('branches', 'code')->where('company_id', $companyId)->whereNull('deleted_at')->ignore($branch?->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'day_ends_at' => ['required', 'date_format:H:i'],
            'is_active' => ['boolean'],
            'receipt_header' => ['nullable', 'string', 'max:500'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'auto_print_kitchen' => ['boolean'],
            'uses_kitchen_screen' => ['boolean'],
            'uses_bar_screen' => ['boolean'],
            'latitude' => ['nullable', 'required_if_accepted:require_location', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_if_accepted:require_location', 'numeric', 'between:-180,180'],
            'require_location' => ['boolean'],
            'order_radius_m' => ['nullable', 'integer', 'min:30', 'max:2000'],
        ], [
            'code.unique' => 'Another branch already uses this code.',
            'latitude.required_if_accepted' => 'Paste the map link or type the shop\'s position first.',
            'longitude.required_if_accepted' => 'Paste the map link or type the shop\'s position first.',
        ]);

        $fields = [
            'name' => $data['name'],
            'code' => $data['code'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'day_ends_at' => $data['day_ends_at'],
            'is_active' => $request->boolean('is_active', true),
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'require_location' => $request->boolean('require_location'),
            'order_radius_m' => (int) ($data['order_radius_m'] ?? 150),
        ];

        // Printing is a plan feature; without it the old values stay.
        if (FeatureGate::allows(Feature::Printing)) {
            $fields += [
                'receipt_header' => $data['receipt_header'] ?? null,
                'receipt_footer' => $data['receipt_footer'] ?? null,
                'auto_print_kitchen' => $request->boolean('auto_print_kitchen'),
            ];
        }

        // Screens change how every order flows: owner only.
        if ($this->isOwner()) {
            $fields += [
                'uses_kitchen_screen' => $request->boolean('uses_kitchen_screen', true),
                'uses_bar_screen' => $request->boolean('uses_bar_screen', true),
            ];
        }

        if ($branch) {
            $branch->update($fields);
        } else {
            $branch = Branch::query()->create($fields + ['company_id' => $companyId, 'sort_order' => (int) Branch::query()->where('company_id', $companyId)->max('sort_order') + 1]);
        }

        return $this->ok(['id' => $branch->id], $id ? 200 : 201);
    }

    public function toggleBranch(Request $request, int $id): JsonResponse
    {
        $this->findBranch($id)->update(['is_active' => $request->boolean('is_active')]);

        return $this->ok();
    }

    public function deleteBranch(int $id): JsonResponse
    {
        $this->ownerOnly();
        $branch = $this->findBranch($id);
        abort_if(Branch::query()->where('company_id', $this->company()->id)->count() <= 1, 422, 'A restaurant needs at least one branch. Switch it off instead.');
        // Soft delete: old orders, bills and reports keep pointing at it.
        $branch->delete();

        return $this->ok();
    }

    public function reorderBranches(Request $request): JsonResponse
    {
        $this->ownerOnly();
        foreach (array_values(array_map('intval', (array) $request->input('ids', []))) as $i => $id) {
            Branch::query()->where('company_id', $this->company()->id)->whereKey($id)->first()?->update(['sort_order' => $i + 1]);
        }

        return $this->ok();
    }

    /** "Paste the shop's Google Maps link": the position in it. */
    public function mapLink(Request $request): JsonResponse
    {
        $point = MapLink::coordinates((string) $request->input('link'));

        return $point ? $this->ok($point) : response()->json(['message' => 'No position found in this link. In Google Maps tap Share → Copy link, or type the numbers.'], 422);
    }

    // --- areas

    public function areas(int $branchId): JsonResponse
    {
        $branch = $this->findBranch($branchId);

        return $this->ok($branch->tableAreas()->withCount('diningTables')->orderBy('sort_order')->get()
            ->map(fn (TableArea $a) => ['id' => $a->id, 'name' => $a->name, 'tables' => $a->dining_tables_count])->values()->all());
    }

    public function saveArea(Request $request, int $branchId, ?int $id = null): JsonResponse
    {
        $branch = $this->findBranch($branchId);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);

        if ($id) {
            $branch->tableAreas()->findOrFail($id)->update(['name' => $data['name']]);
        } else {
            $branch->tableAreas()->create(['name' => $data['name'], 'company_id' => $branch->company_id, 'sort_order' => (int) $branch->tableAreas()->max('sort_order') + 1]);
        }

        return $this->ok();
    }

    public function deleteArea(int $branchId, int $id): JsonResponse
    {
        $area = $this->findBranch($branchId)->tableAreas()->findOrFail($id);
        DB::transaction(function () use ($area) {
            $area->diningTables()->get()->each(fn (DiningTable $t) => $t->update(['table_area_id' => null]));
            $area->delete();
        });

        return $this->ok();
    }

    public function reorderAreas(Request $request, int $branchId): JsonResponse
    {
        $branch = $this->findBranch($branchId);
        foreach (array_values(array_map('intval', (array) $request->input('ids', []))) as $i => $id) {
            $branch->tableAreas()->whereKey($id)->first()?->update(['sort_order' => $i + 1]);
        }

        return $this->ok();
    }

    // --- what this branch sells: availability, branch price, sold out

    public function branchMenu(Request $request, int $branchId): JsonResponse
    {
        $branch = $this->findBranch($branchId);
        $available = $request->query('available');

        $query = BranchMenuItem::query()
            ->where('branch_menu_items.branch_id', $branch->id)
            ->whereHas('menuItem')
            ->with('menuItem.category')
            ->when(trim((string) $request->query('search')), fn (Builder $q, string $s) => $q->whereHas('menuItem', fn (Builder $m) => $m->whereNameLike($s)))
            ->when($request->integer('category'), fn (Builder $q, int $c) => $q->whereHas('menuItem', fn (Builder $m) => $m->where('category_id', $c)))
            ->when($available === '1' || $available === '0', fn (Builder $q) => $q->where('branch_menu_items.is_available', $available === '1'))
            ->join('menu_items', 'menu_items.id', '=', 'branch_menu_items.menu_item_id')
            ->orderBy('menu_items.sort_order')
            ->select('branch_menu_items.*');

        $main = MenuLanguages::of($this->company())[0];

        return $this->ok($this->paged($query->paginate($this->perPage($request, 20)), fn (BranchMenuItem $row) => [
            'id' => $row->id,
            'name' => $row->menuItem->nameIn($main),
            'name_en' => $row->menuItem->nameIn('en'),
            'category' => $row->menuItem->category?->nameIn('en'),
            'company_price' => (int) $row->menuItem->price,
            'price' => $row->price !== null ? (int) $row->price : null,
            'is_available' => (bool) $row->is_available,
            'sold_out' => $row->isSoldOut(),
            'sold_out_until' => $this->iso($row->sold_out_until),
        ]) + [
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
            'categories' => Category::query()->where('company_id', $this->company()->id)->forBranch($branch->id)->orderBy('sort_order')->get()
                ->map(fn (Category $c) => ['id' => $c->id, 'label' => $c->nameIn('en')])->values()->all(),
        ]);
    }

    public function updateBranchMenu(Request $request, int $branchId, int $id): JsonResponse
    {
        $branch = $this->findBranch($branchId);
        /** @var BranchMenuItem $row */
        $row = BranchMenuItem::query()->where('branch_id', $branch->id)->findOrFail($id);

        $data = $request->validate([
            'price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'is_available' => ['boolean'],
            'sold_out' => ['boolean'],
        ]);

        if ($request->has('price')) {
            $row->price = $data['price'];
        }
        if ($request->has('is_available')) {
            $row->is_available = (bool) $data['is_available'];
        }
        $row->save();

        if ($request->has('sold_out')) {
            $data['sold_out'] ? $row->markSoldOut() : $row->markAvailable();
        }

        return $this->ok();
    }

    // ------------------------------------------------------------------ tables & QR codes

    private function tableQuery(): Builder
    {
        // The counter "Sale" table is made by the system: no QR, nothing to edit here.
        return BranchScope::apply(DiningTable::query()->where('company_id', $this->company()->id)->where('is_counter', false));
    }

    public function tables(Request $request): JsonResponse
    {
        $query = $this->tableQuery()
            ->with(['branch', 'area'])
            ->when($request->integer('branch'), fn (Builder $q, int $id) => $q->where('branch_id', $id))
            ->when(trim((string) $request->query('search')), fn (Builder $q, string $s) => $q->where('name', 'like', "%{$s}%"))
            ->orderBy('branch_id')
            ->orderBy('sort_order');

        return $this->ok($this->paged($query->paginate($this->perPage($request, 25)), fn (DiningTable $t) => [
            'id' => $t->id,
            'name' => $t->name,
            'branch_id' => $t->branch_id,
            'branch' => $t->branch?->name,
            'branch_code' => $t->branch?->code,
            'table_area_id' => $t->table_area_id,
            'area' => $t->area?->name,
            'seats' => $t->seats,
            'is_active' => $t->is_active,
            'url' => $t->customerUrl(),
        ]) + [
            'can_create' => ! $this->company()->hasReachedLimit('tables'),
            'areas' => TableArea::query()->where('company_id', $this->company()->id)->orderBy('sort_order')->get(['id', 'branch_id', 'name'])
                ->map(fn ($a) => ['id' => $a->id, 'branch_id' => $a->branch_id, 'name' => $a->name])->all(),
        ]);
    }

    private function tableRules(Request $request, ?DiningTable $table): array
    {
        $branchIds = $this->branchQuery()->pluck('id')->all();

        return [
            'branch_id' => ['required', 'integer', Rule::in($branchIds)],
            'table_area_id' => ['nullable', 'integer', Rule::exists('table_areas', 'id')->where('branch_id', (int) $request->input('branch_id'))],
            'name' => ['required', 'string', 'max:40', Rule::unique('dining_tables', 'name')->where('branch_id', (int) $request->input('branch_id'))->ignore($table?->id)],
            'seats' => ['nullable', 'integer', 'min:1', 'max:99'],
            'is_active' => ['boolean'],
        ];
    }

    public function saveTable(Request $request, ?int $id = null): JsonResponse
    {
        $table = $id ? $this->tableQuery()->findOrFail($id) : null;
        if (! $table) {
            abort_if($this->company()->hasReachedLimit('tables'), 422, 'Your plan has no room for more tables. Upgrade on the "Your plan" page.');
        }

        $data = $request->validate($this->tableRules($request, $table), ['name.unique' => 'This branch already has a table with this name.', 'branch_id.in' => 'Pick one of your branches.']);
        $fields = [
            'branch_id' => (int) $data['branch_id'],
            'table_area_id' => $data['table_area_id'] ?? null,
            'name' => $data['name'],
            'seats' => $data['seats'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ];

        if ($table) {
            $table->update($fields);
        } else {
            $table = DiningTable::query()->create($fields + ['company_id' => $this->company()->id, 'sort_order' => (int) DiningTable::query()->where('branch_id', $fields['branch_id'])->max('sort_order') + 1]);
        }

        return $this->ok(['id' => $table->id], $id ? 200 : 201);
    }

    public function toggleTable(Request $request, int $id): JsonResponse
    {
        $this->tableQuery()->findOrFail($id)->update(['is_active' => $request->boolean('is_active')]);

        return $this->ok();
    }

    /** "Add many tables": T1 … T10 in one go; existing names and the plan limit are skipped. */
    public function addManyTables(Request $request): JsonResponse
    {
        $branchIds = $this->branchQuery()->pluck('id')->all();
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::in($branchIds)],
            'table_area_id' => ['nullable', 'integer', Rule::exists('table_areas', 'id')->where('branch_id', (int) $request->input('branch_id'))],
            'prefix' => ['nullable', 'string', 'max:10'],
            'from' => ['required', 'integer', 'min:1'],
            'to' => ['required', 'integer', 'max:500', 'gte:from'],
        ], ['to.gte' => '"To" must be the same or more than "From".']);

        $company = $this->company();
        $limit = $company->limitFor('tables');
        $room = $limit === null ? PHP_INT_MAX : max(0, $limit - $company->diningTables()->count());
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($data, $company, $room, &$created, &$skipped) {
            foreach (range((int) $data['from'], (int) $data['to']) as $number) {
                $name = trim(($data['prefix'] ?? '').$number);
                $exists = DiningTable::query()->where('branch_id', $data['branch_id'])->where('name', $name)->exists();

                if ($exists || $created >= $room) {
                    $skipped++;

                    continue;
                }

                DiningTable::query()->create([
                    'company_id' => $company->id,
                    'branch_id' => $data['branch_id'],
                    'table_area_id' => $data['table_area_id'] ?? null,
                    'name' => $name,
                    'sort_order' => $number,
                ]);
                $created++;
            }
        });

        return $this->ok([
            'created' => $created,
            'skipped' => $skipped,
            'message' => "Added {$created} tables".($skipped ? ", skipped {$skipped} (already there or plan limit)" : '').'.',
        ]);
    }

    public function deleteTables(Request $request): JsonResponse
    {
        $ids = array_map('intval', (array) $request->input('ids', []));
        $this->tableQuery()->whereKey($ids)->get()->each->delete();

        return $this->ok();
    }

    public function reorderTables(Request $request): JsonResponse
    {
        foreach (array_values(array_map('intval', (array) $request->input('ids', []))) as $i => $id) {
            $this->tableQuery()->whereKey($id)->first()?->update(['sort_order' => $i + 1]);
        }

        return $this->ok();
    }

    /** The old printed QR stops working straight away (copied or shared code). */
    public function newQr(int $id): JsonResponse
    {
        $table = $this->tableQuery()->findOrFail($id);
        $table->regenerateToken();

        return $this->ok(['url' => $table->fresh()->customerUrl()]);
    }

    public function qr(Request $request, int $id): StreamedResponse
    {
        $table = $this->tableQuery()->with('branch')->findOrFail($id);
        $size = $request->boolean('download') ? 800 : 320;
        $name = 'table-'.str($table->branch?->code ?? $table->branch_id)->slug().'-'.str($table->name)->slug().'.svg';

        return response()->streamDownload(function () use ($table, $size) {
            echo QrCode::svg($table->customerUrl(), $size);
        }, $name, ['Content-Type' => 'image/svg+xml'], $request->boolean('download') ? 'attachment' : 'inline');
    }

    // ------------------------------------------------------------------ staff

    private function staffQuery(): Builder
    {
        $query = Membership::query()->where('company_id', $this->company()->id);
        $ids = BranchScope::ids();

        if ($ids === null) {
            return $query;
        }

        // A manager limited to some branches only sees staff of those branches (and themselves).
        return $query->where(fn (Builder $q) => $q
            ->where('user_id', Auth::id())
            ->orWhereIn('user_id', DB::table('branch_user')->whereIn('branch_id', $ids)->select('user_id')));
    }

    /** @return array<int, int> */
    public static function branchIdsOf(Membership $membership): array
    {
        return DB::table('branch_user')
            ->join('branches', 'branches.id', '=', 'branch_user.branch_id')
            ->where('branches.company_id', $membership->company_id)
            ->where('branch_user.user_id', $membership->user_id)
            ->pluck('branch_user.branch_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Non-owners pick branches once the restaurant has more than one. */
    private function needsBranches(?string $role): bool
    {
        return $role !== null && $role !== StaffRole::Owner->value && $this->company()->branches()->count() > 1;
    }

    /** Managers cannot create owners. */
    private function mayGiveRole(?string $role): bool
    {
        return $role !== StaffRole::Owner->value || BranchScope::seesAllBranches();
    }

    /** Only owners may change or remove an owner. */
    private function protectsOwner(Membership $record): bool
    {
        return $record->role === StaffRole::Owner && $record->user_id !== Auth::id() && ! BranchScope::seesAllBranches();
    }

    /**
     * Saves the ticked branches. A limited manager only changes their own branches; the
     * person's other branches stay as the owner set them. Owners get no rows.
     *
     * @param  array<int, int|string>|null  $selected
     */
    private function syncBranches(Membership $membership, ?array $selected): void
    {
        $companyBranches = Branch::query()->where('company_id', $membership->company_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $mine = BranchScope::ids() ?? $companyBranches;
        $current = self::branchIdsOf($membership);

        $wanted = $membership->role === StaffRole::Owner
            ? []
            : array_values(array_unique(array_merge(
                array_diff($current, $mine),
                array_intersect(array_map('intval', $selected ?? []), $mine),
            )));

        DB::table('branch_user')->where('user_id', $membership->user_id)->whereIn('branch_id', $companyBranches)->delete();
        DB::table('branch_user')->insert(array_map(fn ($id) => ['branch_id' => $id, 'user_id' => $membership->user_id], $wanted));
    }

    public function staff(Request $request): JsonResponse
    {
        $manyBranches = $this->company()->branches()->count() > 1;
        $query = $this->staffQuery()
            ->with('user')
            ->when(trim((string) $request->query('search')), fn (Builder $q, string $s) => $q->whereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->when($request->query('role'), fn (Builder $q, string $role) => $q->where('role', $role))
            ->orderByRaw("case role when 'owner' then 0 when 'manager' then 1 else 2 end")
            ->orderBy('id');

        $branchNames = Branch::query()->where('company_id', $this->company()->id)->pluck('name', 'id');

        return $this->ok($this->paged($query->paginate($this->perPage($request, 20)), function (Membership $m) use ($manyBranches, $branchNames) {
            $ids = self::branchIdsOf($m);
            $branches = $m->role === StaffRole::Owner || ! $manyBranches
                ? 'All branches'
                : (collect($ids)->map(fn ($id) => $branchNames[$id] ?? null)->filter()->implode(', ') ?: 'None: cannot work anywhere');

            return [
                'id' => $m->id,
                'user_id' => $m->user_id,
                'name' => $m->user?->name,
                'email' => $m->user?->email,
                'phone' => $m->user?->phone,
                'role' => $m->role->value,
                'role_label' => $m->role->getLabel(),
                'branch_ids' => $ids,
                'branches' => $branches,
                'is_active' => $m->is_active,
                'has_pin' => $m->pin_hash !== null,
                'is_me' => $m->user_id === Auth::id(),
                'can_edit' => ! $this->protectsOwner($m),
                'can_remove' => $m->user_id !== Auth::id() && ! $this->protectsOwner($m),
            ];
        }) + [
            'roles' => collect(StaffRole::cases())
                ->reject(fn (StaffRole $r) => $r === StaffRole::Owner && ! BranchScope::seesAllBranches())
                ->map(fn (StaffRole $r) => ['value' => $r->value, 'label' => $r->getLabel()])->values()->all(),
            'branches' => BranchScope::branches(Branch::query())->orderBy('sort_order')->get(['id', 'name'])->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->all(),
            'many_branches' => $manyBranches,
            'can_create' => ! $this->company()->hasReachedLimit('staff'),
        ]);
    }

    public function saveStaff(Request $request, ?int $id = null): JsonResponse
    {
        /** @var Membership|null $membership */
        $membership = $id ? $this->staffQuery()->with('user')->findOrFail($id) : null;
        abort_if($membership && $this->protectsOwner($membership), 403, 'Only an owner can change an owner.');
        if (! $membership) {
            abort_if($this->company()->hasReachedLimit('staff'), 422, 'Your plan has no room for more staff. Upgrade on the "Your plan" page.');
        }
        $self = $membership?->user_id === Auth::id();
        $role = $self ? $membership->role->value : (string) $request->input('role');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => [$membership ? 'nullable' : 'required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => [$membership ? 'nullable' : 'required', 'string', 'min:8'],
            'role' => [$self ? 'nullable' : 'required', Rule::in(array_map(fn (StaffRole $r) => $r->value, StaffRole::cases()))],
            'branch_ids' => [! $self && $this->needsBranches($role) ? 'required' : 'nullable', 'array', ! $self && $this->needsBranches($role) ? 'min:1' : 'min:0'],
            'branch_ids.*' => ['integer'],
            'pin' => ['nullable', 'regex:/^\d{4,6}$/'],
            'is_active' => ['boolean'],
        ], [
            'branch_ids.required' => 'Tick at least one branch they work at.',
            'branch_ids.min' => 'Tick at least one branch they work at.',
            'pin.regex' => 'The PIN is 4 to 6 digits.',
            'password.required' => 'Set a password for the new account (8 or more characters).',
        ]);

        if (! $this->mayGiveRole($role)) {
            throw ValidationException::withMessages(['role' => 'Only an owner can make someone an owner.']);
        }

        $membership = DB::transaction(function () use ($membership, $data, $role, $self, $request) {
            if (! $membership) {
                $email = strtolower($data['email']);
                if (Membership::query()->where('company_id', $this->company()->id)->whereHas('user', fn ($q) => $q->where('email', $email))->exists()) {
                    throw ValidationException::withMessages(['email' => 'This person is already on your staff list.']);
                }

                // Someone who already has an account keeps their password.
                $user = User::query()->firstWhere('email', $email) ?? User::query()->create([
                    'name' => $data['name'],
                    'email' => $email,
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'],
                ]);

                $membership = Membership::query()->create([
                    'company_id' => $this->company()->id,
                    'user_id' => $user->id,
                    'role' => $role,
                    'is_active' => $request->boolean('is_active', true),
                    'pin_hash' => ! empty($data['pin']) ? bcrypt($data['pin']) : null,
                ]);
                $this->syncBranches($membership, $data['branch_ids'] ?? []);

                return $membership;
            }

            $membership->user->update(array_filter([
                'name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''));

            $changes = [];
            if (! $self) {
                $changes['role'] = $role;
                $changes['is_active'] = $request->boolean('is_active', $membership->is_active);
            }
            if (! empty($data['pin'])) {
                $changes['pin_hash'] = bcrypt($data['pin']);
            }
            $membership->update($changes);

            // People cannot change their own branches.
            if (! $self) {
                $this->syncBranches($membership->fresh(), $data['branch_ids'] ?? []);
            }

            return $membership;
        });

        return $this->ok(['id' => $membership->id], $id ? 200 : 201);
    }

    public function toggleStaff(Request $request, int $id): JsonResponse
    {
        $membership = $this->staffQuery()->findOrFail($id);
        abort_if($membership->user_id === Auth::id(), 422, 'You cannot switch yourself off.');
        abort_if($this->protectsOwner($membership), 403, 'Only an owner can change an owner.');
        $membership->update(['is_active' => $request->boolean('is_active')]);

        return $this->ok();
    }

    /** They lose access to this restaurant. Their account and past records stay. */
    public function removeStaff(int $id): JsonResponse
    {
        $membership = $this->staffQuery()->findOrFail($id);
        abort_if($membership->user_id === Auth::id(), 422, 'You cannot remove yourself.');
        abort_if($this->protectsOwner($membership), 403, 'Only an owner can remove an owner.');

        DB::transaction(function () use ($membership) {
            $branches = Branch::query()->where('company_id', $membership->company_id)->pluck('id');
            DB::table('branch_user')->where('user_id', $membership->user_id)->whereIn('branch_id', $branches)->delete();
            $membership->delete();
        });

        return $this->ok();
    }

    // ------------------------------------------------------------------ restaurant settings (owner)

    public function settings(): JsonResponse
    {
        $this->ownerOnly();
        $c = $this->company();
        $languages = MenuLanguages::of($c);

        return $this->ok([
            'name' => $c->name,
            'phone' => $c->phone,
            'email' => $c->email,
            'contact_telegram' => $c->contact_telegram,
            'tagline' => $c->tagline,
            'google_review_url' => $c->google_review_url,
            'main_language' => $languages[0],
            'more_languages' => array_slice($languages, 1),
            'language_options' => MenuLanguages::LABELS,
            'logo_url' => Uploads::url($c->logo_path),
            'cover_url' => Uploads::url($c->cover_path),
            'khqr_url' => Uploads::url($c->khqr_image_path),
            'currency' => $c->currency,
            'khr_per_usd' => (int) $c->khr_per_usd,
            'vat_bp' => (int) $c->vat_bp,
            'service_charge_bp' => (int) $c->service_charge_bp,
            'prices_include_vat' => (bool) $c->prices_include_vat,
            'telegram_chat_id' => $c->telegram_chat_id,
            'stock_warn_days' => (int) ($c->stock_warn_days ?? 3),
            'stock_notice_days' => (int) ($c->stock_notice_days ?? 7),
        ]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $this->ownerOnly();
        if (is_string($request->input('payload'))) {
            $request->merge(json_decode($request->input('payload'), true) ?: []);
        }
        $c = $this->company();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'contact_telegram' => ['nullable', 'string', 'max:64'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'google_review_url' => ['nullable', 'url', 'max:500'],
            'main_language' => ['required', Rule::in(array_keys(MenuLanguages::SUPPORTED))],
            'more_languages' => ['nullable', 'array'],
            'more_languages.*' => [Rule::in(array_keys(MenuLanguages::SUPPORTED))],
            'logo' => $this->imageRule(2048),
            'cover' => $this->imageRule(4096),
            'khqr' => $this->imageRule(2048),
            'currency' => ['required', 'in:USD,KHR'],
            'khr_per_usd' => ['required', 'integer', 'min:1000', 'max:10000'],
            'vat_bp' => ['required', 'integer', 'min:0', 'max:3000'],
            'service_charge_bp' => ['required', 'integer', 'min:0', 'max:3000'],
            'prices_include_vat' => ['boolean'],
            'telegram_chat_id' => ['nullable', 'string', 'max:64'],
            'stock_warn_days' => ['required', 'integer', 'min:1', 'max:60'],
            'stock_notice_days' => ['required', 'integer', 'min:1', 'max:90', 'gte:stock_warn_days'],
        ], [
            'stock_notice_days.gte' => '"Low" must be the same or more days than "Medium".',
            'vat_bp.max' => 'VAT can be at most 30%.',
            'service_charge_bp.max' => 'Service charge can be at most 30%.',
        ]);

        $fields = [
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'contact_telegram' => $data['contact_telegram'] ?? null,
            'tagline' => $data['tagline'] ?? null,
            'languages' => MenuLanguages::clean([$data['main_language'], ...($data['more_languages'] ?? [])]),
            'logo_path' => $this->picture($request, 'logo', $c->logo_path, 'logos'),
            'cover_path' => $this->picture($request, 'cover', $c->cover_path, 'covers'),
            'khqr_image_path' => $this->picture($request, 'khqr', $c->khqr_image_path, 'khqr'),
            'currency' => $data['currency'],
            'khr_per_usd' => (int) $data['khr_per_usd'],
            'vat_bp' => (int) $data['vat_bp'],
            'service_charge_bp' => (int) $data['service_charge_bp'],
            'prices_include_vat' => $request->boolean('prices_include_vat'),
        ];

        // Plan features: without them the old values stay.
        if (FeatureGate::allows(Feature::Feedback)) {
            $fields['google_review_url'] = $data['google_review_url'] ?? null;
        }
        if (FeatureGate::allows(Feature::Telegram)) {
            $fields['telegram_chat_id'] = $data['telegram_chat_id'] ?? null;
        }
        if (FeatureGate::allows(Feature::Inventory)) {
            $fields['stock_warn_days'] = (int) $data['stock_warn_days'];
            $fields['stock_notice_days'] = (int) $data['stock_notice_days'];
        }

        $c->update($fields);

        return $this->ok(['ok' => true]);
    }
}
