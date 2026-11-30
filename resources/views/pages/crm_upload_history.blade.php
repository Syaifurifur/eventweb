<?php
$crmUser = $crmUser ?? (session('crmUser') ?? []);
$batches = $batches ?? [];
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<x-head :title="$title ?? 'Riwayat Upload CRM'" />
<body class="crm-page dark:bg-neutral-800 bg-neutral-100 dark:text-white">
    @include('components.crm_topbar', ['crmActivePage' => 'history', 'currentUser' => $crmUser, 'isAdmin' => true])

    <main class="crm-content" style="max-width: 1260px; margin: 0 auto;">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:18px;">
            <div>
                <h1 style="margin:0; font-size:22px; font-weight:800; color:var(--ink, #0f172a);">📜 Riwayat Upload Data Excel CRM</h1>
                <p style="margin:4px 0 0; font-size:13px; color:#64748b;">Menampilkan hingga 100 batch upload terbaru. Anda dapat memfilter siswa per batch atau menghapus batch yang salah upload.</p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a class="primary-button compact-button" href="<?= site_url('crm/upload') ?>" style="background:#188a53; border-color:#188a53;">📤 Upload Excel Baru</a>
                <a class="ghost-button compact-button" href="<?= site_url('crm') ?>">&larr; Kembali ke Data Siswa CRM</a>
            </div>
        </div>

        <?php if (session('success')): ?>
            <div class="alert success"><?= esc(session('success')) ?></div>
        <?php endif; ?>
        <?php if (session('error')): ?>
            <div class="alert error"><?= esc(session('error')) ?></div>
        <?php endif; ?>

        <section class="crm-board" style="box-shadow:0 4px 16px rgba(15,23,42,0.06);">
            <div class="crm-board-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                <h2>Daftar Batch Upload (<?= esc((string) count($batches)) ?> Batch)</h2>
                <input type="search" id="crm-batch-search" class="control" style="max-width:300px; background:#fff; color:#111827;" placeholder="Cari kode batch, file, event, kampus...">
            </div>

            <div class="crm-table-wrap">
                <table class="crm-table" style="min-width:960px;" id="crm-batch-table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Kode Batch &amp; File</th>
                            <th>Event Sumber</th>
                            <th>Kampus</th>
                            <th>Klaster Masa PMB</th>
                            <th>Jumlah Data</th>
                            <th>Diupload Oleh &amp; Waktu</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($batches === []): ?>
                            <tr>
                                <td colspan="8" class="crm-empty">Belum ada riwayat upload Excel CRM.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach (array_values($batches) as $idx => $batch): ?>
                                <?php
                                    $searchText = strtolower(implode(' ', [
                                        $batch['batch_code'] ?? '',
                                        $batch['file_name'] ?? '',
                                        $batch['event_code'] ?? '',
                                        $batch['event_title'] ?? '',
                                        $batch['campus_name'] ?? '',
                                        $batch['pmb_period'] ?? '',
                                        $batch['uploader_name'] ?? '',
                                    ]));
                                ?>
                                <tr data-batch-row data-search="<?= esc($searchText, 'attr') ?>">
                                    <td><?= esc((string) ($idx + 1)) ?></td>
                                    <td>
                                        <strong style="display:block; color:#0f172a;"><?= esc($batch['batch_code'] ?? '-') ?></strong>
                                        <small><?= esc($batch['file_name'] ?? '-') ?></small>
                                    </td>
                                    <td>
                                        <strong><?= esc($batch['event_code'] ?: '-') ?></strong>
                                        <small><?= esc($batch['event_title'] ?: 'Tanpa judul event') ?></small>
                                    </td>
                                    <td><?= esc($batch['campus_name'] ?: 'Tanpa kampus') ?></td>
                                    <td><?= esc($batch['pmb_period'] ?: '-') ?></td>
                                    <td><strong><?= esc((string) ($batch['total_rows'] ?? 0)) ?></strong> siswa</td>
                                    <td>
                                        <strong><?= esc($batch['uploader_name'] ?: 'Sistem / Kuesioner') ?></strong>
                                        <small><?= ! empty($batch['uploaded_at']) ? esc(date('d M Y, H.i', strtotime((string) $batch['uploaded_at']))) : '-' ?></small>
                                    </td>
                                    <td>
                                        <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                                            <a class="ghost-button compact-button" href="<?= site_url('crm?batch_id=' . urlencode((string) $batch['id']) . '&pmb_period=all') ?>">🔍 Lihat Data</a>
                                            <form action="<?= site_url('crm/batches/' . $batch['id'] . '/delete') ?>" method="post" onsubmit="return confirm('Hapus batch <?= esc($batch['batch_code'] ?? '', 'attr') ?> beserta seluruh data siswa di dalamnya?');">
                                                <?= csrf_field() ?>
                                                <button class="crm-icon-action crm-delete" type="submit" style="min-height:32px; padding:4px 10px;">Hapus Batch</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <script>
    (function () {
        const searchInput = document.getElementById('crm-batch-search');
        const rows = document.querySelectorAll('[data-batch-row]');
        if (!searchInput || rows.length === 0) return;

        searchInput.addEventListener('input', () => {
            const q = searchInput.value.trim().toLowerCase();
            rows.forEach((row) => {
                const hay = row.dataset.search || '';
                row.style.display = (q === '' || hay.includes(q)) ? '' : 'none';
            });
        });
    })();
    </script>
    <x-script />
</body>
</html>
