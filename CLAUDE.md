# Roumdoul Order: guide for Claude

QR ordering SaaS for restaurants and cafés in Cambodia, sold by Roumdoul. Customers scan a QR code on the table, order from their phone, the kitchen and waiters work from staff screens, and owners manage everything in a back office. Multi-tenant: many restaurants (companies) on one system, each with branches.

**Goal of Step 1:** a product good enough to sell to real cafés, even if not every feature is finished.

Read these before larger changes:
- `docs/architecture.md`: how the parts connect and how data flows (order, menu, money)
- `docs/how-it-works.md`: plain-language walkthrough with Mermaid diagrams (orders, money, stock: deduction, cancel, stock in, waste, counts, alerts). Update it when one of those flows changes
- `docs/database.md`: every table, column, index, plus the planned part B / Step 2 tables
- `docs/roadmap.md`: what is done, what is next, the exact scope of the next task
- `docs/user-guide.md`: how each person uses the system (owner setup, customer, kitchen, waiter, cashier, daily checks, troubleshooting). Update it when a screen or label changes
- `docs/step2-features.md`: how each Step 2 feature should work (upsell pop-up, combos, feedback, multi-language, kiosk, multi-branch, automatic KHQR, split bill)

## Stack

| Part | Tech | Where |
|---|---|---|
| Backend, API | PHP 8.2+, Laravel 12, Sanctum | `backend/` |
| Platform admin `/admin` (Roumdoul team) | Filament 5 (no tenancy) | `backend/app/Filament/Admin` |
| Restaurant back office `/office/{company-slug}` (owners, managers) | Next.js page + Laravel API `/api/office/*` | `frontend/src/app/office`, `frontend/src/components/office`, `backend/app/Http/Controllers/Office` |
| Customer site `/t/{qr_token}` and staff screens `/staff/*` | Next.js 16 (App Router), React 19, TypeScript, Tailwind 4 | `frontend/` |
| Database | MySQL 8 / MariaDB 10.4 (XAMPP on the dev PC). Tests: SQLite in memory | |
| Cache / queue | `database` driver locally on Windows, Redis (predis) in production | |
| Live updates | Laravel Reverb (`App\Support\Live`, `frontend/src/lib/live.ts`); polling stays as fallback (30 s when connected, else customer 5 s, staff 3–4 s) | |

Not related to `coreos_roumdoul` (separate HR product). We only keep `coreos_company_id` / `coreos_branch_id` columns for a future link.

## Commands

```bat
:: backend
cd backend
composer install
php artisan migrate:fresh --seed   :: demo café + logins (prints QR links)
php artisan serve                  :: http://localhost:8000
php artisan test                   :: must stay green
php artisan schedule:work          :: Telegram day-end summary + plan renewals + attack alerts (start.bat opens it)
php artisan reverb:start           :: live updates on :8080 (start.bat opens it; screens poll without it)
php artisan reports:rebuild        :: recompute report tables (optionally a date)
php artisan admin:create           :: platform admin on a server (no demo data); rerun to reset password
php artisan security:watch         :: attack alerts to the team Telegram (scheduled every 5 min; thresholds in config/security.php)

:: frontend (second terminal)
cd frontend
npm install
npm run dev                        :: http://localhost:3000
npm run lint && npx tsc --noEmit   :: must stay clean
```

Demo logins (password `password`): `owner@roumdoul.test` (/office, manager PIN `1234`), `admin@roumdoul.test` (/admin), `kitchen@`, `waiter@`, `cashier@`, `stock@roumdoul.test` (/staff). The demo café has stock items, recipes and one delivery (`DemoStockSeeder`).

## How requests flow

- **Customer phone** → Next.js `/t/{token}` (server component fetches menu) and `/api/t/{token}/{session|orders|requests}` (route handler proxy) → Laravel `/api/public/tables/{token}/...`. The browser never talks to Laravel directly; `API_URL` is server-only.
- **Staff screens** → Next.js `/api/staff/*` proxy (forwards `Authorization: Bearer`) → Laravel `/api/staff/*` (Sanctum token from `POST /api/staff/login`).
- **Owners / managers** → Next.js `/office` (sign in, sign up, reset password, register a restaurant) and `/office/{slug}/*` → Next.js `/api/office/*` proxy → Laravel `/api/office/*` (Sanctum token with the `office` ability from `POST /api/office/login`; session in `localStorage` `ro-office-session`). Restaurant pages call `/api/office/c/{slug}/...`; middleware `office` (`App\Http\Middleware\OfficeTenant`) checks the person is an active owner/manager there and sets `App\Support\Tenant` for that request only. Old `/app/...` links on Laravel redirect to `/office/...` (`routes/web.php`). Password reset emails link to `/office/reset-password`.

## Rules that must never be broken

1. **Money = integers in minor units** (USD cents, or whole riel for KHR companies). Use `App\Support\Money` to convert/format. Never floats, never trust prices from the client: `OrderPlacer` recomputes everything.
2. **Snapshot history:** order items copy names/prices/options; bills/payments (part B) copy the riel rate.
3. **Tenant isolation:**
   - Back office API: every query is limited explicitly with `TenantScope::apply($query)` (or `where('company_id', ...)`) and new rows get `company_id` from `Tenant` (trait `BelongsToCompany`). Never trust ids from the page: look rows up through a scoped query (`findOrFail` → 404 for another restaurant's rows).
   - Public API: company/branch come **only** from the table token (`MenuBuilder::resolveTable`).
   - Staff API: every endpoint calls `StaffAccess::authorize($user, $branch, $roles)`.
   - **Branches:** owners see every branch; everyone else only the branches ticked on the Staff page (`branch_user`; a one-branch restaurant needs none). Back-office endpoints with `branch_id` use `BranchScope::apply()`, branch pickers use `BranchScope::branches()`, reports take `BranchScope::ids()`. Any new branch screen must do the same.
   - **Branch menus:** `categories`, `menu_items`, `option_groups` have `branch_id` (empty = company, owner only; set = that branch's own, its manager). Menus and orders use `->forBranch($id)` (trait `BranchMenuOwner`); back-office menu endpoints (`Office/MenuController`) use `App\Support\MenuAccess` (`visible()`, `canChange()`, `isOwner()`, `ownerBranchFor()`); the page shows "Belongs to" with `components/office/menu-shared.tsx`. Company-wide pages (Restaurant settings, Your plan, new branch) are owner only (`ownerOnly()`).
4. **Orders only from inside the shop:** when a branch has `require_location` and a map point, public orders and service requests must send `location` {lat, lng, accuracy}; `Services/Ordering/LocationCheck::enforce()` refuses with 422 + `code` (`location_required` / `location_too_far`). Staff (waiter) orders are never checked. Browsers only share location on https.
5. **Idempotency:** order (and later payment) creation takes an `idempotency_key`; a retry returns the existing record.
6. **Set menus:** a set order line = one priced row (station `counter`) + one $0 row per chosen part with `parent_id` (`OrderPlacer::priceSet`). Anything that lists order items must handle `kind` = `set` / `part` from `OrderPresenter::items()` (kitchen screens skip the set row; bills, receipts, history show parts indented without price; "items sold" counts the set once).
7. **Order status** changes only via `Order::moveTo()`; allowed moves live in `App\Enums\OrderStatus::canMoveTo()`. Cancel requires a reason and writes the audit log.
8. **Menu names are JSON per language** (`name`, `menu_items.description`: `{"km","en","zh"}`, `App\Support\MenuLanguages`). In PHP `$x->name_en` / `name_km` / `name_zh` still read and write (trait `HasTranslatedName`, falls back en ↔ km), but **queries must use `name->en` or `whereNameLike()`**; those columns no longer exist. Back-office name inputs are `NamesFields` in `components/office/form.tsx` (one box per language of the restaurant, first = required); the API validates with `nameRules()` / `listNameRules()` (every language needs a rule, or Laravel drops it from the validated data). A new language = add it to `MenuLanguages::SUPPORTED` and `frontend/src/lib/i18n.ts` (every string) together.
9. **Menu cache:** never cache a menu without the version in the key; models using `BumpsMenuVersion` bump it on change. If you change option groups of an item via a pivot, call `bumpMenuVersion()` yourself.
10. **Business date:** use `Branch::businessDate()`, not `now()->toDateString()`.
11. **Never hard-delete** orders or money rows (also `plan_invoices` and `subscriptions`); cancel / void / refund with a reason instead. Plan changes go through `SubscriptionService` only.
12. **Stock:** quantities are integers in thousandths of the ingredient's base unit (`App\Support\StockQty`), never floats. Stock changes only through `Services/Stock/StockService` (it writes `stock_movements`; never edit levels, batches or movements by hand). Orders deduct inside the `OrderPlacer` transaction; a cancel restores via `Order::moveTo()`. Stock may go below zero (selling never stops).
13. **Plan features:** a built feature must be checked with `Company::hasFeature(Feature::X)` / `FeatureGate` wherever it shows (back office: `<Locked feature>` box + disabled fields, flags in `/context` `features`; staff/customer: hidden; API: refuse or keep the old value). New feature = add a `Feature` case; mark it in `isBuilt()` in the same change that finishes it. `PlanBillingTest` enforces this.

## Code layout (backend)

- `app/Models` – Eloquent models (incl. `FloorPlan`: drawn table layout per branch × area; `MenuItem::suggestions()` = "Goes well with"; `Feedback`: guest stars after paying; `ComboStep` / `ComboChoice`: set menus, `MenuItem::isCombo()`, `OrderItem::parts()` / `parent`). Concerns: `BelongsToCompany`, `BumpsMenuVersion`, `Auditable`, `HasTranslatedName`. Cast `App\Casts\TranslatedText`.
- `app/Services` – `MenuBuilder` (token → table, cached branch menu), `MenuSync` (branch × item rows), `CompanyProvisioner` (new restaurant), `AuditLogger`, `TelegramNotifier`, `Ordering/OrderPlacer|OrderPresenter|ServiceRequests`, `Billing/BillCalculator` (pure bill maths) `|BillService` (open, discount, pay, void, refund) `|BillPresenter`, `Billing/ShiftService` (cash drawer: open, cash in/out, close, expected cash), `Reports/DailySales` (rebuild a branch-day of the report tables) `|SalesReport` (dashboard numbers) `|BranchComparison` (Compare branches page) `|CsvExport`, `Feedback/FeedbackService` (guest rating after paying: proved by `TableSession::visitRef()`, one per bill, 1–3 stars → Telegram, 4–5 → Google review link), `Subscriptions/PlanQuote` (pure plan-change maths: upgrade = difference for the days left, downgrade at renewal) `|SubscriptionService` (change plan, invoices, confirm / void, renewals, overdue) `|PlatformAlerts` (Telegram to the Roumdoul team group), `Security/SecurityWatch` (every 5 min via `security:watch`: patterns in `security_events` (password guessing, wrong PINs, other restaurants' data, spam, orders from outside) and many voids/refunds per day in `audit_logs` → `PlatformAlerts::security()`, each pattern once an hour; /admin → Security events lists them).
- `app/Services/Stock` – `RecipeResolver` (order line + option snapshot → ingredient amounts), `StockService` (deduct / restore for orders, receive, waste, count; batches first-to-expire-first-out, value from batch cost), `StockAlerts` (High / Medium / Low), `StockReport` (dashboard numbers vs the period before), `StockSpreadsheet` (CSV / .xlsx import and export via openspout).
- `app/Jobs/RebuildDailySales`, `app/Console/Commands` – `reports:rebuild`, `reports:daily-summary` (scheduled every 15 min in `routes/console.php`), `subscriptions:run` (hourly: renewal invoices, late payments).
- `app/Support/Live` + `app/Events/BranchChanged|TableChanged` + `routes/channels.php` – live updates (no data in events; screens re-fetch).
- `app/Http/Middleware/UseCompanyTimezone` – back office shows times in the company time zone.
- `app/Support` – `Money` (incl. riel rounding/conversion), `QrCode`, `Tenant`, `TenantScope`, `StaffAccess`, `ManagerPin` (owner/manager PIN approval, rate-limited), `SignInBlock` (right password but not allowed in: says why and who can fix it; used by `Filament/Auth/Login` for /admin, by `POST /api/office/login` and by the staff login. Wrong passwords keep the plain message), `SignInLimit` (wrong-password limits for staff and back-office sign-in: 8/min per email + address, and 20 per 15 min per account from any address so a changed or faked address can't guess forever; a password reset unlocks), `FeatureGate` (plan features: back office shows locked + "Available on <plan>", staff APIs 403 `feature_not_in_plan`), `ReadOnlyGuard` (late plan payment: no back-office saves except paying; 423 `read_only`), `SecurityLog` (writes refused/suspicious requests to `security_events`: wrong password or PIN, `StaffAccess`/`OfficeTenant` 403, rate limits, location refusals, open-order cap; capped 20 per event per IP per minute, kept 90 days. Call it wherever you refuse something an attacker would try, never inside a DB transaction that rolls back, see `OrderPlacer` + `TooManyOpenOrders`), `Terms` ("I agree" checkbox + `terms_acceptances` proof; version = `tok.terms_version`, must equal `TERMS_VERSION` in `frontend/src/lib/terms.ts`).
- `app/Enums` – `OrderStatus`, `StaffRole`, `CompanyStatus`, `Station`, `BillStatus`, `PaymentMethod`, `InvoiceStatus`, `Feature` (plan features; when you finish one, mark it in `isBuilt()` in the same change so the start page drops "Coming soon").
- `app/Http/Controllers/Api` – `PublicMenuController`, `PublicOrderController`, `StaffAuthController`, `StaffBoardController` (waiters are view only: clearing calls and sold-out = owner/manager/cashier; moving orders = also kitchen), `StaffCashierController` (cashier tables/bills/payments + waiter orders), `StaffShiftController` (cash drawer), `StaffPrintController` (receipt / ticket data), `StaffFloorController` (floor plan: GET any staff, PUT owner/manager), `StaffStockController` (stock list + alerts + suppliers, receive, waste, count, add a unit to an item, item history, label data; roles owner/manager/stock/cashier/kitchen; no PIN), `StaffStockSetupController` (items + units via `Services/Stock/IngredientEditor`, suppliers, paged history, Excel import / export; items/suppliers/Excel = owner/manager/stock; nothing deleted, only hidden), `StaffHistoryController` (one business day of bills (cashier+) or orders (all staff), server-paged + search; non-owner/manager only today and yesterday).
- `app/Http/Controllers/Office` – the back office API: `OfficeAuthController` (login, register, me, profile, forgot/reset password, register a restaurant), `ContextController` (`/context`: company, role, branches, plan features, limits, billing banner; `/dashboard`: "Today" numbers, setup steps, charts, best sellers), `SalesController` (orders + cancel, daily sales + CSV, cash shifts, guest feedback, compare branches), `MenuController` (categories, menu items with sets / options / suggestions / recipe / "Sold at" / make company item, option groups, reorder, recipe import / export / cost), `SetupController` (branches + areas + branch menu, tables & QR, staff, restaurant settings), `StockPlanController` (stock dashboard + movements + export, Your plan). Base `OfficeController`: `ok()`, `paged()` (`{rows, page, pages, total}`), `picture()` (upload / `remove_<field>`), `nameRules()`. Multipart saves send fields as one JSON `payload` plus files.
- `app/Filament/Admin` – Restaurants (Change plan), Plans, Plan features, Plan invoices (confirm / void), Users, `Pages/PaymentSettings` (ABA QR, contacts). `app/Filament/Shared/PlanChangeForm` (change-plan fields; `reminderLines()` is also used by the owner's plan API), `BackOfficeLook` (admin panel look, CSS in `public/css/roumdoul-backoffice.css`).
- `routes/api.php` – public (`throttle:public-read|public-write`, limited per token) and staff (`auth:sanctum`).

## Code layout (frontend)

- `src/app/page.tsx` – start page (sales page): Khmer by default, English with `?lang=en` (words in `components/landing/home-text.ts`; only promise what the system really does, no made-up customers or numbers), always light unless the visitor picked dark (`LIGHT_FIRST_SCRIPT`). Order: promise + free trial, problems → fixes, sell more, 3 steps to start, features, prices, FAQ, closing call. Trial days come from `/api/public/plans` `meta.trial_days` (`TRIAL_DAYS`); optional `DEMO_MENU_URL` adds "Try ordering as a guest". Plain layout on purpose: no blurred blobs, icon-card grids or floating badges.
- `src/app/terms/page.tsx` – restaurant terms (text in `lib/terms.ts`), linked in `site-footer`.
- `src/app/t/[token]/page.tsx` – customer menu (server) → `components/menu-app.tsx` (client: hero with the restaurant's cover/logo/name, search, cart, "Goes well with" pop-up after adding, send order, tracking, call waiter). Desktop: categories left, items grid, cart panel right (`CartPanel`); phones: chips + bottom cart bar.
- Design system: tokens + animation classes (`anim-fade-up` with `--i` stagger, `anim-pop`, `skeleton`, ...) in `src/app/globals.css`; shared `components/ui.tsx` (Button, Badge, Alert, Field, EmptyState, SuccessMark) and `components/sheet.tsx` (animated, `size` md/lg/xl). **Saving = logo loader** (`components/logo-loader.tsx`): `<Button loading>` shows the filling Roumdoul mark and ignores taps, `<Sheet busy busyLabel>` covers the sheet and cannot close meanwhile, `<BusyCover>` covers any relative box. Use these on every submit so nothing is sent twice. Icons: `lucide-react` only, **no emoji**. One font (Kantumruy Pro) for Khmer and Latin. Staff screens use `components/staff/chrome.tsx` (`PAGE` wide container, `BackLink`).
- Colours: staff screens = green palette; customer pages wrap in `.palette-roumdoul` (logo rose + saffron, via `:root:has(.palette-roumdoul)`). Light/dark follows the phone unless the guest taps `ThemeToggle` (`<html data-theme>`, `lib/theme.ts`, no-flash script in `layout.tsx`); `dark:` utilities follow the same rule. Dark tokens are written twice in `globals.css` (media query + `data-theme`), keep both in sync. Use tokens (`var(--brand)` ...), never hard-coded hex. Every customer page ends with `components/site-footer.tsx`.
- Floor plan: `lib/floor.ts` (object kinds, floor materials, chair placement; units are cm), `components/floor/floor-stage.tsx` (CSS 3D diorama, 2D/3D, drag/resize/zoom/pan), `floor-editor.tsx` (`/staff/floor`, owners/managers), `components/staff/floor-view.tsx` (cashier's live plan).
- `src/app/office/*` – **restaurant back office** (owners, managers): sign in, `signup`, `forgot`, `reset-password`, `new` (register a restaurant), then `[company]/` pages: Today, orders, daily-sales, shifts, feedback, compare, categories, menu-items, option-groups, stock, stock-movements, settings, branches (+ `branches/[id]` areas & branch menu), tables, staff, plan, profile. Kit in `components/office/`: `shell.tsx` (sidebar with groups Sales / Menu / Stock / Setup / Account, collapsible on desktop, drawer on phones, restaurant switcher, billing banner), `context.tsx` (`useOffice()`: `ctx`, `api()`, `notify()` toast, `fail()`, `allowed(feature)`; `useOfficeData(path)` load + reload), `form.tsx` (`useForm` with server field errors, `TextField`, `MoneyField`, `SelectField`, `Switch`, `CheckList`, `Segmented`, `NamesFields`, `ImageField`, `FormSheet`), `kit.tsx` (`PageHeader`, `Card`, `Stat`, `DataTable` (columns hide on phones, skeleton, empty state, pager, row actions), `RowMenu`, `Confirm` (with reason), `FilterBar`, `ReorderSheet` (drag), `Locked`), `charts.tsx` (SVG bars, compare line, donut, heat grid), `recipe-editor.tsx`, `branch-sheet.tsx`. Data layer `lib/office.ts` (`officeApi`, `officeUpload`, `officeDownload`, money / date helpers in the restaurant's time zone). **A new back-office screen = a page using this kit + an endpoint in `Controllers/Office`; every save ends with `notify()`, every failure shows in the form's `Alert` or a red toast.** Page files may only export the page (Next.js rule): shared parts go in `components/office`.
- `src/app/staff/*` – sign-in + `kitchen` (columns New/Preparing/Ready, timers, chime) + `waiter` (calls, ready to serve, sold-out) + `waiter/order` (new order for a table, reuses `ItemSheet`) + `cashier` (tables grid → bill sheet → `pay-panel`, `pin-form`; `shift-sheet` for the drawer) + `manage` (leader, owner/manager: pick a table → four searchable, paged parts in `components/staff/manage/*`: New order (left half, full height, with Quick order) / Kitchen + Bar side by side top right / Cashier bottom right; tabs unless the screen is ≥1280×820, Tailwind variant `quad:` in `globals.css`; no scrolling: `pane.tsx` `useSize`/`fit` page exactly what fits, so cards/tiles have fixed heights; Kitchen/Bar tickets are compact and as tall as their items, paged with `usePackedPages`) + `history` (bills / orders of a day, reprint; reuses `manage/pane.tsx`) + `stock` (`components/staff/stock/*`: tabs Stock / Items / Suppliers / History; alert tabs, item cards with "use first", sheets for stock in / waste / count / item, item form, suppliers, Excel; `print/labels` = "Use by" labels) + `print/receipt`, `print/ticket` (80 mm, `use-print` hook).
- `src/app/api/t/...`, `src/app/api/staff/...` and `src/app/api/office/...` – proxies to Laravel (`lib/backend.ts`).
- `src/lib` – `types.ts`, `money.ts`, `i18n.ts` (Khmer/English strings), `table-api.ts`, `staff.ts` (`staffApi`, `staffUpload`, `staffDownload`).
- **Reuse before you build.** Shared hooks in `src/hooks`: `useStaffData` (load + poll a staff API path, sign-out handling), `useSave` (busy + error for a submit), `useToast` (`show(message, { tone: "success" | "error" | "info" })` + `components/toast.tsx`: card at the top, tick or warning icon, close button, time bar, phone buzz). **Every save ends with a toast; every failure shows an `Alert`** (icon, left border, errors shake once). Shared UI in `components/ui.tsx` (also used by server pages, so no hooks there): `Button`, `Badge`, `Alert` (`title` optional), `Field`, `EmptyState`, `SearchInput`, `Chip`/`chipClass`, `Tabs` (segmented, with count/dot), `Pager`. If a new screen needs something twice, add it there instead of copying markup.
- Next.js 16: `params`/`searchParams` are Promises; use `PageProps<'/route'>` / `RouteContext<'/route'>` types. Read `node_modules/next/dist/docs` when unsure (see `frontend/AGENTS.md`).

## Gotchas we already hit

- **`Tenant` is per request.** It is set only inside `/api/office/c/{slug}` (middleware `office`) and cleared after; staff and public APIs never have one, so `BelongsToCompany` and `ReadOnlyGuard` do nothing there. Late plan payment: back-office saves answer 423 `code: read_only`.
- Report tables are derived: never update them directly; call `DailySales::queue()` / `rebuild()`.
- `date` casts are stored with a time on SQLite: filter date ranges with `whereDate(...)`, not `whereBetween('business_date', ...)`, or the last day is missed in tests.

- (/admin only) **Filament injects closure arguments by name.** In `->relationship('x', 'name', fn (Builder $query) => ...)` the parameter must be called `$query` (not `$q`), or you get a null model. Same for `$record`, `$data`, `$get`, `$set`, `$state`.
- Filament 5 API: forms use `Filament\Schemas\Schema`, layout components in `Filament\Schemas\Components\*`, actions in `Filament\Actions\*`, `->schema([...])` on actions, `->mutateDataUsing()`, `recordActions()` / `toolbarActions()`.
- Back office API tests: `tests/Feature/OfficeTestHelpers` (`seedDemo()`, `office($user)` = fresh office token, `url($path)`). Call `forgetGuards()` before switching people (the helper does).
- Staff API tests: call `$this->app['auth']->forgetGuards()` before switching tokens, or the previous user stays signed in.
- Next.js ESLint flags `setState` inside `useEffect`; schedule the first poll with `setTimeout(..., 0)` or disable the rule for storage reads with a comment.
- Dev PC is **Windows + XAMPP (MariaDB 10.4)**: no `pcntl` (no Horizon locally), no Redis by default. Keep things working with `CACHE_STORE=database` and `QUEUE_CONNECTION=database`. Use `dispatch(...)->afterResponse()` for small side jobs.
- **Uploaded pictures:** always use `App\Support\Uploads`: `Uploads::store($file, $dir, $field)` (a failed write = 422 on that field, never `false` saved), `Uploads::url($path)`, `Uploads::deleteLater($old)` for a replaced picture (office `picture()` does all of this), Filament `->disk(Uploads::disk())`; never `disk('public')` or `$file->store()`. `UPLOADS_DISK` = `public` (this PC) or `s3` (`AWS_*`; bucket public-read by policy, no ACLs). Payment proof screenshots are never deleted. Production runs on **Laravel Cloud**, whose server disk is wiped on every deploy: uploads must go to a public bucket (`UPLOADS_DISK=<bucket disk>`); `storage:link` does not help there.
- XAMPP MySQL crashed once from damaged system tables; fix was replacing `C:\xampp\mysql\data` with `C:\xampp\mysql\backup` (keep project DB folders).

## Testing expectations

- Every feature ships with feature tests (`backend/tests/Feature`). Back-office screens are tested through the office API (`BackOfficeFormsTest`, `OfficeSmokeTest`), the /admin panel with Livewire, APIs with HTTP tests, money logic with exact minor-unit assertions.
- Seeded demo data (`DatabaseSeeder` → `PlanSeeder`, `DemoSeeder`) is used by tests: Demo Café, branch BKK1, tables T1–T6, coffee/tea/food menu with options, staff accounts.
- Before finishing: `php artisan test` green, `npm run lint`, `npx tsc --noEmit`, `npm run build`.

## Current status and next task

Step 0 and all of Step 1 are done; from Step 2, multi-language menus, guest feedback and Compare branches are done (29 Nov 2026); see `docs/roadmap.md`. Owner's decisions (29 Nov 2026): keep discounts as built; no split bill by person; pickup / delivery wait for automatic payment; automatic KHQR not now. Set menus (combos) and plan-gated guest feedback are done too. Not built: kiosk mode (shows "Coming soon" on the plans).

The Filament restaurant back office (`/app`) was replaced by the Next.js back office `/office` on 30 Nov 2026; Filament is now only the Roumdoul team's `/admin`.

Write user-facing text in plain language; Khmer + English on customer screens.

## Online docs

The online reference page (features, diagrams, all tables, user guide) is https://claude.ai/artifact/XFXdQJczECUWxJoNUX5Rvi. Its "How to use" section matches `docs/user-guide.md`. (Published from another account; not reachable from the Mac account.)

"Roumdoul Order Guide" (how orders, money, stock and the database work, with diagrams) is https://claude.ai/artifact/1mKhZ5b6wgWckkhBvXEEwF. It is built from `docs/how-it-works.md`: `python3 docs/site/build.py docs/how-it-works.md <out>.html docs/site/template.html`, then republish to that URL.
                                          