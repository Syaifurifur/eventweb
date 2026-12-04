<?php

namespace App\Models;

use CodeIgniter\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PmbHistoricalSchoolStatModel extends Model
{
    protected $table = 'pmb_historical_school_stats';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = [
        'institution_code',
        'period_label',
        'campus_id',
        'campus_code',
        'campus_name_raw',
        'npsn',
        'matched_school_name',
        'match_confidence',
        'school_name_raw',
        'school_name_norm',
        'school_type',
        'city_raw',
        'student_count',
    ];
    protected $useTimestamps = true;

    private static bool $schemaChecked = false;

    /**
     * Create the isolated historical PMB statistics table once if missing.
     */
    public static function ensureTableOnce(): void
    {
        if (self::$schemaChecked) {
            return;
        }

        self::$schemaChecked = true;

        try {
            if (Schema::hasTable('pmb_historical_school_stats')) {
                return;
            }

            DB::statement(<<<'SQL'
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        } catch (\Throwable $e) {
            // Non-blocking if DDL is restricted or database is offline.
        }
    }

    /**
     * Fetch read-only aggregated historical PMB counts strictly scoped to a single institution.
     *
     * @return array{
     *   by_npsn_inst: array<string,int>,
     *   by_npsn_campus: array<string,array<int,int>>,
     *   campus_summary: array<int,array{students:int,schools:int,matched_schools:int}>,
     *   inst_total_students: int,
     *   inst_matched_schools: int
     * }
     */
    public static function fetchInstitutionMap(string $institutionCode, string $periodLabel = 'PMB 2026'): array
    {
        $empty = [
            'by_npsn_inst' => [],
            'by_npsn_campus' => [],
            'campus_summary' => [],
            'inst_total_students' => 0,
            'inst_matched_schools' => 0,
        ];

        $inst = strtoupper(trim($institutionCode));
        if ($inst === '' || in_array($inst, ['EXCLUDED', 'OTHER'], true)) {
            return $empty;
        }

        try {
            if (! Schema::hasTable('pmb_historical_school_stats')) {
                return $empty;
            }

            $rows = DB::table('pmb_historical_school_stats')
                ->where('institution_code', $inst)
                ->where('period_label', $periodLabel)
                ->select('campus_id', 'npsn', 'student_count')
                ->get();

            $byNpsnInst = [];
            $byNpsnCampus = [];
            $campusSummary = [];
            $instTotalStudents = 0;
            $matchedNpsnSet = [];

            foreach ($rows as $row) {
                $cnt = (int) ($row->student_count ?? 0);
                if ($cnt <= 0) {
                    continue;
                }

                $cid = is_numeric($row->campus_id ?? null) ? (int) $row->campus_id : 0;
                $npsn = trim((string) ($row->npsn ?? ''));

                $instTotalStudents += $cnt;

                if ($cid > 0) {
                    if (! isset($campusSummary[$cid])) {
                        $campusSummary[$cid] = [
                            'students' => 0,
                            'schools' => 0,
                            'matched_schools' => 0,
                        ];
                    }
                    $campusSummary[$cid]['students'] += $cnt;
                    $campusSummary[$cid]['schools']++;
                    if ($npsn !== '') {
                        $campusSummary[$cid]['matched_schools']++;
                    }
                }

                if ($npsn !== '') {
                    $matchedNpsnSet[$npsn] = true;
                    $byNpsnInst[$npsn] = ($byNpsnInst[$npsn] ?? 0) + $cnt;
                    if ($cid > 0) {
                        $byNpsnCampus[$npsn][$cid] = ($byNpsnCampus[$npsn][$cid] ?? 0) + $cnt;
                    }
                }
            }

            return [
                'by_npsn_inst' => $byNpsnInst,
                'by_npsn_campus' => $byNpsnCampus,
                'campus_summary' => $campusSummary,
                'inst_total_students' => $instTotalStudents,
                'inst_matched_schools' => count($matchedNpsnSet),
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }
}
