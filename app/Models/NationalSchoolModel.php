<?php

namespace App\Models;

use CodeIgniter\Model;

class NationalSchoolModel extends Model
{
    protected $table = 'national_schools';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = [
        'npsn',
        'name',
        'school_type',
        'education_type',
        'school_status',
        'stage',
        'city',
        'district',
        'subdistrict',
        'address',
        'track',
        'supervising_ministry',
        'latitude',
        'longitude',
        'geo_precision',
    ];
    protected $useTimestamps = true;

    private static bool $geoSchemaChecked = false;

    /**
     * Add latitude/longitude/geo_precision columns and index to national_schools once.
     */
    public static function ensureGeoColumnsOnce(): void
    {
        if (self::$geoSchemaChecked) {
            return;
        }

        self::$geoSchemaChecked = true;

        try {
            if (SystemSettingModel::getSetting('national_schools_geo_v1', '') === '1') {
                return;
            }

            if (! \Illuminate\Support\Facades\Schema::hasTable('national_schools')) {
                return;
            }

            if (! \Illuminate\Support\Facades\Schema::hasColumn('national_schools', 'latitude')) {
                \Illuminate\Support\Facades\DB::statement('ALTER TABLE `national_schools` ADD COLUMN `latitude` DECIMAL(10,7) NULL AFTER `address`');
            }
            if (! \Illuminate\Support\Facades\Schema::hasColumn('national_schools', 'longitude')) {
                \Illuminate\Support\Facades\DB::statement('ALTER TABLE `national_schools` ADD COLUMN `longitude` DECIMAL(10,7) NULL AFTER `latitude`');
            }
            if (! \Illuminate\Support\Facades\Schema::hasColumn('national_schools', 'geo_precision')) {
                \Illuminate\Support\Facades\DB::statement('ALTER TABLE `national_schools` ADD COLUMN `geo_precision` VARCHAR(20) NULL AFTER `longitude`');
            }

            try {
                \Illuminate\Support\Facades\DB::statement('ALTER TABLE `national_schools` ADD INDEX `idx_national_schools_geo` (`latitude`, `longitude`)');
            } catch (\Throwable $idxErr) {
                // Index already exists or DDL restricted; safe to ignore.
            }

            SystemSettingModel::setSetting(
                'national_schools_geo_v1',
                '1',
                'Add latitude, longitude, and geo_precision columns to national_schools'
            );
        } catch (\Throwable $e) {
            // Leave silently if database permissions disallow DDL.
        }
    }

    /**
     * Search schools by NPSN prefix or Name keywords
     */
    public function searchSchools(string $query, int $limit = 15): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        // If numeric, prioritize NPSN search
        if (ctype_digit($query)) {
            $builder = $this->like('npsn', $query, 'after')
                ->orderBy('npsn', 'ASC')
                ->limit($limit);
            return $builder->findAll();
        }

        // Text search: search by name or city
        return $this->groupStart()
                ->like('name', $query)
                ->orLike('city', $query)
                ->orLike('district', $query)
            ->groupEnd()
            ->orderBy('name', 'ASC')
            ->limit($limit)
            ->findAll();
    }

    /**
     * Find single school by exact NPSN
     */
    public function findByNpsn(string $npsn): ?array
    {
        $npsn = trim($npsn);
        if ($npsn === '') {
            return null;
        }

        return $this->where('npsn', $npsn)->first();
    }
}

