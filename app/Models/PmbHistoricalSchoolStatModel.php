<?php

namespace App\Models;

use App\Libraries\SchoolMapGeoService;
use CodeIgniter\Model;
use Illuminate\Support\Facades\Cache;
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
    private static bool $seedChecked = false;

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
     * Safely populate pmb_historical_school_stats (PMB 2026) once from packaged compressed seed,
     * dynamically resolving campus_id against the active database's campuses table.
     */
    public static function seedPmb2026IfEmptyOnce(bool $forceReseed = false): int
    {
        if (! $forceReseed && self::$seedChecked) {
            return 0;
        }

        self::$seedChecked = true;

        try {
            self::ensureTableOnce();

            if (! Schema::hasTable('pmb_historical_school_stats')) {
                return 0;
            }

            if (! $forceReseed && SystemSettingModel::getSetting('pmb_hist_2026_seeded_v1', '') === '1') {
                return 0;
            }

            $runSeed = static function () use ($forceReseed): int {
                if (! $forceReseed && DB::table('pmb_historical_school_stats')->where('period_label', 'PMB 2026')->exists()) {
                    SystemSettingModel::setSetting('pmb_hist_2026_seeded_v1', '1', 'PMB 2026 historical school stats seeded');
                    return 0;
                }

                $seedPath = base_path('database/seeders/data/pmb_2026_historical_stats.json.gz');
                if (! is_file($seedPath) || ! function_exists('gzdecode')) {
                    return 0;
                }

                $rawGz = @file_get_contents($seedPath);
                if (! is_string($rawGz) || $rawGz === '') {
                    return 0;
                }

                $rawJson = @gzdecode($rawGz);
                if (! is_string($rawJson) || $rawJson === '') {
                    return 0;
                }

                $items = json_decode($rawJson, true);
                if (! is_array($items) || $items === []) {
                    return 0;
                }

                $campusRows = DB::table('campuses')
                    ->whereNull('deleted_at')
                    ->select('id', 'name', 'campus_code')
                    ->orderBy('id')
                    ->get();

                $campuses = [];
                foreach ($campusRows as $cr) {
                    $cName = (string) ($cr->name ?? '');
                    $campuses[] = [
                        'id' => (int) ($cr->id ?? 0),
                        'name' => $cName,
                        'name_upper' => strtoupper(trim($cName)),
                        'campus_code' => strtoupper(trim((string) ($cr->campus_code ?? ''))),
                        'institution' => SchoolMapGeoService::resolveInstitution($cName),
                    ];
                }

                $now = date('Y-m-d H:i:s');
                $payload = [];
                foreach ($items as $item) {
                    $inst = strtoupper(trim((string) ($item['i'] ?? '')));
                    if (! in_array($inst, ['UBSI', 'UNM', 'CYBER'], true)) {
                        continue;
                    }

                    $campusCode = strtoupper(trim((string) ($item['cc'] ?? '')));
                    $campusNameRaw = trim((string) ($item['cn'] ?? ''));
                    $campusId = self::resolveCampusIdForInstitution($inst, $campusCode, $campusNameRaw, $campuses);

                    $payload[] = [
                        'institution_code' => $inst,
                        'period_label' => 'PMB 2026',
                        'campus_id' => $campusId,
                        'campus_code' => $campusCode !== '' ? $campusCode : null,
                        'campus_name_raw' => $campusNameRaw !== '' ? mb_substr($campusNameRaw, 0, 160) : null,
                        'npsn' => isset($item['n']) && trim((string) $item['n']) !== '' ? trim((string) $item['n']) : null,
                        'matched_school_name' => isset($item['mn']) && trim((string) $item['mn']) !== '' ? mb_substr((string) $item['mn'], 0, 255) : null,
                        'match_confidence' => trim((string) ($item['mc'] ?? 'unmatched')) ?: 'unmatched',
                        'school_name_raw' => mb_substr((string) ($item['sr'] ?? '-'), 0, 255),
                        'school_name_norm' => mb_substr((string) ($item['sn'] ?? ''), 0, 255),
                        'school_type' => isset($item['st']) && trim((string) $item['st']) !== '' ? (string) $item['st'] : null,
                        'city_raw' => isset($item['ct']) && trim((string) $item['ct']) !== '' ? mb_substr((string) $item['ct'], 0, 120) : null,
                        'student_count' => max(0, (int) ($item['c'] ?? 0)),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($payload === []) {
                    return 0;
                }

                DB::transaction(static function () use ($forceReseed, $payload): void {
                    if ($forceReseed) {
                        DB::table('pmb_historical_school_stats')
                            ->where('period_label', 'PMB 2026')
                            ->delete();
                    }

                    foreach (array_chunk($payload, 500) as $chunk) {
                        DB::table('pmb_historical_school_stats')->insert($chunk);
                    }
                });

                SystemSettingModel::setSetting('pmb_hist_2026_seeded_v1', '1', 'PMB 2026 historical school stats seeded');

                return count($payload);
            };

            try {
                $lock = Cache::lock('pmb_hist_2026_seed_lock', 30);
                if ($lock->get()) {
                    try {
                        return $runSeed();
                    } finally {
                        $lock->release();
                    }
                }
                return 0;
            } catch (\Throwable $lockErr) {
                return $runSeed();
            }
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Resolve live campus ID for a seeded row scoped strictly to its institution.
     *
     * @param array<int,array<string,mixed>> $campuses
     */
    private static function resolveCampusIdForInstitution(string $inst, string $campusCode, string $campusNameRaw, array $campuses): ?int
    {
        $sameInst = array_values(array_filter(
            $campuses,
            static fn (array $c): bool => ($c['institution'] ?? '') === $inst
        ));

        if ($sameInst === []) {
            return null;
        }

        if ($inst === 'CYBER') {
            return (int) $sameInst[0]['id'];
        }

        $codeU = strtoupper(trim($campusCode));
        if ($codeU !== '') {
            foreach ($sameInst as $c) {
                $codes = preg_split('/[\/,\s]+/', (string) ($c['campus_code'] ?? '')) ?: [];
                if (in_array($codeU, $codes, true)) {
                    return (int) $c['id'];
                }
            }
        }

        $rawU = strtoupper(trim(preg_replace('/\s+/', ' ', $campusNameRaw) ?? $campusNameRaw));
        if ($rawU !== '') {
            foreach ($sameInst as $c) {
                if (($c['name_upper'] ?? '') === $rawU) {
                    return (int) $c['id'];
                }
            }
        }

        if ($inst === 'UBSI' && $codeU !== '') {
            $ubsiFallback = [
                'D2' => 'MARGONDA',
                'A1' => 'FATMAWATI',
                'C1' => 'TANGERANG',
                'E1' => 'BEKASI CUT MUTIA',
                'E2' => 'KALIABANG',
                'F3' => 'KALIMALANG',
                'B2' => 'KRAMAT 98',
                'B4' => 'SALEMBA',
                'K1' => 'YOGYAKARTA',
                'K4' => 'SOLO',
                'F1' => 'JATIWARINGIN',
                'G1' => 'CILEDUG',
                'H1' => 'BOGOR',
                'H2' => 'CILEBUT',
                'E5' => 'KARAWANG',
                'E6' => 'CIKAMPEK',
                'J1' => 'TASIKMALAYA',
                'K6' => 'PURWOKERTO',
                'E4' => 'CIKARANG',
                'M1' => 'CENGKARENG',
                'M2' => 'SLIPI',
                'N1' => 'BSD',
                'O1' => 'SUKABUMI',
                'C3' => 'CIPUTAT',
                'P1' => 'PONTIANAK',
                'F4' => 'DEWI SARTIKA',
                'K7' => 'TEGAL',
                'B7' => 'PEMUDA',
                'E3' => 'CIBITUNG',
            ];
            $needle = $ubsiFallback[$codeU] ?? '';
            if ($needle !== '') {
                foreach ($sameInst as $c) {
                    $cn = (string) ($c['name_upper'] ?? '');
                    if ($codeU === 'H1' && str_contains($cn, 'CILEBUT')) {
                        continue;
                    }
                    if (str_contains($cn, $needle)) {
                        return (int) $c['id'];
                    }
                }
                if ($codeU === 'E1') {
                    foreach ($sameInst as $c) {
                        if (str_contains((string) ($c['name_upper'] ?? ''), 'BEKASI')) {
                            return (int) $c['id'];
                        }
                    }
                }
            }
        }

        if ($rawU !== '') {
            foreach (['MARGONDA', 'JATIWARINGIN', 'RAWAMANGUN'] as $kw) {
                if (str_contains($rawU, $kw)) {
                    foreach ($sameInst as $c) {
                        if (str_contains((string) ($c['name_upper'] ?? ''), $kw)) {
                            return (int) $c['id'];
                        }
                    }
                }
            }
        }

        return null;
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
