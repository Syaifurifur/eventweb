<?php
$school = $school ?? [];
$daftarUlang = $daftarUlang ?? [];
$pendaftar = $pendaftar ?? [];
$selectedTab = $selectedTab ?? 'all';
$autoprint = ! empty($autoprint);
$printedAt = $printedAt ?? (date('d M Y, H:i') . ' WIB');
$activeCampusId = $activeCampusId ?? null;
$activeCampusName = trim((string) ($activeCampusName ?? ''));
$selectedJurusan = trim((string) ($selectedJurusan ?? ''));
$kampusJurusanSummary = $kampusJurusanSummary ?? [];

$schoolId = (int) ($school['id'] ?? 0);
$basePrintUrl = site_url('one-campus/schools/' . $schoolId . '/students/print');
$filterQs = ($activeCampusId ? ('&campus_id=' . urlencode((string) $activeCampusId)) : '')
    . ($selectedJurusan !== '' ? ('&jurusan=' . urlencode($selectedJurusan)) : '');
$showDaftarUlang = in_array($selectedTab, ['all', 'daftar_ulang'], true);
$showPendaftar = in_array($selectedTab, ['all', 'pendaftar'], true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data BJS <?= esc($school['school_name'] ?? 'Sekolah') ?> &mdash; Pendaftar &amp; Mahasiswa Daftar Ulang</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Arial, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            font-size: 13px;
            line-height: 1.45;
        }
        .print-toolbar {
            max-width: 1080px;
            margin: 0 auto 16px auto;
            padding: 12px 16px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06);
        }
        .tab-links {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .tab-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #334155;
            text-decoration: none;
            font-weight: 700;
            font-size: 12px;
        }
        .tab-link.active {
            background: #22c55e;
            border-color: #16a34a;
            color: #ffffff;
        }
        .action-btns {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn-print {
            background: #1d4ed8;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            padding: 8px 16px;
            font-weight: 700;
            font-size: 12.5px;
            cursor: pointer;
        }
        .btn-close {
            background: #ffffff;
            color: #475569;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 8px 14px;
            font-weight: 600;
            font-size: 12.5px;
            cursor: pointer;
        }
        .sheet {
            max-width: 1080px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 26px 30px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
        }
        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            padding-bottom: 14px;
            border-bottom: 2px solid #0f172a;
            margin-bottom: 16px;
        }
        .eyebrow {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.06em;
            color: #047857;
            text-transform: uppercase;
        }
        .report-header h1 {
            margin: 3px 0 4px 0;
            font-size: 19px;
            font-weight: 800;
            color: #0f172a;
        }
        .meta-line {
            font-size: 12px;
            color: #475569;
        }
        .print-time {
            text-align: right;
            font-size: 11.5px;
            color: #64748b;
            white-space: nowrap;
        }
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 20px;
            padding: 12px 14px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
        }
        .summary-item .lbl {
            display: block;
            font-size: 10.5px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
        }
        .summary-item .val {
            font-size: 13.5px;
            font-weight: 800;
            color: #0f172a;
        }
        .val-green { color: #047857 !important; }
        .val-blue { color: #1d4ed8 !important; }
        .section-block {
            margin-bottom: 24px;
        }
        .section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 9px 14px;
            border-radius: 8px;
            margin-bottom: 10px;
            background: #22c55e;
            color: #ffffff;
        }
        .section-head.is-pendaftar {
            background: #0284c7;
        }
        .section-head h2 {
            margin: 0;
            font-size: 14px;
            font-weight: 800;
        }
        .section-count {
            background: rgba(255, 255, 255, 0.22);
            padding: 2px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }
        thead th {
            background: #f1f5f9;
            color: #334155;
            font-weight: 800;
            text-align: left;
            padding: 9px 10px;
            border-top: 1px solid #cbd5e1;
            border-bottom: 2px solid #cbd5e1;
            white-space: nowrap;
        }
        tbody td {
            padding: 8px 10px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
        }
        tbody tr:nth-child(even) td {
            background: #f8fafc;
        }
        .badge {
            display: inline-block;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }
        .badge-du {
            background: #dcfce7;
            color: #15803d;
            border: 1px solid #86efac;
        }
        .badge-pendaftar {
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #7dd3fc;
        }
        .empty-row {
            text-align: center;
            color: #64748b;
            padding: 18px !important;
        }
        .report-footer {
            margin-top: 18px;
            padding-top: 10px;
            border-top: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            font-size: 11px;
            color: #64748b;
        }
        @media print {
            @page { size: A4 landscape; margin: 11mm; }
            body { background: #ffffff; padding: 0; }
            .print-toolbar { display: none !important; }
            .sheet { box-shadow: none; border: none; padding: 0; max-width: 100%; }
            .section-head, thead th, tbody tr:nth-child(even) td, .badge {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .section-block { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="print-toolbar">
        <div class="tab-links">
            <a class="tab-link <?= $selectedTab === 'daftar_ulang' ? 'active' : '' ?>" href="<?= $basePrintUrl ?>?tab=daftar_ulang<?= $filterQs ?>">
                Mahasiswa Baru (Sudah Daftar Ulang) (<?= count($daftarUlang) ?>)
            </a>
            <a class="tab-link <?= $selectedTab === 'pendaftar' ? 'active' : '' ?>" href="<?= $basePrintUrl ?>?tab=pendaftar<?= $filterQs ?>">
                Pendaftar (Proses di PMB UBSI) (<?= count($pendaftar) ?>)
            </a>
            <a class="tab-link <?= $selectedTab === 'all' ? 'active' : '' ?>" href="<?= $basePrintUrl ?>?tab=all<?= $filterQs ?>">
                Semua Data (<?= count($daftarUlang) + count($pendaftar) ?>)
            </a>
        </div>
        <div class="action-btns">
            <button type="button" class="btn-print" onclick="window.print()">&#128424; Cetak / Simpan PDF</button>
            <button type="button" class="btn-close" onclick="window.close(); if (!window.closed) history.back();">&#10005; Tutup</button>
        </div>
    </div>

    <div class="sheet">
        <div class="report-header">
            <div>
                <div class="eyebrow">One Campus Sixty School &bull; Beasiswa Juara Sekolah (BJS)</div>
                <h1><?= esc($school['school_name'] ?? '-') ?></h1>
                <div class="meta-line">
                    NPSN: <strong><?= esc($school['npsn'] ?: '-') ?></strong>
                    &bull; Kota: <strong><?= esc($school['city'] ?: '-') ?></strong>
                    &bull; Kampus: <strong><?= esc($activeCampusName !== '' ? $activeCampusName : ($school['campus_name'] ?: 'Semua Kampus')) ?></strong>
                    <?php if ($selectedJurusan !== ''): ?>
                        &bull; Jurusan: <strong><?= esc($selectedJurusan) ?></strong>
                    <?php endif; ?>
                </div>
            </div>
            <div class="print-time">
                <div><strong>Dicetak:</strong> <?= esc($printedAt) ?></div>
                <div><strong>Klaster PMB:</strong> <?= esc($school['pmb_period'] ?? '-') ?></div>
                <div><strong>Status BJS:</strong> <?= esc($school['bjs_status'] ?? 'Belum Aktif') ?></div>
            </div>
        </div>

        <div class="summary-grid">
            <div class="summary-item">
                <span class="lbl">Pendaftar (Proses PMB)</span>
                <span class="val val-blue"><?= count($pendaftar) ?> Orang</span>
            </div>
            <div class="summary-item">
                <span class="lbl">Mahasiswa Daftar Ulang</span>
                <span class="val val-green"><?= count($daftarUlang) ?> Mahasiswa</span>
            </div>
            <div class="summary-item">
                <span class="lbl">Total Tercatat</span>
                <span class="val"><?= count($daftarUlang) + count($pendaftar) ?> Data</span>
            </div>
            <div class="summary-item">
                <span class="lbl">Verifikator BJS</span>
                <span class="val"><?= esc($school['bjs_verifier_name'] ?: '-') ?></span>
            </div>
        </div>

        <?php if (! empty($kampusJurusanSummary)): ?>
            <div style="margin-bottom: 18px; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 8px; background: #ffffff;">
                <div style="font-size: 11px; font-weight: 800; color: #334155; text-transform: uppercase; margin-bottom: 6px;">
                    Ringkasan per Kampus / Jurusan
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                    <?php foreach ($kampusJurusanSummary as $grp): ?>
                        <span style="display: inline-block; padding: 3px 9px; border-radius: 6px; font-size: 11.5px; background: #f1f5f9; border: 1px solid #cbd5e1; color: #0f172a;">
                            <strong><?= esc($grp['campus_name'] ?? '-') ?> / <?= esc($grp['study_program'] ?? '-') ?></strong>:
                            <?= (int) ($grp['daftar_ulang'] ?? 0) ?> Daftar Ulang &middot; <?= (int) ($grp['pendaftar'] ?? 0) ?> Pendaftar
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php
        $renderSectionTable = static function (string $title, array $rows, bool $isPendaftar): void {
            ?>
            <div class="section-block">
                <div class="section-head <?= $isPendaftar ? 'is-pendaftar' : '' ?>">
                    <h2><?= esc($title) ?></h2>
                    <span class="section-count"><?= count($rows) ?> Data</span>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th style="width: 38px;">No</th>
                            <th>Nama Mahasiswa</th>
                            <th>Kontak</th>
                            <th>Periode</th>
                            <th>Kampus/Jurusan</th>
                            <th>Tgl.Reg</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows === []): ?>
                            <tr>
                                <td colspan="7" class="empty-row">Belum ada data pada kategori ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $idx => $st): ?>
                                <?php
                                $campusName = trim((string) ($st['campus_name'] ?? ''));
                                $studyProgram = trim((string) ($st['study_program'] ?? ''));
                                $kampusJurusanParts = array_values(array_filter([
                                    ($campusName !== '' && $campusName !== '-') ? $campusName : '',
                                    ($studyProgram !== '' && $studyProgram !== '-') ? $studyProgram : '',
                                ]));
                                $kampusJurusan = $kampusJurusanParts !== [] ? implode(' / ', $kampusJurusanParts) : '-';
                                ?>
                                <tr>
                                    <td><?= $idx + 1 ?></td>
                                    <td>
                                        <strong><?= esc($st['student_name'] ?? '-') ?></strong>
                                        <?php if (! empty($st['registration_no']) && $st['registration_no'] !== '-'): ?>
                                            <div style="font-size: 10.5px; color: #64748b;">No. Reg: <?= esc($st['registration_no']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= esc($st['kontak'] ?? '-') ?></td>
                                    <td><?= esc($st['pmb_period'] ?? '-') ?></td>
                                    <td><?= esc($kampusJurusan) ?></td>
                                    <td style="white-space: nowrap;"><?= esc($st['tgl_reg'] ?? '-') ?></td>
                                    <td>
                                        <span class="badge <?= $isPendaftar ? 'badge-pendaftar' : 'badge-du' ?>">
                                            <?= esc($st['status'] ?? '-') ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php
        };

        if ($showDaftarUlang) {
            $renderSectionTable('Mahasiswa Baru (Sudah Daftar Ulang)', $daftarUlang, false);
        }
        if ($showPendaftar) {
            $renderSectionTable('Pendaftar (Proses di PMB UBSI)', $pendaftar, true);
        }
        ?>

        <div class="report-footer">
            <span>EventHub &mdash; One Campus Sixty School (BJS)</span>
            <span>Sekolah: <?= esc($school['school_name'] ?? '-') ?> &middot; <?= esc($school['pmb_period'] ?? '-') ?></span>
        </div>
    </div>

    <?php if ($autoprint): ?>
    <script>
        window.addEventListener('load', function () {
            setTimeout(function () { window.print(); }, 250);
        });
    </script>
    <?php endif; ?>
</body>
</html>
