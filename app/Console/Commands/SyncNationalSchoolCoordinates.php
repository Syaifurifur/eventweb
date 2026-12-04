<?php

namespace App\Console\Commands;

use App\Libraries\SchoolMapGeoService;
use App\Models\NationalSchoolModel;
use App\Models\OneCampusSchoolReportModel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncNationalSchoolCoordinates extends Command
{
    protected $signature = 'schools:sync-geo {--skip-api : Skip Dapodik API fetch and only run kecamatan & report backfill}';

    protected $description = 'Sync school GPS coordinates from Dapodik SMA/SMK dataset and Open Admin Data kecamatan centroids into national_schools and backfill partner reports.';

    public function handle(): int
    {
        NationalSchoolModel::ensureGeoColumnsOnce();
        OneCampusSchoolReportModel::ensureGeoColumnsOnce();

        $this->info('Memuat daftar NPSN dari tabel national_schools...');
        $existingCityByNpsn = [];
        foreach (DB::table('national_schools')->select('npsn', 'city')->cursor() as $row) {
            $npsn = trim((string) ($row->npsn ?? ''));
            if ($npsn !== '') {
                $existingCityByNpsn[$npsn] = trim((string) ($row->city ?? ''));
            }
        }
        $this->line('Total NPSN lokal: ' . count($existingCityByNpsn));

        $cityCenterCache = [];
        $getCityCenter = function (string $city) use (&$cityCenterCache): ?array {
            $k = SchoolMapGeoService::normalizeCityKey($city);
            if ($k === '') {
                return null;
            }
            if (! array_key_exists($k, $cityCenterCache)) {
                $cityCenterCache[$k] = SchoolMapGeoService::cityCoordinates($city);
            }
            return $cityCenterCache[$k];
        };

        $exactMatched = 0;
        $exactUpdated = 0;
        $rejectedInvalid = 0;
        $rejectedFar = 0;

        if (! $this->option('skip-api')) {
            $exactCoords = [];
            foreach (['sma', 'smk'] as $stage) {
                $page = 1;
                $perPage = 1000;
                $maxPages = 30;
                $this->info("Mengambil koordinat Dapodik jenjang {$stage}...");

                while ($page <= $maxPages) {
                    $url = "https://api-sekolah-indonesia.vercel.app/sekolah/{$stage}?page={$page}&perPage={$perPage}";
                    $payload = $this->fetchJsonWithRetry($url, 2);
                    if (! is_array($payload) || ($payload['status'] ?? '') !== 'success') {
                        $this->warn("  Halaman {$page} ({$stage}) gagal diambil, melanjutkan...");
                        break;
                    }

                    $rows = $payload['dataSekolah'] ?? [];
                    if (! is_array($rows) || $rows === []) {
                        break;
                    }

                    $totalData = (int) ($payload['total_data'] ?? 0);
                    if ($totalData > 0) {
                        $maxPages = min(40, (int) ceil($totalData / $perPage));
                    }

                    foreach ($rows as $item) {
                        $npsn = trim((string) ($item['npsn'] ?? ''));
                        if ($npsn === '' || ! isset($existingCityByNpsn[$npsn])) {
                            continue;
                        }

                        $latRaw = $item['lintang'] ?? null;
                        $lngRaw = $item['bujur'] ?? null;
                        if (! is_numeric($latRaw) || ! is_numeric($lngRaw)) {
                            $rejectedInvalid++;
                            continue;
                        }

                        $lat = round((float) $latRaw, 7);
                        $lng = round((float) $lngRaw, 7);
                        if ($lat < -11.5 || $lat > 6.5 || $lng < 94.5 || $lng > 141.5 || (abs($lat) <= 0.001 && abs($lng) <= 0.001)) {
                            $rejectedInvalid++;
                            continue;
                        }

                        $cityCenter = $getCityCenter($existingCityByNpsn[$npsn]);
                        if ($cityCenter !== null) {
                            $distFromCity = SchoolMapGeoService::haversineKm($lat, $lng, $cityCenter['lat'], $cityCenter['lng']);
                            if ($distFromCity > 150.0) {
                                $rejectedFar++;
                                continue;
                            }
                        }

                        $exactCoords[$npsn] = [$lat, $lng];
                    }

                    $page++;
                }
            }

            $exactMatched = count($exactCoords);
            $this->info("Koordinat Dapodik valid cocok NPSN lokal: {$exactMatched} (ditolak invalid: {$rejectedInvalid}, melenceng >150km: {$rejectedFar}). Menyimpan ke database...");

            $pdo = DB::getPdo();
            foreach (array_chunk($exactCoords, 500, true) as $chunk) {
                $latCases = [];
                $lngCases = [];
                $inList = [];
                foreach ($chunk as $npsn => [$lat, $lng]) {
                    $qNpsn = $pdo->quote((string) $npsn);
                    $latVal = number_format($lat, 7, '.', '');
                    $lngVal = number_format($lng, 7, '.', '');
                    $latCases[] = "WHEN {$qNpsn} THEN {$latVal}";
                    $lngCases[] = "WHEN {$qNpsn} THEN {$lngVal}";
                    $inList[] = $qNpsn;
                }
                if ($inList !== []) {
                    $sql = 'UPDATE `national_schools` SET '
                        . '`latitude` = CASE `npsn` ' . implode(' ', $latCases) . ' END, '
                        . '`longitude` = CASE `npsn` ' . implode(' ', $lngCases) . ' END, '
                        . '`geo_precision` = \'exact\' '
                        . 'WHERE `npsn` IN (' . implode(', ', $inList) . ')';
                    DB::transaction(static function () use ($sql, &$exactUpdated) {
                        $exactUpdated += DB::affectingStatement($sql);
                    });
                }
            }
        }

        // Phase 2: District centroid fallback from Open Admin Data Indonesia Administrative Divisions
        $this->info('Mengunduh data koordinat kecamatan Indonesia (Open Admin Data)...');
        $csvText = $this->fetchTextWithRetry('https://raw.githubusercontent.com/open-admin-data/indonesia-administrative-divisions/main/data/all-flat.csv', 2);
        $districtUpdated = 0;

        if ($csvText !== null && $csvText !== '') {
            $lines = preg_split('/\r\n|\n|\r/', $csvText) ?: [];
            $headerMap = null;
            $districtCoords = [];

            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                    continue;
                }
                $cols = str_getcsv($trimmed);
                if ($headerMap === null) {
                    $headerMap = array_flip($cols);
                    continue;
                }

                $level = (string) ($cols[$headerMap['level'] ?? -1] ?? '');
                if ($level !== '3') {
                    continue;
                }

                $distName = trim((string) ($cols[$headerMap['name.local'] ?? -1] ?? ''));
                $parentName = trim((string) ($cols[$headerMap['parent.name.local'] ?? -1] ?? ''));
                $latRaw = $cols[$headerMap['geo.lat'] ?? -1] ?? null;
                $lngRaw = $cols[$headerMap['geo.lon'] ?? -1] ?? null;
                if ($distName === '' || $parentName === '' || ! is_numeric($latRaw) || ! is_numeric($lngRaw)) {
                    continue;
                }

                $lat = round((float) $latRaw, 7);
                $lng = round((float) $lngRaw, 7);
                if ($lat < -11.5 || $lat > 6.5 || $lng < 94.5 || $lng > 141.5) {
                    continue;
                }

                $cKey = SchoolMapGeoService::normalizeCityKey($parentName);
                $dKey = SchoolMapGeoService::normalizeDistrictKey($distName);
                if ($cKey !== '' && $dKey !== '') {
                    $districtCoords[$cKey . '|' . $dKey] = [$lat, $lng];
                }
            }

            $missingPairs = DB::table('national_schools')
                ->whereNull('latitude')
                ->select('city', 'district')
                ->distinct()
                ->get();

            foreach ($missingPairs as $pair) {
                $rawCity = (string) ($pair->city ?? '');
                $rawDist = (string) ($pair->district ?? '');
                $cKey = SchoolMapGeoService::normalizeCityKey($rawCity);
                $dKey = SchoolMapGeoService::normalizeDistrictKey($rawDist);
                $coord = $districtCoords[$cKey . '|' . $dKey] ?? null;
                if ($coord === null) {
                    continue;
                }
                $districtUpdated += DB::table('national_schools')
                    ->where('city', $rawCity)
                    ->where('district', $rawDist)
                    ->whereNull('latitude')
                    ->update([
                        'latitude' => $coord[0],
                        'longitude' => $coord[1],
                        'geo_precision' => 'district',
                    ]);
            }
            $this->info("Koordinat kecamatan terisi: {$districtUpdated} baris.");
        } else {
            $this->warn('Gagal mengunduh all-flat.csv; fase koordinat kecamatan dilewati.');
        }

        // Phase 3: Backfill partner school reports that have matching exact Dapodik coordinates (fast indexed lookup)
        $backfilledReports = 0;
        $pendingReports = DB::table('one_campus_school_reports')
            ->whereNull('latitude')
            ->whereNotNull('npsn')
            ->where('npsn', '!=', '')
            ->select('id', 'npsn')
            ->get();

        if ($pendingReports->isNotEmpty()) {
            $pendingNpsns = array_values(array_unique(array_map(
                static fn ($r): string => trim((string) $r->npsn),
                $pendingReports->all()
            )));
            $natExactMap = [];
            foreach (array_chunk($pendingNpsns, 500) as $npsnChunk) {
                $natChunkRows = DB::table('national_schools')
                    ->whereIn('npsn', $npsnChunk)
                    ->where('geo_precision', 'exact')
                    ->whereNotNull('latitude')
                    ->whereNotNull('longitude')
                    ->select('npsn', 'latitude', 'longitude')
                    ->get();
                foreach ($natChunkRows as $nr) {
                    $natExactMap[trim((string) $nr->npsn)] = [(float) $nr->latitude, (float) $nr->longitude];
                }
            }
            foreach ($pendingReports as $pr) {
                $pNpsn = trim((string) $pr->npsn);
                if (isset($natExactMap[$pNpsn])) {
                    $backfilledReports += DB::table('one_campus_school_reports')
                        ->where('id', $pr->id)
                        ->update([
                            'latitude' => $natExactMap[$pNpsn][0],
                            'longitude' => $natExactMap[$pNpsn][1],
                        ]);
                }
            }
        }

        // Compute coverage in campus coverage cities
        $covCityKeys = [];
        foreach (DB::table('campuses')->pluck('coverage_cities') as $covStr) {
            foreach (array_filter(array_map('trim', explode(',', (string) $covStr))) as $ct) {
                $k = SchoolMapGeoService::normalizeCityKey($ct);
                if ($k !== '') {
                    $covCityKeys[$k] = true;
                }
            }
        }
        $natCities = DB::table('national_schools')->select('city')->distinct()->pluck('city')->all();
        $matchingCities = array_values(array_filter(
            $natCities,
            static fn ($c): bool => isset($covCityKeys[SchoolMapGeoService::normalizeCityKey((string) $c)])
        ));
        $covTotal = $matchingCities !== [] ? DB::table('national_schools')->whereIn('city', $matchingCities)->count() : 0;
        $covWithGeo = $matchingCities !== [] ? DB::table('national_schools')->whereIn('city', $matchingCities)->whereNotNull('latitude')->count() : 0;
        $covExact = $matchingCities !== [] ? DB::table('national_schools')->whereIn('city', $matchingCities)->where('geo_precision', 'exact')->count() : 0;
        $covPct = $covTotal > 0 ? round(($covWithGeo / $covTotal) * 100, 1) : 0;

        $this->newLine();
        $this->info('Ringkasan Sinkronisasi Koordinat Sekolah:');
        $this->line("  - national_schools GPS akurat (Dapodik): cocok={$exactMatched}, diupdate={$exactUpdated}");
        $this->line("  - national_schools titik kecamatan: diupdate={$districtUpdated}");
        $this->line("  - one_campus_school_reports ter-backfill GPS akurat: {$backfilledReports}");
        $this->line("  - Cakupan kota 34 kampus: {$covWithGeo}/{$covTotal} ({$covPct}%) punya koordinat ({$covExact} GPS akurat)");

        return self::SUCCESS;
    }

    private function fetchJsonWithRetry(string $url, int $retries = 2): ?array
    {
        $text = $this->fetchTextWithRetry($url, $retries);
        if ($text === null) {
            return null;
        }
        $decoded = json_decode($text, true);
        return is_array($decoded) ? $decoded : null;
    }

    private function fetchTextWithRetry(string $url, int $retries = 2): ?string
    {
        for ($attempt = 0; $attempt <= $retries; $attempt++) {
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'timeout' => 15,
                    'header' => "User-Agent: EventHub-BSI-GeoSync/1.0\r\nAccept: application/json,text/csv,*/*\r\n",
                ],
            ]);
            $res = @file_get_contents($url, false, $ctx);
            if (is_string($res) && $res !== '') {
                return $res;
            }
            if ($attempt < $retries) {
                usleep(400000);
            }
        }
        return null;
    }
}
