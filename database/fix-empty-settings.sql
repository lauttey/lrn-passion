/*
 * Lets an optional setting be left empty (Settings page).
 *
 * Saving Settings failed with "Cannot insert the value NULL into column 'setting_value'": the app stores an
 * emptied field (the old Facebook / Instagram fields, an optional e-mail…) as NULL, but the column did not
 * allow NULL. This makes the column optional. Safe to run more than once; keeps all data.
 */
USE LRNPH_OJT;
GO

IF EXISTS (SELECT 1 FROM sys.columns
           WHERE object_id = OBJECT_ID('dbo.lrnpassion_system_settings') AND name = 'setting_value' AND is_nullable = 0)
BEGIN
    ALTER TABLE dbo.lrnpassion_system_settings ALTER COLUMN setting_value NVARCHAR(1000) NULL;
    PRINT 'lrnpassion_system_settings.setting_value now allows empty values.';
END
ELSE
    PRINT 'Nothing to do: setting_value already allows empty values.';
GO
