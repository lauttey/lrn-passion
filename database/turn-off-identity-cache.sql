/* ==========================================================================
   La Rose Noire Passion — stop ID jumps after a server restart

   Why: SQL Server hands out IDENTITY numbers in blocks it keeps in memory (the
   identity cache). When the server restarts or stops unexpectedly, the unused
   numbers of the block are lost, so the next row jumps ahead (e.g. 7 -> 1001),
   which looks like data is missing. Turning the cache off makes SQL Server write
   each new number down as it goes, so a restart no longer causes a jump.

   Notes
   - This is a database-wide setting: it applies to every table in LRNPH_OJT,
     including other projects' tables. It is harmless for them (IDs are only
     handed out a little more slowly, which does not matter at this size).
   - It needs ALTER permission on the database. If you get "permission denied",
     ask the database administrator to run this one line for you.
   - Gaps can still happen for another reason: a row that was being added but was
     cancelled (a failed save) still uses up its number. That is normal for every
     database and is not lost data.
   - Run once. Safe to run again. Needs SQL Server 2017 or later.
   ========================================================================== */
USE LRNPH_OJT;
GO
ALTER DATABASE SCOPED CONFIGURATION SET IDENTITY_CACHE = OFF;
GO
SELECT name, value AS identity_cache_on
FROM sys.database_scoped_configurations
WHERE name = 'IDENTITY_CACHE';   -- shows 0 when it worked
GO
