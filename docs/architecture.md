# Architecture and data flow

Diagrams: the "Roumdoul Order System" page, https://claude.ai/artifact/XFXdQJczECUWxJoNUX5Rvi (private to the owner). This file is the text version; keep both in sync when the design changes.

## Parts

```
 Customer phone ──► Next.js (frontend/)  ──► Laravel API (backend/) ──► MySQL
 Staff tablet   ──►   /t/{token}             /api/public/...            (cache: DB/Redis)
                      /staff/*  + /api/* proxies  /api/staff/* (Sanctum)
 Owner browser  ─────────────────────────► Filament /office/{company}
 Roumdoul team  ─────────────────────────► Filament /admin
                                             │
                                             └─► Telegram (after response)
```

- Only Laravel writes to the database.
- Next.js holds no data; it renders and proxies. `API_URL` is server-only.
- Rate limits are per QR token (`public-read` 240/min, `public-write` 20/min), because all customer traffic reaches Laravel from the Next.js server's IP.
- Start page `/` (sales page for restaurant owners): server component reads `GET /api/public/plans` (active plans, prices in cents, features with name + order from `plan_features` and `coming_soon` = not `App\Enums\Feature::isBuilt()`, `throttle:public-site`) on every visit (`cache: "no-store"`, so the page is rendered per request, not at build time), so price changes in /admin > Plans show on the next page load. "Start free trial" links to `{API_URL}/office/signup`. Every `/staff/*` screen gets the Roumdoul footer from `app/staff/layout.tsx` (not the 80 mm print pages).

## Who uses what

Step-by-step instructions for each role are in `docs/user-guide.md`.

| Person | Screen | Auth |
|---|---|---|
| Restaurant owner (prospect) | `/` start page: prices, features, free trial | none |
| Customer | `/t/{qr_token}` | none – the token is the identity |
| Kitchen / bar | `/staff/kitchen?branch=&station=` | staff login → Sanctum token (localStorage) |
| Waiter | `/staff/waiter?branch=` | same |
| Cashier (B2) | `/staff/cashier?branch=` | same |
| Owner / manager | `/office/{slug}` Filament | session; only owner/manager roles |
| Roumdoul team | `/admin` Filament | `users.is_platform_admin` |

## Flow 1 – scan and order

1. Phone opens `/t/{token}`. Next.js server calls `GET /api/public/tables/{token}`.
2. `MenuBuilder::resolveTable()` finds the table (token lookup cached 10 min, forgotten when the table changes), loads company and branch fresh, checks: table active, branch active, company active or in trial.
3. Branch menu comes from cache key `menu:{branch}:{company.menu_version}.{branch.menu_version}`; on a miss it is built from `menu_items` + `branch_menu_items` (hidden items removed, branch price applied, `sold_out_until` passed through so the phone can grey items out). Each item carries `suggestions` ("Goes well with" ids from `menu_item_suggestions`, only items on this branch's menu); the company block carries `logo_url`, `cover_url` and `tagline`.
4. Customer builds a cart (localStorage, per token + menu version) and taps Send. Phone → `POST /api/t/{token}/orders` → Laravel `POST /api/public/tables/{token}/orders` with `idempotency_key`, item ids, option ids, quantities, notes.
5. `OrderPlacer`: re-reads items/options/branch settings, rejects hidden/sold-out/invalid choices, computes prices, then in one transaction: lock branch + table → find or open `table_sessions` → next daily `number` → insert `orders` + `order_items` → audit log.
6. After the response: Telegram alert to the company chat.
7. Phone polls `GET .../session` every 5 s for status (Received → Preparing → Served).

## Flow 2 – kitchen and waiter

1. Staff log in (`POST /api/staff/login`) → token + branches they may work at (`StaffAccess`).
2. Kitchen polls `GET /api/staff/branches/{id}/board?station=kitchen|bar` every 3 s: active orders (placed/accepted/preparing/ready, plus served in the last 10 min) with items filtered by station, and open service requests.
3. Buttons call `POST /api/staff/orders/{id}/status` → `Order::moveTo()` (allowed moves only, timestamps, audit log). Cancel: owner/manager/cashier with reason.
4. Waiter screen: calls (`POST /api/staff/requests/{id}/done`), "Just ready" list (orders served in the last 10 min, no button), sold-out toggle (`POST /api/staff/branches/{id}/menu/{item}/sold-out` → `branch_menu_items.sold_out_until` → branch menu version bump → customers see it on next load).
5. Floor plan: `GET /api/staff/branches/{id}/floor-plan` (any staff of the branch) returns `can_edit`, the branch's areas, active tables and saved floors (`floor_plans`, one per area, null = Main floor). Owners/managers save one floor with `PUT` (same URL): every object is validated, table objects must point at an active table of this branch (once each), those tables are taken off the branch's other floors, and seats drawn on a table update `dining_tables.seats`. Audit log `floor_plan.saved`; staff screens get a live `changed`.
6. History: `GET /api/staff/branches/{id}/history/bills` (owner/manager/cashier) and `.../history/orders` (any staff), `?date=&status=&q=&page=&per_page=`. One business day (`Branch::businessDate()` by default), newest first, server-paged; staff other than owners/managers only today and yesterday (403). Bill detail and reprint reuse `GET /bills/{id}` and the receipt print page.

## Flow 3 – menu changes

Owner edits in Filament → model saved → `BumpsMenuVersion` increments `companies.menu_version` (company-wide changes) or `branches.menu_version` (branch settings) → next menu request uses a new cache key. New items/branches get `branch_menu_items` rows via `MenuSync`.

## Flow 4 – money

1. Cashier screen (`/staff/cashier?branch=`) polls `GET /api/staff/branches/{id}/tables` every 4 s: every table with its open visit, amount so far (`BillService::preview`, nothing saved) and a "wants the bill" badge.
2. Tapping a table → `POST /api/staff/sessions/{id}/bill` → `BillService::openFor()`: one `bills` row per visit (safe to repeat), daily receipt number, rates copied from the company. Totals come from `BillCalculator`: non-cancelled orders → discounts → service charge → VAT → riel rounded to 100៛. While open, every read recalculates (new orders can still arrive).
3. Discount / void / refund: the manager types their PIN on the cashier screen (`ManagerPin`), a reason is required, both go to the audit log.
4. `POST /api/staff/bills/{id}/payments` with an `idempotency_key`: cash (tendered + change in USD or KHR; riel compared with the rounded riel total) or KHQR / card (never more than due). Locks table → bill, so no order can join a visit that is being closed.
5. When `paid_total >= total`: bill `paid`, session `closed` (table free; old QR session ends), served orders → completed, open calls cleared. Orders still cooking finish normally and complete when marked ready.
6. Customer phone: while a bill is open, "My orders" shows the real total; after payment the phone that took part in the visit shows "Paid, thank you" (the API only says the last visit was paid, never what was ordered).
7. Waiter "New order" (`/staff/waiter/order?branch=`): same menu (`MenuBuilder::branchMenu`) and `OrderPlacer` as customers, with `placed_by_user_id` and source `waiter`.

8. Shifts (B3): the cashier starts a shift by counting the drawer (dollars and riel). Payments are refused without an open shift; the server attaches each payment to it. Cash in / out needs a reason. Closing is a blind count: expected cash (opening + cash received − change ± cash in/out − cash refunds) vs counted, difference saved and shown in the back office (Sales → Cash shifts).

9. Printing (B4): `/staff/print/receipt?bill=` (bill while open, receipt once paid; same items from several rounds merged; KHQR picture from Restaurant settings while money is due) and `/staff/print/ticket?order=&station=`. Pages load `GET /api/staff/bills/{id}/receipt` / `orders/{id}/ticket` and call `window.print()` after fonts and pictures load. 80 mm layout in `globals.css` (`.paper`, `@page`). Kitchen screens auto-print new orders in a hidden frame when the branch has "Print kitchen tickets automatically" on (Chrome `--kiosk-printing` skips the dialog).

10. Reports (B5): after a bill is paid, refunded or voided, `RebuildDailySales` runs after the response and recomputes that branch-day in `daily_branch_sales` / `daily_item_sales`. The back-office dashboard (sales today, 7 days, payment methods, best sellers) and Sales → Daily sales read those tables; Daily sales has CSV exports (orders, payments, items sold; UTF-8 with BOM for Excel). `php artisan schedule:work` (started by `start.bat`) runs `reports:daily-summary` every 15 minutes: once a branch's business day has ended, its summary goes to the company Telegram chat, once.

## Flow 5 – live updates (B6)

- Any save of an order, service request, table visit, bill or shift calls `App\Support\Live::changed(branch, table)`. At the end of the request (after the response) one empty `changed` event per channel goes to Reverb: `private-branch.{id}` (staff screens; joined through `POST /api/staff/broadcasting/auth` with the Sanctum token, rule in `routes/channels.php` = `StaffAccess`) and `table.{secret}` (customer phone; the secret name is an HMAC of the table id, handed out only by the token-protected session API).
- Events carry no data: screens re-fetch through their normal API, so permissions are never bypassed.
- `frontend/src/lib/live.ts` (`useLive`): Echo + pusher-js, host = the address the page was opened on. While connected, polling slows to every 30 s; without Reverb (or without `NEXT_PUBLIC_REVERB_KEY`) the old 3–5 s polling stays.
- If Reverb is down, broadcasting fails silently (debug log) and requests are not slowed.

## Flow 6 – plans, billing and feature locking (C1, C2)

- **Features:** `App\Enums\Feature` is the list and says which are built (start page "Coming soon" otherwise). `Company::hasFeature()` reads the current subscription's plan live, so a plan change applies at once. `App\Support\FeatureGate`: back office shows a missing feature **locked** with "Available on <plan>"; staff APIs answer 403 `feature_not_in_plan` (print endpoints) and send `printing` flags (board `settings.printing`, cashier `tables.printing`) so screens hide buttons; `MenuBuilder::branchMenu()` empties `suggestions` after the cache when upsell is missing; `TelegramNotifier` / `reports:daily-summary` skip restaurants without Telegram. `PlanBillingTest` fails if a built feature is never checked, or a planned one is.
- **Plan changes:** `Services/Subscriptions/PlanQuote` (pure maths: none / trial / switch / upgrade / downgrade, amount = (new − old) × days left ÷ days in period, rounded down) and `SubscriptionService` (change, confirm, void, proof, renewals, overdue). Same form (`Filament/Shared/PlanChangeForm`) in `/admin > Restaurants > Change plan` and the owner's `/office > Your plan`. Upgrade = `plan_invoices` row, applied when paid. Downgrade = `subscriptions.scheduled_plan_id`, applied when the next renewal is paid. A change ends the subscription row and starts a new one.
- **Renewals:** `subscriptions:run` (hourly, scheduler) makes `first` / `renewal` invoices 3 days before `ends_at` (pay-per-order: after it ends, for the period's orders) and flags unpaid ones 3 days after `due_at`.
- **Read-only:** `Company::isReadOnly()` = an unpaid first/renewal past the grace days. `App\Support\ReadOnlyGuard` blocks every Eloquent save/delete while a read-only restaurant is the back-office tenant (`App\Support\Tenant`, set only for `/api/office/c/{slug}` requests) and answers 423 `code: read_only`, except plan invoices and subscriptions (paying still works). Staff screens, customer orders and `/admin` are unaffected. Banner: `billing` in `/api/office/c/{slug}/context`, drawn by `frontend/src/components/office/shell.tsx`.
- **Team alerts:** `PlatformAlerts` → Telegram group `PLATFORM_TELEGRAM_CHAT_ID` (bot `PLATFORM_TELEGRAM_BOT_TOKEN`, else `TELEGRAM_BOT_TOKEN`): sign-up, plan change, invoice, proof sent, paid, void, overdue; each with the restaurant's phone / Telegram / email. `TelegramNotifier::send()` follows Telegram's "group became a supergroup" reply to the new chat ID and logs it.
- Payment QR, account and contacts: `platform_settings`, `/admin > Payment settings`.
- **Terms:** public page `/terms` (Next.js, text + `TERMS_VERSION` in `frontend/src/lib/terms.ts`). Sign-up (`RegisterCompany`) and the owner's Change plan need the `Terms::checkbox()` tick; the plan-change window first repeats the key terms of that exact change (`PlanChangeForm::termsReminder()`). Each tick is stored in `terms_acceptances` with `tok.terms_version` (`TERMS_VERSION` env, keep equal to the frontend).

## Flow 7 – stock (Feature::Inventory)

- **Units:** each ingredient is counted in one base unit (g, ml, pcs); `ingredient_units` add bigger ones built on each other (bottle = 1000 ml, box = 12 bottle). All quantities are integers in thousandths of the base unit (`App\Support\StockQty`, like `Money`), so 30 ml from a 12-bottle box is exact.
- **Recipes:** `recipe_lines` on a menu item (what one uses) and on options (extra, or a swap with `replaces_ingredient_id`; optionally only for one item). `Services/Stock/RecipeResolver` turns an order line (its option snapshot × quantity) into ingredient amounts.
- **Deduction:** `OrderPlacer` calls `StockService::deductForOrder()` inside the order transaction, so the order and its stock movements are saved together (only when the plan has Inventory). `Order::moveTo(Cancelled)` calls `restoreForOrder()`: each sale row is put back into its own batch (`return` rows). Stock may go below zero; the next delivery covers it first.
- **Batches:** every stock-in line is a `stock_batches` row with its own use-by date and cost. Sales, waste and counts take from the batch that expires first (FEFO). Staff help this along with printed "Use by" labels (batch code) and "Use first" on the Stock screen; counting or wasting a named batch corrects any mismatch.
- **Value:** a sale costs what its batch cost (last purchase price when below zero). `stock_levels.value` = the rest of each batch at its own price.
- **Alerts:** `StockAlerts` → High (expired, out of stock), Medium (expires within `stock_warn_days`, below minimum), Low (within `stock_notice_days`, below twice the minimum).
- **Who does what:** staff do the stock work on `/staff/stock`; the owner only watches in the back office. No manager PIN on stock (owner-set permissions later).
- **Screens:** staff `/staff/stock` with tabs Stock / Items / Suppliers / History. `StaffStockController` (one GET with items, alerts, suppliers, `can_manage`; POST receive / waste / count / + unit; roles owner, manager, stock, cashier, kitchen). `StaffStockSetupController` (items create / edit with units via `Services/Stock/IngredientEditor`, suppliers create / edit, server-paged history, Excel import of items or a delivery and export; items and suppliers: owner, manager, stock; history: every stock role). Nothing is deleted: items get "not in use", suppliers "stopped buying". Back office `/office > Stock` is view only (`Office/StockPlanController` + `office/[company]/stock`, `stock-movements`: dashboard with period/branch filters and comparisons, movements, Export); recipes stay on menu items and options (`components/office/recipe-editor.tsx`, saved by `Office/MenuController`), with recipe import / export on the Menu items page. Import/export: `StockSpreadsheet` (CSV or .xlsx via openspout; items, recipes, stock-in sheet, movements). The Next.js staff proxy forwards PUT, file uploads and file downloads.
- **Reports:** `StockReport` (stock value, used by sales, food cost % = used ÷ (gross − discounts) from `daily_branch_sales`, waste, purchases, count differences, daily use, most used), each against the period before.

## Status tracks

- Order: placed → accepted → preparing → ready → served → completed; cancel from placed/accepted/preparing (reason). Moving to **ready** moves on to **served** at once (`Order::moveTo`): nobody taps "Served"; both timestamps are kept. Undo of a wrong Ready = served → preparing (clears `ready_at`/`served_at`); not possible once completed (visit paid).
- Table session: open → bill_requested → closed (closed only by full payment, part B).
- Service request: open → done.
- Bill (B): open → paid | void. Payment (B): confirmed → refunded.
