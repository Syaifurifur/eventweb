-- Expand bjs_notes from VARCHAR(255) to TEXT so longer BJS revision comments never truncate/fail under strict SQL mode.
ALTER TABLE `one_campus_school_reports`
    MODIFY COLUMN `bjs_notes` TEXT NULL;
