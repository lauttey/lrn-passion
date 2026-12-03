/* ==========================================================================
   La Rose Noire Passion — Manage stations (run once in SSMS on LRNPH_OJT)

   What it does (safe to run more than once; keeps all data):
   1. Adds deleted_at to lrnpassion_stations, so admins can both archive a station
      (hidden, restorable from Manage -> Archive) and delete it (hidden for good,
      kept as a record), like menu items and accounts.
   2. Stations archived before this update become deleted, so nothing you removed
      earlier suddenly shows up in Archive.
   3. A station's name stays taken while it is archived (so it can be restored), and
      is freed when it is deleted: the unique index now uses deleted_at.

   Needed only on a database made before Manage -> Stations existed.
   ========================================================================== */
USE LRNPH_OJT;
GO
SET NOCOUNT ON;
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
GO

IF COL_LENGTH('dbo.lrnpassion_stations', 'deleted_at') IS NULL
BEGIN
    EXEC('ALTER TABLE dbo.lrnpassion_stations ADD deleted_at DATETIME2(0) NULL;');
    EXEC('UPDATE dbo.lrnpassion_stations SET deleted_at = archived_at, archived_at = NULL WHERE archived_at IS NOT NULL;');
    PRINT 'lrnpassion_stations: added deleted_at; earlier removals moved to it.';
END
GO
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_lrnpassion_stations_station_name' AND object_id = OBJECT_ID('dbo.lrnpassion_stations'))
    DROP INDEX UX_lrnpassion_stations_station_name ON dbo.lrnpassion_stations;
GO
CREATE UNIQUE INDEX UX_lrnpassion_stations_station_name ON dbo.lrnpassion_stations (station_name) WHERE deleted_at IS NULL;
GO
PRINT 'Done: stations can now be archived and deleted on Manage -> Stations.';
GO
