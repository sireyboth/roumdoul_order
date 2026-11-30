# How Roumdoul Order works

A plain-language walk through the whole system, with diagrams: who uses what, how an order travels, how money is taken, how **stock** goes in and out, and how the database ties it together. For exact tables and columns see `docs/database.md`; for every technical flow see `docs/architecture.md`.

> Diagrams are Mermaid. They render on GitHub and in the VS Code Markdown preview (Ctrl/Cmd+Shift+V; install "Markdown Preview Mermaid Support" if they show as text).

---

## 1. The big picture

```mermaid
flowchart LR
    subgraph People
        C["Customer phone<br/>scans table QR"]
        S["Staff tablet / phone<br/>kitchen, waiter, cashier, stock"]
        O["Owner browser"]
        R["Roumdoul team"]
    end

    subgraph Next["Next.js :3000 (frontend/)"]
        T["/t/{token}<br/>customer menu"]
        ST["/staff/*<br/>staff screens"]
        P["/api/* proxy<br/>(no data kept here)"]
    end

    subgraph Laravel[":8000 Laravel (backend/)"]
        API["API<br/>/api/public, /api/staff"]
        APP["/office back office<br/>(owner: watch + set up menu)"]
        ADM["/admin<br/>(platform)"]
        SVC["Services<br/>OrderPlacer, BillService,<br/>StockService ..."]
    end

    DB[("MySQL")]
    TG["Telegram"]
    RV["Reverb<br/>live updates"]

    C --> T --> P
    S --> ST --> P
    P --> API --> SVC --> DB
    O --> APP --> SVC
    R --> ADM --> SVC
    SVC -. after response .-> TG
    SVC -. changed event .-> RV -. re-fetch .-> ST
    RV -. re-fetch .-> T
```

Three rules hold everywhere:

1. **Only Laravel touches the database.** Next.js renders pages and forwards calls; the browser never talks to Laravel directly.
2. **Every restaurant is separate.** A customer's restaurant comes only from the table QR token; a staff member only reaches branches they are allowed at; owners see only their company.
3. **Owners watch, staff work.** Daily work (orders, payments, stock) happens on the staff screens. The back office is for setting up the menu, staff and plan, and for looking at reports.

| Who | Where | What they do |
|---|---|---|
| Customer | `/t/{token}` (QR on the table) | Order, call waiter, ask for the bill |
| Kitchen / bar | `/staff/kitchen` | New → Preparing → Ready |
| Waiter | `/staff/waiter` | Calls, serve ready orders, take orders |
| Cashier | `/staff/cashier` | Bills, payments, cash drawer |
| Stock keeper | `/staff/stock` | Items, suppliers, stock in, waste, counts |
| Manager | all staff screens + `/office` | Everything at their branches |
| Owner | `/office` | Menu, recipes, staff, plan; dashboards (view) |

---

## 2. From a QR scan to a paid bill

```mermaid
sequenceDiagram
    autonumber
    actor Cu as Customer
    participant N as Next.js
    participant L as Laravel
    participant K as Kitchen screen
    actor Ca as Cashier

    Cu->>N: open /t/{token}
    N->>L: GET menu (cached per menu version)
    L-->>Cu: menu in every language, prices, sold-out
    Cu->>N: Send order (idempotency key)
    N->>L: POST order
    Note over L: OrderPlacer (one transaction):<br/>re-check items + prices,<br/>open table visit, number the order,<br/>save order + lines,<br/>take recipes out of stock
    L-->>Cu: Order 12 received
    L--)K: live "changed" → re-fetch
    K->>L: Preparing → Ready → Served (Order::moveTo)
    Ca->>L: open bill for the table
    Note over L: BillCalculator: orders − discount<br/>+ service + VAT, riel rounded
    Ca->>L: payment (cash / KHQR / card)
    L-->>Ca: paid → table free, reports rebuilt
    L-->>Cu: "Paid, thank you" (next poll)
    Cu->>L: 1–5 stars + comment (visit_ref)
    Note over L: FeedbackService: paid bill of this table,<br/>one per bill, 1–3 stars → Telegram
```

Key points:

- **Prices are never trusted from the phone.** `OrderPlacer` recomputes everything from the database.
- **Sending twice is safe.** Each order carries an `idempotency_key`; a retry returns the same order.
- **Money is whole numbers** (cents, or whole riel), never decimals.
- **Status only moves forward** through `Order::moveTo()`; a cancel needs a reason and is logged.
- **Names in the guest's language.** Menu names are stored per language (`{"km","en","zh"}`); the phone picks one and falls back to English, then Khmer. Each order line copies every language, so renaming an item later never changes past orders.
- **A set menu is one priced line plus its parts.** The set row carries the money; each chosen part is its own $0 row under it (`parent_id`), so it goes to its own Kitchen / Bar screen, takes its own recipe out of stock and counts in best sellers.
- **Only real guests can rate.** While the visit is open the phone gets a private `visit_ref`; after paying it sends that with the stars. Someone who scans the QR later never sees it.
- **Not every line needs a screen.** Each line goes to Kitchen, Bar, or the counter: an item set to "No preparation", or a screen the branch switched off, means the counter (no screen). If nothing in the order needs a screen, it is finished (`served`, `skips_screens`) as soon as it is sent and goes straight to the bill. Stock is taken the same way. Such an order can be cancelled from the bill until money is taken, with the "Was it already made?" answer (back in stock or waste).

---

## 3. Stock: the idea in one picture

Everything that changes stock goes through **one service** (`StockService`) and leaves **one row in `stock_movements`**. So you can always explain why a number is what it is.

```mermaid
flowchart TB
    subgraph IN["Stock goes UP"]
        P["Stock in<br/>(delivery / market)"]
        RT["Order cancelled<br/>(give back)"]
        CU["Count: found more"]
    end

    subgraph OUT["Stock goes DOWN"]
        SA["Sale<br/>(order placed)"]
        W["Waste<br/>(expired, spilled, staff drink)"]
        CD["Count: missing"]
    end

    P & RT & CU --> SS
    SA & W & CD --> SS

    SS{{"StockService<br/>the only door"}}
    SS --> B[("stock_batches<br/>each delivery line,<br/>own use-by + cost")]
    SS --> LV[("stock_levels<br/>amount + value<br/>per branch × item")]
    SS --> MV[("stock_movements<br/>one row per change:<br/>type, amount, value,<br/>balance after, who")]
```

### Words used

| Word | Meaning | Example |
|---|---|---|
| **Stock item** (ingredient) | Something you keep | Fresh milk |
| **Smallest unit** | What recipes and the system count in | ml |
| **Bigger units** | How you buy and count, built on each other | 1 bottle = 1000 ml, 1 box = 12 bottle |
| **Batch** | One line of one delivery, with its own use-by date and cost | B1125-01: 12 bottles, use by 1 Dec, $15.00 |
| **Level** | How much a branch has now (+ its value) | 11,500 ml, $14.38 |
| **Movement** | One change, with the balance after it | Sale −150 ml, after: 11,350 ml |

### Numbers are exact

All amounts are stored as **whole numbers in thousandths of the smallest unit** (`StockQty`), the same way money is stored in cents.

| You type | Stored |
|---|---|
| 150 ml | 150,000 |
| 2 bottle (1000 ml each) | 2,000,000 |
| 0.5 g | 500 |

So "30 ml out of a 12-bottle box" never becomes 29.999999.

---

## 4. Setting stock up

```mermaid
flowchart LR
    subgraph Staff["Staff screen → Stock (stock keeper / manager)"]
        I["Items → New item<br/>name, smallest unit,<br/>bigger units, minimum,<br/>use-by days"]
        SU["Suppliers → New supplier"]
        X["Excel → import items"]
    end
    subgraph Owner["Back office (owner)"]
        RC["Menu items → Recipe<br/>what ONE item uses"]
        OP["Option groups → choice →<br/>Uses from stock<br/>(extra / swap)"]
    end
    I --> RC
    I --> OP
    SU --> I
```

**Recipes** live on the menu (the owner sets prices, and food cost depends on both):

| Recipe line on | Means | Example |
|---|---|---|
| Menu item only | What one item uses | Iced latte: 18 g beans, 150 ml milk, 1 cup |
| Option only | What that choice adds on any item | Extra shot: +18 g beans |
| Option + one item | Only for that item | "Large" on Iced latte: +60 ml milk |
| Option with **Instead of** | A swap | Oat milk: 150 ml oat milk *instead of* fresh milk |

---

## 5. How a sale takes stock out (deduction)

This happens **automatically when an order is placed**, inside the same database transaction as the order: either both are saved, or neither.

```mermaid
flowchart TD
    A["Order placed<br/>(customer QR or waiter)"] --> B{"Plan has Stock?"}
    B -- no --> Z["Nothing to do"]
    B -- yes --> C{"Already deducted<br/>for this order?"}
    C -- yes --> Z
    C -- no --> D["RecipeResolver:<br/>for each order line<br/>item recipe + chosen options<br/>(swaps first, then extras)<br/>× quantity"]
    D --> E["Sort by ingredient<br/>(so two orders never block each other)"]
    E --> F["For each ingredient:<br/>lock its level"]
    F --> G["Take from batches,<br/>first to expire first<br/>(no use-by date = last)"]
    G --> H{"Enough in batches?"}
    H -- yes --> I["One 'sale' movement per batch used<br/>value = that batch's cost share"]
    H -- no --> J["Take the rest anyway<br/>level goes below zero<br/>value = last purchase price"]
    I & J --> K["Level + value updated<br/>balance_after saved"]
```

### Worked example

Recipe: **Iced latte** = 18 g beans, 150 ml fresh milk, 1 cup.
Options chosen: **Oat milk** (150 ml oat milk *instead of* fresh milk) and **Extra shot** (+18 g beans).
Order: **2 × Iced latte**.

| Step | Beans | Fresh milk | Oat milk | Cup |
|---|---|---|---|---|
| Item recipe | 18 g | 150 ml | – | 1 |
| Swap: oat instead of fresh | 18 g | ~~150 ml~~ removed | 150 ml | 1 |
| Extra shot | 36 g | – | 150 ml | 1 |
| × 2 | **72 g** | – | **300 ml** | **2** |

Options are read from the **order line's snapshot**, so editing a recipe tomorrow never changes what yesterday's orders used.

### Which batch? (first to expire, first out)

Oat milk has two batches; the sale needs 300 ml:

| Batch | Use by | Left before | Taken | Left after |
|---|---|---|---|---|
| B1120-01 | 27 Nov | 200 ml | **200 ml** | 0 |
| B1124-01 | 3 Dec | 6,000 ml | **100 ml** | 5,900 ml |

Two `sale` movements are written (one per batch), each with its own value.

### What a sale costs

Each batch remembers what the whole line cost. A sale costs its share:

> Batch of 6,000 ml cost **$9.00** (900 cents) → 100 ml costs 900 × 100 ÷ 6,000 = **15 cents**

This is how the Stock dashboard knows **food cost %**.

### Selling never stops

If a branch runs out but the item is still on the menu, the sale still goes through. The level goes **below zero** (shown as "Out of stock" in the High alert tab), priced at the last purchase price. The next delivery covers the missing amount first (see section 7).

---

## 6. Cancel: stock goes back (or counts as waste if it was made)

```mermaid
sequenceDiagram
    autonumber
    actor M as Manager / cashier
    participant O as Order moveTo Cancelled
    participant S as StockService
    M->>O: Cancel order 12 (reason required)
    alt order is Preparing
        O-->>M: "Was it already made?" (required)
    end
    alt already made
        O->>S: writeOffForOrder()
        loop every sale movement of order 12
            S->>S: 'return' (+amount) then 'waste' (−amount), same batch and value
        end
        Note over S: shelf and batches unchanged, reports show waste, not sales
    else not made yet (or New: never started)
        O->>S: restoreForOrder()
        loop every sale movement, below-zero parts first
            alt sale came from a batch
                S->>S: put it back into the SAME batch
            else sold below zero (no batch)
                S->>S: first cancel what is still owed
                S->>S: rest → newest batches that covered it,<br/>else a small batch at the sale's cost
            end
            S->>S: write a 'return' movement (+amount, +value)
        end
    end
    O-->>M: cancelled, audit log written (already_made yes / no)
```

Because each sale remembers its batch, the give-back goes into exactly the bottle it came from, with the same use-by date and cost. A part that was sold **below zero** had no batch: if a delivery or a count has filled the shelf since, it goes back into the batch that covered it. Either way **batches left always equal the stock level** (when it is not below zero), so value, "use first" and use-by labels stay right.

Why ask "already made?": once the kitchen or bar has started, the milk and beans may really be gone. Putting them back would make the system show more than the shelf. Orders that are still **New** never ask: nothing was started, so everything goes back. A served order sent back to Preparing (wrong "Ready") asks too.

**Voiding a bill** (customer left, opened by mistake) cancels the orders still on the kitchen and bar screens in the same step, with the reason "Bill #N voided: ...". New orders give everything back; orders being prepared count as made (waste), because cooking had started. Served orders are left as they are.

Two more safety rules:
- **Units**: a unit removed while a screen was open (or one from another item) is refused with "Please pick the unit again", never read as the smallest unit (that would turn 2 boxes into 2 ml).
- **Hiding an item**: an item still in a recipe can't be marked "not in use" (it would keep going down where nobody sees it). Take it out of the recipes first. Items are never deleted, so old orders, cancels and history keep working.

---

## 7. Stock in (a delivery)

```mermaid
flowchart TD
    A["Staff → Stock in"] --> B["Tap supplier:<br/>their last delivery here fills in"]
    B --> C["Fix amounts, units, cost,<br/>use-by (filled from 'usually keeps N days')"]
    C --> D["Add to stock<br/>(with idempotency key)"]
    D --> E{"Same key seen?"}
    E -- yes --> F["Return the first delivery<br/>(double tap = no double stock)"]
    E -- no --> G["Create receipt<br/>(supplier, invoice no., total cost)"]
    G --> H["For each line:"]
    H --> I["amount × unit → smallest unit"]
    I --> J{"Level below zero?"}
    J -- "yes, e.g. −200 ml" --> K["New batch, but 200 ml of it<br/>already counts as sold"]
    J -- no --> L["New batch: all of it on the shelf"]
    K & L --> M["Batch code B{MMDD}-{nn}<br/>'purchase' movement + cost"]
    M --> N["Done → Print 'Use by' labels"]
```

Example: Fresh milk is at **−200 ml** (sold before the delivery was typed). A box of 12 × 1000 ml arrives:

| | Amount |
|---|---|
| Batch in | 12,000 ml |
| Batch left on shelf | 11,800 ml (200 already sold) |
| Level after | −200 + 12,000 = **11,800 ml** |

Missing unit on the delivery (a gallon, a carton)? **+ Unit** on the line adds it to the item ("1 carton holds 6 bottle") without touching existing units, so past numbers stay right.

---

## 8. Waste and counts

### Waste

```mermaid
flowchart LR
    A["Waste: item, amount, unit, reason"] --> B{"Batch picked?<br/>(e.g. 'Throw away' on an expired one)"}
    B -- yes --> C["Take from that batch first"]
    B -- no --> D["Take first-to-expire"]
    C & D --> E["'waste' movement(s) + audit log"]
```

### Count

Staff type what is really on the shelf, in any mix of units: *2 box + 3 bottle + 250 ml*. The system adds it up and only writes the **difference**.

```mermaid
flowchart TD
    A["Counted total"] --> B{"Compare with system"}
    B -- same --> C["Only note 'last counted'"]
    B -- less --> D["Take the missing part out<br/>(first-to-expire)<br/>'count' movement −"]
    B -- more --> E["New batch for the extra<br/>at the last purchase price<br/>'count' movement +"]
    B -- "system was below zero" --> F["Reset to what is really there"]
```

Items with several batches can also be counted **batch by batch** (the label code on each one), which also fixes which batch is used first.

---

## 9. Alerts

Worked out live for each branch (`StockAlerts`), shown on the staff Stock screen and the owner's Stock dashboard.

```mermaid
flowchart TD
    A["Each item at a branch"] --> B{"Amount ≤ 0?"}
    B -- yes --> H1["HIGH: Out of stock"]
    B -- no --> C{"Below minimum?"}
    C -- yes --> M1["MEDIUM: Below minimum"]
    C -- no --> D{"Below 2 × minimum?"}
    D -- yes --> L1["LOW: Running low"]

    E["Each batch with a use-by date"] --> F{"Expired?"}
    F -- yes --> H2["HIGH: Expired → 'Throw away'"]
    F -- no --> G{"Within warn days? (default 3)"}
    G -- yes --> M2["MEDIUM: Expires soon"]
    G -- no --> I{"Within notice days? (default 7)"}
    I -- yes --> L2["LOW: Expires this week"]
```

Warn / notice days are set by the owner in the restaurant profile (**Stock alerts**). One item can have a stock alert and an expiry alert at the same time.

---

## 10. Who does what with stock

```mermaid
flowchart LR
    subgraph Staff["/staff → Stock (no PIN)"]
        direction TB
        D1["Stock in · Waste · Count · Labels · History<br/>owner, manager, stock keeper, cashier, kitchen"]
        D2["Items · Suppliers · Excel<br/>owner, manager, stock keeper"]
    end
    subgraph Owner["/office (owner, view only)"]
        direction TB
        V1["Stock dashboard:<br/>value, used, food cost %,<br/>waste, deliveries, count differences<br/>vs the period before"]
        V2["Stock movements (every row) + Export"]
        V3["Recipes on menu items and options"]
    end
```

- Nothing is ever deleted: items become **Not in use**, suppliers **Stopped buying**, so history stays complete.
- Items and suppliers are **shared by every branch**; each branch has its own levels and batches.
- No manager PIN on stock today. Owner-set permissions per role are planned.

---

## 11. The database

Every table a restaurant owns has `company_id`, so one restaurant never sees another's rows. Money columns are whole cents (or riel); stock columns are whole thousandths of the smallest unit. Full column lists: `docs/database.md`.

### Restaurants, menu, orders and money

```mermaid
erDiagram
    PLANS ||--o{ SUBSCRIPTIONS : "priced by"
    COMPANIES ||--o{ SUBSCRIPTIONS : has
    COMPANIES ||--o{ PLAN_INVOICES : pays
    COMPANIES ||--o{ COMPANY_USER : "staff of"
    USERS ||--o{ COMPANY_USER : "works at"
    USERS ||--o{ BRANCH_USER : "allowed at"
    COMPANIES ||--o{ BRANCHES : has
    BRANCHES ||--o{ BRANCH_USER : ""
    BRANCHES ||--o{ TABLE_AREAS : has
    TABLE_AREAS ||--o{ DINING_TABLES : has
    BRANCHES ||--o{ FLOOR_PLANS : "drawn as"

    COMPANIES ||--o{ CATEGORIES : has
    CATEGORIES ||--o{ MENU_ITEMS : has
    MENU_ITEMS }o--o{ OPTION_GROUPS : "menu_item_option_group"
    OPTION_GROUPS ||--o{ OPTIONS : has
    BRANCHES ||--o{ BRANCH_MENU_ITEMS : "price, hidden, sold out"
    MENU_ITEMS ||--o{ BRANCH_MENU_ITEMS : ""

    DINING_TABLES ||--o{ TABLE_SESSIONS : "one open visit"
    TABLE_SESSIONS ||--o{ ORDERS : has
    ORDERS ||--o{ ORDER_ITEMS : "snapshot of name, price, options"
    TABLE_SESSIONS ||--o{ SERVICE_REQUESTS : "call waiter, bill"

    TABLE_SESSIONS ||--o| BILLS : "closed by"
    BILLS ||--o{ BILL_ADJUSTMENTS : "discount, void"
    BILLS ||--o{ PAYMENTS : "paid by"
    SHIFTS ||--o{ PAYMENTS : "in drawer"
    SHIFTS ||--o{ CASH_MOVEMENTS : "cash in, out"
    BRANCHES ||--o{ DAILY_BRANCH_SALES : "report, rebuilt"
    BRANCHES ||--o{ DAILY_ITEM_SALES : "report, rebuilt"
```

| Group | Tables | Notes |
|---|---|---|
| Platform | `plans`, `plan_features`, `subscriptions`, `plan_invoices`, `platform_settings`, `terms_acceptances` | Plan changes only through `SubscriptionService`; invoices never deleted |
| People | `users`, `company_user` (role), `branch_user` (which branches) | Owners see every branch |
| Place | `companies`, `branches`, `table_areas`, `dining_tables` (secret `qr_token`), `floor_plans` | Business day per branch (`day_ends_at`) |
| Menu | `categories`, `menu_items`, `option_groups`, `options`, `menu_item_option_group`, `menu_item_suggestions`, `branch_menu_items` | A change bumps the menu version (cache key) |
| Orders | `table_sessions`, `orders`, `order_items`, `service_requests` | Order lines copy names, prices and options (history never changes) |
| Money | `bills`, `bill_adjustments`, `payments`, `shifts`, `cash_movements` | Bills copy the riel rate, VAT and service %; nothing hard-deleted |
| Reports | `daily_branch_sales`, `daily_item_sales` | Worked out from bills, never edited by hand |
| Log | `audit_logs` | Who did what (cancel, discount, plan change, stock) |

### Stock tables

```mermaid
erDiagram
    COMPANIES ||--o{ INGREDIENTS : "stock items"
    COMPANIES ||--o{ SUPPLIERS : "buys from"
    SUPPLIERS |o--o{ INGREDIENTS : "usual supplier"
    INGREDIENTS ||--o{ INGREDIENT_UNITS : "bigger units"
    INGREDIENTS ||--o{ RECIPE_LINES : "used in"
    MENU_ITEMS |o--o{ RECIPE_LINES : "recipe"
    OPTIONS |o--o{ RECIPE_LINES : "extra or swap"

    BRANCHES ||--o{ STOCK_LEVELS : "amount now"
    INGREDIENTS ||--o{ STOCK_LEVELS : ""
    BRANCHES ||--o{ STOCK_RECEIPTS : "deliveries"
    SUPPLIERS |o--o{ STOCK_RECEIPTS : ""
    STOCK_RECEIPTS ||--o{ STOCK_BATCHES : "one per line"
    INGREDIENTS ||--o{ STOCK_BATCHES : ""
    INGREDIENTS ||--o{ STOCK_MOVEMENTS : ""
    STOCK_BATCHES |o--o{ STOCK_MOVEMENTS : "taken from"
    ORDERS |o--o{ STOCK_MOVEMENTS : "sale, return"

    INGREDIENTS {
        string name
        string base_unit "fixed once stock moved"
        int min_level "milli"
        int shelf_life_days
        bool is_active "hide, never delete"
    }
    INGREDIENT_UNITS {
        string name "bottle, box"
        string size "as typed: 12"
        string size_unit "bottle, or null = base"
        int factor "milli in one"
        bool is_purchase
    }
    RECIPE_LINES {
        int quantity "milli for ONE item"
        int replaces_ingredient_id "swap"
    }
    STOCK_LEVELS {
        int quantity "milli, may be below 0"
        int value "cents on hand"
    }
    STOCK_BATCHES {
        string code "B1125-03 on the label"
        date expires_on "first to expire, first out"
        int quantity_in
        int quantity_left
        int cost "cents for quantity_in"
    }
    STOCK_MOVEMENTS {
        string type "purchase sale return waste count"
        int quantity "signed milli"
        int value "signed cents"
        int balance_after
    }
```

How the stock tables work together:

| Table | One row is | Changed by |
|---|---|---|
| `ingredients` | One stock item of the restaurant (all branches) | Staff → Items |
| `ingredient_units` | "1 box = 12 bottle" for one item | Staff → Items, + Unit on stock in |
| `recipe_lines` | What one menu item or option uses | Owner → Menu items / Option groups |
| `suppliers` | A shop or company you buy from | Staff → Suppliers |
| `stock_receipts` | One delivery (supplier, invoice no., total) | Stock in |
| `stock_batches` | One delivery line: amount, what's left, use-by, cost | Stock in; sales, waste, counts lower `quantity_left` |
| `stock_levels` | How much one branch has of one item, and its value | Kept in step with every movement |
| `stock_movements` | One change with the balance after it | Every stock action, never edited |

Check that always holds: for any branch and item, the **sum of `stock_movements.quantity` = `stock_levels.quantity`**, and the last movement's `balance_after` equals it too.

---

## 12. Where it lives in the code

| Part | File |
|---|---|
| Every stock change | `backend/app/Services/Stock/StockService.php` |
| Order line → ingredient amounts | `backend/app/Services/Stock/RecipeResolver.php` |
| Add / edit items and units | `backend/app/Services/Stock/IngredientEditor.php` |
| Alerts | `backend/app/Services/Stock/StockAlerts.php` |
| Dashboard numbers | `backend/app/Services/Stock/StockReport.php` |
| Excel import / export | `backend/app/Services/Stock/StockSpreadsheet.php` |
| Exact amounts | `backend/app/Support/StockQty.php` |
| Deduct on order | `OrderPlacer` → `StockService::deductForOrder()` |
| Give back on cancel | `Order::moveTo(Cancelled)` → `StockService::restoreForOrder()`, or `writeOffForOrder()` when it was already made |
| Staff API | `StaffStockController` (daily), `StaffStockSetupController` (items, suppliers, history, Excel) |
| Staff screen | `frontend/src/components/staff/stock/*` |
| Owner screens | `frontend/src/app/office/[company]/stock*`, API `backend/app/Http/Controllers/Office/StockPlanController.php` |
| Tests | `tests/Feature/StockTest.php`, `StaffStockApiTest.php`, `StockBackOfficeTest.php` |

---

## 13. When a number looks wrong

1. Open the item on the staff Stock screen, or the **History** tab filtered to that item. Every change is there with the order, batch and person.
2. Common causes:
   - **No recipe** on a menu item → selling it takes nothing out.
   - **Recipe in the wrong unit** (1 bottle instead of 1 ml) → far too much taken out.
   - **Delivery not typed in** → stock below zero; the next stock in covers it.
3. Fix the cause, then **Count** the item once to set it right. The count writes only the difference, so the history still explains everything.
