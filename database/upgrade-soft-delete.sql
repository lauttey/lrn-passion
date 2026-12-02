/* ==========================================================================
   La Rose Noire Passion — soft-delete rule, favorites and calendar day types
   Run once in SSMS on LRNPH_OJT (Ctrl+O, open this file, F5). It keeps all your data.

   1. Deleting hides a row and keeps it as inactive; adding the same thing again adds
      a NEW row with a new id. So the "only one" rules (one e-mail per account, one
      category per name, ...) now count only rows in use: each UNIQUE constraint on a
      table with archived_at becomes a filtered unique index (WHERE archived_at IS NULL).
   2. user_roles, duty_assignment_stations and product_addon_groups get their own id
      column, so a removed link can be added again as a new row.
   3. New table lrnpassion_customer_favorites (the star on menu cards).
   4. lrnpassion_cafe_special_days is rebuilt with its own id and day types
      (closed all day, half day with its hours, open on a usual day off) and a reason.
      Dates already set are copied over.
   Safe to run twice. If anything fails, nothing is changed (one transaction).
   ========================================================================== */
USE LRNPH_OJT;
GO
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
SET XACT_ABORT ON;
GO
BEGIN TRANSACTION;

/* ---- link tables get their own id ---- */
IF COL_LENGTH('dbo.lrnpassion_user_roles', 'user_role_id') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_user_roles ADD user_role_id INT IDENTITY(1,1) NOT NULL;');
    EXEC('ALTER TABLE dbo.lrnpassion_user_roles DROP CONSTRAINT PK_lrnpassion_user_roles;');
    EXEC('ALTER TABLE dbo.lrnpassion_user_roles ADD CONSTRAINT PK_lrnpassion_user_roles PRIMARY KEY (user_role_id);');
END;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_lrnpassion_user_roles_user_id' AND object_id = OBJECT_ID('dbo.lrnpassion_user_roles')) EXEC('CREATE INDEX IX_lrnpassion_user_roles_user_id ON dbo.lrnpassion_user_roles (user_id);');
IF COL_LENGTH('dbo.lrnpassion_duty_assignment_stations', 'assignment_station_id') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_duty_assignment_stations ADD assignment_station_id INT IDENTITY(1,1) NOT NULL;');
    EXEC('ALTER TABLE dbo.lrnpassion_duty_assignment_stations DROP CONSTRAINT PK_lrnpassion_duty_assignment_stations;');
    EXEC('ALTER TABLE dbo.lrnpassion_duty_assignment_stations ADD CONSTRAINT PK_lrnpassion_duty_assignment_stations PRIMARY KEY (assignment_station_id);');
END;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_lrnpassion_duty_assignment_stations_assignment_id' AND object_id = OBJECT_ID('dbo.lrnpassion_duty_assignment_stations')) EXEC('CREATE INDEX IX_lrnpassion_duty_assignment_stations_assignment_id ON dbo.lrnpassion_duty_assignment_stations (assignment_id);');
IF COL_LENGTH('dbo.lrnpassion_product_addon_groups', 'product_addon_group_id') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_product_addon_groups ADD product_addon_group_id INT IDENTITY(1,1) NOT NULL;');
    EXEC('ALTER TABLE dbo.lrnpassion_product_addon_groups DROP CONSTRAINT PK_lrnpassion_product_addon_groups;');
    EXEC('ALTER TABLE dbo.lrnpassion_product_addon_groups ADD CONSTRAINT PK_lrnpassion_product_addon_groups PRIMARY KEY (product_addon_group_id);');
END;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_lrnpassion_product_addon_groups_product_id' AND object_id = OBJECT_ID('dbo.lrnpassion_product_addon_groups')) EXEC('CREATE INDEX IX_lrnpassion_product_addon_groups_product_id ON dbo.lrnpassion_product_addon_groups (product_id);');

/* ---- "only one" rules count only rows in use ---- */
IF OBJECT_ID('dbo.UQ_lrnpassion_users_email', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_users DROP CONSTRAINT UQ_lrnpassion_users_email;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_users_email' AND object_id = OBJECT_ID('dbo.lrnpassion_users')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_users_email ON dbo.lrnpassion_users (email) WHERE archived_at IS NULL;');
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_user_roles_user_id_role_id' AND object_id = OBJECT_ID('dbo.lrnpassion_user_roles')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_user_roles_user_id_role_id ON dbo.lrnpassion_user_roles (user_id, role_id) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_scholar_batches_batch_code', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_scholar_batches DROP CONSTRAINT UQ_lrnpassion_scholar_batches_batch_code;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_scholar_batches_batch_code' AND object_id = OBJECT_ID('dbo.lrnpassion_scholar_batches')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_scholar_batches_batch_code ON dbo.lrnpassion_scholar_batches (batch_code) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_scholars_user_id', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_scholars DROP CONSTRAINT UQ_lrnpassion_scholars_user_id;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_scholars_user_id' AND object_id = OBJECT_ID('dbo.lrnpassion_scholars')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_scholars_user_id ON dbo.lrnpassion_scholars (user_id) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_scholars_scholar_no', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_scholars DROP CONSTRAINT UQ_lrnpassion_scholars_scholar_no;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_scholars_scholar_no' AND object_id = OBJECT_ID('dbo.lrnpassion_scholars')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_scholars_scholar_no ON dbo.lrnpassion_scholars (scholar_no) WHERE archived_at IS NULL;');
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_lrnpassion_scholars_user_id' AND object_id = OBJECT_ID('dbo.lrnpassion_scholars')) EXEC('CREATE INDEX IX_lrnpassion_scholars_user_id ON dbo.lrnpassion_scholars (user_id);');
IF OBJECT_ID('dbo.UQ_lrnpassion_stations_station_name', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_stations DROP CONSTRAINT UQ_lrnpassion_stations_station_name;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_stations_station_name' AND object_id = OBJECT_ID('dbo.lrnpassion_stations')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_stations_station_name ON dbo.lrnpassion_stations (station_name) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_shifts_shift_name', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_shifts DROP CONSTRAINT UQ_lrnpassion_shifts_shift_name;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_shifts_shift_name' AND object_id = OBJECT_ID('dbo.lrnpassion_shifts')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_shifts_shift_name ON dbo.lrnpassion_shifts (shift_name) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_duty_assignments_staff_id_duty_date', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_duty_assignments DROP CONSTRAINT UQ_lrnpassion_duty_assignments_staff_id_duty_date;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_duty_assignments_staff_id_duty_date' AND object_id = OBJECT_ID('dbo.lrnpassion_duty_assignments')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_duty_assignments_staff_id_duty_date ON dbo.lrnpassion_duty_assignments (staff_id, duty_date) WHERE archived_at IS NULL;');
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_duty_assignment_stations_assignment_id_station_id' AND object_id = OBJECT_ID('dbo.lrnpassion_duty_assignment_stations')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_duty_assignment_stations_assignment_id_station_id ON dbo.lrnpassion_duty_assignment_stations (assignment_id, station_id) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_categories_category_name', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_categories DROP CONSTRAINT UQ_lrnpassion_categories_category_name;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_categories_category_name' AND object_id = OBJECT_ID('dbo.lrnpassion_categories')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_categories_category_name ON dbo.lrnpassion_categories (category_name) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_products_sku', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_products DROP CONSTRAINT UQ_lrnpassion_products_sku;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_products_sku' AND object_id = OBJECT_ID('dbo.lrnpassion_products')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_products_sku ON dbo.lrnpassion_products (sku) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_product_sizes_product_id_size_name', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_product_sizes DROP CONSTRAINT UQ_lrnpassion_product_sizes_product_id_size_name;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_product_sizes_product_id_size_name' AND object_id = OBJECT_ID('dbo.lrnpassion_product_sizes')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_product_sizes_product_id_size_name ON dbo.lrnpassion_product_sizes (product_id, size_name) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_addon_groups_group_name', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_addon_groups DROP CONSTRAINT UQ_lrnpassion_addon_groups_group_name;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_addon_groups_group_name' AND object_id = OBJECT_ID('dbo.lrnpassion_addon_groups')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_addon_groups_group_name ON dbo.lrnpassion_addon_groups (group_name) WHERE archived_at IS NULL;');
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_product_addon_groups_product_id_addon_group_id' AND object_id = OBJECT_ID('dbo.lrnpassion_product_addon_groups')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_product_addon_groups_product_id_addon_group_id ON dbo.lrnpassion_product_addon_groups (product_id, addon_group_id) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_inventory_batches_batch_code', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_inventory_batches DROP CONSTRAINT UQ_lrnpassion_inventory_batches_batch_code;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_inventory_batches_batch_code' AND object_id = OBJECT_ID('dbo.lrnpassion_inventory_batches')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_inventory_batches_batch_code ON dbo.lrnpassion_inventory_batches (batch_code) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_lrn_buildings_building_code', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_lrn_buildings DROP CONSTRAINT UQ_lrnpassion_lrn_buildings_building_code;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_lrn_buildings_building_code' AND object_id = OBJECT_ID('dbo.lrnpassion_lrn_buildings')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_lrn_buildings_building_code ON dbo.lrnpassion_lrn_buildings (building_code) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_lrn_rooms_building_id_room_code', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_lrn_rooms DROP CONSTRAINT UQ_lrnpassion_lrn_rooms_building_id_room_code;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_lrn_rooms_building_id_room_code' AND object_id = OBJECT_ID('dbo.lrnpassion_lrn_rooms')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_lrn_rooms_building_id_room_code ON dbo.lrnpassion_lrn_rooms (building_id, room_code) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_site_sections_section_type', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_site_sections DROP CONSTRAINT UQ_lrnpassion_site_sections_section_type;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_site_sections_section_type' AND object_id = OBJECT_ID('dbo.lrnpassion_site_sections')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_site_sections_section_type ON dbo.lrnpassion_site_sections (section_type) WHERE archived_at IS NULL;');
IF OBJECT_ID('dbo.UQ_lrnpassion_featured_items_product_id', 'UQ') IS NOT NULL ALTER TABLE dbo.lrnpassion_featured_items DROP CONSTRAINT UQ_lrnpassion_featured_items_product_id;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_featured_items_product_id' AND object_id = OBJECT_ID('dbo.lrnpassion_featured_items')) EXEC('CREATE UNIQUE INDEX UX_lrnpassion_featured_items_product_id ON dbo.lrnpassion_featured_items (product_id) WHERE archived_at IS NULL;');
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_lrnpassion_featured_items_product_id' AND object_id = OBJECT_ID('dbo.lrnpassion_featured_items')) EXEC('CREATE INDEX IX_lrnpassion_featured_items_product_id ON dbo.lrnpassion_featured_items (product_id);');

/* ---- favorites ---- */
IF OBJECT_ID('dbo.lrnpassion_customer_favorites', 'U') IS NULL
BEGIN
    EXEC('CREATE TABLE dbo.lrnpassion_customer_favorites (
    favorite_id INT IDENTITY(1,1) NOT NULL,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    created_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_customer_favorites_created_at DEFAULT (SYSDATETIME()),
    archived_at DATETIME2(0) NULL,
    CONSTRAINT PK_lrnpassion_customer_favorites PRIMARY KEY (favorite_id),
    CONSTRAINT FK_lrnpassion_customer_favorites_user_id FOREIGN KEY (user_id) REFERENCES dbo.lrnpassion_users (user_id),
    CONSTRAINT FK_lrnpassion_customer_favorites_product_id FOREIGN KEY (product_id) REFERENCES dbo.lrnpassion_products (product_id)
);');
    EXEC('CREATE INDEX IX_lrnpassion_customer_favorites_user_id ON dbo.lrnpassion_customer_favorites (user_id);');
    EXEC('CREATE INDEX IX_lrnpassion_customer_favorites_product_id ON dbo.lrnpassion_customer_favorites (product_id);');
    EXEC('CREATE UNIQUE INDEX UX_lrnpassion_customer_favorites_user_id_product_id ON dbo.lrnpassion_customer_favorites (user_id, product_id) WHERE archived_at IS NULL;');
END;

/* ---- calendar day types: copy the dates, rebuild the table, put them back ---- */
IF COL_LENGTH('dbo.lrnpassion_cafe_special_days', 'special_day_id') IS NULL
BEGIN
    IF OBJECT_ID('tempdb..#days') IS NOT NULL DROP TABLE #days;
    CREATE TABLE #days (special_date DATE, is_open BIT, note NVARCHAR(100), updated_by INT, updated_at DATETIME2(0), archived_at DATETIME2(0));
    IF OBJECT_ID('dbo.lrnpassion_cafe_special_days', 'U') IS NOT NULL
    BEGIN
        EXEC('INSERT INTO #days SELECT special_date, is_open, note, updated_by, updated_at, archived_at FROM dbo.lrnpassion_cafe_special_days;');
        DROP TABLE dbo.lrnpassion_cafe_special_days;
    END;
    EXEC('CREATE TABLE dbo.lrnpassion_cafe_special_days (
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
    CONSTRAINT CK_lrnpassion_cafe_special_days_day_type CHECK (day_type IN (''CLOSED'', ''HALF_DAY'', ''OPEN'')),
    CONSTRAINT CK_lrnpassion_cafe_special_days_reason CHECK (reason IN (''PRIVATE_EVENT'', ''HOLIDAY'', ''STAFF_TRAINING'', ''MAINTENANCE'', ''OTHER'')),
    CONSTRAINT CK_lrnpassion_cafe_special_days_times CHECK (open_time IS NULL OR close_time IS NULL OR open_time < close_time),
    CONSTRAINT FK_lrnpassion_cafe_special_days_created_by FOREIGN KEY (created_by) REFERENCES dbo.lrnpassion_users (user_id)
);');
    EXEC('CREATE INDEX IX_lrnpassion_cafe_special_days_created_by ON dbo.lrnpassion_cafe_special_days (created_by);');
    EXEC('CREATE UNIQUE INDEX UX_lrnpassion_cafe_special_days_special_date ON dbo.lrnpassion_cafe_special_days (special_date) WHERE archived_at IS NULL;');
    -- (run through EXEC so the batch compiles against the old table)
    EXEC('INSERT INTO dbo.lrnpassion_cafe_special_days (special_date, day_type, note, created_by, created_at, archived_at)
          SELECT special_date, CASE WHEN is_open = 1 THEN ''OPEN'' ELSE ''CLOSED'' END, note, updated_by, updated_at, archived_at
          FROM #days ORDER BY updated_at;');
    DROP TABLE #days;
END;

COMMIT;
GO
PRINT 'Done: soft-delete rule, favorites and calendar day types are ready.';
GO
