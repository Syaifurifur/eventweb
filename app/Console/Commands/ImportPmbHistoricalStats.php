<?php

namespace App\Console\Commands;

use App\Libraries\SchoolMapGeoService;
use App\Models\PmbHistoricalSchoolStatModel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportPmbHistoricalStats extends Command
{
    protected $signature = 'schools:import-pmb-history
        {--institution=all : Institution code to import (UBSI, UNM, CYBER, or all)}
        {--period=PMB 2026 : Historical period label stored in pmb_historical_school_stats}
        {--from-seed : Seed PMB 2026 stats from packaged database/seeders/data/pmb_2026_historical_stats.json.gz without requiring local Excel files}
        {--ubsi= : Optional custom path to UBSI XLS/CSV file}
        {--unm= : Optional custom path to UNM XLSX/CSV file}
        {--cu= : Optional custom path to Cyber University XLSX/CSV file}';

    protected $description = 'Import separate read-only historical PMB student counts per institution (UBSI, UNM, CYBER) with 3-layer NPSN auto-matching.';

    private const DEFAULT_FILES = [
        'UBSI' => 'C:/Users/ASUS/.gemini/antigravity/brain/9eeffe49-97d2-40c5-9472-e163621a00f3/.user_uploaded/media_1796409808106_f6677ef2.xls',
        'UNM' => 'C:/Users/ASUS/.gemini/antigravity/brain/9eeffe49-97d2-40c5-9472-e163621a00f3/.user_uploaded/media_1796409807714_4e7258f7.xlsx',
        'CYBER' => 'C:/Users/ASUS/.gemini/antigravity/brain/9eeffe49-97d2-40c5-9472-e163621a00f3/.user_uploaded/media_1796409807699_46915026.xlsx',
    ];

    /** @var array<string,array<int,array<string,mixed>>> */
    private array $idxFull = [];

    /** @var array<string,array<int,array<string,mixed>>> */
    private array $idxWithCity = [];

    /** @var array<string,array<int,array<string,mixed>>> */
    private array $idxStripped = [];

    /** @var array<string,array<int,array<string,mixed>>> */
    private array $idxByCityType = [];

    /** @var array<string,bool> */
    private array $knownCityTokens = [];

    /** @var array<string,array<string,mixed>> */
    private array $matchMemo = [];

    public function handle(): int
    {
        PmbHistoricalSchoolStatModel::ensureTableOnce();

        if ((bool) $this->option('from-seed')) {
            $this->info('Mengisi pmb_historical_school_stats (PMB 2026) dari arsip seed terpaket...');
            $inserted = PmbHistoricalSchoolStatModel::seedPmb2026IfEmptyOnce(true);
            if ($inserted <= 0) {
                $this->error('Gagal mengisi data dari seed terpaket (file seed tidak ditemukan atau kosong).');
                return self::FAILURE;
            }
            $rows = DB::select("SELECT institution_code, COUNT(*) AS school_rows, COALESCE(SUM(student_count), 0) AS total_students, SUM(CASE WHEN npsn IS NOT NULL THEN student_count ELSE 0 END) AS matched_students, SUM(CASE WHEN campus_id IS NULL THEN 1 ELSE 0 END) AS null_campus FROM pmb_historical_school_stats WHERE period_label = 'PMB 2026' GROUP BY institution_code ORDER BY institution_code");
            $tbl = [];
            foreach ($rows as $r) {
                $tbl[] = [$r->institution_code, $r->school_rows, $r->total_students, $r->matched_students, $r->null_campus];
            }
            $this->table(['Institusi', 'Baris Sekolah', 'Total Mhs SLTA', 'Mhs Match NPSN', 'Campus NULL'], $tbl);
            return self::SUCCESS;
        }

        $targetInst = strtoupper(trim((string) $this->option('institution')));
        if ($targetInst === 'CU') {
            $targetInst = 'CYBER';
        }
        $institutions = $targetInst === 'ALL'
            ? ['UBSI', 'UNM', 'CYBER']
            : (in_array($targetInst, ['UBSI', 'UNM', 'CYBER'], true) ? [$targetInst] : []);

        if ($institutions === []) {
            $this->error("Invalid --institution={$targetInst}. Use UBSI, UNM, CYBER, or all.");
            return self::FAILURE;
        }

        $periodLabel = trim((string) $this->option('period')) ?: 'PMB 2026';
        $fileMap = [
            'UBSI' => trim((string) $this->option('ubsi')) ?: self::DEFAULT_FILES['UBSI'],
            'UNM' => trim((string) $this->option('unm')) ?: self::DEFAULT_FILES['UNM'],
            'CYBER' => trim((string) $this->option('cu')) ?: self::DEFAULT_FILES['CYBER'],
        ];

        $this->info('Memuat master kampus dan direktori NPSN dari national_schools...');
        $campusDirectory = $this->loadCampusDirectory();
        $this->loadNationalSchoolIndexes();
        $this->line('Indeks national_schools siap (' . count($this->idxFull) . ' nama unik).');

        $summaryRows = [];

        foreach ($institutions as $inst) {
            $path = $fileMap[$inst];
            if (! is_file($path)) {
                $this->warn("File untuk {$inst} tidak ditemukan: {$path}");
                continue;
            }

            $this->info("Memproses data {$inst} dari " . basename($path) . '...');
            $parsed = $this->parseInstitutionFile($inst, $path);
            $rawRows = $parsed['rows'];
            $skippedCount = $parsed['skipped'];
            $totalRaw = $parsed['total_raw'];

            $aggregated = [];
            $stats = [
                'total_raw' => $totalRaw,
                'skipped' => $skippedCount,
                'slta_students' => 0,
                'exact' => 0,
                'normalized' => 0,
                'fuzzy' => 0,
                'unmatched' => 0,
            ];

            foreach ($rawRows as $row) {
                $campusMeta = $this->resolveTargetCampus($inst, $row['campus_code'], $row['campus_name_raw'], $campusDirectory);
                $campusId = $campusMeta['id'] ?? null;

                $match = $this->matchSchool(
                    $row['school_name_raw'],
                    $row['school_type'],
                    $row['city_raw'],
                    $campusMeta
                );

                $confidence = $match['confidence'];
                $stats['slta_students']++;
                $stats[$confidence]++;

                $npsn = $match['npsn'];
                $normName = $this->normalizeSchoolName($row['school_name_raw']);
                $aggKey = ($campusId ?? 0) . '|' . ($npsn !== null ? ('npsn:' . $npsn) : ('raw:' . $normName));

                if (! isset($aggregated[$aggKey])) {
                    $aggregated[$aggKey] = [
                        'institution_code' => $inst,
                        'period_label' => $periodLabel,
                        'campus_id' => $campusId,
                        'campus_code' => $row['campus_code'] !== '' ? $row['campus_code'] : ($campusMeta['campus_code'] ?? null),
                        'campus_name_raw' => $row['campus_name_raw'] !== '' ? $row['campus_name_raw'] : ($campusMeta['name'] ?? null),
                        'npsn' => $npsn,
                        'matched_school_name' => $match['matched_name'],
                        'match_confidence' => $confidence,
                        'school_name_raw' => mb_substr($row['school_name_raw'], 0, 255),
                        'school_name_norm' => mb_substr($normName, 0, 255),
                        'school_type' => $match['school_type'] ?? ($row['school_type'] !== '' ? $row['school_type'] : null),
                        'city_raw' => $match['city'] ?? ($row['city_raw'] !== '' ? $row['city_raw'] : null),
                        'student_count' => 0,
                    ];
                }

                $aggregated[$aggKey]['student_count']++;
            }

            $now = date('Y-m-d H:i:s');
            $insertPayload = [];
            $matchedSchoolRows = 0;
            foreach ($aggregated as $item) {
                if ($item['npsn'] !== null) {
                    $matchedSchoolRows++;
                }
                $item['created_at'] = $now;
                $item['updated_at'] = $now;
                $insertPayload[] = $item;
            }

            DB::transaction(static function () use ($inst, $periodLabel, $insertPayload): void {
                DB::table('pmb_historical_school_stats')
                    ->where('institution_code', $inst)
                    ->where('period_label', $periodLabel)
                    ->delete();

                foreach (array_chunk($insertPayload, 500) as $chunk) {
                    DB::table('pmb_historical_school_stats')->insert($chunk);
                }
            });

            $matchedStudents = $stats['exact'] + $stats['normalized'] + $stats['fuzzy'];
            $matchPct = $stats['slta_students'] > 0
                ? round(($matchedStudents / $stats['slta_students']) * 100, 1)
                : 0.0;

            $summaryRows[] = [
                $inst,
                $stats['total_raw'],
                $stats['skipped'],
                $stats['slta_students'],
                count($insertPayload),
                $matchedSchoolRows,
                "{$matchedStudents} ({$matchPct}%)",
                "{$stats['exact']} / {$stats['normalized']} / {$stats['fuzzy']} / {$stats['unmatched']}",
            ];
        }

        if ($summaryRows !== []) {
            $this->table(
                ['Institusi', 'Baris Mentah', 'Dilewati (Non-SLTA/Non-Aktif)', 'Mhs SLTA', 'Sekolah Unik', 'Sekolah Match NPSN', 'Mhs Match NPSN', 'Exact / Norm / Fuzzy / Unmatched'],
                $summaryRows
            );
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function loadCampusDirectory(): array
    {
        $rows = DB::table('campuses')
            ->whereNull('deleted_at')
            ->select('id', 'name', 'campus_code', 'city', 'latitude', 'longitude', 'coverage_cities')
            ->orderBy('id')
            ->get();

        $dir = [];
        foreach ($rows as $row) {
            $arr = (array) $row;
            $inst = SchoolMapGeoService::resolveInstitution((string) ($arr['name'] ?? ''));
            $profile = SchoolMapGeoService::resolveCampusProfile($arr);

            $covKeys = [];
            foreach (array_filter(array_map('trim', explode(',', (string) $profile['coverage_cities']))) as $cc) {
                $ck = SchoolMapGeoService::normalizeCityKey($cc);
                if ($ck !== '') {
                    $covKeys[$ck] = true;
                }
            }
            if ($profile['city'] !== '') {
                $ck = SchoolMapGeoService::normalizeCityKey($profile['city']);
                if ($ck !== '') {
                    $covKeys[$ck] = true;
                }
            }

            $dir[(int) $arr['id']] = [
                'id' => (int) $arr['id'],
                'name' => (string) ($arr['name'] ?? ''),
                'campus_code' => strtoupper(trim((string) ($arr['campus_code'] ?? ''))),
                'institution' => $inst,
                'city' => $profile['city'],
                'lat' => $profile['lat'],
                'lng' => $profile['lng'],
                'coverage_city_keys' => $covKeys,
            ];
        }

        return $dir;
    }

    private function loadNationalSchoolIndexes(): void
    {
        $this->idxFull = [];
        $this->idxWithCity = [];
        $this->idxStripped = [];
        $this->idxByCityType = [];
        $this->knownCityTokens = [];

        $seedTokens = [
            'JAKARTA', 'JAKARTA PUSAT', 'JAKARTA TIMUR', 'JAKARTA BARAT', 'JAKARTA SELATAN', 'JAKARTA UTARA',
            'JAKPUS', 'JAKTIM', 'JAKBAR', 'JAKSEL', 'JAKUT', 'DKI JAKARTA',
            'BEKASI', 'DEPOK', 'BOGOR', 'TANGERANG', 'TANGERANG SELATAN', 'TANGSEL', 'BANTEN',
            'KARAWANG', 'CIKAMPEK', 'CIKARANG', 'CIBINONG', 'CIPUTAT', 'SERPONG', 'PAMULANG',
            'SUKABUMI', 'TASIKMALAYA', 'CIAMIS', 'GARUT', 'BANDUNG', 'CIANJUR', 'PURWAKARTA', 'SUBANG',
            'TEGAL', 'BREBES', 'PEMALANG', 'SLAWI', 'PURWOKERTO', 'BANYUMAS', 'PURBALINGGA', 'CILACAP',
            'YOGYAKARTA', 'JOGJAKARTA', 'JOGJA', 'SLEMAN', 'BANTUL', 'SURAKARTA', 'SOLO', 'SUKOHARJO', 'KLATEN',
            'PONTIANAK', 'KUBU RAYA', 'KUBURAYA', 'SAMBAS', 'SINGKAWANG', 'MEMPAWAH', 'SANGGAU',
            'CIREBON', 'INDRAMAYU', 'KUNINGAN', 'MAJALENGKA', 'SEMARANG', 'SERANG', 'CILEGON',
        ];
        foreach ($seedTokens as $t) {
            $this->knownCityTokens[$t] = true;
        }

        $rows = [];
        foreach (DB::table('national_schools')->select('npsn', 'name', 'school_type', 'city', 'latitude', 'longitude')->cursor() as $r) {
            $npsn = trim((string) ($r->npsn ?? ''));
            $name = trim((string) ($r->name ?? ''));
            if ($npsn === '' || $name === '') {
                continue;
            }
            $cityRaw = trim((string) ($r->city ?? ''));
            $cityKey = SchoolMapGeoService::normalizeCityKey($cityRaw);
            if ($cityKey !== '') {
                $this->knownCityTokens[$cityKey] = true;
            }
            $type = $this->normalizeTypeToken((string) ($r->school_type ?? ''), $name);
            $normName = $this->normalizeSchoolName($name);
            if ($normName === '') {
                continue;
            }

            $rows[] = [
                'npsn' => $npsn,
                'name' => $name,
                'norm_name' => $normName,
                'type' => $type,
                'city_raw' => $cityRaw,
                'city_key' => $cityKey,
                'lat' => is_numeric($r->latitude ?? null) ? (float) $r->latitude : null,
                'lng' => is_numeric($r->longitude ?? null) ? (float) $r->longitude : null,
            ];
        }

        foreach ($rows as $entry) {
            $this->idxFull[$entry['norm_name']][] = $entry;
            if ($entry['city_key'] !== '') {
                $this->idxWithCity[$entry['norm_name'] . ' ' . $entry['city_key']][] = $entry;
                $this->idxByCityType[$entry['city_key'] . '|' . ($entry['type'] ?: 'ALL')][] = $entry;
            }
            $stripped = $this->stripTrailingCityTokens($entry['norm_name']);
            if ($stripped !== '' && $stripped !== $entry['norm_name']) {
                $this->idxStripped[$stripped][] = $entry;
            } else {
                $this->idxStripped[$entry['norm_name']][] = $entry;
            }
        }
    }

    /**
     * @return array{total_raw:int,skipped:int,rows:array<int,array{campus_code:string,campus_name_raw:string,school_name_raw:string,school_type:string,city_raw:string}>}
     */
    private function parseInstitutionFile(string $inst, string $path): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($inst === 'UBSI' && $ext === 'xls') {
            return $this->parseUbsiXls($path);
        }
        if ($ext === 'csv') {
            return $this->parseCsvFile($inst, $path);
        }

        return $this->parseStandardXlsx($path);
    }

    /**
     * @return array{total_raw:int,skipped:int,rows:array<int,array{campus_code:string,campus_name_raw:string,school_name_raw:string,school_type:string,city_raw:string}>}
     */
    private function parseUbsiXls(string $xlsPath): array
    {
        $tmpCsv = tempnam(sys_get_temp_dir(), 'ubsi_pmb_') . '.csv';
        $psScript = tempnam(sys_get_temp_dir(), 'ubsi_exp_') . '.ps1';

        $psBody = <<<'POWERSHELL'
param([string]$XlsPath, [string]$CsvPath)
$excel = New-Object -ComObject Excel.Application
$excel.Visible = $false
$excel.DisplayAlerts = $false
$wb = $null
try {
    $wb = $excel.Workbooks.Open($XlsPath, 0, $true)
    $sheet = $wb.Sheets.Item("Data MHS")
    $ur = $sheet.UsedRange
    $arr = $ur.Value2
    $rows = $ur.Rows.Count
    $cols = $ur.Columns.Count
    $headers = @{}
    for ($c = 1; $c -le $cols; $c++) {
        $h = "$($arr[1, $c])".Trim().ToLower()
        if ($h -ne "" -and -not $headers.ContainsKey($h)) { $headers[$h] = $c }
    }
    $cPrd = if ($headers.ContainsKey("nm_prd")) { $headers["nm_prd"] } else { 2 }
    $cSlta = if ($headers.ContainsKey("asl_slta")) { $headers["asl_slta"] } else { 15 }
    $cKampus = if ($headers.ContainsKey("kd_kampus")) { $headers["kd_kampus"] } else { 26 }
    $cActive = if ($headers.ContainsKey("is_active")) { $headers["is_active"] } else { 36 }

    $sw = New-Object System.IO.StreamWriter($CsvPath, $false, (New-Object System.Text.UTF8Encoding($false)))
    $sw.WriteLine("nm_prd,asl_slta,kd_kampus,is_active")
    $esc = {
        param($v)
        $s = if ($null -eq $v) { "" } else { "$v".Replace("`r", " ").Replace("`n", " ").Trim() }
        if ($s.Contains('"') -or $s.Contains(',')) { return '"' + $s.Replace('"', '""') + '"' }
        return $s
    }
    for ($r = 2; $r -le $rows; $r++) {
        $line = (& $esc $arr[$r, $cPrd]) + "," + (& $esc $arr[$r, $cSlta]) + "," + (& $esc $arr[$r, $cKampus]) + "," + (& $esc $arr[$r, $cActive])
        $sw.WriteLine($line)
    }
    $sw.Close()
} finally {
    if ($wb) { $wb.Close($false) }
    $excel.Quit()
    [System.Runtime.Interopservices.Marshal]::ReleaseComObject($excel) | Out-Null
}
POWERSHELL;

        file_put_contents($psScript, $psBody);
        try {
            $cmd = 'powershell -NoProfile -ExecutionPolicy Bypass -File '
                . escapeshellarg($psScript) . ' -XlsPath '
                . escapeshellarg($xlsPath) . ' -CsvPath '
                . escapeshellarg($tmpCsv);
            $out = [];
            $code = 0;
            exec($cmd . ' 2>&1', $out, $code);
            if ($code !== 0 || ! is_file($tmpCsv)) {
                throw new \RuntimeException('Gagal mengekspor sheet Data MHS dari .xls: ' . implode("\n", $out));
            }

            return $this->parseCsvFile('UBSI', $tmpCsv);
        } finally {
            @unlink($psScript);
            @unlink($tmpCsv);
        }
    }

    /**
     * @return array{total_raw:int,skipped:int,rows:array<int,array{campus_code:string,campus_name_raw:string,school_name_raw:string,school_type:string,city_raw:string}>}
     */
    private function parseCsvFile(string $inst, string $csvPath): array
    {
        $fh = fopen($csvPath, 'rb');
        if ($fh === false) {
            throw new \RuntimeException("Tidak dapat membuka CSV: {$csvPath}");
        }

        $rows = [];
        $totalRaw = 0;
        $skipped = 0;
        $header = fgetcsv($fh);
        $colMap = [];
        if (is_array($header)) {
            foreach ($header as $i => $h) {
                $colMap[strtolower(trim((string) $h))] = $i;
            }
        }

        while (($cols = fgetcsv($fh)) !== false) {
            if ($cols === [null] || $cols === []) {
                continue;
            }
            $totalRaw++;
            if ($inst === 'UBSI') {
                $nmPrd = trim((string) ($cols[$colMap['nm_prd'] ?? 0] ?? ''));
                $schoolRaw = trim((string) ($cols[$colMap['asl_slta'] ?? 1] ?? ''));
                $kdKampus = strtoupper(trim((string) ($cols[$colMap['kd_kampus'] ?? 2] ?? '')));
                $isActive = trim((string) ($cols[$colMap['is_active'] ?? 3] ?? ''));

                if ($isActive !== '1' || stripos($nmPrd, 'undur diri') !== false || $this->isObviousNonSlta($schoolRaw)) {
                    $skipped++;
                    continue;
                }

                $rows[] = [
                    'campus_code' => $kdKampus,
                    'campus_name_raw' => '',
                    'school_name_raw' => $schoolRaw,
                    'school_type' => $this->normalizeTypeToken('', $schoolRaw),
                    'city_raw' => '',
                ];
            } else {
                $campusRaw = trim((string) ($cols[$colMap['kampus'] ?? 0] ?? ''));
                $schoolRaw = trim((string) ($cols[$colMap['asal sekolah'] ?? 1] ?? ''));
                $jenisRaw = trim((string) ($cols[$colMap['jenis slta/pt'] ?? 2] ?? ''));
                $kotaRaw = trim((string) ($cols[$colMap['kota asal sekolah'] ?? 3] ?? ''));

                if (! $this->isAllowedSltaType($jenisRaw) || $schoolRaw === '' || $this->isObviousNonSlta($schoolRaw)) {
                    $skipped++;
                    continue;
                }

                $rows[] = [
                    'campus_code' => '',
                    'campus_name_raw' => $campusRaw,
                    'school_name_raw' => $schoolRaw,
                    'school_type' => $this->normalizeTypeToken($jenisRaw, $schoolRaw),
                    'city_raw' => $kotaRaw,
                ];
            }
        }
        fclose($fh);

        return ['total_raw' => $totalRaw, 'skipped' => $skipped, 'rows' => $rows];
    }

    /**
     * @return array{total_raw:int,skipped:int,rows:array<int,array{campus_code:string,campus_name_raw:string,school_name_raw:string,school_type:string,city_raw:string}>}
     */
    private function parseStandardXlsx(string $xlsxPath): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($xlsxPath) !== true) {
            throw new \RuntimeException("Gagal membuka file XLSX: {$xlsxPath}");
        }

        try {
            $shared = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml !== false) {
                $xml = @simplexml_load_string($ssXml);
                if ($xml) {
                    foreach ($xml->si as $si) {
                        $t = '';
                        if (isset($si->t)) {
                            $t = (string) $si->t;
                        } elseif (isset($si->r)) {
                            foreach ($si->r as $r) {
                                $t .= (string) $r->t;
                            }
                        }
                        $shared[] = $t;
                    }
                }
            }

            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXml === false) {
                throw new \RuntimeException("sheet1.xml tidak ditemukan di {$xlsxPath}");
            }

            $sx = @simplexml_load_string($sheetXml);
            if (! $sx || ! isset($sx->sheetData->row)) {
                throw new \RuntimeException("Format sheet1.xml tidak valid di {$xlsxPath}");
            }

            $headerRowNum = null;
            $colMap = ['kampus' => 'K', 'school' => 'P', 'jenis' => 'Q', 'city' => 'R'];
            $rows = [];
            $totalRaw = 0;
            $skipped = 0;

            foreach ($sx->sheetData->row as $rowNode) {
                $rNum = (int) $rowNode['r'];
                $vals = [];
                foreach ($rowNode->c as $c) {
                    $col = preg_replace('/\d+/', '', (string) $c['r']) ?: '';
                    $type = (string) $c['t'];
                    $v = '';
                    if ($type === 'inlineStr' && isset($c->is->t)) {
                        $v = (string) $c->is->t;
                    } elseif (isset($c->v)) {
                        $v = (string) $c->v;
                        if ($type === 's' && is_numeric($v)) {
                            $v = $shared[(int) $v] ?? '';
                        }
                    }
                    $vals[$col] = trim($v);
                }

                if ($headerRowNum === null) {
                    if ($rNum <= 15) {
                        foreach ($vals as $cLetter => $hText) {
                            $hl = strtolower($hText);
                            if ($hl === 'asal sekolah') {
                                $colMap['school'] = $cLetter;
                                $headerRowNum = $rNum;
                            } elseif ($hl === 'kampus') {
                                $colMap['kampus'] = $cLetter;
                            } elseif (str_contains($hl, 'jenis slta')) {
                                $colMap['jenis'] = $cLetter;
                            } elseif (str_contains($hl, 'kota asal sekolah')) {
                                $colMap['city'] = $cLetter;
                            }
                        }
                    }
                    continue;
                }

                $campusRaw = trim((string) ($vals[$colMap['kampus']] ?? ''));
                $schoolRaw = trim((string) ($vals[$colMap['school']] ?? ''));
                $jenisRaw = trim((string) ($vals[$colMap['jenis']] ?? ''));
                $kotaRaw = trim((string) ($vals[$colMap['city']] ?? ''));

                if ($campusRaw === '' && $schoolRaw === '' && $jenisRaw === '') {
                    continue;
                }

                $totalRaw++;
                if (! $this->isAllowedSltaType($jenisRaw) || $schoolRaw === '' || $this->isObviousNonSlta($schoolRaw)) {
                    $skipped++;
                    continue;
                }

                $rows[] = [
                    'campus_code' => '',
                    'campus_name_raw' => $campusRaw,
                    'school_name_raw' => $schoolRaw,
                    'school_type' => $this->normalizeTypeToken($jenisRaw, $schoolRaw),
                    'city_raw' => $kotaRaw,
                ];
            }

            return ['total_raw' => $totalRaw, 'skipped' => $skipped, 'rows' => $rows];
        } finally {
            $zip->close();
        }
    }

    private function isAllowedSltaType(string $jenisRaw): bool
    {
        $u = strtoupper(trim($jenisRaw));
        return in_array($u, ['SMA', 'SMK', 'MADRASAH ALIYAH', 'MA', 'STM', 'SMEA', 'SLTA'], true);
    }

    private function isObviousNonSlta(string $schoolRaw): bool
    {
        $u = strtoupper(trim(preg_replace('/\s+/', ' ', $schoolRaw) ?? $schoolRaw));
        if ($u === '' || $u === '-' || $u === '\N') {
            return true;
        }

        $blockedPrefixes = [
            'UNIVERSITAS', 'INSTITUT', 'POLITEKNIK', 'STIE ', 'STMIK ', 'STIKOM ', 'AKADEMI ',
            'SEKOLAH TINGGI', 'PKBM', 'PAKET C', 'HOMESCHOOL', 'SMP ', 'SMPN', 'MTS ', 'MTSN',
            'SD ', 'SDN', 'MADRASAH TSANAWIYAH', 'MADRASAH IBTIDAIYAH',
        ];
        foreach ($blockedPrefixes as $prefix) {
            if (str_starts_with($u, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int,array<string,mixed>> $campusDirectory
     * @return array<string,mixed>|null
     */
    private function resolveTargetCampus(string $inst, string $campusCode, string $campusNameRaw, array $campusDirectory): ?array
    {
        $sameInstCampuses = array_values(array_filter(
            $campusDirectory,
            static fn (array $c): bool => ($c['institution'] ?? '') === $inst
        ));

        if ($inst === 'CYBER') {
            return $sameInstCampuses[0] ?? null;
        }

        $codeU = strtoupper(trim($campusCode));
        if ($codeU !== '') {
            foreach ($sameInstCampuses as $c) {
                $codes = preg_split('/[\/,\s]+/', (string) ($c['campus_code'] ?? '')) ?: [];
                if (in_array($codeU, $codes, true)) {
                    return $c;
                }
            }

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
                foreach ($sameInstCampuses as $c) {
                    $cn = strtoupper($c['name']);
                    if ($codeU === 'H1' && str_contains($cn, 'CILEBUT')) {
                        continue;
                    }
                    if (str_contains($cn, $needle)) {
                        return $c;
                    }
                }
                if ($codeU === 'E1') {
                    foreach ($sameInstCampuses as $c) {
                        if (str_contains(strtoupper($c['name']), 'BEKASI')) {
                            return $c;
                        }
                    }
                }
            }
        }

        $rawU = strtoupper(trim($campusNameRaw));
        if ($rawU !== '') {
            foreach (['MARGONDA', 'JATIWARINGIN', 'RAWAMANGUN'] as $kw) {
                if (str_contains($rawU, $kw)) {
                    foreach ($sameInstCampuses as $c) {
                        if (str_contains(strtoupper($c['name']), $kw)) {
                            return $c;
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed>|null $campusMeta
     * @return array{npsn:?string,matched_name:?string,confidence:string,school_type:?string,city:?string}
     */
    private function matchSchool(string $rawName, string $rawType, string $rawCity, ?array $campusMeta): array
    {
        $campusId = (int) ($campusMeta['id'] ?? 0);
        $cacheKey = strtoupper(trim($rawName)) . '|' . $rawType . '|' . strtoupper(trim($rawCity)) . '|' . $campusId;
        if (isset($this->matchMemo[$cacheKey])) {
            return $this->matchMemo[$cacheKey];
        }

        $normName = $this->normalizeSchoolName($rawName);
        if ($normName === '') {
            return $this->matchMemo[$cacheKey] = [
                'npsn' => null,
                'matched_name' => null,
                'confidence' => 'unmatched',
                'school_type' => $rawType !== '' ? $rawType : null,
                'city' => $rawCity !== '' ? $rawCity : null,
            ];
        }

        $strippedInput = $this->stripTrailingCityTokens($normName);
        $detectedCity = $rawCity !== ''
            ? SchoolMapGeoService::normalizeCityKey($rawCity)
            : $this->extractCityHintFromName($normName);
        $type = $this->normalizeTypeToken($rawType, $rawName);

        // Layer 1: Exact normalized name or name+city match
        $candidates = $this->idxFull[$normName] ?? [];
        if ($candidates === [] && $detectedCity !== '') {
            $candidates = $this->idxWithCity[$normName . ' ' . $detectedCity] ?? [];
        }
        if ($candidates !== []) {
            $best = $this->pickBestCandidate($candidates, $detectedCity, $type, $campusMeta);
            if ($best !== null) {
                return $this->matchMemo[$cacheKey] = [
                    'npsn' => $best['npsn'],
                    'matched_name' => $best['name'],
                    'confidence' => 'exact',
                    'school_type' => $best['type'] ?: ($type ?: null),
                    'city' => $best['city_raw'] !== '' ? $best['city_raw'] : ($rawCity ?: null),
                ];
            }
        }

        // Layer 2: Normalized name after stripping trailing city tokens (requires city/coverage/proximity corroboration)
        $strippedCandidates = $this->idxStripped[$strippedInput] ?? [];
        if ($strippedCandidates === [] && $strippedInput !== $normName) {
            $strippedCandidates = $this->idxFull[$strippedInput] ?? [];
        }
        if ($strippedCandidates !== []) {
            $best = $this->pickBestCandidate($strippedCandidates, $detectedCity, $type, $campusMeta, true);
            if ($best !== null) {
                return $this->matchMemo[$cacheKey] = [
                    'npsn' => $best['npsn'],
                    'matched_name' => $best['name'],
                    'confidence' => 'normalized',
                    'school_type' => $best['type'] ?: ($type ?: null),
                    'city' => $best['city_raw'] !== '' ? $best['city_raw'] : ($rawCity ?: null),
                ];
            }
        }

        // Layer 3: Bounded fuzzy match within relevant city + same school type + identical numeric tokens
        $searchCities = [];
        if ($detectedCity !== '') {
            $searchCities[$detectedCity] = true;
        }
        foreach (($campusMeta['coverage_city_keys'] ?? []) as $ck => $_) {
            $searchCities[$ck] = true;
        }

        if ($searchCities !== [] && $type !== '') {
            $inputNums = $this->extractNumericTokens($strippedInput);
            $bestFuzzy = null;
            $bestFuzzyScore = 0.0;

            foreach ($searchCities as $ck => $_) {
                foreach ($this->idxByCityType[$ck . '|' . $type] ?? [] as $cand) {
                    $candStripped = $this->stripTrailingCityTokens($cand['norm_name']);
                    if ($this->extractNumericTokens($candStripped) !== $inputNums) {
                        continue;
                    }
                    $pct = 0.0;
                    similar_text($strippedInput, $candStripped, $pct);
                    if ($pct >= 88.0) {
                        $geoBoost = ($detectedCity !== '' && $cand['city_key'] === $detectedCity) ? 5.0 : 0.0;
                        $combined = $pct + $geoBoost;
                        if ($combined > $bestFuzzyScore) {
                            $bestFuzzyScore = $combined;
                            $bestFuzzy = $cand;
                        }
                    }
                }
            }

            if ($bestFuzzy !== null) {
                return $this->matchMemo[$cacheKey] = [
                    'npsn' => $bestFuzzy['npsn'],
                    'matched_name' => $bestFuzzy['name'],
                    'confidence' => 'fuzzy',
                    'school_type' => $bestFuzzy['type'] ?: $type,
                    'city' => $bestFuzzy['city_raw'] !== '' ? $bestFuzzy['city_raw'] : ($rawCity ?: null),
                ];
            }
        }

        return $this->matchMemo[$cacheKey] = [
            'npsn' => null,
            'matched_name' => null,
            'confidence' => 'unmatched',
            'school_type' => $type !== '' ? $type : null,
            'city' => $rawCity !== '' ? $rawCity : null,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $candidates
     * @param array<string,mixed>|null $campusMeta
     * @return array<string,mixed>|null
     */
    private function pickBestCandidate(
        array $candidates,
        string $detectedCity,
        string $type,
        ?array $campusMeta,
        bool $requireGeoCorroboration = false
    ): ?array {
        $best = null;
        $bestScore = -999999.0;
        $bestHasCorroboration = false;

        $covCities = $campusMeta['coverage_city_keys'] ?? [];
        $cLat = $campusMeta['lat'] ?? null;
        $cLng = $campusMeta['lng'] ?? null;

        foreach ($candidates as $cand) {
            $score = 0.0;
            $hasCorroboration = count($candidates) === 1 && $detectedCity === '';

            if ($detectedCity !== '' && $cand['city_key'] === $detectedCity) {
                $score += 100.0;
                $hasCorroboration = true;
            } elseif ($detectedCity !== '' && str_contains($detectedCity, 'JAKARTA') && str_contains($cand['city_key'], 'JAKARTA')) {
                $score += 65.0;
                $hasCorroboration = true;
            }

            if ($cand['city_key'] !== '' && isset($covCities[$cand['city_key']])) {
                $score += 40.0;
                $hasCorroboration = true;
            }

            if ($cLat !== null && $cLng !== null && $cand['lat'] !== null && $cand['lng'] !== null) {
                $distKm = SchoolMapGeoService::haversineKm($cLat, $cLng, $cand['lat'], $cand['lng']);
                if ($distKm <= 30.0) {
                    $score += 35.0;
                    $hasCorroboration = true;
                } elseif ($distKm <= 80.0) {
                    $score += 15.0;
                    $hasCorroboration = true;
                } else {
                    $score -= min(25.0, $distKm / 100.0);
                }
            }

            if ($type !== '' && $cand['type'] === $type) {
                $score += 20.0;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $cand;
                $bestHasCorroboration = $hasCorroboration;
            }
        }

        if ($requireGeoCorroboration && ! $bestHasCorroboration) {
            return null;
        }

        return $best;
    }

    private function normalizeSchoolName(string $name): string
    {
        $s = strtoupper(trim($name));
        if ($s === '' || $s === '-' || $s === '\N') {
            return '';
        }

        $s = preg_replace('/[^A-Z0-9\s]/u', ' ', $s) ?? $s;
        $s = preg_replace('/\s+/', ' ', $s) ?? $s;
        $s = trim($s);

        $typos = [
            '/\bMUHAMADIYAH\b/' => 'MUHAMMADIYAH',
            '/\bMUHAMADIYYAH\b/' => 'MUHAMMADIYAH',
            '/\bKRISTEM\b/' => 'KRISTEN',
            '/\bKTISTEN\b/' => 'KRISTEN',
            '/\bNEGRI\b/' => 'NEGERI',
            '/\bINFORMATIKA\b/' => 'INFORMATIKA',
        ];
        $s = preg_replace(array_keys($typos), array_values($typos), $s) ?? $s;

        // Normalize school stage/status prefixes
        $patterns = [
            '/^(SMA|SMU)\s+(NEGERI|N)\b/' => 'SMAN',
            '/^SMUN\b/' => 'SMAN',
            '/^(SMK|STM)\s+(NEGERI|N)\b/' => 'SMKN',
            '/^STMN\b/' => 'SMKN',
            '/^(MA|MADRASAH\s+ALIYAH)\s+(NEGERI|N)\b/' => 'MAN',
            '/^SMAS\b|^SMA\s+SWASTA\b|^SMU\s+SWASTA\b|^SMU\b/' => 'SMA',
            '/^SMKS\b|^SMK\s+SWASTA\b|^STM\s+SWASTA\b|^STM\b/' => 'SMK',
            '/^MAS\b|^MA\s+SWASTA\b|^MADRASAH\s+ALIYAH\b/' => 'MA',
        ];
        $s = preg_replace(array_keys($patterns), array_values($patterns), $s) ?? $s;

        // Normalize leading zeros in numbers (e.g. "SMKN 01" -> "SMKN 1")
        $s = preg_replace('/\b0+(\d+)\b/', '$1', $s) ?? $s;
        $s = preg_replace('/\s+/', ' ', $s) ?? $s;

        return trim($s);
    }

    private function normalizeTypeToken(string $jenisRaw, string $schoolName): string
    {
        $u = strtoupper(trim($jenisRaw));
        if (str_contains($u, 'SMK') || $u === 'STM' || $u === 'SMEA') {
            return 'SMK';
        }
        if (str_contains($u, 'SMA')) {
            return 'SMA';
        }
        if (str_contains($u, 'MADRASAH ALIYAH') || $u === 'MA') {
            return 'MA';
        }

        $su = strtoupper(trim($schoolName));
        if (preg_match('/^(SMK|SMKN|SMKS|STM|STMN)\b/', $su) === 1) {
            return 'SMK';
        }
        if (preg_match('/^(SMA|SMAN|SMAS|SMU|SMUN)\b/', $su) === 1) {
            return 'SMA';
        }
        if (preg_match('/^(MA|MAN|MAS|MADRASAH\s+ALIYAH)\b/', $su) === 1) {
            return 'MA';
        }

        return '';
    }

    private function stripTrailingCityTokens(string $normName): string
    {
        $parts = explode(' ', trim($normName));
        if (count($parts) <= 2) {
            return $normName;
        }

        for ($len = 2; $len >= 1; $len--) {
            if (count($parts) <= $len + 1) {
                continue;
            }
            $tail = implode(' ', array_slice($parts, -$len));
            if (isset($this->knownCityTokens[$tail])) {
                return implode(' ', array_slice($parts, 0, -$len));
            }
        }

        return $normName;
    }

    private function extractCityHintFromName(string $normName): string
    {
        $parts = explode(' ', trim($normName));
        for ($len = 2; $len >= 1; $len--) {
            if (count($parts) < $len + 1) {
                continue;
            }
            $tail = implode(' ', array_slice($parts, -$len));
            if (isset($this->knownCityTokens[$tail])) {
                return SchoolMapGeoService::normalizeCityKey($tail);
            }
        }

        return '';
    }

    /**
     * @return array<int,string>
     */
    private function extractNumericTokens(string $s): array
    {
        preg_match_all('/\b\d+\b/', $s, $m);
        return $m[0] ?? [];
    }
}
