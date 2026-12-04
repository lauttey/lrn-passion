# La Rose Noire Passion — project handoff

Read this first when picking the project up in a new session. It describes what the system is today, how
the environment is set up, the rules the project follows, and what is planned next. The README has the
full install and feature reference; this file is the overview.

_Last updated: 2026-12-02_

---

## 1. What the system is

**Passion** is the ordering and management system for the café inside La Rose Noire Philippines
(Pampanga), a bread and coffee shop run by scholars of the La Rose Noire Foundation. Everyone can order
from it: people inside the La Rose Noire compound, walk-ins, phone orders, and customers outside the
compound for delivery in Pampanga.

The system covers:

- **Ordering**: customers order online through a step-by-step wizard; staff take walk-in and phone orders at the POS through the same wizard.
- **Order handling**: a live board for staff, chat per order, alerts, delivery runners, receipts and an order history.
- **Menu and stock**: categories, products with sizes and add-ons, and inventory tracked as batches with expiry dates (ready or frozen) for food made ahead, and ingredient stock with recipes for made-to-order drinks.
- **Scholars**: the duty schedule (shifts and stations), automatic scheduling, and daily grades given by trainers.
- **Website**: a public home page built from sections by admins.
- **Supervisor**: runs the café day to day: Today, analytics, order history, inventory, schedule and grades, home page builder, menu.
- **Admin**: sets Passion up: stations, users and roles, settings (opening hours, calendar, delivery fees, connections), and an activity log.

GitHub repo: **lauttey/lrn-passion**.

## 2. Environment

### Now: local XAMPP

| Part | What we use |
|---|---|
| Web server | XAMPP 8.2.12 (Apache + PHP 8.2) on the developer's PC |
| Project folder | `C:\xampp\htdocs\asencio_projects\lrn-passion` |
| Front end | Plain HTML/CSS/JavaScript, no framework, no build step |
| Database | Microsoft SQL Server on the company network: server **10.2.0.167**, database **LRNPH_OJT**, login `lrnph_ojt`, managed in SSMS v22 |
| PHP ↔ SQL Server | Microsoft ODBC Driver 18 + PHP SQL Server drivers 5.12 (`php_pdo_sqlsrv_82_ts_x64.dll`, `php_sqlsrv_82_ts_x64.dll`) |
| Uploaded images | Files in the project's `uploads/` folder (not in the database) |

- **The database is a shared company server, not a local database.** LRNPH_OJT is the only database we may use, for this and every other La Rose Noire project. Other projects' tables sit next to ours, which is why every table and view is named `lrnpassion_<name>` (for example `lrnpassion_products`). Any new table must follow that scheme.
- **Where the data comes from** is chosen in `connection/config_staging.php`:
  - `define('DATA_SOURCE', 'mssql');` reads and saves LRNPH_OJT through `connection/sql_store.php`.
  - Without that line the app runs on demo data (`data/mock-db.json`, copied to `data/runtime/`), which works offline. Both back ends share one API (`Store::all`, `Store::transaction`, `$tx->find/where/insert/update/all`), so pages don't care which one is active.
- **Secrets** (the database password, PayMongo keys, the Maps key) go only in `connection/config_staging.php`. That file is ignored by Git and never pasted into a chat. An assistant must **never read it**. `config_staging.example.php` shows its shape.
- `connection/check.php` (run with `C:\xampp\php\php.exe`) checks the drivers and the database connection, and lists the `lrnpassion_` tables.

### Later: the test server

The system will move from XAMPP on a PC to a company **test server**. When that happens:

- **Uploads:** they still go into the system's own `uploads/` folder on that server, and the app reads them from there. When updating the code, keep the server's `uploads/` folder.
- **Folder permissions:** the server must be able to write to `uploads/` and to `data/runtime/` (the latter only while demo data is used).
- **HTTPS:** a public HTTPS address is required for:
  - PayMongo webhooks (PayMongo must reach `api/webhooks/paymongo.php`)
  - browser notifications for order alerts (they only work on https or localhost)
  - restricting the Google Maps key to the real domain
- **Database:** the same LRNPH_OJT database and the same `config_staging.php` approach, with the server's own copy of that file.
- **What to upload:** everything except `data/runtime/` and `tools/out/`. The `.htaccess` files already block browser access to `data/`, `connection/`, `includes/`, `components/`, `database/` and `tools/`.

## 3. Project rules (keep these)

1. **Nothing is deleted; only soft-deleted.**
   - Deleting sets `archived_at`. The item disappears from the interface but stays in the database as inactive.
   - Deleted items are never restored. Adding the same thing again creates a **new row with a new id**, so the database can hold two rows of "the same" product with different ids.
   - The "only one" rules (one account per e-mail, one category per name, one role per user…) are filtered unique indexes: `WHERE archived_at IS NULL`.
   - In PHP, use `live_find()` and `live_rows()`, and insert a new row instead of clearing `archived_at`.
   - **Switching something off is different.** Taking a product off the menu (`is_available`) or setting an account to Inactive/Suspended changes the same row and can be undone.
2. **Customers never mark an order as received or completed** (scam risk). Only staff complete orders.
3. **No separate pickup code.** Customers use their order ID (for example `PSN-261202-0014`).
4. **Four roles: Customer, Staff, Supervisor, Admin.** One account can hold several roles, and the navigation shows what the account's roles allow. Trainers are supervisors; Admin only sets Passion up (stations, users, settings, activity log).
5. **No tracking of employees or departments.** The system serves customers in general. There is no scholarship programs table, scholars have no fixed mentor, and graduation and certificate details aren't tracked.
6. **UI colour conditioning:** add/plus and sign-in buttons are green, sign-out is red.
7. **Input rules live in one place:** `clean_name()`, `clean_email()` and `clean_phone()` in `includes/actions.php` on the server, and the same rules in `scripts/app.js` (`data-check="name|email|mobile|phone|scholar|address"` on a field). Names: letters, spaces, `-`, `'` and `.`, no numbers. Mobile: Philippine 09XX XXX XXXX (+63 accepted), saved as `0917 555 0100`.
8. **Motion lives in `styles/motion.css`** (loaded last on every page) plus a small block in `scripts/app.js` (pop-ups close with an animation, page fade-out, scroll reveal, counting numbers). All of it is off when the device asks for reduced motion.
9. **Every change is in the Activity log** (`audit_tx()`); personal, high-volume actions (chat messages, read receipts, a customer's favorites) are not logged.
10. **The database model has one source of truth:** `tools/model.py`. Don't hand-edit `schema.sql`, `seed.sql`, the data dictionary, the ERD or `schema_map.php`; change the model and regenerate (section 5).

## 4. What's built (current state)

### Customer
- **Menu** (`pages/customer/order.php`):
  - live availability: ready, baked to order with "about N min", or sold out
  - search and a category bar
  - Featured row
  - **Favorites**: a hover star moves a card into a Favorites group at the top (`customer_favorites`)
  - a "2×" bubble with the item photo beside Cart when an item is added
  - **Order again** from past orders
- **Cart and ordering wizard** (`scripts/cart.js`, `scripts/wizard.js`):
  - sizes and add-ons
  - pick-up, dine-in, delivery inside La Rose Noire (building and room on the compound map), or delivery in Pampanga (Google Maps pin, fee and minimum order)
  - delivery fees shown in the cart
  - payment: cash, or online through PayMongo (stand-in page for now)
  - order-placed screen with icon-tile progress
- **Closed hours**: a banner shows when the café opens next, and customers can still order ahead; those orders start at the next opening. On half days the shorter hours are shown.
- **My orders**: progress tiles, chat with Passion staff, runner name for deliveries, ratings, reorder. Past orders fold away while something is on the way; the newest 6 show, older ones behind "Show N older orders".
- **Phone tab bar**: on phones customers get Menu · My orders · Cart at the bottom (with counts).
- **Notifications**: the bell has "Mark all as read".
- **AI Chatbot** (bottom-right): role-based, read-only answers about the menu, hours, their orders and account; it explains how to reach a real person ("Chat with Passion Staff" on an order).
- **Order alerts**: polling every 15 s, a chime, and browser notifications.

### Staff
- **Orders board** (`pages/staff/orders.php`):
  - minimal tickets (number, age, chat button) that open a detailed pop-up
  - each column scrolls on its own
  - drag and drop, but only to the next stage
  - pick a runner when an order goes out for delivery
  - "Starts …" on orders placed while closed
  - a **Next step** button on every ticket, waiting-time colours, and for new orders a chime, a flashing tab title, a browser notification and a glow (sound can be switched off)
  - four layouts (board, list, table, tiles), remembered per browser
- **Order history**: past orders, searchable and filterable, with **Export CSV** of the filtered list.
- **POS**: walk-in and phone orders through the same wizard, with a QR Ph payment stand-in.
- **Inventory**:
  - log a batch into the freezer or as ready, and bake from frozen
  - write off waste, correct counts
  - every change is a stock movement
  - orders take ready stock first (soonest expiry), then frozen
  - sorted attention-first (expired, expiring, then low or sold out) with a "Log a batch" button on those rows; table or card layout
  - **Ingredients** tab: restock, count and write off key ingredients; supervisors add, edit and archive them
  - made-to-order items use up ingredients by their recipe (set on Manage Menu, per size or every size; add-on choices like Oat milk can use one too); cancelling returns them; an item sells out when an ingredient runs out
  - rice meals are batch items (cooked batches with a life span of a few hours)
- **Receipt e-mails**: completing an order e-mails the customer the receipt with the PDF attached, through the café's Gmail (app password in `config_staging.php`, `includes/mailer.php`); switch and test button in Settings
- **Sign-up e-mail check**: with Gmail set up, sign-up sends a 6-digit code to the e-mail and makes the account only after it is entered (`auth/signup.php`, `signup_*` in `includes/mailer.php`)
- **Schedule**: a staff member's own duties, a **Today** view, and their own name opens their own grade summary (they never see other staff's grades).

### Supervisor (the "Supervise" section)
- **Order history** and **Inventory** (the same pages staff use).
- **Today** (`pages/admin/today.php`, where supervisors land after signing in): orders waiting, sales so far, stock to check, shifts to grade (rate them right there) and closed/half days coming up, each linking to its page.
- **Analytics** (sales and dashboards).
- **Schedule & grades**:
  - shifts and stations per day
  - an **Automatic** tick box per day that rotates stations from each person's previous duty
  - daily 0–100 grades after shifts
  - besides the regular shifts, a day can be **Whole day** (the café's opening to closing time on that date, so half days and special hours count) or **Custom** (any from/to time). Automatic days continue from a regular shift only.
  - a **Today** view, a **grading queue** of finished shifts without a grade, and drag a duty to another day or person
  - click a staff name for a **grade summary** pop-up: average vs the café, highest/lowest, grade bands, by month (or day by day), by station and shift, every graded shift; filters for all time, a month, a date range, station and shift (`staff_grade_summary()`, `api/schedule.php` action `summary`)
- **Home page builder**: drag sections to reorder (the arrows still work); How-to-order step icons are picked from icons; sections such as hero, the opening **Calendar** (month or list), , carousel, featured, about, events, gallery, reviews, visit us and the optional **How to order** (2–6 editable steps, three designs, a start-ordering button), each with templates.
- **Menu**:
  - categories and products, with photos, sizes, add-ons and stock settings
  - add-on groups and their choices are created and edited from the product pop-up (groups are shared; a choice can be switched off for today or deleted)
  - Switch off for today
  - search and a Show filter (on today, switched off, unavailable, featured), grid or list layout, **Export CSV**
  - featuring products on the home page
### Admin (the "Admin" section)
- **Manage stations**: add, edit, reorder (the Automatic rotation), archive and delete stations.
- **Users**: create Staff, Supervisor and Admin accounts, give roles, scholar details, statuses; search, role/status filters, table or card layout, **Export CSV**.
- **Archive vs Delete** (everywhere): **Archive** (`archived_at`) hides a thing and it can be restored from the **Archive** page, grouped by kind (supervisors see menu and home page items, admins see stations and accounts); **Delete** (`deleted_at`) removes it for good as far as the app is concerned (the row stays in the database for history). A deleted name, e-mail or SKU can be used again.
- **Settings**:
  - café details, with any number of optional social and shop links (stored as JSON in the `social_links` setting)
  - usual opening days and hours
  - a **calendar**: per date, closed all day, a **half day** with its own hours, or open on a usual day off, plus a free-text reason
  - delivery fees and switches
  - connections status
- **Activity log**: every change, with before and after values; date from/to and time from/to filters (empty by default).
- **Everywhere**: buttons show a spinner while they wait for the server, a thin bar runs along the top while the next page loads, empty lists say what goes there, and text meets WCAG AA contrast (`--ink-3`, `--ok`, `--warn`, `--info` darkened; `--rose-strong` behind white text).

### Database
- **46 tables in 8 modules**, all prefixed `lrnpassion_`:
  - **Users & access**: users, roles, user_roles
  - **Scholars & schedule**: scholar_batches, scholars, stations, shifts, duty_assignments, duty_assignment_stations, schedule_days, duty_grades
  - **Menu**: categories, products, product_sizes, addon_groups, addons, product_addon_groups, customer_favorites
  - **Inventory**: inventory_batches, inventory_movements, ingredients, product_ingredients, ingredient_movements
  - **Orders, payments & chat**: order_statuses, orders, order_items, order_item_addons, order_status_history, payments, paymongo_webhook_events, order_ratings, order_messages, order_message_reads
  - **Delivery & compound map**: lrn_buildings, lrn_rooms, order_deliveries
  - **Home page builder**: site_sections, carousel_slides, carousel_slide_buttons, featured_items, site_events, gallery_photos
  - **System & audit**: notifications, audit_logs, system_settings, cafe_special_days
- **Docs**: `docs/erd/lrn-passion-erd.pdf` (whole database plus a page per module) and `docs/data-dictionary.md`.

### Database scripts (`database/`)

| File | When to run it |
|---|---|
| `schema.sql` | Builds every `lrnpassion_` table from scratch (drops ours first; wipes our data) |
| `seed.sql` | Full demo data (four weeks of trading) after `schema.sql` |
| `reset-small.sql` | Clears our tables and loads a small set with **at least 3 rows in every table**: the admin / supervisor / staff / customer `@passion.test` accounts plus two more scholars (`kristine.villanueva@`, `joshua.ramos@passion.test`), all with password `passion123`; 6 orders (3 new on the board, 3 completed and rated). `lrn_buildings`' third row is an archived placeholder. Needs `upgrade-soft-delete.sql` and `upgrade-archive-delete.sql` to have been run. |
| `move-uploads-folder.sql`, `add-automatic-schedule.sql` | One-time updates (already run) |
| `add-opening-calendar.sql` | One-time update (superseded by the next one) |
| `upgrade-soft-delete.sql` | **Pending: run once in SSMS.** Filtered unique indexes, ids for link tables, the favorites table, and calendar day types. Keeps existing data. |
| `add-lrn-news.sql` | **Pending: run once in SSMS.** La Rose Noire news on the home page: 6 events linking to la-rose-noire.com stories, 2 header slides, 2 gallery photos, and the Events section (set to also show recent past events). The photos are in `uploads/`. Generated by `tools/news_import.py`. |
| `add-how-to-order.sql` | **Pending: run once in SSMS.** Lets `site_sections.section_type` hold `STEPS` (How to order). Changes no data. |
| `upgrade-archive-delete.sql` | **Pending: run once in SSMS (after the ones above).** Adds `deleted_at` to the archivable tables (anything archived before becomes deleted, matching the old meaning), rebuilds the unique indexes to ignore deleted rows, allows the DELETE audit action and the CALENDAR home section, and rebuilds the availability view. Needed for Archive/Delete/Restore and the Calendar section. |
| `add-custom-shift-hours.sql` | **Pending: run once in SSMS.** Adds `start_time`, `end_time` and `is_whole_day` to `duty_assignments` for Whole day and Custom hours. Keeps all data; safe to run twice. The schedule needs it. |
| `turn-off-identity-cache.sql` | **Optional, not run.** Would stop SQL Server from skipping ~1000 ids after a restart (`IDENTITY_CACHE = OFF`), but our account lacks the permission (Msg 15247) and it would affect the whole LRNPH_OJT database. Decided Dec 3 to leave it: the gaps are only in internal ids; order numbers (PSN-yymmdd-nnnn) are counted per day and never skip. A DBA can run it later if wanted. |
| `fix-empty-settings.sql` | **Pending: run once in SSMS.** Lets `system_settings.setting_value` be empty (NULL), so saving Settings with an emptied optional field (old Facebook/Instagram fields, e-mail…) no longer fails. Keeps all data; safe to run twice. |

## 5. How the code is organised

```
lrn-passion/
├── index.php                public home page (sections from the builder)
├── auth/                    sign in, sign up, sign out, roles (auth.php)
├── pages/customer|staff|admin/   one PHP file per page; pages/account.php, receipt.php
├── api/                     JSON endpoints called by the pages (App.api in scripts/app.js)
│   ├── archive.php          archive / restore / delete for every archivable table (supervisor or admin, per table)
│   ├── export.php           CSV downloads: ?what=users|menu|history (GET, follows the page filters)
│   └── webhooks/paymongo.php
├── includes/
│   ├── bootstrap.php        loads config, data layer, helpers
│   ├── queries.php          reads (catalog, orders, opening hours, schedule, favorites…)
│   ├── actions.php          writes (every change runs in Store::transaction and is audited)
│   └── helpers.php, pdf.php, receipt.php, site_templates.php
├── components/              shared PHP UI: ui.php (icons, cards, journey tiles), board, pop-ups, wizard
├── connection/              config.php, config_staging.php (secrets, ignored), db.php, mock_store.php,
│                            sql_store.php, schema_map.php (generated), check.php
├── scripts/                 app.js (shared: App.api with button spinners, App.busy/App.spin, App.sortable,
│                            App.removeRow, layout switcher, table search/filter/paging), cart.js, wizard.js,
│                            grade-summary.js, pages/*.js
├── styles/                  tokens.css, base.css, app.css
├── data/                    mock-db.json (demo snapshot), runtime/ (ignored)
├── uploads/                 uploaded images (ignored by Git except 2 demo photos)
├── database/                SQL scripts (section 4)
├── docs/                    ERD, data dictionary, this file
└── tools/                   model.py and the generators
```

### Changing the database
1. Edit `tools/model.py` (tables, columns, checks, uniques; archivable tables get `ARCHIVED()`).
2. Update `tools/seed.py` (demo data) and `tools/seed_small.py` (small reset) if needed.
3. Run `bash tools/build.sh` (Git Bash), then `python3 tools/seed_small.py`. This regenerates:
   - `schema.sql`, `seed.sql` and `reset-small.sql`
   - the data dictionary and the ERD
   - `schema_map.php` and `mock-db.json`
4. For an existing LRNPH_OJT, write a one-time `database/<name>.sql` that changes the tables in place and keeps the data. Make it safe to run twice.

## 6. Connections and future work

| Connection | Status | What's left |
|---|---|---|
| **Google Maps** (delivery pins in Pampanga) | Code is ready; without a key the delivery step falls back to a list of towns plus an address field | Code updated to the new place search (`PlaceAutocompleteElement`). Create a **new** API key with **Maps JavaScript API, Geocoding API and Places API (New)**, restrict it to those APIs and the site (localhost now, the test server's domain later) and put it in `config_staging.php` as `GOOGLE_MAPS_API_KEY` |
| **PayMongo** (online checkout, QR Ph at the POS) | Stand-in flow works end to end (`pages/customer/pay.php`; a test button at the POS) | Put test keys and the webhook secret in `config_staging.php` (`$PAYMONGO_CONFIG`). In `paymongo_checkout_url()` (`includes/actions.php`), replace the stand-in with `POST /v1/checkout_sessions`. Register `api/webhooks/paymongo.php` for `checkout_session.payment.paid`; this needs the test server's public HTTPS address. Switch to live keys only after testing. |
| **AI chatbot** (Groq only, called directly from PHP, no Cloudflare Worker) | Built; tested against a stand-in Groq server. The chat bubble only shows once a key is set | Put the Groq key in `config_staging.php` as `$ASSISTANT_CONFIG['groq_api_key'] = 'gsk_...';`. **How it works:** the browser only talks to `api/assistant.php`, which calls Groq from PHP, so the key never reaches the browser or the repo. The AI gets no data up front: it asks for the tools it needs in `includes/assistant_tools.php`. Those tools are **read only** (they use the existing query functions; no inserts, updates or SQL) and **role based**: guest (café info, hours, menu, events), customer (own orders, favorites, notifications), staff (order board, any order by number, stock, own schedule and grades), admin (sales, order history, staff, schedules, grades, stock movements, accounts). The AI sees every tool, but PHP checks the person's roles before running one. If they're missing the role, the reply is a fixed "You need to be signed in as … to see …. I can still help you with …" and no extra AI call is made. Model: `openai/gpt-oss-20b` (this Groq account has no access to `llama-3.3-70b-versatile`); `backup_models` in `config.php` are tried if a model is refused. The free plan allows 8,000 tokens a minute for it (about 2–3 questions a minute), so the tool list is only sent on the first call of each question and a short rate-limit wait is retried once. Admins see Groq's exact error in the bubble. Tested live with the real key on 2026-12-02. |
| **Compound map rooms** | 21 placeholder rooms in LRN 1 and LRN 2 | Replace them with the real rooms and pin positions when the floor plans arrive (`tools/seed.py` BUILDINGS/ROOMS, or the `lrn_buildings` and `lrn_rooms` tables) |
| **Test server move** | Running on XAMPP only | See section 2 (uploads folder, write permissions, HTTPS, its own `config_staging.php`) |

### Possibly later
- **Separate roles further.** Role stacking stays for now.
- **Customer e-mail notifications**, for example when an order is ready.
- **Reports export** (sales and grades to Excel/PDF).

## 7. Testing notes

- Every change is checked on both back ends: the demo data, and SQL (a SQLite stand-in with the same `lrnpassion_` tables and the filtered unique indexes). Then the real LRNPH_OJT after the user runs the SQL scripts.
- Demo accounts (password `passion123`): `supervisor@passion.test`, `admin@passion.test`, `staff@passion.test`, `customer@passion.test`. The full demo data has more accounts; see `tools/seed.py`.
- Reset the demo data with **Settings → Demo data → Reset**, or delete `data/runtime/mock-db.runtime.json`.
- Workflow so far: the assistant edits a working copy, tests it, then copies the changed files into `C:\xampp\htdocs\asencio_projects\lrn-passion`. The user reviews, runs any SQL scripts in SSMS, and commits and pushes to GitHub.
