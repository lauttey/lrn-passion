/* ==========================================================================
   La Rose Noire Passion — Automatic days on Schedule & grades
   Run once in SSMS on LRNPH_OJT if your tables were created before this
   feature. It only adds:
     - lrnpassion_duty_assignments.is_automatic (1 = filled in by Automatic)
     - lrnpassion_schedule_days (which days are set to Automatic)
   Nothing else changes. Safe to run twice.
   ========================================================================== */
USE LRNPH_OJT;
GO
IF COL_LENGTH('dbo.lrnpassion_duty_assignments', 'is_automatic') IS NULL
    ALTER TABLE dbo.lrnpassion_duty_assignments
        ADD is_automatic BIT NOT NULL CONSTRAINT DF_lrnpassion_duty_assignments_is_automatic DEFAULT (0);
GO
IF OBJECT_ID('dbo.lrnpassion_schedule_days', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.lrnpassion_schedule_days (
        duty_date DATE NOT NULL,
        is_automatic BIT NOT NULL CONSTRAINT DF_lrnpassion_schedule_days_is_automatic DEFAULT (1),
        updated_by INT NULL,
        updated_at DATETIME2(0) NOT NULL CONSTRAINT DF_lrnpassion_schedule_days_updated_at DEFAULT (SYSDATETIME()),
        CONSTRAINT PK_lrnpassion_schedule_days PRIMARY KEY (duty_date),
        CONSTRAINT FK_lrnpassion_schedule_days_updated_by FOREIGN KEY (updated_by) REFERENCES dbo.lrnpassion_users (user_id)
    );
    CREATE INDEX IX_lrnpassion_schedule_days_updated_by ON dbo.lrnpassion_schedule_days (updated_by);
END;
GO
PRINT 'Automatic days are ready.';
GO
