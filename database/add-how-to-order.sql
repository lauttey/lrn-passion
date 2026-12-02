/* ==========================================================================
   La Rose Noire Passion — "How to order" section on the home page
   Run once in SSMS on LRNPH_OJT if your tables were created before this
   feature. It only lets lrnpassion_site_sections.section_type hold the new
   value STEPS (the CHECK list gets one more value). No data changes, and the
   section is not added: admins add it from Manage → Home page when they want it.
   Safe to run twice.
   ========================================================================== */
USE LRNPH_OJT;
GO
IF OBJECT_ID('dbo.CK_lrnpassion_site_sections_section_type', 'C') IS NOT NULL
    ALTER TABLE dbo.lrnpassion_site_sections DROP CONSTRAINT CK_lrnpassion_site_sections_section_type;
GO
ALTER TABLE dbo.lrnpassion_site_sections WITH CHECK
    ADD CONSTRAINT CK_lrnpassion_site_sections_section_type
    CHECK (section_type IN ('CAROUSEL', 'FEATURED', 'MENU', 'ABOUT', 'EVENTS', 'VISIT', 'REVIEWS', 'GALLERY', 'STEPS'));
GO
PRINT 'The How to order section can now be added from Manage → Home page.';
GO
