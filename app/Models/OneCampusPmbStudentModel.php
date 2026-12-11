<?php

namespace App\Models;

use CodeIgniter\Model;

class OneCampusPmbStudentModel extends Model
{
    protected $table = 'one_campus_pmb_students';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = [
        'school_report_id',
        'school_name',
        'npsn',
        'pmb_period',
        'student_name',
        'registration_no',
        'registered_at',
        'student_phone',
        'student_email',
        'study_program',
        'campus_id',
        'kode_ubsi',
        'campus_code',
        'status',
        'batch_name',
        'created_by',
    ];
    protected $useTimestamps = true;

    private static bool $registeredAtSchemaChecked = false;

    public function withDetails(): self
    {
        return $this
            ->select('one_campus_pmb_students.*, campuses.name AS campus_name, campuses.kode_ubsi AS campus_kode_ubsi, campuses.campus_code AS campus_kode_kampus, one_campus_school_reports.city AS school_city')
            ->join('campuses', 'campuses.id = one_campus_pmb_students.campus_id', 'left')
            ->join('one_campus_school_reports', 'one_campus_school_reports.id = one_campus_pmb_students.school_report_id', 'left');
    }

    /**
     * Safely ensure the nullable `registered_at` DATE column exists once on `one_campus_pmb_students`.
     */
    public static function ensureRegisteredAtColumnOnce(): void
    {
        if (self::$registeredAtSchemaChecked) {
            return;
        }

        self::$registeredAtSchemaChecked = true;

        try {
            if (SystemSettingModel::getSetting('one_campus_pmb_student_reg_at_v1', '') === '1') {
                return;
            }

            if (! \Illuminate\Support\Facades\Schema::hasTable('one_campus_pmb_students')) {
                return;
            }

            if (! \Illuminate\Support\Facades\Schema::hasColumn('one_campus_pmb_students', 'registered_at')) {
                \Illuminate\Support\Facades\DB::statement('ALTER TABLE `one_campus_pmb_students` ADD COLUMN `registered_at` DATE NULL AFTER `registration_no`');
            }

            SystemSettingModel::setSetting(
                'one_campus_pmb_student_reg_at_v1',
                '1',
                'Add registered_at DATE column to one_campus_pmb_students'
            );
        } catch (\Throwable $e) {
            // Leave silently if DB permissions disallow DDL.
        }
    }

    /**
     * Classify a student's status text into 'daftar_ulang' or 'pendaftar'.
     */
    public static function classifyStage(?string $status): string
    {
        $norm = strtolower(trim((string) $status));
        if ($norm === '' || $norm === 'du') {
            return 'daftar_ulang';
        }

        if (str_contains($norm, 'belum daftar ulang')) {
            return 'pendaftar';
        }

        foreach (['daftar ulang', 'herregistrasi', 'her-registrasi', 'mahasiswa baru', 'maba', 'lunas', 'aktif'] as $needle) {
            if (str_contains($norm, $needle)) {
                return 'daftar_ulang';
            }
        }

        foreach (['pendaftar', 'proses', 'calon', 'terdaftar', 'registrasi', 'verifikasi', 'pending', 'daftar'] as $needle) {
            if (str_contains($norm, $needle)) {
                return 'pendaftar';
            }
        }

        return 'daftar_ulang';
    }
}

