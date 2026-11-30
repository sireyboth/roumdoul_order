# Roadmap

Goal of **Step 1**: sellable to real cafés and restaurants. Step 2 adds features that beat competitors. Status as of 29 Nov 2026.

## Owner's feature list → where it lands

| Feature | Step | Status |
|---|---|---|
| Call waiter / request bill | 1A | ✅ done |
| Order tracking for customers | 1A | ✅ done (instant updates in B6) |
| Waiter app | 1A + B2 | ✅ calls, ready-to-serve, sold-out, waiter takes an order for a table |
| Sold-out toggle | 1A | ✅ done (waiter screen + back office) |
| Telegram alerts | 1A + B5 | ✅ new order · daily sales summary after each branch day ends |
| Payments (cash / KHQR marked paid) | B1 + B2 | ✅ cashier screen, cash USD/KHR with change, KHQR/card, discounts, void, refund |
| Shift close | B3 | ✅ start with counted cash ($ + ៛), cash in/out, blind count, difference; back-office Shifts page |
| Printing (receipt + kitchen ticket) | B4 | ✅ 80 mm bill/receipt (Khmer + English, riel, KHQR picture), kitchen/bar tickets, auto-print option |
| Export (Excel) + reports | B5 | ✅ dashboard (today, 7 days, methods, best sellers), Daily sales page, CSV exports for Excel (orders, payments, items) |
| Upsell suggestions | 2 | basic version done (Goes well with pop-up; special price + reports still planned) |
| Floor plan (drawn table layout on staff screens) | extra | ✅ backend done: `floor_plans`, `GET/PUT /api/staff/branches/{id}/floor-plan` (owner/manager edit) |
| Restaurant branding (logo, cover photo, tagline) | extra | ✅ logo required at sign-up; cover + tagline on the customer menu |
| Combo / set menus | 2 | ✅ done (29 Nov 2026): Pro and Chain |
| Customer feedback after paying | 2 | ✅ done (29 Nov 2026) |
| Multi-language menu (Chinese etc.) | 2 | ✅ done (29 Nov 2026): JSON names, ខ្មែរ / English / 中文 |
| Ordering kiosk mode | 2 | planned |
| Multi-branch comparison | 2 | ✅ done (29 Nov 2026): Sales → Compare branches, Chain plan |
| Automatic KHQR confirmation | 2 | not now (owner, 29 Nov 2026); needs bank merchant approval |
| Split bill by person | – | not planned: owner says few guests do it (29 Nov 2026) |
| AI menu import (photo → menu) | 3 | future |
| Pre-order / pickup | later | waits for automatic payment (owner, 29 Nov 2026) |
| Delivery integration | later | waits for automatic payment (owner, 29 Nov 2026) |

## Done

### Step 0 – foundation
Multi-tenant back office (Next.js /office), platform admin, plans & limits, self sign-up with 14-day trial, branches, table areas, tables with QR (show/download/regenerate, add many), menu with Khmer/English names, option groups with price deltas, per-branch availability/price/sold-out, staff with roles and manager PIN, audit log, cached public menu API, Next.js customer menu with cart (USD + riel).

### Step 1 part A – ordering
`table_sessions`, `orders`, `order_items`, `service_requests`; `OrderPlacer` (server-side pricing, option validation, sold-out/hidden checks, idempotency, daily numbering, business date); customer send order / tracking / call waiter / request bill; staff login (Sanctum); kitchen & bar board; waiter board with sold-out toggle; Filament Orders page with cancel + reason; Telegram new-order alert. 45 backend tests.

## Next: Step 1 part B

Build in this order, each with tests and a browser run.

### B1 – database fixes + bills & payments ✅ done (7 Oct 2026; translatable names still wait for the owner)
- Migration: change company/branch FKs on `orders`, `order_items`, `table_sessions` to `restrictOnDelete`.
- Migration: `orders` unique `(dining_table_id, idempotency_key)` → `(branch_id, idempotency_key)`.
- MySQL only: generated column + unique index for one open session per table (skip on SQLite).
- New tables `bills`, `bill_adjustments`, `payments` (see `docs/database.md`).
- If the owner approves: translatable JSON names on categories, menu items, option groups, options + `companies.languages` (fix #6 in `docs/database.md`).
- `App\Services\Billing\BillCalculator`: subtotal from non-cancelled orders → discounts → service charge → VAT (respect `prices_include_vat`) → total, `total_khr` rounded to 100៛. Pure function, unit-tested.
- `BillService::openFor(TableSession)` (idempotent, one bill per session, daily receipt number), `addPayment()` (transaction + lock, cannot overpay beyond change, closes bill and session when fully paid), `void()`, `refund()` (manager PIN + reason → audit log).
- Tests: totals with VAT inclusive/exclusive, service charge, discount %, KHR rounding, split cash + KHQR, overpay → change, duplicate payment key, closing the session, PIN required.

### B2 – cashier screen + waiter takes orders ✅ done (7 Oct 2026)
- Staff API: list open sessions with bill preview, open bill, add discount (PIN), take payment (cash with tendered/change in USD or KHR, KHQR with optional reference), void/refund (PIN).
- Next.js `/staff/cashier`: tables grid with amounts and "bill requested" badge → bill detail → pay.
- Waiter "New order for table" using the same menu components and `OrderPlacer` (`placed_by_user_id`, source `waiter`).
- Customer: after paying, tracking shows "Paid, thank you".

### B3 – shifts ✅ done (7 Oct 2026)
`shifts`, `cash_movements`; open shift with counted cash; payments require an open shift; close shift → expected vs counted, difference; back-office Shifts page.

### B4 – printing ✅ done (7 Oct 2026)
Browser print, 80 mm layout: customer receipt (company, branch, items, totals, riel, KHQR image from settings, footer) and kitchen/bar ticket per station. Branch print settings (header/footer text, auto-print kitchen tickets on new order).

### B5 – reports ✅ done (7 Oct 2026; exports are CSV files that open in Excel, no extra package)
`daily_branch_sales`, `daily_item_sales` updated by a queued job on payment / refund / void; `reports:rebuild`; back-office dashboard (today, 7 days, payment methods, best sellers); Excel export (orders, payments, items) ; Telegram daily summary at branch day end.

### B6 – live updates ✅ done (7 Oct 2026)
Laravel Reverb + Echo in Next.js: channels `branch.{id}` (staff, private) and `table.{token-hash}` (customer). Keep polling as a fallback.

## Plans: feature locking and billing ✅ done (13 Oct 2026)

### C1 – feature locking ✅
- `App\Enums\Feature` = the list and which are built (start page "Coming soon" otherwise); names/order in `/admin > Plan features`, which plan has which in `/admin > Plans`. `Company::hasFeature()` reads the current plan live: ticking a feature on a plan applies to every restaurant on it at once.
- Owner back office: missing features **locked** with "Available on <plan>" (`FeatureGate`). Staff screens and customer pages: **hidden**. Server refuses too (print endpoints: 403 `feature_not_in_plan`).
- Printing (Print buttons, auto-print, printer settings), export (CSV actions), Telegram (settings, new-order alerts, day-end summary), upsell ("Goes well with" field and pop-up). Printing stays a plan feature (owner, 13 Oct 2026).
- A smaller plan deletes nothing; everything comes back on upgrade. `PlanBillingTest` fails if a built feature is never checked or a planned one is used.

### C2 – billing restaurants ✅ (manual payment)
Rules decided with the owner (13 Oct 2026):
- **Upgrade**: pay only the difference for the days left, `(new − old) × days left ÷ days in period`, in cents, rounded down (Starter $19 → Pro $39 on day 16 of 31 = $10.32). Starts once the payment is confirmed; renewal date unchanged. Monthly → yearly starts a new year now: yearly price minus the unused part of the month.
- **Downgrade**: at the **next renewal**, **no refund**; can be cancelled until then.
- Price **snapshot** on each subscription; a plan change ends the row and starts a new one (history kept). Invoices (`plan_invoices`) never deleted, voided with a reason.
- Both ways: the Roumdoul team in `/admin > Restaurants > Change plan` (can mark "already paid"), the owner on `/office > Your plan` (pays with the ABA QR from `/admin > Payment settings`, "I have paid" + screenshot). The team confirms in `/admin > Plan invoices`.
- Renewal invoices 3 days before the period ends (`subscriptions:run`, hourly). **Not paid 3 days after the due date: back office read-only** (orders and staff screens keep working) until paid.
- Every step goes to the team Telegram group with the restaurant's phone / Telegram (`PLATFORM_TELEGRAM_CHAT_ID`). Sign-up asks for phone (required) and Telegram.

Later: automatic KHQR payment check; reminders to the owner by Telegram or SMS (today only the team is told, and the owner sees a banner); pay-per-order plans are changed by the team only.

## Stock ✅ done (25 Nov 2026)

`Feature::Inventory` (Pro and Chain in the seed). Ingredients with units that build on each other (box → bottle → ml), recipes on menu items and options (extra, swap, or only on one item), automatic deduction when an order is placed and give-back on cancel, batches with use-by dates (first to expire, first out) and printed "Use by" labels, suppliers that prefill their last delivery, waste and counts, High / Medium / Low alerts, stock dashboard with comparison to the period before (value, used, food cost %, waste, deliveries, count differences, most used), CSV / Excel import and export (items, recipes, stock-in sheet, movements). New staff role **Stock keeper**. Staff `/staff/stock`, back office `/office > Stock`.

**Change (25 Nov 2026): stock work moved to the staff screen.** Staff (owner, manager, stock keeper) add and edit items and suppliers, see the full history and import / export Excel on `/staff/stock` (tabs Stock / Items / Suppliers / History). The back office keeps only the Stock dashboard and Stock movements (view only + export) and recipes on the menu. No manager PIN on stock any more; owner-set permissions per role are planned.

Later: purchase orders sent to suppliers, transfers between branches, a Telegram message when something runs out, auto "sold out" on the menu when an ingredient reaches zero (today selling never stops, as the owner chose).

## Branch menus and branch managers ✅ done (26 Nov 2026)

Owned branches stay in one company. Categories, option groups and menu items have **Belongs to**: the company (owner; **Sold at** ticks branches) or one branch (that branch's manager creates and changes them; nobody else sees them). Managers see company items read only and can't open Restaurant settings, Your plan or add branches. Owner: **Make it a company item**. Franchises (another owner) are a later feature: `docs/step2-features.md` → Franchises.

## Step 2 (after Step 1 is selling)
Design for each: `docs/step2-features.md`.

Owner's decisions (29 Nov 2026): keep discounts as built (manager PIN + reason); switch menu names to JSON translations; no split bill by person; pickup and delivery wait for automatic payment; automatic KHQR not now.

### Done (29 Nov 2026)
- **Menu languages**: `name` / `description` are JSON per language on categories, items, option groups and options (`App\Support\MenuLanguages`, cast `TranslatedText`, trait `HasTranslatedName` keeps `name_km` / `name_en` / `name_zh` working in PHP). Restaurant settings → **Menu languages** (main + extra); one box per language in the menu forms; back-office search looks in every language. Customer: language picker (ខ្មែរ / English / 中文, remembered on the phone), all screen text in Chinese too; order lines keep every language (`order_items.names`). Demo café uses all three.
- **Guest feedback**: after paying, the phone that was at the table rates 1–5 stars + comment (proved by the visit's private `visit_ref`, one per bill, 6 hours). 4–5 → Google review link (Restaurant settings → Profile); 1–3 → Telegram alert. Back office: Sales → Guest feedback (average this week vs last, unhappy guests). Free on every plan.
- **Compare branches** (`Feature::MultiBranchReports`, Chain plan): Sales → Compare branches, last 7 / 30 / 90 days vs the period before: sales, bills, average bill, cancellations, discounts, best sellers per branch, busy-hours grid. Reads the report tables; busy hours from orders.

- **Guest feedback is a plan feature** (`Feature::Feedback`): the team ticks it per plan in /admin. Seed: Starter, Pro, Chain. Existing databases: tick it in /admin > Plans.
- **Set menus** (`Feature::Combos`, Pro and Chain): a menu item of type "combo" with its own price and steps ("Pick a drink", "Pick a bite"), each offering normal menu items, some with an extra price. The guest picks one per step with that item's own options (size, sugar); the phone shows how much the set saves. An order line for a set is one priced row plus a $0 row per part (`order_items.parent_id`): each part goes to its own Kitchen / Bar screen and ticket, takes its own recipe from stock and counts in best sellers; the set counts once in "items sold". Back office: Menu items → "This is: A set menu" → Set tab. Demo: Breakfast set.

### Still open
- **Kiosk mode**: not built yet (shows as "Coming soon" on the plans).
- Upsell: special price and shown / added counts.
