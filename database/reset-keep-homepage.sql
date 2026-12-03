/* ==========================================================================
   La Rose Noire Passion: clear the data for manual testing
   Keeps:
     - the admin account (@keep_email below) and its roles
     - the home page: sections, header slides and their buttons, events, gallery photos
     - setup the app has no screen for: roles, order statuses, stations, shifts, scholar batches,
       La Rose Noire buildings and rooms
     - Settings (café details, opening hours, delivery fees and switches)
   Deletes everything else: every other account, the menu (categories, products, sizes, add-ons),
   inventory, orders, payments, chats, ratings, deliveries, notifications, the schedule and grades,
   the opening calendar dates, featured products and the activity log.

   Home page notes
     - Featured products are deleted with the menu, so the Featured section hides until you feature
       new products (Admin → Menu, the star on a card).
     - A header slide that showed a product keeps its place but hides until you pick a new product for it.

   Run once in SSMS against LRNPH_OJT. Everything is in one transaction: if any step fails, nothing
   is deleted. This cannot be undone, so back up first if you might want the data back.
   Afterwards new rows start from id 1 again (if your account may reseed; if not, a note is printed
   and the ids simply continue).
   ========================================================================== */
USE LRNPH_OJT;
GO
SET NOCOUNT ON;
SET XACT_ABORT ON;

DECLARE @keep_email NVARCHAR(150) = N'admin@passion.test';   -- the account to keep
DECLARE @admin INT = (SELECT user_id FROM dbo.lrnpassion_users WHERE email = @keep_email);

IF @admin IS NULL
BEGIN
    RAISERROR(N'No account with the e-mail %s. Change @keep_email at the top and run again. Nothing was deleted.', 16, 1, @keep_email);
    RETURN;
END

BEGIN TRANSACTION;

-- orders and everything hanging off them
DELETE FROM dbo.lrnpassion_paymongo_webhook_events;
DELETE FROM dbo.lrnpassion_order_message_reads;
DELETE FROM dbo.lrnpassion_order_messages;
DELETE FROM dbo.lrnpassion_order_ratings;
DELETE FROM dbo.lrnpassion_notifications;
DELETE FROM dbo.lrnpassion_order_deliveries;
DELETE FROM dbo.lrnpassion_order_status_history;
DELETE FROM dbo.lrnpassion_inventory_movements;
DELETE FROM dbo.lrnpassion_order_item_addons;
DELETE FROM dbo.lrnpassion_order_items;
DELETE FROM dbo.lrnpassion_payments;
DELETE FROM dbo.lrnpassion_orders;

-- inventory
UPDATE dbo.lrnpassion_inventory_batches SET parent_batch_id = NULL WHERE parent_batch_id IS NOT NULL;
DELETE FROM dbo.lrnpassion_inventory_batches;

-- menu (home page rows that point at products are let go first)
DELETE FROM dbo.lrnpassion_customer_favorites;
DELETE FROM dbo.lrnpassion_featured_items;
UPDATE dbo.lrnpassion_carousel_slides SET product_id = NULL WHERE product_id IS NOT NULL;
DELETE FROM dbo.lrnpassion_product_addon_groups;
DELETE FROM dbo.lrnpassion_addons;
DELETE FROM dbo.lrnpassion_addon_groups;
DELETE FROM dbo.lrnpassion_product_sizes;
DELETE FROM dbo.lrnpassion_products;
DELETE FROM dbo.lrnpassion_categories;

-- schedule, grades, opening calendar, activity log
DELETE FROM dbo.lrnpassion_duty_grades;
DELETE FROM dbo.lrnpassion_duty_assignment_stations;
DELETE FROM dbo.lrnpassion_duty_assignments;
DELETE FROM dbo.lrnpassion_schedule_days;
DELETE FROM dbo.lrnpassion_cafe_special_days;
DELETE FROM dbo.lrnpassion_audit_logs;

-- accounts: keep only the admin; rows that remember who last changed them now point at the admin
UPDATE dbo.lrnpassion_site_sections   SET updated_by = @admin WHERE updated_by IS NOT NULL AND updated_by <> @admin;
UPDATE dbo.lrnpassion_system_settings SET updated_by = @admin WHERE updated_by IS NOT NULL AND updated_by <> @admin;
UPDATE dbo.lrnpassion_user_roles SET assigned_by = NULL WHERE user_id = @admin;
UPDATE dbo.lrnpassion_users SET created_by = NULL WHERE user_id = @admin;
DELETE FROM dbo.lrnpassion_scholars   WHERE user_id <> @admin;
DELETE FROM dbo.lrnpassion_user_roles WHERE user_id <> @admin;
DELETE FROM dbo.lrnpassion_users      WHERE user_id <> @admin;

COMMIT TRANSACTION;
PRINT N'Cleared. Kept ' + @keep_email + N', the home page, settings and setup tables.';
GO

/* New rows start from id 1 again in the emptied tables (needs table-owner rights; skipped with a note if not). */
DECLARE @t SYSNAME, @sql NVARCHAR(400);
DECLARE emptied CURSOR LOCAL FAST_FORWARD FOR
    SELECT name FROM (VALUES
        (N'lrnpassion_paymongo_webhook_events'), (N'lrnpassion_order_message_reads'), (N'lrnpassion_order_messages'),
        (N'lrnpassion_order_ratings'), (N'lrnpassion_notifications'), (N'lrnpassion_order_deliveries'),
        (N'lrnpassion_order_status_history'), (N'lrnpassion_inventory_movements'), (N'lrnpassion_order_item_addons'),
        (N'lrnpassion_order_items'), (N'lrnpassion_payments'), (N'lrnpassion_orders'), (N'lrnpassion_inventory_batches'),
        (N'lrnpassion_customer_favorites'), (N'lrnpassion_featured_items'), (N'lrnpassion_product_addon_groups'),
        (N'lrnpassion_addons'), (N'lrnpassion_addon_groups'), (N'lrnpassion_product_sizes'), (N'lrnpassion_products'),
        (N'lrnpassion_categories'), (N'lrnpassion_duty_grades'), (N'lrnpassion_duty_assignment_stations'),
        (N'lrnpassion_duty_assignments'), (N'lrnpassion_schedule_days'), (N'lrnpassion_cafe_special_days'),
        (N'lrnpassion_audit_logs')) AS v(name)
    -- skip a table that never had a row (reseeding it to 0 would make its first id 0)
    WHERE EXISTS (SELECT 1 FROM sys.identity_columns ic WHERE ic.object_id = OBJECT_ID(N'dbo.' + v.name) AND ic.last_value IS NOT NULL);
OPEN emptied;
FETCH NEXT FROM emptied INTO @t;
WHILE @@FETCH_STATUS = 0
BEGIN
    BEGIN TRY
        -- only a table that is really empty (if the clearing above stopped, nothing is reseeded)
        SET @sql = N'IF NOT EXISTS (SELECT 1 FROM dbo.' + @t + N') DBCC CHECKIDENT (''dbo.' + @t + N''', RESEED, 0) WITH NO_INFOMSGS;';
        EXEC (@sql);
    END TRY
    BEGIN CATCH
        PRINT N'Could not restart the ids of ' + @t + N' (' + ERROR_MESSAGE() + N'). The data is still cleared.';
    END CATCH
    FETCH NEXT FROM emptied INTO @t;
END
CLOSE emptied;
DEALLOCATE emptied;
GO

/* What is left */
SELECT 'users' AS [table], COUNT(*) AS [rows] FROM dbo.lrnpassion_users
UNION ALL SELECT 'user_roles', COUNT(*) FROM dbo.lrnpassion_user_roles
UNION ALL SELECT 'products', COUNT(*) FROM dbo.lrnpassion_products
UNION ALL SELECT 'orders', COUNT(*) FROM dbo.lrnpassion_orders
UNION ALL SELECT 'site_sections', COUNT(*) FROM dbo.lrnpassion_site_sections
UNION ALL SELECT 'carousel_slides', COUNT(*) FROM dbo.lrnpassion_carousel_slides
UNION ALL SELECT 'site_events', COUNT(*) FROM dbo.lrnpassion_site_events
UNION ALL SELECT 'gallery_photos', COUNT(*) FROM dbo.lrnpassion_gallery_photos
UNION ALL SELECT 'stations', COUNT(*) FROM dbo.lrnpassion_stations
UNION ALL SELECT 'shifts', COUNT(*) FROM dbo.lrnpassion_shifts
UNION ALL SELECT 'system_settings', COUNT(*) FROM dbo.lrnpassion_system_settings;
GO
