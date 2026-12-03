/* ==========================================================================
   La Rose Noire Passion — split Admin into Supervisor and Admin (run once in SSMS on LRNPH_OJT)

   What it does (safe to run more than once; keeps all data):
   1. Lets lrnpassion_roles hold the new SUPERVISOR code (the check constraint lists the allowed codes).
   2. Adds the Supervisor role: runs the café day to day (Today, Analytics, Order history, Inventory,
      Schedule & grades, Manage Home Page, Manage Menu, Archive of menu and home page items).
   3. Rewords the Admin role, which now sets Passion up (Manage stations, Manage Users, Settings, Activity log,
      Archive of stations and accounts).

   Accounts that are Admin today stay Admin only. Give Supervisor to whoever runs the café day to day:
   sign in as an Admin, open Manage Users, edit the account and tick Supervisor. Or, in SSMS, uncomment and
   run the block at the end with their e-mail.
   ========================================================================== */
USE LRNPH_OJT;
GO
SET NOCOUNT ON;
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
GO

IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_lrnpassion_roles_role_code' AND parent_object_id = OBJECT_ID('dbo.lrnpassion_roles'))
    ALTER TABLE dbo.lrnpassion_roles DROP CONSTRAINT CK_lrnpassion_roles_role_code;
GO
ALTER TABLE dbo.lrnpassion_roles ADD CONSTRAINT CK_lrnpassion_roles_role_code CHECK (role_code IN ('CUSTOMER', 'STAFF', 'ADMIN', 'SUPERVISOR'));
GO

IF NOT EXISTS (SELECT 1 FROM dbo.lrnpassion_roles WHERE role_code = 'SUPERVISOR')
BEGIN
    INSERT INTO dbo.lrnpassion_roles (role_code, role_name, description, created_at)
    VALUES (N'SUPERVISOR', N'Supervisor', N'Runs the café day to day: today, analytics, order history, inventory, schedule and grades, home page, menu and the archive.', SYSDATETIME());
    PRINT 'Added the Supervisor role.';
END
GO
UPDATE dbo.lrnpassion_roles
SET description = N'Sets Passion up: stations, user accounts, settings and the activity log.'
WHERE role_code = 'ADMIN';
GO

/* Optional: give one account the Supervisor role (replace the e-mail, then uncomment and run).
DECLARE @email NVARCHAR(150) = N'someone@passion.test';
DECLARE @user INT = (SELECT user_id FROM dbo.lrnpassion_users WHERE email = @email AND deleted_at IS NULL);
DECLARE @role INT = (SELECT role_id FROM dbo.lrnpassion_roles WHERE role_code = 'SUPERVISOR');
IF @user IS NOT NULL AND NOT EXISTS (SELECT 1 FROM dbo.lrnpassion_user_roles WHERE user_id = @user AND role_id = @role AND archived_at IS NULL)
    INSERT INTO dbo.lrnpassion_user_roles (user_id, role_id, assigned_by, assigned_at) VALUES (@user, @role, NULL, SYSDATETIME());
*/
PRINT 'Done: Admin is now split into Supervisor and Admin.';
GO
