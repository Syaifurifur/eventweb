-- Idempotent schema patch for Peta Mitra Sekolah, Campus Pin Coordinates, and PMB Historical Reference Table.
-- Compatible with MariaDB 10.4+ (and safe to re-run without affecting active KPI rows).

SET NAMES utf8mb4;

ALTER TABLE `campuses`
    ADD COLUMN IF NOT EXISTS `address` TEXT NULL AFTER `campus_code`,
    ADD COLUMN IF NOT EXISTS `city` VARCHAR(120) NULL AFTER `address`,
    ADD COLUMN IF NOT EXISTS `latitude` DECIMAL(10,7) NULL AFTER `city`,
    ADD COLUMN IF NOT EXISTS `longitude` DECIMAL(10,7) NULL AFTER `latitude`,
    ADD COLUMN IF NOT EXISTS `coverage_cities` TEXT NULL AFTER `longitude`,
    ADD COLUMN IF NOT EXISTS `coverage_districts` TEXT NULL AFTER `coverage_cities`;

ALTER TABLE `national_schools`
    ADD COLUMN IF NOT EXISTS `latitude` DECIMAL(10,7) NULL AFTER `address`,
    ADD COLUMN IF NOT EXISTS `longitude` DECIMAL(10,7) NULL AFTER `latitude`,
    ADD COLUMN IF NOT EXISTS `geo_precision` VARCHAR(20) NULL AFTER `longitude`;

ALTER TABLE `national_schools`
    ADD INDEX IF NOT EXISTS `idx_national_schools_geo` (`latitude`, `longitude`);

ALTER TABLE `one_campus_school_reports`
    ADD COLUMN IF NOT EXISTS `latitude` DECIMAL(10,7) NULL AFTER `mou_uploaded_at`,
    ADD COLUMN IF NOT EXISTS `longitude` DECIMAL(10,7) NULL AFTER `latitude`;

CREATE TABLE IF NOT EXISTS `pmb_historical_school_stats` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `institution_code` VARCHAR(16) NOT NULL,
    `period_label` VARCHAR(64) NOT NULL DEFAULT 'PMB 2026',
    `campus_id` BIGINT UNSIGNED NULL,
    `campus_code` VARCHAR(32) NULL,
    `campus_name_raw` VARCHAR(160) NULL,
    `npsn` VARCHAR(20) NULL,
    `matched_school_name` VARCHAR(255) NULL,
    `match_confidence` VARCHAR(24) NOT NULL DEFAULT 'unmatched',
    `school_name_raw` VARCHAR(255) NOT NULL,
    `school_name_norm` VARCHAR(255) NOT NULL,
    `school_type` VARCHAR(40) NULL,
    `city_raw` VARCHAR(120) NULL,
    `student_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_pmb_hist_inst_period_npsn` (`institution_code`, `period_label`, `npsn`),
    INDEX `idx_pmb_hist_inst_campus_npsn` (`institution_code`, `campus_id`, `npsn`),
    INDEX `idx_pmb_hist_inst_campus_cnt` (`institution_code`, `campus_id`, `student_count`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
