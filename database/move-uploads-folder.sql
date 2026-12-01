/* ==========================================================================
   La Rose Noire Passion — uploads are files in the uploads folder
   Run once in SSMS on LRNPH_OJT after updating the code. It:
     1. changes saved paths from assets/uploads/... to uploads/... (the folder moved)
     2. if you created lrnpassion_media_files (the short-lived "files in the
        database" version), points records back to uploads/<file name> and
        removes that table, unless it holds files that are not in uploads/
   Safe to run more than once.
   ========================================================================== */
USE LRNPH_OJT;
GO
SET NOCOUNT ON;

UPDATE dbo.lrnpassion_products SET image_path = STUFF(image_path, 1, 15, N'uploads/') WHERE image_path LIKE N'assets/uploads/%';
UPDATE dbo.lrnpassion_site_sections SET image_path = STUFF(image_path, 1, 15, N'uploads/') WHERE image_path LIKE N'assets/uploads/%';
UPDATE dbo.lrnpassion_carousel_slides SET media_path = STUFF(media_path, 1, 15, N'uploads/') WHERE media_path LIKE N'assets/uploads/%';
UPDATE dbo.lrnpassion_featured_items SET custom_image_path = STUFF(custom_image_path, 1, 15, N'uploads/') WHERE custom_image_path LIKE N'assets/uploads/%';
UPDATE dbo.lrnpassion_site_events SET image_path = STUFF(image_path, 1, 15, N'uploads/') WHERE image_path LIKE N'assets/uploads/%';
UPDATE dbo.lrnpassion_gallery_photos SET image_path = STUFF(image_path, 1, 15, N'uploads/') WHERE image_path LIKE N'assets/uploads/%';
GO

IF OBJECT_ID('dbo.lrnpassion_media_files', 'U') IS NOT NULL
BEGIN
    EXEC(N'UPDATE x SET image_path = N''uploads/'' + m.file_name FROM dbo.lrnpassion_products x JOIN dbo.lrnpassion_media_files m ON x.image_path = N''media.php?id='' + CAST(m.media_id AS NVARCHAR(12))');
    EXEC(N'UPDATE x SET image_path = N''uploads/'' + m.file_name FROM dbo.lrnpassion_site_sections x JOIN dbo.lrnpassion_media_files m ON x.image_path = N''media.php?id='' + CAST(m.media_id AS NVARCHAR(12))');
    EXEC(N'UPDATE x SET media_path = N''uploads/'' + m.file_name FROM dbo.lrnpassion_carousel_slides x JOIN dbo.lrnpassion_media_files m ON x.media_path = N''media.php?id='' + CAST(m.media_id AS NVARCHAR(12))');
    EXEC(N'UPDATE x SET custom_image_path = N''uploads/'' + m.file_name FROM dbo.lrnpassion_featured_items x JOIN dbo.lrnpassion_media_files m ON x.custom_image_path = N''media.php?id='' + CAST(m.media_id AS NVARCHAR(12))');
    EXEC(N'UPDATE x SET image_path = N''uploads/'' + m.file_name FROM dbo.lrnpassion_site_events x JOIN dbo.lrnpassion_media_files m ON x.image_path = N''media.php?id='' + CAST(m.media_id AS NVARCHAR(12))');
    EXEC(N'UPDATE x SET image_path = N''uploads/'' + m.file_name FROM dbo.lrnpassion_gallery_photos x JOIN dbo.lrnpassion_media_files m ON x.image_path = N''media.php?id='' + CAST(m.media_id AS NVARCHAR(12))');
    IF EXISTS (SELECT 1 FROM dbo.lrnpassion_media_files WHERE file_name NOT IN (N'feature-butter-croissant.webp', N'event-latte-art.jpg'))
        PRINT 'lrnpassion_media_files was kept: it holds photos uploaded while files were stored in the database. Upload them again, then drop the table.';
    ELSE
    BEGIN
        DROP TABLE dbo.lrnpassion_media_files;
        PRINT 'Removed lrnpassion_media_files.';
    END
END
GO
PRINT 'Done: uploaded files are read from the uploads folder.';
GO
