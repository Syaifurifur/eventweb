<?php

namespace App\Libraries;

use Config\Gemini;
use RuntimeException;

class PmbPdfParserService
{
    private Gemini $gemini;

    public function __construct(?Gemini $gemini = null)
    {
        $this->gemini = $gemini ?? new Gemini();
    }

    /**
     * Extract structured student rows from an uploaded PDF file.
     * Uses Gemini multimodal PDF extraction when API key is configured, then falls back to pure-PHP PDF stream parsing.
     *
     * @return array<int, array<string, string>>
     */
    public function extractRowsFromPdf(string $filePath): array
    {
        if (! is_file($filePath)) {
            throw new RuntimeException('File PDF yang diunggah tidak ditemukan.');
        }

        $bytes = @file_get_contents($filePath);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('File PDF kosong atau tidak dapat dibaca.');
        }

        if (trim($this->gemini->apiKey) !== '') {
            try {
                $aiRows = $this->parseWithGemini($bytes);
                if (is_array($aiRows) && $aiRows !== []) {
                    return $aiRows;
                }
            } catch (\Throwable $e) {
                // Fall back to deterministic pure-PHP PDF text extraction
            }
        }

        $textLines = $this->extractTextLinesFromPdfBytes($bytes);
        $rows = $this->parseLinesToStudentRows($textLines);
        if ($rows !== []) {
            return $rows;
        }

        throw new RuntimeException(
            'Tidak ada baris data mahasiswa yang dapat diekstrak dari file PDF ini. Pastikan PDF berisi tabel teks (bukan hasil scan gambar tanpa GEMINI_API_KEY) atau unggah file Excel (.xlsx/.csv).'
        );
    }

    /**
     * Tier 1: Extract structured table rows using Gemini native PDF multimodal API.
     *
     * @return array<int, array<string, string>>|null
     */
    private function parseWithGemini(string $pdfBytes): ?array
    {
        if (strlen($pdfBytes) > 15 * 1024 * 1024) {
            return null;
        }

        $prompt = <<<'PROMPT'
Ekstrak seluruh daftar mahasiswa (baik Pendaftar maupun Mahasiswa Baru / Sudah Daftar Ulang) dari dokumen PDF ini menjadi JSON array murni (tanpa markdown).
Setiap elemen array WAJIB berupa objek dengan key string berikut (isi string kosong "" bila tidak ada di PDF):
- "student_name": Nama Mahasiswa
- "school_name": Asal Sekolah (bila tertulis di judul/header atau kolom tabel)
- "npsn": NPSN sekolah (jika ada)
- "kontak": Kontak (No HP / WhatsApp / Email gabungan seperti tertulis)
- "student_phone": Nomor HP/WA (jika terpisah atau diekstrak dari kontak)
- "student_email": Email (jika terpisah atau diekstrak dari kontak)
- "pmb_period": Periode / Klaster PMB (misal "Agustus 2026 - September 2027")
- "kampus_jurusan": Gabungan kolom Kampus/Jurusan bila satu kolom (contoh "UBSI KAMPUS MARGONDA / Sistem Informasi (S1)")
- "campus": Nama/kode kampus bila terpisah
- "kode_ubsi": Kode UBSI bila ada (misal "01", "02")
- "campus_code": Kode Kampus bila ada (misal "D2", "A1")
- "study_program": Program Studi / Jurusan bila terpisah
- "registration_no": Nomor Pendaftaran (jika ada)
- "registered_at": Tanggal Registrasi format YYYY-MM-DD (konversi jika di PDF tertulis DD-MM-YYYY atau DD/MM/YYYY)
- "status": Status tepat seperti di PDF (contoh "Mahasiswa Baru (Daftar Ulang)", "Sudah Daftar Ulang", "Pendaftar (Proses PMB)", dll.)

Kembalikan HANYA JSON array valid.
PROMPT;

        $payload = [
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['text' => $prompt],
                    [
                        'inline_data' => [
                            'mime_type' => 'application/pdf',
                            'data' => base64_encode($pdfBytes),
                        ],
                    ],
                ],
            ]],
            'generationConfig' => [
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
            ],
        ];

        $url = $this->gemini->baseURL . '/models/' . rawurlencode($this->gemini->model) . ':generateContent';
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $this->gemini->apiKey,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 30,
        ]);

        $body = curl_exec($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($body === false || $statusCode < 200 || $statusCode >= 300) {
            return null;
        }

        $decoded = json_decode($body, true);
        $rawText = '';
        foreach (($decoded['candidates'][0]['content']['parts'] ?? []) as $part) {
            $rawText .= (string) ($part['text'] ?? '');
        }
        $rawText = trim($rawText);
        if ($rawText === '') {
            return null;
        }

        $rawText = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $rawText) ?? $rawText;
        $items = json_decode($rawText, true);
        if (! is_array($items)) {
            return null;
        }

        $normalized = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['student_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $normalized[] = $this->emptyRowTemplate([
                'student_name' => $name,
                'school_name' => trim((string) ($item['school_name'] ?? '')),
                'npsn' => trim((string) ($item['npsn'] ?? '')),
                'kontak' => trim((string) ($item['kontak'] ?? '')),
                'student_phone' => trim((string) ($item['student_phone'] ?? '')),
                'student_email' => trim((string) ($item['student_email'] ?? '')),
                'pmb_period' => trim((string) ($item['pmb_period'] ?? '')),
                'kampus_jurusan' => trim((string) ($item['kampus_jurusan'] ?? '')),
                'campus' => trim((string) ($item['campus'] ?? '')),
                'kode_ubsi' => trim((string) ($item['kode_ubsi'] ?? '')),
                'campus_code' => trim((string) ($item['campus_code'] ?? '')),
                'study_program' => trim((string) ($item['study_program'] ?? '')),
                'registration_no' => trim((string) ($item['registration_no'] ?? '')),
                'registered_at' => trim((string) ($item['registered_at'] ?? '')),
                'status' => trim((string) ($item['status'] ?? '')),
            ]);
        }

        return $normalized;
    }

    /**
     * Tier 2: Extract reconstructed text lines from PDF content streams in pure PHP.
     *
     * @return array<int, string>
     */
    public function extractTextLinesFromPdfBytes(string $bytes): array
    {
        $lines = [];
        preg_match_all('/stream\r?\n(.*?)\r?\n?endstream/s', $bytes, $matches);
        $streams = $matches[1] ?? [];

        if ($streams === [] && str_contains($bytes, 'BT') && (str_contains($bytes, 'Tj') || str_contains($bytes, 'TJ'))) {
            $streams = [$bytes];
        }

        foreach ($streams as $streamRaw) {
            $decoded = $this->decodePdfStream($streamRaw);
            if ($decoded === '' || ! str_contains($decoded, 'BT')) {
                continue;
            }

            foreach ($this->parseTextOperatorsFromContentStream($decoded) as $line) {
                $trimmed = trim($line);
                if ($trimmed !== '') {
                    $lines[] = $trimmed;
                }
            }
        }

        return $lines;
    }

    private function decodePdfStream(string $stream): string
    {
        if (str_contains($stream, 'BT') && (str_contains($stream, 'Tj') || str_contains($stream, 'TJ'))) {
            return $stream;
        }

        $trimmed = ltrim($stream, "\r\n");
        foreach (['gzuncompress', 'gzinflate'] as $fn) {
            $out = @$fn($stream);
            if (is_string($out) && $out !== '' && str_contains($out, 'BT')) {
                return $out;
            }
            if ($trimmed !== $stream) {
                $out2 = @$fn($trimmed);
                if (is_string($out2) && $out2 !== '' && str_contains($out2, 'BT')) {
                    return $out2;
                }
            }
        }

        if (strlen($stream) > 2) {
            $out3 = @gzinflate(substr($stream, 2));
            if (is_string($out3) && $out3 !== '' && str_contains($out3, 'BT')) {
                return $out3;
            }
        }

        return '';
    }

    /**
     * Reconstruct lines with column tabs from PDF `BT ... ET` content stream.
     *
     * @return array<int, string>
     */
    private function parseTextOperatorsFromContentStream(string $content): array
    {
        $lines = [];
        if (! preg_match_all('/BT\b(.*?)\bET/s', $content, $btBlocks)) {
            return [];
        }

        foreach ($btBlocks[1] as $block) {
            $tokens = $this->tokenizePdfContent($block);
            $curLine = '';
            $curX = null;
            $curY = null;
            $stack = [];

            $flushLine = static function () use (&$curLine, &$lines): void {
                $clean = trim(preg_replace('/\s{2,}/', "\t", $curLine) ?? $curLine);
                if ($clean !== '') {
                    $lines[] = $clean;
                }
                $curLine = '';
            };

            foreach ($tokens as $tok) {
                if ($tok['type'] === 'op') {
                    $op = $tok['val'];
                    if ($op === 'Tm' && count($stack) >= 6) {
                        $x = (float) ($stack[count($stack) - 2]['val'] ?? 0);
                        $y = (float) ($stack[count($stack) - 1]['val'] ?? 0);
                        if ($curY !== null && abs($y - $curY) > 2.5) {
                            $flushLine();
                        } elseif ($curX !== null && $x > $curX + 8.0 && $curLine !== '') {
                            $curLine .= "\t";
                        }
                        $curX = $x;
                        $curY = $y;
                        $stack = [];
                    } elseif (($op === 'Td' || $op === 'TD') && count($stack) >= 2) {
                        $dx = (float) ($stack[count($stack) - 2]['val'] ?? 0);
                        $dy = (float) ($stack[count($stack) - 1]['val'] ?? 0);
                        if (abs($dy) > 2.5 && $curLine !== '') {
                            $flushLine();
                        } elseif ($dx > 8.0 && $curLine !== '') {
                            $curLine .= "\t";
                        }
                        $curX = ($curX ?? 0.0) + $dx;
                        $curY = ($curY ?? 0.0) + $dy;
                        $stack = [];
                    } elseif ($op === 'T*') {
                        $flushLine();
                        $stack = [];
                    } elseif (($op === 'Tj' || $op === "'" || $op === '"') && $stack !== []) {
                        if ($op === "'" || $op === '"') {
                            $flushLine();
                        }
                        $last = $stack[array_key_last($stack)];
                        if ($last['type'] === 'str') {
                            $curLine .= $last['val'];
                        }
                        $stack = [];
                    } elseif ($op === 'TJ' && $stack !== []) {
                        $last = $stack[array_key_last($stack)];
                        if ($last['type'] === 'arr') {
                            foreach ($last['val'] as $item) {
                                if ($item['type'] === 'str') {
                                    $curLine .= $item['val'];
                                } elseif ($item['type'] === 'num' && (float) $item['val'] < -180 && $curLine !== '' && ! str_ends_with($curLine, ' ')) {
                                    $curLine .= ' ';
                                }
                            }
                        }
                        $stack = [];
                    } else {
                        $stack = [];
                    }
                } else {
                    $stack[] = $tok;
                }
            }

            $flushLine();
        }

        return $lines;
    }

    /**
     * Minimal PDF content-stream tokenizer supporting literals (...), hex strings <...>, arrays [...], numbers, and operators.
     *
     * @return array<int, array<string, mixed>>
     */
    private function tokenizePdfContent(string $src): array
    {
        $tokens = [];
        $len = strlen($src);
        $i = 0;

        while ($i < $len) {
            $ch = $src[$i];
            if ($ch === ' ' || $ch === "\t" || $ch === "\r" || $ch === "\n") {
                $i++;
                continue;
            }
            if ($ch === '%') {
                while ($i < $len && $src[$i] !== "\n" && $src[$i] !== "\r") {
                    $i++;
                }
                continue;
            }
            if ($ch === '(') {
                [$str, $i] = $this->readPdfLiteralString($src, $i, $len);
                $tokens[] = ['type' => 'str', 'val' => $str];
                continue;
            }
            if ($ch === '<' && ($i + 1 < $len && $src[$i + 1] !== '<')) {
                $end = strpos($src, '>', $i + 1);
                if ($end === false) {
                    break;
                }
                $hex = substr($src, $i + 1, $end - $i - 1);
                $tokens[] = ['type' => 'str', 'val' => $this->decodePdfHexString($hex)];
                $i = $end + 1;
                continue;
            }
            if ($ch === '[') {
                $arr = [];
                $i++;
                while ($i < $len && $src[$i] !== ']') {
                    $c = $src[$i];
                    if ($c === ' ' || $c === "\t" || $c === "\r" || $c === "\n") {
                        $i++;
                    } elseif ($c === '(') {
                        [$s, $i] = $this->readPdfLiteralString($src, $i, $len);
                        $arr[] = ['type' => 'str', 'val' => $s];
                    } elseif ($c === '<') {
                        $end = strpos($src, '>', $i + 1);
                        if ($end === false) {
                            $i = $len;
                            break;
                        }
                        $arr[] = ['type' => 'str', 'val' => $this->decodePdfHexString(substr($src, $i + 1, $end - $i - 1))];
                        $i = $end + 1;
                    } elseif ($c === '-' || $c === '+' || $c === '.' || ctype_digit($c)) {
                        $start = $i;
                        $i++;
                        while ($i < $len && (ctype_digit($src[$i]) || $src[$i] === '.')) {
                            $i++;
                        }
                        $arr[] = ['type' => 'num', 'val' => substr($src, $start, $i - $start)];
                    } else {
                        $i++;
                    }
                }
                if ($i < $len && $src[$i] === ']') {
                    $i++;
                }
                $tokens[] = ['type' => 'arr', 'val' => $arr];
                continue;
            }
            if ($ch === '-' || $ch === '+' || $ch === '.' || ctype_digit($ch)) {
                $start = $i;
                $i++;
                while ($i < $len && (ctype_digit($src[$i]) || $src[$i] === '.')) {
                    $i++;
                }
                $tokens[] = ['type' => 'num', 'val' => substr($src, $start, $i - $start)];
                continue;
            }
            if ($ch === "'" || $ch === '"') {
                $tokens[] = ['type' => 'op', 'val' => $ch];
                $i++;
                continue;
            }
            if ($ch === '/') {
                $i++;
                while ($i < $len && ! ctype_space($src[$i]) && ! in_array($src[$i], ['/', '[', ']', '(', ')', '<', '>'], true)) {
                    $i++;
                }
                continue;
            }
            if (ctype_alpha($ch) || $ch === '*') {
                $start = $i;
                $i++;
                while ($i < $len && (ctype_alnum($src[$i]) || $src[$i] === '*')) {
                    $i++;
                }
                $tokens[] = ['type' => 'op', 'val' => substr($src, $start, $i - $start)];
                continue;
            }
            $i++;
        }

        return $tokens;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function readPdfLiteralString(string $src, int $pos, int $len): array
    {
        $i = $pos + 1;
        $depth = 1;
        $out = '';

        while ($i < $len && $depth > 0) {
            $ch = $src[$i];
            if ($ch === '\\' && $i + 1 < $len) {
                $next = $src[$i + 1];
                if ($next === 'n') {
                    $out .= ' ';
                    $i += 2;
                    continue;
                }
                if ($next === 'r' || $next === 't') {
                    $out .= ' ';
                    $i += 2;
                    continue;
                }
                if ($next === 'b' || $next === 'f') {
                    $i += 2;
                    continue;
                }
                if ($next >= '0' && $next <= '7') {
                    $oct = $next;
                    $j = $i + 2;
                    while ($j < $len && strlen($oct) < 3 && $src[$j] >= '0' && $src[$j] <= '7') {
                        $oct .= $src[$j];
                        $j++;
                    }
                    $out .= chr((int) octdec($oct));
                    $i = $j;
                    continue;
                }
                $out .= $next;
                $i += 2;
                continue;
            }

            if ($ch === '(') {
                $depth++;
                $out .= $ch;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth > 0) {
                    $out .= $ch;
                }
            } else {
                $out .= $ch;
            }
            $i++;
        }

        return [$out, $i];
    }

    private function decodePdfHexString(string $hex): string
    {
        $clean = preg_replace('/[^0-9A-Fa-f]/', '', $hex) ?? '';
        if ($clean === '') {
            return '';
        }
        if (strlen($clean) % 2 === 1) {
            $clean .= '0';
        }
        $bin = @hex2bin($clean);
        if (! is_string($bin)) {
            return '';
        }
        if (str_starts_with($bin, "\xFE\xFF")) {
            $utf8 = @mb_convert_encoding(substr($bin, 2), 'UTF-8', 'UTF-16BE');
            return is_string($utf8) ? $utf8 : '';
        }
        return preg_replace('/[^\x20-\x7E\xA0-\xFF\r\n\t]/', '', $bin) ?? '';
    }

    /**
     * Parse reconstructed PDF lines into student row associative arrays.
     *
     * @param  array<int, string>  $lines
     * @return array<int, array<string, string>>
     */
    public function parseLinesToStudentRows(array $lines): array
    {
        if ($lines === []) {
            return [];
        }

        // Split lines into columns (tab or 2+ spaces or pipe)
        $splitRows = [];
        foreach ($lines as $line) {
            $lineClean = trim($line);
            if ($lineClean === '') {
                continue;
            }
            if (str_contains($lineClean, "\t")) {
                $cells = array_map('trim', explode("\t", $lineClean));
            } elseif (str_contains($lineClean, '|')) {
                $cells = array_map('trim', explode('|', trim($lineClean, "| \t")));
            } else {
                $cells = array_map('trim', preg_split('/\s{2,}/', $lineClean) ?: [$lineClean]);
            }
            $cells = array_values(array_filter($cells, static fn (string $c): bool => $c !== ''));
            if ($cells !== []) {
                $splitRows[] = ['raw' => $lineClean, 'cells' => $cells];
            }
        }

        // Locate table header line (multi-column)
        $headerIdx = null;
        $colMap = [];
        foreach ($splitRows as $idx => $r) {
            $cells = $r['cells'];
            if (count($cells) < 3) {
                continue;
            }
            $mapped = $this->mapHeaderCells($cells);
            if (isset($mapped['student_name']) && count($mapped) >= 2) {
                $headerIdx = $idx;
                $colMap = $mapped;
                break;
            }
        }

        $extracted = [];
        if ($headerIdx !== null) {
            for ($i = $headerIdx + 1; $i < count($splitRows); $i++) {
                $cells = $splitRows[$i]['cells'];
                if ($this->isNoiseFooterOrHeaderLine($splitRows[$i]['raw'])) {
                    continue;
                }
                if (count($cells) < 2) {
                    continue;
                }
                $row = $this->mapCellsUsingHeaderMap($cells, $colMap);
                if ($row['student_name'] !== '' && ! ctype_digit($row['student_name'])) {
                    $extracted[] = $row;
                }
            }
        }

        if ($extracted !== []) {
            return $extracted;
        }

        // Heuristic fallback for numbered lines (`1  Ahmad Fauzi ...`)
        foreach ($splitRows as $r) {
            if ($this->isNoiseFooterOrHeaderLine($r['raw'])) {
                continue;
            }
            if (preg_match('/^\d{1,4}[\.\)]?\s+(.+)$/', $r['raw'], $m)) {
                $parsed = $this->parseHeuristicLine($r['cells'], $m[1]);
                if ($parsed !== null) {
                    $extracted[] = $parsed;
                }
            }
        }

        return $extracted;
    }

    /**
     * @param  array<int, string>  $cells
     * @return array<string, int>
     */
    private function mapHeaderCells(array $cells): array
    {
        $map = [];
        foreach ($cells as $idx => $hdr) {
            $clean = preg_replace('/[^a-z0-9_]/', '', str_replace([' ', '/', '-'], '_', strtolower(trim($hdr))));
            if ($clean === 'no' || $clean === 'nomor') {
                $map['no'] = $idx;
            } elseif (str_contains($clean, 'nama_mahasiswa') || str_contains($clean, 'nama_siswa') || $clean === 'nama') {
                $map['student_name'] = $idx;
            } elseif (str_contains($clean, 'asal_sekolah') || str_contains($clean, 'nama_sekolah') || $clean === 'sekolah') {
                $map['school_name'] = $idx;
            } elseif (str_contains($clean, 'npsn')) {
                $map['npsn'] = $idx;
            } elseif ($clean === 'kontak') {
                $map['kontak'] = $idx;
            } elseif (str_contains($clean, 'hp') || str_contains($clean, 'wa') || str_contains($clean, 'telepon')) {
                $map['student_phone'] = $idx;
            } elseif (str_contains($clean, 'email')) {
                $map['student_email'] = $idx;
            } elseif ($clean === 'periode' || str_contains($clean, 'pmb_period') || str_contains($clean, 'klaster')) {
                $map['pmb_period'] = $idx;
            } elseif (str_contains($clean, 'kampus_jurusan') || $clean === 'kampusjurusan' || (str_contains($clean, 'kampus') && str_contains($clean, 'jurusan'))) {
                $map['kampus_jurusan'] = $idx;
            } elseif (str_contains($clean, 'kode_ubsi') || $clean === 'kodeubsi') {
                $map['kode_ubsi'] = $idx;
            } elseif (str_contains($clean, 'kode_kampus') || $clean === 'kodekampus') {
                $map['campus_code'] = $idx;
            } elseif (str_contains($clean, 'kampus') || str_contains($clean, 'campus')) {
                $map['campus'] = $idx;
            } elseif (str_contains($clean, 'prodi') || str_contains($clean, 'program_studi') || str_contains($clean, 'jurusan')) {
                $map['study_program'] = $idx;
            } elseif (str_contains($clean, 'tgl_reg') || $clean === 'tglreg' || str_contains($clean, 'tanggal_reg') || str_contains($clean, 'tanggal_daftar')) {
                $map['registered_at'] = $idx;
            } elseif (str_contains($clean, 'pendaftaran') || str_contains($clean, 'no_pmb') || str_contains($clean, 'no_reg')) {
                $map['registration_no'] = $idx;
            } elseif (str_contains($clean, 'status')) {
                $map['status'] = $idx;
            }
        }

        return $map;
    }

    /**
     * @param  array<int, string>  $cells
     * @param  array<string, int>  $colMap
     * @return array<string, string>
     */
    private function mapCellsUsingHeaderMap(array $cells, array $colMap): array
    {
        $get = static fn (string $k): string => isset($colMap[$k]) ? trim((string) ($cells[$colMap[$k]] ?? '')) : '';

        return $this->emptyRowTemplate([
            'student_name' => $get('student_name'),
            'school_name' => $get('school_name'),
            'npsn' => $get('npsn'),
            'kontak' => $get('kontak'),
            'student_phone' => $get('student_phone'),
            'student_email' => $get('student_email'),
            'pmb_period' => $get('pmb_period'),
            'kampus_jurusan' => $get('kampus_jurusan'),
            'campus' => $get('campus'),
            'kode_ubsi' => $get('kode_ubsi'),
            'campus_code' => $get('campus_code'),
            'study_program' => $get('study_program'),
            'registration_no' => $get('registration_no'),
            'registered_at' => $get('registered_at'),
            'status' => $get('status'),
        ]);
    }

    /**
     * @param  array<int, string>  $cells
     * @return array<string, string>|null
     */
    private function parseHeuristicLine(array $cells, string $bodyAfterNo): ?array
    {
        $work = $cells;
        if ($work !== [] && preg_match('/^\d{1,4}[\.\)]?$/', $work[0])) {
            array_shift($work);
        }
        if ($work === []) {
            return null;
        }

        $name = preg_replace('/^\d{1,4}[\.\)]?\s*/', '', $work[0]) ?? $work[0];
        if (trim($name) === '' || ctype_digit(trim($name))) {
            return null;
        }

        $phone = '';
        $email = '';
        $kontak = '';
        $dateStr = '';
        $status = '';
        $kampusJurusan = '';
        $period = '';

        foreach (array_slice($work, 1) as $cell) {
            if ($dateStr === '' && preg_match('/\b(\d{2}[-/]\d{2}[-/]\d{4}|\d{4}-\d{2}-\d{2})\b/', $cell, $dm)) {
                $dateStr = $dm[1];
                continue;
            }
            if ($status === '' && preg_match('/(daftar ulang|herregistrasi|mahasiswa baru|maba|pendaftar|proses|terdaftar|belum daftar)/i', $cell)) {
                $status = $cell;
                continue;
            }
            if ($kontak === '' && (preg_match('/(08\d{6,13}|628\d{6,13})/', $cell) || str_contains($cell, '@'))) {
                $kontak = $cell;
                if (preg_match('/(08\d{6,13}|628\d{6,13})/', $cell, $pm)) {
                    $phone = $pm[1];
                }
                if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $cell, $em)) {
                    $email = $em[0];
                }
                continue;
            }
            if ($period === '' && preg_match('/(202\d\s*[-–]\s*202\d|januari|februari|maret|april|mei|juni|juli|agustus|september|oktober|november|desember)/i', $cell)) {
                $period = $cell;
                continue;
            }
            if ($kampusJurusan === '' && (str_contains($cell, '/') || preg_match('/(ubsi|unm|cyber|informatika|manajemen|akuntansi|komputer|sistem)/i', $cell))) {
                $kampusJurusan = $cell;
            }
        }

        return $this->emptyRowTemplate([
            'student_name' => trim($name),
            'kontak' => $kontak,
            'student_phone' => $phone,
            'student_email' => $email,
            'pmb_period' => $period,
            'kampus_jurusan' => $kampusJurusan,
            'registered_at' => $dateStr,
            'status' => $status,
        ]);
    }

    private function isNoiseFooterOrHeaderLine(string $raw): bool
    {
        $low = strtolower(trim($raw));
        if ($low === '') {
            return true;
        }
        return str_starts_with($low, 'total:')
            || str_starts_with($low, 'halaman ')
            || str_starts_with($low, 'page ')
            || str_starts_with($low, 'dicetak')
            || str_contains($low, 'eventhub — one campus');
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function emptyRowTemplate(array $overrides = []): array
    {
        return array_merge([
            'student_name' => '',
            'school_name' => '',
            'npsn' => '',
            'kontak' => '',
            'student_phone' => '',
            'student_email' => '',
            'pmb_period' => '',
            'kampus_jurusan' => '',
            'campus' => '',
            'kode_ubsi' => '',
            'campus_code' => '',
            'study_program' => '',
            'registration_no' => '',
            'registered_at' => '',
            'status' => '',
        ], $overrides);
    }
}
