/* ==========================================================================
   La Rose Noire Passion — opening calendar
   Run once in SSMS on LRNPH_OJT if your tables were created before the
   opening calendar in Settings. It only adds lrnpassion_cafe_special_days
   (dates closed on a usual open day, or open on a usual day off).
   The usual opening days are kept in Settings (system_settings key
   cafe_open_days), written the first time you save Settings.
   Nothing else changes. Safe to run twice.
   ========================================================================== */
USE LRNPH_OJT;
GO
IF OBJECT_ID('dbo.lrnpassion_cafe_special_days', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.lrnpassion_cafe_special_days (
        special_date DATE NOT NULL,
        is_open BIT NOT NULL CONSTRAINT DF_lrnpassion_cafe_special_days_is_open DEFAULT (0),
        note NVARCHAR(100) NULL,
        updated_by INT NULL,
        updated_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_cafe_special_days_updated_at DEFAULT (SYSDATETIME()),
        archived_at DATETIME2(0) NULL,
        CONSTRAINT PK_lrnpassion_cafe_special_days PRIMARY KEY (special_date),
        CONSTRAINT FK_lrnpassion_cafe_special_days_updated_by FOREIGN KEY (updated_by) REFERENCES dbo.lrnpassion_users (user_id)
    );
    CREATE INDEX IX_lrnpassion_cafe_special_days_updated_by ON dbo.lrnpassion_cafe_special_days (updated_by);
END;
GO
PRINT 'The opening calendar is ready.';
GO
