/* ==========================================================================
   La Rose Noire Passion — clear the database and load a small starting set
   Runs in LRNPH_OJT and only touches the lrnpassion_ tables.
   Clears every lrnpassion_ table, restarts their ids, and loads:
     - 6 accounts (password passion123 for all):
         admin@passion.test                Admin
         supervisor@passion.test           Supervisor
         staff@passion.test                Staff (a scholar)
         customer@passion.test             Customer
         kristine.villanueva@passion.test  Staff (a scholar)
         joshua.ramos@passion.test         Staff (a scholar)
     - at least 3 rows in every table; order_statuses and system_settings keep all their rows
     - lrn_buildings: LRN 1 and LRN 2, plus an archived placeholder (the map still shows two)
   Needs the current table design: run upgrade-soft-delete.sql, upgrade-archive-delete.sql, add-station-management.sql
   and add-supervisor-role.sql first if you haven't.
   ========================================================================== */
USE LRNPH_OJT;
GO
SET NOCOUNT ON;
GO
BEGIN TRANSACTION;
DELETE FROM dbo.lrnpassion_cafe_special_days;
DELETE FROM dbo.lrnpassion_system_settings;
DELETE FROM dbo.lrnpassion_audit_logs;
DELETE FROM dbo.lrnpassion_notifications;
DELETE FROM dbo.lrnpassion_gallery_photos;
DELETE FROM dbo.lrnpassion_site_events;
DELETE FROM dbo.lrnpassion_featured_items;
DELETE FROM dbo.lrnpassion_carousel_slide_buttons;
DELETE FROM dbo.lrnpassion_carousel_slides;
DELETE FROM dbo.lrnpassion_site_sections;
DELETE FROM dbo.lrnpassion_order_deliveries;
DELETE FROM dbo.lrnpassion_lrn_rooms;
DELETE FROM dbo.lrnpassion_lrn_buildings;
DELETE FROM dbo.lrnpassion_order_message_reads;
DELETE FROM dbo.lrnpassion_order_messages;
DELETE FROM dbo.lrnpassion_order_ratings;
DELETE FROM dbo.lrnpassion_paymongo_webhook_events;
DELETE FROM dbo.lrnpassion_payments;
DELETE FROM dbo.lrnpassion_order_status_history;
DELETE FROM dbo.lrnpassion_ingredient_movements;
DELETE FROM dbo.lrnpassion_order_item_addons;
DELETE FROM dbo.lrnpassion_inventory_movements;
DELETE FROM dbo.lrnpassion_order_items;
DELETE FROM dbo.lrnpassion_orders;
DELETE FROM dbo.lrnpassion_order_statuses;
DELETE FROM dbo.lrnpassion_inventory_batches;
DELETE FROM dbo.lrnpassion_customer_favorites;
DELETE FROM dbo.lrnpassion_product_addon_groups;
DELETE FROM dbo.lrnpassion_product_ingredients;
DELETE FROM dbo.lrnpassion_addons;
DELETE FROM dbo.lrnpassion_ingredients;
DELETE FROM dbo.lrnpassion_addon_groups;
DELETE FROM dbo.lrnpassion_product_sizes;
DELETE FROM dbo.lrnpassion_products;
DELETE FROM dbo.lrnpassion_categories;
DELETE FROM dbo.lrnpassion_duty_grades;
DELETE FROM dbo.lrnpassion_schedule_days;
DELETE FROM dbo.lrnpassion_duty_assignment_stations;
DELETE FROM dbo.lrnpassion_duty_assignments;
DELETE FROM dbo.lrnpassion_shifts;
DELETE FROM dbo.lrnpassion_stations;
DELETE FROM dbo.lrnpassion_scholars;
DELETE FROM dbo.lrnpassion_scholar_batches;
DELETE FROM dbo.lrnpassion_user_roles;
DELETE FROM dbo.lrnpassion_roles;
DELETE FROM dbo.lrnpassion_users;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_users')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_users', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_users', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_roles')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_roles', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_roles', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_user_roles')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_user_roles', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_user_roles', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_scholar_batches')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_scholar_batches', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_scholar_batches', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_scholars')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_scholars', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_scholars', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_stations')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_stations', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_stations', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_shifts')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_shifts', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_shifts', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_duty_assignments')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_duty_assignments', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_duty_assignments', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_duty_assignment_stations')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_duty_assignment_stations', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_duty_assignment_stations', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_duty_grades')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_duty_grades', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_duty_grades', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_categories')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_categories', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_categories', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_products')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_products', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_products', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_product_sizes')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_product_sizes', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_product_sizes', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_addon_groups')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_addon_groups', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_addon_groups', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_ingredients')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_ingredients', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_ingredients', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_addons')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_addons', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_addons', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_product_ingredients')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_product_ingredients', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_product_ingredients', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_product_addon_groups')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_product_addon_groups', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_product_addon_groups', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_customer_favorites')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_customer_favorites', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_customer_favorites', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_inventory_batches')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_inventory_batches', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_inventory_batches', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_order_statuses')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_order_statuses', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_order_statuses', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_orders')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_orders', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_orders', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_order_items')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_order_items', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_order_items', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_inventory_movements')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_inventory_movements', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_inventory_movements', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_order_item_addons')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_order_item_addons', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_order_item_addons', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_ingredient_movements')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_ingredient_movements', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_ingredient_movements', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_order_status_history')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_order_status_history', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_order_status_history', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_payments')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_payments', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_payments', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_paymongo_webhook_events')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_paymongo_webhook_events', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_paymongo_webhook_events', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_order_messages')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_order_messages', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_order_messages', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_lrn_buildings')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_lrn_buildings', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_lrn_buildings', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_lrn_rooms')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_lrn_rooms', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_lrn_rooms', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_site_sections')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_site_sections', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_site_sections', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_carousel_slides')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_carousel_slides', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_carousel_slides', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_carousel_slide_buttons')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_carousel_slide_buttons', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_carousel_slide_buttons', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_featured_items')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_featured_items', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_featured_items', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_site_events')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_site_events', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_site_events', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_gallery_photos')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_gallery_photos', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_gallery_photos', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_notifications')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_notifications', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_notifications', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_audit_logs')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_audit_logs', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_audit_logs', RESEED, 0) WITH NO_INFOMSGS;
IF (SELECT last_value FROM sys.identity_columns WHERE object_id = OBJECT_ID('dbo.lrnpassion_cafe_special_days')) IS NULL DBCC CHECKIDENT ('dbo.lrnpassion_cafe_special_days', RESEED, 1) WITH NO_INFOMSGS; ELSE DBCC CHECKIDENT ('dbo.lrnpassion_cafe_special_days', RESEED, 0) WITH NO_INFOMSGS;
COMMIT;
GO
/* lrnpassion_users: 6 rows */
SET IDENTITY_INSERT dbo.lrnpassion_users ON;
INSERT INTO dbo.lrnpassion_users (user_id, first_name, last_name, email, contact_number, password_hash, account_status, created_by, last_login_at, created_at, updated_at, archived_at, deleted_at) VALUES
  (1, N'Carmela', N'Reyes', N'admin@passion.test', N'0917 555 0102', N'$2y$10$E1RQz1zSGqnXoSzjr0lcHeryF.dTORRyL0iyYBfqDOGiJ.U.0P7qG', N'ACTIVE', NULL, NULL, N'2026-11-03 09:00:00', NULL, NULL, NULL),
  (2, N'Angelo', N'Bautista', N'staff@passion.test', N'0918 555 0201', N'$2y$10$E1RQz1zSGqnXoSzjr0lcHeryF.dTORRyL0iyYBfqDOGiJ.U.0P7qG', N'ACTIVE', 1, NULL, N'2026-11-03 09:00:00', NULL, NULL, NULL),
  (3, N'Andrea', N'Cruz', N'customer@passion.test', N'0917 555 0301', N'$2y$10$E1RQz1zSGqnXoSzjr0lcHeryF.dTORRyL0iyYBfqDOGiJ.U.0P7qG', N'ACTIVE', 1, NULL, N'2026-11-03 09:00:00', NULL, NULL, NULL),
  (4, N'Kristine Mae', N'Villanueva', N'kristine.villanueva@passion.test', N'0918 555 0202', N'$2y$10$E1RQz1zSGqnXoSzjr0lcHeryF.dTORRyL0iyYBfqDOGiJ.U.0P7qG', N'ACTIVE', 1, NULL, N'2026-11-03 09:00:00', NULL, NULL, NULL),
  (5, N'Joshua', N'Ramos', N'joshua.ramos@passion.test', N'0918 555 0203', N'$2y$10$E1RQz1zSGqnXoSzjr0lcHeryF.dTORRyL0iyYBfqDOGiJ.U.0P7qG', N'ACTIVE', 1, NULL, N'2026-11-03 09:00:00', NULL, NULL, NULL),
  (6, N'Teresa', N'Valdez', N'supervisor@passion.test', N'0917 555 0105', N'$2y$10$E1RQz1zSGqnXoSzjr0lcHeryF.dTORRyL0iyYBfqDOGiJ.U.0P7qG', N'ACTIVE', 1, NULL, N'2026-11-03 09:00:00', NULL, NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_users OFF;
GO
/* lrnpassion_roles: 4 rows */
SET IDENTITY_INSERT dbo.lrnpassion_roles ON;
INSERT INTO dbo.lrnpassion_roles (role_id, role_code, role_name, description, created_at) VALUES
  (1, N'CUSTOMER', N'Customer', N'Orders from the menu, follows their orders and chats with the café about them.', N'2026-01-12 08:00:00'),
  (2, N'STAFF', N'Staff', N'Works the counter: incoming orders, POS, inventory batches and the café schedule.', N'2026-01-12 08:00:00'),
  (3, N'ADMIN', N'Admin', N'Sets Passion up: stations, user accounts, settings and the activity log.', N'2026-01-12 08:00:00'),
  (4, N'SUPERVISOR', N'Supervisor', N'Runs the café day to day: today, analytics, order history, inventory, schedule and grades, home page, menu and the archive.', N'2026-01-12 08:00:00');
SET IDENTITY_INSERT dbo.lrnpassion_roles OFF;
GO
/* lrnpassion_user_roles: 6 rows */
SET IDENTITY_INSERT dbo.lrnpassion_user_roles ON;
INSERT INTO dbo.lrnpassion_user_roles (user_role_id, user_id, role_id, assigned_by, assigned_at, archived_at) VALUES
  (1, 1, 3, NULL, N'2026-11-03 09:00:00', NULL),
  (2, 2, 2, 1, N'2026-11-03 09:00:00', NULL),
  (3, 3, 1, 1, N'2026-11-03 09:00:00', NULL),
  (4, 4, 2, 1, N'2026-11-03 09:00:00', NULL),
  (5, 5, 2, 1, N'2026-11-03 09:00:00', NULL),
  (6, 6, 4, 1, N'2026-11-03 09:00:00', NULL);
SET IDENTITY_INSERT dbo.lrnpassion_user_roles OFF;
GO
/* lrnpassion_scholar_batches: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_scholar_batches ON;
INSERT INTO dbo.lrnpassion_scholar_batches (batch_id, batch_code, batch_name, start_date, end_date, batch_status, created_at, archived_at) VALUES
  (1, N'2026-A', N'Batch 2026-A', N'2026-02-02', N'2026-07-31', N'GRADUATED', N'2026-01-20 09:00:00', NULL),
  (2, N'2026-B', N'Batch 2026-B', N'2026-08-03', N'2027-01-29', N'ONGOING', N'2026-07-15 09:00:00', NULL),
  (3, N'2027-A', N'Batch 2027-A', N'2027-02-01', N'2027-07-30', N'UPCOMING', N'2026-11-10 09:00:00', NULL);
SET IDENTITY_INSERT dbo.lrnpassion_scholar_batches OFF;
GO
/* lrnpassion_scholars: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_scholars ON;
INSERT INTO dbo.lrnpassion_scholars (scholar_id, user_id, scholar_no, batch_id, training_start, training_end, training_status, remarks, created_at, updated_at, archived_at) VALUES
  (1, 2, N'SCH-2026B-001', 2, N'2026-08-03', N'2027-01-29', N'IN_TRAINING', N'Strong at the bar. Working on speed during the lunch rush.', N'2026-08-03 08:00:00', NULL, NULL),
  (2, 4, N'SCH-2026B-002', 2, N'2026-08-03', N'2027-01-29', N'IN_TRAINING', N'Neat lamination; ready to lead the pastry bench on Saturdays.', N'2026-08-03 08:00:00', NULL, NULL),
  (3, 5, N'SCH-2026B-003', 2, N'2026-08-03', N'2027-01-29', N'IN_TRAINING', NULL, N'2026-08-03 08:00:00', NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_scholars OFF;
GO
/* lrnpassion_stations: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_stations ON;
INSERT INTO dbo.lrnpassion_stations (station_id, station_name, short_name, color_hex, description, sort_order, archived_at, deleted_at) VALUES
  (1, N'Barista bar', N'Bar', N'#7A4A2A', N'Espresso drinks, tea and juices', 1, NULL, NULL),
  (2, N'Cashier', N'Cash', N'#C8336B', N'POS, phone orders and payments', 2, NULL, NULL),
  (3, N'Oven & bread', N'Oven', N'#B07A12', N'Bakes frozen batches and fresh bread', 3, NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_stations OFF;
GO
/* lrnpassion_shifts: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_shifts ON;
INSERT INTO dbo.lrnpassion_shifts (shift_id, shift_name, start_time, end_time, archived_at) VALUES
  (1, N'Opening', N'06:00:00', N'14:00:00', NULL),
  (2, N'Mid', N'09:00:00', N'17:00:00', NULL),
  (3, N'Closing', N'12:00:00', N'20:00:00', NULL);
SET IDENTITY_INSERT dbo.lrnpassion_shifts OFF;
GO
/* lrnpassion_duty_assignments: 7 rows */
SET IDENTITY_INSERT dbo.lrnpassion_duty_assignments ON;
INSERT INTO dbo.lrnpassion_duty_assignments (assignment_id, staff_id, duty_date, duty_type, shift_id, start_time, end_time, is_whole_day, notes, assigned_by, is_automatic, created_at, updated_at, archived_at) VALUES
  (1, 2, N'2026-11-30', N'WORK', 1, NULL, NULL, NULL, NULL, 1, 0, N'2026-11-23 16:00:00', NULL, NULL),
  (2, 2, N'2026-12-01', N'WORK', 2, NULL, NULL, NULL, NULL, 1, 0, N'2026-11-24 16:00:00', NULL, NULL),
  (3, 2, N'2026-12-02', N'WORK', 1, NULL, NULL, NULL, NULL, 1, 0, N'2026-11-25 16:00:00', NULL, NULL),
  (4, 4, N'2026-12-01', N'WORK', 1, NULL, NULL, NULL, NULL, 1, 0, N'2026-11-24 16:00:00', NULL, NULL),
  (5, 4, N'2026-12-02', N'WORK', 2, NULL, NULL, NULL, NULL, 1, 0, N'2026-11-25 16:00:00', NULL, NULL),
  (6, 5, N'2026-12-01', N'WORK', 2, NULL, NULL, NULL, NULL, 1, 0, N'2026-11-24 16:00:00', NULL, NULL),
  (7, 5, N'2026-12-02', N'WORK', 1, NULL, NULL, NULL, NULL, 1, 0, N'2026-11-25 16:00:00', NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_duty_assignments OFF;
GO
/* lrnpassion_duty_assignment_stations: 7 rows */
SET IDENTITY_INSERT dbo.lrnpassion_duty_assignment_stations ON;
INSERT INTO dbo.lrnpassion_duty_assignment_stations (assignment_station_id, assignment_id, station_id, archived_at) VALUES
  (1, 1, 1, NULL),
  (2, 2, 2, NULL),
  (3, 3, 3, NULL),
  (4, 4, 3, NULL),
  (5, 5, 1, NULL),
  (6, 6, 1, NULL),
  (7, 7, 2, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_duty_assignment_stations OFF;
GO
/* lrnpassion_schedule_days: 3 rows */
INSERT INTO dbo.lrnpassion_schedule_days (duty_date, is_automatic, updated_by, updated_at) VALUES
  (N'2026-11-30', 0, 1, N'2026-11-28 15:00:00'),
  (N'2026-12-01', 0, 1, N'2026-11-29 15:00:00'),
  (N'2026-12-02', 0, 1, N'2026-11-30 15:00:00');
GO
/* lrnpassion_duty_grades: 7 rows */
SET IDENTITY_INSERT dbo.lrnpassion_duty_grades ON;
INSERT INTO dbo.lrnpassion_duty_grades (grade_id, assignment_id, grade, remarks, graded_by, graded_at, updated_at) VALUES
  (1, 1, 90, N'Quick and tidy at the bar.', 1, N'2026-11-30 17:30:00', NULL),
  (2, 2, 86, N'Good with customers; watch the timing.', 1, N'2026-12-01 17:30:00', NULL),
  (3, 3, 93, N'Great croissant bake.', 1, N'2026-12-02 17:30:00', NULL),
  (4, 4, 88, N'Kept the oven on time.', 1, N'2026-12-01 17:30:00', NULL),
  (5, 5, 84, N'Busy bar; keep the cups stocked.', 1, N'2026-12-02 17:30:00', NULL),
  (6, 6, 91, N'Fast and friendly at the bar.', 1, N'2026-12-01 17:30:00', NULL),
  (7, 7, 79, N'Count the cash drawer twice.', 1, N'2026-12-02 17:30:00', NULL);
SET IDENTITY_INSERT dbo.lrnpassion_duty_grades OFF;
GO
/* lrnpassion_categories: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_categories ON;
INSERT INTO dbo.lrnpassion_categories (category_id, category_name, description, display_order, archived_at, deleted_at) VALUES
  (1, N'Viennoiserie', N'Laminated by the pastry scholars and baked every morning', 1, NULL, NULL),
  (2, N'Coffee', N'Espresso drinks made by the barista scholars', 2, NULL, NULL),
  (3, N'Savory', N'Rolls, empanadas and rice bowls from the culinary scholars', 3, NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_categories OFF;
GO
/* lrnpassion_products: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_products ON;
INSERT INTO dbo.lrnpassion_products (product_id, category_id, sku, product_name, description, base_price, image_path, stock_mode, frozen_shelf_days, ready_shelf_hours, bake_minutes, low_stock_level, is_available, display_order, created_at, updated_at, archived_at, deleted_at) VALUES
  (1, 1, N'VIE-BCR', N'Butter croissant', N'All-butter croissant with a crisp, honeycomb crumb.', 55.00, N'assets/images/products/AOP-French-Butter-Croissant-Straight-60g.webp', N'BATCHES', 30, 24, 25, 8, 1, 1, N'2026-11-03 09:00:00', NULL, NULL, NULL),
  (2, 2, N'COF-AMR', N'Americano', N'Double espresso over hot or cold water.', 70.00, N'assets/images/products/coffee.svg', N'MADE_TO_ORDER', NULL, NULL, NULL, NULL, 1, 1, N'2026-11-03 09:00:00', NULL, NULL, NULL),
  (3, 3, N'SAV-TAP', N'Beef tapa rice bowl', N'Cured beef, garlic rice and a fried egg, cooked fresh each morning.', 120.00, N'assets/images/products/savory.svg', N'BATCHES', NULL, 4, NULL, 5, 1, 1, N'2026-11-03 09:00:00', NULL, NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_products OFF;
GO
/* lrnpassion_product_sizes: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_product_sizes ON;
INSERT INTO dbo.lrnpassion_product_sizes (size_id, product_id, size_name, price_adjustment, is_default, sort_order, archived_at) VALUES
  (1, 2, N'12 oz', 0.00, 1, 1, NULL),
  (2, 2, N'16 oz', 15.00, 0, 2, NULL),
  (3, 2, N'20 oz', 30.00, 0, 3, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_product_sizes OFF;
GO
/* lrnpassion_addon_groups: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_addon_groups ON;
INSERT INTO dbo.lrnpassion_addon_groups (addon_group_id, group_name, selection_type, is_required, max_selections, sort_order, archived_at, deleted_at) VALUES
  (1, N'Temperature', N'SINGLE', 1, NULL, 1, NULL, NULL),
  (2, N'Sweetness', N'SINGLE', 0, NULL, 2, NULL, NULL),
  (3, N'Extras', N'MULTIPLE', 0, 3, 3, NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_addon_groups OFF;
GO
/* lrnpassion_ingredients: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_ingredients ON;
INSERT INTO dbo.lrnpassion_ingredients (ingredient_id, ingredient_name, unit, stock_on_hand, low_stock_level, sort_order, created_at, updated_at, archived_at, deleted_at) VALUES
  (1, N'Espresso beans', N'g', 1000.00, 500.00, 1, N'2026-11-03 09:00:00', N'2026-12-03 07:30:00', NULL, NULL),
  (2, N'12 oz cups', N'pcs', 60.00, 40.00, 2, N'2026-11-03 09:00:00', N'2026-12-03 07:30:00', NULL, NULL),
  (3, N'16 oz cups', N'pcs', 8.00, 30.00, 3, N'2026-11-03 09:00:00', N'2026-12-03 07:30:00', NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_ingredients OFF;
GO
/* lrnpassion_addons: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_addons ON;
INSERT INTO dbo.lrnpassion_addons (addon_id, addon_group_id, addon_name, price, ingredient_id, ingredient_quantity, is_available, sort_order, archived_at) VALUES
  (1, 1, N'Hot', 0.00, NULL, NULL, 1, 1, NULL),
  (2, 2, N'Less sweet', 0.00, NULL, NULL, 1, 1, NULL),
  (3, 3, N'Extra espresso shot', 25.00, 1, 18.00, 1, 1, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_addons OFF;
GO
/* lrnpassion_product_ingredients: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_product_ingredients ON;
INSERT INTO dbo.lrnpassion_product_ingredients (product_ingredient_id, product_id, size_id, ingredient_id, quantity, archived_at) VALUES
  (1, 2, NULL, 1, 18.00, NULL),
  (2, 2, 1, 2, 1.00, NULL),
  (3, 2, 2, 3, 1.00, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_product_ingredients OFF;
GO
/* lrnpassion_product_addon_groups: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_product_addon_groups ON;
INSERT INTO dbo.lrnpassion_product_addon_groups (product_addon_group_id, product_id, addon_group_id, archived_at) VALUES
  (1, 2, 1, NULL),
  (2, 2, 2, NULL),
  (3, 2, 3, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_product_addon_groups OFF;
GO
/* lrnpassion_customer_favorites: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_customer_favorites ON;
INSERT INTO dbo.lrnpassion_customer_favorites (favorite_id, user_id, product_id, created_at, archived_at) VALUES
  (1, 3, 1, N'2026-11-28 08:00:00', NULL),
  (2, 3, 2, N'2026-11-29 08:00:00', NULL),
  (3, 3, 3, N'2026-11-30 08:00:00', NULL);
SET IDENTITY_INSERT dbo.lrnpassion_customer_favorites OFF;
GO
/* lrnpassion_inventory_batches: 4 rows */
SET IDENTITY_INSERT dbo.lrnpassion_inventory_batches ON;
INSERT INTO dbo.lrnpassion_inventory_batches (batch_id, batch_code, product_id, batch_state, parent_batch_id, quantity_made, quantity_on_hand, made_at, expires_at, notes, created_by, created_at, archived_at, deleted_at) VALUES
  (1, N'BCH-261203-VIE-BCR-1', 1, N'READY', NULL, 12, 10, N'2026-12-03 06:30:00', N'2026-12-04 06:30:00', NULL, 2, N'2026-12-03 06:30:00', NULL, NULL),
  (2, N'BCH-261203-VIE-BCR-2', 1, N'FROZEN', NULL, 30, 24, N'2026-12-02 17:00:00', N'2027-01-01 17:00:00', NULL, 2, N'2026-12-02 17:00:00', NULL, NULL),
  (3, N'BCH-261203-VIE-BCR-3', 1, N'READY', 2, 6, 6, N'2026-12-03 07:00:00', N'2026-12-04 07:00:00', N'Baked from the freezer for the morning rush', 4, N'2026-12-03 07:00:00', NULL, NULL),
  (4, N'BCH-261203-SAV-TAP-1', 3, N'READY', NULL, 15, 15, N'2026-12-03 08:00:00', N'2026-12-03 12:00:00', N'Morning cook', 2, N'2026-12-03 08:00:00', NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_inventory_batches OFF;
GO
/* lrnpassion_order_statuses: 7 rows */
SET IDENTITY_INSERT dbo.lrnpassion_order_statuses ON;
INSERT INTO dbo.lrnpassion_order_statuses (status_id, status_code, status_name, sequence_no, is_terminal, color_hex) VALUES
  (1, N'AWAITING_PAYMENT', N'Awaiting payment', 0, 0, N'#8B7780'),
  (2, N'PLACED', N'Order placed', 1, 0, N'#B07A12'),
  (3, N'PREPARING', N'Preparing', 2, 0, N'#5B6FB8'),
  (4, N'READY', N'Out for delivery / Ready for pickup', 3, 0, N'#2F6E80'),
  (5, N'COMPLETED', N'Complete', 4, 1, N'#2D7A55'),
  (6, N'RATED', N'Rated', 5, 1, N'#C8336B'),
  (7, N'CANCELLED', N'Cancelled', 9, 1, N'#AD2D47');
SET IDENTITY_INSERT dbo.lrnpassion_order_statuses OFF;
GO
/* lrnpassion_orders: 6 rows */
SET IDENTITY_INSERT dbo.lrnpassion_orders ON;
INSERT INTO dbo.lrnpassion_orders (order_id, order_number, customer_id, order_channel, order_type, status_id, customer_first_name, customer_last_name, contact_number, payment_status, subtotal, delivery_fee, total_amount, customer_notes, taken_by, placed_at, completed_at, cancelled_at, cancelled_by, cancel_reason, created_at, updated_at) VALUES
  (1, N'PSN-261203-0001', 3, N'ONLINE', N'PICKUP', 2, N'Andrea', N'Cruz', N'0917 555 0301', N'UNPAID', 110.00, 0.00, 110.00, NULL, NULL, N'2026-12-03 08:40:00', NULL, NULL, NULL, NULL, N'2026-12-03 08:40:00', NULL),
  (2, N'PSN-261203-0002', 3, N'ONLINE', N'DELIVERY', 2, N'Andrea', N'Cruz', N'0917 555 0301', N'PAID', 110.00, 0.00, 110.00, N'Please call when you''re at the lobby', NULL, N'2026-12-03 08:55:00', NULL, NULL, NULL, NULL, N'2026-12-03 08:55:00', NULL),
  (3, N'PSN-261203-0003', NULL, N'WALK_IN', N'DINE_IN', 2, N'Paul', N'Garcia', N'0917 555 0401', N'PAID', 120.00, 0.00, 120.00, NULL, 2, N'2026-12-03 09:05:00', NULL, NULL, NULL, NULL, N'2026-12-03 09:05:00', NULL),
  (4, N'PSN-261126-0004', 3, N'ONLINE', N'DELIVERY', 6, N'Andrea', N'Cruz', N'0917 555 0301', N'PAID', 170.00, 0.00, 170.00, NULL, NULL, N'2026-11-26 11:31:00', N'2026-11-26 12:10:00', NULL, NULL, NULL, N'2026-11-26 11:30:00', N'2026-11-26 14:30:00'),
  (5, N'PSN-261128-0005', 3, N'ONLINE', N'DELIVERY', 6, N'Andrea', N'Cruz', N'0917 555 0301', N'PAID', 310.00, 49.00, 359.00, NULL, NULL, N'2026-11-28 11:30:00', N'2026-11-28 12:10:00', NULL, NULL, NULL, N'2026-11-28 11:30:00', N'2026-11-28 14:30:00'),
  (6, N'PSN-261130-0006', 3, N'ONLINE', N'PICKUP', 6, N'Andrea', N'Cruz', N'0917 555 0301', N'PAID', 120.00, 0.00, 120.00, NULL, NULL, N'2026-11-30 11:30:00', N'2026-11-30 12:10:00', NULL, NULL, NULL, N'2026-11-30 11:30:00', N'2026-11-30 14:30:00');
SET IDENTITY_INSERT dbo.lrnpassion_orders OFF;
GO
/* lrnpassion_order_items: 7 rows */
SET IDENTITY_INSERT dbo.lrnpassion_order_items ON;
INSERT INTO dbo.lrnpassion_order_items (order_item_id, order_id, product_id, size_id, product_name, size_name, unit_price, quantity, line_total, from_frozen_qty, special_instructions) VALUES
  (1, 1, 1, NULL, N'Butter croissant', NULL, 55.00, 2, 110.00, 0, NULL),
  (2, 2, 2, 2, N'Americano', N'16 oz', 110.00, 1, 110.00, 0, NULL),
  (3, 3, 3, NULL, N'Beef tapa rice bowl', NULL, 120.00, 1, 120.00, 0, NULL),
  (4, 4, 2, 2, N'Americano', N'16 oz', 85.00, 2, 170.00, 0, NULL),
  (5, 5, 3, NULL, N'Beef tapa rice bowl', NULL, 120.00, 2, 240.00, 0, NULL),
  (6, 5, 2, 1, N'Americano', N'12 oz', 70.00, 1, 70.00, 0, NULL),
  (7, 6, 3, NULL, N'Beef tapa rice bowl', NULL, 120.00, 1, 120.00, 0, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_order_items OFF;
GO
/* lrnpassion_inventory_movements: 5 rows */
SET IDENTITY_INSERT dbo.lrnpassion_inventory_movements ON;
INSERT INTO dbo.lrnpassion_inventory_movements (movement_id, batch_id, movement_type, quantity_change, order_item_id, performed_by, remarks, moved_at) VALUES
  (1, 1, N'PRODUCED', 12, NULL, 2, NULL, N'2026-12-03 06:30:00'),
  (2, 2, N'PRODUCED', 30, NULL, 2, NULL, N'2026-12-02 17:00:00'),
  (3, 1, N'SOLD', -2, 1, 3, NULL, N'2026-12-03 08:40:00'),
  (4, 2, N'BAKED_OUT', -6, NULL, 4, N'Baked for the morning rush', N'2026-12-03 07:00:00'),
  (5, 3, N'BAKED_IN', 6, NULL, 4, NULL, N'2026-12-03 07:00:00');
SET IDENTITY_INSERT dbo.lrnpassion_inventory_movements OFF;
GO
/* lrnpassion_order_item_addons: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_order_item_addons ON;
INSERT INTO dbo.lrnpassion_order_item_addons (order_item_addon_id, order_item_id, addon_id, addon_name, addon_price) VALUES
  (1, 2, 1, N'Hot', 0.00),
  (2, 2, 2, N'Less sweet', 0.00),
  (3, 2, 3, N'Extra espresso shot', 25.00);
SET IDENTITY_INSERT dbo.lrnpassion_order_item_addons OFF;
GO
/* lrnpassion_ingredient_movements: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_ingredient_movements ON;
INSERT INTO dbo.lrnpassion_ingredient_movements (ingredient_movement_id, ingredient_id, movement_type, quantity_change, stock_after, order_item_id, performed_by, remarks, moved_at) VALUES
  (1, 1, N'RESTOCK', 1000.00, 1000.00, NULL, 1, N'Morning delivery', N'2026-12-03 07:30:00'),
  (2, 2, N'RESTOCK', 60.00, 60.00, NULL, 1, N'Morning delivery', N'2026-12-03 07:30:00'),
  (3, 3, N'RESTOCK', 8.00, 8.00, NULL, 1, N'Morning delivery', N'2026-12-03 07:30:00');
SET IDENTITY_INSERT dbo.lrnpassion_ingredient_movements OFF;
GO
/* lrnpassion_order_status_history: 19 rows */
SET IDENTITY_INSERT dbo.lrnpassion_order_status_history ON;
INSERT INTO dbo.lrnpassion_order_status_history (history_id, order_id, status_id, changed_by, remarks, changed_at) VALUES
  (1, 1, 2, 3, NULL, N'2026-12-03 08:40:00'),
  (2, 2, 2, 3, NULL, N'2026-12-03 08:55:00'),
  (3, 3, 2, 2, NULL, N'2026-12-03 09:05:00'),
  (4, 4, 1, 3, NULL, N'2026-11-26 11:30:00'),
  (5, 4, 2, NULL, NULL, N'2026-11-26 11:31:00'),
  (6, 4, 3, 2, NULL, N'2026-11-26 11:36:00'),
  (7, 4, 4, 2, N'Out for delivery', N'2026-11-26 11:55:00'),
  (8, 4, 5, 2, N'Delivered', N'2026-11-26 12:10:00'),
  (9, 4, 6, 3, N'5 stars', N'2026-11-26 14:30:00'),
  (10, 5, 2, 3, NULL, N'2026-11-28 11:30:00'),
  (11, 5, 3, 2, NULL, N'2026-11-28 11:36:00'),
  (12, 5, 4, 2, N'Out for delivery', N'2026-11-28 11:55:00'),
  (13, 5, 5, 2, N'Delivered', N'2026-11-28 12:10:00'),
  (14, 5, 6, 3, N'4 stars', N'2026-11-28 14:30:00'),
  (15, 6, 2, 3, NULL, N'2026-11-30 11:30:00'),
  (16, 6, 3, 2, NULL, N'2026-11-30 11:36:00'),
  (17, 6, 4, 2, NULL, N'2026-11-30 11:55:00'),
  (18, 6, 5, 2, N'Picked up', N'2026-11-30 12:10:00'),
  (19, 6, 6, 3, N'5 stars', N'2026-11-30 14:30:00');
SET IDENTITY_INSERT dbo.lrnpassion_order_status_history OFF;
GO
/* lrnpassion_payments: 6 rows */
SET IDENTITY_INSERT dbo.lrnpassion_payments ON;
INSERT INTO dbo.lrnpassion_payments (payment_id, order_id, payment_method, payment_channel, amount, amount_tendered, change_given, payment_status, paymongo_checkout_session_id, paymongo_payment_id, checkout_url, received_by, paid_at, failure_reason, created_at, updated_at) VALUES
  (1, 1, N'CASH', NULL, 110.00, NULL, NULL, N'PENDING', NULL, NULL, NULL, NULL, NULL, NULL, N'2026-12-03 08:40:00', NULL),
  (2, 2, N'PAYMONGO', N'gcash', 110.00, NULL, NULL, N'PAID', N'cs_SmallDemo00000000000002', N'pay_SmallDemo0000000000002', NULL, NULL, N'2026-12-03 08:55:00', NULL, N'2026-12-03 08:55:00', NULL),
  (3, 3, N'CASH', NULL, 120.00, 200.00, 80.00, N'PAID', NULL, NULL, NULL, 2, N'2026-12-03 09:05:00', NULL, N'2026-12-03 09:05:00', NULL),
  (4, 4, N'PAYMONGO', N'gcash', 170.00, NULL, NULL, N'PAID', N'cs_SmallDemo000000000000004', N'pay_SmallDemo00000000000004', NULL, NULL, N'2026-11-26 11:31:00', NULL, N'2026-11-26 11:30:00', N'2026-11-26 11:31:00'),
  (5, 5, N'CASH', NULL, 359.00, NULL, NULL, N'PAID', NULL, NULL, NULL, 2, N'2026-11-28 12:10:00', NULL, N'2026-11-28 11:30:00', N'2026-11-28 12:10:00'),
  (6, 6, N'CASH', NULL, 120.00, NULL, NULL, N'PAID', NULL, NULL, NULL, 2, N'2026-11-30 12:10:00', NULL, N'2026-11-30 11:30:00', N'2026-11-30 12:10:00');
SET IDENTITY_INSERT dbo.lrnpassion_payments OFF;
GO
/* lrnpassion_paymongo_webhook_events: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_paymongo_webhook_events ON;
INSERT INTO dbo.lrnpassion_paymongo_webhook_events (webhook_event_id, paymongo_event_id, event_type, payment_id, payload, signature_valid, processing_status, received_at, processed_at) VALUES
  (1, N'evt_SmallDemo0000000000002', N'checkout_session.payment.paid', 2, N'{}', 1, N'PROCESSED', N'2026-12-03 08:55:00', N'2026-12-03 08:55:00'),
  (2, N'evt_SmallDemo0000000000002b', N'checkout_session.payment.paid', 2, N'{}', 1, N'IGNORED', N'2026-12-03 08:57:00', N'2026-12-03 08:57:00'),
  (3, N'evt_SmallDemo000000000000004', N'checkout_session.payment.paid', 4, N'{}', 1, N'PROCESSED', N'2026-11-26 11:31:00', N'2026-11-26 11:31:00');
SET IDENTITY_INSERT dbo.lrnpassion_paymongo_webhook_events OFF;
GO
/* lrnpassion_order_ratings: 3 rows */
INSERT INTO dbo.lrnpassion_order_ratings (order_id, rating, comment, show_on_home, rated_at) VALUES
  (4, 5, N'Still hot when it reached the lobby. Thank you!', 1, N'2026-11-26 14:30:00'),
  (5, 4, N'Tasty tapa. The runner called before arriving.', 1, N'2026-11-28 14:30:00'),
  (6, 5, NULL, 0, N'2026-11-30 14:30:00');
GO
/* lrnpassion_order_messages: 4 rows */
SET IDENTITY_INSERT dbo.lrnpassion_order_messages ON;
INSERT INTO dbo.lrnpassion_order_messages (message_id, order_id, sender_id, sender_side, body, sent_at) VALUES
  (1, 2, 3, N'CUSTOMER', N'Hi! Can you bring it to the Finance pantry?', N'2026-12-03 08:56:00'),
  (2, 2, 2, N'STAFF', N'Sure, we''ll bring it there.', N'2026-12-03 08:58:00'),
  (3, 2, 3, N'CUSTOMER', N'Thank you!', N'2026-12-03 08:59:00'),
  (4, 5, 4, N'STAFF', N'Hi! I''m on the way, about 10 minutes.', N'2026-11-28 11:58:00');
SET IDENTITY_INSERT dbo.lrnpassion_order_messages OFF;
GO
/* lrnpassion_order_message_reads: 4 rows */
INSERT INTO dbo.lrnpassion_order_message_reads (order_id, user_id, last_read_message_id, read_at) VALUES
  (2, 3, 3, N'2026-12-03 09:00:00'),
  (2, 2, 2, N'2026-12-03 08:58:00'),
  (5, 3, 4, N'2026-11-28 11:59:00'),
  (5, 4, 4, N'2026-11-28 11:58:00');
GO
/* lrnpassion_lrn_buildings: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_lrn_buildings ON;
INSERT INTO dbo.lrnpassion_lrn_buildings (building_id, building_code, building_name, description, map_x, map_y, map_w, map_h, map_points, sort_order, archived_at) VALUES
  (1, N'LRN1', N'LRN 1', N'Production, pastry, QA, the Passion café and the foundation rooms', 33.80, 62.40, 38.27, 21.60, N'33.8,62.4 72.07,62.4 72.07,84 45.47,84 45.47,76.3 33.8,76.3', 1, NULL),
  (2, N'LRN2', N'LRN 2', N'Offices: HR, finance, IT, sales, the clinic and the executive floor', 43.60, 5.50, 20.27, 50.00, N'43.6,5.5 63.87,5.5 63.87,55.5 43.6,55.5', 2, NULL),
  (3, N'OLD', N'Old annex (archived placeholder)', N'Not a real building. Archived, so it never shows on the map.', 43.60, 5.50, 20.27, 50.00, N'43.6,5.5 63.87,5.5 63.87,55.5 43.6,55.5', 3, N'2026-11-03 09:00:00');
SET IDENTITY_INSERT dbo.lrnpassion_lrn_buildings OFF;
GO
/* lrnpassion_lrn_rooms: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_lrn_rooms ON;
INSERT INTO dbo.lrnpassion_lrn_rooms (room_id, building_id, room_code, room_name, floor_label, pin_x, pin_y, sort_order, archived_at) VALUES
  (1, 1, N'G-07', N'Passion café counter', N'Ground', 76.20, 49.90, 1, NULL),
  (2, 1, N'G-01', N'Lobby & guard desk', N'Ground', 68.60, 19.50, 2, NULL),
  (3, 2, N'2F-01', N'Finance', N'2nd floor', 44.90, 64.00, 3, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_lrn_rooms OFF;
GO
/* lrnpassion_order_deliveries: 3 rows */
INSERT INTO dbo.lrnpassion_order_deliveries (order_id, delivery_area, address_text, city, latitude, longitude, room_id, department, landmark, runner_id, dispatched_at, delivered_at) VALUES
  (2, N'LRN', N'LRN 2, Finance (2nd floor)', NULL, NULL, NULL, 3, N'Finance', NULL, NULL, NULL, NULL),
  (4, N'LRN', N'LRN 1, Lobby & guard desk (Ground)', NULL, NULL, NULL, 2, N'Reception', N'Leave it with the guard', 2, N'2026-11-26 11:55:00', N'2026-11-26 12:10:00'),
  (5, N'MAP', N'151 Rizal St., Brgy. Saguin, Santa Ana, Pampanga', N'Santa Ana', 15.09, 120.77, NULL, NULL, N'Infront of the green gate', 4, N'2026-11-28 11:55:00', N'2026-11-28 12:10:00');
GO
/* lrnpassion_site_sections: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_site_sections ON;
INSERT INTO dbo.lrnpassion_site_sections (section_id, section_type, template_code, heading, subheading, body, image_path, settings_json, display_order, is_visible, updated_by, created_at, updated_at, archived_at, deleted_at) VALUES
  (1, N'CAROUSEL', N'full-bleed', NULL, NULL, NULL, NULL, N'{"autoplay": true, "show_dots": true}', 1, 1, 1, N'2026-10-01 09:01:00', NULL, NULL, NULL),
  (2, N'FEATURED', N'grid-4', N'Featured this week', N'Picked by the scholars from today''s bake', NULL, NULL, N'{"count": 4}', 2, 1, 1, N'2026-10-01 09:02:00', N'2026-11-20 15:30:00', NULL, NULL),
  (3, N'VISIT', N'hours-map', N'Visit Passion', N'Inside the La Rose Noire compound, Pampanga', NULL, NULL, NULL, 3, 1, 1, N'2026-10-01 09:07:00', NULL, NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_site_sections OFF;
GO
/* lrnpassion_carousel_slides: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_carousel_slides ON;
INSERT INTO dbo.lrnpassion_carousel_slides (slide_id, slide_type, heading, body, media_path, video_url, product_id, animation, text_position, overlay, duration_seconds, display_order, is_visible, created_at, updated_at, archived_at, deleted_at) VALUES
  (1, N'VIDEO', N'Baked by scholars, every morning', N'Croissants, éclairs and espresso from the La Rose Noire Foundation''s training café.', N'assets/media/passion-reel.mp4', NULL, NULL, N'FADE', N'LEFT', N'DARK', 7, 1, 1, N'2026-11-02 09:01:00', NULL, NULL, NULL),
  (2, N'PRODUCT', N'New: Le Dôme mango & passion fruit', N'A mango and passion fruit mousse dome on a crisp base. Only 3 left today.', NULL, NULL, 1, N'ZOOM', N'LEFT', N'LIGHT', 6, 2, 1, N'2026-11-02 09:02:00', NULL, NULL, NULL),
  (3, N'IMAGE', N'Inside La Rose Noire, Pampanga', N'Order from your desk and a runner brings it to your building and room.', N'assets/images/passion-facility.jpg', NULL, NULL, N'KEN_BURNS', N'CENTER', N'DARK', 6, 3, 1, N'2026-11-02 09:03:00', NULL, NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_carousel_slides OFF;
GO
/* lrnpassion_carousel_slide_buttons: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_carousel_slide_buttons ON;
INSERT INTO dbo.lrnpassion_carousel_slide_buttons (button_id, slide_id, label, link_url, button_style, sort_order, archived_at) VALUES
  (1, 1, N'Order online', N'pages/customer/order.php', N'PRIMARY', 1, NULL),
  (2, 1, N'See the menu', N'#menu', N'LIGHT', 2, NULL),
  (3, 2, N'Order it now', N'pages/customer/order.php#p13', N'PRIMARY', 1, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_carousel_slide_buttons OFF;
GO
/* lrnpassion_featured_items: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_featured_items ON;
INSERT INTO dbo.lrnpassion_featured_items (featured_id, product_id, custom_image_path, tagline, display_order, created_at, archived_at) VALUES
  (1, 1, N'uploads/feature-butter-croissant.webp', N'Baked every morning', 1, N'2026-11-26 08:30:00', NULL),
  (2, 2, NULL, N'Made to order', 2, N'2026-11-26 08:30:00', NULL),
  (3, 3, NULL, N'Made to order', 3, N'2026-11-26 08:30:00', NULL);
SET IDENTITY_INSERT dbo.lrnpassion_featured_items OFF;
GO
/* lrnpassion_site_events: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_site_events ON;
INSERT INTO dbo.lrnpassion_site_events (event_id, title, description, image_path, starts_at, ends_at, venue, button_label, button_link, is_visible, created_at, updated_at, archived_at, deleted_at) VALUES
  (1, N'Christmas pre-orders: bûche de Noël', N'Reserve a chocolate log, a viennoiserie box or a macaron tower for the holidays. Pick up from 20 to 24 December.', N'assets/images/products/Raspbery.webp', N'2026-12-01 07:00:00', N'2026-12-20 19:00:00', N'Passion café counter', N'Pre-order', N'pages/customer/order.php', 1, N'2026-11-18 10:01:00', NULL, NULL, NULL),
  (2, N'Latte art workshop with the barista scholars', N'Two hours at the bar: milk texture, hearts and rosettas. Coffee and a croissant included.', N'uploads/event-latte-art.jpg', N'2026-12-06 14:00:00', N'2026-12-06 16:00:00', N'Passion Building, classroom', NULL, NULL, 1, N'2026-11-18 10:02:00', NULL, NULL, NULL),
  (3, N'Batch 2026-B graduation bake sale', N'The graduating scholars bake their final menu. Every peso goes to the next batch''s training.', N'assets/images/products/Passion-Croissants.webp', N'2027-01-29 09:00:00', N'2027-01-29 17:00:00', N'Passion Building lobby', NULL, NULL, 1, N'2026-11-18 10:03:00', NULL, NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_site_events OFF;
GO
/* lrnpassion_gallery_photos: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_gallery_photos ON;
INSERT INTO dbo.lrnpassion_gallery_photos (photo_id, image_path, caption, display_order, created_at, archived_at, deleted_at) VALUES
  (1, N'assets/images/passion-facility.jpg', N'The La Rose Noire compound', 1, N'2026-10-01 09:00:00', NULL, NULL),
  (2, N'assets/images/products/Passion-Croissants.webp', N'Morning croissants', 2, N'2026-10-01 09:00:00', NULL, NULL),
  (3, N'assets/images/products/Le-Dome-Mango-and-Passion-Fruit.webp', N'Le Dôme', 3, N'2026-10-01 09:00:00', NULL, NULL);
SET IDENTITY_INSERT dbo.lrnpassion_gallery_photos OFF;
GO
/* lrnpassion_notifications: 6 rows */
SET IDENTITY_INSERT dbo.lrnpassion_notifications ON;
INSERT INTO dbo.lrnpassion_notifications (notification_id, user_id, order_id, title, message, is_read, created_at) VALUES
  (1, 3, 1, N'Order placed', N'We got PSN-261203-0001. The scholars will start on it soon.', 0, N'2026-12-03 08:40:00'),
  (2, 3, 2, N'Order placed', N'We got PSN-261203-0002. The scholars will start on it soon.', 0, N'2026-12-03 08:55:00'),
  (3, 2, 3, N'New walk-in order', N'We got PSN-261203-0003. The scholars will start on it soon.', 0, N'2026-12-03 09:05:00'),
  (4, 3, 4, N'Delivered', N'Your order was handed over. Enjoy!', 1, N'2026-11-26 12:10:00'),
  (5, 3, 5, N'Delivered', N'Your order was handed over. Enjoy!', 1, N'2026-11-28 12:10:00'),
  (6, 3, 6, N'Ready for pick-up', N'Show your order ID at the counter.', 1, N'2026-11-30 11:55:00');
SET IDENTITY_INSERT dbo.lrnpassion_notifications OFF;
GO
/* lrnpassion_audit_logs: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_audit_logs ON;
INSERT INTO dbo.lrnpassion_audit_logs (audit_id, user_id, action, module, table_name, record_id, description, old_values, new_values, ip_address, user_agent, created_at) VALUES
  (1, 1, N'CREATE', N'Users', N'users', N'2', N'Created the Staff account of Angelo Bautista', NULL, NULL, N'10.2.0.50', N'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131', N'2026-11-04 09:00:00'),
  (2, 1, N'UPDATE', N'Settings', N'system_settings', N'cafe_hours', N'Changed the opening hours', NULL, NULL, N'10.2.0.50', N'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131', N'2026-11-05 09:00:00'),
  (3, 2, N'CREATE', N'Inventory', N'inventory_batches', N'1', N'Logged 12 ready Butter croissant', NULL, NULL, N'10.2.0.50', N'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131', N'2026-11-06 09:00:00');
SET IDENTITY_INSERT dbo.lrnpassion_audit_logs OFF;
GO
/* lrnpassion_system_settings: 18 rows */
INSERT INTO dbo.lrnpassion_system_settings (setting_key, setting_value, description, updated_by, updated_at) VALUES
  (N'cafe_name', N'La Rose Noire Passion', N'Name shown in the header and footer', 1, N'2026-10-01 09:00:00'),
  (N'cafe_tagline', N'The training café of the La Rose Noire Foundation', N'Line under the name in the footer', 1, N'2026-10-01 09:00:00'),
  (N'cafe_address', N'LRN 1, La Rose Noire compound, Pampanga', N'Address shown in the footer and Visit section', 1, N'2026-10-01 09:00:00'),
  (N'cafe_building', N'LRN1', N'Building code of the café, highlighted on the Visit map', 1, N'2026-10-01 09:00:00'),
  (N'cafe_phone', N'0917 555 0100', N'Phone for orders and questions', 1, N'2026-10-01 09:00:00'),
  (N'cafe_email', N'passion@lrn-passion.test', N'E-mail shown in the footer', 1, N'2026-10-01 09:00:00'),
  (N'cafe_hours', N'Mon–Sun|07:00|19:00', N'Opening days and hours (days|open|close)', 1, N'2026-10-01 09:00:00'),
  (N'cafe_lat', N'15.0286', N'Café location latitude (Visit section, delivery map center)', 1, N'2026-10-01 09:00:00'),
  (N'cafe_lng', N'120.6898', N'Café location longitude', 1, N'2026-10-01 09:00:00'),
  (N'social_facebook', N'https://www.facebook.com/', N'Facebook page link', 1, N'2026-10-01 09:00:00'),
  (N'social_instagram', N'https://www.instagram.com/', N'Instagram link', 1, N'2026-10-01 09:00:00'),
  (N'delivery_fee_outside', N'49', N'Delivery fee for addresses in Pampanga outside La Rose Noire (₱)', 1, N'2026-11-20 15:00:00'),
  (N'delivery_fee_lrn', N'0', N'Delivery fee inside the La Rose Noire compound (₱)', 1, N'2026-11-20 15:00:00'),
  (N'delivery_min_outside', N'250', N'Minimum order for deliveries outside La Rose Noire (₱)', 1, N'2026-11-20 15:00:00'),
  (N'delivery_outside_enabled', N'1', N'1 = customers can pin an address anywhere in Pampanga', 1, N'2026-11-20 15:00:00'),
  (N'delivery_lrn_enabled', N'1', N'1 = customers can choose a room inside La Rose Noire', 1, N'2026-11-20 15:00:00'),
  (N'online_payment_enabled', N'1', N'1 = PayMongo online payment is offered', 1, N'2026-10-01 09:00:00'),
  (N'order_prefix', N'PSN', N'Prefix of order numbers', 1, N'2026-10-01 09:00:00');
GO
/* lrnpassion_cafe_special_days: 3 rows */
SET IDENTITY_INSERT dbo.lrnpassion_cafe_special_days ON;
INSERT INTO dbo.lrnpassion_cafe_special_days (special_day_id, special_date, day_type, open_time, close_time, reason, note, created_by, created_at, archived_at) VALUES
  (1, N'2026-12-12', N'HALF_DAY', N'07:00:00', N'12:00:00', N'PRIVATE_EVENT', N'Birthday booking in the afternoon', 1, N'2026-11-20 09:00:00', NULL),
  (2, N'2026-12-25', N'CLOSED', NULL, NULL, N'HOLIDAY', N'Christmas Day', 1, N'2026-11-20 09:05:00', NULL),
  (3, N'2027-01-01', N'CLOSED', NULL, NULL, N'HOLIDAY', N'New Year''s Day', 1, N'2026-11-23 09:10:00', NULL);
SET IDENTITY_INSERT dbo.lrnpassion_cafe_special_days OFF;
GO
