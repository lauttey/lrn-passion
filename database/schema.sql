/* ==========================================================================
   La Rose Noire Passion — database schema
   Target : Microsoft SQL Server 2019 or later (tested syntax for SSMS v22)
   Tables : 46   Relationships: 68
   Run    : in SSMS, connected to the server that holds LRNPH_OJT, press F5. Then run seed.sql.
   Safe   : it only creates, and on a re-run drops, the lrnpassion_ tables and views; nothing else
            in LRNPH_OJT is touched. A re-run wipes the lrnpassion_ data, so run it once.
   Naming : tables are lrnpassion_<name> (system_data), snake_case, <singular>_id keys,
            PK_/FK_/UQ_/CK_/DF_/IX_ constraint prefixes
   ========================================================================== */

USE LRNPH_OJT;
GO
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;   -- needed for the filtered unique indexes (unique among rows in use)
GO

/* Re-runnable: drop views and tables in reverse dependency order */
DROP VIEW IF EXISTS dbo.lrnpassion_vw_staff_grades;
DROP VIEW IF EXISTS dbo.lrnpassion_vw_daily_sales;
DROP VIEW IF EXISTS dbo.lrnpassion_vw_product_availability;
DROP TABLE IF EXISTS dbo.lrnpassion_cafe_special_days;
DROP TABLE IF EXISTS dbo.lrnpassion_system_settings;
DROP TABLE IF EXISTS dbo.lrnpassion_audit_logs;
DROP TABLE IF EXISTS dbo.lrnpassion_notifications;
DROP TABLE IF EXISTS dbo.lrnpassion_gallery_photos;
DROP TABLE IF EXISTS dbo.lrnpassion_site_events;
DROP TABLE IF EXISTS dbo.lrnpassion_featured_items;
DROP TABLE IF EXISTS dbo.lrnpassion_carousel_slide_buttons;
DROP TABLE IF EXISTS dbo.lrnpassion_carousel_slides;
DROP TABLE IF EXISTS dbo.lrnpassion_site_sections;
DROP TABLE IF EXISTS dbo.lrnpassion_order_deliveries;
DROP TABLE IF EXISTS dbo.lrnpassion_lrn_rooms;
DROP TABLE IF EXISTS dbo.lrnpassion_lrn_buildings;
DROP TABLE IF EXISTS dbo.lrnpassion_order_message_reads;
DROP TABLE IF EXISTS dbo.lrnpassion_order_messages;
DROP TABLE IF EXISTS dbo.lrnpassion_order_ratings;
DROP TABLE IF EXISTS dbo.lrnpassion_paymongo_webhook_events;
DROP TABLE IF EXISTS dbo.lrnpassion_payments;
DROP TABLE IF EXISTS dbo.lrnpassion_order_status_history;
DROP TABLE IF EXISTS dbo.lrnpassion_ingredient_movements;
DROP TABLE IF EXISTS dbo.lrnpassion_order_item_addons;
DROP TABLE IF EXISTS dbo.lrnpassion_inventory_movements;
DROP TABLE IF EXISTS dbo.lrnpassion_order_items;
DROP TABLE IF EXISTS dbo.lrnpassion_orders;
DROP TABLE IF EXISTS dbo.lrnpassion_order_statuses;
DROP TABLE IF EXISTS dbo.lrnpassion_inventory_batches;
DROP TABLE IF EXISTS dbo.lrnpassion_customer_favorites;
DROP TABLE IF EXISTS dbo.lrnpassion_product_addon_groups;
DROP TABLE IF EXISTS dbo.lrnpassion_product_ingredients;
DROP TABLE IF EXISTS dbo.lrnpassion_addons;
DROP TABLE IF EXISTS dbo.lrnpassion_ingredients;
DROP TABLE IF EXISTS dbo.lrnpassion_addon_groups;
DROP TABLE IF EXISTS dbo.lrnpassion_product_sizes;
DROP TABLE IF EXISTS dbo.lrnpassion_products;
DROP TABLE IF EXISTS dbo.lrnpassion_categories;
DROP TABLE IF EXISTS dbo.lrnpassion_duty_grades;
DROP TABLE IF EXISTS dbo.lrnpassion_schedule_days;
DROP TABLE IF EXISTS dbo.lrnpassion_duty_assignment_stations;
DROP TABLE IF EXISTS dbo.lrnpassion_duty_assignments;
DROP TABLE IF EXISTS dbo.lrnpassion_shifts;
DROP TABLE IF EXISTS dbo.lrnpassion_stations;
DROP TABLE IF EXISTS dbo.lrnpassion_scholars;
DROP TABLE IF EXISTS dbo.lrnpassion_scholar_batches;
DROP TABLE IF EXISTS dbo.lrnpassion_user_roles;
DROP TABLE IF EXISTS dbo.lrnpassion_roles;
DROP TABLE IF EXISTS dbo.lrnpassion_users;
GO

/* ---- lrnpassion_users — Users & access ----
   Every person with an account. Customers sign up themselves; admins create Staff, Supervisor and Admin accounts. One account can hold several roles (user_roles). */
CREATE TABLE dbo.lrnpassion_users (
    user_id INT IDENTITY(1,1) NOT NULL,
    first_name NVARCHAR(50) NOT NULL,
    last_name NVARCHAR(50) NOT NULL,
    email NVARCHAR(150) NOT NULL,
    contact_number NVARCHAR(20) NULL,
    password_hash NVARCHAR(255) NOT NULL,
    account_status NVARCHAR(20) NOT NULL CONSTRAINT DF_lrnpassion_users_account_status DEFAULT ('ACTIVE'),
    created_by INT NULL,
    last_login_at DATETIME2(0) NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_users_created_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_users PRIMARY KEY (user_id),
    CONSTRAINT CK_lrnpassion_users_account_status CHECK (account_status IN ('ACTIVE', 'INACTIVE', 'SUSPENDED')),
    CONSTRAINT FK_lrnpassion_users_created_by FOREIGN KEY (created_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_users_created_by ON dbo.lrnpassion_users (created_by);
CREATE UNIQUE INDEX UX_lrnpassion_users_email ON dbo.lrnpassion_users (email) WHERE deleted_at IS NULL;
GO

/* ---- lrnpassion_roles — Users & access ----
   The four roles: Customer, Staff, Supervisor (runs the café day to day: today, analytics, order history, inventory, schedule and grades, home page, menu) and Admin (stations, users, settings, activity log). The left-side navigation shows the pages of every role the user holds, and each page checks the role again on the server. */
CREATE TABLE dbo.lrnpassion_roles (
    role_id INT IDENTITY(1,1) NOT NULL,
    role_code NVARCHAR(20) NOT NULL,
    role_name NVARCHAR(50) NOT NULL,
    description NVARCHAR(255) NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_roles_created_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_roles PRIMARY KEY (role_id),
    CONSTRAINT UQ_lrnpassion_roles_role_code UNIQUE (role_code),
    CONSTRAINT CK_lrnpassion_roles_role_code CHECK (role_code IN ('CUSTOMER', 'STAFF', 'ADMIN', 'SUPERVISOR'))
);
GO

/* ---- lrnpassion_user_roles — Users & access ----
   Which roles each user holds (many-to-many). Roles stack: a scholar can be Staff and Customer, a trainer Staff and Supervisor. */
CREATE TABLE dbo.lrnpassion_user_roles (
    user_role_id INT IDENTITY(1,1) NOT NULL,
    user_id INT NOT NULL,
    role_id INT NOT NULL,
    assigned_by INT NULL,
    assigned_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_user_roles_assigned_at DEFAULT (SYSDATETIME()),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_user_roles PRIMARY KEY (user_role_id),
    CONSTRAINT FK_lrnpassion_user_roles_user_id FOREIGN KEY (user_id) REFERENCES dbo.lrnpassion_users (user_id),
    CONSTRAINT FK_lrnpassion_user_roles_role_id FOREIGN KEY (role_id) REFERENCES dbo.lrnpassion_roles (role_id),
    CONSTRAINT FK_lrnpassion_user_roles_assigned_by FOREIGN KEY (assigned_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_user_roles_user_id ON dbo.lrnpassion_user_roles (user_id);
CREATE INDEX IX_lrnpassion_user_roles_role_id ON dbo.lrnpassion_user_roles (role_id);
CREATE INDEX IX_lrnpassion_user_roles_assigned_by ON dbo.lrnpassion_user_roles (assigned_by);
CREATE UNIQUE INDEX UX_lrnpassion_user_roles_user_id_role_id ON dbo.lrnpassion_user_roles (user_id, role_id) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_scholar_batches — Scholars & schedule ----
   Intake batches of scholars that train together. */
CREATE TABLE dbo.lrnpassion_scholar_batches (
    batch_id INT IDENTITY(1,1) NOT NULL,
    batch_code NVARCHAR(30) NOT NULL,
    batch_name NVARCHAR(100) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    batch_status NVARCHAR(20) NOT NULL CONSTRAINT DF_lrnpassion_scholar_batches_batch_status DEFAULT ('UPCOMING'),
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_scholar_batches_created_at DEFAULT (SYSDATETIME()),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_scholar_batches PRIMARY KEY (batch_id),
    CONSTRAINT CK_lrnpassion_scholar_batches_batch_status CHECK (batch_status IN ('UPCOMING', 'ONGOING', 'GRADUATED')),
    CONSTRAINT CK_lrnpassion_scholar_batches_dates CHECK (end_date > start_date)
);
CREATE UNIQUE INDEX UX_lrnpassion_scholar_batches_batch_code ON dbo.lrnpassion_scholar_batches (batch_code) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_scholars — Scholars & schedule ----
   Scholar details kept on a Staff account: foundation ID, batch and training dates. */
CREATE TABLE dbo.lrnpassion_scholars (
    scholar_id INT IDENTITY(1,1) NOT NULL,
    user_id INT NOT NULL,
    scholar_no NVARCHAR(30) NOT NULL,
    batch_id INT NOT NULL,
    training_start DATE NOT NULL,
    training_end DATE NOT NULL,
    training_status NVARCHAR(20) NOT NULL CONSTRAINT DF_lrnpassion_scholars_training_status DEFAULT ('IN_TRAINING'),
    remarks NVARCHAR(500) NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_scholars_created_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_scholars PRIMARY KEY (scholar_id),
    CONSTRAINT CK_lrnpassion_scholars_training_status CHECK (training_status IN ('IN_TRAINING', 'ON_LEAVE', 'GRADUATED', 'DROPPED')),
    CONSTRAINT CK_lrnpassion_scholars_dates CHECK (training_end > training_start),
    CONSTRAINT FK_lrnpassion_scholars_user_id FOREIGN KEY (user_id) REFERENCES dbo.lrnpassion_users (user_id),
    CONSTRAINT FK_lrnpassion_scholars_batch_id FOREIGN KEY (batch_id) REFERENCES dbo.lrnpassion_scholar_batches (batch_id)
);
CREATE INDEX IX_lrnpassion_scholars_user_id ON dbo.lrnpassion_scholars (user_id);
CREATE INDEX IX_lrnpassion_scholars_batch_id ON dbo.lrnpassion_scholars (batch_id);
CREATE UNIQUE INDEX UX_lrnpassion_scholars_user_id ON dbo.lrnpassion_scholars (user_id) WHERE archived_at IS NULL;
CREATE UNIQUE INDEX UX_lrnpassion_scholars_scholar_no ON dbo.lrnpassion_scholars (scholar_no) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_stations — Scholars & schedule ----
   Work stations a staff member can cover in a day (Barista bar, Cashier, Oven, Dine-in service, Runner…). Shown as the day's roles on the schedule. Admins add, edit, reorder, archive and delete them on Manage → Stations. */
CREATE TABLE dbo.lrnpassion_stations (
    station_id INT IDENTITY(1,1) NOT NULL,
    station_name NVARCHAR(60) NOT NULL,
    short_name NVARCHAR(12) NOT NULL,
    color_hex NVARCHAR(7) NOT NULL,
    description NVARCHAR(255) NULL,
    sort_order INT NOT NULL CONSTRAINT DF_lrnpassion_stations_sort_order DEFAULT (0),
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_stations PRIMARY KEY (station_id)
);
CREATE UNIQUE INDEX UX_lrnpassion_stations_station_name ON dbo.lrnpassion_stations (station_name) WHERE deleted_at IS NULL;
GO

/* ---- lrnpassion_shifts — Scholars & schedule ----
   Shift templates used on the schedule. */
CREATE TABLE dbo.lrnpassion_shifts (
    shift_id INT IDENTITY(1,1) NOT NULL,
    shift_name NVARCHAR(30) NOT NULL,
    start_time TIME(0) NOT NULL,
    end_time TIME(0) NOT NULL,
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_shifts PRIMARY KEY (shift_id),
    CONSTRAINT CK_lrnpassion_shifts_times CHECK (end_time > start_time)
);
CREATE UNIQUE INDEX UX_lrnpassion_shifts_shift_name ON dbo.lrnpassion_shifts (shift_name) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_duty_assignments — Scholars & schedule ----
   One day on the schedule for one staff member: a shift with the stations they cover, or a day on leave. The stations are in duty_assignment_stations (one or more). */
CREATE TABLE dbo.lrnpassion_duty_assignments (
    assignment_id INT IDENTITY(1,1) NOT NULL,
    staff_id INT NOT NULL,
    duty_date DATE NOT NULL,
    duty_type NVARCHAR(10) NOT NULL CONSTRAINT DF_lrnpassion_duty_assignments_duty_type DEFAULT ('WORK'),
    shift_id INT NULL,
    start_time TIME(0) NULL,
    end_time TIME(0) NULL,
    is_whole_day BIT NOT NULL CONSTRAINT DF_lrnpassion_duty_assignments_is_whole_day DEFAULT (0),
    notes NVARCHAR(255) NULL,
    assigned_by INT NULL,
    is_automatic BIT NOT NULL CONSTRAINT DF_lrnpassion_duty_assignments_is_automatic DEFAULT (0),
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_duty_assignments_created_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_duty_assignments PRIMARY KEY (assignment_id),
    CONSTRAINT CK_lrnpassion_duty_assignments_duty_type CHECK (duty_type IN ('WORK', 'LEAVE')),
    CONSTRAINT CK_lrnpassion_duty_assignments_shift CHECK (duty_type = 'LEAVE' OR shift_id IS NOT NULL OR (start_time IS NOT NULL AND end_time IS NOT NULL AND end_time > start_time)),
    CONSTRAINT FK_lrnpassion_duty_assignments_staff_id FOREIGN KEY (staff_id) REFERENCES dbo.lrnpassion_users (user_id),
    CONSTRAINT FK_lrnpassion_duty_assignments_shift_id FOREIGN KEY (shift_id) REFERENCES dbo.lrnpassion_shifts (shift_id),
    CONSTRAINT FK_lrnpassion_duty_assignments_assigned_by FOREIGN KEY (assigned_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_duty_assignments_staff_id ON dbo.lrnpassion_duty_assignments (staff_id);
CREATE INDEX IX_lrnpassion_duty_assignments_shift_id ON dbo.lrnpassion_duty_assignments (shift_id);
CREATE INDEX IX_lrnpassion_duty_assignments_assigned_by ON dbo.lrnpassion_duty_assignments (assigned_by);
CREATE UNIQUE INDEX UX_lrnpassion_duty_assignments_staff_id_duty_date ON dbo.lrnpassion_duty_assignments (staff_id, duty_date) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_duty_assignment_stations — Scholars & schedule ----
   The stations a staff member covers on one day, e.g. Barista bar and Dine-in service (many-to-many). */
CREATE TABLE dbo.lrnpassion_duty_assignment_stations (
    assignment_station_id INT IDENTITY(1,1) NOT NULL,
    assignment_id INT NOT NULL,
    station_id INT NOT NULL,
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_duty_assignment_stations PRIMARY KEY (assignment_station_id),
    CONSTRAINT FK_lrnpassion_duty_assignment_stations_assignment_id FOREIGN KEY (assignment_id) REFERENCES dbo.lrnpassion_duty_assignments (assignment_id),
    CONSTRAINT FK_lrnpassion_duty_assignment_stations_station_id FOREIGN KEY (station_id) REFERENCES dbo.lrnpassion_stations (station_id)
);
CREATE INDEX IX_lrnpassion_duty_assignment_stations_assignment_id ON dbo.lrnpassion_duty_assignment_stations (assignment_id);
CREATE INDEX IX_lrnpassion_duty_assignment_stations_station_id ON dbo.lrnpassion_duty_assignment_stations (station_id);
CREATE UNIQUE INDEX UX_lrnpassion_duty_assignment_stations_assignment_id_station_id ON dbo.lrnpassion_duty_assignment_stations (assignment_id, station_id) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_schedule_days — Scholars & schedule ----
   Days a supervisor set to Automatic on Schedule & grades: everyone's duty that day continues from their previous work day (same shift, next station in the rotation). Days not listed, or with is_automatic = 0, are set by hand. */
CREATE TABLE dbo.lrnpassion_schedule_days (
    duty_date DATE NOT NULL,
    is_automatic BIT NOT NULL CONSTRAINT DF_lrnpassion_schedule_days_is_automatic DEFAULT (1),
    updated_by INT NULL,
    updated_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_schedule_days_updated_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_schedule_days PRIMARY KEY (duty_date),
    CONSTRAINT FK_lrnpassion_schedule_days_updated_by FOREIGN KEY (updated_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_schedule_days_updated_by ON dbo.lrnpassion_schedule_days (updated_by);
GO

/* ---- lrnpassion_duty_grades — Scholars & schedule ----
   The daily 0–100 grade a supervisor gives a staff member once their shift has ended. Days on leave are not graded. */
CREATE TABLE dbo.lrnpassion_duty_grades (
    grade_id INT IDENTITY(1,1) NOT NULL,
    assignment_id INT NOT NULL,
    grade TINYINT NOT NULL,
    remarks NVARCHAR(500) NULL,
    graded_by INT NOT NULL,
    graded_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_duty_grades_graded_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_duty_grades PRIMARY KEY (grade_id),
    CONSTRAINT UQ_lrnpassion_duty_grades_assignment_id UNIQUE (assignment_id),
    CONSTRAINT CK_lrnpassion_duty_grades_grade CHECK (grade BETWEEN 0 AND 100),
    CONSTRAINT FK_lrnpassion_duty_grades_assignment_id FOREIGN KEY (assignment_id) REFERENCES dbo.lrnpassion_duty_assignments (assignment_id),
    CONSTRAINT FK_lrnpassion_duty_grades_graded_by FOREIGN KEY (graded_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_duty_grades_graded_by ON dbo.lrnpassion_duty_grades (graded_by);
GO

/* ---- lrnpassion_categories — Menu ----
   Menu sections (Viennoiserie, Breads, Coffee…), in the order customers see them. */
CREATE TABLE dbo.lrnpassion_categories (
    category_id INT IDENTITY(1,1) NOT NULL,
    category_name NVARCHAR(60) NOT NULL,
    description NVARCHAR(255) NULL,
    display_order INT NOT NULL CONSTRAINT DF_lrnpassion_categories_display_order DEFAULT (0),
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_categories PRIMARY KEY (category_id)
);
CREATE UNIQUE INDEX UX_lrnpassion_categories_category_name ON dbo.lrnpassion_categories (category_name) WHERE deleted_at IS NULL;
GO

/* ---- lrnpassion_products — Menu ----
   Menu items. Baked and cooked goods are stocked in batches (frozen or ready) with expiry dates; drinks and cooked-to-order dishes are made to order. Availability comes from the stock. */
CREATE TABLE dbo.lrnpassion_products (
    product_id INT IDENTITY(1,1) NOT NULL,
    category_id INT NOT NULL,
    sku NVARCHAR(30) NOT NULL,
    product_name NVARCHAR(100) NOT NULL,
    description NVARCHAR(500) NULL,
    base_price DECIMAL(10,2) NOT NULL,
    image_path NVARCHAR(255) NULL,
    stock_mode NVARCHAR(15) NOT NULL CONSTRAINT DF_lrnpassion_products_stock_mode DEFAULT ('BATCHES'),
    frozen_shelf_days INT NULL,
    ready_shelf_hours INT NULL,
    bake_minutes INT NULL,
    low_stock_level INT NULL,
    is_available BIT NOT NULL CONSTRAINT DF_lrnpassion_products_is_available DEFAULT (1),
    display_order INT NOT NULL CONSTRAINT DF_lrnpassion_products_display_order DEFAULT (0),
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_products_created_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_products PRIMARY KEY (product_id),
    CONSTRAINT CK_lrnpassion_products_stock_mode CHECK (stock_mode IN ('BATCHES', 'MADE_TO_ORDER')),
    CONSTRAINT CK_lrnpassion_products_price CHECK (base_price >= 0),
    CONSTRAINT FK_lrnpassion_products_category_id FOREIGN KEY (category_id) REFERENCES dbo.lrnpassion_categories (category_id)
);
CREATE INDEX IX_lrnpassion_products_category_id ON dbo.lrnpassion_products (category_id);
CREATE UNIQUE INDEX UX_lrnpassion_products_sku ON dbo.lrnpassion_products (sku) WHERE deleted_at IS NULL;
GO

/* ---- lrnpassion_product_sizes — Menu ----
   Sizes a product comes in, with the price difference from the base price. */
CREATE TABLE dbo.lrnpassion_product_sizes (
    size_id INT IDENTITY(1,1) NOT NULL,
    product_id INT NOT NULL,
    size_name NVARCHAR(30) NOT NULL,
    price_adjustment DECIMAL(10,2) NOT NULL CONSTRAINT DF_lrnpassion_product_sizes_price_adjustment DEFAULT (0),
    is_default BIT NOT NULL CONSTRAINT DF_lrnpassion_product_sizes_is_default DEFAULT (0),
    sort_order INT NOT NULL CONSTRAINT DF_lrnpassion_product_sizes_sort_order DEFAULT (0),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_product_sizes PRIMARY KEY (size_id),
    CONSTRAINT FK_lrnpassion_product_sizes_product_id FOREIGN KEY (product_id) REFERENCES dbo.lrnpassion_products (product_id)
);
CREATE INDEX IX_lrnpassion_product_sizes_product_id ON dbo.lrnpassion_product_sizes (product_id);
CREATE UNIQUE INDEX UX_lrnpassion_product_sizes_product_id_size_name ON dbo.lrnpassion_product_sizes (product_id, size_name) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_addon_groups — Menu ----
   Groups of options shown when ordering (Temperature, Milk, Sweetness, Extras…). */
CREATE TABLE dbo.lrnpassion_addon_groups (
    addon_group_id INT IDENTITY(1,1) NOT NULL,
    group_name NVARCHAR(60) NOT NULL,
    selection_type NVARCHAR(10) NOT NULL CONSTRAINT DF_lrnpassion_addon_groups_selection_type DEFAULT ('SINGLE'),
    is_required BIT NOT NULL CONSTRAINT DF_lrnpassion_addon_groups_is_required DEFAULT (0),
    max_selections TINYINT NULL,
    sort_order INT NOT NULL CONSTRAINT DF_lrnpassion_addon_groups_sort_order DEFAULT (0),
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_addon_groups PRIMARY KEY (addon_group_id),
    CONSTRAINT CK_lrnpassion_addon_groups_selection_type CHECK (selection_type IN ('SINGLE', 'MULTIPLE'))
);
CREATE UNIQUE INDEX UX_lrnpassion_addon_groups_group_name ON dbo.lrnpassion_addon_groups (group_name) WHERE deleted_at IS NULL;
GO

/* ---- lrnpassion_ingredients — Inventory batches ----
   Key ingredients of made-to-order items (drinks): beans, milk, cups, syrups. Staff restock, count and write them off on Inventory; every order uses them up by its recipe. A made-to-order item with a recipe sells out when one of its ingredients runs out. */
CREATE TABLE dbo.lrnpassion_ingredients (
    ingredient_id INT IDENTITY(1,1) NOT NULL,
    ingredient_name NVARCHAR(60) NOT NULL,
    unit NVARCHAR(5) NOT NULL,
    stock_on_hand DECIMAL(12,2) NOT NULL CONSTRAINT DF_lrnpassion_ingredients_stock_on_hand DEFAULT (0),
    low_stock_level DECIMAL(12,2) NULL,
    sort_order INT NOT NULL CONSTRAINT DF_lrnpassion_ingredients_sort_order DEFAULT (0),
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_ingredients_created_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_ingredients PRIMARY KEY (ingredient_id),
    CONSTRAINT CK_lrnpassion_ingredients_unit CHECK (unit IN ('g', 'ml', 'pcs')),
    CONSTRAINT CK_lrnpassion_ingredients_stock CHECK (stock_on_hand >= 0)
);
CREATE UNIQUE INDEX UX_lrnpassion_ingredients_ingredient_name ON dbo.lrnpassion_ingredients (ingredient_name) WHERE deleted_at IS NULL;
GO

/* ---- lrnpassion_addons — Menu ----
   Options inside an add-on group, each with its own price. */
CREATE TABLE dbo.lrnpassion_addons (
    addon_id INT IDENTITY(1,1) NOT NULL,
    addon_group_id INT NOT NULL,
    addon_name NVARCHAR(60) NOT NULL,
    price DECIMAL(10,2) NOT NULL CONSTRAINT DF_lrnpassion_addons_price DEFAULT (0),
    ingredient_id INT NULL,
    ingredient_quantity DECIMAL(10,2) NULL,
    is_available BIT NOT NULL CONSTRAINT DF_lrnpassion_addons_is_available DEFAULT (1),
    sort_order INT NOT NULL CONSTRAINT DF_lrnpassion_addons_sort_order DEFAULT (0),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_addons PRIMARY KEY (addon_id),
    CONSTRAINT FK_lrnpassion_addons_addon_group_id FOREIGN KEY (addon_group_id) REFERENCES dbo.lrnpassion_addon_groups (addon_group_id),
    CONSTRAINT FK_lrnpassion_addons_ingredient_id FOREIGN KEY (ingredient_id) REFERENCES dbo.lrnpassion_ingredients (ingredient_id)
);
CREATE INDEX IX_lrnpassion_addons_addon_group_id ON dbo.lrnpassion_addons (addon_group_id);
CREATE INDEX IX_lrnpassion_addons_ingredient_id ON dbo.lrnpassion_addons (ingredient_id);
GO

/* ---- lrnpassion_product_ingredients — Menu ----
   Recipes: how much of each key ingredient one serving of a made-to-order item uses, for every size (size_id NULL) or for one size only (a 16 oz cup). An item's servings left = the smallest stock ÷ amount. */
CREATE TABLE dbo.lrnpassion_product_ingredients (
    product_ingredient_id INT IDENTITY(1,1) NOT NULL,
    product_id INT NOT NULL,
    size_id INT NULL,
    ingredient_id INT NOT NULL,
    quantity DECIMAL(10,2) NOT NULL,
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_product_ingredients PRIMARY KEY (product_ingredient_id),
    CONSTRAINT CK_lrnpassion_product_ingredients_qty CHECK (quantity > 0),
    CONSTRAINT FK_lrnpassion_product_ingredients_product_id FOREIGN KEY (product_id) REFERENCES dbo.lrnpassion_products (product_id),
    CONSTRAINT FK_lrnpassion_product_ingredients_size_id FOREIGN KEY (size_id) REFERENCES dbo.lrnpassion_product_sizes (size_id),
    CONSTRAINT FK_lrnpassion_product_ingredients_ingredient_id FOREIGN KEY (ingredient_id) REFERENCES dbo.lrnpassion_ingredients (ingredient_id)
);
CREATE INDEX IX_lrnpassion_product_ingredients_product_id ON dbo.lrnpassion_product_ingredients (product_id);
CREATE INDEX IX_lrnpassion_product_ingredients_size_id ON dbo.lrnpassion_product_ingredients (size_id);
CREATE INDEX IX_lrnpassion_product_ingredients_ingredient_id ON dbo.lrnpassion_product_ingredients (ingredient_id);
GO

/* ---- lrnpassion_product_addon_groups — Menu ----
   Which add-on groups apply to which products (many-to-many). */
CREATE TABLE dbo.lrnpassion_product_addon_groups (
    product_addon_group_id INT IDENTITY(1,1) NOT NULL,
    product_id INT NOT NULL,
    addon_group_id INT NOT NULL,
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_product_addon_groups PRIMARY KEY (product_addon_group_id),
    CONSTRAINT FK_lrnpassion_product_addon_groups_product_id FOREIGN KEY (product_id) REFERENCES dbo.lrnpassion_products (product_id),
    CONSTRAINT FK_lrnpassion_product_addon_groups_addon_group_id FOREIGN KEY (addon_group_id) REFERENCES dbo.lrnpassion_addon_groups (addon_group_id)
);
CREATE INDEX IX_lrnpassion_product_addon_groups_product_id ON dbo.lrnpassion_product_addon_groups (product_id);
CREATE INDEX IX_lrnpassion_product_addon_groups_addon_group_id ON dbo.lrnpassion_product_addon_groups (addon_group_id);
CREATE UNIQUE INDEX UX_lrnpassion_product_addon_groups_product_id_addon_group_id ON dbo.lrnpassion_product_addon_groups (product_id, addon_group_id) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_customer_favorites — Menu ----
   Products a customer starred. They show first, in a Favorites group at the top of the menu. Un-starring archives the row; starring again adds a new row. */
CREATE TABLE dbo.lrnpassion_customer_favorites (
    favorite_id INT IDENTITY(1,1) NOT NULL,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_customer_favorites_created_at DEFAULT (SYSDATETIME()),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_customer_favorites PRIMARY KEY (favorite_id),
    CONSTRAINT FK_lrnpassion_customer_favorites_user_id FOREIGN KEY (user_id) REFERENCES dbo.lrnpassion_users (user_id),
    CONSTRAINT FK_lrnpassion_customer_favorites_product_id FOREIGN KEY (product_id) REFERENCES dbo.lrnpassion_products (product_id)
);
CREATE INDEX IX_lrnpassion_customer_favorites_user_id ON dbo.lrnpassion_customer_favorites (user_id);
CREATE INDEX IX_lrnpassion_customer_favorites_product_id ON dbo.lrnpassion_customer_favorites (product_id);
CREATE UNIQUE INDEX UX_lrnpassion_customer_favorites_user_id_product_id ON dbo.lrnpassion_customer_favorites (user_id, product_id) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_inventory_batches — Inventory batches ----
   A batch of one product with its own made and expiry dates. FROZEN batches wait in the freezer; baking some creates a READY batch linked to it. Ready stock = available, only frozen = takes longer, none = unavailable. */
CREATE TABLE dbo.lrnpassion_inventory_batches (
    batch_id INT IDENTITY(1,1) NOT NULL,
    batch_code NVARCHAR(40) NOT NULL,
    product_id INT NOT NULL,
    batch_state NVARCHAR(10) NOT NULL,
    parent_batch_id INT NULL,
    quantity_made INT NOT NULL,
    quantity_on_hand INT NOT NULL,
    made_at DATETIME2(0) NOT NULL,
    expires_at DATETIME2(0) NOT NULL,
    notes NVARCHAR(255) NULL,
    created_by INT NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_inventory_batches_created_at DEFAULT (SYSDATETIME()),
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_inventory_batches PRIMARY KEY (batch_id),
    CONSTRAINT CK_lrnpassion_inventory_batches_batch_state CHECK (batch_state IN ('FROZEN', 'READY')),
    CONSTRAINT CK_lrnpassion_inventory_batches_made CHECK (quantity_made > 0),
    CONSTRAINT CK_lrnpassion_inventory_batches_hand CHECK (quantity_on_hand >= 0),
    CONSTRAINT FK_lrnpassion_inventory_batches_product_id FOREIGN KEY (product_id) REFERENCES dbo.lrnpassion_products (product_id),
    CONSTRAINT FK_lrnpassion_inventory_batches_parent_batch_id FOREIGN KEY (parent_batch_id) REFERENCES dbo.lrnpassion_inventory_batches (batch_id),
    CONSTRAINT FK_lrnpassion_inventory_batches_created_by FOREIGN KEY (created_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_inventory_batches_product_id ON dbo.lrnpassion_inventory_batches (product_id);
CREATE INDEX IX_lrnpassion_inventory_batches_parent_batch_id ON dbo.lrnpassion_inventory_batches (parent_batch_id);
CREATE INDEX IX_lrnpassion_inventory_batches_created_by ON dbo.lrnpassion_inventory_batches (created_by);
CREATE UNIQUE INDEX UX_lrnpassion_inventory_batches_batch_code ON dbo.lrnpassion_inventory_batches (batch_code) WHERE deleted_at IS NULL;
CREATE INDEX IX_lrnpassion_inventory_batches_product_id_batch_state_expires_at ON dbo.lrnpassion_inventory_batches (product_id, batch_state, expires_at);
GO

/* ---- lrnpassion_order_statuses — Orders, payments & chat ----
   Order steps: Order placed → Preparing → Out for delivery / Ready for pickup → Complete → Rated. Online payments wait in Awaiting payment until PayMongo confirms; Cancelled ends an order early. */
CREATE TABLE dbo.lrnpassion_order_statuses (
    status_id INT IDENTITY(1,1) NOT NULL,
    status_code NVARCHAR(30) NOT NULL,
    status_name NVARCHAR(60) NOT NULL,
    sequence_no INT NOT NULL,
    is_terminal BIT NOT NULL CONSTRAINT DF_lrnpassion_order_statuses_is_terminal DEFAULT (0),
    color_hex NVARCHAR(7) NULL,
    CONSTRAINT PK_lrnpassion_order_statuses PRIMARY KEY (status_id),
    CONSTRAINT UQ_lrnpassion_order_statuses_status_code UNIQUE (status_code)
);
GO

/* ---- lrnpassion_orders — Orders, payments & chat ----
   An order from the website (signed-in customer) or from the staff POS (walk-in or phone call). */
CREATE TABLE dbo.lrnpassion_orders (
    order_id INT IDENTITY(1,1) NOT NULL,
    order_number NVARCHAR(30) NOT NULL,
    customer_id INT NULL,
    order_channel NVARCHAR(10) NOT NULL,
    order_type NVARCHAR(10) NOT NULL,
    status_id INT NOT NULL,
    customer_first_name NVARCHAR(50) NOT NULL,
    customer_last_name NVARCHAR(50) NOT NULL,
    contact_number NVARCHAR(20) NOT NULL,
    payment_status NVARCHAR(10) NOT NULL CONSTRAINT DF_lrnpassion_orders_payment_status DEFAULT ('UNPAID'),
    subtotal DECIMAL(10,2) NOT NULL,
    delivery_fee DECIMAL(10,2) NOT NULL CONSTRAINT DF_lrnpassion_orders_delivery_fee DEFAULT (0),
    total_amount DECIMAL(10,2) NOT NULL,
    customer_notes NVARCHAR(500) NULL,
    taken_by INT NULL,
    placed_at DATETIME2(0) NULL,
    completed_at DATETIME2(0) NULL,
    cancelled_at DATETIME2(0) NULL,
    cancelled_by INT NULL,
    cancel_reason NVARCHAR(255) NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_orders_created_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_orders PRIMARY KEY (order_id),
    CONSTRAINT UQ_lrnpassion_orders_order_number UNIQUE (order_number),
    CONSTRAINT CK_lrnpassion_orders_order_channel CHECK (order_channel IN ('ONLINE', 'WALK_IN', 'PHONE')),
    CONSTRAINT CK_lrnpassion_orders_order_type CHECK (order_type IN ('DINE_IN', 'PICKUP', 'DELIVERY')),
    CONSTRAINT CK_lrnpassion_orders_payment_status CHECK (payment_status IN ('UNPAID', 'PENDING', 'PAID', 'FAILED', 'REFUNDED')),
    CONSTRAINT CK_lrnpassion_orders_customer CHECK (customer_id IS NOT NULL OR order_channel <> 'ONLINE'),
    CONSTRAINT CK_lrnpassion_orders_total CHECK (total_amount = subtotal + delivery_fee),
    CONSTRAINT FK_lrnpassion_orders_customer_id FOREIGN KEY (customer_id) REFERENCES dbo.lrnpassion_users (user_id),
    CONSTRAINT FK_lrnpassion_orders_status_id FOREIGN KEY (status_id) REFERENCES dbo.lrnpassion_order_statuses (status_id),
    CONSTRAINT FK_lrnpassion_orders_taken_by FOREIGN KEY (taken_by) REFERENCES dbo.lrnpassion_users (user_id),
    CONSTRAINT FK_lrnpassion_orders_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_orders_customer_id ON dbo.lrnpassion_orders (customer_id);
CREATE INDEX IX_lrnpassion_orders_status_id ON dbo.lrnpassion_orders (status_id);
CREATE INDEX IX_lrnpassion_orders_taken_by ON dbo.lrnpassion_orders (taken_by);
CREATE INDEX IX_lrnpassion_orders_cancelled_by ON dbo.lrnpassion_orders (cancelled_by);
CREATE INDEX IX_lrnpassion_orders_status_id_placed_at ON dbo.lrnpassion_orders (status_id, placed_at);
GO

/* ---- lrnpassion_order_items — Orders, payments & chat ----
   Lines of an order. Names and prices are copied so old orders don't change when the menu does. */
CREATE TABLE dbo.lrnpassion_order_items (
    order_item_id INT IDENTITY(1,1) NOT NULL,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    size_id INT NULL,
    product_name NVARCHAR(100) NOT NULL,
    size_name NVARCHAR(30) NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    quantity INT NOT NULL,
    line_total DECIMAL(10,2) NOT NULL,
    from_frozen_qty INT NOT NULL CONSTRAINT DF_lrnpassion_order_items_from_frozen_qty DEFAULT (0),
    special_instructions NVARCHAR(255) NULL,
    CONSTRAINT PK_lrnpassion_order_items PRIMARY KEY (order_item_id),
    CONSTRAINT CK_lrnpassion_order_items_qty CHECK (quantity > 0),
    CONSTRAINT CK_lrnpassion_order_items_frozen CHECK (from_frozen_qty BETWEEN 0 AND quantity),
    CONSTRAINT FK_lrnpassion_order_items_order_id FOREIGN KEY (order_id) REFERENCES dbo.lrnpassion_orders (order_id),
    CONSTRAINT FK_lrnpassion_order_items_product_id FOREIGN KEY (product_id) REFERENCES dbo.lrnpassion_products (product_id),
    CONSTRAINT FK_lrnpassion_order_items_size_id FOREIGN KEY (size_id) REFERENCES dbo.lrnpassion_product_sizes (size_id)
);
CREATE INDEX IX_lrnpassion_order_items_order_id ON dbo.lrnpassion_order_items (order_id);
CREATE INDEX IX_lrnpassion_order_items_product_id ON dbo.lrnpassion_order_items (product_id);
CREATE INDEX IX_lrnpassion_order_items_size_id ON dbo.lrnpassion_order_items (size_id);
GO

/* ---- lrnpassion_inventory_movements — Inventory batches ----
   Every change to a batch: produced, baked out of the freezer, baked into a ready batch, sold, returned from a cancelled order, wasted, expired or adjusted. */
CREATE TABLE dbo.lrnpassion_inventory_movements (
    movement_id BIGINT IDENTITY(1,1) NOT NULL,
    batch_id INT NOT NULL,
    movement_type NVARCHAR(12) NOT NULL,
    quantity_change INT NOT NULL,
    order_item_id INT NULL,
    performed_by INT NULL,
    remarks NVARCHAR(255) NULL,
    moved_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_inventory_movements_moved_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_inventory_movements PRIMARY KEY (movement_id),
    CONSTRAINT CK_lrnpassion_inventory_movements_movement_type CHECK (movement_type IN ('PRODUCED', 'BAKED_OUT', 'BAKED_IN', 'SOLD', 'RETURNED', 'WASTED', 'EXPIRED', 'ADJUSTED')),
    CONSTRAINT CK_lrnpassion_inventory_movements_qty CHECK (quantity_change <> 0),
    CONSTRAINT FK_lrnpassion_inventory_movements_batch_id FOREIGN KEY (batch_id) REFERENCES dbo.lrnpassion_inventory_batches (batch_id),
    CONSTRAINT FK_lrnpassion_inventory_movements_order_item_id FOREIGN KEY (order_item_id) REFERENCES dbo.lrnpassion_order_items (order_item_id),
    CONSTRAINT FK_lrnpassion_inventory_movements_performed_by FOREIGN KEY (performed_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_inventory_movements_batch_id ON dbo.lrnpassion_inventory_movements (batch_id);
CREATE INDEX IX_lrnpassion_inventory_movements_order_item_id ON dbo.lrnpassion_inventory_movements (order_item_id);
CREATE INDEX IX_lrnpassion_inventory_movements_performed_by ON dbo.lrnpassion_inventory_movements (performed_by);
GO

/* ---- lrnpassion_order_item_addons — Orders, payments & chat ----
   Add-ons chosen for an order line, with the price at the time of order. */
CREATE TABLE dbo.lrnpassion_order_item_addons (
    order_item_addon_id INT IDENTITY(1,1) NOT NULL,
    order_item_id INT NOT NULL,
    addon_id INT NOT NULL,
    addon_name NVARCHAR(60) NOT NULL,
    addon_price DECIMAL(10,2) NOT NULL,
    CONSTRAINT PK_lrnpassion_order_item_addons PRIMARY KEY (order_item_addon_id),
    CONSTRAINT FK_lrnpassion_order_item_addons_order_item_id FOREIGN KEY (order_item_id) REFERENCES dbo.lrnpassion_order_items (order_item_id),
    CONSTRAINT FK_lrnpassion_order_item_addons_addon_id FOREIGN KEY (addon_id) REFERENCES dbo.lrnpassion_addons (addon_id)
);
CREATE INDEX IX_lrnpassion_order_item_addons_order_item_id ON dbo.lrnpassion_order_item_addons (order_item_id);
CREATE INDEX IX_lrnpassion_order_item_addons_addon_id ON dbo.lrnpassion_order_item_addons (addon_id);
GO

/* ---- lrnpassion_ingredient_movements — Inventory batches ----
   Every change to an ingredient's stock: restocked, used by an order, returned from a cancelled order, wasted or a count corrected. stock_after keeps the running balance. */
CREATE TABLE dbo.lrnpassion_ingredient_movements (
    ingredient_movement_id BIGINT IDENTITY(1,1) NOT NULL,
    ingredient_id INT NOT NULL,
    movement_type NVARCHAR(10) NOT NULL,
    quantity_change DECIMAL(12,2) NOT NULL,
    stock_after DECIMAL(12,2) NOT NULL,
    order_item_id INT NULL,
    performed_by INT NULL,
    remarks NVARCHAR(255) NULL,
    moved_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_ingredient_movements_moved_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_ingredient_movements PRIMARY KEY (ingredient_movement_id),
    CONSTRAINT CK_lrnpassion_ingredient_movements_movement_type CHECK (movement_type IN ('RESTOCK', 'USED', 'RETURNED', 'WASTED', 'ADJUSTED')),
    CONSTRAINT CK_lrnpassion_ingredient_movements_qty CHECK (quantity_change <> 0),
    CONSTRAINT FK_lrnpassion_ingredient_movements_ingredient_id FOREIGN KEY (ingredient_id) REFERENCES dbo.lrnpassion_ingredients (ingredient_id),
    CONSTRAINT FK_lrnpassion_ingredient_movements_order_item_id FOREIGN KEY (order_item_id) REFERENCES dbo.lrnpassion_order_items (order_item_id),
    CONSTRAINT FK_lrnpassion_ingredient_movements_performed_by FOREIGN KEY (performed_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_ingredient_movements_ingredient_id ON dbo.lrnpassion_ingredient_movements (ingredient_id);
CREATE INDEX IX_lrnpassion_ingredient_movements_order_item_id ON dbo.lrnpassion_ingredient_movements (order_item_id);
CREATE INDEX IX_lrnpassion_ingredient_movements_performed_by ON dbo.lrnpassion_ingredient_movements (performed_by);
GO

/* ---- lrnpassion_order_status_history — Orders, payments & chat ----
   Every status change of an order; powers the progress tracker and the timing numbers in Analytics. */
CREATE TABLE dbo.lrnpassion_order_status_history (
    history_id INT IDENTITY(1,1) NOT NULL,
    order_id INT NOT NULL,
    status_id INT NOT NULL,
    changed_by INT NULL,
    remarks NVARCHAR(255) NULL,
    changed_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_order_status_history_changed_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_order_status_history PRIMARY KEY (history_id),
    CONSTRAINT FK_lrnpassion_order_status_history_order_id FOREIGN KEY (order_id) REFERENCES dbo.lrnpassion_orders (order_id),
    CONSTRAINT FK_lrnpassion_order_status_history_status_id FOREIGN KEY (status_id) REFERENCES dbo.lrnpassion_order_statuses (status_id),
    CONSTRAINT FK_lrnpassion_order_status_history_changed_by FOREIGN KEY (changed_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_order_status_history_order_id ON dbo.lrnpassion_order_status_history (order_id);
CREATE INDEX IX_lrnpassion_order_status_history_status_id ON dbo.lrnpassion_order_status_history (status_id);
CREATE INDEX IX_lrnpassion_order_status_history_changed_by ON dbo.lrnpassion_order_status_history (changed_by);
GO

/* ---- lrnpassion_payments — Orders, payments & chat ----
   Payment attempts for an order: cash, or online through PayMongo Checkout (the order is placed only after PayMongo confirms). */
CREATE TABLE dbo.lrnpassion_payments (
    payment_id INT IDENTITY(1,1) NOT NULL,
    order_id INT NOT NULL,
    payment_method NVARCHAR(10) NOT NULL,
    payment_channel NVARCHAR(20) NULL,
    amount DECIMAL(10,2) NOT NULL,
    amount_tendered DECIMAL(10,2) NULL,
    change_given DECIMAL(10,2) NULL,
    payment_status NVARCHAR(10) NOT NULL CONSTRAINT DF_lrnpassion_payments_payment_status DEFAULT ('PENDING'),
    paymongo_checkout_session_id NVARCHAR(60) NULL,
    paymongo_payment_id NVARCHAR(60) NULL,
    checkout_url NVARCHAR(255) NULL,
    received_by INT NULL,
    paid_at DATETIME2(0) NULL,
    failure_reason NVARCHAR(255) NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_payments_created_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_payments PRIMARY KEY (payment_id),
    CONSTRAINT CK_lrnpassion_payments_payment_method CHECK (payment_method IN ('CASH', 'PAYMONGO')),
    CONSTRAINT CK_lrnpassion_payments_payment_status CHECK (payment_status IN ('PENDING', 'PAID', 'FAILED', 'EXPIRED', 'REFUNDED')),
    CONSTRAINT CK_lrnpassion_payments_amount CHECK (amount >= 0),
    CONSTRAINT FK_lrnpassion_payments_order_id FOREIGN KEY (order_id) REFERENCES dbo.lrnpassion_orders (order_id),
    CONSTRAINT FK_lrnpassion_payments_received_by FOREIGN KEY (received_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_payments_order_id ON dbo.lrnpassion_payments (order_id);
CREATE INDEX IX_lrnpassion_payments_received_by ON dbo.lrnpassion_payments (received_by);
GO

/* ---- lrnpassion_paymongo_webhook_events — Orders, payments & chat ----
   Raw PayMongo webhook calls (checkout_session.payment.paid…) kept for verification and re-processing. */
CREATE TABLE dbo.lrnpassion_paymongo_webhook_events (
    webhook_event_id INT IDENTITY(1,1) NOT NULL,
    paymongo_event_id NVARCHAR(60) NOT NULL,
    event_type NVARCHAR(60) NOT NULL,
    payment_id INT NULL,
    payload NVARCHAR(MAX) NOT NULL,
    signature_valid BIT NOT NULL CONSTRAINT DF_lrnpassion_paymongo_webhook_events_signature_valid DEFAULT (0),
    processing_status NVARCHAR(12) NOT NULL CONSTRAINT DF_lrnpassion_paymongo_webhook_events_processing_status DEFAULT ('RECEIVED'),
    received_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_paymongo_webhook_events_received_at DEFAULT (SYSDATETIME()),
    processed_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_paymongo_webhook_events PRIMARY KEY (webhook_event_id),
    CONSTRAINT UQ_lrnpassion_paymongo_webhook_events_paymongo_event_id UNIQUE (paymongo_event_id),
    CONSTRAINT CK_lrnpassion_paymongo_webhook_events_processing_status CHECK (processing_status IN ('RECEIVED', 'PROCESSED', 'FAILED', 'IGNORED')),
    CONSTRAINT FK_lrnpassion_paymongo_webhook_events_payment_id FOREIGN KEY (payment_id) REFERENCES dbo.lrnpassion_payments (payment_id)
);
CREATE INDEX IX_lrnpassion_paymongo_webhook_events_payment_id ON dbo.lrnpassion_paymongo_webhook_events (payment_id);
GO

/* ---- lrnpassion_order_ratings — Orders, payments & chat ----
   Optional customer rating of a completed order (one per order). Rating moves the order to Rated. */
CREATE TABLE dbo.lrnpassion_order_ratings (
    order_id INT NOT NULL,
    rating TINYINT NOT NULL,
    comment NVARCHAR(500) NULL,
    show_on_home BIT NOT NULL CONSTRAINT DF_lrnpassion_order_ratings_show_on_home DEFAULT (1),
    rated_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_order_ratings_rated_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_order_ratings PRIMARY KEY (order_id),
    CONSTRAINT CK_lrnpassion_order_ratings_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT FK_lrnpassion_order_ratings_order_id FOREIGN KEY (order_id) REFERENCES dbo.lrnpassion_orders (order_id)
);
GO

/* ---- lrnpassion_order_messages — Orders, payments & chat ----
   Text chat saved per order: the customer and any number of staff in one thread (no calls). */
CREATE TABLE dbo.lrnpassion_order_messages (
    message_id BIGINT IDENTITY(1,1) NOT NULL,
    order_id INT NOT NULL,
    sender_id INT NOT NULL,
    sender_side NVARCHAR(10) NOT NULL,
    body NVARCHAR(1000) NOT NULL,
    sent_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_order_messages_sent_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_order_messages PRIMARY KEY (message_id),
    CONSTRAINT CK_lrnpassion_order_messages_sender_side CHECK (sender_side IN ('CUSTOMER', 'STAFF')),
    CONSTRAINT FK_lrnpassion_order_messages_order_id FOREIGN KEY (order_id) REFERENCES dbo.lrnpassion_orders (order_id),
    CONSTRAINT FK_lrnpassion_order_messages_sender_id FOREIGN KEY (sender_id) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_order_messages_order_id ON dbo.lrnpassion_order_messages (order_id);
CREATE INDEX IX_lrnpassion_order_messages_sender_id ON dbo.lrnpassion_order_messages (sender_id);
CREATE INDEX IX_lrnpassion_order_messages_order_id_sent_at ON dbo.lrnpassion_order_messages (order_id, sent_at);
GO

/* ---- lrnpassion_order_message_reads — Orders, payments & chat ----
   How far each person has read an order's chat (for unread badges). */
CREATE TABLE dbo.lrnpassion_order_message_reads (
    order_id INT NOT NULL,
    user_id INT NOT NULL,
    last_read_message_id BIGINT NULL,
    read_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_order_message_reads_read_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_order_message_reads PRIMARY KEY (order_id, user_id),
    CONSTRAINT FK_lrnpassion_order_message_reads_order_id FOREIGN KEY (order_id) REFERENCES dbo.lrnpassion_orders (order_id),
    CONSTRAINT FK_lrnpassion_order_message_reads_user_id FOREIGN KEY (user_id) REFERENCES dbo.lrnpassion_users (user_id),
    CONSTRAINT FK_lrnpassion_order_message_reads_last_read_message_id FOREIGN KEY (last_read_message_id) REFERENCES dbo.lrnpassion_order_messages (message_id)
);
CREATE INDEX IX_lrnpassion_order_message_reads_user_id ON dbo.lrnpassion_order_message_reads (user_id);
CREATE INDEX IX_lrnpassion_order_message_reads_last_read_message_id ON dbo.lrnpassion_order_message_reads (last_read_message_id);
GO

/* ---- lrnpassion_lrn_buildings — Delivery & compound map ----
   Buildings on the La Rose Noire aerial map. Each has a clickable outline (percent of the map) and a box the map zooms to. */
CREATE TABLE dbo.lrnpassion_lrn_buildings (
    building_id INT IDENTITY(1,1) NOT NULL,
    building_code NVARCHAR(10) NOT NULL,
    building_name NVARCHAR(80) NOT NULL,
    description NVARCHAR(255) NULL,
    map_x DECIMAL(5,2) NOT NULL,
    map_y DECIMAL(5,2) NOT NULL,
    map_w DECIMAL(5,2) NOT NULL,
    map_h DECIMAL(5,2) NOT NULL,
    map_points NVARCHAR(400) NULL,
    sort_order INT NOT NULL CONSTRAINT DF_lrnpassion_lrn_buildings_sort_order DEFAULT (0),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_lrn_buildings PRIMARY KEY (building_id)
);
CREATE UNIQUE INDEX UX_lrnpassion_lrn_buildings_building_code ON dbo.lrnpassion_lrn_buildings (building_code) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_lrn_rooms — Delivery & compound map ----
   Rooms inside a building, shown as pins on the building's floor plan. Several departments can share one room. */
CREATE TABLE dbo.lrnpassion_lrn_rooms (
    room_id INT IDENTITY(1,1) NOT NULL,
    building_id INT NOT NULL,
    room_code NVARCHAR(10) NOT NULL,
    room_name NVARCHAR(80) NOT NULL,
    floor_label NVARCHAR(20) NOT NULL,
    pin_x DECIMAL(5,2) NOT NULL,
    pin_y DECIMAL(5,2) NOT NULL,
    sort_order INT NOT NULL CONSTRAINT DF_lrnpassion_lrn_rooms_sort_order DEFAULT (0),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_lrn_rooms PRIMARY KEY (room_id),
    CONSTRAINT FK_lrnpassion_lrn_rooms_building_id FOREIGN KEY (building_id) REFERENCES dbo.lrnpassion_lrn_buildings (building_id)
);
CREATE INDEX IX_lrnpassion_lrn_rooms_building_id ON dbo.lrnpassion_lrn_rooms (building_id);
CREATE UNIQUE INDEX UX_lrnpassion_lrn_rooms_building_id_room_code ON dbo.lrnpassion_lrn_rooms (building_id, room_code) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_order_deliveries — Delivery & compound map ----
   Where a DELIVERY order goes: a pin on Google Maps inside Pampanga, or a room in the La Rose Noire compound plus the department to look for. */
CREATE TABLE dbo.lrnpassion_order_deliveries (
    order_id INT NOT NULL,
    delivery_area NVARCHAR(10) NOT NULL,
    address_text NVARCHAR(255) NOT NULL,
    city NVARCHAR(40) NULL,
    latitude DECIMAL(9,6) NULL,
    longitude DECIMAL(9,6) NULL,
    room_id INT NULL,
    department NVARCHAR(100) NULL,
    landmark NVARCHAR(255) NULL,
    runner_id INT NULL,
    dispatched_at DATETIME2(0) NULL,
    delivered_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_order_deliveries PRIMARY KEY (order_id),
    CONSTRAINT CK_lrnpassion_order_deliveries_delivery_area CHECK (delivery_area IN ('MAP', 'LRN')),
    CONSTRAINT CK_lrnpassion_order_deliveries_where CHECK ((delivery_area = 'MAP' AND latitude IS NOT NULL AND longitude IS NOT NULL) OR (delivery_area = 'LRN' AND room_id IS NOT NULL)),
    CONSTRAINT FK_lrnpassion_order_deliveries_order_id FOREIGN KEY (order_id) REFERENCES dbo.lrnpassion_orders (order_id),
    CONSTRAINT FK_lrnpassion_order_deliveries_room_id FOREIGN KEY (room_id) REFERENCES dbo.lrnpassion_lrn_rooms (room_id),
    CONSTRAINT FK_lrnpassion_order_deliveries_runner_id FOREIGN KEY (runner_id) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_order_deliveries_room_id ON dbo.lrnpassion_order_deliveries (room_id);
CREATE INDEX IX_lrnpassion_order_deliveries_runner_id ON dbo.lrnpassion_order_deliveries (runner_id);
GO

/* ---- lrnpassion_site_sections — Home page builder ----
   Sections of the public home page in the order shown. One section per type; each type has ready-made templates (designs) to choose from. Removing a section archives it, and adding the type again restores it. */
CREATE TABLE dbo.lrnpassion_site_sections (
    section_id INT IDENTITY(1,1) NOT NULL,
    section_type NVARCHAR(15) NOT NULL,
    template_code NVARCHAR(30) NOT NULL,
    heading NVARCHAR(120) NULL,
    subheading NVARCHAR(255) NULL,
    body NVARCHAR(2000) NULL,
    image_path NVARCHAR(255) NULL,
    settings_json NVARCHAR(MAX) NULL,
    display_order INT NOT NULL CONSTRAINT DF_lrnpassion_site_sections_display_order DEFAULT (0),
    is_visible BIT NOT NULL CONSTRAINT DF_lrnpassion_site_sections_is_visible DEFAULT (1),
    updated_by INT NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_site_sections_created_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_site_sections PRIMARY KEY (section_id),
    CONSTRAINT CK_lrnpassion_site_sections_section_type CHECK (section_type IN ('CAROUSEL', 'FEATURED', 'MENU', 'ABOUT', 'EVENTS', 'VISIT', 'REVIEWS', 'GALLERY', 'STEPS', 'CALENDAR')),
    CONSTRAINT FK_lrnpassion_site_sections_updated_by FOREIGN KEY (updated_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_site_sections_updated_by ON dbo.lrnpassion_site_sections (updated_by);
CREATE UNIQUE INDEX UX_lrnpassion_site_sections_section_type ON dbo.lrnpassion_site_sections (section_type) WHERE deleted_at IS NULL;
GO

/* ---- lrnpassion_carousel_slides — Home page builder ----
   Slides of the home page carousel: a photo, a video or a product spotlight, each with text, buttons and an animation. */
CREATE TABLE dbo.lrnpassion_carousel_slides (
    slide_id INT IDENTITY(1,1) NOT NULL,
    slide_type NVARCHAR(10) NOT NULL,
    heading NVARCHAR(120) NULL,
    body NVARCHAR(300) NULL,
    media_path NVARCHAR(255) NULL,
    video_url NVARCHAR(255) NULL,
    product_id INT NULL,
    animation NVARCHAR(12) NOT NULL CONSTRAINT DF_lrnpassion_carousel_slides_animation DEFAULT ('FADE'),
    text_position NVARCHAR(10) NOT NULL CONSTRAINT DF_lrnpassion_carousel_slides_text_position DEFAULT ('LEFT'),
    overlay NVARCHAR(10) NOT NULL CONSTRAINT DF_lrnpassion_carousel_slides_overlay DEFAULT ('DARK'),
    duration_seconds TINYINT NOT NULL CONSTRAINT DF_lrnpassion_carousel_slides_duration_seconds DEFAULT (6),
    display_order INT NOT NULL CONSTRAINT DF_lrnpassion_carousel_slides_display_order DEFAULT (0),
    is_visible BIT NOT NULL CONSTRAINT DF_lrnpassion_carousel_slides_is_visible DEFAULT (1),
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_carousel_slides_created_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_carousel_slides PRIMARY KEY (slide_id),
    CONSTRAINT CK_lrnpassion_carousel_slides_slide_type CHECK (slide_type IN ('IMAGE', 'VIDEO', 'PRODUCT')),
    CONSTRAINT CK_lrnpassion_carousel_slides_animation CHECK (animation IN ('FADE', 'SLIDE', 'ZOOM', 'KEN_BURNS', 'NONE')),
    CONSTRAINT CK_lrnpassion_carousel_slides_text_position CHECK (text_position IN ('LEFT', 'CENTER', 'RIGHT')),
    CONSTRAINT CK_lrnpassion_carousel_slides_overlay CHECK (overlay IN ('DARK', 'LIGHT', 'NONE')),
    CONSTRAINT FK_lrnpassion_carousel_slides_product_id FOREIGN KEY (product_id) REFERENCES dbo.lrnpassion_products (product_id)
);
CREATE INDEX IX_lrnpassion_carousel_slides_product_id ON dbo.lrnpassion_carousel_slides (product_id);
GO

/* ---- lrnpassion_carousel_slide_buttons — Home page builder ----
   Buttons on a carousel slide (Order now, See the menu…). */
CREATE TABLE dbo.lrnpassion_carousel_slide_buttons (
    button_id INT IDENTITY(1,1) NOT NULL,
    slide_id INT NOT NULL,
    label NVARCHAR(40) NOT NULL,
    link_url NVARCHAR(255) NOT NULL,
    button_style NVARCHAR(10) NOT NULL CONSTRAINT DF_lrnpassion_carousel_slide_buttons_button_style DEFAULT ('PRIMARY'),
    sort_order INT NOT NULL CONSTRAINT DF_lrnpassion_carousel_slide_buttons_sort_order DEFAULT (0),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_carousel_slide_buttons PRIMARY KEY (button_id),
    CONSTRAINT CK_lrnpassion_carousel_slide_buttons_button_style CHECK (button_style IN ('PRIMARY', 'SECONDARY', 'LIGHT')),
    CONSTRAINT FK_lrnpassion_carousel_slide_buttons_slide_id FOREIGN KEY (slide_id) REFERENCES dbo.lrnpassion_carousel_slides (slide_id)
);
CREATE INDEX IX_lrnpassion_carousel_slide_buttons_slide_id ON dbo.lrnpassion_carousel_slide_buttons (slide_id);
GO

/* ---- lrnpassion_featured_items — Home page builder ----
   Products featured on the home page and at the top of the Order page, with an optional imported photo. */
CREATE TABLE dbo.lrnpassion_featured_items (
    featured_id INT IDENTITY(1,1) NOT NULL,
    product_id INT NOT NULL,
    custom_image_path NVARCHAR(255) NULL,
    tagline NVARCHAR(120) NULL,
    display_order INT NOT NULL CONSTRAINT DF_lrnpassion_featured_items_display_order DEFAULT (0),
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_featured_items_created_at DEFAULT (SYSDATETIME()),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_featured_items PRIMARY KEY (featured_id),
    CONSTRAINT FK_lrnpassion_featured_items_product_id FOREIGN KEY (product_id) REFERENCES dbo.lrnpassion_products (product_id)
);
CREATE INDEX IX_lrnpassion_featured_items_product_id ON dbo.lrnpassion_featured_items (product_id);
CREATE UNIQUE INDEX UX_lrnpassion_featured_items_product_id ON dbo.lrnpassion_featured_items (product_id) WHERE archived_at IS NULL;
GO

/* ---- lrnpassion_site_events — Home page builder ----
   Events shown in the Events section (workshops, bake sales, holiday pre-orders). */
CREATE TABLE dbo.lrnpassion_site_events (
    event_id INT IDENTITY(1,1) NOT NULL,
    title NVARCHAR(120) NOT NULL,
    description NVARCHAR(1000) NULL,
    image_path NVARCHAR(255) NULL,
    starts_at DATETIME2(0) NOT NULL,
    ends_at DATETIME2(0) NULL,
    venue NVARCHAR(120) NULL,
    button_label NVARCHAR(40) NULL,
    button_link NVARCHAR(255) NULL,
    is_visible BIT NOT NULL CONSTRAINT DF_lrnpassion_site_events_is_visible DEFAULT (1),
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_site_events_created_at DEFAULT (SYSDATETIME()),
    updated_at DATETIME2(0) NULL,
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_site_events PRIMARY KEY (event_id)
);
GO

/* ---- lrnpassion_gallery_photos — Home page builder ----
   Photos in the Gallery section. */
CREATE TABLE dbo.lrnpassion_gallery_photos (
    photo_id INT IDENTITY(1,1) NOT NULL,
    image_path NVARCHAR(255) NOT NULL,
    caption NVARCHAR(150) NULL,
    display_order INT NOT NULL CONSTRAINT DF_lrnpassion_gallery_photos_display_order DEFAULT (0),
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_gallery_photos_created_at DEFAULT (SYSDATETIME()),
    archived_at DATETIME2(0) NULL,
    deleted_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_gallery_photos PRIMARY KEY (photo_id)
);
GO

/* ---- lrnpassion_notifications — System & audit ----
   In-app messages, e.g. 'Your order is out for delivery' or 'New message about PSN-…'. */
CREATE TABLE dbo.lrnpassion_notifications (
    notification_id INT IDENTITY(1,1) NOT NULL,
    user_id INT NOT NULL,
    order_id INT NULL,
    title NVARCHAR(100) NOT NULL,
    message NVARCHAR(255) NOT NULL,
    is_read BIT NOT NULL CONSTRAINT DF_lrnpassion_notifications_is_read DEFAULT (0),
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_notifications_created_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_notifications PRIMARY KEY (notification_id),
    CONSTRAINT FK_lrnpassion_notifications_user_id FOREIGN KEY (user_id) REFERENCES dbo.lrnpassion_users (user_id),
    CONSTRAINT FK_lrnpassion_notifications_order_id FOREIGN KEY (order_id) REFERENCES dbo.lrnpassion_orders (order_id)
);
CREATE INDEX IX_lrnpassion_notifications_user_id ON dbo.lrnpassion_notifications (user_id);
CREATE INDEX IX_lrnpassion_notifications_order_id ON dbo.lrnpassion_notifications (order_id);
GO

/* ---- lrnpassion_audit_logs — System & audit ----
   Who did what, when: sign-ins, creates, updates, archives, restores, status changes, payments and grades. */
CREATE TABLE dbo.lrnpassion_audit_logs (
    audit_id BIGINT IDENTITY(1,1) NOT NULL,
    user_id INT NULL,
    action NVARCHAR(20) NOT NULL,
    module NVARCHAR(50) NOT NULL,
    table_name NVARCHAR(60) NULL,
    record_id NVARCHAR(40) NULL,
    description NVARCHAR(500) NOT NULL,
    old_values NVARCHAR(MAX) NULL,
    new_values NVARCHAR(MAX) NULL,
    ip_address NVARCHAR(45) NULL,
    user_agent NVARCHAR(255) NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_audit_logs_created_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_audit_logs PRIMARY KEY (audit_id),
    CONSTRAINT CK_lrnpassion_audit_logs_action CHECK (action IN ('CREATE', 'UPDATE', 'ARCHIVE', 'RESTORE', 'DELETE', 'LOGIN', 'LOGOUT', 'LOGIN_FAILED', 'STATUS_CHANGE', 'PAYMENT', 'GRADE')),
    CONSTRAINT FK_lrnpassion_audit_logs_user_id FOREIGN KEY (user_id) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_audit_logs_user_id ON dbo.lrnpassion_audit_logs (user_id);
CREATE INDEX IX_lrnpassion_audit_logs_created_at ON dbo.lrnpassion_audit_logs (created_at);
CREATE INDEX IX_lrnpassion_audit_logs_module_action ON dbo.lrnpassion_audit_logs (module, action);
GO

/* ---- lrnpassion_system_settings — System & audit ----
   Café information and options editable by admins (address, hours, delivery fee…). Secrets such as API keys stay in config files, not here. */
CREATE TABLE dbo.lrnpassion_system_settings (
    setting_key NVARCHAR(60) NOT NULL,
    setting_value NVARCHAR(1000) NULL,
    description NVARCHAR(255) NULL,
    updated_by INT NULL,
    updated_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_system_settings_updated_at DEFAULT (SYSDATETIME()),
    CONSTRAINT PK_lrnpassion_system_settings PRIMARY KEY (setting_key),
    CONSTRAINT FK_lrnpassion_system_settings_updated_by FOREIGN KEY (updated_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_system_settings_updated_by ON dbo.lrnpassion_system_settings (updated_by);
GO

/* ---- lrnpassion_cafe_special_days — System & audit ----
   Dates that differ from the usual opening days in Settings: closed all day, a half day with its own hours, or open on a usual day off. Changing a date archives its row and adds a new one; archiving puts the date back to the usual. */
CREATE TABLE dbo.lrnpassion_cafe_special_days (
    special_day_id INT IDENTITY(1,1) NOT NULL,
    special_date DATE NOT NULL,
    day_type NVARCHAR(10) NOT NULL,
    open_time TIME(0) NULL,
    close_time TIME(0) NULL,
    reason NVARCHAR(20) NULL,
    note NVARCHAR(100) NULL,
    created_by INT NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_cafe_special_days_created_at DEFAULT (SYSDATETIME()),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_cafe_special_days PRIMARY KEY (special_day_id),
    CONSTRAINT CK_lrnpassion_cafe_special_days_day_type CHECK (day_type IN ('CLOSED', 'HALF_DAY', 'OPEN')),
    CONSTRAINT CK_lrnpassion_cafe_special_days_reason CHECK (reason IN ('PRIVATE_EVENT', 'HOLIDAY', 'STAFF_TRAINING', 'MAINTENANCE', 'OTHER')),
    CONSTRAINT CK_lrnpassion_cafe_special_days_times CHECK (open_time IS NULL OR close_time IS NULL OR open_time < close_time),
    CONSTRAINT FK_lrnpassion_cafe_special_days_created_by FOREIGN KEY (created_by) REFERENCES dbo.lrnpassion_users (user_id)
);
CREATE INDEX IX_lrnpassion_cafe_special_days_created_by ON dbo.lrnpassion_cafe_special_days (created_by);
CREATE UNIQUE INDEX UX_lrnpassion_cafe_special_days_special_date ON dbo.lrnpassion_cafe_special_days (special_date) WHERE archived_at IS NULL;
GO

/* ==========================================================================
   Views used by the dashboards
   ========================================================================== */
CREATE VIEW dbo.lrnpassion_vw_product_availability AS
/* Ready and frozen pieces per product (unexpired, not archived) and what customers see:
   ready stock = AVAILABLE, only frozen = TAKES_LONGER, none or switched off = UNAVAILABLE */
SELECT p.product_id,
       p.product_name,
       p.stock_mode,
       COALESCE(SUM(CASE WHEN b.batch_state = 'READY'  THEN b.quantity_on_hand END), 0) AS ready_qty,
       COALESCE(SUM(CASE WHEN b.batch_state = 'FROZEN' THEN b.quantity_on_hand END), 0) AS frozen_qty,
       CASE
         WHEN p.is_available = 0 THEN 'UNAVAILABLE'
         WHEN p.stock_mode = 'MADE_TO_ORDER' THEN 'AVAILABLE'
         WHEN SUM(CASE WHEN b.batch_state = 'READY'  THEN b.quantity_on_hand END) > 0 THEN 'AVAILABLE'
         WHEN SUM(CASE WHEN b.batch_state = 'FROZEN' THEN b.quantity_on_hand END) > 0 THEN 'TAKES_LONGER'
         ELSE 'UNAVAILABLE'
       END AS availability
FROM dbo.lrnpassion_products AS p
LEFT JOIN dbo.lrnpassion_inventory_batches AS b
       ON b.product_id = p.product_id
      AND b.archived_at IS NULL AND b.deleted_at IS NULL
      AND b.quantity_on_hand > 0
      AND b.expires_at > SYSDATETIME()
WHERE p.archived_at IS NULL AND p.deleted_at IS NULL
GROUP BY p.product_id, p.product_name, p.stock_mode, p.is_available;
GO

CREATE VIEW dbo.lrnpassion_vw_daily_sales AS
/* Paid orders per day, split by channel */
SELECT CAST(o.placed_at AS date)  AS sales_date,
       COUNT(*)                   AS paid_orders,
       SUM(o.total_amount)        AS gross_sales,
       SUM(CASE WHEN o.order_channel = 'ONLINE'  THEN o.total_amount ELSE 0 END) AS online_sales,
       SUM(CASE WHEN o.order_channel = 'WALK_IN' THEN o.total_amount ELSE 0 END) AS walk_in_sales,
       SUM(CASE WHEN o.order_channel = 'PHONE'   THEN o.total_amount ELSE 0 END) AS phone_sales
FROM dbo.lrnpassion_orders AS o
WHERE o.payment_status = 'PAID'
GROUP BY CAST(o.placed_at AS date);
GO

CREATE VIEW dbo.lrnpassion_vw_staff_grades AS
/* Shifts worked, days on leave and the average daily grade per staff member */
SELECT u.user_id,
       u.first_name + N' ' + u.last_name AS staff_name,
       s.scholar_no,
       SUM(CASE WHEN d.duty_type = 'WORK'  THEN 1 ELSE 0 END) AS shifts,
       SUM(CASE WHEN d.duty_type = 'LEAVE' THEN 1 ELSE 0 END) AS leave_days,
       COUNT(g.grade_id)                                      AS graded_shifts,
       CAST(AVG(CAST(g.grade AS DECIMAL(5,2))) AS DECIMAL(5,2)) AS average_grade
FROM dbo.lrnpassion_users AS u
JOIN dbo.lrnpassion_duty_assignments AS d ON d.staff_id = u.user_id AND d.archived_at IS NULL
LEFT JOIN dbo.lrnpassion_duty_grades AS g ON g.assignment_id = d.assignment_id
LEFT JOIN dbo.lrnpassion_scholars AS s ON s.user_id = u.user_id
GROUP BY u.user_id, u.first_name, u.last_name, s.scholar_no;
GO
