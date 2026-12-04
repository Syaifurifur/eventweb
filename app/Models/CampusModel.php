<?php

namespace App\Models;

use CodeIgniter\Model;

class CampusModel extends Model
{
    protected $table = 'campuses';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $allowedFields = [
        'name',
        'kode_ubsi',
        'campus_code',
        'address',
        'city',
        'latitude',
        'longitude',
        'coverage_cities',
        'coverage_districts',
        'created_by',
    ];
    protected $useTimestamps = true;
    protected $validationRules = [
        'name' => 'required|min_length[3]|max_length[160]',
    ];

    private static bool $locationSchemaChecked = false;
    private static bool $locationSeedChecked = false;

    public static function ensureLocationColumnsOnce(): void
    {
        if (self::$locationSchemaChecked) {
            return;
        }

        self::$locationSchemaChecked = true;

        try {
            if (SystemSettingModel::getSetting('campus_location_cols_v1', '') === '1') {
                return;
            }

            if (! \Illuminate\Support\Facades\Schema::hasTable('campuses')) {
                return;
            }

            $columnsToAdd = [
                'address' => 'ADD COLUMN `address` TEXT NULL AFTER `campus_code`',
                'city' => 'ADD COLUMN `city` VARCHAR(120) NULL AFTER `address`',
                'latitude' => 'ADD COLUMN `latitude` DECIMAL(10,7) NULL AFTER `city`',
                'longitude' => 'ADD COLUMN `longitude` DECIMAL(10,7) NULL AFTER `latitude`',
                'coverage_cities' => 'ADD COLUMN `coverage_cities` TEXT NULL AFTER `longitude`',
                'coverage_districts' => 'ADD COLUMN `coverage_districts` TEXT NULL AFTER `coverage_cities`',
            ];

            foreach ($columnsToAdd as $col => $ddl) {
                if (! \Illuminate\Support\Facades\Schema::hasColumn('campuses', $col)) {
                    \Illuminate\Support\Facades\DB::statement('ALTER TABLE `campuses` ' . $ddl);
                }
            }

            SystemSettingModel::setSetting(
                'campus_location_cols_v1',
                '1',
                'Add address, city, latitude, longitude, coverage_cities, coverage_districts to campuses'
            );
        } catch (\Throwable $e) {
            // Non-blocking if DDL unsupported
        }
    }

    public static function seedDefaultCampusLocationsOnce(bool $forceEmptyFill = false): int
    {
        if (! $forceEmptyFill && self::$locationSeedChecked) {
            return 0;
        }

        self::$locationSeedChecked = true;
        $updatedCount = 0;

        try {
            if (! $forceEmptyFill && SystemSettingModel::getSetting('campus_location_seeded_v1', '') === '1') {
                return 0;
            }

            self::ensureLocationColumnsOnce();

            if (! \Illuminate\Support\Facades\Schema::hasTable('campuses') || ! \Illuminate\Support\Facades\Schema::hasColumn('campuses', 'address')) {
                return 0;
            }

            $rows = \Illuminate\Support\Facades\DB::table('campuses')->get();
            foreach ($rows as $row) {
                $profile = \App\Libraries\SchoolMapGeoService::defaultCampusProfile((string) ($row->name ?? ''));
                if ($profile === null) {
                    continue;
                }

                $update = [];
                if (trim((string) ($row->address ?? '')) === '') {
                    $update['address'] = $profile['address'];
                }
                if (trim((string) ($row->city ?? '')) === '') {
                    $update['city'] = $profile['city'];
                }
                if (! is_numeric($row->latitude ?? null) || ! is_numeric($row->longitude ?? null)) {
                    $update['latitude'] = $profile['lat'];
                    $update['longitude'] = $profile['lng'];
                }
                if (trim((string) ($row->coverage_cities ?? '')) === '') {
                    $update['coverage_cities'] = $profile['coverage_cities'];
                }
                if (trim((string) ($row->coverage_districts ?? '')) === '') {
                    $update['coverage_districts'] = $profile['coverage_districts'];
                }

                if ($update !== []) {
                    $update['updated_at'] = date('Y-m-d H:i:s');
                    \Illuminate\Support\Facades\DB::table('campuses')->where('id', $row->id)->update($update);
                    $updatedCount++;
                }
            }

            SystemSettingModel::setSetting(
                'campus_location_seeded_v1',
                '1',
                'Seed default verified campus addresses, coordinates, and coverage zones'
            );
        } catch (\Throwable $e) {
            return $updatedCount;
        }

        return $updatedCount;
    }
}
