# Database

MySQL 8 / MariaDB 10.4+ in production (XAMPP locally), SQLite in-memory for tests. All money columns are **integers in minor units** (USD cents, or whole riel when the company currency is KHR). Every restaurant-owned table has `company_id`.

This file lists the tables as they exist now (generated from the migrations; types are shown as SQLite reports them, see `backend/database/migrations` for exact MySQL types), then the tables planned for Step 1 part B. Laravel's own tables (cache, jobs, sessions, personal_access_tokens, password_reset_tokens) are left out.

## Relationship map

```
plans ─< subscriptions >─ companies ─< company_user >─ users
                              │
     ┌────────────────────────┼──────────────────────────────┐
  branches                 categories ─< menu_items        audit_logs
     │                     option_groups ─< options
     │                     menu_items >─< option_groups (menu_item_option_group)
     │                     menu_items >─< menu_items (menu_item_suggestions, "Goes well with")
     ├─< branch_user >─ users
     ├─< table_areas ─< dining_tables (qr_token)
     ├─< floor_plans (one per branch × area; objects JSON points at dining_tables)
     ├─< branch_menu_items >─ menu_items
     ├─< table_sessions ─< orders ─< order_items >─ menu_items
     │        │
     │        └─< service_requests
     └─ (part B) table_sessions ─1:1─ bills ─< payments >─ shifts ─< cash_movements
                                        └─< bill_adjustments
        (part B) branches ─< daily_branch_sales, daily_item_sales
        (stock)  ingredients ─< ingredient_units, recipe_lines >─ menu_items | options
                 branches ─< stock_levels, stock_batches, stock_receipts, stock_movements >─ ingredients
                 suppliers ─< stock_receipts, stock_batches
```

## Platform & accounts

### `users`

Everyone who signs in: platform admins (`is_platform_admin`), owners, managers and staff. One user can work at several companies.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `name` | varchar |  |  |  |
| `email` | varchar |  |  |  |
| `phone` | varchar | yes |  |  |
| `email_verified_at` | datetime | yes |  |  |
| `password` | varchar |  |  |  |
| `is_platform_admin` | tinyint |  | 0 |  |
| `is_active` | tinyint |  | 1 |  |
| `locale` | varchar |  | km |  |
| `remember_token` | varchar | yes |  |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `UNIQUE (email)`

### `plans`

Price list and limits (branches, tables, staff) plus feature keys (`plan_features.key`). Edited in `/admin > Plans`.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `code` | varchar |  |  |  |
| `name` | varchar |  |  |  |
| `description` | varchar | yes |  |  |
| `max_branches` | integer | yes |  |  |
| `max_tables` | integer | yes |  |  |
| `max_staff` | integer | yes |  |  |
| `price_monthly_cents` | integer |  | 0 |  |
| `price_yearly_cents` | integer |  | 0 |  |
| `price_per_order_cents` | integer | yes |  |  |
| `currency` | varchar |  | USD |  |
| `features` | text | yes |  |  |
| `is_active` | tinyint |  | 1 |  |
| `is_counter` | tinyint |  | 0 | The branch's counter "Sale" table (walk-in / takeaway). One per branch, made by the system (`Branch::counterTable()`); no QR for guests, cannot be renamed, switched off or removed; left out of plan limits, the back office Tables list and the floor plan. |
| `sort_order` | integer |  | 0 |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `UNIQUE (code)`

### `plan_features`

Admin's name and order for each feature in `App\Enums\Feature`, shown on the start page price cards. Edited in `/admin > Plan features` (drag to reorder). The list of features and whether each is built (else "Coming soon") come from the code, never from this table. Missing rows are added when the admin page opens (`PlanFeature::syncWithCode()`); until then the default name is used. `plans.features` stores the keys; keys not in the enum are not shown.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `key` | varchar |  |  |  |
| `name` | varchar |  |  |  |
| `sort_order` | integer |  | 0 |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `UNIQUE (key)`

### `companies`

A restaurant business = back-office tenant (`/office/{slug}`). Holds currency, riel rate, VAT/service %, status/trial, `menu_version`, Telegram chat id, link to coreos.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `name` | varchar |  |  |  |
| `slug` | varchar |  |  |  |
| `email` | varchar | yes |  |  |
| `phone` | varchar | yes |  | required at sign-up (the Roumdoul team calls here) |
| `contact_telegram` | varchar(64) | yes |  | owner's Telegram (@username or phone), for plan and payment contact |
| `logo_path` | varchar | yes |  | required at sign-up; top of the customer menu |
| `cover_path` | varchar | yes |  | wide photo behind the name on the customer menu |
| `tagline` | varchar(120) | yes |  | short line under the name, e.g. "Coffee & brunch in BKK1" |
| `khqr_image_path` | varchar | yes |  | the shop's static KHQR picture, printed on unpaid bills (B4) |
| `timezone` | varchar |  | Asia/Phnom_Penh |  |
| `currency` | varchar |  | USD |  |
| `khr_per_usd` | integer |  | 4100 |  |
| `vat_bp` | integer |  | 0 |  |
| `service_charge_bp` | integer |  | 0 |  |
| `prices_include_vat` | tinyint |  | 1 |  |
| `status` | varchar |  | trial |  |
| `trial_ends_at` | datetime | yes |  |  |
| `menu_version` | integer |  | 1 |  |
| `telegram_chat_id` | varchar | yes |  |  |
| `coreos_company_id` | integer | yes |  |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |
| `deleted_at` | datetime | yes |  |  |

Indexes: `(coreos_company_id)`, `UNIQUE (slug)`, `(status)`

### `subscriptions`

Which plan a company is on, at what price, until when. `Company::subscription()` = latest row. A plan change **ends** the row (`status` ended, `ended_at`) and starts a new one, so the history stays (`SubscriptionService`). The plan's features are read live from this row's plan (`Company::hasFeature()`).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `plan_id` | integer |  |  | plans.id (restrict) |
| `status` | varchar |  | active | trialing, active, ended |
| `interval` | varchar |  | monthly | monthly, yearly |
| `price_cents` | integer |  | 0 | price per interval agreed when this row started (snapshot; 0 for pay-per-order) |
| `currency` | char(3) |  | USD |  |
| `scheduled_plan_id` | integer | yes |  | plans.id (null on delete): downgrade starting at `ends_at` |
| `scheduled_interval` | varchar | yes |  |  |
| `starts_at` | datetime | yes |  |  |
| `ends_at` | datetime | yes |  | end of the paid period (or the free trial) = next renewal |
| `ended_at` | datetime | yes |  | replaced by another plan |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `(company_id, status)`

### `plan_invoices`

What a restaurant owes Roumdoul for its plan. Never deleted: void with a reason. Made by `SubscriptionService`: `upgrade` when a plan change costs more (the difference for the days left), `first` / `renewal` a few days before the period ends (`subscriptions:run`, hourly; `INVOICE_DAYS_BEFORE`, default 3). Paying (confirmed in `/admin > Plan invoices`) applies it. An unpaid `first` / `renewal` more than `BILLING_GRACE_DAYS` (default 3) after `due_at` makes the back office read-only (`Company::isReadOnly()`).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  | shown as INV-000012 |
| `company_id` | integer |  |  | companies.id (cascade) |
| `subscription_id` | integer | yes |  | subscriptions.id (null on delete) |
| `kind` | varchar |  |  | first, renewal, upgrade |
| `plan_id` | integer |  |  | plans.id: the plan this pays for |
| `interval` | varchar |  |  | monthly, yearly |
| `amount_cents` | integer |  |  |  |
| `currency` | char(3) |  | USD |  |
| `description` | varchar |  |  | how the amount was worked out, e.g. "($39.00 − $19.00) × 16/31 days" |
| `period_starts_at` | datetime |  |  |  |
| `period_ends_at` | datetime |  |  |  |
| `due_at` | datetime |  |  |  |
| `status` | varchar |  | pending | pending, paid, void |
| `requested_by` | integer | yes |  | users.id (null on delete) |
| `proof_path` | varchar | yes |  | owner's transfer screenshot (uploads disk) |
| `proof_note` | varchar | yes |  |  |
| `proof_sent_at` | datetime | yes |  |  |
| `paid_at` | datetime | yes |  |  |
| `paid_method` | varchar | yes |  | aba, khqr, cash, other |
| `paid_reference` | varchar | yes |  |  |
| `confirmed_by` | integer | yes |  | users.id (null on delete) |
| `void_reason` | varchar | yes |  |  |
| `voided_by` | integer | yes |  | users.id (null on delete) |
| `overdue_notified_at` | datetime | yes |  | team told it is late (once) |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `(company_id, status)`, `(status, due_at)`

### `terms_acceptances`

Proof that an owner agreed to the restaurant terms (frontend `/terms`, text in `frontend/src/lib/terms.ts`): at sign-up and before every plan change they make on "Your plan". Written by `App\Support\Terms::record()`, never updated or deleted.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `user_id` | integer | yes |  | users.id (null on delete) |
| `version` | varchar(20) |  |  | `TERMS_VERSION` at the time, e.g. 2026-10-13 |
| `context` | varchar(20) |  |  | signup, plan_change |
| `detail` | varchar | yes |  | e.g. "Starter → Pro (monthly), $10.32 now" |
| `ip` | varchar(45) | yes |  |  |
| `user_agent` | varchar | yes |  |  |
| `created_at` | datetime | yes |  |  |

Indexes: `(company_id, created_at)`

### `platform_settings`

Roumdoul's own settings, edited in `/admin > Payment settings`, cached (`PlatformSetting`). Keys: `payment_qr_path`, `payment_account_name`, `payment_account_number`, `payment_note`, `support_phone`, `support_telegram`.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `key` | varchar(60) |  |  | primary key |
| `value` | text | yes |  |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

### `company_user`

Membership: a user's role (owner, manager, cashier, kitchen, waiter) at a company, manager PIN hash, active flag. Model: `Membership` (Pivot).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `user_id` | integer |  |  | users.id (cascade) |
| `role` | varchar |  |  |  |
| `pin_hash` | varchar | yes |  |  |
| `is_active` | tinyint |  | 1 |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `UNIQUE (company_id, user_id)`

### `audit_logs`

Who changed what: every create/update/delete of audited models, order status changes, cancellations (with reason).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer | yes |  | companies.id (set null) |
| `user_id` | integer | yes |  | users.id (set null) |
| `event` | varchar |  |  |  |
| `subject_type` | varchar | yes |  |  |
| `subject_id` | integer | yes |  |  |
| `reason` | varchar | yes |  |  |
| `before_data` | text | yes |  |  |
| `after_data` | text | yes |  |  |
| `ip_address` | varchar | yes |  |  |
| `user_agent` | varchar | yes |  |  |
| `created_at` | datetime |  | CURRENT_TIMESTAMP |  |

Indexes: `(company_id, created_at)`, `(subject_type, subject_id)`

### `security_events`

Refused or suspicious requests, written by `App\Support\SecurityLog`: `login_failed`, `login_locked`, `pin_failed`, `access_denied` (another restaurant's branch / back office, or a role refusal), `rate_limited`, `location_refused`, `order_cap`. Read by `security:watch` (Telegram alerts to the Roumdoul team) and /admin → Security events. At most 20 rows per event per IP per minute. Not money rows: pruned after 90 days (`model:prune`, daily).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `event` | varchar(40) |  |  |  |
| `company_id` | integer | yes |  | companies.id (no constraint) |
| `user_id` | integer | yes |  | users.id (no constraint) |
| `email` | varchar | yes |  | the email typed, even if no account has it |
| `ip` | varchar(45) | yes |  | real visitor IP (X-Forwarded-For through the Next.js proxy) |
| `subject` | varchar(120) | yes |  | what was targeted: `staff-login`, `office:<slug>`, `branch:<id>`, `table:<id>`, `token:<first 8>…`, `company:<id>` |
| `user_agent` | varchar | yes |  |  |
| `context` | json | yes |  | e.g. `reason`, `limiter`, `code`, `distance_m`, `path` |
| `created_at` | datetime |  | CURRENT_TIMESTAMP |  |

Indexes: `(event, created_at)`, `(company_id, created_at)`, `(created_at)`

## Branches & tables

### `branches`

A physical shop. `day_ends_at` sets the business-day cutoff; `menu_version` is bumped when this branch's menu settings change.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `name` | varchar |  |  |  |
| `code` | varchar | yes |  |  |
| `address` | varchar | yes |  |  |
| `phone` | varchar | yes |  |  |
| `latitude` | numeric | yes |  |  |
| `longitude` | numeric | yes |  |  |
| `require_location` | boolean |  | false | QR orders and calls only from inside the shop (needs latitude/longitude) |
| `order_radius_m` | smallint |  | 150 | allowed distance in metres; the phone accuracy adds up to 100 m |
| `day_ends_at` | time |  | 04:00:00 |  |
| `receipt_header` / `receipt_footer` | varchar(500) | yes |  | printed on bills and receipts (B4) |
| `auto_print_kitchen` | tinyint |  | 0 | kitchen/bar screens print new orders (B4) |
| `uses_kitchen_screen` | tinyint |  | 1 | off = kitchen items skip the screens (made at the counter); owner only |
| `uses_bar_screen` | tinyint |  | 1 | off = bar items skip the screens |
| `opening_hours` | text | yes |  |  |
| `is_active` | tinyint |  | 1 |  |
| `menu_version` | integer |  | 1 |  |
| `sort_order` | integer |  | 0 |  |
| `coreos_branch_id` | integer | yes |  |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |
| `deleted_at` | datetime | yes |  |  |

Indexes: `UNIQUE (company_id, code)`, `(coreos_branch_id)`

### `branch_user`

Which branches a non-owner works at (ticked on the Staff page). Owners never need rows and always see every branch. In a restaurant with one branch, rows are not needed; when the second branch is added, staff without rows are put on the first branch. Enforced by `AppSupportStaffAccess` (staff screens, live updates) and `AppSupportBranchScope` (back office, reports, exports).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `branch_id` | integer |  |  | branches.id (cascade) |
| `user_id` | integer |  |  | users.id (cascade) |

### `table_areas`

Indoor, Terrace, VIP… groups tables for waiters.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `branch_id` | integer |  |  | branches.id (cascade) |
| `name` | varchar |  |  |  |
| `sort_order` | integer |  | 0 |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

### `dining_tables`

A table and its random `qr_token` (the only thing a customer's phone knows). Regenerating the token disables old printed QR codes.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `branch_id` | integer |  |  | branches.id (cascade) |
| `table_area_id` | integer | yes |  | table_areas.id (set null) |
| `name` | varchar |  |  |  |
| `seats` | integer | yes |  |  |
| `qr_token` | varchar |  |  |  |
| `is_active` | tinyint |  | 1 |  |
| `sort_order` | integer |  | 0 |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `UNIQUE (branch_id, name)`, `UNIQUE (qr_token)`

### `floor_plans`

The drawn table layout of one floor of a branch, for the staff screens (`GET|PUT /api/staff/branches/{id}/floor-plan`). One row per (branch, area); `table_area_id` null = "Main floor". Uniqueness is kept in code (`FloorPlan::forFloor`), because a unique index does not treat NULLs as equal. A dining table stands on at most one floor of its branch: saving a floor removes its tables from the branch's other floors. Seats set on a table object are copied to `dining_tables.seats` (0 = not set).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `branch_id` | integer |  |  | branches.id (cascade) |
| `table_area_id` | integer | yes |  | table_areas.id (set null) |
| `floor` | varchar(20) |  | wood | wood, tile, stone, carpet, grass, concrete |
| `width` | integer |  | 1200 | canvas size, 400–4000 |
| `height` | integer |  | 800 | 300–4000 |
| `objects` | json |  |  | `[{id, kind, x, y, w, h, rotation, table_id, seats, label, color}]`, max 400; `kind` = table_square, table_round, table_long, booth (these carry `table_id`), bar_counter, cashier, kitchen, wall, door, window, plant, pillar, rug, sofa, stairs, restroom, divider, stool, chair, lamp |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `(branch_id, table_area_id)`

## Menu

### `categories`

Menu sections. Names are JSON per language (see **Menu names** below). `branch_id` empty = the company's; set = one branch's own (see `menu_items`).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `branch_id` | integer | yes |  | branches.id (null on delete) |
| `name` | json |  |  | `{"km","en","zh"}`; empty languages are not stored |
| `image_path` | varchar | yes |  |  |
| `is_active` | tinyint |  | 1 |  |
| `sort_order` | integer |  | 0 |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `(company_id, is_active, sort_order)`

### `menu_items`

The menu. `branch_id` empty = a company item (owner; `branch_menu_items.is_available` per branch = "Sold at"); set = that branch's own item (its manager), on that branch's menu only, with a `branch_menu_items` row only there. A company item must sit in a company category. `price` in minor units; `station` = kitchen, bar or counter ("No preparation": never on a screen).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `branch_id` | integer | yes |  | branches.id (null on delete) |
| `category_id` | integer |  |  | categories.id (restrict) |
| `name` | json |  |  | `{"km","en","zh"}`; empty languages are not stored |
| `description` | json | yes |  | same shape as `name` |
| `image_path` | varchar | yes |  |  |
| `price` | integer |  |  |  |
| `sku` | varchar | yes |  |  |
| `station` | varchar |  | kitchen | kitchen, bar, counter |
| `is_active` | tinyint |  | 1 |  |
| `sort_order` | integer |  | 0 |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |
| `deleted_at` | datetime | yes |  |  |

Indexes: `(company_id, category_id, is_active)`

### `option_groups`

Size, Sugar, Ice, Extras… `min_select`/`max_select` define required / optional / multi-pick. `branch_id` as on `categories`; a company item uses company groups only ("Make it a company item" moves its branch groups to the company).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `branch_id` | integer | yes |  | branches.id (null on delete) |
| `name` | json |  |  | `{"km","en","zh"}`; empty languages are not stored |
| `min_select` | integer |  | 0 |  |
| `max_select` | integer |  | 1 |  |
| `sort_order` | integer |  | 0 |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

### `options`

Choices inside a group, each with `price_delta` (minor units).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `option_group_id` | integer |  |  | option_groups.id (cascade) |
| `name` | json |  |  | `{"km","en","zh"}`; empty languages are not stored |
| `price_delta` | integer |  | 0 |  |
| `is_default` | tinyint |  | 0 |  |
| `is_active` | tinyint |  | 1 |  |
| `sort_order` | integer |  | 0 |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

### `menu_item_option_group`

Which option groups an item uses, in order.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `menu_item_id` | integer |  |  | menu_items.id (cascade) |
| `option_group_id` | integer |  |  | option_groups.id (cascade) |
| `sort_order` | integer |  | 0 |  |

### `menu_item_suggestions`

"Goes well with" (Step 2 upsell, basic version): after a customer adds `menu_item_id`, the menu offers `suggested_item_id` in a small pop-up, in `sort_order`. Up to 3 per item, chosen on the menu item form. Pivot changes fire no model events, so the form calls `bumpMenuVersion()` after saving. The public menu lists only suggestions that are on that branch's menu.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `menu_item_id` | integer |  |  | menu_items.id (cascade) |
| `suggested_item_id` | integer |  |  | menu_items.id (cascade) |
| `sort_order` | integer |  | 0 |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `UNIQUE (menu_item_id, suggested_item_id)`

### `branch_menu_items`

Per-branch differences: hidden (`is_available`), branch price, `sold_out_until`. One row per branch × item, kept in sync by `MenuSync`.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `branch_id` | integer |  |  | branches.id (cascade) |
| `menu_item_id` | integer |  |  | menu_items.id (cascade) |
| `is_available` | tinyint |  | 1 |  |
| `price` | integer | yes |  |  |
| `sold_out_until` | datetime | yes |  |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `UNIQUE (branch_id, menu_item_id)`

## Ordering (Step 1 part A)

### `table_sessions`

One visit to a table: opened by the first order, `bill_requested` when the customer asks for the bill, closed when paid (part B).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (restrict) |
| `branch_id` | integer |  |  | branches.id (restrict) |
| `dining_table_id` | integer |  |  | dining_tables.id (cascade) |
| `status` | varchar |  | open |  |
| `opened_at` | datetime |  |  |  |
| `bill_requested_at` | datetime | yes |  |  |
| `closed_at` | datetime | yes |  |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `(branch_id, status)`, `(dining_table_id, status)`. MySQL only: generated column `open_table_id = IF(status <> 'closed', dining_table_id, NULL)` with `UNIQUE (open_table_id)`, so a table can never have two open visits.

### `orders`

One 'Send order' tap. `number` restarts daily per branch; `business_date` follows the branch cutoff; `idempotency_key` makes retries safe; `subtotal` is computed on the server.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (restrict) |
| `branch_id` | integer |  |  | branches.id (restrict) |
| `dining_table_id` | integer | yes |  | dining_tables.id (set null) |
| `table_session_id` | integer | yes |  | table_sessions.id (set null) |
| `number` | integer |  |  |  |
| `business_date` | date |  |  |  |
| `status` | varchar |  | placed |  |
| `skips_screens` | tinyint |  | 0 | nothing needed a screen: finished (served) as soon as it was sent; may be cancelled while the bill has no payment |
| `source` | varchar |  | qr |  |
| `customer_distance_m` | int | yes |  | metres between the phone and the branch when ordering (QR only; null = not checked) |
| `placed_by_user_id` | integer | yes |  | users.id (set null) |
| `idempotency_key` | varchar | yes |  |  |
| `note` | varchar | yes |  |  |
| `currency` | varchar |  |  |  |
| `subtotal` | integer |  |  |  |
| `accepted_at` | datetime | yes |  |  |
| `preparing_at` | datetime | yes |  |  |
| `ready_at` | datetime | yes |  |  |
| `served_at` | datetime | yes |  |  |
| `completed_at` | datetime | yes |  |  |
| `cancelled_at` | datetime | yes |  |  |
| `cancel_reason` | varchar | yes |  |  |
| `cancelled_by_user_id` | integer | yes |  | users.id (set null) |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `UNIQUE (branch_id, business_date, number)`, `(branch_id, status, created_at)`, `(company_id, business_date)`, `UNIQUE (branch_id, idempotency_key)` (a key reused from another table is refused)

### `order_items`

Snapshot of what was ordered: names, station, unit price incl. options, quantity, chosen options (JSON), note.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (restrict) |
| `order_id` | integer |  |  | orders.id (cascade) |
| `menu_item_id` | integer | yes |  | menu_items.id (set null) |
| `name_km` | varchar |  |  | Khmer name (English if none): staff screens, receipts |
| `name_en` | varchar |  |  | English name (Khmer if none): reports, exports |
| `names` | json | yes |  | every language at order time, for the guest's tracking screen (null on orders before 29 Nov 2026) |
| `station` | varchar |  |  | where the ticket really went at this branch: kitchen, bar, or counter (no screen) |
| `unit_price` | integer |  |  |  |
| `quantity` | integer |  |  |  |
| `line_total` | integer |  |  |  |
| `options` | text | yes |  |  |
| `note` | varchar | yes |  |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

### `service_requests`

Call waiter / request bill from a table, until a waiter marks it done.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (cascade) |
| `branch_id` | integer |  |  | branches.id (cascade) |
| `dining_table_id` | integer |  |  | dining_tables.id (cascade) |
| `table_session_id` | integer | yes |  | table_sessions.id (set null) |
| `type` | varchar |  |  |  |
| `status` | varchar |  | open |  |
| `handled_by_user_id` | integer | yes |  | users.id (set null) |
| `handled_at` | datetime | yes |  |  |
| `created_at` | datetime | yes |  |  |
| `updated_at` | datetime | yes |  |  |

Indexes: `(branch_id, status)`

## Rules the schema relies on

1. **Money:** integers in minor units only. Totals are always recomputed on the server.
2. **Snapshots:** `order_items` copies names, prices and options; bills copy the riel rate, VAT and service charge %, and payments copy the riel rate. Editing the menu or the rate never changes history.
3. **Tenant isolation:** every back-office API query is scoped to the current company (`App\Support\Tenant`, `TenantScope`, `BranchScope`, `MenuAccess`). Public endpoints find company and branch **only** from the table's `qr_token`. Staff API checks membership with `App\Support\StaffAccess`.
4. **Idempotency:** a retried "Send order" or payment with the same key returns the existing record.
5. **Locks:** always in the order branch → table → bill. Placing an order locks the branch (daily numbering) and the table (one open session per table); a payment locks the table and the bill, so a new order can never join a visit that is being closed.
6. **Business date:** `Branch::businessDate()` uses the company timezone and the branch `day_ends_at` cutoff.
7. **Menu cache:** key `menu:{branch}:{company.menu_version}.{branch.menu_version}`; any menu change bumps a version (`BumpsMenuVersion`).
8. **Status changes:** only through `Order::moveTo()`, which enforces `OrderStatus::canMoveTo()`, stamps the time and writes the audit log. Cancelling needs a reason.

## Billing (Step 1 part B, B1)

All changes go through `App\Services\Billing\BillService`; the arithmetic is the pure `BillCalculator` (subtotal → discounts → service charge → VAT → riel total rounded to 100៛). Discounts, voids and refunds need a manager PIN (`App\Support\ManagerPin`, 5 wrong tries per minute).

B1 also changed existing tables: `orders`, `order_items`, `table_sessions` now use `restrictOnDelete` for company / branch, `orders` retry keys are unique per branch, and MySQL has the one-open-visit-per-table index (see `table_sessions`).

### `bills`

One per table visit. Amounts are recomputed while `open` (new or cancelled orders, discounts) and frozen once `paid` or `void`. Rates are copied from the company when the bill opens.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (restrict) |
| `branch_id` | integer |  |  | branches.id (restrict) |
| `table_session_id` | integer |  |  | table_sessions.id (restrict), **unique** |
| `number` | integer |  |  | receipt number, restarts daily per branch |
| `business_date` | date |  |  |  |
| `currency` | char(3) |  |  |  |
| `khr_per_usd` | integer |  |  | snapshot |
| `service_charge_bp` | integer |  | 0 | snapshot |
| `vat_bp` | integer |  | 0 | snapshot |
| `prices_include_vat` | tinyint |  | 1 | snapshot |
| `subtotal` | integer |  | 0 | non-cancelled orders of the visit |
| `discount_total` | integer |  | 0 | from active `bill_adjustments` |
| `service_charge` | integer |  | 0 |  |
| `vat` | integer |  | 0 | 0 when prices include VAT |
| `total` | integer |  | 0 |  |
| `total_khr` | integer |  | 0 | rounded to the nearest 100៛ |
| `paid_total` | integer |  | 0 | sum of confirmed payments |
| `status` | varchar |  | open | open → paid, or void |
| `opened_by_user_id` | integer | yes |  | users.id (set null) |
| `paid_at` | datetime | yes |  |  |
| `voided_at` | datetime | yes |  |  |
| `void_reason` | varchar | yes |  |  |
| `voided_by_user_id` | integer | yes |  | users.id (set null) |
| `created_at` / `updated_at` | datetime | yes |  |  |

Indexes: `UNIQUE (table_session_id)`, `UNIQUE (branch_id, business_date, number)`, `(branch_id, status)`, `(company_id, business_date)`

Full payment → bill `paid`, visit `closed` (table free), served orders → completed, open calls for the visit marked done. Void (PIN + reason) is only allowed with no confirmed payments and also closes the visit.

### `bill_adjustments`

Discounts, applied in the order they were added. Removing one sets `removed_at` (kept for the audit trail).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (restrict) |
| `bill_id` | integer |  |  | bills.id (restrict) |
| `type` | varchar |  |  | percent, fixed |
| `value` | integer |  |  | percent: basis points (1000 = 10%); fixed: minor units |
| `amount` | integer |  | 0 | what it took off, set by the calculator |
| `reason` | varchar |  |  |  |
| `created_by_user_id` | integer | yes |  | users.id (set null) |
| `approved_by_user_id` | integer | yes |  | users.id (set null), the PIN owner |
| `removed_at` | datetime | yes |  |  |
| `removed_by_user_id` | integer | yes |  | users.id (set null) |
| `created_at` / `updated_at` | datetime | yes |  |  |

Indexes: `(bill_id, removed_at)`

### `payments`

A bill can have several (part cash, part KHQR). Never deleted; a mistake is refunded (PIN + reason). Refunding on an open bill makes the amount due again; on a paid bill the sale stays closed and reports subtract the refund.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (restrict) |
| `branch_id` | integer |  |  | branches.id (restrict) |
| `bill_id` | integer |  |  | bills.id (restrict) |
| `shift_id` | integer | yes |  | shifts.id (restrict), set by the server: the open shift |
| `idempotency_key` | varchar |  |  | retry returns the same payment |
| `method` | varchar |  |  | cash, khqr, card, other |
| `amount` | integer |  |  | applied to the bill, bill currency |
| `tendered_amount` | integer | yes |  | cash handed over (cents or riel) |
| `tendered_currency` | char(3) | yes |  | USD, KHR |
| `change_amount` | integer |  | 0 | in `change_currency` |
| `change_currency` | char(3) | yes |  | USD, KHR |
| `khr_per_usd` | integer |  |  | snapshot |
| `reference` | varchar | yes |  | KHQR transaction id |
| `status` | varchar |  | confirmed | confirmed, refunded |
| `received_by_user_id` | integer | yes |  | users.id (set null) |
| `paid_at` | datetime |  |  |  |
| `business_date` | date |  |  |  |
| `refund_reason` | varchar | yes |  |  |
| `refunded_by_user_id` | integer | yes |  | users.id (set null) |
| `refunded_at` | datetime | yes |  |  |
| `refunded_in_shift_id` | integer | yes |  | shifts.id (restrict): the drawer a cash refund came out of |
| `created_at` / `updated_at` | datetime | yes |  |  |

Indexes: `UNIQUE (branch_id, idempotency_key)`, `UNIQUE (branch_id, reference)`, `(bill_id)`, `(shift_id, method)`, `(branch_id, business_date)`

Cash rules: riel handed over is compared with the due amount rounded to 100៛, so paying exactly the riel total settles the bill; a smaller amount credits only what was given (rounded down). KHQR / card / other can never pay more than is due; only cash gives change.

## Shifts (Step 1 part B, B3)

All changes go through `App\Services\Billing\ShiftService`. Every payment needs an open shift at its branch (the server sets `payments.shift_id`; the screen never sends it). Cash is counted separately in dollars and riel.

Expected cash, per currency = opening + cash handed over − change given (payments of this shift) + cash in − cash out − cash refunded in this shift (handed back, net of the change given then).

### `shifts`

One cash drawer session at a branch. MySQL only: generated column `open_branch_id = IF(status = open, branch_id, NULL)` with a unique index, so a branch can never have two open shifts (the app also locks the branch row).

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (restrict) |
| `branch_id` | integer |  |  | branches.id (restrict) |
| `status` | varchar |  | open | open, closed |
| `opened_by_user_id` | integer | yes |  | users.id (set null) |
| `opened_at` | datetime |  |  |  |
| `opening_cash_usd` | integer |  | 0 | cents |
| `opening_cash_khr` | integer |  | 0 | riel |
| `closed_by_user_id` | integer | yes |  | users.id (set null) |
| `closed_at` | datetime | yes |  |  |
| `expected_cash_usd` / `expected_cash_khr` | integer | yes |  | worked out at close |
| `counted_cash_usd` / `counted_cash_khr` | integer | yes |  | typed by the cashier (blind count) |
| `difference_usd` / `difference_khr` | integer | yes |  | counted − expected (negative = short) |
| `note` | varchar | yes |  |  |
| `created_at` / `updated_at` | datetime | yes |  |  |

Indexes: `(branch_id, status)`, `(company_id, opened_at)`, MySQL `UNIQUE (open_branch_id)`

### `cash_movements`

Cash put into or taken out of the drawer that is not a sale (change float, paying a supplier). Reason required.

| Column | Type | Null | Default | References |
|---|---|---|---|---|
| `id` | integer |  |  |  |
| `company_id` | integer |  |  | companies.id (restrict) |
| `shift_id` | integer |  |  | shifts.id (restrict) |
| `type` | varchar |  |  | in, out |
| `amount` | integer |  |  | cents or riel, see `currency` |
| `currency` | char(3) |  |  | USD, KHR |
| `reason` | varchar |  |  |  |
| `user_id` | integer | yes |  | users.id (set null) |
| `created_at` / `updated_at` | datetime | yes |  |  |

Indexes: `(shift_id)`

## Reports (Step 1 part B, B5)

Report copies, never edited by hand: `App\Services\Reports\DailySales::rebuild(branch, date)` recomputes a whole branch-day from paid bills, their payments and orders, so it can always be rebuilt (`php artisan reports:rebuild [date] [--from= --to= --branch=]`). A rebuild runs after the response of every payment that settles a bill, refund and void (`RebuildDailySales`, no queue worker needed). Sales are paid bills, counted on the bill's business date; a later refund is counted on the day of the sale it gives back. Foreign keys cascade (derived data, not money of record).

### `daily_branch_sales`

UNIQUE `(branch_id, business_date)`, index `(company_id, business_date)`. Columns: `company_id, branch_id, business_date, currency, orders_count` (not cancelled), `cancelled_count, bills_count` (paid), `items_count, gross` (subtotal of paid bills), `discounts, service_charge, vat, net` (total of paid bills), `refunds, cash, khqr, card, other` (confirmed payments by method), `summary_sent_at` (Telegram day-end summary sent).

### `daily_item_sales`

UNIQUE `(branch_id, business_date, menu_item_id)`, index `(company_id, business_date)`. Columns: `company_id, branch_id, business_date, menu_item_id` (null if the item was deleted), `name_en, name_km, quantity, amount`. Best sellers and the items export.

## Stock (Feature::Inventory, 25 Nov 2026)

Stock with recipes and automatic deduction. **Quantities are integers in thousandths of the ingredient's base unit** ("milli", `App\Support\StockQty`): base `ml` → 30 ml = `30000`; a bottle of 500 ml has `factor` 500000. Exact, no floats, like money. Money columns are minor units. Every change goes through `App\Services\Stock\StockService` and writes a `stock_movements` row; nothing is edited or deleted (soft deletes on suppliers and ingredients).

### `suppliers`

`company_id, name, contact_name, phone, telegram, note, is_active`, soft deletes. A stock-in that picks a supplier prefills their last delivery (or the items that name them as usual supplier).

### `ingredients`

A stock item. `company_id, default_supplier_id` (suppliers, null on delete), `name, name_km, sku, group` (free text: Dairy, Packaging...), `base_unit` (smallest unit counted: g, ml, pcs or any text; fixed once stock has moved), `min_level` (milli; below = Medium alert, below twice = Low), `track_expiry, shelf_life_days` (fills the use-by date at stock-in), `is_active, sort_order`, soft deletes. Index `(company_id, is_active)`.

### `ingredient_units`

Bigger units of one ingredient. `company_id, ingredient_id` (cascade), `name` (bottle, box...), `size, size_unit` (as typed: 1 box = "24" "bottle"; `size_unit` null = the base unit), `factor` (milli base units in one, worked out on save from size × the inner unit), `is_purchase` (pre-selected at stock-in), `sort_order`. UNIQUE `(ingredient_id, name)`.

### `recipe_lines`

What ONE item uses. `company_id, menu_item_id, option_id, ingredient_id, quantity` (milli), `ingredient_unit_id` (the unit it was typed in, for showing it again), `replaces_ingredient_id` (option lines only: a swap, "oat milk instead of milk"), `sort_order`. `menu_item_id` only = the item's recipe; `option_id` only = that choice on any item; both = that choice on that item only ("Large" adds 60 ml milk to a latte). `RecipeResolver` reads the option ids from the order line's snapshot.

### `stock_levels`

UNIQUE `(branch_id, ingredient_id)`. `company_id, quantity` (milli, may be below zero: selling never stops), `value` (cost of what is on hand = the rest of each batch at its own price), `min_level` (per-branch override, null = the ingredient's), `last_counted_at`.

### `stock_receipts`

One delivery / stock-in. `company_id, branch_id, supplier_id, user_id, reference` (invoice no.), `note, total_cost, currency, business_date, source` (staff, back_office, import), `idempotency_key`. UNIQUE `(branch_id, idempotency_key)`: a retry returns the same receipt.

### `stock_batches`

Each delivered lot. `company_id, branch_id, ingredient_id, stock_receipt_id, supplier_id, code` (e.g. `B1125-03`, printed on the "Use by" label), `received_on, expires_on, quantity_in, quantity_left, cost` (for `quantity_in`). Sales, waste and counts take from the batch that **expires first** (FEFO; no date = last). A delivery first covers stock that was below zero (`quantity_left` = in − what was owed). Indexes `(branch_id, ingredient_id, quantity_left)`, `(branch_id, expires_on)`.

### `stock_movements`

Every change. `company_id, branch_id, ingredient_id, stock_batch_id, stock_receipt_id, type` (`purchase`, `sale`, `return` (order cancelled), `waste`, `count`, `opening`), `quantity` (signed milli), `value` (signed minor units), `balance_after, order_id, order_item_id, supplier_id, user_id, approved_by_user_id` (manager PIN), `reason, business_date`. A sale is one row per order line × ingredient × batch, so a cancel puts each part back in its own batch. Indexes `(branch_id, business_date, type)`, `(ingredient_id, id)`, `(order_id, type)`.

### `companies` (added)

`stock_warn_days` (default 3: expires within = Medium alert), `stock_notice_days` (default 7: Low alert).

## Menu names in several languages (29 Nov 2026)

`categories`, `menu_items`, `option_groups`, `options` store `name` (and `menu_items.description`) as JSON: `{"km": "...", "en": "...", "zh": "..."}` (cast `App\Casts\TranslatedText`: trimmed, empty languages dropped, Khmer and Chinese stored as real characters). Supported languages: `App\Support\MenuLanguages::SUPPORTED`. `companies.languages` (JSON list, null = `["km","en"]`) = the languages a restaurant writes in; the first is its main language and is required on every name. A missing name falls back to English, then Khmer. In PHP `$item->name_en` / `name_km` / `name_zh` still work (trait `HasTranslatedName`), but database queries must use `name->en` or `whereNameLike()`. Order item snapshots copy all languages in `order_items.names` and options' `names`.

## Set menus (Feature::Combos, 29 Nov 2026)

`menu_items.type` (`single` default, `combo` = a set: its own price, station always `counter`, no option groups or recipe of its own).

### `combo_steps`

One pick of a set ("Pick a drink"). `company_id, menu_item_id` (the set, cascade), `name` (JSON per language), `sort_order`. Index `(menu_item_id, sort_order)`.

### `combo_choices`

What a step offers. `company_id, combo_step_id` (cascade), `menu_item_id` (a normal item, cascade), `extra_price` (minor units, added to the set price), `sort_order`. Unique `(combo_step_id, menu_item_id)`. A choice is offered only while its item is active and sold at the branch; a step with nothing left hides the set.

### `order_items` (added)

`parent_id` (order_items.id, cascade): a part of a set. The set row carries the price (set price + extra prices + the parts' option prices) and station `counter`; each part row has price 0, its own station, options and quantity (= the set's). The API sends `kind` (`item`, `set`, `part`) and, for parts, `set` (the set's name).

## Customer feedback (29 Nov 2026)

### `feedbacks`

Stars and a comment from the guest after paying. One per bill (`bill_id` unique), only from a phone that was at the table during the visit (it sends back the visit's private `visit_ref`, `TableSession::visitRef()`), within 6 hours of paying. `company_id, branch_id, bill_id, dining_table_id` (null on delete), `rating` (1-5), `comment` (500), `language` (the guest's menu language), `business_date`. Index `(company_id, branch_id, business_date)`. 1-3 stars send a Telegram alert; 4-5 stars get the Google review link.

### `companies` (added)

`languages` (JSON, see above), `google_review_url` (offered to happy guests).

## Planned for Step 2 (not built)

| Feature | Tables |
|---|---|
| Upsell suggestions | basic `menu_item_suggestions` built (see Menu); still planned: special price on the suggestion, shown/accepted counts for reports |
| Kiosk mode | `dining_tables.kind` (`table`/`kiosk`/`counter`); `orders.source = kiosk` |
| Automatic KHQR | `payments.reference` + webhook log table `payment_events` |
