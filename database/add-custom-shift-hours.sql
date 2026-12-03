/* ==========================================================================
   La Rose Noire Passion: custom hours and whole-day duties on the schedule
   Schedule & grades can now give someone a day with:
     - a regular shift (as before),
     - Whole day: the café's opening to closing time on that date (a half day or special hours count), or
     - Custom: any start and end time.
   Adds to lrnpassion_duty_assignments:
     start_time, end_time  the hours when no shift is picked
     is_whole_day          1 = follows the café's hours on that date
   and lets a work day have either a shift or its own hours.
   Keeps all data. Run once in SSMS. Safe to run again.
   ========================================================================== */
USE LRNPH_OJT;
GO
IF COL_LENGTH('dbo.lrnpassion_duty_assignments', 'start_time') IS NULL
    ALTER TABLE dbo.lrnpassion_duty_assignments ADD start_time TIME(0) NULL;
IF COL_LENGTH('dbo.lrnpassion_duty_assignments', 'end_time') IS NULL
    ALTER TABLE dbo.lrnpassion_duty_assignments ADD end_time TIME(0) NULL;
IF COL_LENGTH('dbo.lrnpassion_duty_assignments', 'is_whole_day') IS NULL
    ALTER TABLE dbo.lrnpassion_duty_assignments ADD is_whole_day BIT NOT NULL
        CONSTRAINT DF_lrnpassion_duty_assignments_is_whole_day DEFAULT (0);
GO
IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_lrnpassion_duty_assignments_shift')
    ALTER TABLE dbo.lrnpassion_duty_assignments DROP CONSTRAINT CK_lrnpassion_duty_assignments_shift;
ALTER TABLE dbo.lrnpassion_duty_assignments ADD CONSTRAINT CK_lrnpassion_duty_assignments_shift
    CHECK (duty_type = 'LEAVE' OR shift_id IS NOT NULL OR (start_time IS NOT NULL AND end_time IS NOT NULL AND end_time > start_time));
GO
SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_NAME = 'lrnpassion_duty_assignments' AND COLUMN_NAME IN ('start_time', 'end_time', 'is_whole_day');
GO
