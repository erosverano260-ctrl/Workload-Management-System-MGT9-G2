-- Add major grouping to existing course catalogs.
-- Run once in phpMyAdmin after selecting the workload_system database.

ALTER TABLE courses
  ADD COLUMN IF NOT EXISTS major VARCHAR(100) NOT NULL DEFAULT 'General' AFTER course_name;
