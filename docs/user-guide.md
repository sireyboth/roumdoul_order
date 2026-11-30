# User guide: how to use Roumdoul Order

Step by step for every person who uses the system. Same content as the "How to use" section of the online docs page. Keep both in sync when screens change.

Step by step for every person who touches Roumdoul Order, from starting the computer to closing the cash drawer.

| Who | Where | Demo login (password: password) |
| --- | --- | --- |
| Owner | `localhost:3000/office` | owner@roumdoul.test · manager PIN 1234 |
| Roumdoul team | `localhost:8000/admin` | admin@roumdoul.test |
| Kitchen / bar | `localhost:3000/staff` | kitchen@roumdoul.test |
| Waiter | `localhost:3000/staff` | waiter@roumdoul.test |
| Cashier | `localhost:3000/staff` | cashier@roumdoul.test |
| Customer | table QR (`localhost:3000/t/…`) | no login |

## Start the system

*Windows PC · start.bat*

Everything runs on one computer for now. Phones and tablets in the shop connect to it over the shop Wi-Fi.

1. **First time only: install**: PHP 8.2+ with intl, zip, gd (XAMPP), Composer, MySQL / MariaDB, Node.js 20+.
2. **First time only: create the database**: In phpMyAdmin → SQL: `CREATE DATABASE roumdoul_order CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
3. **First time only: set up**: In `backend`: copy `.env.example` to `.env`, `composer install`, `php artisan key:generate`, `php artisan migrate --seed`, `php artisan storage:link`. In `frontend`: copy `.env.example` to `.env.local`, `npm install`.
4. **Every day: start XAMPP MySQL, then double-click start.bat**: It opens four windows: backend (port 8000), customer site (3000), live updates (8080) and the scheduler for Telegram summaries. Keep them open.
5. **Open the back office**: start.bat opens `localhost:3000/office`. Staff screens are at `localhost:3000/staff`.

For phones to reach the system, open it with the computer's Wi-Fi address (e.g. `192.168.1.20:3000`) and set `FRONTEND_URL` to that address before printing QR codes. The location check only works on https (a real server).

## Roumdoul team (you)

*/admin*

Your own panel to run the business: plans and every restaurant on the platform.

1. **Sign in**: `admin@roumdoul.test` / password on the demo.
2. **Set your prices**: Plans: monthly / yearly price, how many branches, tables and staff, which features. The demo prices ($19 / $39 / $99) are placeholders. Active plans show on the public start page (the frontend home page, e.g. tok.roumdoul.com) in sort order, on the next page load. **Plan features** lists every feature the system has, with its status: **Built**, or **Coming soon** (greyed out on the start page). The developers set the status in the code, in the same update that finishes the feature, so you can't set it by hand. There you can rename a feature and drag to reorder. A new feature appears in the list by itself with "Not in any plan yet": tick it on the plans that should include it. A plan with **Price / order** filled is a pay-per-order plan (demo: "Pay per order", $0.01): the start page shows only "From $0.01 / order" and a Call us button, no limits or features, so competitors don't see the details.
3. **Payment settings (once)**: upload your ABA / KHQR picture, account name and number, payment instructions, and your phone and Telegram. Owners see these on their **Your plan** page when they have something to pay.
4. **Add a restaurant yourself (after a sales visit)**: Restaurants → Add restaurant: name, first branch, currency, plan, phone, Telegram, owner name, email and password. They can then sign in at /office.
5. **Or let them sign up**: Owners can register themselves at `/office/signup` and get a free trial (14 days by default; change it with `TRIAL_DAYS` in `backend/.env`). Phone is required, Telegram optional, and they must tick **I agree to the Terms**. Your Telegram group gets a message with their contacts.
6. **Manage restaurants**: The list shows plan, price, **Paid until**, contact and status (**Read-only (not paid)** in red when a payment is late). Edit to change status (trial, active, suspended, cancelled), the trial end date or contacts. When the trial ends, or the restaurant is suspended or cancelled, its QR codes and staff screens stop working.
7. **Change plan**: Restaurants → Change plan. Pick the plan and monthly / yearly; the window says what happens before you confirm:
   - **Upgrade** (costs more): an invoice for the difference for the days left, e.g. Starter $19 → Pro $39 on day 16 of 31 = $10.32. The new plan starts when the invoice is paid. If they already paid you, tick **They already paid** and it starts at once.
   - **Downgrade** (costs less): starts at their next renewal, no refund. **Cancel downgrade** undoes it before then.
   - During the free trial, or a pay-per-order plan: switches at once, nothing to pay automatically.
   - Limits never delete anything: if they are over a lower limit, they just can't add more.
8. **Plan invoices**: everything to collect (the menu shows how many). Renewal invoices are made by themselves 3 days before the period ends. When the owner taps "I have paid", you get their screenshot on Telegram and here. Check your ABA account, then **Confirm payment** (method and reference): the upgrade or renewal applies at once. **Void** with a reason if it is wrong. Nothing is ever deleted.
9. **Terms and conditions**: the public page `/terms` (link in every footer). Owners agree at sign-up and again before every plan change; each agreement is saved (who, when, which version, what they bought) and the Restaurants list shows the latest in **Terms**. To change the terms, edit `frontend/src/lib/terms.ts` and set the same new date in `TERMS_VERSION` (backend `.env`); owners are asked again at their next plan change. The text is a plain-language draft: have it checked by someone who knows Cambodian law.
10. **Late payments**: 3 days after the due date an unpaid renewal turns that restaurant's back office **read-only**: they can't change anything except paying on Your plan. Orders, staff screens and QR codes keep working, so their guests are never affected. Confirming the payment unlocks it. To stop the shop completely, set it to Suspended.
11. **Telegram group**: new restaurants, upgrade requests, downgrades, invoices to collect, payments sent, payments confirmed, voids and late payments, each with the restaurant's phone and Telegram so you can contact them. Set the group in `backend/.env`: `TELEGRAM_BOT_TOKEN` and `PLATFORM_TELEGRAM_CHAT_ID` (the bot must be in the group). The scheduler (`php artisan schedule:work`, opened by start.bat) must run for renewals and late checks.
12. **Block a person**: Users → Block (abuse, lost phone, unpaid). They are signed out everywhere and can't sign in until you Unblock them.

## Owner: first-day setup

*/office/{restaurant}*

About 30 minutes for a small café. The dashboard (**Today**) shows a checklist **Get ready to take QR orders**: six steps in order (Restaurant details, Branch, Menu, Tables & QR codes, Staff logins, First order). Each step opens the right screen, the next one is highlighted, and the list disappears once everything is done.

**Finding your way**: the menu on the left follows the day: **Today** (dashboard), **Sales** (Orders, Daily sales, Cash shifts, Guest feedback, Compare branches), **Menu**, **Stock**, **Setup** (Restaurant settings, Branches, Tables & QR codes, Staff), **Account** (Your plan). Press **Ctrl+K** (Cmd+K on a Mac) to search. Long forms are split into tabs (e.g. a branch: Details, Printing, Screens, Location); if something is wrong when you save, the tab with the problem opens and the field is marked in red. Every save shows a short message at the top of the screen. Leaving a form with unsaved changes asks first.

1. **Register**: Sign up, then “Register your restaurant”: name, **logo** (required), short description, cover photo, **phone** (required), Telegram, first branch name, currency ($ or ៛), and tick **I agree to the Terms and conditions** (link opens the terms). The Roumdoul team gets your contacts and calls to help you set up.
2. **Restaurant settings**: Setup → Restaurant settings (also in the restaurant menu, top left). Five tabs:
   - **Profile**: name, phone, Telegram, email, short description shown on the customer menu, **Google review link** (happy guests are asked to review you on Google)
   - **Menu languages**: your **main language** (every menu name needs it) and the other languages you also write the menu in (ខ្មែរ, English, 中文). Guests pick one of these on the menu; a name you leave empty shows in the main language.
   - **Pictures**: logo, cover photo, and the **KHQR code picture** from your bank (printed on bills so customers can scan and pay)
   - **Money & tax**: currency, exchange rate (៛ per $1), VAT %, service charge %, whether prices already include VAT
   - **Alerts**: Telegram chat ID, and when stock counts as Medium / Low before its use-by date
3. **Branch**: Setup → Branches → tap the branch. Tabs:
   - **Details**: name, code, phone, address, **Business day ends at** (default 04:00): late sales count toward the evening before
   - **Printing**: receipt header and footer, print kitchen tickets automatically
   - **Screens**: use the Kitchen and Bar screens or make those items at the counter
   - **Location**: paste the Google Maps link of the shop (or tap “Use my current location” standing inside), then turn on **Only accept QR orders from inside the shop** with an allowed distance (150 m suits most shops)
4. **Areas**: Branches → Areas & menu → add Indoor, Terrace, VIP…
5. **Tables and QR codes**: Setup → Tables & QR codes → **Add many tables** (e.g. T1–T12). For each table: QR → download (SVG) → print and stick on the table. “Make new QR code” if one was copied.
6. **Menu**: In this order:
   - Menu → Categories (Coffee, Tea, Food…)
   - Menu → Option groups (Size, Sugar level, Ice, Extras, Spice level) with extra prices
   - **Set menus** (Pro and Chain): Menu → Menu items → New → **This is: A set menu**, give it a name and the set price, then the **Set** tab: add steps (e.g. *Pick a drink*, *Pick a bite*) and in each the items the guest can pick, with an extra price where one costs more (a smoothie instead of a coffee). Each picked item keeps its own choices (size, sugar), its own Kitchen / Bar screen and its own recipe. Put sets in their own category (e.g. *Sets*).
   - Menu → Menu items, in four tabs: **Item** (one name box per menu language, category, price, description per language, photo), **Settings** (which screen the ticket goes to, shown on menu, branches that sell it, code), **Options & suggestions** (option groups and **Goes well with**, up to 3 suggestions), **Recipe** (what it uses from stock)
   - **More than one branch?** Each category, option group and menu item has **Belongs to**. *Whole company* (owner only): every branch can sell it, only the owner changes it, and **Sold at** ticks the branches that sell it. *A branch*: only that branch has it and its manager can change it. Managers create items for their own branch only; they see company items but can only look at them (View). You choose it when you create the row; after that, Edit and View show it as a label and it cannot be changed. The list shows a **Belongs to** badge and filter. When a branch's own item sells well, the owner taps **⋯ → Make it a company item**, picks a company category and the branches. Recipe import (Menu items → Recipes) is owner only.
7. **What each branch sells**: Branches → Areas & menu → Menu in this branch: switch items off, set a branch-only price, or mark sold out. A branch manager can do this for company items at their branch too.
8. **Staff**: Setup → Staff → Add staff: name, email, password, role (owner, manager, cashier, kitchen, waiter), **manager PIN** for managers, and which **branches** they work at. A **manager** signs in to the same back office but sees only their branches (orders, reports, tables, staff, their branch's menu). Restaurant settings, Your plan and adding branches stay with the owner.
9. **Floor plan (optional)**: On a tablet: `/staff` → Floor plan → draw the room, place each QR table, chairs, counter, walls. The cashier then sees busy / free tables on this plan.
10. **Test before opening**: Scan a QR with your phone, order, watch it on the kitchen screen, serve it, pay it on the cashier screen, print the receipt, and check the dashboard.

## Customer

*scans the QR on the table*

No app and no login. Works on any phone browser, in Khmer, English or Chinese (the languages the restaurant chose).

1. **Scan the QR**: The menu opens with the restaurant's cover photo, logo and the table name. Tap the language button at the top to switch: with two languages it switches at once, with three it opens a short list (ខ្មែរ / English / 中文). The phone remembers the choice.
2. **Choose**: Browse categories or search. Tap an item, pick options (size, sugar…), add a note like “no onion”, set the quantity, Add to order.
3. **Set menus**: an item with a **Set** badge. Tap it, pick one item for each step (with its size, sugar…) and see how much the set saves.
4. **Goes well with**: After adding, a small pop-up may suggest a pastry or side. Tap Add or No thanks.
5. **Send the order**: Open the cart, check the total in $ and ៛, add a note for the whole order, Send order. If the shop checks location, the phone asks once to confirm the guest is inside.
6. **Follow it**: “My orders” shows Received → Preparing → Served. More rounds can be ordered any time; they join the same table visit.
7. **Call waiter / request bill**: Buttons at the top. The waiter screen shows the call until it is handled.
8. **Pay**: Pay the cashier (cash, KHQR from the printed bill, or card). The phone then shows “Paid, thank you!”.
9. **Rate the visit**: On the phone that ordered, the thank-you screen asks for 1–5 stars and an optional comment. 4–5 stars: a **Review us on Google** button (if the restaurant set its link). 1–3 stars: the comment goes only to the restaurant. Only phones that were at the table can rate, once per bill, within 6 hours.

## Kitchen and bar

*/staff → Kitchen*

A tablet or TV by the kitchen and another at the bar. Food goes to Kitchen, drinks to Bar (set on each menu item).

1. **Sign in**: `/staff` with the email and password from the manager, then pick Kitchen (or Bar, or All).
2. **Turn on sound**: Tap “Turn on sound” once so new orders chime.
3. **New order arrives**: Card shows table, order number, items with options and notes, and a timer (amber after 10 min, red after 15).
4. **Start → Ready**: Tap Start when cooking begins and Ready when it is done. That's the last tap: the order counts as served and moves to **Done** for 10 minutes. The waiter and the customer see it straight away. Tapped Ready on the wrong order? Tap **Undo** on its Done card: it goes back to Preparing.
5. **Print a ticket**: Printer button on a card, or turn on automatic kitchen tickets in the branch settings.

## Waiter

*/staff → Waiter* (**view only** for waiters)

A phone in the waiter's pocket. Waiters **see** everything below but change nothing: they can't take orders, clear calls, mark items sold out or move orders. The leader (Manage order → **Calls**) and the cashier clear calls; owners, managers and cashiers can also use the buttons on this screen.

1. **Tables tab**: Three lists: **Calls** (calling waiter / wants the bill) → Done; **Just ready** (food finished in the last 10 minutes: take it to the table, no tap needed); **Being prepared** to answer “where is my food?”.
2. **Take an order for a guest**: done by the leader on **Manage order** (or the cashier). Waiters tell the leader what the guest wants.
3. **Sold out**: Sold out tab: tap an item to mark it sold out for today; customers can't order it anymore. Tap again when it's back.

## Leader (busy times)

*/staff → Manage order* (owners and managers)

A tablet or laptop for the shift leader. One screen to look after a table from order to payment.

0. **Calls**: the **Calls** button (orange with a count when a table calls) lists “Calling waiter” and “Wants the bill”. **Open table** jumps to it; **Done** clears the call. Tables that are calling show a bell on the table list. Bill calls also clear by themselves when the bill is paid.
1. **Pick the table**: Search by table name, area, “busy” or “free”. Busy tables are green (orange when they asked for the bill) and show what they still owe.
2. **Four parts on one screen**: New order, Kitchen, Bar and Cashier. On a big screen (at least 1280 × 820) you see all four: New order fills the left half from top to bottom, Kitchen and Bar sit side by side on the top right, Cashier below them; on a laptop, phone or tablet they are tabs at the top. Nothing scrolls: each part has its own search box and shows as many items as fit, with pages for the rest.
3. **New order**: Search the menu or pick a category. **Quick order** (under the categories, always there, also while you search or pick a category) has the same best sellers with their usual choices as the New order screen: one tap adds them. Items without choices go into the order in one tap; items with choices open a small form. Send. Switching tables keeps a half-typed order (a dot on the table shows unsent items).
4. **Kitchen / Bar**: This table's tickets, or tap **All tables** to see the whole queue. Search by table, order number or item. Start → Ready. Ready is the last step, so finished orders leave the list; a bar with **Undo** stays for 15 seconds in case it was the wrong order. Sent a wrong order (wrong item or table)? Tap **Cancel** on it while it is New or Preparing, pick or type a reason, and the whole order comes off the bill. If it is **Preparing**, also answer **Was it already made?**: **Not yet** puts the ingredients back in stock, **Already made** counts them as waste. Not possible once the table has paid: refund on the Cashier screen first.
5. **Cashier**: The table's bill with every item, total and what is left to pay. Tap **Cash**, **KHQR** or **Card** to open the payment window (KHQR shows the restaurant's QR for the guest to scan), take the payment, check the **Confirm payment** summary and tap Confirm. **Discount** (same row) needs a manager PIN and a reason; tap × on a discount to remove it (PIN again) (when it is fully paid, tap **Print receipt** in the green Paid box). An orange note warns when an order is still being made; you can still take payment and print the bill or receipt. A shift must be open (start it on the Cashier screen). Discounts, voids and refunds stay on the Cashier screen.

## History

*/staff → History* (everyone; also a History button on the Cashier and Manage order screens)

1. **Pick the day**: Today is shown first. Cashiers, waiters and kitchen see today and yesterday; owners and managers can pick any day (older reports: back office).
2. **Bills** (owners, managers, cashiers): every bill of the day with table, time, how it was paid and the total, plus Paid / Open / Void counts. Search by bill number, table or item. Tap a bill to see its orders, discounts, payments (who took them, refunds) and **Print receipt again**.
3. **Orders** (everyone): every order of the day, including cancelled ones with the reason and who cancelled. Search by order number, table, item or reason; filter In progress / Done / Cancelled.
4. History only shows; to change a bill (discount, void, refund) use the Cashier screen.

## Cashier

*/staff → Cashier*

A tablet or laptop at the counter, with an 80 mm receipt printer.

1. **Start shift**: Count the drawer in dollars and riel and enter it. Payments are only possible while a shift is open.
2. **Tables**: Grid or floor plan: free / busy tables, amount so far, and a badge when a table wants the bill.
3. **Open the bill**: Tap a table: orders, subtotal, service, VAT, total in $ and ៛. **Print bill for the table** (includes your KHQR picture).
4. **Discount (if needed)**: Apply discount (% or $). A manager types their PIN and a reason; it's saved in the history.
5. **Take payment** (you always get a **Confirm payment** summary first: amount, change, and whether the bill becomes fully paid; KHQR shows the restaurant's QR picture, uploaded in the back office restaurant profile): If an order on the bill is still being made, an orange note says which (e.g. “Order #10 is still being made”). Paying first is fine (common in cafés): the order still goes to the kitchen and finishes when it is marked Ready. Cash: enter what the customer gave in $ or ៛; change is calculated. KHQR or card: enter the amount (and the bank reference if you like). Part cash, part KHQR is fine.
6. **Done**: When fully paid, the table becomes free and the customer's phone says thank you. Print receipt.
7. **Mistakes**: Void bill (nothing paid yet) or Refund a payment: manager PIN and reason required.
8. **Cash in / out**: Shift → Cash in or out with a reason (e.g. ice delivery, more small notes).
9. **Close shift**: Count the drawer without seeing the expected amount (blind count). The difference is saved and shown to the owner.
10. **Orders without the Kitchen or Bar screen**: if the owner switched a screen off for the branch (back office → Setup → Branches → Screens tab), or an item is set to **No preparation**, those items skip the screens and are made at the counter. An order with nothing for a screen goes straight to the bill marked **At counter** (stock is still taken). Wrong item? Open the bill, tap **Cancel** on that order, pick a reason and answer **Was it already made?** (Not yet = back in stock, Already made = waste). Possible until money is taken; after that, refund.
11. **Type in an order** (*/staff → New order*, owners, managers, cashiers): Pick the table, or **Sale** at the top for walk-in and takeaway guests. Every branch has Sale (made by the system, no QR code, not in the back office Tables list). After **Send** on Sale the screen stays on Sale and shows **Sent, not paid yet** with **Take payment**: it opens the same bill as the Cashier screen (cash, KHQR, card, discount, receipt). Once paid, Sale is free for the next guest. Items sent before paying join the same bill, so take payment before serving the next guest. On a normal table, Send goes back to the table list. On a tablet or laptop the screen has three columns: **menu** (search, category tabs, items), **choices** for the item you tapped, and the **order** with the Send button. **Quick order** (top of the menu) is two rows of best sellers with the choices guests usually pick (e.g. Iced Khmer coffee · Small · Normal sugar); one tap puts it straight into the order. Row 1: the 3 best sellers of the last 3 months, then the 2 best of the last 30 days. Row 2: 2 best of the last 14 days, 1 of the last 7 days, 2 of yesterday and today. Each button has a small tag (3 months, 30 days, 14 days, 7 days, Today) and nothing shows twice. It stays pinned at the top while you scroll, search or pick a category. A new café sees menu items with their default choices until it has sales. The **+** on any item also adds it with its usual choices. Tapping the item itself shows its choices in the middle column; tap **Add**. Items without choices go in with one tap. Type a few letters and press Enter to add the first match. On a phone, choices open in a sheet and the order sits at the bottom.

## Stock

*/staff → Stock (stock keepers, managers, owners; cashiers and kitchen for daily work) · /office → Stock (owner: view only)*

Stock goes down by itself when guests order, and back up if an order is cancelled before it was made (cancelled after it was made = waste). Needs a plan with **Stock** (otherwise the pages show "Locked"). **Staff do all the stock work on the staff screen; the owner only watches in the back office.** No manager PIN is needed (who may do what will come from owner-set permissions later).

The staff Stock screen has four tabs: **Stock** (daily work), **Items** and **Suppliers** (stock keepers, managers, owners only) and **History**.

**Setup (stock keeper or manager, once)**

1. **Items → New item**: name, group, usual supplier. **Smallest unit** = what recipes use (g, ml or pcs are suggested, but you can type any unit, e.g. slice, sheet, ស្លឹក). Tap **Add a unit** for how you buy and count, smallest first: *1 bottle holds 1000 ml*, then *1 box holds 12 bottle*. Tick **Used when buying** on the unit you order in. kg, L and dozen fill in their size by themselves. The smallest unit can't change once stock has moved.
2. **Minimum to keep**: below it the item shows in the Medium alert tab, below twice in Low.
3. **Has a use-by date** + **Usually keeps (days)**: the use-by date fills in at every stock in.
4. **Not in use (hide)**: hides an item everywhere. Items are never deleted, so history stays complete. An item still in a menu recipe can't be hidden: the owner takes it out of those recipes first (back office > Menu items).
5. **Suppliers → New supplier**: name, contact, phone, Telegram. **Stopped buying** hides one from stock in.
6. Lots of items? **Items → Excel**: export the items, fill them in Excel, import them back. Units are written like `bottle=1000; box=12 bottle (buy)`. A whole delivery can be imported the same way.
7. Items and suppliers are shared by every branch; each branch keeps its own amounts.

**Owner setup (back office, once)**

1. **Menu → Menu items → edit → Recipe tab**: what ONE of the item uses, in any unit (30 ml milk, 1 cup, or 1 bottle). The cost of one and its % of the price show underneath. Lots of recipes? **Menu items → Recipes → Export / Import recipes**.
2. **Menu → Option groups → each choice → Uses from stock**: what a choice adds ("Extra shot" 18 g beans), only on one item if needed ("Large" on Iced latte: 60 ml milk), or a swap (**Instead of**: oat milk instead of fresh milk).
3. Give the person who receives deliveries the **Stock keeper** role on the Staff page. They only see the Stock screen.

**Every day (staff screen /staff → Stock)**

1. **Stock in**: tap the supplier: their last delivery fills in. Fix the amounts, cost and use-by dates (bought it in a unit the item does not have yet, like a gallon or a carton? Tap **+ Unit** next to the units: "1 carton holds 6 bottle"), **Add to stock**, then **Print labels** and stick one on each item.
2. **Use first**: each item card says which batch to take first. Labels show the same batch code.
3. **Waste**: item, amount, reason (expired, spilled, staff drink...). Expired batches have a **Throw away** button in the alerts.
4. **Count**: type what is on the shelf in any mix of units (2 box + 3 bottle + 250 ml).
5. **Alerts**: High (expired, out of stock), Medium (expires soon, below minimum), Low (expires within a week, running low). Days are set in the restaurant profile (**Stock alerts**).
6. **History**: every change at this branch (sale, stock in, waste, count, cancelled order) with who did it; filter by item, type and dates.

**Owner checks (/office → Stock, view only)**: **Stock dashboard**: stock value, used by sales, food cost %, waste, deliveries and count differences, each against the period before; daily use chart; most used items; the same alert tabs. **Stock movements** lists every change with who did it. **Export** gives Excel or CSV.

## Owner: every day

*/office dashboard · phone Telegram*

What to check and where.

1. **Telegram**: Every new order arrives in your chat; a sales summary arrives after each branch's business day ends.
2. **Dashboard**: Sales today, last 7 days, payment methods, best sellers, and what is still missing in setup.
3. **Sales → Orders**: Every order with status and times. Cancel with a reason if needed (an order being prepared also asks whether it was already made).
4. **Sales → Daily sales**: One row per branch per business day. **Export** orders, payments or items sold as a CSV file that opens in Excel (Khmer included).
5. **Sales → Guest feedback**: stars and comments after paying, newest first, with the average for the last 7 days (up or down on the week before) and how many unhappy guests (1–3 stars). Filter by stars or branch. 1–3 stars also arrive in your Telegram chat right away, so you can make it right.
6. **Sales → Compare branches** (Chain plan, shown when you have two or more branches): every branch side by side for the last 7, 30 or 90 days: sales and the change on the period before, paid bills, average bill, cancelled orders, discounts, best seller; the best sellers of each branch; and a **busy hours** grid (darker = more orders) per day and hour, to plan staff.
7. **Sales → Cash shifts**: Who opened and closed the drawer, expected vs counted cash, differences, cash in / out. **View** shows the four numbers on top (expected, counted, difference in red when short, takings), then the drawer as a statement (opening + cash received − change ± cash in/out − refunds = expected, dollars and riel side by side), takings by method, and every cash in / out with its reason (searchable when there are many).
8. **Menu changes**: Edit prices, photos and availability any time; customers see changes on their next scan.
9. **Your plan** (owners only; Account → Your plan): your plan, price and **Paid until**. A yellow bar at the top of every page shows when a payment is due, red when it is late.
   - **To pay**: scan Roumdoul's ABA / KHQR shown there, then tap **I have paid** and add the screenshot. Roumdoul confirms, usually the same day.
   - **Change plan**: pick a plan and monthly / yearly and see the price. Under **Before you confirm** the window repeats the key terms of that change (what you pay now, refunds, renewal, late payment); tick **I agree** and press **Confirm**. Upgrade: pay only the difference for the days left; it starts once Roumdoul confirms the payment. Downgrade: starts at your next renewal, no refund (**Keep my plan** cancels it). For pay-per-order plans, call Roumdoul.
   - **Late payment**: 3 days after the due date the back office becomes read-only until you pay. Orders, staff screens and QR codes keep working.
   - **Locked features**: things your plan doesn't include show a yellow **Locked: not in your plan** box with the plan that has it and a **See plans** button (printing settings, CSV export, Telegram alerts, "Goes well with", recipes, set menus, guest feedback, Compare branches). Staff and guests simply don't see them. Upgrade and they come back with everything you set before.

## When something goes wrong

### The QR shows “This QR code is not active”

The table, branch or restaurant is switched off, the trial ended, or the QR was replaced with a new one. Check Tables & QR codes and the restaurant status.

### A customer can't order: “Outside the shop” or location blocked

The branch only takes orders from inside. The guest must allow location for the page. GPS inside buildings can be off by 50 m, so keep the allowed distance at 150 m or more. A waiter can always type the order on New order.

### Screens don't update by themselves

The live updates window (reverb) isn't running. Screens still refresh every few seconds; restart start.bat to get instant updates.

### The print dialog appears every time

Start Chrome on the kitchen / cashier computer with `--kiosk-printing` and set the 80 mm printer as default.

### Telegram messages don't arrive

Set `TELEGRAM_BOT_TOKEN` in backend/.env, add the bot to your group, put the group chat ID in Restaurant settings, and keep the scheduler window open for day-end summaries. The restaurant's plan must include Telegram alerts. If a group was turned into a "supergroup" it gets a new ID (starting with -100): messages still go there, and `storage/logs/laravel.log` says which ID to set. Same for the Roumdoul team group (`PLATFORM_TELEGRAM_CHAT_ID`).

### The back office says "Read-only"

A plan payment is more than 3 days late. The owner pays on **Your plan** (I have paid + screenshot); once Roumdoul confirms it in /admin > Plan invoices, everything unlocks. Orders and staff screens were never stopped.

### There is no Print button on the staff screens

Printing is not in the restaurant's plan. The owner can upgrade on **Your plan**.

### Someone can't sign in

A wrong email or password always shows the same short message. With the **right** password, the sign-in page says why they can't come in and who can fix it:

| Message | Who unblocks it |
|---|---|
| "This account is blocked" | Roumdoul: /admin → Users → Unblock |
| "Your access to … is switched off" | The restaurant owner or a manager: Staff page → turn **Active** back on |
| "You are not given any branch yet" | Owner or manager: Staff → edit → tick their branch |
| "… is paused" / "free trial has ended" / "… is closed" | Roumdoul: /admin → Restaurants → set status to Active (or a new trial end date) |
| "This account is for the staff screens" | Nothing to fix: kitchen / waiter / cashier accounts sign in at /staff, not /office |
| "cannot open the Roumdoul admin" | Nothing to fix: owners sign in at /office |
| "Too many attempts" | Nobody: wait one minute |

Blocking in /admin → Users signs the person out of every screen at once. A restaurant can only switch people on or off for **its own** restaurant; it can't block or unblock a whole account.

### A manager forgot their PIN

Owner: Setup → Staff → edit that person → type a new Manager PIN.

### XAMPP MySQL stops with “shutdown unexpectedly”

Stop XAMPP, rename `C:\xampp\mysql\data` to `data_old`, create a new `data` folder, copy everything from `C:\xampp\mysql\backup` into it, then copy your `roumdoul_order` database folder back from data\_old.

### Stock looks wrong

Tap the item on the staff Stock screen, or use the **History** tab (owners: **Stock movements** in the back office): every change is listed with the order, batch and person. Common causes: no recipe on a menu item (nothing is taken out), a recipe typed in the wrong unit (1 bottle instead of 1 ml), or a delivery not entered. Fix the recipe, then **Count** the item once to set it right. Stock below zero means sales came before the delivery was entered; the next stock in covers it.

### Numbers in a report look wrong

Reports are copies. Run `php artisan reports:rebuild` (optionally with a date) to recompute them from the bills and payments.

### First login on a real server

Do not use `--seed` on a server: it adds the demo café and logins with the password `password`. Instead run:

1. `php artisan migrate --force`
2. `php artisan db:seed --class=PlanSeeder --force` (the plans only)
3. `php artisan admin:create`: asks for your email, name and password and makes you a platform admin (`/admin`).

Forgot the password? Run `php artisan admin:create` again with the same email to set a new one.
