<?php
$crmUser = $crmUser ?? (session('crmUser') ?? []);
$events = $events ?? [];
$availablePmbPeriods = $availablePmbPeriods ?? [];
$defaultPmbPeriod = $defaultPmbPeriod ?? 'September 2025 - September 2026';
$selectedPmbPeriod = $selectedPmbPeriod ?? $defaultPmbPeriod;
$selectedEventId = (string) ($selectedEventId ?? '');
$recentBatches = $recentBatches ?? [];

$selectedUploadEvent = null;
foreach ($events as $event) {
    if ($selectedEventId !== '' && $selectedEventId === (string) $event['id']) {
        $selectedUploadEvent = $event;
        break;
    }
}
$selectedUploadEventLabel = $selectedUploadEvent
    ? trim((string) preg_replace('/\s+/', ' ', ($selectedUploadEvent['code'] ?? '') . ' - ' . ($selectedUploadEvent['title'] ?? '')))
    : '';
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<x-head :title="$title ?? 'Upload Data Excel CRM'" />
<body class="crm-page dark:bg-neutral-800 bg-neutral-100 dark:text-white">
    @include('components.crm_topbar', ['crmActivePage' => 'upload', 'currentUser' => $crmUser, 'isAdmin' => true])

    <main class="crm-content" style="max-width: 1180px; margin: 0 auto;">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:18px;">
            <div>
                <h1 style="margin:0; font-size:22px; font-weight:800; color:var(--ink, #0f172a);">📤 Upload Data Siswa CRM (Excel / CSV)</h1>
                <p style="margin:4px 0 0; font-size:13px; color:#64748b;">Unggah data calon mahasiswa baru dari kegiatan event/kampus ke klaster masa PMB pilihan Anda.</p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a class="ghost-button compact-button" href="<?= site_url('crm/upload-history') ?>">📜 Lihat Riwayat Upload</a>
                <a class="primary-button compact-button" href="<?= site_url('crm') ?>">&larr; Kembali ke Data Siswa CRM</a>
            </div>
        </div>

        <?php if (session('success')): ?>
            <div class="alert success"><?= esc(session('success')) ?></div>
        <?php endif; ?>
        <?php if (session('error')): ?>
            <div class="alert error"><?= esc(session('error')) ?></div>
        <?php endif; ?>

        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap:20px; align-items:start;">
            <section class="crm-side-card" style="box-shadow:0 4px 16px rgba(15,23,42,0.06);">
                <h2>Form Upload Data Excel</h2>
                <form action="<?= site_url('crm/leads/upload') ?>" method="post" enctype="multipart/form-data" class="crm-upload-form" id="crm-upload-page-form">
                    <?= csrf_field() ?>
                    <div class="crm-event-combobox" data-crm-event-combobox>
                        <label for="crm-upload-event-search">1. Cari &amp; Pilih Event Sumber Data</label>
                        <input
                            id="crm-upload-event-search"
                            class="control"
                            type="search"
                            placeholder="Klik atau ketik nama / kode event..."
                            value="<?= esc($selectedUploadEventLabel, 'attr') ?>"
                            autocomplete="off"
                            data-crm-event-search
                            required
                        >
                        <input type="hidden" name="event_id" value="<?= esc($selectedEventId, 'attr') ?>" data-crm-event-id>
                        <small id="crm-upload-event-status" style="font-size:11.5px; font-weight:600; color:<?= $selectedEventId !== '' ? '#059669' : '#64748b' ?>;">
                            <?= $selectedEventId !== '' ? '✓ Event dipilih: ' . esc($selectedUploadEventLabel) : 'Klik kolom di atas lalu pilih event dari daftar saran.' ?>
                        </small>
                        <div class="crm-event-suggestions" data-crm-event-suggestions hidden>
                            <?php foreach ($events as $event): ?>
                                <?php $eventLabel = trim((string) preg_replace('/\s+/', ' ', ($event['code'] ?? '') . ' - ' . ($event['title'] ?? ''))); ?>
                                <button
                                    type="button"
                                    data-crm-event-option
                                    data-id="<?= esc((string) $event['id'], 'attr') ?>"
                                    data-label="<?= esc($eventLabel, 'attr') ?>"
                                    data-search="<?= esc(strtolower($eventLabel . ' ' . ($event['campus_name'] ?: 'Tanpa kampus')), 'attr') ?>"
                                >
                                    <strong><?= esc($eventLabel) ?></strong>
                                    <small><?= esc($event['campus_name'] ?: 'Tanpa kampus') ?></small>
                                </button>
                            <?php endforeach; ?>
                            <p data-crm-event-empty hidden>Tidak ada event yang cocok.</p>
                        </div>
                    </div>

                    <label style="display:block;">
                        <span style="font-size:13px; font-weight:700; color:#374151; display:block; margin-bottom:6px;">2. Klaster Masa PMB</span>
                        <select name="pmb_period" class="control" style="width:100%; border-radius:8px; padding:8px 10px;">
                            <?php foreach ($availablePmbPeriods as $pKey => $pLabel): ?>
                                <option value="<?= esc($pKey, 'attr') ?>" <?= $selectedPmbPeriod === $pKey ? 'selected' : '' ?>>
                                    <?= esc($pLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <div>
                        <span style="font-size:13px; font-weight:700; color:#374151; display:block; margin-bottom:6px;">3. File Excel / CSV</span>
                        <label class="crm-dropzone" id="crm-page-dropzone" style="cursor:pointer; border-radius:10px; transition:all 0.15s;">
                            <span>UPLOAD</span>
                            <strong>Drag &amp; drop file `.xlsx` / `.csv` di sini atau klik untuk memilih file</strong>
                            <small id="crm-upload-file-status" style="color:#64748b; font-weight:600;">Belum ada file dipilih (maksimal sesuai batas server)</small>
                            <input type="file" name="lead_file" id="crm-upload-file-input" accept=".csv,.xlsx,.xls" required>
                        </label>
                    </div>

                    <div class="crm-upload-actions" style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
                        <a class="ghost-button compact-button" href="<?= site_url('crm/dummy-excel') ?>">📥 Download Template Dummy (.xlsx)</a>
                        <button class="crm-upload-button" type="submit" style="padding:10px 22px; font-size:14px;">🚀 Upload Sekarang</button>
                    </div>
                </form>
            </section>

            <div style="display:grid; gap:18px;">
                <section class="crm-side-card" style="box-shadow:0 4px 16px rgba(15,23,42,0.06);">
                    <h2 style="background:#285fab;">Panduan Format Kolom Excel</h2>
                    <div style="padding:18px 20px; font-size:13px; color:#334155; line-height:1.6;">
                        <p style="margin:0 0 10px;">Sistem membaca otomatis header kolom dari baris judul tabel (judul besar/kop di atas tabel otomatis dilewati):</p>
                        <ul style="margin:0 0 12px; padding-left:18px; display:grid; gap:5px;">
                            <li><strong>Wajib ada:</strong> <code>Nama Siswa</code> (minimal 2 huruf).</li>
                            <li><strong>Disarankan:</strong> <code>Asal Sekolah</code>, <code>No Telepon / WhatsApp</code> (otomatis dinormalisasi ke <code>628...</code>), <code>Email</code>.</li>
                            <li><strong>Penanda Prospek Prioritas:</strong> <code>Kelas</code> (Kelas 3 / XII / 12), <code>Berminat Kuliah Tahun Ini ?</code>, dan <code>Rencana Melanjutkan Kuliah</code>.</li>
                            <li><strong>Label awal:</strong> Semua data yang baru diupload tetap berstatus <strong>Tahap 1</strong> dengan <strong>Label kosong</strong> agar akurat sebelum di-follow-up agent.</li>
                            <li><strong>Catatan file lama:</strong> Gunakan format modern <code>.xlsx</code> atau <code>.csv</code> (hindari format biner lama Excel 97–2003 <code>.xls</code>).</li>
                        </ul>
                    </div>
                </section>

                <section class="crm-side-card" style="box-shadow:0 4px 16px rgba(15,23,42,0.06);">
                    <div style="display:flex; align-items:center; justify-content:space-between; padding:12px 18px; background:#0f766e; color:#fff;">
                        <strong style="font-size:15px;">5 Upload Terakhir</strong>
                        <a href="<?= site_url('crm/upload-history') ?>" style="color:#ecfdf5; font-size:12px; font-weight:700; text-decoration:underline;">Lihat Semua &rarr;</a>
                    </div>
                    <div style="padding:12px 18px; display:grid; gap:10px;">
                        <?php if ($recentBatches === []): ?>
                            <p style="margin:0; font-size:13px; color:#64748b;">Belum ada riwayat upload batch.</p>
                        <?php else: ?>
                            <?php foreach ($recentBatches as $batch): ?>
                                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; padding-bottom:10px; border-bottom:1px solid #e2e8f0; font-size:12.5px;">
                                    <div>
                                        <strong style="display:block; color:#0f172a;"><?= esc($batch['batch_code']) ?> (<?= esc((string) $batch['total_rows']) ?> data)</strong>
                                        <span style="color:#64748b;"><?= esc(($batch['event_code'] ?: '-') . ' • ' . ($batch['campus_name'] ?: 'Tanpa kampus')) ?></span><br>
                                        <span style="color:#94a3b8; font-size:11px;"><?= esc(date('d M Y, H.i', strtotime((string) $batch['uploaded_at']))) ?></span>
                                    </div>
                                    <a class="ghost-button compact-button" href="<?= site_url('crm?batch_id=' . urlencode((string) $batch['id']) . '&pmb_period=all') ?>">Lihat Data</a>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </div>
    </main>

    <script>
    (function () {
        const form = document.getElementById('crm-upload-page-form');
        const submitBtn = form ? form.querySelector('.crm-upload-button') : null;
        const eventCombobox = form ? form.querySelector('[data-crm-event-combobox]') : null;
        const eventStatus = document.getElementById('crm-upload-event-status');
        const dropzone = document.getElementById('crm-page-dropzone');
        const fileInput = document.getElementById('crm-upload-file-input');
        const fileStatus = document.getElementById('crm-upload-file-status');
        if (!dropzone || !fileInput || !fileStatus) return;

        if (eventCombobox && eventStatus) {
            eventCombobox.addEventListener('crm-event-selected', (e) => {
                const detail = e.detail || {};
                if (detail.id) {
                    eventStatus.textContent = '✓ Event dipilih: ' + (detail.label || detail.id);
                    eventStatus.style.color = '#059669';
                } else {
                    eventStatus.textContent = 'Klik kolom di atas lalu pilih event dari daftar saran.';
                    eventStatus.style.color = '#64748b';
                }
            });
        }

        const updateLabel = () => {
            if (fileInput.files && fileInput.files[0]) {
                const f = fileInput.files[0];
                const kb = Math.max(1, Math.round(f.size / 1024));
                fileStatus.textContent = 'File siap diupload: ' + f.name + ' (' + kb + ' KB)';
                fileStatus.style.color = '#059669';
            } else {
                fileStatus.textContent = 'Belum ada file dipilih (maksimal sesuai batas server)';
                fileStatus.style.color = '#64748b';
            }
        };

        fileInput.addEventListener('change', updateLabel);
        dropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropzone.style.borderColor = '#188a53';
            dropzone.style.background = '#ecfdf5';
        });
        dropzone.addEventListener('dragleave', () => {
            dropzone.style.borderColor = '#d5dde8';
            dropzone.style.background = '';
        });
        dropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropzone.style.borderColor = '#d5dde8';
            dropzone.style.background = '';
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                try {
                    const dt = new DataTransfer();
                    dt.items.add(e.dataTransfer.files[0]);
                    fileInput.files = dt.files;
                } catch (err) {
                    // Fallback if DataTransfer constructor unsupported
                }
                updateLabel();
            }
        });

        if (form && submitBtn) {
            form.addEventListener('submit', (e) => {
                if (e.defaultPrevented) return;
                const hiddenId = form.querySelector('[data-crm-event-id]');
                if (!hiddenId || !hiddenId.value) return;
                submitBtn.disabled = true;
                submitBtn.textContent = '⏳ Mengupload & memproses...';
            });
        }
    })();
    </script>
    <x-script />
</body>
</html>
