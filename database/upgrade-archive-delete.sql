/* ==========================================================================
   La Rose Noire Passion — Archive and Delete (run once in SSMS on LRNPH_OJT)

   What it does (safe to run more than once; keeps all data):
   1. Adds deleted_at to the tables an admin manages: users, categories, products,
      add-on groups, home page sections, carousel slides, events, gallery photos
      and inventory batches.
        archived_at = archived: hidden, can be restored from Manage -> Archive
        deleted_at  = deleted: hidden for good, kept as a record
   2. Everything that was "deleted" before this update (archived_at set on those
      tables) becomes deleted, so nothing you removed suddenly shows up in Archive.
   3. A name stays taken while its row is archived (so it can be restored), and is
      freed when the row is deleted: the unique indexes now use deleted_at.
   4. The activity log accepts the new action DELETE, and the home page accepts the
      new Calendar section (section type CALENDAR).
   5. The stock view also leaves out deleted products and batches.

   Run upgrade-soft-delete.sql first if you never ran it.
   ========================================================================== */
USE LRNPH_OJT;
GO
SET NOCOUNT ON;
GO

-- users
IF COL_LENGTH('dbo.lrnpassion_users', 'deleted_at') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_users ADD deleted_at DATETIME2(0) NULL;');
    EXEC('UPDATE dbo.lrnpassion_users SET deleted_at = archived_at, archived_at = NULL WHERE archived_at IS NOT NULL;');
    PRINT 'lrnpassion_users: added deleted_at; earlier deletions moved to it.';
END
GO
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_users_email' AND object_id = OBJECT_ID('dbo.lrnpassion_users'))
    DROP INDEX UX_lrnpassion_users_email ON dbo.lrnpassion_users;
GO
CREATE UNIQUE INDEX UX_lrnpassion_users_email ON dbo.lrnpassion_users (email) WHERE deleted_at IS NULL;
GO
-- categories
IF COL_LENGTH('dbo.lrnpassion_categories', 'deleted_at') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_categories ADD deleted_at DATETIME2(0) NULL;');
    EXEC('UPDATE dbo.lrnpassion_categories SET deleted_at = archived_at, archived_at = NULL WHERE archived_at IS NOT NULL;');
    PRINT 'lrnpassion_categories: added deleted_at; earlier deletions moved to it.';
END
GO
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_categories_category_name' AND object_id = OBJECT_ID('dbo.lrnpassion_categories'))
    DROP INDEX UX_lrnpassion_categories_category_name ON dbo.lrnpassion_categories;
GO
CREATE UNIQUE INDEX UX_lrnpassion_categories_category_name ON dbo.lrnpassion_categories (category_name) WHERE deleted_at IS NULL;
GO
-- products
IF COL_LENGTH('dbo.lrnpassion_products', 'deleted_at') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_products ADD deleted_at DATETIME2(0) NULL;');
    EXEC('UPDATE dbo.lrnpassion_products SET deleted_at = archived_at, archived_at = NULL WHERE archived_at IS NOT NULL;');
    PRINT 'lrnpassion_products: added deleted_at; earlier deletions moved to it.';
END
GO
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_products_sku' AND object_id = OBJECT_ID('dbo.lrnpassion_products'))
    DROP INDEX UX_lrnpassion_products_sku ON dbo.lrnpassion_products;
GO
CREATE UNIQUE INDEX UX_lrnpassion_products_sku ON dbo.lrnpassion_products (sku) WHERE deleted_at IS NULL;
GO
-- addon_groups
IF COL_LENGTH('dbo.lrnpassion_addon_groups', 'deleted_at') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_addon_groups ADD deleted_at DATETIME2(0) NULL;');
    EXEC('UPDATE dbo.lrnpassion_addon_groups SET deleted_at = archived_at, archived_at = NULL WHERE archived_at IS NOT NULL;');
    PRINT 'lrnpassion_addon_groups: added deleted_at; earlier deletions moved to it.';
END
GO
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_addon_groups_group_name' AND object_id = OBJECT_ID('dbo.lrnpassion_addon_groups'))
    DROP INDEX UX_lrnpassion_addon_groups_group_name ON dbo.lrnpassion_addon_groups;
GO
CREATE UNIQUE INDEX UX_lrnpassion_addon_groups_group_name ON dbo.lrnpassion_addon_groups (group_name) WHERE deleted_at IS NULL;
GO
-- site_sections
IF COL_LENGTH('dbo.lrnpassion_site_sections', 'deleted_at') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_site_sections ADD deleted_at DATETIME2(0) NULL;');
    EXEC('UPDATE dbo.lrnpassion_site_sections SET deleted_at = archived_at, archived_at = NULL WHERE archived_at IS NOT NULL;');
    PRINT 'lrnpassion_site_sections: added deleted_at; earlier deletions moved to it.';
END
GO
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_site_sections_section_type' AND object_id = OBJECT_ID('dbo.lrnpassion_site_sections'))
    DROP INDEX UX_lrnpassion_site_sections_section_type ON dbo.lrnpassion_site_sections;
GO
CREATE UNIQUE INDEX UX_lrnpassion_site_sections_section_type ON dbo.lrnpassion_site_sections (section_type) WHERE deleted_at IS NULL;
GO
-- carousel_slides
IF COL_LENGTH('dbo.lrnpassion_carousel_slides', 'deleted_at') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_carousel_slides ADD deleted_at DATETIME2(0) NULL;');
    EXEC('UPDATE dbo.lrnpassion_carousel_slides SET deleted_at = archived_at, archived_at = NULL WHERE archived_at IS NOT NULL;');
    PRINT 'lrnpassion_carousel_slides: added deleted_at; earlier deletions moved to it.';
END
GO
-- site_events
IF COL_LENGTH('dbo.lrnpassion_site_events', 'deleted_at') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_site_events ADD deleted_at DATETIME2(0) NULL;');
    EXEC('UPDATE dbo.lrnpassion_site_events SET deleted_at = archived_at, archived_at = NULL WHERE archived_at IS NOT NULL;');
    PRINT 'lrnpassion_site_events: added deleted_at; earlier deletions moved to it.';
END
GO
-- gallery_photos
IF COL_LENGTH('dbo.lrnpassion_gallery_photos', 'deleted_at') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_gallery_photos ADD deleted_at DATETIME2(0) NULL;');
    EXEC('UPDATE dbo.lrnpassion_gallery_photos SET deleted_at = archived_at, archived_at = NULL WHERE archived_at IS NOT NULL;');
    PRINT 'lrnpassion_gallery_photos: added deleted_at; earlier deletions moved to it.';
END
GO
-- inventory_batches
IF COL_LENGTH('dbo.lrnpassion_inventory_batches', 'deleted_at') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_inventory_batches ADD deleted_at DATETIME2(0) NULL;');
    EXEC('UPDATE dbo.lrnpassion_inventory_batches SET deleted_at = archived_at, archived_at = NULL WHERE archived_at IS NOT NULL;');
    PRINT 'lrnpassion_inventory_batches: added deleted_at; earlier deletions moved to it.';
END
GO
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_inventory_batches_batch_code' AND object_id = OBJECT_ID('dbo.lrnpassion_inventory_batches'))
    DROP INDEX UX_lrnpassion_inventory_batches_batch_code ON dbo.lrnpassion_inventory_batches;
GO
CREATE UNIQUE INDEX UX_lrnpassion_inventory_batches_batch_code ON dbo.lrnpassion_inventory_batches (batch_code) WHERE deleted_at IS NULL;
GO
-- activity log: new action DELETE
IF OBJECT_ID('dbo.CK_lrnpassion_audit_logs_action', 'C') IS NOT NULL
    ALTER TABLE dbo.lrnpassion_audit_logs DROP CONSTRAINT CK_lrnpassion_audit_logs_action;
GO
ALTER TABLE dbo.lrnpassion_audit_logs WITH CHECK ADD CONSTRAINT CK_lrnpassion_audit_logs_action
    CHECK (action IN ('CREATE', 'UPDATE', 'ARCHIVE', 'RESTORE', 'DELETE', 'LOGIN', 'LOGOUT', 'LOGIN_FAILED', 'STATUS_CHANGE', 'PAYMENT', 'GRADE'));
GO

-- home page: new Calendar section
IF OBJECT_ID('dbo.CK_lrnpassion_site_sections_section_type', 'C') IS NOT NULL
    ALTER TABLE dbo.lrnpassion_site_sections DROP CONSTRAINT CK_lrnpassion_site_sections_section_type;
GO
ALTER TABLE dbo.lrnpassion_site_sections WITH CHECK ADD CONSTRAINT CK_lrnpassion_site_sections_section_type
    CHECK (section_type IN ('CAROUSEL', 'FEATURED', 'MENU', 'ABOUT', 'EVENTS', 'VISIT', 'REVIEWS', 'GALLERY', 'STEPS', 'CALENDAR'));
GO

-- stock view: leave out deleted products and batches
IF OBJECT_ID('dbo.lrnpassion_vw_product_availability', 'V') IS NOT NULL DROP VIEW dbo.lrnpassion_vw_product_availability;
GO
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

PRINT 'Archive and Delete are ready.';
GO
