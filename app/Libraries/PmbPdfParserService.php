<?php

namespace App\Libraries;

use Config\Gemini;
use RuntimeException;

class PmbPdfParserService
{
    private Gemini $gemini;
    private ?string $lastGeminiError = null;

    public function __construct(?Gemini $gemini = null)
    {
        $this->gemini = $gemini ?? new Gemini();
    }

    /**
     * Extract structured student rows from an uploaded PDF file.
     * Pipeline:
     * 1. Gemini multimodal PDF extraction (with model fallback chain)
     * 2. pdftotext -layout (if installed) -> deterministic table parser
     * 3. Pure-PHP PDF stream parser (ToUnicode CMap + page-wide X/Y coordinate clustering) -> deterministic table parser
     * 4. Gemini text-fallback (when text lines exist but layout didn't match deterministic columns)
     *
     * @return array<int, array<string, string>>
     */
    public function extractRowsFromPdf(string $filePath): array
    {
        $this->lastGeminiError = null;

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
                $this->lastGeminiError = $e->getMessage();
            }
        }

        $pdftotextLines = $this->extractTextLinesWithPdftotext($filePath);
        if ($pdftotextLines !== []) {
            $rows = $this->parseLinesToStudentRows($pdftotextLines);
            if ($rows !== []) {
                return $rows;
            }
        }

        $phpTextLines = $this->extractTextLinesFromPdfBytes($bytes);
        if ($phpTextLines !== []) {
            $rows = $this->parseLinesToStudentRows($phpTextLines);
            if ($rows !== []) {
                return $rows;
            }
        }

        $bestLines = count($pdftotextLines) >= count($phpTextLines) ? $pdftotextLines : $phpTextLines;
        if (count($bestLines) >= 3 && trim($this->gemini->apiKey) !== '') {
            try {
                $aiTextRows = $this->parseTextLinesWithGemini($bestLines);
                if (is_array($aiTextRows) && $aiTextRows !== []) {
                    return $aiTextRows;
                }
            } catch (\Throwable $e) {
                $this->lastGeminiError = $e->getMessage();
            }
        }

        $lineCount = count($bestLines);
        $diagParts = [];
        if ($lineCount > 0) {
            $diagParts[] = "Terekstrak {$lineCount} baris teks PDF tetapi format kolom tabel tidak terbaca otomatis.";
        } else {
            $diagParts[] = 'Tidak ada baris teks yang dapat diekstrak secara lokal (kemungkinan PDF hasil scan gambar atau font ter-encode khusus).';
        }
        if ($this->lastGeminiError !== null && $this->lastGeminiError !== '') {
            $diagParts[] = 'Gemini API: ' . $this->lastGeminiError . '.';
        } elseif (trim($this->gemini->apiKey) === '') {
            $diagParts[] = 'GEMINI_API_KEY belum dikonfigurasi.';
        }

        throw new RuntimeException(
            'Tidak ada baris data mahasiswa yang dapat diekstrak dari file PDF ini. ' .
            implode(' ', $diagParts) .
            ' Pastikan PDF berisi daftar/tabel mahasiswa atau unggah file Excel (.xlsx/.csv).'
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
            $this->lastGeminiError = 'Ukuran PDF melebihi 15 MB untuk pengiriman multimodal langsung.';
            return null;
        }

        $prompt = $this->buildGeminiExtractionPrompt() . "\n\nEkstrak data dari dokumen PDF terlampir di seluruh halaman.";

        $parts = [
            ['text' => $prompt],
            [
                'inline_data' => [
                    'mime_type' => 'application/pdf',
                    'data' => base64_encode($pdfBytes),
                ],
            ],
        ];

        return $this->callGeminiForStudentRows($parts);
    }

    /**
     * Tier 2.5: Fallback to Gemini text extraction when deterministic parser fails on extracted text lines.
     *
     * @param  array<int, string>  $textLines
     * @return array<int, array<string, string>>|null
     */
    private function parseTextLinesWithGemini(array $textLines): ?array
    {
        $joined = implode("\n", array_slice($textLines, 0, 1200));
        if (strlen($joined) > 120000) {
            $joined = substr($joined, 0, 120000);
        }

        $prompt = $this->buildGeminiExtractionPrompt() . "\n\nBerikut hasil ekstraksi teks dari PDF:\n---\n" . $joined . "\n---";

        return $this->callGeminiForStudentRows([['text' => $prompt]]);
    }

    private function buildGeminiExtractionPrompt(): string
    {
        return <<<'PROMPT'
Ekstrak seluruh daftar mahasiswa (baik Pendaftar maupun Mahasiswa Baru / Sudah Daftar Ulang) dari seluruh halaman dokumen ini menjadi JSON array murni.
Aturan penting:
1. Jika nama asal sekolah atau NPSN tertulis pada judul/header dokumen (bukan sebagai kolom per baris), salin nama sekolah dan NPSN tersebut ke field "school_name" dan "npsn" di SETIAP baris mahasiswa.
2. Kenali variasi nama kolom PMB Indonesia seperti: No, No. Daftar/NIM/No PMB, Nama / Nama Mahasiswa / Nama Siswa, Asal Sekolah / Sekolah, NPSN, Kontak / HP / WA / Telp / Email, Periode / Gelombang / Klaster, Kampus/Jurusan, Kampus / Kode Kampus / Kode UBSI, Prodi / Jurusan / Program Studi, Tgl.Reg / Tanggal Daftar, Status / Keterangan.
3. Setiap elemen array WAJIB berupa objek dengan key string berikut (isi "" bila tidak ada):
- "student_name": Nama Mahasiswa (wajib non-kosong)
- "school_name": Asal Sekolah
- "npsn": NPSN sekolah (angka 8 digit jika ada)
- "kontak": Kontak gabungan seperti tertulis
- "student_phone": Nomor HP/WA
- "student_email": Email
- "pmb_period": Periode / Klaster / Gelombang PMB (misal "Agustus 2026 - September 2027")
- "kampus_jurusan": Gabungan kolom Kampus/Jurusan bila satu kolom (contoh "UBSI KAMPUS MARGONDA / Sistem Informasi (S1)")
- "campus": Nama/kode kampus bila terpisah
- "kode_ubsi": Kode UBSI bila ada (misal "01", "02")
- "campus_code": Kode Kampus bila ada (misal "D2", "A1")
- "study_program": Program Studi / Jurusan bila terpisah
- "registration_no": Nomor Pendaftaran / NIM
- "registered_at": Tanggal Registrasi format YYYY-MM-DD (konversi DD-MM-YYYY atau DD/MM/YYYY)
- "status": Status tepat seperti di dokumen (contoh "Mahasiswa Baru (Daftar Ulang)", "Sudah Daftar Ulang", "Pendaftar (Proses PMB)", dll.)

Kembalikan HANYA JSON array valid tanpa teks tambahan atau markdown.
PROMPT;
    }

    /**
     * @param  array<int, array<string, mixed>>  $parts
     * @return array<int, array<string, string>>|null
     */
    private function callGeminiForStudentRows(array $parts): ?array
    {
        $models = $this->buildGeminiModelChain();
        $timeout = max(45, min(120, $this->gemini->timeout));

        foreach ($models as $model) {
            $payload = [
                'contents' => [[
                    'role' => 'user',
                    'parts' => $parts,
                ]],
                'generationConfig' => [
                    'temperature' => 0.1,
                    'responseMimeType' => 'application/json',
                ],
            ];

            $url = $this->gemini->baseURL . '/models/' . rawurlencode($model) . ':generateContent';
            $ch = curl_init($url);
            if ($ch === false) {
                $this->lastGeminiError = 'Gagal menginisialisasi cURL ke Gemini.';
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
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => $timeout,
            ]);

            $body = curl_exec($ch);
            $curlErr = curl_error($ch);
            $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($body === false) {
                $this->lastGeminiError = $model . ' cURL error: ' . ($curlErr !== '' ? $curlErr : 'koneksi gagal');
                continue;
            }

            $decoded = json_decode($body, true);
            if ($statusCode >= 400) {
                $apiMsg = trim((string) ($decoded['error']['message'] ?? ''));
                $shortMsg = $apiMsg !== '' ? mb_substr($apiMsg, 0, 140) : 'HTTP ' . $statusCode;
                $this->lastGeminiError = "{$model} HTTP {$statusCode} ({$shortMsg})";
                if ($statusCode === 401 || $statusCode === 403) {
                    return null;
                }
                continue;
            }

            $rawText = '';
            foreach (($decoded['candidates'][0]['content']['parts'] ?? []) as $part) {
                if (! is_array($part) || ! empty($part['thought'])) {
                    continue;
                }
                $rawText .= (string) ($part['text'] ?? '');
            }

            $items = $this->decodeGeminiJsonArray($rawText);
            if ($items === null) {
                $this->lastGeminiError = "{$model} mengembalikan respons non-JSON";
                continue;
            }

            $normalized = $this->normalizeGeminiItems($items);
            if ($normalized !== []) {
                return $normalized;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function buildGeminiModelChain(): array
    {
        $candidates = [
            trim($this->gemini->model),
            'gemini-flash-latest',
            'gemini-3.5-flash-lite',
            'gemini-3.5-flash',
            'gemini-3.8-flash',
        ];

        $unique = [];
        foreach ($candidates as $m) {
            if ($m !== '' && ! in_array($m, $unique, true)) {
                $unique[] = $m;
            }
        }

        return $unique;
    }

    /**
     * @return array<int, mixed>|null
     */
    private function decodeGeminiJsonArray(string $rawText): ?array
    {
        $clean = trim($rawText);
        if ($clean === '') {
            return null;
        }

        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $clean) ?? $clean;
        $clean = trim($clean);

        $decoded = json_decode($clean, true);
        if (! is_array($decoded) && preg_match('/\[[\s\S]*\]/', $clean, $arrMatch)) {
            $decoded = json_decode($arrMatch[0], true);
        }

        if (! is_array($decoded)) {
            return null;
        }

        if (array_is_list($decoded)) {
            return $decoded;
        }

        foreach (['students', 'rows', 'data', 'items'] as $wrapKey) {
            if (isset($decoded[$wrapKey]) && is_array($decoded[$wrapKey])) {
                return array_values($decoded[$wrapKey]);
            }
        }

        if (isset($decoded['student_name'])) {
            return [$decoded];
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, array<string, string>>
     */
    private function normalizeGeminiItems(array $items): array
    {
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
     * @return array<int, string>
     */
    private function extractTextLinesWithPdftotext(string $filePath): array
    {
        if (! function_exists('exec')) {
            return [];
        }

        try {
            $output = [];
            $exitCode = 1;
            @exec('pdftotext -layout ' . escapeshellarg($filePath) . ' - 2>' . (DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null'), $output, $exitCode);
            if ($exitCode !== 0 || ! is_array($output) || $output === []) {
                return [];
            }

            $lines = [];
            foreach ($output as $line) {
                $clean = trim((string) $line);
                if ($clean !== '') {
                    $lines[] = $clean;
                }
            }

            return $lines;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Tier 2: Extract reconstructed text lines from PDF content streams in pure PHP.
     *
     * @return array<int, string>
     */
    public function extractTextLinesFromPdfBytes(string $bytes): array
    {
        $cmap = $this->extractToUnicodeCmapFromPdfBytes($bytes);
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

            foreach ($this->parseTextOperatorsFromContentStream($decoded, $cmap) as $line) {
                $trimmed = trim($line);
                if ($trimmed !== '') {
                    $lines[] = $trimmed;
                }
            }
        }

        return $lines;
    }

    private function decodePdfStreamRaw(string $stream): string
    {
        if (str_contains($stream, 'BT') || str_contains($stream, 'beginbfchar') || str_contains($stream, 'beginbfrange')) {
            return $stream;
        }

        $trimmed = ltrim($stream, "\r\n");
        foreach (['gzuncompress', 'gzinflate'] as $fn) {
            $out = @$fn($stream);
            if (is_string($out) && $out !== '') {
                return $out;
            }
            if ($trimmed !== $stream) {
                $out2 = @$fn($trimmed);
                if (is_string($out2) && $out2 !== '') {
                    return $out2;
                }
            }
        }

        if (strlen($stream) > 2) {
            $out3 = @gzinflate(substr($stream, 2));
            if (is_string($out3) && $out3 !== '') {
                return $out3;
            }
        }

        return '';
    }

    private function decodePdfStream(string $stream): string
    {
        $decoded = $this->decodePdfStreamRaw($stream);
        if ($decoded !== '' && str_contains($decoded, 'BT')) {
            return $decoded;
        }

        return '';
    }

    /**
     * Extract ToUnicode CMap glyph-to-UTF8 mappings across all PDF streams.
     *
     * @return array<string, string>
     */
    private function extractToUnicodeCmapFromPdfBytes(string $bytes): array
    {
        $cmap = [];
        preg_match_all('/stream\r?\n(.*?)\r?\n?endstream/s', $bytes, $matches);
        $streams = $matches[1] ?? [];
        if ($streams === [] && (str_contains($bytes, 'beginbfchar') || str_contains($bytes, 'beginbfrange'))) {
            $streams = [$bytes];
        }

        foreach ($streams as $streamRaw) {
            $decoded = $this->decodePdfStreamRaw($streamRaw);
            if ($decoded === '' || (! str_contains($decoded, 'beginbfchar') && ! str_contains($decoded, 'beginbfrange'))) {
                continue;
            }

            if (preg_match_all('/beginbfchar\b(.*?)\bendbfchar/s', $decoded, $bfCharBlocks)) {
                foreach ($bfCharBlocks[1] as $block) {
                    if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $pairs, PREG_SET_ORDER)) {
                        foreach ($pairs as $pair) {
                            $src = strtoupper($pair[1]);
                            $txt = $this->unicodeHexToUtf8($pair[2]);
                            if ($txt !== '') {
                                $cmap[$src] = $txt;
                            }
                        }
                    }
                }
            }

            if (preg_match_all('/beginbfrange\b(.*?)\bendbfrange/s', $decoded, $bfRangeBlocks)) {
                foreach ($bfRangeBlocks[1] as $block) {
                    if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(?:\[(.*?)\]|<([0-9A-Fa-f]+)>)/s', $block, $ranges, PREG_SET_ORDER)) {
                        foreach ($ranges as $r) {
                            $startHex = strtoupper($r[1]);
                            $width = strlen($startHex);
                            $start = (int) hexdec($startHex);
                            $end = (int) hexdec($r[2]);
                            if ($end < $start || ($end - $start) > 4096) {
                                continue;
                            }

                            if (! empty($r[3])) {
                                preg_match_all('/<([0-9A-Fa-f]+)>/', $r[3], $arrHexes);
                                $idx = 0;
                                for ($code = $start; $code <= $end; $code++, $idx++) {
                                    if (! isset($arrHexes[1][$idx])) {
                                        break;
                                    }
                                    $srcKey = str_pad(strtoupper(dechex($code)), $width, '0', STR_PAD_LEFT);
                                    $txt = $this->unicodeHexToUtf8($arrHexes[1][$idx]);
                                    if ($txt !== '') {
                                        $cmap[$srcKey] = $txt;
                                    }
                                }
                            } elseif (! empty($r[4])) {
                                $dstBaseHex = $r[4];
                                $dstBaseVal = (int) hexdec($dstBaseHex);
                                $dstWidth = max(4, strlen($dstBaseHex));
                                for ($offset = 0; $start + $offset <= $end; $offset++) {
                                    $srcKey = str_pad(strtoupper(dechex($start + $offset)), $width, '0', STR_PAD_LEFT);
                                    $dstHex = str_pad(strtoupper(dechex($dstBaseVal + $offset)), $dstWidth, '0', STR_PAD_LEFT);
                                    $txt = $this->unicodeHexToUtf8($dstHex);
                                    if ($txt !== '') {
                                        $cmap[$srcKey] = $txt;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        return $cmap;
    }

    private function unicodeHexToUtf8(string $hex): string
    {
        $clean = preg_replace('/[^0-9A-Fa-f]/', '', $hex) ?? '';
        if ($clean === '') {
            return '';
        }
        if (strlen($clean) % 2 === 1) {
            $clean = '0' . $clean;
        }
        $bin = @hex2bin($clean);
        if (! is_string($bin) || $bin === '') {
            return '';
        }

        if (strlen($bin) === 1) {
            $ord = ord($bin);
            return ($ord >= 0x20 && $ord <= 0x7E) ? $bin : '';
        }

        $utf8 = @mb_convert_encoding($bin, 'UTF-8', 'UTF-16BE');
        if (! is_string($utf8) || $utf8 === '') {
            return '';
        }

        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $utf8) ?? '';
    }

    /**
     * Reconstruct lines across ALL `BT ... ET` blocks using page-wide (X, Y) clustering.
     *
     * @param  array<string, string>  $cmap
     * @return array<int, string>
     */
    private function parseTextOperatorsFromContentStream(string $content, array $cmap = []): array
    {
        if (! preg_match_all('/BT\b(.*?)\bET/s', $content, $btBlocks)) {
            return [];
        }

        $positionedFragments = [];
        $fallbackLines = [];
        $hasPositionedOps = false;
        $seq = 0;

        foreach ($btBlocks[1] as $block) {
            $tokens = $this->tokenizePdfContent($block, $cmap);
            $lineX = 0.0;
            $lineY = 0.0;
            $curX = 0.0;
            $curY = 0.0;
            $blockPositioned = false;
            $curLine = '';
            $stack = [];

            $flushFallback = static function () use (&$curLine, &$fallbackLines): void {
                $clean = trim(preg_replace('/\s{2,}/', "\t", $curLine) ?? $curLine);
                if ($clean !== '') {
                    $fallbackLines[] = $clean;
                }
                $curLine = '';
            };

            $pushFragment = static function (string $txt, float $fx, float $fy) use (&$positionedFragments, &$seq): void {
                $clean = trim($txt);
                if ($clean !== '') {
                    $positionedFragments[] = [
                        'x' => $fx,
                        'y' => $fy,
                        'text' => $clean,
                        'seq' => $seq++,
                    ];
                }
            };

            foreach ($tokens as $tok) {
                if ($tok['type'] === 'op') {
                    $op = $tok['val'];
                    if ($op === 'Tm' && count($stack) >= 6) {
                        $x = (float) ($stack[count($stack) - 2]['val'] ?? 0);
                        $y = (float) ($stack[count($stack) - 1]['val'] ?? 0);
                        if ($curLine !== '') {
                            $pushFragment($curLine, $curX, $curY);
                            if (abs($y - $curY) > 2.5) {
                                $flushFallback();
                            } elseif ($x > $curX + 8.0) {
                                $curLine .= "\t";
                            }
                            $curLine = '';
                        }
                        $lineX = $x;
                        $lineY = $y;
                        $curX = $x;
                        $curY = $y;
                        $blockPositioned = true;
                        $hasPositionedOps = true;
                        $stack = [];
                    } elseif (($op === 'Td' || $op === 'TD') && count($stack) >= 2) {
                        $dx = (float) ($stack[count($stack) - 2]['val'] ?? 0);
                        $dy = (float) ($stack[count($stack) - 1]['val'] ?? 0);
                        if ($curLine !== '') {
                            $pushFragment($curLine, $curX, $curY);
                            if (abs($dy) > 2.5) {
                                $flushFallback();
                            } elseif ($dx > 8.0) {
                                $curLine .= "\t";
                            }
                            $curLine = '';
                        }
                        $lineX += $dx;
                        $lineY += $dy;
                        $curX = $lineX;
                        $curY = $lineY;
                        $blockPositioned = true;
                        $hasPositionedOps = true;
                        $stack = [];
                    } elseif ($op === 'T*') {
                        if ($curLine !== '') {
                            $pushFragment($curLine, $curX, $curY);
                            $flushFallback();
                            $curLine = '';
                        }
                        $lineY -= 12.0;
                        $curX = $lineX;
                        $curY = $lineY;
                        $stack = [];
                    } elseif (($op === 'Tj' || $op === "'" || $op === '"') && $stack !== []) {
                        if ($op === "'" || $op === '"') {
                            if ($curLine !== '') {
                                $pushFragment($curLine, $curX, $curY);
                                $flushFallback();
                                $curLine = '';
                            }
                            $lineY -= 12.0;
                            $curX = $lineX;
                            $curY = $lineY;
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

            if ($curLine !== '') {
                if ($blockPositioned) {
                    $pushFragment($curLine, $curX, $curY);
                } else {
                    $flushFallback();
                }
            }
        }

        if (! $hasPositionedOps || $positionedFragments === []) {
            return $fallbackLines;
        }

        // Cluster fragments into rows by Y coordinate (tolerance 3.5 pt)
        usort($positionedFragments, static fn (array $a, array $b): int => ($b['y'] <=> $a['y']) ?: ($a['x'] <=> $b['x']) ?: ($a['seq'] <=> $b['seq']));

        $rows = [];
        foreach ($positionedFragments as $frag) {
            $placed = false;
            for ($rIdx = count($rows) - 1; $rIdx >= 0; $rIdx--) {
                if (abs($rows[$rIdx]['y'] - $frag['y']) <= 3.5) {
                    $rows[$rIdx]['items'][] = $frag;
                    $placed = true;
                    break;
                }
                if ($rows[$rIdx]['y'] - $frag['y'] > 3.5) {
                    break;
                }
            }
            if (! $placed) {
                $rows[] = ['y' => $frag['y'], 'items' => [$frag]];
            }
        }

        $lines = [];
        foreach ($rows as $row) {
            $items = $row['items'];
            usort($items, static fn (array $a, array $b): int => ($a['x'] <=> $b['x']) ?: ($a['seq'] <=> $b['seq']));

            $lineOut = '';
            $prevX = null;
            $prevText = '';
            foreach ($items as $item) {
                $txt = $item['text'];
                if ($lineOut === '') {
                    $lineOut = $txt;
                } else {
                    $rawGap = $item['x'] - ($prevX ?? 0.0);
                    $estEnd = ($prevX ?? 0.0) + (mb_strlen($prevText) * 3.8);
                    $netGap = $item['x'] - $estEnd;
                    if ($rawGap > 12.0 && $netGap > 6.0) {
                        $lineOut .= "\t" . $txt;
                    } else {
                        $lineOut .= ' ' . $txt;
                    }
                }
                $prevX = $item['x'];
                $prevText = $txt;
            }

            $cleanLine = trim($lineOut);
            if ($cleanLine !== '') {
                $lines[] = $cleanLine;
            }
        }

        return $lines;
    }

    /**
     * Minimal PDF content-stream tokenizer supporting literals (...), hex strings <...>, arrays [...], numbers, and operators.
     *
     * @param  array<string, string>  $cmap
     * @return array<int, array<string, mixed>>
     */
    private function tokenizePdfContent(string $src, array $cmap = []): array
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
                $tokens[] = ['type' => 'str', 'val' => $this->decodePdfHexString($hex, $cmap)];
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
                        $arr[] = ['type' => 'str', 'val' => $this->decodePdfHexString(substr($src, $i + 1, $end - $i - 1), $cmap)];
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

    /**
     * @param  array<string, string>  $cmap
     */
    private function decodePdfHexString(string $hex, array $cmap = []): string
    {
        $clean = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $hex) ?? '');
        if ($clean === '') {
            return '';
        }

        if ($cmap !== []) {
            $mapped = '';
            $matchedAny = false;
            $len = strlen($clean);
            $i = 0;
            while ($i < $len) {
                if ($i + 4 <= $len) {
                    $k4 = substr($clean, $i, 4);
                    if (isset($cmap[$k4])) {
                        $mapped .= $cmap[$k4];
                        $matchedAny = true;
                        $i += 4;
                        continue;
                    }
                }
                if ($i + 2 <= $len) {
                    $k2 = substr($clean, $i, 2);
                    if (isset($cmap[$k2])) {
                        $mapped .= $cmap[$k2];
                        $matchedAny = true;
                        $i += 2;
                        continue;
                    }
                    $ord = (int) hexdec($k2);
                    if ($ord >= 0x20 && $ord <= 0x7E) {
                        $mapped .= chr($ord);
                    }
                    $i += 2;
                    continue;
                }
                $i++;
            }
            if ($matchedAny) {
                return $mapped;
            }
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

        // Detect document-level school_name and npsn from header/meta lines before the table
        $docMeta = $this->detectDocumentSchoolMeta($splitRows, $headerIdx);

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
                    $extracted[] = $this->applyDocSchoolMeta($row, $docMeta);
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
                    $extracted[] = $this->applyDocSchoolMeta($parsed, $docMeta);
                }
            }
        }

        return $extracted;
    }

    /**
     * @param  array<int, array{raw: string, cells: array<int, string>}>  $splitRows
     * @return array{school_name: string, npsn: string}
     */
    private function detectDocumentSchoolMeta(array $splitRows, ?int $headerIdx): array
    {
        $limit = $headerIdx !== null ? min($headerIdx, count($splitRows)) : min(12, count($splitRows));
        $docSchool = '';
        $docNpsn = '';

        for ($i = 0; $i < $limit; $i++) {
            $raw = trim($splitRows[$i]['raw']);
            if ($docNpsn === '' && preg_match('/\bNPSN\s*[:\-]?\s*(\d{6,10})\b/i', $raw, $nm)) {
                $docNpsn = trim($nm[1]);
            }

            if ($docSchool === '') {
                $candidateSegments = $splitRows[$i]['cells'];
                foreach ($candidateSegments as $seg) {
                    $cleanSeg = trim(preg_replace('/^(?:asal\s+sekolah|nama\s+sekolah|sekolah)\s*[:\-]\s*/i', '', $seg) ?? $seg);
                    if (preg_match('/^(?:SMK[SN]?|SMA[SN]?|MA[SN]?|SLTA|MAN)\b[\sA-Z0-9.\-()]{2,}$/i', $cleanSeg)) {
                        $docSchool = trim((string) preg_replace('/\s*\bNPSN\b.*$/i', '', $cleanSeg));
                        break;
                    }
                }
            }
        }

        return ['school_name' => $docSchool, 'npsn' => $docNpsn];
    }

    /**
     * @param  array<string, string>  $row
     * @param  array{school_name: string, npsn: string}  $docMeta
     * @return array<string, string>
     */
    private function applyDocSchoolMeta(array $row, array $docMeta): array
    {
        if ($row['school_name'] === '' && $docMeta['school_name'] !== '') {
            $row['school_name'] = $docMeta['school_name'];
        }
        if ($row['npsn'] === '' && $docMeta['npsn'] !== '') {
            $row['npsn'] = $docMeta['npsn'];
        }
        return $row;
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
            } elseif (str_contains($clean, 'tgl_reg') || $clean === 'tglreg' || str_contains($clean, 'tanggal_reg') || str_contains($clean, 'tanggal_daftar') || str_contains($clean, 'tanggal_pendaftaran')) {
                $map['registered_at'] = $idx;
            } elseif (
                str_contains($clean, 'nim')
                || str_contains($clean, 'id_pendaftar')
                || str_contains($clean, 'pendaftaran')
                || str_contains($clean, 'no_pmb')
                || str_contains($clean, 'no_reg')
                || (str_contains($clean, 'pendaftar') && ! str_contains($clean, 'tanggal') && ! str_contains($clean, 'tgl') && ! str_contains($clean, 'status'))
            ) {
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
            if ($status === '' && preg_match('/(daftar ulang|herregistrasi|mahasiswa baru|maba|pendaftar|proses|terdaftar|belum daftar|registrasi)/i', $cell)) {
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
