# La Rose Noire Passion

Ordering, POS, inventory and scheduling for **Passion**, the training café of the La Rose Noire Foundation. Customers order online for dine in, pick up or delivery (inside the La Rose Noire compound or anywhere in Pampanga) and chat with the café about each order. Scholars run the order board, the POS, batch inventory and the café schedule. Supervisors (the trainers) grade shifts, build the home page, manage the menu and read the analytics; admins manage stations, users and settings.

This is the **mock build**: real PHP pages, logins, roles and forms running on demo data stored in a JSON file, so it works on XAMPP without a database. The SQL Server scripts, ERD and data dictionary describe the same 42 tables.

## Install with XAMPP

1. Delete or rename your old `C:\xampp\htdocs\asencio_projects\lrn-passion` folder. **Replace, don't merge**: v2 removed and renamed many files.
2. Unzip this file into `C:\xampp\htdocs\asencio_projects\`. You should end up with `asencio_projects\lrn-passion\index.php` (not `lrn-passion\lrn-passion`).
3. Start **Apache** in the XAMPP Control Panel. MySQL is not needed.
4. Open <http://localhost/asencio_projects/lrn-passion/>.

Every demo account uses the password **`passion123`**; type the e-mail and password on the sign-in page.

| Account | E-mail | Roles | Try |
|---|---|---|---|
| Customer | `customer@passion.test` | Customer | Order page, cart wizard, LRN map delivery, PayMongo, My orders, chat, rating |
| New customer | `grace.yu@mail.test` | Customer | A first order |
| Scholar | `staff@passion.test` | Customer + Staff | Orders board, POS, Inventory, Schedule, View my schedule |
| Supervisor | `supervisor@passion.test` | Supervisor | Today, Analytics, Order history, Inventory, Schedule & grades, Home page, Menu, Archive (menu and home page items) |
| Admin | `admin@passion.test` | Admin | Manage stations, Manage Users, Settings, Activity log, Archive (stations and accounts) |
| Admin | `superadmin@passion.test`, `trainer@passion.test` | Admin | Same as admin |
| Staff + Admin | `bea.navarro@passion.test` | Staff + Admin | The counter pages and the Admin pages |

Tip: open the customer in one browser and the scholar in another (or a private window). A new online order appears on the Orders board within a few seconds, and chat messages go both ways.

## Roles and pages

One account can hold several roles (role stacking). The navigation panel on the left lists the pages of every role the account has; its burger button shrinks it to icons, and on phones it becomes a slide-in menu.

| Role | Pages |
|---|---|
| Customer | **Order** (featured first, then categories; cart pop-up that continues into the ordering wizard), **My orders** (cards with progress, order details with chat, Rate), My account |
| Staff | **Orders** board, **POS** (walk-in and phone orders through the same wizard), **Order history**, **Inventory** (batches with expiry dates), **Schedule** (café calendar and View my schedule) |
| Supervisor | Runs the café day to day, in the **Supervise** section: **Order history**, **Inventory**, **Today**, **Analytics**, **Schedule & grades**, **Manage Home Page**, **Manage Menu**, **Archive** (menu and home page items) |
| Admin | Sets Passion up, in the **Admin** section: **Manage stations**, **Manage Users**, **Settings**, **Activity log**, **Archive** (stations and accounts) |

Signing in or tapping **Order online** goes to the Order page for customers, Today for supervisors, the POS for staff, and Manage Users for admin-only accounts. Customers create their own accounts; admins create Staff, Supervisor and Admin accounts, or add those roles to an existing customer, on **Manage Users**. Both supervisors and admins open the **Archive** page, and each sees only its own things (`archive_role()` in `includes/actions.php`). A link to a page the account can't open is left out (for example, Today's link to the Orders board for a supervisor without the Staff role). Page access is defined in `PAGES` in `auth/auth.php`; on a database made before the split, run `database/add-supervisor-role.sql` once.

## Orders

**Order placed → Preparing → Out for delivery / Ready for pickup / Ready to serve → Complete → Rated** (rating is optional). Orders can also be **Cancelled**: by the customer while still *Order placed*, by staff until it is ready (with a reason the customer sees). Cancelled orders put their pieces back in stock.

- **Cash**: the order is placed right away; for pickup and delivery the payment is collected when the order is handed over (the order pop-up on the board reminds the scholar how much to collect).
- **PayMongo**: the order waits as *Waiting for payment* and becomes *Order placed* only when PayMongo confirms the payment.
- **Delivery inside La Rose Noire**: the customer picks a building on the compound map, then a room pin, and types the department. The building and room drop-downs and the map always match. Free by default.
- **Delivery in Pampanga**: a Google map pin, checked to be inside Pampanga. ₱49 by default, with a minimum order. Fees and switches are in **Settings**. The cart shows every delivery fee before checkout, and how much more is needed to reach the Pampanga minimum.
- **Runner**: when staff send a delivery out (button or drag), they pick who takes it; people on the Runner station today come first, then those on duty. The customer sees "Out for delivery · with Bea" on the order, its card and the notification. Only staff mark an order delivered.
- **Order again**: on a past order (the card or the order page) puts the same items, sizes and add-ons back in the cart, as they are on today's menu; anything unavailable today is skipped and named.
- **Order alerts**: while a customer has Passion open, their page checks for news every 15 seconds (a minute in the background). A change of status or a new chat message plays a short chime (switch it off in the bell menu), shows a toast and updates the bell; with **Turn on order alerts** allowed, a system notification also appears when the tab is in the background. System notifications need `https` or `localhost`.
- **Favorites**: hovering a menu card shows a star at its top right; starring moves the item into a **Favorites** group at the top of the menu (saved to the account in `customer_favorites`), and un-starring puts it back in its category.
- **Added to cart**: adding an item shows a small bubble beside **Cart** in the side panel with the item's photo and how many were added ("2×"); on phones it shows above the cart bar.
- **Opening hours and closed days**: Settings → Opening hours has the usual opening days, one opening and closing time, and a calendar: click a date to choose the kind of day: **closed all day**, a **half day** with its own hours, or **open** on a usual day off, plus a reason (Private event, Holiday, Staff training, Maintenance, Other) and a note customers see, like *Birthday booking in the afternoon*. Each change adds a new row and archives the old one. On a half day customers see the shorter hours, and orders after closing wait for the next opening. While the café is closed, customers see when it opens next and can still order ahead; those orders wait on the board as *Starts tomorrow at 7:00 AM* and their age counts from the opening.
- **Orders board**: four columns (Order placed, Preparing, Ready / out for delivery, Done today), each scrolling on its own. A ticket shows only the order number, how long ago it came in and a chat button with the unread count; clicking the ticket opens the whole order in a pop-up with the next step, cancel, receipt, chat and the items.
- **Order history**: every finished order (complete, rated or cancelled) from online and the POS, newest first and grouped by day, one card each with the time, type, who rang it up, items, payment and total. Filter by dates, online or POS, order type, outcome, or search by number, name or phone; the totals for the filter show at the top. A card opens the same order pop-up.
- **Chat**: each order has a text chat between the customer and any number of staff, saved with the order. Customers open it from the chat button on an order in **My orders** (on the card or on the order itself), which pops the chat up with an unread count on the button. Staff open the same pop-up chat from the chat button on a ticket on the board, or from the order pop-up on the board or in Order history.
- **Items baked from frozen** show *Baked to order · about 25 min* (the product's bake minutes) on the menu card.
- **Receipts**: every order has a PDF receipt (*Receipt* to view it, the download button to save it). Customers get them from **My orders** and the order-placed screen; staff from the order pop-up (board and Order history) and the POS after ringing up, as a *staff copy* that also shows who printed it. Paid orders say *Receipt*, unpaid ones *Order summary*, cancelled ones *Cancelled order*; all are marked as not an official receipt. The PDF is drawn by `includes/receipt.php` with the small writer in `includes/pdf.php`, using the fonts in `assets/pdf/` (made by `tools/pdf_assets.py`, which also adds the peso sign DM Sans lacks).

## Inventory

Food made ahead (pastries, and cooked food like rice meals) is stocked in **batches** with expiry dates. Made-to-order items (drinks) are limited by their **ingredients** instead: each has a recipe of key ingredients on **Manage Menu**, so it sells out by itself when one of them runs out. Staff can still switch any item off for the day.

| Stock | Customers see |
|---|---|
| Ready pieces that have not expired | **Available** |
| Only frozen pieces | **Takes longer** (baked to order, plus the product's bake minutes) |
| Nothing left, or switched off today | **Unavailable**: gray photo and "(Unavailable)" |

Orders take ready stock first (soonest expiry), then frozen pieces, and the order pop-up on the board says "Bake N from frozen" next to the item. On **Inventory** staff log a batch (into the freezer or ready), bake pieces from a frozen batch into a new ready batch, write off wasted or expired pieces, correct a count, and archive used-up batches. Every change is a movement in **Stock movements**.

**Ingredients** (the Ingredients tab on Inventory):

- Supervisors add ingredients (name, unit g / ml / pcs, low level, starting stock); staff **Restock** when a delivery comes in, **Count** at closing, and **Write off** what spilled or spoiled (count and write-off need a reason). Each change is logged in the ingredient log.
- A recipe line says how much of an ingredient one serving uses, for every size or for one size (a 16 oz drink uses a 16 oz cup). Recipes cover the key ingredients only; an item without a recipe is not counted.
- An add-on choice can use an ingredient too (Oat milk uses 200 ml of oat milk), set on the choice in the add-on group.
- Placing an order uses up the ingredients of every made-to-order line; cancelling gives them back. The cart checks all lines together, so a latte and a mocha can't both take the last cup. Customers see "Only N left" when five or fewer servings remain, and the item turns unavailable at zero.
- Rice meals and other cooked food go **In batches**: log each cook as a ready batch with a life span of a few hours.
- On a database made before this, run `database/add-ingredient-stock.sql` once.

## Schedule and grades

The café schedule shows the week with days as columns and staff as rows; each cell has the shift and the day's stations (a scholar can have several). **View my schedule** shows only your week, your grades and training progress. On **Schedule & grades** supervisors click an empty day to assign a shift and stations or mark leave, click a day to change it, and press **Rate** on a finished shift to give a 0–100 grade with remarks. Days on leave have no Rate button.

**Grade summary.** On **Schedule & grades**, click a staff member's name to open their grade summary: average (with the café's average for the same filters), graded shifts, highest and lowest, how the grades spread across 90–100 / 80–89 / 70–79 / below 70, the average per month (click a month to open it day by day), averages per station and per shift, and every graded shift with its remarks; **Change** beside a date edits that grade (the grade pill on the week grid does the same, and every change is in the Activity log). Filter by **All time**, **By month** (arrows or the month list) or a **Date range**, and by station and shift. The numbers come from `staff_grade_summary()` in `includes/queries.php` (`api/schedule.php`, action `summary`, supervisors only). It only reads data, so no database change is needed.

**Automatic days.** Each day (today or later) has an **Automatic** tick box under its date. Ticked, the day is filled from everyone's last work day before it (days off and leave are skipped, up to two weeks back): the same shift, and each station moves one step along the rotation, in the order of the stations list (Barista bar → Cashier → Oven & bread → … → back to the first). If that leaves a station empty on a shift while another station has two or more people, the one who worked the empty station longest ago moves to it. Duties set by hand that day, people on leave, people taken off the day and graded shifts stay as they are; duties filled in this way show an **Auto** tag, and changing one by hand makes it a hand-set duty. When an earlier day changes, the Automatic days after it are planned again in order. Unticking a day keeps its duties for you to change. Past days can't be switched. The logic is `apply_auto_day()` in `includes/actions.php`; the ticked days are kept in `schedule_days`. On a database made before this feature, run `database/add-automatic-schedule.sql` once.

**Stations.** On **Manage stations** (Admin; an account that is also a Supervisor gets a **Stations** button on Schedule & grades) admins add a station, edit its name, short label (for small schedule cells), color and description, and move it up or down; the list order is the Automatic rotation. **Archive** hides a station and it can be restored from **Archive**; **Delete** removes it for good (kept as a record). Past shifts always keep their stations; Automatic days are planned again when stations change, and anyone whose last station was archived moves on to the next one in the rotation. The schedule needs at least one station in use. The logic is `save_station()`, `move_station()` and `stations_admin()` in `includes/actions.php` (`api/stations.php`; archive and delete go through `api/archive.php`). On a database made before this feature, run `database/add-station-management.sql` once.

## Home page builder

**Home page** lists the sections in page order with a live preview at desktop, tablet and phone width. Sections: Carousel, Featured products, Full menu, About us, Events, Visit us, Reviews, Gallery and How to order, **one of each**. Each has ready-made designs (for example Featured: two large, three cards, four cards, spotlight, six small). Inside each section you manage its content:

- **Carousel** slides: photo, video (upload an MP4/WebM or paste a YouTube or MP4 link) or a product, with up to three buttons, an animation (fade, slide, zoom, slow pan), text position, shade and seconds on screen.
- **Featured products**: pick products, give each a tagline and import your own photo. They also lead the customer Order page.
- **Full menu**: only the design changes; the items come from **Menu** and availability from **Inventory**.
- **How to order** (optional): 2 to 6 steps, each with an icon, a title and a short line, in three designs (numbered cards, connected path, heading beside a list), plus a button that opens the menu for ordering (guests sign in first; leave the button text empty to hide it). It starts with four steps written from the real ordering flow. Its anchor is `#how-to-order`, and it appears in the header links. On a database made before this section existed, run `database/add-how-to-order.sql` once.
- **About us** (story, photo, three numbers), **Events** (past events hide themselves unless **Also show recent past events** is ticked; then the latest ones follow the upcoming ones as news, marked Past event; links to other sites open in a new tab), **Gallery** photos, **Reviews** (from customers who allowed it when rating), **Visit us** (hours and address from **Settings**).

Uploads are saved as files in the **`uploads/`** folder of the project (for example `uploads/latte-art-261201-153012-a1b2c3.jpg`), and the database keeps only that path. The web server must be able to write to it; the folder's `.htaccess` stops any script in it from running. New uploads are ignored by Git, so photos people upload on the test server never end up in the repository; back the folder up together with the database. Photos can be up to 8 MB and videos up to 40 MB; for videos raise `upload_max_filesize` and `post_max_size` in `C:\xampp\php\php.ini` to at least `50M` and restart Apache.

## Motion

Pages fade between each other (Chrome and Edge cross-fade the content while the side menu stays still), page content arrives in a short cascade, pop-ups pop in and shrink away when closed, toasts slide in and out, drop-downs and the phone menu glide open, cards lift on hover, charts grow in and dashboard numbers count up. On the landing page, header links glide down to their section (stopping below the sticky header) and sections float up as you scroll. Everything is in `styles/motion.css` and the motion block of `scripts/app.js`, and all of it is switched off when the visitor's device is set to reduce motion.

## Input rules

Names can only have letters (ñ and accents included), spaces, hyphens, apostrophes and periods, with at least 2 letters and no numbers. E-mails must look like name@example.com. Mobile numbers must be Philippine mobiles (0917 555 0100, +63 917 555 0100 also accepted) and are saved as `0917 555 0100`; the café's own phone may also be a landline with its area code. Delivery addresses need a house number and street, scholar IDs only letters, numbers and dashes, and social links a full web address. The server checks these in `clean_name()`, `clean_email()` and `clean_phone()` (`includes/actions.php`); the pages check the same rules as you type (`data-check` on a field, `App.checkFields()` in `scripts/app.js`) and won't submit until they pass.

## Nothing is deleted

**Nothing is deleted (soft delete).** Deleting something sets `archived_at`: it disappears from the interface and stays in the database as inactive, with its history. It is never brought back: adding the same thing again (a category with the same name, a product with the same code, a role given back, a station put back on a duty, a home page section, a starred product) adds a **new row with a new id**, so the database can hold two rows of the same thing with different ids. That's why the "only one" rules (one account per e-mail, one category per name, …) are filtered unique indexes that count only rows in use (`WHERE archived_at IS NULL`). Taking a product off the menu for a while is different: **Switch off** (`is_available`) changes the same row and can be switched back on; for accounts, the status Inactive or Suspended does the same. The **Activity log** records every change with before and after values.

## Google Maps (delivery pins)

Without a key, the delivery step shows a list of Pampanga's 22 cities and towns plus an address field (the server still checks a box around the province). To turn on the live map:

1. In Google Cloud, enable **Maps JavaScript API**, **Geocoding API** and **Places API (New)** (not the legacy "Places API": projects made after March 2025 can't use it), and create an API key restricted to those three APIs and to your site (`http://localhost/*` and `http://127.0.0.1/*` now, the test server's address later).
2. Add `define('GOOGLE_MAPS_API_KEY', 'AIza...');` to `connection/config_staging.php` (never to `config.php`, which goes to GitHub).
3. **Settings → Connections** then shows Google Maps as Connected.

The map then centers on the café, lets customers search a place (Google's `PlaceAutocompleteElement`) or drop a pin, and refuses pins whose address is outside Pampanga. If Google rejects the key (wrong key, an API not enabled, or the site not in the key's allowed websites), the delivery step falls back to the town list and says why. A **Maps Demo Key** (no billing, for testing only) also works: if Google refuses the address lookup, the pin is checked against the Pampanga box instead, the nearest town is filled in, and the customer types the street and landmark. Before going live, switch to a normal key with billing.

## Receipt e-mails (Gmail)

When staff move an order to **Complete** (served, picked up or delivered), the customer gets the receipt by e-mail: a short summary with the PDF receipt attached, sent to the e-mail on their account. Walk-in POS orders have no account, so they get none. The e-mail is sent after the order is saved, so a failed e-mail never undoes the step; staff see a note, and the Activity Log records who it went to or why it didn't.

1. On the café's Google account, turn on **2-Step Verification**, then create an app password at [myaccount.google.com/apppasswords](https://myaccount.google.com/apppasswords) (16 letters).
2. Add to `connection/config_staging.php` (never to `config.php`, which goes to GitHub):
   ```php
   $MAIL_CONFIG['gmail_address'] = 'yourcafe@gmail.com';
   $MAIL_CONFIG['app_password'] = 'abcd efgh ijkl mnop';
   ```
3. **Settings → Receipt e-mails** then shows the sending address, a switch to turn receipt e-mails off, and a **Send test** button. **Settings → Connections** shows Gmail as Connected.

**Sign-up codes.** With Gmail set up, a new customer gets a 6-digit code by e-mail after filling in the sign-up form, and the account is only made once they enter it. The code works for 10 minutes and allows 5 wrong tries; a new one can be sent every 60 seconds (5 per sign-up). Nothing is saved until the code is right: the details wait in the session with the password already hashed. Without Gmail (the demo), sign-up makes the account straight away. Accounts made by admins on Manage Users don't need a code.

The receipt e-mail is laid out like the PDF receipt (both use `receipt_parts()` in `includes/receipt.php`), with the logo from `assets/images/logo-mail.png`.

PHP sends through `smtp.gmail.com` port 465 itself (`includes/mailer.php`, no library), checking Google's certificate against `connection/cacert.pem`. The network has to allow outgoing port 465. Gmail allows about 500 e-mails a day from a personal account.

## The La Rose Noire compound map

The compound map is the aerial photo `assets/images/lrn-aerial.jpg` with two buildings, LRN 1 (the L-shaped building by the road) and LRN 2. Their clickable outlines are rows in `lrn_buildings`: `map_points` holds the outline as x,y pairs in percent of the photo, and `map_x`, `map_y`, `map_w`, `map_h` the box the map zooms to. The 21 rooms in `lrn_rooms` are **placeholders**: their pins (`pin_x`, `pin_y`, percent of the building's box) are placed at random inside each outline until the real floor plans arrive. Change them in `tools/seed.py` (`BUILDINGS`, `ROOMS`) and run `bash tools/build.sh`, or edit the tables in SQL Server. The café's building is a setting (Settings → Café details → Building) and is highlighted with a Passion marker on the home page's Visit section. The drawing is made by `lrn_map_svg()` in `components/ui.php` and `scripts/lrn-map.js`.

## PayMongo

- **Online orders** use PayMongo's hosted checkout. In this mock, `pages/customer/pay.php` stands in for PayMongo so the flow works offline; it can simulate a paid or a declined payment.
- **POS** shows a QR Ph code and waits for PayMongo. With no keys set, a test button acts as PayMongo and confirms the payment.
- **Going live**: put your keys and webhook secret in `connection/config_staging.php` (`$PAYMONGO_CONFIG`), replace the stand-in URL in `paymongo_checkout_url()` (`includes/actions.php`) with a call to `POST /v1/checkout_sessions`, and register `api/webhooks/paymongo.php` for `checkout_session.payment.paid` in the PayMongo dashboard. The webhook checks the `Paymongo-Signature` header, so it needs a public HTTPS address, not localhost. Settings → Connections shows whether keys are set.

## Demo data

`data/mock-db.json` is a snapshot of four weeks of trading. On first load it is copied to `data/runtime/` with the dates moved to today, and everything you do is saved there. To start over use **Settings → Demo data → Reset demo data**, or delete `data/runtime/mock-db.runtime.json`. When you unzip a newer version over the folder, the app notices the new snapshot and rebuilds its copy by itself (your test orders are cleared).

## SQL Server

**Table names.** Every table in SQL Server is named `<system>_<data>`: `lrnpassion_products`, `lrnpassion_users`, `lrnpassion_orders` and so on (views too: `lrnpassion_vw_daily_sales`). Use this scheme for any table you add. The PHP code and the mock data use the short name after the prefix; `sql_table('products')` in `connection/db.php` returns the real name, and the prefix is set once in `tools/model.py` (`TABLE_PREFIX`).

- `docs/erd/lrn-passion-erd.pdf`: the ERD. Page 1 is the whole database on one sheet, grouped by module; the next pages zoom into each module (with a short verb on each line). Also `lrn-passion-erd.png`, `lrn-passion-erd.svg` and one `erd-<module>.svg` per module.
- `docs/data-dictionary.md`: every table and column.
- `database/schema.sql` and `database/seed.sql`: run them in SSMS (F5), schema first.

`bash tools/build.sh` regenerates all of these from `tools/model.py`. Drawing the ERD needs Python with `playwright` and `pypdf`, Google Chrome, and `npm install elkjs` inside `tools/`; without them the build skips the ERD and keeps the current one.

**Where it lives.** The project uses only the **LRNPH_OJT** database on the company SQL Server (10.2.0.167). Its tables sit in LRNPH_OJT's Tables folder next to other projects' tables, which is why every name starts with `lrnpassion_`. `schema.sql` only ever creates or drops `lrnpassion_` tables and views.

**Connecting XAMPP to it**

1. Install the **Microsoft ODBC Driver 18 for SQL Server** (x64) on the PC that runs XAMPP.
2. Download **Microsoft Drivers for PHP for SQL Server 5.12** (5.13 no longer supports PHP 8.2). Run the download to extract it, copy `php_pdo_sqlsrv_82_ts_x64.dll` and `php_sqlsrv_82_ts_x64.dll` into `C:\xampp\php\ext`, and add to `C:\xampp\php\php.ini`:
   ```
   extension=php_pdo_sqlsrv_82_ts_x64.dll
   extension=php_sqlsrv_82_ts_x64.dll
   ```
   Restart Apache in the XAMPP Control Panel.
3. Copy `connection/config_staging.example.php` to `connection/config_staging.php` and put the `lrnph_ojt` password in it (this file is ignored by Git).
4. In SSMS, open `database/schema.sql`, make sure **LRNPH_OJT** is the database in the toolbar, press **F5**; then the same with `database/seed.sql`.
5. Check it from a Command Prompt: `C:\xampp\php\php.exe C:\xampp\htdocs\asencio_projects\lrn-passion\connection\check.php`. It tells you which step is missing, or lists the `lrnpassion_` tables with their row counts.
6. Add `define('DATA_SOURCE', 'mssql');` to `config_staging.php`. Every page then reads and saves LRNPH_OJT through `connection/sql_store.php`; remove the line to go back to the demo data.

## Folder structure

```
lrn-passion/
├── index.php              public home page (sections from the Home page builder)
├── auth/                  sign in, sign up, sign out, roles and page access (auth.php)
├── pages/customer/        order.php, orders.php (My orders + order details), pay.php (PayMongo stand-in)
├── pages/staff/           orders.php (board), history.php (order history), pos.php, inventory.php, schedule.php
├── pages/admin/           analytics, schedule (grades), stations, home (builder), menu, users, settings, activity
├── pages/account.php      profile, roles, scholar details
├── api/                   JSON endpoints (POST + CSRF): orders, pos, queue, chat, inventory, schedule,
│                          home, menu, users, settings, stations, upload, payments, webhooks/paymongo.php
├── components/            layout (app-start/end, public header/footer), order wizard, order detail, chat,
│                          board, schedule grid, home page sections, UI helpers
├── includes/              bootstrap, helpers, queries.php (reads), actions.php (writes), site_templates.php
├── scripts/               app.js, cart.js, wizard.js, chat.js, lrn-map.js, gmap.js, charts.js, home.js, pages/*.js
├── styles/                tokens.css, base.css, app.css, public.css
├── assets/                fonts, images, product photos, media (demo video)
├── uploads/               photos and videos uploaded by admins (only the demo ones are in Git)
├── connection/            config.php, db.php (SQL Server), mock_store.php (demo data), schema_map.php
├── data/                  mock-db.json; runtime/ holds the working copy
├── database/              schema.sql, seed.sql, reset-small.sql, and one-time updates: move-uploads-folder.sql,
│                          add-automatic-schedule.sql, add-opening-calendar.sql, upgrade-soft-delete.sql,
│                          add-how-to-order.sql, add-station-management.sql,
│                          add-supervisor-role.sql, add-ingredient-stock.sql
├── docs/                  ERD and data dictionary
└── tools/                 model.py → build.sh regenerates the SQL, ERD, dictionary and demo data
```

Everything works on desktop, tablet and phone widths.

## Deploying

Upload the folder to the web root except `data/runtime/` and `tools/out/`. The web server must be able to write to `data/runtime/` (demo data) and `uploads/`. When you update the code on the server, keep its `uploads/` folder: it holds what people uploaded there. The `.htaccess` files block browser access to `data/`, `connection/`, `includes/`, `components/`, `database/` and `tools/`.

**Apache (XAMPP) reads the `.htaccess` files; IIS reads `web.config`.** The staging server (10.2.0.167) runs IIS, so `web.config` does the same three jobs there: it opens `index.php` for the folder (so the site's address is `http://10.2.0.167/lrn-passion/`), hides those folders (and `.git`) from the browser, and refuses scripts in `uploads/`. It uses only built-in IIS settings, no URL Rewrite module. Keep both files: each server ignores the other's.
