<?php

namespace App\Models;

use CodeIgniter\Model;

class OneCampusSchoolReportModel extends Model
{
    protected $table = 'one_campus_school_reports';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = [
        'campus_id',
        'npsn',
        'school_name',
        'city',
        'school_type',
        'school_status',
        'headmaster_name',
        'school_phone',
        'school_email',
        'contact_name',
        'contact_phone',
        'contact_email',
        'teacher_name',
        'phone',
        'position',
        'pmb_count',
        'status',
        'bjs_status',
        'bjs_verified_at',
        'bjs_verified_by',
        'bjs_notes',
        'pmb_period',
        'mou_file',
        'mou_drive_link',
        'mou_uploaded_at',
        'latitude',
        'longitude',
        'notes',
        'created_by',
    ];
    protected $useTimestamps = true;

    public function withCampus(): self
    {
        return $this
            ->select('one_campus_school_reports.*, campuses.name AS campus_name, campuses.kode_ubsi AS campus_kode_ubsi, campuses.campus_code AS campus_kode_kampus, users.name AS creator_name, verifiers.name AS bjs_verifier_name')
            ->join('campuses', 'campuses.id = one_campus_school_reports.campus_id', 'left')
            ->join('users', 'users.id = one_campus_school_reports.created_by', 'left')
            ->join('users AS verifiers', 'verifiers.id = one_campus_school_reports.bjs_verified_by', 'left');
    }

    private static bool $bjsNotesSchemaChecked = false;
    private static bool $geoSchemaChecked = false;

    /**
     * Add latitude/longitude columns to one_campus_school_reports once so school map pins persist cleanly.
     */
    public static function ensureGeoColumnsOnce(): void
    {
        if (self::$geoSchemaChecked) {
            return;
        }

        self::$geoSchemaChecked = true;

        try {
            if (SystemSettingModel::getSetting('one_campus_school_geo_v1', '') === '1') {
                return;
            }

            if (! \Illuminate\Support\Facades\Schema::hasTable('one_campus_school_reports')) {
                return;
            }

            if (! \Illuminate\Support\Facades\Schema::hasColumn('one_campus_school_reports', 'latitude')) {
                \Illuminate\Support\Facades\DB::statement('ALTER TABLE `one_campus_school_reports` ADD COLUMN `latitude` DECIMAL(10,7) NULL AFTER `mou_uploaded_at`');
            }
            if (! \Illuminate\Support\Facades\Schema::hasColumn('one_campus_school_reports', 'longitude')) {
                \Illuminate\Support\Facades\DB::statement('ALTER TABLE `one_campus_school_reports` ADD COLUMN `longitude` DECIMAL(10,7) NULL AFTER `latitude`');
            }

            SystemSettingModel::setSetting(
                'one_campus_school_geo_v1',
                '1',
                'Add latitude and longitude columns to one_campus_school_reports'
            );
        } catch (\Throwable $e) {
            // Leave silently if database permissions disallow DDL; city-level fallback still works.
        }
    }

    /**
     * Expand one_campus_school_reports.bjs_notes to TEXT once so longer BJS revision comments never truncate/fail.
     */
    public static function ensureBjsNotesTextColumnOnce(): void
    {
        if (self::$bjsNotesSchemaChecked) {
            return;
        }

        self::$bjsNotesSchemaChecked = true;

        try {
            if (SystemSettingModel::getSetting('one_campus_bjs_notes_text_v1', '') === '1') {
                return;
            }

            if (! \Illuminate\Support\Facades\Schema::hasTable('one_campus_school_reports')) {
                return;
            }

            if (\Illuminate\Support\Facades\Schema::hasColumn('one_campus_school_reports', 'bjs_notes')) {
                \Illuminate\Support\Facades\DB::statement('ALTER TABLE `one_campus_school_reports` MODIFY COLUMN `bjs_notes` TEXT NULL');
            } else {
                \Illuminate\Support\Facades\DB::statement('ALTER TABLE `one_campus_school_reports` ADD COLUMN `bjs_notes` TEXT NULL AFTER `bjs_verified_by`');
            }

            SystemSettingModel::setSetting(
                'one_campus_bjs_notes_text_v1',
                '1',
                'Expand one_campus_school_reports.bjs_notes to TEXT'
            );
        } catch (\Throwable $e) {
            // Leave silently if database permissions disallow DDL; model update still runs.
        }
    }
}
