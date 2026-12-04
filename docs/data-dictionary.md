# LRN Passion — data dictionary

46 tables in 8 modules, 68 relationships. Generated from `model.py`, the same source as the ERD, `schema.sql` and the mock data.

Table names in SQL Server are `lrnpassion_<name>` (system name, then the data), for example `lrnpassion_products`. The app code uses the short names after the prefix.

Conventions: snake_case names, plural tables, `<singular>_id` keys, `DATETIME2(0)` timestamps, `NVARCHAR` text (Filipino names and the peso sign need Unicode), money as `DECIMAL(10,2)`, flags as `BIT`. Status values are kept in CHECK constraints or the `order_statuses` lookup table. Nothing is ever deleted: rows that can be removed have an `archived_at` column instead. Tables an admin manages also have `deleted_at`: archived rows can be restored from Manage → Archive, deleted rows are hidden for good but kept as a record.

## Contents

- **Users & access** — [`lrnpassion_users`](#lrnpassion_users), [`lrnpassion_roles`](#lrnpassion_roles), [`lrnpassion_user_roles`](#lrnpassion_user_roles)
- **Scholars & schedule** — [`lrnpassion_scholar_batches`](#lrnpassion_scholar_batches), [`lrnpassion_scholars`](#lrnpassion_scholars), [`lrnpassion_stations`](#lrnpassion_stations), [`lrnpassion_shifts`](#lrnpassion_shifts), [`lrnpassion_duty_assignments`](#lrnpassion_duty_assignments), [`lrnpassion_duty_assignment_stations`](#lrnpassion_duty_assignment_stations), [`lrnpassion_schedule_days`](#lrnpassion_schedule_days), [`lrnpassion_duty_grades`](#lrnpassion_duty_grades)
- **Menu** — [`lrnpassion_categories`](#lrnpassion_categories), [`lrnpassion_products`](#lrnpassion_products), [`lrnpassion_product_sizes`](#lrnpassion_product_sizes), [`lrnpassion_addon_groups`](#lrnpassion_addon_groups), [`lrnpassion_addons`](#lrnpassion_addons), [`lrnpassion_product_ingredients`](#lrnpassion_product_ingredients), [`lrnpassion_product_addon_groups`](#lrnpassion_product_addon_groups), [`lrnpassion_customer_favorites`](#lrnpassion_customer_favorites)
- **Inventory batches** — [`lrnpassion_ingredients`](#lrnpassion_ingredients), [`lrnpassion_inventory_batches`](#lrnpassion_inventory_batches), [`lrnpassion_inventory_movements`](#lrnpassion_inventory_movements), [`lrnpassion_ingredient_movements`](#lrnpassion_ingredient_movements)
- **Orders, payments & chat** — [`lrnpassion_order_statuses`](#lrnpassion_order_statuses), [`lrnpassion_orders`](#lrnpassion_orders), [`lrnpassion_order_items`](#lrnpassion_order_items), [`lrnpassion_order_item_addons`](#lrnpassion_order_item_addons), [`lrnpassion_order_status_history`](#lrnpassion_order_status_history), [`lrnpassion_payments`](#lrnpassion_payments), [`lrnpassion_paymongo_webhook_events`](#lrnpassion_paymongo_webhook_events), [`lrnpassion_order_ratings`](#lrnpassion_order_ratings), [`lrnpassion_order_messages`](#lrnpassion_order_messages), [`lrnpassion_order_message_reads`](#lrnpassion_order_message_reads)
- **Delivery & compound map** — [`lrnpassion_lrn_buildings`](#lrnpassion_lrn_buildings), [`lrnpassion_lrn_rooms`](#lrnpassion_lrn_rooms), [`lrnpassion_order_deliveries`](#lrnpassion_order_deliveries)
- **Home page builder** — [`lrnpassion_site_sections`](#lrnpassion_site_sections), [`lrnpassion_carousel_slides`](#lrnpassion_carousel_slides), [`lrnpassion_carousel_slide_buttons`](#lrnpassion_carousel_slide_buttons), [`lrnpassion_featured_items`](#lrnpassion_featured_items), [`lrnpassion_site_events`](#lrnpassion_site_events), [`lrnpassion_gallery_photos`](#lrnpassion_gallery_photos)
- **System & audit** — [`lrnpassion_notifications`](#lrnpassion_notifications), [`lrnpassion_audit_logs`](#lrnpassion_audit_logs), [`lrnpassion_system_settings`](#lrnpassion_system_settings), [`lrnpassion_cafe_special_days`](#lrnpassion_cafe_special_days)

## Users & access

### lrnpassion_users

Every person with an account. Customers sign up themselves; admins create Staff, Supervisor and Admin accounts. One account can hold several roles (user_roles).  
Demo rows: 29

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `user_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `first_name` | NVARCHAR(50) | no |  |  | Given name |
| `last_name` | NVARCHAR(50) | no |  |  | Family name |
| `email` | NVARCHAR(150) | no | UQ (rows in use) |  | Login e-mail, unique |
| `contact_number` | NVARCHAR(20) | yes |  |  | Mobile number for order updates and deliveries |
| `password_hash` | NVARCHAR(255) | no |  |  | password_hash() output, never the plain password |
| `account_status` | NVARCHAR(20) | no |  | DEFAULT 'ACTIVE'<br>IN (ACTIVE, INACTIVE, SUSPENDED) | Whether the account can sign in |
| `created_by` | INT | yes | FK → lrnpassion_users.user_id |  | Admin who created the account (NULL = the person signed up themselves) |
| `last_login_at` | DATETIME2(0) | yes |  |  | Last successful sign-in |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |
| `archived_at` | DATETIME2(0) | yes |  |  | When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

### lrnpassion_roles

The four roles: Customer, Staff, Supervisor (runs the café day to day: today, analytics, order history, inventory, schedule and grades, home page, menu) and Admin (stations, users, settings, activity log). The left-side navigation shows the pages of every role the user holds, and each page checks the role again on the server.  
Demo rows: 4

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `role_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `role_code` | NVARCHAR(20) | no | UQ | IN (CUSTOMER, STAFF, ADMIN, SUPERVISOR) | Code the PHP page guards check |
| `role_name` | NVARCHAR(50) | no |  |  | Name shown on screen |
| `description` | NVARCHAR(255) | yes |  |  | What the role can do |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |

### lrnpassion_user_roles

Which roles each user holds (many-to-many). Roles stack: a scholar can be Staff and Customer, a trainer Staff and Supervisor.  
Demo rows: 32

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `user_role_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `user_id` | INT | no | FK → lrnpassion_users.user_id |  | The user |
| `role_id` | INT | no | FK → lrnpassion_roles.role_id |  | The role given to the user |
| `assigned_by` | INT | yes | FK → lrnpassion_users.user_id |  | Admin who gave the role (NULL = sign-up) |
| `assigned_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the role was given |
| `archived_at` | DATETIME2(0) | yes |  |  | When the role was taken away (NULL = still held); giving it back adds a new row |

- Unique among rows in use (archived_at IS NULL): (user_id, role_id); re-adding after archiving adds a new row

## Scholars & schedule

### lrnpassion_scholar_batches

Intake batches of scholars that train together.  
Demo rows: 3

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `batch_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `batch_code` | NVARCHAR(30) | no | UQ (rows in use) |  | Short code, e.g. 2026-B |
| `batch_name` | NVARCHAR(100) | no |  |  | Display name |
| `start_date` | DATE | no |  |  | First day of training |
| `end_date` | DATE | no |  |  | Last day of training |
| `batch_status` | NVARCHAR(20) | no |  | DEFAULT 'UPCOMING'<br>IN (UPCOMING, ONGOING, GRADUATED) | Where the batch is in its training |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

- Check: `end_date > start_date`

### lrnpassion_scholars

Scholar details kept on a Staff account: foundation ID, batch and training dates.  
Demo rows: 10

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `scholar_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `user_id` | INT | no | FK → lrnpassion_users.user_id<br>UQ (rows in use) |  | Staff account of the scholar (one profile per user) |
| `scholar_no` | NVARCHAR(30) | no | UQ (rows in use) |  | Foundation ID, e.g. SCH-2026B-004 |
| `batch_id` | INT | no | FK → lrnpassion_scholar_batches.batch_id |  | Intake batch |
| `training_start` | DATE | no |  |  | Personal start date |
| `training_end` | DATE | no |  |  | Personal expected end date |
| `training_status` | NVARCHAR(20) | no |  | DEFAULT 'IN_TRAINING'<br>IN (IN_TRAINING, ON_LEAVE, GRADUATED, DROPPED) | Current training status |
| `remarks` | NVARCHAR(500) | yes |  |  | Notes from the trainer (supervisor) |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

- Check: `training_end > training_start`

### lrnpassion_stations

Work stations a staff member can cover in a day (Barista bar, Cashier, Oven, Dine-in service, Runner…). Shown as the day's roles on the schedule. Admins add, edit, reorder, archive and delete them on Manage → Stations.  
Demo rows: 7

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `station_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `station_name` | NVARCHAR(60) | no | UQ (rows in use) |  | Station name |
| `short_name` | NVARCHAR(12) | no |  |  | Short label for small schedule cells |
| `color_hex` | NVARCHAR(7) | no |  |  | Chip color on the schedule |
| `description` | NVARCHAR(255) | yes |  |  | What the station does |
| `sort_order` | INT | no |  | DEFAULT 0 | Order shown, and the order of the Automatic rotation |
| `archived_at` | DATETIME2(0) | yes |  |  | When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

### lrnpassion_shifts

Shift templates used on the schedule.  
Demo rows: 3

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `shift_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `shift_name` | NVARCHAR(30) | no | UQ (rows in use) |  | Opening, Mid, Closing |
| `start_time` | TIME(0) | no |  |  | Shift start |
| `end_time` | TIME(0) | no |  |  | Shift end; the Rate button appears after this time |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

- Check: `end_time > start_time`

### lrnpassion_duty_assignments

One day on the schedule for one staff member: a shift with the stations they cover, or a day on leave. The stations are in duty_assignment_stations (one or more).  
Demo rows: 360

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `assignment_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `staff_id` | INT | no | FK → lrnpassion_users.user_id |  | Staff member on the schedule (a scholar or a trainer who also works shifts) |
| `duty_date` | DATE | no |  |  | Day of the assignment |
| `duty_type` | NVARCHAR(10) | no |  | DEFAULT 'WORK'<br>IN (WORK, LEAVE) | WORK = on shift, LEAVE = on leave (no grade) |
| `shift_id` | INT | yes | FK → lrnpassion_shifts.shift_id |  | Shift worked (NULL on leave, or for custom hours) |
| `start_time` | TIME(0) | yes |  |  | Custom hours: start (only when no shift is picked) |
| `end_time` | TIME(0) | yes |  |  | Custom hours: end (after start_time) |
| `is_whole_day` | BIT | no |  | DEFAULT 0 | 1 = whole day: the café's opening to closing time on that date (start/end_time keep the hours when it was set) |
| `notes` | NVARCHAR(255) | yes |  |  | Notes for the day or the leave reason |
| `assigned_by` | INT | yes | FK → lrnpassion_users.user_id |  | Supervisor who made the assignment |
| `is_automatic` | BIT | no |  | DEFAULT 0 | 1 = filled in by the day's Automatic option (next station in the rotation); 0 = set by hand |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

- Unique among rows in use (archived_at IS NULL): (staff_id, duty_date); re-adding after archiving adds a new row
- Check: `duty_type = 'LEAVE' OR shift_id IS NOT NULL OR (start_time IS NOT NULL AND end_time IS NOT NULL AND end_time > start_time)`

### lrnpassion_duty_assignment_stations

The stations a staff member covers on one day, e.g. Barista bar and Dine-in service (many-to-many).  
Demo rows: 550

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `assignment_station_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `assignment_id` | INT | no | FK → lrnpassion_duty_assignments.assignment_id |  | The duty |
| `station_id` | INT | no | FK → lrnpassion_stations.station_id |  | A station covered that day |
| `archived_at` | DATETIME2(0) | yes |  |  | When the station was taken off this duty (NULL = still covered); adding it back adds a new row |

- Unique among rows in use (archived_at IS NULL): (assignment_id, station_id); re-adding after archiving adds a new row

### lrnpassion_schedule_days

Days a supervisor set to Automatic on Schedule & grades: everyone's duty that day continues from their previous work day (same shift, next station in the rotation). Days not listed, or with is_automatic = 0, are set by hand.  
Demo rows: 0

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `duty_date` | DATE | no | PK |  | The day |
| `is_automatic` | BIT | no |  | DEFAULT 1 | 1 = Automatic is on for this day |
| `updated_by` | INT | yes | FK → lrnpassion_users.user_id |  | Supervisor who last switched it |
| `updated_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When it was last switched |

### lrnpassion_duty_grades

The daily 0–100 grade a supervisor gives a staff member once their shift has ended. Days on leave are not graded.  
Demo rows: 272

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `grade_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `assignment_id` | INT | no | FK → lrnpassion_duty_assignments.assignment_id<br>UQ |  | The shift graded (one grade per shift) |
| `grade` | TINYINT | no |  |  | 0 to 100 |
| `remarks` | NVARCHAR(500) | yes |  |  | Feedback for the scholar |
| `graded_by` | INT | no | FK → lrnpassion_users.user_id |  | Supervisor (trainer) who graded |
| `graded_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the grade was given |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |

- Check: `grade BETWEEN 0 AND 100`

## Menu

### lrnpassion_categories

Menu sections (Viennoiserie, Breads, Coffee…), in the order customers see them.  
Demo rows: 10

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `category_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `category_name` | NVARCHAR(60) | no | UQ (rows in use) |  | Category name |
| `description` | NVARCHAR(255) | yes |  |  | Short description |
| `display_order` | INT | no |  | DEFAULT 0 | Order on the menu |
| `archived_at` | DATETIME2(0) | yes |  |  | When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

### lrnpassion_products

Menu items. Baked and cooked goods are stocked in batches (frozen or ready) with expiry dates; drinks and cooked-to-order dishes are made to order. Availability comes from the stock.  
Demo rows: 64

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `product_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `category_id` | INT | no | FK → lrnpassion_categories.category_id |  | Menu section |
| `sku` | NVARCHAR(30) | no | UQ (rows in use) |  | Stock keeping code |
| `product_name` | NVARCHAR(100) | no |  |  | Name on the menu |
| `description` | NVARCHAR(500) | yes |  |  | Menu description |
| `base_price` | DECIMAL(10,2) | no |  |  | Price before size and add-ons |
| `image_path` | NVARCHAR(255) | yes |  |  | Product photo |
| `stock_mode` | NVARCHAR(15) | no |  | DEFAULT 'BATCHES'<br>IN (BATCHES, MADE_TO_ORDER) | BATCHES = sold from stocked batches; MADE_TO_ORDER = always made fresh (drinks) |
| `frozen_shelf_days` | INT | yes |  |  | Days a frozen batch keeps |
| `ready_shelf_hours` | INT | yes |  |  | Hours a ready (baked) batch stays sellable |
| `bake_minutes` | INT | yes |  |  | Extra minutes when only frozen stock is left (shown as Takes longer) |
| `low_stock_level` | INT | yes |  |  | Warn staff when ready pieces fall below this |
| `is_available` | BIT | no |  | DEFAULT 1 | Manual switch: 0 = off the menu today even if there is stock |
| `display_order` | INT | no |  | DEFAULT 0 | Order inside its category |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |
| `archived_at` | DATETIME2(0) | yes |  |  | When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

- Check: `base_price >= 0`

### lrnpassion_product_sizes

Sizes a product comes in, with the price difference from the base price.  
Demo rows: 20

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `size_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `product_id` | INT | no | FK → lrnpassion_products.product_id |  | Product |
| `size_name` | NVARCHAR(30) | no |  |  | e.g. 12 oz, 16 oz |
| `price_adjustment` | DECIMAL(10,2) | no |  | DEFAULT 0 | Added to base_price |
| `is_default` | BIT | no |  | DEFAULT 0 | Pre-selected size |
| `sort_order` | INT | no |  | DEFAULT 0 | Order shown |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

- Unique among rows in use (archived_at IS NULL): (product_id, size_name); re-adding after archiving adds a new row

### lrnpassion_addon_groups

Groups of options shown when ordering (Temperature, Milk, Sweetness, Extras…).  
Demo rows: 5

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `addon_group_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `group_name` | NVARCHAR(60) | no | UQ (rows in use) |  | Group name |
| `selection_type` | NVARCHAR(10) | no |  | DEFAULT 'SINGLE'<br>IN (SINGLE, MULTIPLE) | Pick one or pick several |
| `is_required` | BIT | no |  | DEFAULT 0 | Customer must choose an option |
| `max_selections` | TINYINT | yes |  |  | Most options allowed for MULTIPLE groups |
| `sort_order` | INT | no |  | DEFAULT 0 | Order shown |
| `archived_at` | DATETIME2(0) | yes |  |  | When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

### lrnpassion_addons

Options inside an add-on group, each with its own price.  
Demo rows: 14

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `addon_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `addon_group_id` | INT | no | FK → lrnpassion_addon_groups.addon_group_id |  | Group |
| `addon_name` | NVARCHAR(60) | no |  |  | e.g. Oat milk, Extra shot |
| `price` | DECIMAL(10,2) | no |  | DEFAULT 0 | Added per item |
| `ingredient_id` | INT | yes | FK → lrnpassion_ingredients.ingredient_id |  | Ingredient this choice uses up, e.g. Extra shot uses espresso beans (NULL = none) |
| `ingredient_quantity` | DECIMAL(10,2) | yes |  |  | How much of it one item with this choice uses |
| `is_available` | BIT | no |  | DEFAULT 1 | 1 = can be chosen today |
| `sort_order` | INT | no |  | DEFAULT 0 | Order shown |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

### lrnpassion_product_ingredients

Recipes: how much of each key ingredient one serving of a made-to-order item uses, for every size (size_id NULL) or for one size only (a 16 oz cup). An item's servings left = the smallest stock ÷ amount.  
Demo rows: 34

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `product_ingredient_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `product_id` | INT | no | FK → lrnpassion_products.product_id |  | Made-to-order product |
| `size_id` | INT | yes | FK → lrnpassion_product_sizes.size_id |  | Only for this size (NULL = every size) |
| `ingredient_id` | INT | no | FK → lrnpassion_ingredients.ingredient_id |  | Ingredient used |
| `quantity` | DECIMAL(10,2) | no |  |  | Amount one serving uses, in the ingredient's unit |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

- Check: `quantity > 0`

### lrnpassion_product_addon_groups

Which add-on groups apply to which products (many-to-many).  
Demo rows: 53

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `product_addon_group_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `product_id` | INT | no | FK → lrnpassion_products.product_id |  | Product |
| `addon_group_id` | INT | no | FK → lrnpassion_addon_groups.addon_group_id |  | Add-on group |
| `archived_at` | DATETIME2(0) | yes |  |  | When the group was taken off the product (NULL = applies); adding it back adds a new row |

- Unique among rows in use (archived_at IS NULL): (product_id, addon_group_id); re-adding after archiving adds a new row

### lrnpassion_customer_favorites

Products a customer starred. They show first, in a Favorites group at the top of the menu. Un-starring archives the row; starring again adds a new row.  
Demo rows: 3

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `favorite_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `user_id` | INT | no | FK → lrnpassion_users.user_id |  | The customer |
| `product_id` | INT | no | FK → lrnpassion_products.product_id |  | The starred product |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When it was starred |
| `archived_at` | DATETIME2(0) | yes |  |  | When it was un-starred (NULL = still a favorite) |

- Unique among rows in use (archived_at IS NULL): (user_id, product_id); re-adding after archiving adds a new row

## Inventory batches

### lrnpassion_ingredients

Key ingredients of made-to-order items (drinks): beans, milk, cups, syrups. Staff restock, count and write them off on Inventory; every order uses them up by its recipe. A made-to-order item with a recipe sells out when one of its ingredients runs out.  
Demo rows: 15

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `ingredient_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `ingredient_name` | NVARCHAR(60) | no | UQ (rows in use) |  | e.g. Espresso beans, Fresh milk, 12 oz cups |
| `unit` | NVARCHAR(5) | no |  | IN (g, ml, pcs) | How it is counted: grams, millilitres or pieces |
| `stock_on_hand` | DECIMAL(12,2) | no |  | DEFAULT 0 | How much is left now |
| `low_stock_level` | DECIMAL(12,2) | yes |  |  | Warn staff when the stock drops under this (NULL = no warning) |
| `sort_order` | INT | no |  | DEFAULT 0 | Order shown |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |
| `archived_at` | DATETIME2(0) | yes |  |  | When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

- Check: `stock_on_hand >= 0`

### lrnpassion_inventory_batches

A batch of one product with its own made and expiry dates. FROZEN batches wait in the freezer; baking some creates a READY batch linked to it. Ready stock = available, only frozen = takes longer, none = unavailable.  
Demo rows: 1020

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `batch_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `batch_code` | NVARCHAR(40) | no | UQ (rows in use) |  | Label on the tray, e.g. B-261128-VIE-BCR-2 |
| `product_id` | INT | no | FK → lrnpassion_products.product_id |  | Product in the batch |
| `batch_state` | NVARCHAR(10) | no |  | IN (FROZEN, READY) | FROZEN = in the freezer, READY = baked and sellable |
| `parent_batch_id` | INT | yes | FK → lrnpassion_inventory_batches.batch_id |  | Frozen batch this ready batch was baked from (NULL = made fresh) |
| `quantity_made` | INT | no |  |  | Pieces when the batch was logged |
| `quantity_on_hand` | INT | no |  |  | Pieces left (sum of its movements) |
| `made_at` | DATETIME2(0) | no |  |  | When it was made, frozen or baked |
| `expires_at` | DATETIME2(0) | no |  |  | Sell or use by; expired pieces can't be sold |
| `notes` | NVARCHAR(255) | yes |  |  | Notes |
| `created_by` | INT | yes | FK → lrnpassion_users.user_id |  | Who logged the batch |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `archived_at` | DATETIME2(0) | yes |  |  | Not used for batches: a batch is deleted, not archived |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

- Check: `quantity_made > 0`
- Check: `quantity_on_hand >= 0`
- Index on (product_id, batch_state, expires_at)

### lrnpassion_inventory_movements

Every change to a batch: produced, baked out of the freezer, baked into a ready batch, sold, returned from a cancelled order, wasted, expired or adjusted.  
Demo rows: 3238

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `movement_id` | BIGINT | no | PK | IDENTITY(1,1) | Primary key |
| `batch_id` | INT | no | FK → lrnpassion_inventory_batches.batch_id |  | Batch changed |
| `movement_type` | NVARCHAR(12) | no |  | IN (PRODUCED, BAKED_OUT, BAKED_IN, SOLD, RETURNED, WASTED, EXPIRED, ADJUSTED) | Why the quantity changed |
| `quantity_change` | INT | no |  |  | Pieces added (+) or taken (−) |
| `order_item_id` | INT | yes | FK → lrnpassion_order_items.order_item_id |  | Order line that sold or returned the pieces |
| `performed_by` | INT | yes | FK → lrnpassion_users.user_id |  | Who did it (NULL = the system) |
| `remarks` | NVARCHAR(255) | yes |  |  | Reason or notes |
| `moved_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When it happened |

- Check: `quantity_change <> 0`

### lrnpassion_ingredient_movements

Every change to an ingredient's stock: restocked, used by an order, returned from a cancelled order, wasted or a count corrected. stock_after keeps the running balance.  
Demo rows: 15

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `ingredient_movement_id` | BIGINT | no | PK | IDENTITY(1,1) | Primary key |
| `ingredient_id` | INT | no | FK → lrnpassion_ingredients.ingredient_id |  | Ingredient changed |
| `movement_type` | NVARCHAR(10) | no |  | IN (RESTOCK, USED, RETURNED, WASTED, ADJUSTED) | Why the stock changed |
| `quantity_change` | DECIMAL(12,2) | no |  |  | Amount added (+) or taken (−), in the ingredient's unit |
| `stock_after` | DECIMAL(12,2) | no |  |  | Stock left after this change |
| `order_item_id` | INT | yes | FK → lrnpassion_order_items.order_item_id |  | Order line that used or returned it |
| `performed_by` | INT | yes | FK → lrnpassion_users.user_id |  | Who did it (NULL = the system) |
| `remarks` | NVARCHAR(255) | yes |  |  | Reason or notes |
| `moved_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When it happened |

- Check: `quantity_change <> 0`

## Orders, payments & chat

### lrnpassion_order_statuses

Order steps: Order placed → Preparing → Out for delivery / Ready for pickup → Complete → Rated. Online payments wait in Awaiting payment until PayMongo confirms; Cancelled ends an order early.  
Demo rows: 7

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `status_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `status_code` | NVARCHAR(30) | no | UQ |  | Code used in the program |
| `status_name` | NVARCHAR(60) | no |  |  | Name shown to customers and staff |
| `sequence_no` | INT | no |  |  | Order of the step |
| `is_terminal` | BIT | no |  | DEFAULT 0 | 1 = no more steps (rated, cancelled) |
| `color_hex` | NVARCHAR(7) | yes |  |  | Badge color |

### lrnpassion_orders

An order from the website (signed-in customer) or from the staff POS (walk-in or phone call).  
Demo rows: 693

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `order_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `order_number` | NVARCHAR(30) | no | UQ |  | Shown to the customer, e.g. PSN-261128-0042 |
| `customer_id` | INT | yes | FK → lrnpassion_users.user_id |  | Customer account (NULL for POS orders) |
| `order_channel` | NVARCHAR(10) | no |  | IN (ONLINE, WALK_IN, PHONE) | Where the order came from |
| `order_type` | NVARCHAR(10) | no |  | IN (DINE_IN, PICKUP, DELIVERY) | How the customer gets it |
| `status_id` | INT | no | FK → lrnpassion_order_statuses.status_id |  | Current status |
| `customer_first_name` | NVARCHAR(50) | no |  |  | First name given in the order wizard |
| `customer_last_name` | NVARCHAR(50) | no |  |  | Last name given in the order wizard |
| `contact_number` | NVARCHAR(20) | no |  |  | Number to call about the order |
| `payment_status` | NVARCHAR(10) | no |  | DEFAULT 'UNPAID'<br>IN (UNPAID, PENDING, PAID, FAILED, REFUNDED) | Payment state of the whole order |
| `subtotal` | DECIMAL(10,2) | no |  |  | Sum of the line totals |
| `delivery_fee` | DECIMAL(10,2) | no |  | DEFAULT 0 | Fee for delivery orders |
| `total_amount` | DECIMAL(10,2) | no |  |  | Amount to pay |
| `customer_notes` | NVARCHAR(500) | yes |  |  | Notes from the customer |
| `taken_by` | INT | yes | FK → lrnpassion_users.user_id |  | Staff who rang up a POS order |
| `placed_at` | DATETIME2(0) | yes |  |  | When it became Order placed (NULL while awaiting payment) |
| `completed_at` | DATETIME2(0) | yes |  |  | When it was completed |
| `cancelled_at` | DATETIME2(0) | yes |  |  | When it was cancelled |
| `cancelled_by` | INT | yes | FK → lrnpassion_users.user_id |  | Who cancelled it |
| `cancel_reason` | NVARCHAR(255) | yes |  |  | Why it was cancelled |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |

- Check: `customer_id IS NOT NULL OR order_channel <> 'ONLINE'`
- Check: `total_amount = subtotal + delivery_fee`
- Index on (status_id, placed_at)

### lrnpassion_order_items

Lines of an order. Names and prices are copied so old orders don't change when the menu does.  
Demo rows: 1425

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `order_item_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `order_id` | INT | no | FK → lrnpassion_orders.order_id |  | Order |
| `product_id` | INT | no | FK → lrnpassion_products.product_id |  | Product ordered |
| `size_id` | INT | yes | FK → lrnpassion_product_sizes.size_id |  | Size chosen |
| `product_name` | NVARCHAR(100) | no |  |  | Product name at the time of order |
| `size_name` | NVARCHAR(30) | yes |  |  | Size name at the time of order |
| `unit_price` | DECIMAL(10,2) | no |  |  | Base + size + add-ons, per piece |
| `quantity` | INT | no |  |  | Pieces |
| `line_total` | DECIMAL(10,2) | no |  |  | unit_price × quantity |
| `from_frozen_qty` | INT | no |  | DEFAULT 0 | Pieces taken from frozen stock that the kitchen must bake |
| `special_instructions` | NVARCHAR(255) | yes |  |  | e.g. less ice |

- Check: `quantity > 0`
- Check: `from_frozen_qty BETWEEN 0 AND quantity`

### lrnpassion_order_item_addons

Add-ons chosen for an order line, with the price at the time of order.  
Demo rows: 1083

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `order_item_addon_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `order_item_id` | INT | no | FK → lrnpassion_order_items.order_item_id |  | Order line |
| `addon_id` | INT | no | FK → lrnpassion_addons.addon_id |  | Add-on chosen |
| `addon_name` | NVARCHAR(60) | no |  |  | Add-on name at the time of order |
| `addon_price` | DECIMAL(10,2) | no |  |  | Add-on price at the time of order |

### lrnpassion_order_status_history

Every status change of an order; powers the progress tracker and the timing numbers in Analytics.  
Demo rows: 3115

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `history_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `order_id` | INT | no | FK → lrnpassion_orders.order_id |  | Order |
| `status_id` | INT | no | FK → lrnpassion_order_statuses.status_id |  | New status |
| `changed_by` | INT | yes | FK → lrnpassion_users.user_id |  | Who changed it (NULL = system or PayMongo) |
| `remarks` | NVARCHAR(255) | yes |  |  | Note |
| `changed_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When |

### lrnpassion_payments

Payment attempts for an order: cash, or online through PayMongo Checkout (the order is placed only after PayMongo confirms).  
Demo rows: 693

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `payment_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `order_id` | INT | no | FK → lrnpassion_orders.order_id |  | Order paid |
| `payment_method` | NVARCHAR(10) | no |  | IN (CASH, PAYMONGO) | Cash or PayMongo |
| `payment_channel` | NVARCHAR(20) | yes |  |  | PayMongo method used: gcash, paymaya, card, qrph… |
| `amount` | DECIMAL(10,2) | no |  |  | Amount charged |
| `amount_tendered` | DECIMAL(10,2) | yes |  |  | Cash handed over |
| `change_given` | DECIMAL(10,2) | yes |  |  | Change returned |
| `payment_status` | NVARCHAR(10) | no |  | DEFAULT 'PENDING'<br>IN (PENDING, PAID, FAILED, EXPIRED, REFUNDED) | State of this payment |
| `paymongo_checkout_session_id` | NVARCHAR(60) | yes |  |  | cs_… id of the Checkout Session |
| `paymongo_payment_id` | NVARCHAR(60) | yes |  |  | pay_… id of the successful payment |
| `checkout_url` | NVARCHAR(255) | yes |  |  | PayMongo hosted checkout link |
| `received_by` | INT | yes | FK → lrnpassion_users.user_id |  | Staff who received cash |
| `paid_at` | DATETIME2(0) | yes |  |  | When it was paid |
| `failure_reason` | NVARCHAR(255) | yes |  |  | Why it failed |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |

- Check: `amount >= 0`

### lrnpassion_paymongo_webhook_events

Raw PayMongo webhook calls (checkout_session.payment.paid…) kept for verification and re-processing.  
Demo rows: 258

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `webhook_event_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `paymongo_event_id` | NVARCHAR(60) | no | UQ |  | evt_… id from PayMongo (prevents double processing) |
| `event_type` | NVARCHAR(60) | no |  |  | e.g. checkout_session.payment.paid |
| `payment_id` | INT | yes | FK → lrnpassion_payments.payment_id |  | Payment the event is about |
| `payload` | NVARCHAR(MAX) | no |  |  | Full JSON body |
| `signature_valid` | BIT | no |  | DEFAULT 0 | Paymongo-Signature header checked |
| `processing_status` | NVARCHAR(12) | no |  | DEFAULT 'RECEIVED'<br>IN (RECEIVED, PROCESSED, FAILED, IGNORED) | What the system did with it |
| `received_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When it arrived |
| `processed_at` | DATETIME2(0) | yes |  |  | When it was processed |

### lrnpassion_order_ratings

Optional customer rating of a completed order (one per order). Rating moves the order to Rated.  
Demo rows: 153

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `order_id` | INT | no | PK<br>FK → lrnpassion_orders.order_id |  | Order rated |
| `rating` | TINYINT | no |  |  | 1–5 stars |
| `comment` | NVARCHAR(500) | yes |  |  | Feedback |
| `show_on_home` | BIT | no |  | DEFAULT 1 | 1 = can appear in the Reviews section of the home page |
| `rated_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When |

- Check: `rating BETWEEN 1 AND 5`

### lrnpassion_order_messages

Text chat saved per order: the customer and any number of staff in one thread (no calls).  
Demo rows: 109

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `message_id` | BIGINT | no | PK | IDENTITY(1,1) | Primary key |
| `order_id` | INT | no | FK → lrnpassion_orders.order_id |  | Order the chat belongs to |
| `sender_id` | INT | no | FK → lrnpassion_users.user_id |  | Customer or staff who wrote it |
| `sender_side` | NVARCHAR(10) | no |  | IN (CUSTOMER, STAFF) | Which side of the chat |
| `body` | NVARCHAR(1000) | no |  |  | Message text |
| `sent_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When it was sent |

- Index on (order_id, sent_at)

### lrnpassion_order_message_reads

How far each person has read an order's chat (for unread badges).  
Demo rows: 99

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `order_id` | INT | no | PK<br>FK → lrnpassion_orders.order_id |  | Order chat |
| `user_id` | INT | no | PK<br>FK → lrnpassion_users.user_id |  | Reader |
| `last_read_message_id` | BIGINT | yes | FK → lrnpassion_order_messages.message_id |  | Last message they have seen |
| `read_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When |

## Delivery & compound map

### lrnpassion_lrn_buildings

Buildings on the La Rose Noire aerial map. Each has a clickable outline (percent of the map) and a box the map zooms to.  
Demo rows: 2

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `building_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `building_code` | NVARCHAR(10) | no | UQ (rows in use) |  | Short code shown on the map |
| `building_name` | NVARCHAR(80) | no |  |  | Building name |
| `description` | NVARCHAR(255) | yes |  |  | What is inside |
| `map_x` | DECIMAL(5,2) | no |  |  | Left edge on the compound map, % of width |
| `map_y` | DECIMAL(5,2) | no |  |  | Top edge on the compound map, % of height |
| `map_w` | DECIMAL(5,2) | no |  |  | Width on the compound map, % of width |
| `map_h` | DECIMAL(5,2) | no |  |  | Height on the compound map, % of height |
| `map_points` | NVARCHAR(400) | yes |  |  | Outline on the map as x,y pairs in % (e.g. '34,62 72,62 72,84'); empty means the box above |
| `sort_order` | INT | no |  | DEFAULT 0 | Order in the drop-down |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

### lrnpassion_lrn_rooms

Rooms inside a building, shown as pins on the building's floor plan. Several departments can share one room.  
Demo rows: 21

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `room_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `building_id` | INT | no | FK → lrnpassion_lrn_buildings.building_id |  | Building |
| `room_code` | NVARCHAR(10) | no |  |  | Short code, e.g. 2F-04 |
| `room_name` | NVARCHAR(80) | no |  |  | Room name |
| `floor_label` | NVARCHAR(20) | no |  |  | Floor, e.g. Ground, 2nd floor |
| `pin_x` | DECIMAL(5,2) | no |  |  | Pin position on the floor plan, % of width |
| `pin_y` | DECIMAL(5,2) | no |  |  | Pin position on the floor plan, % of height |
| `sort_order` | INT | no |  | DEFAULT 0 | Order in the drop-down |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

- Unique among rows in use (archived_at IS NULL): (building_id, room_code); re-adding after archiving adds a new row

### lrnpassion_order_deliveries

Where a DELIVERY order goes: a pin on Google Maps inside Pampanga, or a room in the La Rose Noire compound plus the department to look for.  
Demo rows: 219

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `order_id` | INT | no | PK<br>FK → lrnpassion_orders.order_id |  | Order delivered |
| `delivery_area` | NVARCHAR(10) | no |  | IN (MAP, LRN) | MAP = Google Maps pin in Pampanga, LRN = inside La Rose Noire |
| `address_text` | NVARCHAR(255) | no |  |  | Readable address or building and room |
| `city` | NVARCHAR(40) | yes |  |  | City or municipality in Pampanga (MAP deliveries) |
| `latitude` | DECIMAL(9,6) | yes |  |  | Pin latitude (MAP deliveries) |
| `longitude` | DECIMAL(9,6) | yes |  |  | Pin longitude (MAP deliveries) |
| `room_id` | INT | yes | FK → lrnpassion_lrn_rooms.room_id |  | Room inside La Rose Noire (LRN deliveries) |
| `department` | NVARCHAR(100) | yes |  |  | Department to look for in that room (LRN deliveries) |
| `landmark` | NVARCHAR(255) | yes |  |  | Directions for the runner |
| `runner_id` | INT | yes | FK → lrnpassion_users.user_id |  | Staff delivering the order |
| `dispatched_at` | DATETIME2(0) | yes |  |  | Left Passion |
| `delivered_at` | DATETIME2(0) | yes |  |  | Handed to the customer |

- Check: `(delivery_area = 'MAP' AND latitude IS NOT NULL AND longitude IS NOT NULL) OR (delivery_area = 'LRN' AND room_id IS NOT NULL)`

## Home page builder

### lrnpassion_site_sections

Sections of the public home page in the order shown. One section per type; each type has ready-made templates (designs) to choose from. Removing a section archives it, and adding the type again restores it.  
Demo rows: 8

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `section_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `section_type` | NVARCHAR(15) | no | UQ (rows in use) | IN (CAROUSEL, FEATURED, MENU, ABOUT, EVENTS, VISIT, REVIEWS, GALLERY, STEPS, CALENDAR) | Kind of section (one of each) |
| `template_code` | NVARCHAR(30) | no |  |  | Chosen design, e.g. grid-4, split-left |
| `heading` | NVARCHAR(120) | yes |  |  | Section heading |
| `subheading` | NVARCHAR(255) | yes |  |  | Line under the heading |
| `body` | NVARCHAR(2000) | yes |  |  | Paragraphs (About us) |
| `image_path` | NVARCHAR(255) | yes |  |  | Section photo (About us) |
| `settings_json` | NVARCHAR(MAX) | yes |  |  | Template options as JSON (e.g. how many items) |
| `display_order` | INT | no |  | DEFAULT 0 | Position on the page |
| `is_visible` | BIT | no |  | DEFAULT 1 | 0 = hidden but kept |
| `updated_by` | INT | yes | FK → lrnpassion_users.user_id |  | Admin who last changed it |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |
| `archived_at` | DATETIME2(0) | yes |  |  | When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

### lrnpassion_carousel_slides

Slides of the home page carousel: a photo, a video or a product spotlight, each with text, buttons and an animation.  
Demo rows: 4

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `slide_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `slide_type` | NVARCHAR(10) | no |  | IN (IMAGE, VIDEO, PRODUCT) | What the slide shows |
| `heading` | NVARCHAR(120) | yes |  |  | Big line on the slide |
| `body` | NVARCHAR(300) | yes |  |  | Smaller text |
| `media_path` | NVARCHAR(255) | yes |  |  | Uploaded photo or video file |
| `video_url` | NVARCHAR(255) | yes |  |  | YouTube or MP4 link (VIDEO slides) |
| `product_id` | INT | yes | FK → lrnpassion_products.product_id |  | Product shown (PRODUCT slides) |
| `animation` | NVARCHAR(12) | no |  | DEFAULT 'FADE'<br>IN (FADE, SLIDE, ZOOM, KEN_BURNS, NONE) | How the slide comes in |
| `text_position` | NVARCHAR(10) | no |  | DEFAULT 'LEFT'<br>IN (LEFT, CENTER, RIGHT) | Where the text sits |
| `overlay` | NVARCHAR(10) | no |  | DEFAULT 'DARK'<br>IN (DARK, LIGHT, NONE) | Tint over the media so text stays readable |
| `duration_seconds` | TINYINT | no |  | DEFAULT 6 | Seconds before the next slide |
| `display_order` | INT | no |  | DEFAULT 0 | Order in the carousel |
| `is_visible` | BIT | no |  | DEFAULT 1 | 0 = hidden but kept |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |
| `archived_at` | DATETIME2(0) | yes |  |  | When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

### lrnpassion_carousel_slide_buttons

Buttons on a carousel slide (Order now, See the menu…).  
Demo rows: 4

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `button_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `slide_id` | INT | no | FK → lrnpassion_carousel_slides.slide_id |  | Slide |
| `label` | NVARCHAR(40) | no |  |  | Button text |
| `link_url` | NVARCHAR(255) | no |  |  | Where it goes (#menu, a page or a full URL) |
| `button_style` | NVARCHAR(10) | no |  | DEFAULT 'PRIMARY'<br>IN (PRIMARY, SECONDARY, LIGHT) | Look of the button |
| `sort_order` | INT | no |  | DEFAULT 0 | Order on the slide |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

### lrnpassion_featured_items

Products featured on the home page and at the top of the Order page, with an optional imported photo.  
Demo rows: 7

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `featured_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `product_id` | INT | no | FK → lrnpassion_products.product_id<br>UQ (rows in use) |  | Product featured |
| `custom_image_path` | NVARCHAR(255) | yes |  |  | Photo imported for the feature (NULL = product photo) |
| `tagline` | NVARCHAR(120) | yes |  |  | Short line shown with it |
| `display_order` | INT | no |  | DEFAULT 0 | Order shown |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `archived_at` | DATETIME2(0) | yes |  |  | When the row was archived (NULL = in use). Nothing is ever deleted; archiving hides it |

### lrnpassion_site_events

Events shown in the Events section (workshops, bake sales, holiday pre-orders).  
Demo rows: 3

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `event_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `title` | NVARCHAR(120) | no |  |  | Event name |
| `description` | NVARCHAR(1000) | yes |  |  | Details |
| `image_path` | NVARCHAR(255) | yes |  |  | Event photo |
| `starts_at` | DATETIME2(0) | no |  |  | Start |
| `ends_at` | DATETIME2(0) | yes |  |  | End |
| `venue` | NVARCHAR(120) | yes |  |  | Where |
| `button_label` | NVARCHAR(40) | yes |  |  | Optional button text |
| `button_link` | NVARCHAR(255) | yes |  |  | Optional button link |
| `is_visible` | BIT | no |  | DEFAULT 1 | 0 = hidden but kept |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `updated_at` | DATETIME2(0) | yes |  |  | When the row was last changed |
| `archived_at` | DATETIME2(0) | yes |  |  | When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

### lrnpassion_gallery_photos

Photos in the Gallery section.  
Demo rows: 6

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `photo_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `image_path` | NVARCHAR(255) | no |  |  | Photo file |
| `caption` | NVARCHAR(150) | yes |  |  | Caption |
| `display_order` | INT | no |  | DEFAULT 0 | Order shown |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |
| `archived_at` | DATETIME2(0) | yes |  |  | When an admin archived it (NULL = not archived). Archived rows are hidden and can be restored from Manage → Archive |
| `deleted_at` | DATETIME2(0) | yes |  |  | When it was deleted (NULL = not deleted). Deleted rows are hidden for good; the row stays as a record |

## System & audit

### lrnpassion_notifications

In-app messages, e.g. 'Your order is out for delivery' or 'New message about PSN-…'.  
Demo rows: 140

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `notification_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `user_id` | INT | no | FK → lrnpassion_users.user_id |  | Who gets it |
| `order_id` | INT | yes | FK → lrnpassion_orders.order_id |  | Related order |
| `title` | NVARCHAR(100) | no |  |  | Headline |
| `message` | NVARCHAR(255) | no |  |  | Body |
| `is_read` | BIT | no |  | DEFAULT 0 | 1 = opened |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |

### lrnpassion_audit_logs

Who did what, when: sign-ins, creates, updates, archives, restores, status changes, payments and grades.  
Demo rows: 66

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `audit_id` | BIGINT | no | PK | IDENTITY(1,1) | Primary key |
| `user_id` | INT | yes | FK → lrnpassion_users.user_id |  | Who did it (NULL = system or failed sign-in) |
| `action` | NVARCHAR(20) | no |  | IN (CREATE, UPDATE, ARCHIVE, RESTORE, DELETE, LOGIN, LOGOUT, LOGIN_FAILED, STATUS_CHANGE, PAYMENT, GRADE) | Kind of action |
| `module` | NVARCHAR(50) | no |  |  | Area of the system, e.g. Menu |
| `table_name` | NVARCHAR(60) | yes |  |  | Table affected |
| `record_id` | NVARCHAR(40) | yes |  |  | Key of the row affected |
| `description` | NVARCHAR(500) | no |  |  | Readable summary |
| `old_values` | NVARCHAR(MAX) | yes |  |  | JSON before the change |
| `new_values` | NVARCHAR(MAX) | yes |  |  | JSON after the change |
| `ip_address` | NVARCHAR(45) | yes |  |  | Client IP |
| `user_agent` | NVARCHAR(255) | yes |  |  | Browser |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When the row was created |

- Index on (created_at)
- Index on (module, action)

### lrnpassion_system_settings

Café information and options editable by admins (address, hours, delivery fee…). Secrets such as API keys stay in config files, not here.  
Demo rows: 18

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `setting_key` | NVARCHAR(60) | no | PK |  | Setting name |
| `setting_value` | NVARCHAR(1000) | yes |  |  | Value (NULL = left empty, e.g. an optional field) |
| `description` | NVARCHAR(255) | yes |  |  | What the setting controls |
| `updated_by` | INT | yes | FK → lrnpassion_users.user_id |  | Admin who last changed it |
| `updated_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | Last change |

### lrnpassion_cafe_special_days

Dates that differ from the usual opening days in Settings: closed all day, a half day with its own hours, or open on a usual day off. Changing a date archives its row and adds a new one; archiving puts the date back to the usual.  
Demo rows: 2

| Column | Type | Null | Key | Default / rule | Description |
|---|---|---|---|---|---|
| `special_day_id` | INT | no | PK | IDENTITY(1,1) | Primary key |
| `special_date` | DATE | no |  |  | The date (one row in effect per date) |
| `day_type` | NVARCHAR(10) | no |  | IN (CLOSED, HALF_DAY, OPEN) | CLOSED = closed all day, HALF_DAY = open only from open_time to close_time, OPEN = open on a usual day off |
| `open_time` | TIME(0) | yes |  |  | Opening time for HALF_DAY or OPEN (NULL = usual opening time) |
| `close_time` | TIME(0) | yes |  |  | Closing time for HALF_DAY or OPEN (NULL = usual closing time) |
| `reason` | NVARCHAR(20) | yes |  | IN (PRIVATE_EVENT, HOLIDAY, STAFF_TRAINING, MAINTENANCE, OTHER) | Why the day is different, e.g. PRIVATE_EVENT for a rented birthday party |
| `note` | NVARCHAR(100) | yes |  |  | Shown to customers, e.g. Christmas Day, Birthday booking |
| `created_by` | INT | yes | FK → lrnpassion_users.user_id |  | Admin who set it |
| `created_at` | DATETIME2(0) | no |  | DEFAULT SYSDATETIME() | When it was set |
| `archived_at` | DATETIME2(0) | yes |  |  | When it was changed or the date went back to the usual (NULL = in effect) |

- Unique among rows in use (archived_at IS NULL): (special_date); re-adding after archiving adds a new row
- Check: `open_time IS NULL OR close_time IS NULL OR open_time < close_time`

## Relationships

| Parent | Child (FK column) | Each parent has | Each child has |
|---|---|---|---|
| lrnpassion_users | lrnpassion_users.`created_by` | zero or many users | zero or one users |
| lrnpassion_users | lrnpassion_user_roles.`user_id` | zero or many user_roles | exactly one users |
| lrnpassion_roles | lrnpassion_user_roles.`role_id` | zero or many user_roles | exactly one roles |
| lrnpassion_users | lrnpassion_user_roles.`assigned_by` | zero or many user_roles | zero or one users |
| lrnpassion_users | lrnpassion_scholars.`user_id` | zero or one scholars | exactly one users |
| lrnpassion_scholar_batches | lrnpassion_scholars.`batch_id` | zero or many scholars | exactly one scholar_batches |
| lrnpassion_users | lrnpassion_duty_assignments.`staff_id` | zero or many duty_assignments | exactly one users |
| lrnpassion_shifts | lrnpassion_duty_assignments.`shift_id` | zero or many duty_assignments | zero or one shifts |
| lrnpassion_users | lrnpassion_duty_assignments.`assigned_by` | zero or many duty_assignments | zero or one users |
| lrnpassion_duty_assignments | lrnpassion_duty_assignment_stations.`assignment_id` | zero or many duty_assignment_stations | exactly one duty_assignments |
| lrnpassion_stations | lrnpassion_duty_assignment_stations.`station_id` | zero or many duty_assignment_stations | exactly one stations |
| lrnpassion_users | lrnpassion_schedule_days.`updated_by` | zero or many schedule_days | zero or one users |
| lrnpassion_duty_assignments | lrnpassion_duty_grades.`assignment_id` | zero or one duty_grades | exactly one duty_assignments |
| lrnpassion_users | lrnpassion_duty_grades.`graded_by` | zero or many duty_grades | exactly one users |
| lrnpassion_categories | lrnpassion_products.`category_id` | zero or many products | exactly one categories |
| lrnpassion_products | lrnpassion_product_sizes.`product_id` | zero or many product_sizes | exactly one products |
| lrnpassion_addon_groups | lrnpassion_addons.`addon_group_id` | one or many addons | exactly one addon_groups |
| lrnpassion_ingredients | lrnpassion_addons.`ingredient_id` | zero or many addons | zero or one ingredients |
| lrnpassion_products | lrnpassion_product_ingredients.`product_id` | zero or many product_ingredients | exactly one products |
| lrnpassion_product_sizes | lrnpassion_product_ingredients.`size_id` | zero or many product_ingredients | zero or one product_sizes |
| lrnpassion_ingredients | lrnpassion_product_ingredients.`ingredient_id` | zero or many product_ingredients | exactly one ingredients |
| lrnpassion_products | lrnpassion_product_addon_groups.`product_id` | zero or many product_addon_groups | exactly one products |
| lrnpassion_addon_groups | lrnpassion_product_addon_groups.`addon_group_id` | zero or many product_addon_groups | exactly one addon_groups |
| lrnpassion_users | lrnpassion_customer_favorites.`user_id` | zero or many customer_favorites | exactly one users |
| lrnpassion_products | lrnpassion_customer_favorites.`product_id` | zero or many customer_favorites | exactly one products |
| lrnpassion_products | lrnpassion_inventory_batches.`product_id` | zero or many inventory_batches | exactly one products |
| lrnpassion_inventory_batches | lrnpassion_inventory_batches.`parent_batch_id` | zero or many inventory_batches | zero or one inventory_batches |
| lrnpassion_users | lrnpassion_inventory_batches.`created_by` | zero or many inventory_batches | zero or one users |
| lrnpassion_inventory_batches | lrnpassion_inventory_movements.`batch_id` | one or many inventory_movements | exactly one inventory_batches |
| lrnpassion_order_items | lrnpassion_inventory_movements.`order_item_id` | zero or many inventory_movements | zero or one order_items |
| lrnpassion_users | lrnpassion_inventory_movements.`performed_by` | zero or many inventory_movements | zero or one users |
| lrnpassion_users | lrnpassion_orders.`customer_id` | zero or many orders | zero or one users |
| lrnpassion_order_statuses | lrnpassion_orders.`status_id` | zero or many orders | exactly one order_statuses |
| lrnpassion_users | lrnpassion_orders.`taken_by` | zero or many orders | zero or one users |
| lrnpassion_users | lrnpassion_orders.`cancelled_by` | zero or many orders | zero or one users |
| lrnpassion_orders | lrnpassion_order_items.`order_id` | one or many order_items | exactly one orders |
| lrnpassion_products | lrnpassion_order_items.`product_id` | zero or many order_items | exactly one products |
| lrnpassion_product_sizes | lrnpassion_order_items.`size_id` | zero or many order_items | zero or one product_sizes |
| lrnpassion_order_items | lrnpassion_order_item_addons.`order_item_id` | zero or many order_item_addons | exactly one order_items |
| lrnpassion_addons | lrnpassion_order_item_addons.`addon_id` | zero or many order_item_addons | exactly one addons |
| lrnpassion_ingredients | lrnpassion_ingredient_movements.`ingredient_id` | one or many ingredient_movements | exactly one ingredients |
| lrnpassion_order_items | lrnpassion_ingredient_movements.`order_item_id` | zero or many ingredient_movements | zero or one order_items |
| lrnpassion_users | lrnpassion_ingredient_movements.`performed_by` | zero or many ingredient_movements | zero or one users |
| lrnpassion_orders | lrnpassion_order_status_history.`order_id` | one or many order_status_history | exactly one orders |
| lrnpassion_order_statuses | lrnpassion_order_status_history.`status_id` | zero or many order_status_history | exactly one order_statuses |
| lrnpassion_users | lrnpassion_order_status_history.`changed_by` | zero or many order_status_history | zero or one users |
| lrnpassion_orders | lrnpassion_payments.`order_id` | zero or many payments | exactly one orders |
| lrnpassion_users | lrnpassion_payments.`received_by` | zero or many payments | zero or one users |
| lrnpassion_payments | lrnpassion_paymongo_webhook_events.`payment_id` | zero or many paymongo_webhook_events | zero or one payments |
| lrnpassion_orders | lrnpassion_order_ratings.`order_id` | zero or one order_ratings | exactly one orders |
| lrnpassion_orders | lrnpassion_order_messages.`order_id` | zero or many order_messages | exactly one orders |
| lrnpassion_users | lrnpassion_order_messages.`sender_id` | zero or many order_messages | exactly one users |
| lrnpassion_orders | lrnpassion_order_message_reads.`order_id` | zero or many order_message_reads | exactly one orders |
| lrnpassion_users | lrnpassion_order_message_reads.`user_id` | zero or many order_message_reads | exactly one users |
| lrnpassion_order_messages | lrnpassion_order_message_reads.`last_read_message_id` | zero or many order_message_reads | zero or one order_messages |
| lrnpassion_lrn_buildings | lrnpassion_lrn_rooms.`building_id` | one or many lrn_rooms | exactly one lrn_buildings |
| lrnpassion_orders | lrnpassion_order_deliveries.`order_id` | zero or one order_deliveries | exactly one orders |
| lrnpassion_lrn_rooms | lrnpassion_order_deliveries.`room_id` | zero or many order_deliveries | zero or one lrn_rooms |
| lrnpassion_users | lrnpassion_order_deliveries.`runner_id` | zero or many order_deliveries | zero or one users |
| lrnpassion_users | lrnpassion_site_sections.`updated_by` | zero or many site_sections | zero or one users |
| lrnpassion_products | lrnpassion_carousel_slides.`product_id` | zero or many carousel_slides | zero or one products |
| lrnpassion_carousel_slides | lrnpassion_carousel_slide_buttons.`slide_id` | zero or many carousel_slide_buttons | exactly one carousel_slides |
| lrnpassion_products | lrnpassion_featured_items.`product_id` | zero or one featured_items | exactly one products |
| lrnpassion_users | lrnpassion_notifications.`user_id` | zero or many notifications | exactly one users |
| lrnpassion_orders | lrnpassion_notifications.`order_id` | zero or many notifications | zero or one orders |
| lrnpassion_users | lrnpassion_audit_logs.`user_id` | zero or many audit_logs | zero or one users |
| lrnpassion_users | lrnpassion_system_settings.`updated_by` | zero or many system_settings | zero or one users |
| lrnpassion_users | lrnpassion_cafe_special_days.`created_by` | zero or many cafe_special_days | zero or one users |
