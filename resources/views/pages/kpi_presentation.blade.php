<?php
$viewMode = $viewMode ?? 'slides';
$selectedInstitution = $selectedInstitution ?? 'all';
$startMonth = $startMonth ?? date('Y-m', strtotime('-2 months'));
$endMonth = $endMonth ?? date('Y-m');
$institutionCounts = $institutionCounts ?? ['ubsi' => 0, 'unm' => 0, 'cu' => 0, 'all' => 0];
$brandingAll = $brandingAll ?? [];
$activeBrand = $activeBrand ?? [
    'name' => 'BSI Grup (UBSI, UNM & Cyber University)',
    'short_name' => 'BSI Grup',
    'subtitle' => 'BSI GRUP · DMER (MARKOM)',
    'template' => 'executive-navy',
    'primary_color' => '#1D4ED8',
    'accent_color' => '#F59E0B',
    'dark_bg' => '#0B1120',
    'color_mode' => 'custom',
    'logo_url' => '',
];
$presentationData = $presentationData ?? [];
$editableInstitution = $selectedInstitution === 'all' ? 'ubsi' : $selectedInstitution;
$editBrand = $brandingAll[$editableInstitution] ?? $activeBrand;
$initialTemplate = (string) ($activeBrand['template'] ?? 'executive-navy');
$logoUrl = (string) ($activeBrand['logo_url'] ?? '');
$months = $presentationData['months'] ?? [];
$monthCount = max(1, count($months));
$lastMonthIdx = max(0, count($months) - 1);
$totals = $presentationData['totals'] ?? [
    'octe' => 0, 'octh' => 0, 'ocss' => 0, 'mou_uploaded' => 0, 'no_mou' => 0,
    'ocfo' => 0, 'ocfs' => 0, 'bjs_active' => 0, 'bjs_revised' => 0,
    'bjs_revision' => 0, 'bjs_waiting' => 0, 'bjs_pending' => 0, 'pmb_total' => 0,
];
$monthlyTotals = $presentationData['monthlyTotals'] ?? [
    'octe' => array_fill(0, $monthCount, 0),
    'octh' => array_fill(0, $monthCount, 0),
    'ocss' => array_fill(0, $monthCount, 0),
    'bjs_active' => array_fill(0, $monthCount, 0),
    'ocfo' => array_fill(0, $monthCount, 0),
    'ocfs' => array_fill(0, $monthCount, 0),
];
$targets = $presentationData['targets'] ?? ['octe' => 2, 'octh' => 2, 'ocss' => 60, 'ocfo' => 5, 'ocfs' => 5];
$campusesList = $presentationData['campuses'] ?? [];
$campusTotalCount = count($campusesList);
$periodLabel = (string) ($presentationData['periodLabel'] ?? '');
$fullPeriodRangeLabel = $fullPeriodRangeLabel ?? ($presentationData['fullPeriodRangeLabel'] ?? $periodLabel);
$mLastShort = (string) ($months[$lastMonthIdx]['short'] ?? 'Bln Akhir');

$instTabs = [
    'all' => ['label' => 'Gabungan BSI Grup', 'count' => (int) ($institutionCounts['all'] ?? 0), 'brand' => []],
    'ubsi' => ['label' => 'UBSI', 'count' => (int) ($institutionCounts['ubsi'] ?? 0), 'brand' => $brandingAll['ubsi'] ?? []],
    'unm' => ['label' => 'Universitas Nusa Mandiri', 'count' => (int) ($institutionCounts['unm'] ?? 0), 'brand' => $brandingAll['unm'] ?? []],
    'cu' => ['label' => 'Cyber University', 'count' => (int) ($institutionCounts['cu'] ?? 0), 'brand' => $brandingAll['cu'] ?? []],
];

$templateMeta = [
    'executive-navy' => [
        'title' => 'Executive Dark & Light',
        'desc' => 'Cover & Penutup gelap elegan, konten slide putih bersih editorial.',
    ],
    'modern-light' => [
        'title' => 'Modern Clean Corporate',
        'desc' => 'Seluruh 9 slide terang beraksen warna logo kampus dengan header garis modern.',
    ],
    'midnight-pro' => [
        'title' => 'Midnight Pitch Deck',
        'desc' => 'Tampilan gelap full-widescreen bergaya glassmorphism dengan kontras tinggi.',
    ],
];

$heroMetCount = static function (string $key, int $target) use ($campusesList, $lastMonthIdx): int {
    $count = 0;
    foreach ($campusesList as $c) {
        if ($key === 'ocss') {
            if ((int) ($c['ocss_total'] ?? 0) >= $target) {
                $count++;
            }
        } else {
            $vals = $c[$key] ?? [];
            if ((int) ($vals[$lastMonthIdx] ?? 0) >= $target) {
                $count++;
            }
        }
    }
    return $count;
};

$totalOcssVal = (int) ($totals['ocss'] ?? 0);
$totalBjsActiveVal = (int) ($totals['bjs_active'] ?? 0);
$totalMouVal = (int) ($totals['mou_uploaded'] ?? 0);
$bjsHeroPct = $totalOcssVal > 0 ? number_format(($totalBjsActiveVal / $totalOcssVal) * 100, 1, '.', '') : '0.0';

$kpiSlidesConfig = [
    2 => [
        'key' => 'octe',
        'part' => '1/6',
        'eyebrow' => 'BAGIAN 1/6 · ONE CAMPUS TWO EVENT (OCTE)',
        'title' => '1. One Campus Two Event (OCTE) — Target ' . ($targets['octe'] ?? 2) . ' Event / Bulan',
    ],
    3 => [
        'key' => 'octh',
        'part' => '2/6',
        'eyebrow' => 'BAGIAN 2/6 · ONE CAMPUS TWO HANGOUT (OCTH)',
        'title' => '2. One Campus Two Hangout / Open House (OCTH) — Target ' . ($targets['octh'] ?? 2) . ' Kegiatan / Bulan',
    ],
    4 => [
        'key' => 'ocss',
        'part' => '3/6',
        'eyebrow' => 'BAGIAN 3/6 · ONE CAMPUS SIXTY SCHOOL (OCTS / OCSS)',
        'title' => '3. One Campus Sixty School (OCTS / OCSS) — Target ' . ($targets['ocss'] ?? 60) . ' Sekolah Mitra',
    ],
    5 => [
        'key' => 'ocfo',
        'part' => '4/6',
        'eyebrow' => 'BAGIAN 4/6 · ONE CAMPUS FIVE OJT (OCFO)',
        'title' => '4. One Campus Five OJT (OCFO) — Target ' . ($targets['ocfo'] ?? 5) . ' Peserta OJT / Bulan',
    ],
    6 => [
        'key' => 'ocfs',
        'part' => '5/6',
        'eyebrow' => 'BAGIAN 5/6 · ONE CAMPUS FIVE SPANDUK (OCFS)',
        'title' => '5. One Campus Five Spanduk (OCFS) — Target ' . ($targets['ocfs'] ?? 5) . ' Spanduk / Bulan',
    ],
    7 => [
        'key' => 'bjs',
        'part' => '6/6',
        'eyebrow' => 'BAGIAN 6/6 · AKTIVASI BJS (BEASISWA JALUR SEKOLAH)',
        'title' => '6. Aktivasi BJS — Monitoring Verifikasi MoU & Keaktifan Mitra',
    ],
];
?>

<!-- Studio Control Header -->
<section class="panel kpr-controls-panel" style="margin-bottom: 16px; padding: 16px 20px;">
    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px;">
        <div>
            <span class="eyebrow">KPI Markom · OCTE, OCTH, OCTS/OCSS, OCFO, OCFS &amp; Aktivasi BJS</span>
            <h1 style="margin: 2px 0 0 0; font-size: 1.35rem;">Laporan &amp; Presentasi KPI Markom — 5 Strategi &amp; Aktivasi BJS</h1>
        </div>
        <form method="get" action="<?= site_url('one-campus/presentation') ?>" id="kpiPeriodFilterForm" style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
            <input type="hidden" name="view" value="<?= esc($viewMode, 'attr') ?>">
            <input type="hidden" name="institution" value="<?= esc($selectedInstitution, 'attr') ?>">
            <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.82rem; font-weight: 600;">
                Dari:
                <input class="control" type="month" name="start_month" id="kpiStartMonthInput" value="<?= esc($startMonth) ?>" style="width: 152px;">
            </label>
            <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.82rem; font-weight: 600;">
                s/d:
                <input class="control" type="month" name="end_month" id="kpiEndMonthInput" value="<?= esc($endMonth) ?>" style="width: 152px;">
            </label>
            <div style="display: inline-flex; align-items: center; gap: 4px;">
                <button type="button" class="ghost-button compact-button" style="font-size: 0.74rem; padding: 5px 8px;" onclick="applyHeaderMonthPreset('1m')">1 Bln</button>
                <button type="button" class="ghost-button compact-button" style="font-size: 0.74rem; padding: 5px 8px;" onclick="applyHeaderMonthPreset('3m')">3 Bln</button>
                <button type="button" class="ghost-button compact-button" style="font-size: 0.74rem; padding: 5px 8px;" onclick="applyHeaderMonthPreset('6m')">6 Bln</button>
                <button type="button" class="ghost-button compact-button" style="font-size: 0.74rem; padding: 5px 8px;" onclick="applyHeaderMonthPreset('ytd')">YTD</button>
            </div>
            <button type="submit" class="primary-button compact-button">Terapkan Rentang</button>
            <?php if ($viewMode === 'report'): ?>
                <button type="button" class="ghost-button compact-button" onclick="window.print()" style="font-weight: 700; color: #1D4ED8; border-color: #93C5FD;">
                    &#128424; Cetak / PDF
                </button>
            <?php else: ?>
                <button type="button" class="ghost-button compact-button" onclick="downloadKpiPptx(this)" style="font-weight: 700; color: #059669; border-color: #6ee7b7;">
                    &#128229; Download PPTX
                </button>
            <?php endif; ?>
        </form>
    </div>

    <!-- Switcher Mode Tampilan + 3 Kampus / Gabungan -->
    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--border-color, #e2e8f0);">
        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
            <div style="display: inline-flex; align-items: center; gap: 4px; padding: 3px; border-radius: 9px; background: var(--surface-alt, #f1f5f9); border: 1px solid var(--border-color, #cbd5e1); margin-right: 6px;">
                <a href="<?= site_url('one-campus/presentation?view=slides&institution=' . urlencode($selectedInstitution) . '&start_month=' . urlencode($startMonth) . '&end_month=' . urlencode($endMonth)) ?>"
                   class="<?= $viewMode === 'slides' ? 'primary-button compact-button' : 'ghost-button compact-button' ?>"
                   style="<?= $viewMode === 'slides' ? 'background:#0F172A; border-color:#0F172A; color:#fff; font-weight:700;' : 'border-color:transparent; font-weight:600;' ?>">
                    &#127902; Slide Presentasi 16:9
                </a>
                <a href="<?= site_url('one-campus/presentation?view=report&institution=' . urlencode($selectedInstitution) . '&start_month=' . urlencode($startMonth) . '&end_month=' . urlencode($endMonth)) ?>"
                   class="<?= $viewMode === 'report' ? 'primary-button compact-button' : 'ghost-button compact-button' ?>"
                   style="<?= $viewMode === 'report' ? 'background:#0F172A; border-color:#0F172A; color:#fff; font-weight:700;' : 'border-color:transparent; font-weight:600;' ?>">
                    &#128202; Versi Cetak / Scroll
                </a>
            </div>
            <?php foreach ($instTabs as $instKey => $tab): ?>
                <?php
                $isActiveTab = $selectedInstitution === $instKey;
                $tabLogo = (string) ($tab['brand']['logo_url'] ?? '');
                $tabPrimary = (string) ($tab['brand']['primary_color'] ?? ($instKey === 'all' ? '#0F172A' : '#2563EB'));
                ?>
                <a href="<?= site_url('one-campus/presentation?view=' . urlencode($viewMode) . '&institution=' . $instKey . '&start_month=' . urlencode($startMonth) . '&end_month=' . urlencode($endMonth)) ?>"
                   class="<?= $isActiveTab ? 'primary-button compact-button' : 'ghost-button compact-button' ?>"
                   style="<?= $isActiveTab ? 'background:' . esc($tabPrimary, 'attr') . '; border-color:' . esc($tabPrimary, 'attr') . '; color:#fff; font-weight:700;' : 'font-weight:600;' ?> display:inline-flex; align-items:center; gap:7px;">
                    <?php if ($tabLogo !== ''): ?>
                        <img src="<?= esc($tabLogo) ?>" alt="<?= esc($tab['label']) ?>" style="width: 18px; height: 18px; object-fit: contain; border-radius: 3px; background: #fff; padding: 1px;">
                    <?php endif; ?>
                    <span><?= esc($tab['label']) ?></span>
                    <span style="font-size: 0.72rem; opacity: 0.85;">(<?= esc((string) $tab['count']) ?> unit)</span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($viewMode === 'slides'): ?>
            <button type="button" id="toggleBrandingDrawerBtn" class="ghost-button compact-button" onclick="toggleBrandingStudio()" style="font-weight: 700;">
                &#127912; Atur Logo, Warna &amp; Template (<?= esc($editBrand['short_name'] ?? 'Kampus') ?>)
            </button>
        <?php endif; ?>
    </div>

    <!-- Pengaturan Logo, Warna (Otomatis dari Logo / Kustom) & Pilihan 3 Template Presentasi -->
    <div id="kpiBrandingStudio" style="display: none; margin-top: 16px; padding: 16px; border-radius: 12px; background: var(--surface-alt, #f8fafc); border: 1px solid var(--border-color, #e2e8f0);">
        <form action="<?= site_url('one-campus/presentation/branding') ?>" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="view" value="<?= esc($viewMode, 'attr') ?>">
            <input type="hidden" name="institution" value="<?= esc($editableInstitution) ?>">
            <input type="hidden" name="start_month" value="<?= esc($startMonth) ?>">
            <input type="hidden" name="end_month" value="<?= esc($endMonth) ?>">
            <input type="hidden" name="color_mode" id="kpiColorModeInput" value="<?= esc($editBrand['color_mode'] ?? 'custom') ?>">

            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 14px;">
                <div>
                    <strong style="font-size: 0.96rem;">Branding &amp; Template Presentasi: <?= esc($editBrand['name'] ?? '') ?></strong>
                    <div style="font-size: 0.78rem; color: var(--text-muted, #64748b);">
                        Upload logo kampus, ekstrak warna otomatis dari logo atau atur warna sendiri, lalu pilih salah satu dari 3 template slide.
                    </div>
                </div>
                <?php if ($selectedInstitution === 'all'): ?>
                    <span class="status status-menunggu" style="font-size: 0.74rem;">Mode Gabungan memakai tema &amp; logo UBSI sebagai induk grup</span>
                <?php endif; ?>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px;">
                <!-- Kolom 1: Logo Kampus -->
                <div style="background: var(--surface, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: 10px; padding: 14px;">
                    <strong style="display: block; font-size: 0.86rem; margin-bottom: 8px;">1. Logo Kampus (<?= esc($editBrand['short_name'] ?? '') ?>)</strong>
                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 10px;">
                        <div style="width: 64px; height: 64px; border-radius: 10px; border: 1px dashed #cbd5e1; background: #fff; display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                            <img id="kpiLogoPreviewImg"
                                 src="<?= esc($editBrand['logo_url'] ?? '') ?>"
                                 alt="Preview Logo"
                                 crossorigin="anonymous"
                                 style="max-width: 58px; max-height: 58px; object-fit: contain; <?= ! empty($editBrand['logo_url']) ? '' : 'display:none;' ?>">
                            <span id="kpiLogoEmptyText" style="font-size: 0.7rem; color: #94a3b8; text-align: center; <?= ! empty($editBrand['logo_url']) ? 'display:none;' : '' ?>">Belum Ada Logo</span>
                        </div>
                        <div style="flex: 1; min-width: 0;">
                            <input type="file" name="logo_file" id="kpiLogoFileInput" accept=".png,.jpg,.jpeg,.webp,.svg" class="control" style="font-size: 0.78rem; padding: 6px;">
                            <div style="font-size: 0.72rem; color: #64748b; margin-top: 4px;">Format PNG/JPG/WEBP/SVG (maks 5 MB).</div>
                        </div>
                    </div>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                        <button type="button" onclick="extractColorsFromLogoPreview()" class="ghost-button compact-button" style="font-weight: 700; font-size: 0.76rem; color: #0284c7; border-color: #7dd3fc;">
                            &#10024; Ambil Warna Otomatis dari Logo
                        </button>
                        <?php if (! empty($editBrand['logo_url'])): ?>
                            <label style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.75rem; color: #dc2626; cursor: pointer;">
                                <input type="checkbox" name="remove_logo" value="1"> Hapus logo
                            </label>
                        <?php endif; ?>
                    </div>
                    <div id="kpiLogoExtractMsg" style="font-size: 0.73rem; color: #059669; margin-top: 6px; min-height: 16px;"></div>
                </div>

                <!-- Kolom 2: Pengaturan Warna Slide -->
                <div style="background: var(--surface, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: 10px; padding: 14px;">
                    <strong style="display: block; font-size: 0.86rem; margin-bottom: 8px;">2. Warna Slide (Dari Logo / Atur Sendiri)</strong>
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px;">
                        <label style="font-size: 0.75rem; font-weight: 600;">
                            Warna Utama
                            <input type="color" name="primary_color" id="kpiPrimaryColor" value="<?= esc($editBrand['primary_color'] ?? '#1D4ED8') ?>" oninput="applyLiveBrandPreview('custom')" style="width: 100%; height: 36px; border: 1px solid #cbd5e1; border-radius: 6px; cursor: pointer; background: transparent; padding: 2px;">
                        </label>
                        <label style="font-size: 0.75rem; font-weight: 600;">
                            Warna Aksen
                            <input type="color" name="accent_color" id="kpiAccentColor" value="<?= esc($editBrand['accent_color'] ?? '#F59E0B') ?>" oninput="applyLiveBrandPreview('custom')" style="width: 100%; height: 36px; border: 1px solid #cbd5e1; border-radius: 6px; cursor: pointer; background: transparent; padding: 2px;">
                        </label>
                        <label style="font-size: 0.75rem; font-weight: 600;">
                            Latar Gelap
                            <input type="color" name="dark_bg" id="kpiDarkBg" value="<?= esc($editBrand['dark_bg'] ?? '#0B1120') ?>" oninput="applyLiveBrandPreview('custom')" style="width: 100%; height: 36px; border: 1px solid #cbd5e1; border-radius: 6px; cursor: pointer; background: transparent; padding: 2px;">
                        </label>
                    </div>
                    <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px;">
                        <button type="button" class="ghost-button compact-button" style="font-size: 0.72rem;" onclick="applyPresetColors('#1D4ED8', '#F59E0B', '#0B1120')">Preset UBSI</button>
                        <button type="button" class="ghost-button compact-button" style="font-size: 0.72rem;" onclick="applyPresetColors('#0F766E', '#F59E0B', '#062825')">Preset Nusa Mandiri</button>
                        <button type="button" class="ghost-button compact-button" style="font-size: 0.72rem;" onclick="applyPresetColors('#B91C1C', '#FBBF24', '#1A0B0E')">Preset Cyber Univ</button>
                    </div>
                </div>

                <!-- Kolom 3: Pilihan 3 Template Presentasi -->
                <div style="background: var(--surface, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: 10px; padding: 14px;">
                    <strong style="display: block; font-size: 0.86rem; margin-bottom: 8px;">3. Pilih Template Presentasi</strong>
                    <div style="display: flex; flex-direction: column; gap: 7px;">
                        <?php foreach ($templateMeta as $tplKey => $tplInfo): ?>
                            <label style="display: flex; align-items: flex-start; gap: 8px; padding: 7px 9px; border-radius: 8px; border: 1px solid var(--border-color, #cbd5e1); cursor: pointer; font-size: 0.76rem;">
                                <input type="radio"
                                       name="template"
                                       value="<?= esc($tplKey) ?>"
                                       <?= ($editBrand['template'] ?? 'executive-navy') === $tplKey ? 'checked' : '' ?>
                                       onchange="applyTemplateSelection('<?= esc($tplKey, 'js') ?>')"
                                       style="margin-top: 2px;">
                                <div>
                                    <strong style="display: block;"><?= esc($tplInfo['title']) ?></strong>
                                    <span style="color: #64748b;"><?= esc($tplInfo['desc']) ?></span>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 12px;">
                <button type="submit" class="primary-button compact-button" style="font-weight: 700;">&#128190; Simpan Pengaturan Kampus Ini</button>
            </div>
        </form>
    </div>
</section>

<script>
function applyHeaderMonthPreset(mode) {
    const startEl = document.getElementById('kpiStartMonthInput');
    const endEl = document.getElementById('kpiEndMonthInput');
    const form = document.getElementById('kpiPeriodFilterForm');
    if (!startEl || !endEl) return;

    const endVal = /^\d{4}-\d{2}$/.test(endEl.value || '') ? endEl.value : new Date().toISOString().slice(0, 7);
    const [yStr, mStr] = endVal.split('-');
    const endDate = new Date(Number(yStr), Number(mStr) - 1, 1);

    let startDate;
    if (mode === '1m') {
        startDate = new Date(endDate.getFullYear(), endDate.getMonth(), 1);
    } else if (mode === '6m') {
        startDate = new Date(endDate.getFullYear(), endDate.getMonth() - 5, 1);
    } else if (mode === 'ytd') {
        startDate = new Date(endDate.getFullYear(), 0, 1);
    } else {
        startDate = new Date(endDate.getFullYear(), endDate.getMonth() - 2, 1);
    }

    const ym = startDate.getFullYear() + '-' + String(startDate.getMonth() + 1).padStart(2, '0');
    startEl.value = ym;
    endEl.value = endVal;
    if (form) form.submit();
}
</script>

<?php if ($viewMode === 'report'): ?>
    @include('pages.partials.kpi_editorial_report')
<?php else: ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">

<!-- 16:9 INTERACTIVE SLIDE DECK SHELL -->
<div id="kpiDeckShell"
     class="kpi-deck-shell tpl-<?= esc($initialTemplate) ?>"
     style="--slide-primary: <?= esc($activeBrand['primary_color'] ?? '#1D4ED8') ?>; --slide-accent: <?= esc($activeBrand['accent_color'] ?? '#F59E0B') ?>; --slide-dark: <?= esc($activeBrand['dark_bg'] ?? '#0B1120') ?>;">

    <!-- Persistent Top Bar -->
    <div class="kpi-topbar">
        <div class="kpi-topbar-left">
            <span class="kpi-ratio-pill">16:9</span>
            <?php if ($logoUrl !== ''): ?>
                <img id="kpiDeckTopLogo" src="<?= esc($logoUrl) ?>" alt="Logo Kampus" class="kpi-topbar-logo">
            <?php else: ?>
                <img id="kpiDeckTopLogo" src="" alt="Logo Kampus" class="kpi-topbar-logo" style="display: none;">
            <?php endif; ?>
            <strong class="kpi-deck-title">Presentasi KPI 5 Strategi &amp; Aktivasi BJS &mdash; <?= esc($activeBrand['short_name'] ?? 'BSI Grup') ?></strong>
            <span class="kpi-deck-subtitle">&middot; <?= esc($periodLabel) ?> (<?= esc((string) $monthCount) ?> bln)</span>
        </div>
        <div class="kpi-topbar-right">
            <button type="button" class="kpi-nav-btn kpi-campus-trigger-btn" id="kpiTopbarCampusBtn" onclick="openKpiCampusPicker()" title="Pilih kampus yang ditampilkan di seluruh slide">
                &#127979; Kampus: <span id="kpiTopbarCampusCount"><?= esc((string) $campusTotalCount) ?>/<?= esc((string) $campusTotalCount) ?></span>
            </button>
            <button type="button" class="kpi-nav-btn" onclick="goSlide(-1)">&lsaquo; Prev</button>
            <div class="kpi-dots" id="kpiSlideDots">
                <?php
                $dotTitles = [
                    1 => '1. Ringkasan 5 KPI + BJS',
                    2 => '2. OCTE (Two Event)',
                    3 => '3. OCTH (Two Hangout)',
                    4 => '4. OCTS / OCSS (Sixty School)',
                    5 => '5. OCFO (Five OJT)',
                    6 => '6. OCFS (Five Spanduk)',
                    7 => '7. Aktivasi BJS',
                    8 => '8. Detail Kampus',
                    9 => '9. Tindak Lanjut',
                ];
                ?>
                <?php for ($s = 1; $s <= 9; $s++): ?>
                    <button type="button"
                            class="kpi-dot <?= $s === 1 ? 'active' : '' ?>"
                            onclick="showSlide(<?= $s ?>)"
                            title="<?= esc($dotTitles[$s] ?? ('Slide ' . $s)) ?>"
                            aria-label="<?= esc($dotTitles[$s] ?? ('Slide ' . $s)) ?>"></button>
                <?php endfor; ?>
            </div>
            <span class="kpi-counter" id="kpiSlideCounter">1 / 9</span>
            <button type="button" class="kpi-nav-btn" onclick="goSlide(1)">Next &rsaquo;</button>
            <button type="button" class="kpi-nav-btn" onclick="downloadKpiPptx(this)" title="Download Presentasi Keseluruhan (.pptx)">&#128229; PPTX</button>
            <button type="button" class="kpi-fullscreen-btn" onclick="toggleKpiFullscreen()" title="Layar Penuh (F)">&#x26F6; Layar Penuh (F)</button>
        </div>
    </div>

    <!-- 16:9 Viewport -->
    <div class="kpi-stage-wrap">
        <div class="kpi-stage">

            <!-- SLIDE 1: COVER / RINGKASAN 5 STRATEGI + AKTIVASI BJS -->
            <section class="kpi-slide kpi-slide-hero active" data-slide="1">
                <div class="kpi-hero-top">
                    <div class="kpi-hero-brand-wrap">
                        <?php if ($logoUrl !== ''): ?>
                            <img id="kpiHeroLogo" src="<?= esc($logoUrl) ?>" alt="Logo" class="kpi-hero-logo">
                        <?php else: ?>
                            <img id="kpiHeroLogo" src="" alt="Logo" class="kpi-hero-logo" style="display: none;">
                        <?php endif; ?>
                        <span class="kpi-hero-badge"><?= esc($activeBrand['subtitle'] ?? 'DMER (MARKOM)') ?></span>
                    </div>
                    <span class="kpi-hero-format">Format Presentasi 16:9 &middot; Klik kartu di bawah untuk lompat ke KPI</span>
                </div>

                <div class="kpi-hero-center-body">
                    <div class="kpi-hero-main">
                        <h1>
                            <span class="hero-line-1">Laporan Capaian KPI</span>
                            <span class="hero-line-2">5 Strategi &amp; Aktivasi BJS &mdash; <?= esc($activeBrand['short_name'] ?? 'BSI Grup') ?></span>
                        </h1>
                        <p>
                            Evaluasi <strong id="heroCampusCountText"><?= esc((string) $campusTotalCount) ?> unit kampus</strong> periode <strong><?= esc($fullPeriodRangeLabel) ?></strong>:
                            <strong>1. OCTE</strong>, <strong>2. OCTH</strong>, <strong>3. OCTS/OCSS</strong> (klaster <?= esc($presentationData['activePmbPeriod'] ?? '-') ?>),
                            <strong>4. OCFO</strong>, <strong>5. OCFS</strong>, serta <strong>6. Aktivasi BJS</strong>. Setiap slide dilengkapi bagan batang interaktif dengan pilihan rentang bulan &amp; tabel detail.
                        </p>
                    </div>

                    <div class="kpi-hero-campus-bar">
                        <span class="kpi-hero-campus-summary" id="heroCampusSelectionSummary">
                            Menampilkan seluruh <strong><?= esc((string) $campusTotalCount) ?> unit kampus</strong>
                        </span>
                        <div class="kpi-hero-campus-actions">
                            <button type="button" class="kpi-hero-picker-btn" onclick="openKpiCampusPicker()">
                                &#127979; Pilih Kampus (<span id="heroCampusBtnCount"><?= esc((string) $campusTotalCount) ?>/<?= esc((string) $campusTotalCount) ?></span>)
                            </button>
                            <button type="button" class="kpi-hero-reset-btn" id="heroCampusResetAllBtn" onclick="selectAllKpiCampuses()" style="display: none;">
                                &#10003; Pilih Semua
                            </button>
                        </div>
                    </div>

                    <div class="kpi-hero-cards">
                        <button type="button" class="kpi-glass-card kpi-glass-clickable" onclick="showSlide(2)">
                            <div class="kpi-card-top-row">
                                <span class="lbl">1. OCTE (Two Event)</span>
                                <span class="kpi-card-go">Lihat &rarr;</span>
                            </div>
                            <strong class="val" id="heroVal_octe"><?= esc((string) ($totals['octe'] ?? 0)) ?></strong>
                            <span class="sub c-green" id="heroSub_octe">Target <?= esc((string) ($targets['octe'] ?? 2)) ?>/bln &middot; <?= esc((string) $heroMetCount('octe', (int) ($targets['octe'] ?? 2))) ?>/<?= esc((string) $campusTotalCount) ?> capai <?= esc($mLastShort) ?></span>
                        </button>
                        <button type="button" class="kpi-glass-card kpi-glass-clickable" onclick="showSlide(3)">
                            <div class="kpi-card-top-row">
                                <span class="lbl">2. OCTH (Two Hangout)</span>
                                <span class="kpi-card-go">Lihat &rarr;</span>
                            </div>
                            <strong class="val" id="heroVal_octh"><?= esc((string) ($totals['octh'] ?? 0)) ?></strong>
                            <span class="sub c-amber" id="heroSub_octh">Target <?= esc((string) ($targets['octh'] ?? 2)) ?>/bln &middot; <?= esc((string) $heroMetCount('octh', (int) ($targets['octh'] ?? 2))) ?>/<?= esc((string) $campusTotalCount) ?> capai <?= esc($mLastShort) ?></span>
                        </button>
                        <button type="button" class="kpi-glass-card kpi-glass-clickable" onclick="showSlide(4)">
                            <div class="kpi-card-top-row">
                                <span class="lbl">3. OCTS / OCSS (Sixty)</span>
                                <span class="kpi-card-go">Lihat &rarr;</span>
                            </div>
                            <strong class="val" id="heroVal_ocss"><?= esc((string) ($totals['ocss'] ?? 0)) ?></strong>
                            <span class="sub c-blue" id="heroSub_ocss">Target <?= esc((string) ($targets['ocss'] ?? 60)) ?> &middot; <?= esc((string) $heroMetCount('ocss', (int) ($targets['ocss'] ?? 60))) ?>/<?= esc((string) $campusTotalCount) ?> capai &ge;60</span>
                        </button>
                        <button type="button" class="kpi-glass-card kpi-glass-clickable" onclick="showSlide(5)">
                            <div class="kpi-card-top-row">
                                <span class="lbl">4. OCFO (Five OJT)</span>
                                <span class="kpi-card-go">Lihat &rarr;</span>
                            </div>
                            <strong class="val" id="heroVal_ocfo"><?= esc((string) ($totals['ocfo'] ?? 0)) ?></strong>
                            <span class="sub c-muted" id="heroSub_ocfo">Target <?= esc((string) ($targets['ocfo'] ?? 5)) ?>/bln &middot; <?= esc((string) $heroMetCount('ocfo', (int) ($targets['ocfo'] ?? 5))) ?>/<?= esc((string) $campusTotalCount) ?> capai <?= esc($mLastShort) ?></span>
                        </button>
                        <button type="button" class="kpi-glass-card kpi-glass-clickable" onclick="showSlide(6)">
                            <div class="kpi-card-top-row">
                                <span class="lbl">5. OCFS (Five Spanduk)</span>
                                <span class="kpi-card-go">Lihat &rarr;</span>
                            </div>
                            <strong class="val" id="heroVal_ocfs"><?= esc((string) ($totals['ocfs'] ?? 0)) ?></strong>
                            <span class="sub c-red" id="heroSub_ocfs">Target <?= esc((string) ($targets['ocfs'] ?? 5)) ?>/bln &middot; <?= esc((string) $heroMetCount('ocfs', (int) ($targets['ocfs'] ?? 5))) ?>/<?= esc((string) $campusTotalCount) ?> capai <?= esc($mLastShort) ?></span>
                        </button>
                        <button type="button" class="kpi-glass-card kpi-glass-clickable" onclick="showSlide(7)">
                            <div class="kpi-card-top-row">
                                <span class="lbl">6. Aktivasi BJS</span>
                                <span class="kpi-card-go">Lihat &rarr;</span>
                            </div>
                            <strong class="val c-green" id="heroVal_bjs"><?= esc((string) $totalBjsActiveVal) ?></strong>
                            <span class="sub c-green" id="heroSub_bjs"><?= esc($bjsHeroPct) ?>% dari <?= esc((string) $totalOcssVal) ?> &middot; <?= esc((string) $totalMouVal) ?> MoU</span>
                        </button>
                    </div>
                </div>
            </section>

            <!-- SLIDES 2–7: URUTAN SESUAI REFERENSI (OCTE -> OCTH -> OCTS/OCSS -> OCFO -> OCFS -> AKTIVASI BJS) -->
            <?php foreach ($kpiSlidesConfig as $slideNo => $cfg): ?>
                <?php $k = $cfg['key']; ?>
                <section class="kpi-slide kpi-slide-content" data-slide="<?= esc((string) $slideNo, 'attr') ?>" data-kpi-key="<?= esc($k, 'attr') ?>">
                    <div class="kpi-slide-head">
                        <div style="flex: 1; min-width: 280px;">
                            <span class="kpi-eyebrow"><?= esc($cfg['eyebrow']) ?></span>
                            <h2><?= esc($cfg['title']) ?></h2>
                            <p class="kpi-slide-insight" id="slideInsight_<?= esc($k, 'attr') ?>">Memuat ringkasan capaian...</p>
                        </div>
                        <div class="kpi-tab-group" role="group" aria-label="Mode Tampilan <?= esc(strtoupper($k)) ?>">
                            <button type="button" class="kpi-tab active" data-view-key="<?= esc($k, 'attr') ?>" data-view-mode="chart" onclick="setKpiSlideView('<?= esc($k, 'js') ?>', 'chart')">&#128202; Bagan Batang</button>
                            <button type="button" class="kpi-tab" data-view-key="<?= esc($k, 'attr') ?>" data-view-mode="table" onclick="setKpiSlideView('<?= esc($k, 'js') ?>', 'table')">&#128203; Tabel Data</button>
                            <button type="button" class="kpi-tab" data-view-key="<?= esc($k, 'attr') ?>" data-view-mode="split" onclick="setKpiSlideView('<?= esc($k, 'js') ?>', 'split')">&#129513; Bagan + Tabel</button>
                        </div>
                    </div>

                    <!-- Interactive Month-Range & Filter Control Strip -->
                    <div class="kpi-filter-strip">
                        <div class="kpi-range-controls">
                            <span class="kpi-strip-label">Rentang Bulan Bagan:</span>
                            <select class="kpi-select-sm" data-range-role="start" aria-label="Bulan Awal Bagan" onchange="onChartMonthRangeSelect(this)"></select>
                            <span style="font-size: 11px; opacity: 0.7;">s/d</span>
                            <select class="kpi-select-sm" data-range-role="end" aria-label="Bulan Akhir Bagan" onchange="onChartMonthRangeSelect(this)"></select>
                            <div class="kpi-month-chips" data-month-chips></div>
                            <button type="button" class="kpi-chip-reset" onclick="resetChartMonthRange()" title="Tampilkan seluruh bulan dalam rentang">Semua Bln</button>
                        </div>

                        <div class="kpi-right-filters">
                            <?php if ($k === 'ocss'): ?>
                                <div class="kpi-series-toggle">
                                    <button type="button" class="kpi-pill-filter active" data-ocss-series="comparison" onclick="setOcssSeriesMode('comparison')">Mitra vs BJS</button>
                                    <button type="button" class="kpi-pill-filter" data-ocss-series="monthly" onclick="setOcssSeriesMode('monthly')">Input Bulanan</button>
                                </div>
                            <?php elseif ($k === 'bjs'): ?>
                                <div class="kpi-series-toggle">
                                    <button type="button" class="kpi-pill-filter active" data-bjs-series="pipeline" onclick="setBjsSeriesMode('pipeline')">Pipeline MoU &amp; BJS</button>
                                    <button type="button" class="kpi-pill-filter" data-bjs-series="monthly" onclick="setBjsSeriesMode('monthly')">BJS Aktif / Bln</button>
                                </div>
                            <?php endif; ?>

                            <div class="kpi-campus-filter-pills">
                                <button type="button" class="kpi-pill-filter active" data-kpi-filter-key="<?= esc($k, 'attr') ?>" data-filter="all" onclick="setKpiCampusFilter('<?= esc($k, 'js') ?>', 'all')">Semua (<?= esc((string) $campusTotalCount) ?>)</button>
                                <button type="button" class="kpi-pill-filter" data-kpi-filter-key="<?= esc($k, 'attr') ?>" data-filter="top12" onclick="setKpiCampusFilter('<?= esc($k, 'js') ?>', 'top12')">Top 12</button>
                                <button type="button" class="kpi-pill-filter pill-green" data-kpi-filter-key="<?= esc($k, 'attr') ?>" data-filter="met" onclick="setKpiCampusFilter('<?= esc($k, 'js') ?>', 'met')">Capai Target</button>
                                <button type="button" class="kpi-pill-filter pill-red" data-kpi-filter-key="<?= esc($k, 'attr') ?>" data-filter="missed" onclick="setKpiCampusFilter('<?= esc($k, 'js') ?>', 'missed')">Belum Target</button>
                            </div>
                        </div>
                    </div>

                    <!-- Chart + Table Interactive Body -->
                    <div class="kpi-slide-body view-chart" id="slideBody_<?= esc($k, 'attr') ?>">
                        <div class="kpi-card-box kpi-panel-chart" id="panelChart_<?= esc($k, 'attr') ?>">
                            <div class="kpi-card-head-row">
                                <div class="kpi-card-title" id="chartHeadline_<?= esc($k, 'attr') ?>">Memuat grafik...</div>
                                <span class="kpi-helper-meta" id="chartHelper_<?= esc($k, 'attr') ?>"></span>
                            </div>
                            <div class="kpi-chart-hscroll" id="chartScroll_<?= esc($k, 'attr') ?>">
                                <div class="kpi-chart-canvas-inner" id="chartInner_<?= esc($k, 'attr') ?>">
                                    <canvas id="chartKpi_<?= esc($k, 'attr') ?>"></canvas>
                                </div>
                            </div>
                            <div class="kpi-card-sub" id="chartCaption_<?= esc($k, 'attr') ?>" style="margin-top: 6px; margin-bottom: 0;"></div>
                        </div>

                        <div class="kpi-card-box kpi-panel-table" id="panelTable_<?= esc($k, 'attr') ?>" style="padding: 0; overflow: hidden;">
                            <div class="kpi-table-scroll" style="flex: 1;">
                                <table class="kpi-table kpi-matrix-table">
                                    <thead id="tableHead_<?= esc($k, 'attr') ?>"></thead>
                                    <tbody id="tableBody_<?= esc($k, 'attr') ?>"></tbody>
                                    <tfoot id="tableFoot_<?= esc($k, 'attr') ?>"></tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                </section>
            <?php endforeach; ?>

            <!-- SLIDE 8: EKSPLORASI DETAIL KEGIATAN PER KAMPUS -->
            <section class="kpi-slide kpi-slide-content" data-slide="8">
                <div class="kpi-slide-head">
                    <div>
                        <span class="kpi-eyebrow">EKSPLORASI DETAIL PER KAMPUS</span>
                        <h2>Rincian Kegiatan 5 Strategi &amp; Aktivasi BJS per Kampus</h2>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <select id="slide8CampusSelect" class="kpi-select" onchange="renderSlide8()">
                            <?php foreach ($campusesList as $idx => $c): ?>
                                <option value="<?= esc((string) $c['id']) ?>"><?= esc(($idx + 1) . '. ' . $c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="slide8StrategySelect" class="kpi-select" onchange="renderSlide8()">
                            <option value="octe">1. OCTE (Two Event)</option>
                            <option value="octh">2. OCTH (Two Hangout)</option>
                            <option value="ocss">3. OCTS / OCSS (Sixty School)</option>
                            <option value="ocfo">4. OCFO (Five OJT)</option>
                            <option value="ocfs">5. OCFS (Five Spanduk)</option>
                            <option value="bjs">6. Aktivasi BJS</option>
                        </select>
                    </div>
                </div>

                <div class="kpi-split-40-60">
                    <div class="kpi-card-box">
                        <div class="kpi-card-title" id="slide8ChartTitle">Grafik KPI Kampus Terpilih</div>
                        <div class="kpi-card-sub" id="slide8ChartSub">Mengikuti rentang bulan bagan yang sedang dipilih</div>
                        <div class="kpi-canvas-wrap"><canvas id="chartSlide8Campus"></canvas></div>
                    </div>
                    <div class="kpi-card-box" style="display: flex; flex-direction: column; min-height: 0;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <div class="kpi-card-title" id="slide8TableTitle" style="margin: 0;">Rincian Kegiatan</div>
                            <span id="slide8ItemCount" class="kpi-badge-soft badge-blue">0 item</span>
                        </div>
                        <div class="kpi-table-scroll">
                            <table class="kpi-table">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Judul / Sekolah</th>
                                        <th>Tanggal / Periode</th>
                                        <th>Kelengkapan / Info</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="slide8TableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SLIDE 9: RENCANA TINDAK LANJUT -->
            <section class="kpi-slide kpi-slide-hero kpi-slide-closing" data-slide="9">
                <div class="kpi-slide-head" style="margin-bottom: 10px;">
                    <div>
                        <span class="kpi-eyebrow-accent">RENCANA TINDAK LANJUT</span>
                        <h2 id="slide9Title" class="kpi-closing-title">Prioritas Akselerasi KPI &amp; Aktivasi BJS</h2>
                    </div>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span class="kpi-closing-label">Pilih Kampus:</span>
                        <select id="slide9CampusSelect" class="kpi-select-dark" onchange="renderSlide9()">
                            <option value="all">Semua Kampus (Ringkasan Grup)</option>
                            <?php foreach ($campusesList as $idx => $c): ?>
                                <option value="<?= esc((string) $c['id']) ?>"><?= esc(($idx + 1) . '. ' . $c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="kpi-closing-pills" id="slide9Pills"></div>
                <div class="kpi-closing-grid" id="slide9Cards"></div>

                <div class="kpi-closing-footer">
                    <span id="slide9FooterLeft"><?= esc($activeBrand['name'] ?? 'BSI Grup') ?> &middot; Evaluasi KPI Markom (<?= esc($periodLabel) ?>)</span>
                    <span>Pilih kampus di kanan atas untuk rekomendasi spesifik atau sesuaikan rentang bulan di slide KPI</span>
                </div>
            </section>

        </div>
    </div>

    <!-- Modal Pemilih Kampus (bekerja baik di mode normal maupun Fullscreen F) -->
    <div id="kpiCampusPickerOverlay" class="kpi-picker-overlay" style="display: none;" onclick="if (event.target === this) closeKpiCampusPicker()">
        <div class="kpi-picker-dialog" role="dialog" aria-modal="true" aria-labelledby="kpiPickerTitle">
            <div class="kpi-picker-head">
                <div>
                    <h3 id="kpiPickerTitle" style="margin: 0; font-size: 1rem; font-weight: 800; color: #0F172A;">Pilih Kampus yang Ditampilkan</h3>
                    <div style="font-size: 0.78rem; color: #64748B; margin-top: 2px;">
                        Pilih satu, beberapa, atau seluruh kampus untuk diperbarui langsung pada Cover, Grafik, Tabel Data, dan PPTX.
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span id="kpiPickerSelectedBadge" class="kpi-badge-soft badge-blue"><?= esc((string) $campusTotalCount) ?> / <?= esc((string) $campusTotalCount) ?> dipilih</span>
                    <button type="button" class="kpi-picker-close" onclick="closeKpiCampusPicker()" aria-label="Tutup">&times;</button>
                </div>
            </div>

            <div class="kpi-picker-toolbar">
                <input type="text"
                       id="kpiPickerSearchInput"
                       class="kpi-picker-search"
                       placeholder="Cari nama kampus..."
                       oninput="renderKpiCampusPickerList()">
                <div class="kpi-picker-quick-actions">
                    <button type="button" class="kpi-picker-action-btn is-primary" onclick="pickerSelectAll()">&#10003; Pilih Semua</button>
                    <button type="button" class="kpi-picker-action-btn" onclick="pickerClearAll()">&#10005; Kosongkan</button>
                    <div id="kpiPickerGroupPills" style="display: inline-flex; gap: 5px; flex-wrap: wrap;"></div>
                </div>
            </div>

            <div id="kpiPickerGrid" class="kpi-picker-grid"></div>

            <div class="kpi-picker-foot">
                <span id="kpiPickerWarning" style="font-size: 0.78rem; font-weight: 700; color: #DC2626; display: none;">
                    Pilih minimal 1 kampus sebelum menerapkan.
                </span>
                <div style="display: flex; align-items: center; gap: 8px; margin-left: auto; flex-wrap: wrap;">
                    <button type="button" class="kpi-picker-action-btn" onclick="selectAllKpiCampuses(true)">Pilih Semua &amp; Tutup</button>
                    <button type="button" class="kpi-picker-action-btn" onclick="closeKpiCampusPicker()">Batal</button>
                    <button type="button" class="kpi-picker-apply-btn" id="kpiPickerApplyBtn" onclick="applyKpiCampusPicker()">Terapkan Pilihan</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/pptxgenjs@3.12.0/dist/pptxgen.bundle.js"></script>
<script>
const KPI_DATA = <?= json_encode($presentationData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const KPI_INITIAL_LOGO = <?= json_encode($logoUrl, JSON_UNESCAPED_UNICODE) ?>;

const SLIDE_KEYS = ['octe', 'octh', 'ocss', 'ocfo', 'ocfs', 'bjs'];
const SLIDE_NUM_TO_KEY = { 2: 'octe', 3: 'octh', 4: 'ocss', 5: 'ocfo', 6: 'ocfs', 7: 'bjs' };
const EDITORIAL_PALETTE = [
    '#1D56D8', '#D47316', '#0A7E5C', '#7C3AED',
    '#0284C7', '#BE185D', '#4D7C0F', '#B45309',
    '#0F766E', '#4338CA', '#DC2626', '#475569'
];

let currentSlide = 1;
const totalSlides = 9;
const chartInstances = {};

// Interactive shared month-range state (0-based indices into KPI_DATA.months)
let activeMonthIndices = (KPI_DATA.months || []).map((_, idx) => idx);
if (activeMonthIndices.length === 0) activeMonthIndices = [0];

// Per-slide interactive UI states
const slideViewMode = { octe: 'chart', octh: 'chart', ocss: 'chart', ocfo: 'chart', ocfs: 'chart', bjs: 'chart' };
const slideCampusFilter = { octe: 'all', octh: 'all', ocss: 'all', ocfo: 'all', ocfs: 'all', bjs: 'all' };
const slideTableSort = {
    octe: { col: 'name', dir: 'asc' },
    octh: { col: 'name', dir: 'asc' },
    ocss: { col: 'name', dir: 'asc' },
    ocfo: { col: 'name', dir: 'asc' },
    ocfs: { col: 'name', dir: 'asc' },
    bjs: { col: 'name', dir: 'asc' },
};
let selectedCampusIds = new Set((KPI_DATA.campuses || []).map(c => Number(c.id)));
let pickerDraftIds = new Set(selectedCampusIds);
let ocssSeriesMode = 'comparison'; // 'comparison' | 'monthly'
let bjsSeriesMode = 'pipeline';    // 'pipeline' | 'monthly'

function getAllCampuses() {
    return KPI_DATA.campuses || [];
}

function getSelectedCampuses() {
    const all = getAllCampuses();
    const chosen = all.filter(c => selectedCampusIds.has(Number(c.id)));
    return chosen.length > 0 ? chosen : all;
}

function computeSelectedTotals(campuses, idxs) {
    const out = {
        octe: 0, octh: 0, ocss: 0, mou_uploaded: 0, no_mou: 0,
        ocfo: 0, ocfs: 0, bjs_active: 0, bjs_revised: 0,
        bjs_revision: 0, bjs_waiting: 0, bjs_pending: 0, pmb_total: 0,
    };
    campuses.forEach(c => {
        out.octe += sumCampusOverIndices(c, 'octe', idxs);
        out.octh += sumCampusOverIndices(c, 'octh', idxs);
        out.ocfo += sumCampusOverIndices(c, 'ocfo', idxs);
        out.ocfs += sumCampusOverIndices(c, 'ocfs', idxs);
        out.ocss += Number(c.ocss_total || 0);
        out.mou_uploaded += Number(c.mou_uploaded || 0);
        out.no_mou += Number(c.no_mou || 0);
        out.bjs_active += Number(c.bjs_active || 0);
        out.bjs_revised += Number(c.bjs_revised || 0);
        out.bjs_revision += Number(c.bjs_revision || 0);
        out.bjs_waiting += Number(c.bjs_waiting || 0);
        out.bjs_pending += Number(c.bjs_pending || 0);
        out.pmb_total += Number(c.pmb_total || 0);
    });
    return out;
}

// Chart.js inline plugin: draws direct integer values above every bar + dashed crimson target line
const kpiEditorialChartPlugin = {
    id: 'kpiEditorialChartPlugin',
    afterDatasetsDraw(chart, args, pluginOpts) {
        const cfg = chart.options?.plugins?.kpiEditorial || {};
        const { ctx, chartArea, scales } = chart;
        if (!chartArea || !scales || !scales.y) return;

        const isDark = getBrandColors().isMidnight;
        const yScale = scales.y;

        // 1. Target dashed threshold line
        const tVal = cfg.targetValue;
        if (typeof tVal === 'number' && !Number.isNaN(tVal) && tVal > 0) {
            const yPix = yScale.getPixelForValue(tVal);
            if (yPix >= chartArea.top - 4 && yPix <= chartArea.bottom + 4) {
                ctx.save();
                ctx.beginPath();
                ctx.setLineDash([6, 4]);
                ctx.lineWidth = 1.8;
                ctx.strokeStyle = isDark ? '#F87171' : '#991B1B';
                ctx.moveTo(chartArea.left, yPix);
                ctx.lineTo(chartArea.right, yPix);
                ctx.stroke();

                const lblText = cfg.targetLabel || ('Target: ' + tVal);
                ctx.font = '700 10px "JetBrains Mono", monospace';
                const textW = ctx.measureText(lblText).width;
                const boxX = Math.max(chartArea.left + 4, chartArea.right - textW - 12);
                const boxY = Math.max(chartArea.top + 2, yPix - 17);
                ctx.fillStyle = isDark ? 'rgba(153, 27, 27, 0.9)' : 'rgba(255, 255, 255, 0.92)';
                ctx.fillRect(boxX - 4, boxY, textW + 8, 14);
                ctx.fillStyle = isDark ? '#FECACA' : '#991B1B';
                ctx.textAlign = 'left';
                ctx.textBaseline = 'middle';
                ctx.fillText(lblText, boxX, boxY + 7);
                ctx.restore();
            }
        }

        // 2. Integer data labels directly above each bar (including 0)
        if (cfg.showBarLabels !== false) {
            ctx.save();
            ctx.font = '700 ' + (cfg.barLabelFontSize || 9.5) + 'px "JetBrains Mono", monospace';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'bottom';

            chart.data.datasets.forEach((ds, dsIndex) => {
                if (ds.type === 'line') return;
                const meta = chart.getDatasetMeta(dsIndex);
                if (!meta || meta.hidden) return;
                meta.data.forEach((barEl, i) => {
                    const rawVal = Number((ds.data || [])[i] ?? 0);
                    const yPos = Math.max(chartArea.top + 11, barEl.y - 3);
                    ctx.fillStyle = rawVal > 0
                        ? (isDark ? '#F8FAFC' : '#0F172A')
                        : (isDark ? '#64748B' : '#94A3B8');
                    ctx.fillText(String(rawVal), barEl.x, yPos);
                });
            });
            ctx.restore();
        }
    }
};

if (typeof Chart !== 'undefined' && Chart.register) {
    Chart.register(kpiEditorialChartPlugin);
}

function toggleBrandingStudio() {
    const box = document.getElementById('kpiBrandingStudio');
    if (!box) return;
    box.style.display = box.style.display === 'none' ? 'block' : 'none';
}

function getBrandColors() {
    const shell = document.getElementById('kpiDeckShell');
    const style = shell ? getComputedStyle(shell) : null;
    return {
        primary: (style ? style.getPropertyValue('--slide-primary').trim() : '') || '#1D4ED8',
        accent: (style ? style.getPropertyValue('--slide-accent').trim() : '') || '#F59E0B',
        dark: (style ? style.getPropertyValue('--slide-dark').trim() : '') || '#0B1120',
        emerald: '#0A7E5C',
        red: '#991B1B',
        isMidnight: shell ? shell.classList.contains('tpl-midnight-pro') : false,
    };
}

function applyLiveBrandPreview(mode) {
    const shell = document.getElementById('kpiDeckShell');
    if (!shell) return;
    const p = document.getElementById('kpiPrimaryColor')?.value || '#1D4ED8';
    const a = document.getElementById('kpiAccentColor')?.value || '#F59E0B';
    const d = document.getElementById('kpiDarkBg')?.value || '#0B1120';
    shell.style.setProperty('--slide-primary', p);
    shell.style.setProperty('--slide-accent', a);
    shell.style.setProperty('--slide-dark', d);
    if (mode) {
        const modeInput = document.getElementById('kpiColorModeInput');
        if (modeInput) modeInput.value = mode;
    }
    rebuildAllCharts();
}

function applyPresetColors(p, a, d) {
    const pEl = document.getElementById('kpiPrimaryColor');
    const aEl = document.getElementById('kpiAccentColor');
    const dEl = document.getElementById('kpiDarkBg');
    if (pEl) pEl.value = p;
    if (aEl) aEl.value = a;
    if (dEl) dEl.value = d;
    applyLiveBrandPreview('custom');
}

function applyTemplateSelection(tplKey) {
    const shell = document.getElementById('kpiDeckShell');
    if (!shell) return;
    shell.classList.remove('tpl-executive-navy', 'tpl-modern-light', 'tpl-midnight-pro');
    shell.classList.add('tpl-' + tplKey);
    rebuildAllCharts();
}

function rgbToHex(r, g, b) {
    return '#' + [r, g, b].map(v => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0')).join('').toUpperCase();
}

function darkenHex(hex, factor = 0.32) {
    const clean = hex.replace('#', '');
    if (clean.length !== 6) return '#0B1120';
    const r = parseInt(clean.slice(0, 2), 16) * factor;
    const g = parseInt(clean.slice(2, 4), 16) * factor;
    const b = parseInt(clean.slice(4, 6), 16) * factor;
    return rgbToHex(r, g, b);
}

function extractColorsFromLogoPreview() {
    const img = document.getElementById('kpiLogoPreviewImg');
    const msgEl = document.getElementById('kpiLogoExtractMsg');
    if (!img || !img.src || img.style.display === 'none') {
        if (msgEl) msgEl.textContent = 'Upload atau pilih logo kampus terlebih dahulu untuk mengambil warnanya.';
        return;
    }

    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');
    const size = 64;
    canvas.width = size;
    canvas.height = size;

    try {
        ctx.drawImage(img, 0, 0, size, size);
        const data = ctx.getImageData(0, 0, size, size).data;
        const buckets = {};

        for (let i = 0; i < data.length; i += 4) {
            const r = data[i], g = data[i + 1], b = data[i + 2], a = data[i + 3];
            if (a < 140) continue;
            if (r > 238 && g > 238 && b > 238) continue;
            if (r < 22 && g < 22 && b < 22) continue;

            const qr = Math.round(r / 24) * 24;
            const qg = Math.round(g / 24) * 24;
            const qb = Math.round(b / 24) * 24;
            const max = Math.max(r, g, b), min = Math.min(r, g, b);
            const sat = max === 0 ? 0 : (max - min) / max;
            const key = qr + ',' + qg + ',' + qb;

            if (!buckets[key]) buckets[key] = { r: 0, g: 0, b: 0, count: 0, satSum: 0 };
            buckets[key].r += r;
            buckets[key].g += g;
            buckets[key].b += b;
            buckets[key].count += 1;
            buckets[key].satSum += sat;
        }

        const list = Object.values(buckets).map(b => ({
            r: b.r / b.count, g: b.g / b.count, b: b.b / b.count,
            count: b.count, sat: b.satSum / b.count,
        }));

        if (list.length === 0) {
            if (msgEl) msgEl.textContent = 'Logo didominasi hitam/putih; silakan atur warna secara manual.';
            return;
        }

        list.sort((x, y) => (y.count * (1 + y.sat * 1.5)) - (x.count * (1 + x.sat * 1.5)));
        const primary = list[0];
        const primaryHex = rgbToHex(primary.r, primary.g, primary.b);
        const accent = list.find(c => Math.hypot(c.r - primary.r, c.g - primary.g, c.b - primary.b) > 85);
        const accentHex = accent ? rgbToHex(accent.r, accent.g, accent.b) : '#F59E0B';
        const darkHex = darkenHex(primaryHex, 0.25);

        document.getElementById('kpiPrimaryColor').value = primaryHex;
        document.getElementById('kpiAccentColor').value = accentHex;
        document.getElementById('kpiDarkBg').value = darkHex;
        applyLiveBrandPreview('logo');

        if (msgEl) {
            msgEl.textContent = `Warna diambil dari logo: Utama ${primaryHex}, Aksen ${accentHex}, Gelap ${darkHex}. Klik Simpan untuk menerapkan permanen.`;
        }
    } catch (e) {
        if (msgEl) msgEl.textContent = 'Tidak dapat membaca piksel logo ini secara otomatis; silakan pilih warna manual.';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const logoInput = document.getElementById('kpiLogoFileInput');
    if (logoInput) {
        logoInput.addEventListener('change', (e) => {
            const file = e.target.files?.[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (ev) => {
                const src = String(ev.target?.result || '');
                const preview = document.getElementById('kpiLogoPreviewImg');
                const emptyText = document.getElementById('kpiLogoEmptyText');
                const topLogo = document.getElementById('kpiDeckTopLogo');
                const heroLogo = document.getElementById('kpiHeroLogo');
                if (preview) { preview.src = src; preview.style.display = 'block'; }
                if (emptyText) emptyText.style.display = 'none';
                if (topLogo) { topLogo.src = src; topLogo.style.display = 'inline-block'; }
                if (heroLogo) { heroLogo.src = src; heroLogo.style.display = 'inline-block'; }
                setTimeout(() => extractColorsFromLogoPreview(), 120);
            };
            reader.readAsDataURL(file);
        });
    }

    initMonthRangeControls();
    refreshAllRangeDependentViews();
    showSlide(1);
});

function showSlide(n) {
    currentSlide = Math.max(1, Math.min(totalSlides, n));
    document.querySelectorAll('.kpi-slide').forEach(el => {
        el.classList.toggle('active', Number(el.dataset.slide) === currentSlide);
    });
    document.querySelectorAll('#kpiSlideDots .kpi-dot').forEach((dot, idx) => {
        dot.classList.toggle('active', idx + 1 === currentSlide);
    });
    const counter = document.getElementById('kpiSlideCounter');
    if (counter) counter.textContent = currentSlide + ' / ' + totalSlides;

    setTimeout(() => {
        const key = SLIDE_NUM_TO_KEY[currentSlide];
        if (key && slideViewMode[key] !== 'table') {
            renderKpiChart(key);
        } else if (currentSlide === 8) {
            renderSlide8Chart();
        }
        Object.values(chartInstances).forEach(ch => {
            if (ch && typeof ch.resize === 'function') ch.resize();
        });
    }, 30);
}

function goSlide(delta) {
    let next = currentSlide + delta;
    if (next < 1) next = totalSlides;
    if (next > totalSlides) next = 1;
    showSlide(next);
}

function toggleKpiFullscreen() {
    const shell = document.getElementById('kpiDeckShell');
    if (!shell) return;
    if (!document.fullscreenElement) {
        shell.requestFullscreen?.().catch(() => {});
    } else {
        document.exitFullscreen?.catch?.() || document.exitFullscreen?.().catch(() => {});
    }
}

document.addEventListener('keydown', (e) => {
    const overlay = document.getElementById('kpiCampusPickerOverlay');
    if (overlay && overlay.style.display !== 'none') {
        if (e.key === 'Escape') closeKpiCampusPicker();
        return;
    }
    const tag = (e.target?.tagName || '').toLowerCase();
    if (['input', 'textarea', 'select'].includes(tag)) return;
    if (e.key === 'ArrowRight') goSlide(1);
    if (e.key === 'ArrowLeft') goSlide(-1);
    if (e.key === 'f' || e.key === 'F') toggleKpiFullscreen();
});

function destroyChart(key) {
    if (chartInstances[key]) {
        chartInstances[key].destroy();
        delete chartInstances[key];
    }
}

function chartCommonTextColor() {
    return getBrandColors().isMidnight ? '#CBD5E1' : '#334155';
}

function chartCommonGridColor() {
    return getBrandColors().isMidnight ? 'rgba(148, 163, 184, 0.16)' : '#E5E7EB';
}

function getActiveMonthIndices() {
    const months = KPI_DATA.months || [];
    if (months.length === 0) return [0];
    const valid = activeMonthIndices.filter(i => i >= 0 && i < months.length);
    return valid.length > 0 ? valid : [months.length - 1];
}

function getActiveMonths() {
    const months = KPI_DATA.months || [];
    return getActiveMonthIndices().map(i => ({ idx: i, ...(months[i] || { short: 'Bln', label: 'Bln' }) }));
}

function getActiveRangeLabel() {
    const am = getActiveMonths();
    if (am.length === 0) return KPI_DATA.periodLabel || '-';
    if (am.length === 1) return am[0].label;
    return am[0].short + ' – ' + am[am.length - 1].label;
}

function initMonthRangeControls() {
    const months = KPI_DATA.months || [];
    document.querySelectorAll('select[data-range-role="start"]').forEach(sel => {
        sel.innerHTML = months.map((m, idx) => `<option value="${idx}">${escapeHtml(m.label)}</option>`).join('');
    });
    document.querySelectorAll('select[data-range-role="end"]').forEach(sel => {
        sel.innerHTML = months.map((m, idx) => `<option value="${idx}">${escapeHtml(m.label)}</option>`).join('');
    });
    document.querySelectorAll('[data-month-chips]').forEach(wrap => {
        wrap.innerHTML = months.map((m, idx) => `
            <button type="button" class="kpi-month-chip active" data-month-idx="${idx}" onclick="toggleChartMonthChip(${idx})" title="Klik untuk aktif/nonaktifkan ${escapeHtml(m.label)} pada bagan">${escapeHtml(m.short)}</button>
        `).join('');
    });
    syncMonthRangeControls();
}

function syncMonthRangeControls() {
    const idxs = getActiveMonthIndices();
    const minIdx = Math.min(...idxs);
    const maxIdx = Math.max(...idxs);

    document.querySelectorAll('select[data-range-role="start"]').forEach(sel => {
        sel.value = String(minIdx);
    });
    document.querySelectorAll('select[data-range-role="end"]').forEach(sel => {
        sel.value = String(maxIdx);
    });
    document.querySelectorAll('.kpi-month-chip').forEach(btn => {
        const idx = Number(btn.dataset.monthIdx);
        btn.classList.toggle('active', idxs.includes(idx));
    });
}

function onChartMonthRangeSelect(selectEl) {
    const strip = selectEl.closest('.kpi-range-controls');
    if (!strip) return;
    const startSel = strip.querySelector('select[data-range-role="start"]');
    const endSel = strip.querySelector('select[data-range-role="end"]');
    let sIdx = Number(startSel?.value ?? 0);
    let eIdx = Number(endSel?.value ?? ((KPI_DATA.months || []).length - 1));
    if (sIdx > eIdx) {
        [sIdx, eIdx] = [eIdx, sIdx];
    }
    const next = [];
    for (let i = sIdx; i <= eIdx; i++) next.push(i);
    activeMonthIndices = next;
    syncMonthRangeControls();
    refreshAllRangeDependentViews();
}

function toggleChartMonthChip(idx) {
    const monthsLen = (KPI_DATA.months || []).length;
    if (idx < 0 || idx >= monthsLen) return;
    const set = new Set(getActiveMonthIndices());
    if (set.has(idx)) {
        if (set.size <= 1) return; // Always keep at least 1 month active
        set.delete(idx);
    } else {
        set.add(idx);
    }
    activeMonthIndices = Array.from(set).sort((a, b) => a - b);
    syncMonthRangeControls();
    refreshAllRangeDependentViews();
}

function resetChartMonthRange() {
    activeMonthIndices = (KPI_DATA.months || []).map((_, idx) => idx);
    syncMonthRangeControls();
    refreshAllRangeDependentViews();
}

function shortenCampusName(name) {
    const clean = String(name || '-').trim();
    if (/CYBER UNIVERSITY/i.test(clean)) return 'Cyber University';
    return clean.replace(/^(UBSI|UNM)\s+KAMPUS\s+/i, '$1 ').trim();
}

function formatInt(n) {
    return Number(n || 0).toLocaleString('id-ID');
}

function formatPct(num, den) {
    if (!den || den <= 0) return '0.0%';
    return ((num / den) * 100).toFixed(1) + '%';
}

function sumCampusOverIndices(campus, key, idxs) {
    const arr = campus[key] || [];
    return idxs.reduce((acc, i) => acc + Number(arr[i] || 0), 0);
}

function latestValueOverIndices(campus, key, idxs) {
    const lastIdx = idxs[idxs.length - 1];
    if (key === 'ocss') return Number(campus.ocss_total || 0);
    if (key === 'bjs') return Number(campus.bjs_active || 0);
    return Number((campus[key] || [])[lastIdx] || 0);
}

function setKpiSlideView(key, mode) {
    slideViewMode[key] = mode;
    document.querySelectorAll(`[data-view-key="${key}"]`).forEach(btn => {
        btn.classList.toggle('active', btn.dataset.viewMode === mode);
    });
    const body = document.getElementById('slideBody_' + key);
    if (body) {
        body.classList.remove('view-chart', 'view-table', 'view-split');
        body.classList.add('view-' + mode);
    }
    if (mode !== 'table' && SLIDE_NUM_TO_KEY[currentSlide] === key) {
        setTimeout(() => renderKpiChart(key), 30);
    }
}

function setKpiCampusFilter(key, filter) {
    slideCampusFilter[key] = filter;
    document.querySelectorAll(`[data-kpi-filter-key="${key}"]`).forEach(btn => {
        btn.classList.toggle('active', btn.dataset.filter === filter);
    });
    renderKpiSlideData(key);
}

function setOcssSeriesMode(mode) {
    ocssSeriesMode = mode;
    document.querySelectorAll('[data-ocss-series]').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.ocssSeries === mode);
    });
    renderKpiSlideData('ocss');
}

function setBjsSeriesMode(mode) {
    bjsSeriesMode = mode;
    document.querySelectorAll('[data-bjs-series]').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.bjsSeries === mode);
    });
    renderKpiSlideData('bjs');
}

function openKpiCampusPicker() {
    const overlay = document.getElementById('kpiCampusPickerOverlay');
    if (!overlay) return;
    pickerDraftIds = new Set(getSelectedCampuses().map(c => Number(c.id)));
    const searchEl = document.getElementById('kpiPickerSearchInput');
    if (searchEl) searchEl.value = '';
    renderKpiCampusPickerGroups();
    renderKpiCampusPickerList();
    overlay.style.display = 'flex';
    setTimeout(() => searchEl?.focus(), 40);
}

function closeKpiCampusPicker() {
    const overlay = document.getElementById('kpiCampusPickerOverlay');
    if (overlay) overlay.style.display = 'none';
}

function renderKpiCampusPickerGroups() {
    const wrap = document.getElementById('kpiPickerGroupPills');
    if (!wrap) return;
    const all = getAllCampuses();
    const groups = [
        { key: 'UBSI', label: 'UBSI Only', match: n => /^UBSI\b/i.test(n) },
        { key: 'UNM', label: 'Nusa Mandiri', match: n => /^UNM\b|NUSA MANDIRI/i.test(n) },
        { key: 'CYBER', label: 'Cyber Univ', match: n => /CYBER/i.test(n) },
    ];
    const btns = groups
        .map(g => ({ ...g, cnt: all.filter(c => g.match(String(c.name || ''))).length }))
        .filter(g => g.cnt > 0 && g.cnt < all.length);
    wrap.innerHTML = btns.map(g => `
        <button type="button" class="kpi-picker-action-btn" onclick="pickerSelectByGroup('${g.key}')">${escapeHtml(g.label)} (${g.cnt})</button>
    `).join('');
}

function renderKpiCampusPickerList() {
    const grid = document.getElementById('kpiPickerGrid');
    if (!grid) return;
    const query = String(document.getElementById('kpiPickerSearchInput')?.value || '').trim().toLowerCase();
    const all = [...getAllCampuses()].sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')));
    const idxs = getActiveMonthIndices();
    const filtered = query === ''
        ? all
        : all.filter(c => String(c.name || '').toLowerCase().includes(query));

    if (filtered.length === 0) {
        grid.innerHTML = '<div style="grid-column: 1 / -1; text-align:center; padding:24px; color:#64748B;">Tidak ada kampus yang cocok dengan pencarian.</div>';
        updatePickerBadges();
        return;
    }

    grid.innerHTML = filtered.map(c => {
        const cid = Number(c.id);
        const checked = pickerDraftIds.has(cid);
        const octeTot = sumCampusOverIndices(c, 'octe', idxs);
        const ocssTot = Number(c.ocss_total || 0);
        const bjsAct = Number(c.bjs_active || 0);
        return `
            <label class="kpi-picker-item ${checked ? 'is-checked' : ''}">
                <input type="checkbox" ${checked ? 'checked' : ''} onchange="togglePickerCampus(${cid}, this.checked)">
                <div style="min-width: 0; flex: 1;">
                    <div class="kpi-picker-name">${escapeHtml(c.name)}</div>
                    <div class="kpi-picker-meta">OCTE: ${formatInt(octeTot)} &middot; OCTS: ${formatInt(ocssTot)} &middot; BJS: ${formatInt(bjsAct)}</div>
                </div>
            </label>
        `;
    }).join('');
    updatePickerBadges();
}

function togglePickerCampus(cid, checked) {
    if (checked) pickerDraftIds.add(Number(cid));
    else pickerDraftIds.delete(Number(cid));
    const checkboxes = document.querySelectorAll('#kpiPickerGrid .kpi-picker-item input[type="checkbox"]');
    checkboxes.forEach(cb => {
        cb.closest('.kpi-picker-item')?.classList.toggle('is-checked', cb.checked);
    });
    updatePickerBadges();
}

function pickerSelectAll() {
    pickerDraftIds = new Set(getAllCampuses().map(c => Number(c.id)));
    renderKpiCampusPickerList();
}

function pickerClearAll() {
    pickerDraftIds = new Set();
    renderKpiCampusPickerList();
}

function pickerSelectByGroup(groupKey) {
    const all = getAllCampuses();
    pickerDraftIds = new Set(
        all.filter(c => {
            const n = String(c.name || '');
            if (groupKey === 'UBSI') return /^UBSI\b/i.test(n);
            if (groupKey === 'UNM') return /^UNM\b|NUSA MANDIRI/i.test(n);
            if (groupKey === 'CYBER') return /CYBER/i.test(n);
            return true;
        }).map(c => Number(c.id))
    );
    renderKpiCampusPickerList();
}

function updatePickerBadges() {
    const total = getAllCampuses().length;
    const count = pickerDraftIds.size;
    const badgeEl = document.getElementById('kpiPickerSelectedBadge');
    const warnEl = document.getElementById('kpiPickerWarning');
    const applyBtn = document.getElementById('kpiPickerApplyBtn');
    if (badgeEl) badgeEl.textContent = `${count} / ${total} dipilih`;
    if (warnEl) warnEl.style.display = count === 0 ? 'inline' : 'none';
    if (applyBtn) applyBtn.disabled = count === 0;
}

function applyKpiCampusPicker() {
    if (pickerDraftIds.size === 0) {
        updatePickerBadges();
        return;
    }
    selectedCampusIds = new Set(pickerDraftIds);
    closeKpiCampusPicker();
    refreshAllRangeDependentViews();
}

function selectAllKpiCampuses(closeModal = false) {
    selectedCampusIds = new Set(getAllCampuses().map(c => Number(c.id)));
    pickerDraftIds = new Set(selectedCampusIds);
    if (closeModal) closeKpiCampusPicker();
    refreshAllRangeDependentViews();
}

function syncCampusDropdowns() {
    const selected = [...getSelectedCampuses()].sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')));
    const s8 = document.getElementById('slide8CampusSelect');
    if (s8) {
        const prev = s8.value;
        s8.innerHTML = selected.map((c, idx) => `<option value="${Number(c.id)}">${idx + 1}. ${escapeHtml(c.name)}</option>`).join('');
        if (selected.some(c => String(c.id) === String(prev))) s8.value = prev;
    }
    const s9 = document.getElementById('slide9CampusSelect');
    if (s9) {
        const prev = s9.value || 'all';
        s9.innerHTML = '<option value="all">Semua Kampus Terpilih (' + selected.length + ' Unit)</option>' +
            selected.map((c, idx) => `<option value="${Number(c.id)}">${idx + 1}. ${escapeHtml(c.name)}</option>`).join('');
        s9.value = (prev === 'all' || selected.some(c => String(c.id) === String(prev))) ? prev : 'all';
    }
}

function renderSlide1Hero() {
    const allCount = getAllCampuses().length;
    const selected = getSelectedCampuses();
    const selCount = selected.length;
    const isFiltered = selCount < allCount;
    const activeMonths = getActiveMonths();
    const idxs = activeMonths.map(m => m.idx);
    const lastM = activeMonths[activeMonths.length - 1] || { idx: 0, short: 'Bln Akhir' };
    const targets = KPI_DATA.targets || { octe: 2, octh: 2, ocss: 60, ocfo: 5, ocfs: 5 };
    const totals = computeSelectedTotals(selected, idxs);

    const met = (k, tgt) => selected.filter(c => (k === 'ocss' ? Number(c.ocss_total || 0) : Number((c[k] || [])[lastM.idx] || 0)) >= Number(tgt)).length;

    const setEl = (id, html, isText = true) => {
        const el = document.getElementById(id);
        if (el) {
            if (isText) el.textContent = html;
            else el.innerHTML = html;
        }
    };

    setEl('heroVal_octe', formatInt(totals.octe));
    setEl('heroSub_octe', `Target ${targets.octe}/bln · ${met('octe', targets.octe)}/${selCount} capai ${lastM.short}`);
    setEl('heroVal_octh', formatInt(totals.octh));
    setEl('heroSub_octh', `Target ${targets.octh}/bln · ${met('octh', targets.octh)}/${selCount} capai ${lastM.short}`);
    setEl('heroVal_ocss', formatInt(totals.ocss));
    setEl('heroSub_ocss', `Target ${targets.ocss} · ${met('ocss', targets.ocss)}/${selCount} capai ≥60`);
    setEl('heroVal_ocfo', formatInt(totals.ocfo));
    setEl('heroSub_ocfo', `Target ${targets.ocfo}/bln · ${met('ocfo', targets.ocfo)}/${selCount} capai ${lastM.short}`);
    setEl('heroVal_ocfs', formatInt(totals.ocfs));
    setEl('heroSub_ocfs', `Target ${targets.ocfs}/bln · ${met('ocfs', targets.ocfs)}/${selCount} capai ${lastM.short}`);
    setEl('heroVal_bjs', formatInt(totals.bjs_active));
    setEl('heroSub_bjs', `${formatPct(totals.bjs_active, totals.ocss)} dari ${formatInt(totals.ocss)} · ${formatInt(totals.mou_uploaded)} MoU`);

    setEl('heroCampusCountText', `${selCount} unit kampus`);
    setEl('heroCampusBtnCount', `${selCount}/${allCount}`);
    setEl('kpiTopbarCampusCount', `${selCount}/${allCount}`);
    document.getElementById('kpiTopbarCampusBtn')?.classList.toggle('is-filtered', isFiltered);

    const resetBtn = document.getElementById('heroCampusResetAllBtn');
    if (resetBtn) resetBtn.style.display = isFiltered ? 'inline-flex' : 'none';

    const summaryEl = document.getElementById('heroCampusSelectionSummary');
    if (summaryEl) {
        if (!isFiltered) {
            summaryEl.innerHTML = `Menampilkan seluruh <strong>${allCount} unit kampus</strong>`;
        } else if (selCount <= 3) {
            summaryEl.innerHTML = `Filter aktif (<strong>${selCount}/${allCount} kampus</strong>): ${selected.map(c => escapeHtml(shortenCampusName(c.name))).join(', ')}`;
        } else {
            summaryEl.innerHTML = `Menampilkan <strong>${selCount} dari ${allCount} kampus</strong> terpilih`;
        }
    }

    document.querySelectorAll('[data-kpi-filter-key][data-filter="all"]').forEach(btn => {
        btn.textContent = `Semua (${selCount})`;
    });
}

function refreshAllRangeDependentViews() {
    renderSlide1Hero();
    syncCampusDropdowns();
    SLIDE_KEYS.forEach(key => renderKpiSlideData(key));
    renderSlide8();
    renderSlide9();
}

function rebuildAllCharts() {
    if (typeof Chart === 'undefined') return;
    const activeKey = SLIDE_NUM_TO_KEY[currentSlide];
    if (activeKey && slideViewMode[activeKey] !== 'table') {
        renderKpiChart(activeKey);
    } else if (currentSlide === 8) {
        renderSlide8Chart();
    }
}

function getFilteredSortedCampusesForChart(key) {
    const idxs = getActiveMonthIndices();
    const targets = KPI_DATA.targets || { octe: 2, octh: 2, ocss: 60, ocfo: 5, ocfs: 5 };
    const filter = slideCampusFilter[key] || 'all';

    let list = [...getSelectedCampuses()];
    list.sort((a, b) => {
        let sa = 0, sb = 0;
        if (key === 'ocss') {
            sa = ocssSeriesMode === 'monthly' ? sumCampusOverIndices(a, 'ocss', idxs) : Number(a.ocss_total || 0);
            sb = ocssSeriesMode === 'monthly' ? sumCampusOverIndices(b, 'ocss', idxs) : Number(b.ocss_total || 0);
            if (sb === sa) return Number(b.bjs_active || 0) - Number(a.bjs_active || 0);
        } else if (key === 'bjs') {
            sa = bjsSeriesMode === 'monthly' ? sumCampusOverIndices(a, 'bjs_monthly_active', idxs) : Number(a.bjs_active || 0);
            sb = bjsSeriesMode === 'monthly' ? sumCampusOverIndices(b, 'bjs_monthly_active', idxs) : Number(b.bjs_active || 0);
            if (sb === sa) return Number(b.mou_uploaded || 0) - Number(a.mou_uploaded || 0);
        } else {
            sa = sumCampusOverIndices(a, key, idxs);
            sb = sumCampusOverIndices(b, key, idxs);
        }
        if (sb !== sa) return sb - sa;
        return String(a.name || '').localeCompare(String(b.name || ''));
    });

    if (filter === 'top12') {
        list = list.slice(0, 12);
    } else if (filter === 'met') {
        if (key === 'bjs') {
            list = list.filter(c => Number(c.bjs_active || 0) > 0);
        } else {
            const tgt = Number(targets[key] || 2);
            list = list.filter(c => latestValueOverIndices(c, key, idxs) >= tgt);
        }
    } else if (filter === 'missed') {
        if (key === 'bjs') {
            list = list.filter(c => Number(c.bjs_active || 0) === 0);
        } else {
            const tgt = Number(targets[key] || 2);
            list = list.filter(c => latestValueOverIndices(c, key, idxs) < tgt);
        }
    }
    return list;
}

function renderKpiSlideData(key) {
    renderKpiInsightAndTable(key);
    if (SLIDE_NUM_TO_KEY[currentSlide] === key && slideViewMode[key] !== 'table') {
        renderKpiChart(key);
    }
}

function toggleKpiTableSort(key, col) {
    const cur = slideTableSort[key] || { col: 'name', dir: 'asc' };
    if (cur.col === col) {
        cur.dir = cur.dir === 'asc' ? 'desc' : 'asc';
    } else {
        cur.col = col;
        cur.dir = col === 'name' ? 'asc' : 'desc';
    }
    slideTableSort[key] = cur;
    renderKpiInsightAndTable(key);
}

function sortIndicatorHtml(key, col) {
    const cur = slideTableSort[key] || { col: 'name', dir: 'asc' };
    if (cur.col === col) {
        return `<span class="kpi-sort-icon is-active">${cur.dir === 'asc' ? '&#9650;' : '&#9660;'}</span>`;
    }
    return '<span class="kpi-sort-icon">&#8645;</span>';
}

function bjsStatusRank(c) {
    const totM = Number(c.ocss_total || 0);
    const rev = Number(c.bjs_revision || 0);
    const pend = Number(c.bjs_waiting || 0) + Number(c.bjs_revised || 0);
    const bjsAll = Number(c.bjs_active || 0);
    if (bjsAll > 0 && rev === 0) return 4000 + (totM > 0 ? (bjsAll / totM) : 0);
    if (bjsAll > 0 && rev > 0) return 3000 + bjsAll;
    if (pend > 0) return 2000 + pend;
    if (rev > 0) return 1000 + rev;
    return 0;
}

function sortCampusesForTable(key, campuses, activeMonths, targets) {
    const sortState = slideTableSort[key] || { col: 'name', dir: 'asc' };
    const col = sortState.col || 'name';
    const mul = sortState.dir === 'desc' ? -1 : 1;
    const idxs = activeMonths.map(m => m.idx);
    const lastM = activeMonths[activeMonths.length - 1] || { idx: 0 };

    return [...campuses].sort((a, b) => {
        let cmp = 0;
        if (col === 'name') {
            cmp = String(a.name || '').localeCompare(String(b.name || ''));
        } else if (col.startsWith('month_')) {
            const mIdx = Number(col.slice(6));
            cmp = Number((a[key] || [])[mIdx] || 0) - Number((b[key] || [])[mIdx] || 0);
        } else if (col === 'range') {
            const field = key === 'bjs' ? 'bjs_monthly_active' : key;
            cmp = sumCampusOverIndices(a, field, idxs) - sumCampusOverIndices(b, field, idxs);
        } else if (col === 'ocss_total') {
            cmp = Number(a.ocss_total || 0) - Number(b.ocss_total || 0);
        } else if (col === 'mou_uploaded') {
            cmp = Number(a.mou_uploaded || 0) - Number(b.mou_uploaded || 0);
        } else if (col === 'bjs_pending') {
            cmp = (Number(a.bjs_waiting || 0) + Number(a.bjs_revised || 0)) - (Number(b.bjs_waiting || 0) + Number(b.bjs_revised || 0));
        } else if (col === 'bjs_revision') {
            cmp = Number(a.bjs_revision || 0) - Number(b.bjs_revision || 0);
        } else if (col === 'bjs_active') {
            cmp = Number(a.bjs_active || 0) - Number(b.bjs_active || 0);
        } else if (col === 'status') {
            if (key === 'ocss') {
                const tgt = Number(targets.ocss || 60);
                const ra = Number(a.ocss_total || 0) >= tgt ? 1 : 0;
                const rb = Number(b.ocss_total || 0) >= tgt ? 1 : 0;
                cmp = ra - rb;
                if (cmp === 0) cmp = Number(a.ocss_total || 0) - Number(b.ocss_total || 0);
                if (cmp === 0) cmp = Number(a.bjs_active || 0) - Number(b.bjs_active || 0);
            } else if (key === 'bjs') {
                cmp = bjsStatusRank(a) - bjsStatusRank(b);
                if (cmp === 0) cmp = Number(a.bjs_active || 0) - Number(b.bjs_active || 0);
                if (cmp === 0) cmp = Number(a.mou_uploaded || 0) - Number(b.mou_uploaded || 0);
            } else {
                const tgt = Number(targets[key] || 2);
                const va = Number((a[key] || [])[lastM.idx] || 0);
                const vb = Number((b[key] || [])[lastM.idx] || 0);
                cmp = (va >= tgt ? 1 : 0) - (vb >= tgt ? 1 : 0);
                if (cmp === 0) cmp = va - vb;
                if (cmp === 0) cmp = sumCampusOverIndices(a, key, idxs) - sumCampusOverIndices(b, key, idxs);
            }
        }
        if (cmp !== 0) return cmp * mul;
        return String(a.name || '').localeCompare(String(b.name || ''));
    });
}

function renderKpiInsightAndTable(key) {
    const activeMonths = getActiveMonths();
    const idxs = activeMonths.map(m => m.idx);
    const lastM = activeMonths[activeMonths.length - 1] || { idx: 0, short: 'Bln Akhir', label: 'Bln Akhir' };
    const rangeLabel = getActiveRangeLabel();
    const targets = KPI_DATA.targets || { octe: 2, octh: 2, ocss: 60, ocfo: 5, ocfs: 5 };
    const campuses = sortCampusesForTable(key, getSelectedCampuses(), activeMonths, targets);
    const unitCount = campuses.length;
    const totals = computeSelectedTotals(campuses, idxs);

    const insightEl = document.getElementById('slideInsight_' + key);
    const thead = document.getElementById('tableHead_' + key);
    const tbody = document.getElementById('tableBody_' + key);
    const tfoot = document.getElementById('tableFoot_' + key);
    if (!thead || !tbody || !tfoot) return;

    if (key === 'ocss') {
        const tgt = Number(targets.ocss || 60);
        const totalMitra = Number(totals.ocss || 0);
        const totalBjs = Number(totals.bjs_active || 0);
        const metCount = campuses.filter(c => Number(c.ocss_total || 0) >= tgt).length;
        const rangeInputTotal = campuses.reduce((acc, c) => acc + sumCampusOverIndices(c, 'ocss', idxs), 0);

        if (insightEl) {
            insightEl.innerHTML = `Klaster aktif (${escapeHtml(KPI_DATA.activePmbPeriod || '-')}) mencatat <strong>${formatInt(totalMitra)} sekolah mitra</strong> (${formatInt(rangeInputTotal)} input pada ${escapeHtml(rangeLabel)}); <strong>${metCount}/${unitCount} kampus</strong> (${formatPct(metCount, unitCount)}) mencapai target &ge;${tgt} dan <strong>${formatInt(totalBjs)} BJS Aktif</strong>.`;
        }

        thead.innerHTML = `
            <tr>
                <th>No</th>
                <th class="kpi-th-sort" style="text-align:left;" onclick="toggleKpiTableSort('ocss', 'name')" title="Urutkan berdasarkan Nama Kampus">Nama Kampus ${sortIndicatorHtml('ocss', 'name')}</th>
                ${activeMonths.map(m => `<th class="kpi-th-sort" onclick="toggleKpiTableSort('ocss', 'month_${m.idx}')" title="Urutkan bulan ini">Input ${escapeHtml(m.short)} ${sortIndicatorHtml('ocss', 'month_' + m.idx)}</th>`).join('')}
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('ocss', 'range')" title="Urutkan Input Rentang">Input Rentang ${sortIndicatorHtml('ocss', 'range')}</th>
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('ocss', 'ocss_total')" title="Urutkan Total Mitra">Total Mitra ${sortIndicatorHtml('ocss', 'ocss_total')}</th>
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('ocss', 'bjs_active')" title="Urutkan BJS Aktif">Verif. BJS ${sortIndicatorHtml('ocss', 'bjs_active')}</th>
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('ocss', 'status')" title="Urutkan berdasarkan Status Target">Status Target ${sortIndicatorHtml('ocss', 'status')}</th>
            </tr>
        `;

        const colSums = activeMonths.map(m => campuses.reduce((acc, c) => acc + Number((c.ocss || [])[m.idx] || 0), 0));
        tbody.innerHTML = campuses.map((c, idx) => {
            const totMitra = Number(c.ocss_total || 0);
            const bjsAct = Number(c.bjs_active || 0);
            const rangeSum = sumCampusOverIndices(c, 'ocss', idxs);
            const okTgt = totMitra >= tgt;
            return `
                <tr>
                    <td>${idx + 1}</td>
                    <td style="text-align:left;"><strong>${escapeHtml(c.name)}</strong></td>
                    ${activeMonths.map(m => `<td class="kpr-mono">${formatInt((c.ocss || [])[m.idx] || 0)}</td>`).join('')}
                    <td class="kpr-mono cell-total">${formatInt(rangeSum)}</td>
                    <td class="kpr-mono ${okTgt ? 'cell-ok' : 'cell-miss'}">${formatInt(totMitra)}</td>
                    <td class="kpr-mono ${bjsAct > 0 ? 'cell-ok' : 'cell-miss'}">${formatInt(bjsAct)}</td>
                    <td><span class="${okTgt ? 'kpi-status-ok' : 'kpi-status-miss'}">${okTgt ? 'Tercapai' : 'Belum Tercapai'}</span></td>
                </tr>
            `;
        }).join('');

        tfoot.innerHTML = `
            <tr class="kpr-tfoot-row">
                <td colspan="2" style="text-align:left;">Total ${unitCount} Kampus (Capai Target &ge;${tgt}: ${metCount}/${unitCount} &middot; BJS Aktif: ${formatInt(totalBjs)}/${formatInt(totalMitra)})</td>
                ${colSums.map(v => `<td class="kpr-mono">${formatInt(v)}</td>`).join('')}
                <td class="kpr-mono">${formatInt(rangeInputTotal)}</td>
                <td class="kpr-mono">${formatInt(totalMitra)}</td>
                <td class="kpr-mono">${formatInt(totalBjs)}</td>
                <td>${metCount}/${unitCount} (${formatPct(metCount, unitCount)})</td>
            </tr>
        `;
        return;
    }

    if (key === 'bjs') {
        const totalMitra = Number(totals.ocss || 0);
        const totalMou = Number(totals.mou_uploaded || 0);
        const totalWait = Number(totals.bjs_waiting || 0) + Number(totals.bjs_revised || 0);
        const totalRev = Number(totals.bjs_revision || 0);
        const totalAct = Number(totals.bjs_active || 0);
        const anyBjsCampuses = campuses.filter(c => Number(c.bjs_active || 0) > 0).length;
        const rangeAct = campuses.reduce((acc, c) => acc + sumCampusOverIndices(c, 'bjs_monthly_active', idxs), 0);

        if (insightEl) {
            insightEl.innerHTML = `Dari <strong>${formatInt(totalMitra)} sekolah mitra</strong>, <strong>${formatInt(totalMou)} (${formatPct(totalMou, totalMitra)})</strong> telah unggah MoU dan <strong>${formatInt(totalAct)} (${formatPct(totalAct, totalMitra)})</strong> berstatus <strong>BJS Aktif</strong> (${formatInt(rangeAct)} terverifikasi pada ${escapeHtml(rangeLabel)}; ${anyBjsCampuses}/${unitCount} kampus aktif).`;
        }

        thead.innerHTML = `
            <tr>
                <th>No</th>
                <th class="kpi-th-sort" style="text-align:left;" onclick="toggleKpiTableSort('bjs', 'name')" title="Urutkan berdasarkan Nama Kampus">Nama Kampus ${sortIndicatorHtml('bjs', 'name')}</th>
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('bjs', 'ocss_total')" title="Urutkan Total Mitra">Total Mitra ${sortIndicatorHtml('bjs', 'ocss_total')}</th>
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('bjs', 'mou_uploaded')" title="Urutkan MoU Terupload">MoU Terupload ${sortIndicatorHtml('bjs', 'mou_uploaded')}</th>
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('bjs', 'bjs_pending')" title="Urutkan Menunggu/Direvisi">Menunggu / Direvisi ${sortIndicatorHtml('bjs', 'bjs_pending')}</th>
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('bjs', 'bjs_revision')" title="Urutkan Perlu Revisi">Perlu Revisi ${sortIndicatorHtml('bjs', 'bjs_revision')}</th>
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('bjs', 'range')" title="Urutkan BJS Aktif rentang">BJS Aktif (${escapeHtml(rangeLabel)}) ${sortIndicatorHtml('bjs', 'range')}</th>
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('bjs', 'bjs_active')" title="Urutkan Total BJS Aktif">Total BJS Aktif ${sortIndicatorHtml('bjs', 'bjs_active')}</th>
                <th class="kpi-th-sort" onclick="toggleKpiTableSort('bjs', 'status')" title="Urutkan berdasarkan Status Aktivasi">Status Aktivasi ${sortIndicatorHtml('bjs', 'status')}</th>
            </tr>
        `;

        tbody.innerHTML = campuses.map((c, idx) => {
            const totM = Number(c.ocss_total || 0);
            const mouU = Number(c.mou_uploaded || 0);
            const pend = Number(c.bjs_waiting || 0) + Number(c.bjs_revised || 0);
            const rev = Number(c.bjs_revision || 0);
            const bjsPeriod = sumCampusOverIndices(c, 'bjs_monthly_active', idxs);
            const bjsAll = Number(c.bjs_active || 0);
            const pct = totM > 0 ? ((bjsAll / totM) * 100).toFixed(1) : '0.0';

            let pillHtml = `<span class="kpi-status-miss">Belum Aktif</span>`;
            if (bjsAll > 0 && rev === 0) {
                pillHtml = `<span class="kpi-status-ok">Aktif (${pct}%)</span>`;
            } else if (bjsAll > 0 && rev > 0) {
                pillHtml = `<span class="kpi-status-warn">Parsial &middot; ${rev} Revisi</span>`;
            } else if (rev > 0) {
                pillHtml = `<span class="kpi-status-miss">Perlu Revisi (${rev})</span>`;
            } else if (pend > 0) {
                pillHtml = `<span class="kpi-status-warn">Proses Verif (${pend})</span>`;
            }

            return `
                <tr>
                    <td>${idx + 1}</td>
                    <td style="text-align:left;"><strong>${escapeHtml(c.name)}</strong></td>
                    <td class="kpr-mono ${totM > 0 ? '' : 'cell-miss'}">${formatInt(totM)}</td>
                    <td class="kpr-mono ${mouU > 0 ? 'cell-ok' : 'cell-miss'}">${formatInt(mouU)}</td>
                    <td class="kpr-mono">${formatInt(pend)}</td>
                    <td class="kpr-mono ${rev > 0 ? 'cell-miss' : ''}">${formatInt(rev)}</td>
                    <td class="kpr-mono cell-total">${formatInt(bjsPeriod)}</td>
                    <td class="kpr-mono ${bjsAll > 0 ? 'cell-ok' : 'cell-miss'}">${formatInt(bjsAll)}</td>
                    <td>${pillHtml}</td>
                </tr>
            `;
        }).join('');

        tfoot.innerHTML = `
            <tr class="kpr-tfoot-row">
                <td colspan="2" style="text-align:left;">Total ${unitCount} Kampus (Punya BJS Aktif: ${anyBjsCampuses}/${unitCount} &middot; Rasio: ${formatPct(totalAct, totalMitra)})</td>
                <td class="kpr-mono">${formatInt(totalMitra)}</td>
                <td class="kpr-mono">${formatInt(totalMou)}</td>
                <td class="kpr-mono">${formatInt(totalWait)}</td>
                <td class="kpr-mono">${formatInt(totalRev)}</td>
                <td class="kpr-mono">${formatInt(rangeAct)}</td>
                <td class="kpr-mono">${formatInt(totalAct)}</td>
                <td>${formatInt(totalAct)}/${formatInt(totalMitra)} (${formatPct(totalAct, totalMitra)})</td>
            </tr>
        `;
        return;
    }

    // Monthly-target KPIs: octe, octh, ocfo, ocfs
    const unitWords = { octe: 'event', octh: 'kegiatan', ocfo: 'peserta OJT', ocfs: 'spanduk' };
    const unitWord = unitWords[key] || 'kegiatan';
    const tgt = Number(targets[key] || 2);
    const colSums = activeMonths.map(m => campuses.reduce((acc, c) => acc + Number((c[key] || [])[m.idx] || 0), 0));
    const grandRangeTotal = colSums.reduce((a, b) => a + b, 0);
    const metPerMonth = activeMonths.map(m => campuses.filter(c => Number((c[key] || [])[m.idx] || 0) >= tgt).length);
    const metLast = metPerMonth[metPerMonth.length - 1] || 0;

    const topSorted = [...campuses].sort((a, b) => sumCampusOverIndices(b, key, idxs) - sumCampusOverIndices(a, key, idxs));
    const topStr = topSorted.slice(0, 2)
        .map(c => ({ name: shortenCampusName(c.name), val: sumCampusOverIndices(c, key, idxs) }))
        .filter(x => x.val > 0)
        .map(x => `${escapeHtml(x.name)} (${formatInt(x.val)} ${unitWord})`)
        .join(' dan ');

    if (insightEl) {
        const monthBreakdown = activeMonths.map((m, i) => `${escapeHtml(m.short)}: ${formatInt(colSums[i])}`).join(', ');
        insightEl.innerHTML = `Total capaian <strong>${formatInt(grandRangeTotal)} ${unitWord}</strong> sepanjang <strong>${escapeHtml(rangeLabel)}</strong> (${monthBreakdown}). Sebanyak <strong>${metLast} dari ${unitCount} kampus</strong> (${formatPct(metLast, unitCount)}) capai target (&ge;${tgt}) pada ${escapeHtml(lastM.short)}${topStr ? ', kontributor utama ' + topStr : ''}.`;
    }

    thead.innerHTML = `
        <tr>
            <th>No</th>
            <th class="kpi-th-sort" style="text-align:left;" onclick="toggleKpiTableSort('${key}', 'name')" title="Urutkan berdasarkan Nama Kampus">Nama Kampus ${sortIndicatorHtml(key, 'name')}</th>
            ${activeMonths.map(m => `<th class="kpi-th-sort" onclick="toggleKpiTableSort('${key}', 'month_${m.idx}')" title="Urutkan bulan ini">${escapeHtml(m.label)} ${sortIndicatorHtml(key, 'month_' + m.idx)}</th>`).join('')}
            <th class="kpi-th-sort" onclick="toggleKpiTableSort('${key}', 'range')" title="Urutkan berdasarkan Total rentang">Total (${activeMonths.length} Bln) ${sortIndicatorHtml(key, 'range')}</th>
            <th class="kpi-th-sort" onclick="toggleKpiTableSort('${key}', 'status')" title="Urutkan berdasarkan Status Tercapai / Belum Tercapai">Status ${escapeHtml(lastM.short)} ${sortIndicatorHtml(key, 'status')}</th>
        </tr>
    `;

    tbody.innerHTML = campuses.map((c, idx) => {
        const rangeSum = sumCampusOverIndices(c, key, idxs);
        const lastVal = Number((c[key] || [])[lastM.idx] || 0);
        const okLatest = lastVal >= tgt;
        return `
            <tr>
                <td>${idx + 1}</td>
                <td style="text-align:left;"><strong>${escapeHtml(c.name)}</strong></td>
                ${activeMonths.map(m => {
                    const v = Number((c[key] || [])[m.idx] || 0);
                    return `<td class="kpr-mono ${v >= tgt ? 'cell-ok' : 'cell-miss'}">${formatInt(v)}</td>`;
                }).join('')}
                <td class="kpr-mono cell-total">${formatInt(rangeSum)}</td>
                <td><span class="${okLatest ? 'kpi-status-ok' : 'kpi-status-miss'}">${okLatest ? 'Tercapai' : 'Belum Tercapai'}</span></td>
            </tr>
        `;
    }).join('');

    const metSummary = activeMonths.map((m, i) => `${escapeHtml(m.short)} ${metPerMonth[i]}`).join(' · ');
    tfoot.innerHTML = `
        <tr class="kpr-tfoot-row">
            <td colspan="2" style="text-align:left;">Total ${unitCount} Kampus (Capai Target: ${metSummary})</td>
            ${colSums.map(v => `<td class="kpr-mono">${formatInt(v)}</td>`).join('')}
            <td class="kpr-mono">${formatInt(grandRangeTotal)}</td>
            <td>${metLast}/${unitCount} (${formatPct(metLast, unitCount)})</td>
        </tr>
    `;
}

function computeAdaptiveBarLayout(campusCount, seriesCount, containerW) {
    const n = Math.max(1, Number(campusCount || 1));
    const s = Math.max(1, Number(seriesCount || 1));
    const safeContainerW = Math.max(420, Number(containerW || 920));

    const perCampusMinPx = Math.max(66, (s * 22) + 34);
    const desiredW = Math.max(safeContainerW, n * perCampusMinPx);
    const slotW = Math.max(40, (desiredW - 64) / n);

    let barCap = 24;
    let ratioCap = 0.78;
    if (n <= 2) {
        barCap = 62;
        ratioCap = 0.40;
    } else if (n <= 5) {
        barCap = 52;
        ratioCap = 0.58;
    } else if (n <= 8) {
        barCap = 42;
        ratioCap = 0.68;
    } else if (n <= 12) {
        barCap = 34;
        ratioCap = 0.74;
    }

    const barW = Math.max(12, Math.min(barCap, Math.floor((slotW * ratioCap) / s)));
    const barGapPx = n <= 5 ? 6 : (n <= 10 ? 5 : 3);
    const clusterPx = Math.min(slotW * 0.84, (s * barW) + (Math.max(0, s - 1) * barGapPx));
    const categoryPercentage = Math.max(0.20, Math.min(0.86, clusterPx / Math.max(1, slotW)));
    const barPercentage = s === 1 ? 0.85 : Math.max(0.74, Math.min(0.92, (s * barW) / Math.max(1, clusterPx)));

    let xMaxRot = 38;
    let xMinRot = 28;
    let xFontSize = 10;
    if (slotW >= 125) {
        xMaxRot = 0;
        xMinRot = 0;
        xFontSize = 11.5;
    } else if (slotW >= 85) {
        xMaxRot = 24;
        xMinRot = 18;
        xFontSize = 10.5;
    }

    const barRadius = barW >= 32 ? 6 : (barW >= 22 ? 4 : 3);
    const barLabelFontSize = barW >= 34 ? 11 : (barW >= 24 ? 10 : 9.5);

    return {
        desiredW,
        barW,
        categoryPercentage,
        barPercentage,
        barRadius,
        xMaxRot,
        xMinRot,
        xFontSize,
        barLabelFontSize,
    };
}

function renderKpiChart(key) {
    const canvas = document.getElementById('chartKpi_' + key);
    const inner = document.getElementById('chartInner_' + key);
    const scrollWrap = document.getElementById('chartScroll_' + key);
    const headlineEl = document.getElementById('chartHeadline_' + key);
    const helperEl = document.getElementById('chartHelper_' + key);
    const captionEl = document.getElementById('chartCaption_' + key);
    if (!canvas || typeof Chart === 'undefined') return;

    destroyChart('kpi_' + key);

    const activeMonths = getActiveMonths();
    const idxs = activeMonths.map(m => m.idx);
    const lastM = activeMonths[activeMonths.length - 1] || { short: 'Bln Akhir', label: 'Bln Akhir' };
    const rangeLabel = getActiveRangeLabel();
    const targets = KPI_DATA.targets || { octe: 2, octh: 2, ocss: 60, ocfo: 5, ocfs: 5 };
    const list = getFilteredSortedCampusesForChart(key);
    const selectedAll = getSelectedCampuses();
    const totalUnits = selectedAll.length;
    const selectedTotals = computeSelectedTotals(selectedAll, idxs);
    const txtColor = chartCommonTextColor();

    let datasets = [];
    let targetVal = null;
    let targetLbl = '';
    let seriesCount = 1;

    if (key === 'ocss') {
        const tgt = Number(targets.ocss || 60);
        if (ocssSeriesMode === 'monthly') {
            seriesCount = activeMonths.length;
            datasets = activeMonths.map((m, i) => ({
                label: 'Input ' + m.label,
                data: list.map(c => Number((c.ocss || [])[m.idx] || 0)),
                backgroundColor: EDITORIAL_PALETTE[m.idx % EDITORIAL_PALETTE.length],
            }));
            targetVal = null;
            if (headlineEl) headlineEl.textContent = `Distribusi input sekolah mitra per bulan (${rangeLabel}) di ${list.length} kampus`;
            if (captionEl) captionEl.textContent = `Satuan: sekolah mitra diinput per bulan pada rentang ${rangeLabel} · Geser horizontal untuk melihat semua kampus.`;
        } else {
            seriesCount = 2;
            datasets = [
                {
                    label: 'Total Sekolah Mitra (Klaster Aktif)',
                    data: list.map(c => Number(c.ocss_total || 0)),
                    backgroundColor: '#1D56D8',
                },
                {
                    label: 'Diverifikasi BJS (Aktif)',
                    data: list.map(c => Number(c.bjs_active || 0)),
                    backgroundColor: '#0A7E5C',
                },
            ];
            targetVal = tgt;
            targetLbl = 'Target: ' + tgt;
            if (headlineEl) headlineEl.textContent = `Sebanyak ${formatInt(selectedTotals.ocss || 0)} sekolah mitra tercatat, ${formatInt(selectedTotals.bjs_active || 0)} berstatus BJS Aktif`;
            if (captionEl) captionEl.textContent = `Satuan: jumlah sekolah mitra · Garis merah putus-putus menandai target klaster aktif (${tgt}).`;
        }
    } else if (key === 'bjs') {
        if (bjsSeriesMode === 'monthly') {
            seriesCount = activeMonths.length;
            datasets = activeMonths.map((m) => ({
                label: 'BJS Aktif (' + m.label + ')',
                data: list.map(c => Number((c.bjs_monthly_active || [])[m.idx] || 0)),
                backgroundColor: EDITORIAL_PALETTE[m.idx % EDITORIAL_PALETTE.length],
            }));
            if (headlineEl) headlineEl.textContent = `Verifikasi BJS Aktif per bulan sepanjang ${rangeLabel}`;
            if (captionEl) captionEl.textContent = `Satuan: sekolah terverifikasi BJS Aktif per bulan (bjs_verified_at) pada rentang ${rangeLabel}.`;
        } else {
            seriesCount = 3;
            datasets = [
                {
                    label: 'Total Sekolah Mitra',
                    data: list.map(c => Number(c.ocss_total || 0)),
                    backgroundColor: '#1D56D8',
                },
                {
                    label: 'MoU Terupload',
                    data: list.map(c => Number(c.mou_uploaded || 0)),
                    backgroundColor: '#D47316',
                },
                {
                    label: 'BJS Aktif Terverifikasi',
                    data: list.map(c => Number(c.bjs_active || 0)),
                    backgroundColor: '#0A7E5C',
                },
            ];
            if (headlineEl) {
                headlineEl.textContent = `Pipeline Aktivasi BJS: ${formatInt(selectedTotals.ocss || 0)} Mitra -> ${formatInt(selectedTotals.mou_uploaded || 0)} MoU -> ${formatInt(selectedTotals.bjs_active || 0)} BJS Aktif (${formatPct(selectedTotals.bjs_active || 0, selectedTotals.ocss || 0)})`;
            }
            if (captionEl) captionEl.textContent = `Satuan: jumlah sekolah · Diurutkan dari kampus dengan BJS Aktif terbanyak.`;
        }
    } else {
        const tgt = Number(targets[key] || 2);
        const unitWords = { octe: 'event', octh: 'kegiatan', ocfo: 'peserta OJT', ocfs: 'spanduk' };
        const unitWord = unitWords[key] || 'item';
        seriesCount = activeMonths.length;

        datasets = activeMonths.map((m) => ({
            label: m.label,
            data: list.map(c => Number((c[key] || [])[m.idx] || 0)),
            backgroundColor: EDITORIAL_PALETTE[m.idx % EDITORIAL_PALETTE.length],
        }));
        targetVal = tgt;
        targetLbl = 'Target: ' + tgt;

        const metLatest = selectedAll.filter(c => Number((c[key] || [])[lastM.idx] || 0) >= tgt).length;
        const leader = list[0];
        const leaderVal = leader ? sumCampusOverIndices(leader, key, idxs) : 0;

        if (headlineEl) {
            headlineEl.textContent = leaderVal > 0
                ? `${key.toUpperCase()}: ${shortenCampusName(leader.name)} memimpin (${formatInt(leaderVal)} ${unitWord}), ${metLatest}/${totalUnits} kampus penuhi target ${lastM.short}`
                : `Belum ada realisasi ${key.toUpperCase()} pada rentang ${rangeLabel}`;
        }
        if (captionEl) {
            captionEl.textContent = `Satuan: ${unitWord}/bulan · Rentang bagan: ${rangeLabel} · Angka di atas batang = realisasi aktual; garis merah putus-putus = target (${tgt}).`;
        }
    }

    if (helperEl) {
        helperEl.textContent = `Menampilkan ${list.length} dari ${totalUnits} kampus · ${activeMonths.length} bulan dipilih`;
    }

    // Adaptive bar geometry + dynamic horizontal scroll width based on campus count & viewport
    const containerW = scrollWrap ? Math.max(420, scrollWrap.clientWidth - 4) : 920;
    const layout = computeAdaptiveBarLayout(list.length, seriesCount, containerW);
    datasets = datasets.map(ds => ({
        ...ds,
        maxBarThickness: layout.barW,
        categoryPercentage: layout.categoryPercentage,
        barPercentage: layout.barPercentage,
        borderRadius: layout.barRadius,
    }));
    if (inner) {
        inner.style.width = layout.desiredW + 'px';
    }

    // Compute suggested max with headroom for labels + target line
    let maxDataVal = targetVal ? Number(targetVal) : 0;
    datasets.forEach(ds => {
        (ds.data || []).forEach(v => {
            if (Number(v) > maxDataVal) maxDataVal = Number(v);
        });
    });
    const suggestedMax = Math.max(5, Math.ceil(maxDataVal * 1.18));

    chartInstances['kpi_' + key] = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: list.map(c => shortenCampusName(c.name)),
            datasets,
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 240 },
            layout: { padding: { top: 20, right: 12, left: 4, bottom: 2 } },
            plugins: {
                legend: {
                    position: 'top',
                    align: 'start',
                    labels: {
                        color: txtColor,
                        boxWidth: 12,
                        boxHeight: 12,
                        font: { weight: '700', size: 11.5 },
                    },
                },
                kpiEditorial: {
                    targetValue: targetVal,
                    targetLabel: targetLbl,
                    showBarLabels: true,
                    barLabelFontSize: layout.barLabelFontSize,
                },
            },
            scales: {
                x: {
                    ticks: {
                        color: txtColor,
                        autoSkip: false,
                        maxRotation: layout.xMaxRot,
                        minRotation: layout.xMinRot,
                        font: { size: layout.xFontSize, weight: '600' },
                    },
                    grid: { display: false },
                },
                y: {
                    beginAtZero: true,
                    suggestedMax,
                    ticks: {
                        color: txtColor,
                        precision: 0,
                        font: { family: '"JetBrains Mono", monospace', size: 10.5 },
                    },
                    grid: { color: chartCommonGridColor() },
                },
            },
        },
    });
}

function getSelectedSlide8Campus() {
    const cid = Number(document.getElementById('slide8CampusSelect')?.value || 0);
    const selected = getSelectedCampuses();
    return selected.find(c => Number(c.id) === cid) || selected[0] || null;
}

function renderSlide8() {
    renderSlide8Chart();
    const campus = getSelectedSlide8Campus();
    const strat = document.getElementById('slide8StrategySelect')?.value || 'octe';
    const tbody = document.getElementById('slide8TableBody');
    const titleEl = document.getElementById('slide8TableTitle');
    const countEl = document.getElementById('slide8ItemCount');
    if (!tbody) return;

    if (!campus) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:16px;">Belum ada data kampus untuk pilihan ini.</td></tr>';
        return;
    }

    const items = (campus.items || {})[strat] || [];
    if (titleEl) titleEl.textContent = `Kegiatan ${strat.toUpperCase()} — ${campus.name}`;
    if (countEl) countEl.textContent = `${items.length} item`;

    if (items.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; padding:18px; opacity:0.7;">Belum ada catatan ${strat.toUpperCase()} pada rentang/klaster ini.</td></tr>`;
        return;
    }

    tbody.innerHTML = items.map((row, idx) => `
        <tr>
            <td>${idx + 1}</td>
            <td><strong>${escapeHtml(row.title)}</strong></td>
            <td>${escapeHtml(row.date)}</td>
            <td><span class="kpi-badge-soft badge-blue">${escapeHtml(row.doc_info)}</span></td>
            <td><span class="kpi-badge-soft badge-green">${escapeHtml(row.status)}</span></td>
        </tr>
    `).join('');
}

function renderSlide8Chart() {
    const canvas = document.getElementById('chartSlide8Campus');
    if (!canvas || typeof Chart === 'undefined') return;
    destroyChart('slide8');
    const campus = getSelectedSlide8Campus();
    if (!campus) return;

    const activeMonths = getActiveMonths();
    const titleEl = document.getElementById('slide8ChartTitle');
    const subEl = document.getElementById('slide8ChartSub');
    if (titleEl) titleEl.textContent = `Grafik 5 KPI & BJS — ${shortenCampusName(campus.name)}`;
    if (subEl) subEl.textContent = `Rentang aktif: ${getActiveRangeLabel()}`;

    const txtColor = chartCommonTextColor();
    const stratKeys = ['octe', 'octh', 'ocss', 'ocfo', 'ocfs', 'bjs_monthly_active'];
    const wrapW = canvas.parentElement?.clientWidth || 460;
    const layout = computeAdaptiveBarLayout(6, activeMonths.length, wrapW);

    chartInstances['slide8'] = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: ['OCTE', 'OCTH', 'OCSS (Input)', 'OCFO', 'OCFS', 'BJS Aktif'],
            datasets: activeMonths.map((m) => ({
                label: m.short,
                data: stratKeys.map(k => Number((campus[k] || [])[m.idx] || 0)),
                backgroundColor: EDITORIAL_PALETTE[m.idx % EDITORIAL_PALETTE.length],
                maxBarThickness: layout.barW,
                categoryPercentage: layout.categoryPercentage,
                barPercentage: layout.barPercentage,
                borderRadius: layout.barRadius,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            layout: { padding: { top: 18 } },
            plugins: {
                legend: { labels: { color: txtColor, font: { weight: '700' } } },
                kpiEditorial: { showBarLabels: true, targetValue: null, barLabelFontSize: layout.barLabelFontSize },
            },
            scales: {
                x: { ticks: { color: txtColor }, grid: { display: false } },
                y: { beginAtZero: true, ticks: { color: txtColor, precision: 0 }, grid: { color: chartCommonGridColor() } },
            },
        },
    });
}

let kpiChartResizeTimer = null;
window.addEventListener('resize', () => {
    clearTimeout(kpiChartResizeTimer);
    kpiChartResizeTimer = setTimeout(() => rebuildAllCharts(), 120);
});
document.addEventListener('fullscreenchange', () => {
    setTimeout(() => rebuildAllCharts(), 120);
});

function renderSlide9() {
    const val = document.getElementById('slide9CampusSelect')?.value || 'all';
    const titleEl = document.getElementById('slide9Title');
    const pillsEl = document.getElementById('slide9Pills');
    const cardsEl = document.getElementById('slide9Cards');
    const footerLeft = document.getElementById('slide9FooterLeft');
    if (!pillsEl || !cardsEl) return;

    const campuses = getSelectedCampuses();
    const targets = KPI_DATA.targets || { octe: 2, octh: 2, ocss: 60, ocfo: 5, ocfs: 5 };
    const activeMonths = getActiveMonths();
    const idxs = activeMonths.map(m => m.idx);
    const lastM = activeMonths[activeMonths.length - 1] || { idx: 0, short: 'Bln Akhir' };
    const rangeLabel = getActiveRangeLabel();
    if (footerLeft) {
        footerLeft.textContent = `${KPI_DATA.institutionName || 'BSI Grup'} · Evaluasi KPI Markom (${rangeLabel})`;
    }

    if (val === 'all') {
        if (titleEl) titleEl.textContent = `Prioritas Akselerasi KPI & Aktivasi BJS — Kampus Terpilih (${campuses.length} Unit)`;
        const totalUnits = campuses.length || 1;
        const metCounts = {
            octe: campuses.filter(c => Number((c.octe || [])[lastM.idx] || 0) >= targets.octe).length,
            octh: campuses.filter(c => Number((c.octh || [])[lastM.idx] || 0) >= targets.octh).length,
            ocss: campuses.filter(c => Number(c.ocss_total || 0) >= targets.ocss).length,
            ocfo: campuses.filter(c => Number((c.ocfo || [])[lastM.idx] || 0) >= targets.ocfo).length,
            ocfs: campuses.filter(c => Number((c.ocfs || [])[lastM.idx] || 0) >= targets.ocfs).length,
            bjsAny: campuses.filter(c => Number(c.bjs_active || 0) > 0).length,
        };
        const zeroCampuses = campuses.filter(c =>
            (Number((c.octe || [])[lastM.idx] || 0) + Number((c.octh || [])[lastM.idx] || 0) + Number((c.ocfs || [])[lastM.idx] || 0)) === 0
        ).length;
        const totals = computeSelectedTotals(campuses, idxs);

        pillsEl.innerHTML = [
            { lbl: `1. OCTE (${lastM.short}): ${metCounts.octe}/${totalUnits}`, ok: metCounts.octe >= totalUnits / 2 },
            { lbl: `2. OCTH (${lastM.short}): ${metCounts.octh}/${totalUnits}`, ok: metCounts.octh >= totalUnits / 2 },
            { lbl: `3. OCTS/OCSS: ${metCounts.ocss}/${totalUnits} (>=${targets.ocss})`, ok: metCounts.ocss >= totalUnits / 2 },
            { lbl: `4. OCFO (${lastM.short}): ${metCounts.ocfo}/${totalUnits}`, ok: metCounts.ocfo >= totalUnits / 2 },
            { lbl: `5. OCFS (${lastM.short}): ${metCounts.ocfs}/${totalUnits}`, ok: metCounts.ocfs >= totalUnits / 2 },
            { lbl: `6. BJS Aktif: ${totals.bjs_active || 0}/${totals.ocss || 0} (${formatPct(totals.bjs_active || 0, totals.ocss || 0)})`, ok: (totals.bjs_active || 0) > 0 },
        ].map(p => `<span class="kpi-closing-pill ${p.ok ? 'pill-ok' : 'pill-warn'}">${escapeHtml(p.lbl)}</span>`).join('');

        cardsEl.innerHTML = `
            <div class="kpi-action-card">
                <h3>1. Akselerasi Aktivasi BJS &amp; Verifikasi MoU</h3>
                <p>Dari <strong>${formatInt(totals.ocss || 0)} sekolah</strong> di klaster PMB aktif, <strong>${formatInt(totals.mou_uploaded || 0)}</strong> telah unggah MoU dan <strong>${formatInt(totals.bjs_active || 0)}</strong> berstatus BJS Aktif (<strong>${formatInt(totals.bjs_revision || 0)} perlu revisi</strong>). Kejar unggahan MoU bagi ${formatInt(totals.no_mou || 0)} mitra tersisa.</p>
            </div>
            <div class="kpi-action-card">
                <h3>2. Pendampingan ${zeroCampuses} Kampus Minim Aktivitas</h3>
                <p>Terdapat <strong>${zeroCampuses} unit kampus</strong> dengan realisasi nol pada OCTE, OCTH, dan OCFS di bulan ${escapeHtml(lastM.short)}. Jadwalkan minimal ${targets.octe} event &amp; ${targets.octh} hangout lebih awal agar target terpenuhi.</p>
            </div>
            <div class="kpi-action-card">
                <h3>3. Pemasangan Spanduk (OCFS) &amp; Peserta OJT (OCFO)</h3>
                <p>Pada ${escapeHtml(lastM.short)}, OCFO terpenuhi oleh <strong>${metCounts.ocfo}/${totalUnits} kampus</strong> dan OCFS oleh <strong>${metCounts.ocfs}/${totalUnits} kampus</strong>. Pastikan tanggal pasang spanduk (<code>installed_at</code>) &amp; periode magang OJT terinput akurat.</p>
            </div>
            <div class="kpi-action-card">
                <h3>4. Kelengkapan 4 Dokumen Event (OCTE &amp; OCTH)</h3>
                <p>Setiap event yang disetujui wajib melengkapi <strong>4 dokumen</strong> (Proposal, Laporan, Dokumentasi Foto, dan Video) agar sah terhitung <em>Selesai</em> pada rekap KPI Markom.</p>
            </div>
        `;
        return;
    }

    const campus = campuses.find(c => String(c.id) === String(val));
    if (!campus) return;
    if (titleEl) titleEl.textContent = `Rekomendasi Akselerasi — ${campus.name}`;

    const metrics = [
        { key: '1. OCTE', cur: Number((campus.octe || [])[lastM.idx] || 0), tgt: targets.octe },
        { key: '2. OCTH', cur: Number((campus.octh || [])[lastM.idx] || 0), tgt: targets.octh },
        { key: '3. OCSS', cur: Number(campus.ocss_total || 0), tgt: targets.ocss },
        { key: '4. OCFO', cur: Number((campus.ocfo || [])[lastM.idx] || 0), tgt: targets.ocfo },
        { key: '5. OCFS', cur: Number((campus.ocfs || [])[lastM.idx] || 0), tgt: targets.ocfs },
    ];

    pillsEl.innerHTML = metrics.map(m => {
        const gap = Math.max(0, m.tgt - m.cur);
        const ok = gap === 0;
        const text = ok ? `${m.key}: ${m.cur}/${m.tgt} (Tercapai)` : `${m.key}: ${m.cur}/${m.tgt} (Kurang ${gap})`;
        return `<span class="kpi-closing-pill ${ok ? 'pill-ok' : 'pill-warn'}">${escapeHtml(text)}</span>`;
    }).join('') + `<span class="kpi-closing-pill ${Number(campus.bjs_active || 0) > 0 ? 'pill-ok' : 'pill-warn'}">6. BJS Aktif: ${Number(campus.bjs_active || 0)}/${Number(campus.ocss_total || 0)}</span>`;

    cardsEl.innerHTML = `
        <div class="kpi-action-card">
            <h3>1. Event &amp; Hangout (${escapeHtml(lastM.short)})</h3>
            <p>Realisasi OCTE: <strong>${metrics[0].cur}/${metrics[0].tgt}</strong> dan OCTH: <strong>${metrics[1].cur}/${metrics[1].tgt}</strong>. Ajukan proposal lebih awal agar approval &amp; 4 dokumen selesai sebelum akhir bulan.</p>
        </div>
        <div class="kpi-action-card">
            <h3>2. Kemitraan Sekolah &amp; Aktivasi BJS</h3>
            <p>Klaster aktif: <strong>${campus.ocss_total || 0}/${targets.ocss} mitra</strong>, MoU terupload <strong>${campus.mou_uploaded || 0}</strong>, BJS Aktif <strong>${campus.bjs_active || 0}</strong> (${campus.bjs_revision || 0} perlu revisi).</p>
        </div>
        <div class="kpi-action-card">
            <h3>3. Peserta Magang OJT (OCFO)</h3>
            <p>Peserta OJT aktif pada ${escapeHtml(lastM.short)}: <strong>${metrics[3].cur}/${metrics[3].tgt}</strong>. Pastikan periode magang OJT tercatat di modul One Campus Five OJT.</p>
        </div>
        <div class="kpi-action-card">
            <h3>4. Pemasangan Spanduk (OCFS)</h3>
            <p>Spanduk terpasang pada ${escapeHtml(lastM.short)}: <strong>${metrics[4].cur}/${metrics[4].tgt} titik</strong>. Lengkapi titik strategis sekolah &amp; foto bukti pemasangan.</p>
        </div>
    `;
}

function escapeHtml(text) {
    return String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function getActiveTemplateKey() {
    const shell = document.getElementById('kpiDeckShell');
    if (!shell) return 'executive-navy';
    if (shell.classList.contains('tpl-modern-light')) return 'modern-light';
    if (shell.classList.contains('tpl-midnight-pro')) return 'midnight-pro';
    return 'executive-navy';
}

function pptHex(color, fallback = '1D4ED8') {
    const clean = String(color || '').replace('#', '').trim().toUpperCase();
    return /^[0-9A-F]{6}$/.test(clean) ? clean : fallback;
}

async function resolveLogoPngDataUrl() {
    const imgEl = document.getElementById('kpiLogoPreviewImg') || document.getElementById('kpiDeckTopLogo');
    const src = imgEl && imgEl.style.display !== 'none' ? imgEl.src : KPI_INITIAL_LOGO;
    if (!src) return null;

    return await new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => {
            try {
                const w = img.naturalWidth || img.width || 240;
                const h = img.naturalHeight || img.height || 120;
                const canvas = document.createElement('canvas');
                canvas.width = Math.min(480, Math.max(64, w));
                canvas.height = Math.round(canvas.width * (h / w));
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                resolve({ data: canvas.toDataURL('image/png'), ratio: w / h });
            } catch (err) {
                resolve(null);
            }
        };
        img.onerror = () => resolve(null);
        img.src = src;
    });
}

async function downloadKpiPptx(btn) {
    if (typeof PptxGenJS === 'undefined') {
        alert('Library PptxGenJS belum selesai dimuat. Pastikan koneksi internet aktif lalu coba lagi.');
        return;
    }

    const originalText = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = 'Menyusun PPTX...';
    }

    try {
        const colors = getBrandColors();
        const tpl = getActiveTemplateKey();
        const C_PRIMARY = pptHex(colors.primary, '1D4ED8');
        const C_ACCENT = pptHex(colors.accent, 'F59E0B');
        const C_DARK = pptHex(colors.dark, '0B1120');
        const C_GREEN = '0A7E5C';
        const C_RED = '991B1B';
        const isAllDark = tpl === 'midnight-pro';
        const isHeroLight = tpl === 'modern-light';
        const contentBg = isAllDark ? C_DARK : 'FFFFFF';
        const contentCardBg = isAllDark ? '1E293B' : 'FFFFFF';
        const contentText = isAllDark ? 'F8FAFC' : '0F172A';
        const contentMuted = isAllDark ? '94A3B8' : '64748B';
        const contentBorder = isAllDark ? '334155' : 'E2E8F0';
        const heroBg = isHeroLight ? 'FFFFFF' : C_DARK;
        const heroText = isHeroLight ? '0F172A' : 'FFFFFF';
        const heroSub = isHeroLight ? '475569' : 'CBD5E1';

        const pptx = new PptxGenJS();
        pptx.layout = 'LAYOUT_WIDE';
        pptx.title = `Laporan KPI 5 Strategi & Aktivasi BJS — ${KPI_DATA.institutionShort || 'BSI Grup'}`;
        pptx.author = 'EventHub DMER (Markom)';

        const logoInfo = await resolveLogoPngDataUrl();
        const activeMonths = getActiveMonths();
        const idxs = activeMonths.map(m => m.idx);
        const lastM = activeMonths[activeMonths.length - 1] || { idx: 0, short: 'Bln Akhir', label: 'Bln Akhir' };
        const activeRangeLabel = getActiveRangeLabel();
        const targets = KPI_DATA.targets || { octe: 2, octh: 2, ocss: 60, ocfo: 5, ocfs: 5 };
        const campuses = [...getSelectedCampuses()];
        const totals = computeSelectedTotals(campuses, idxs);
        const pptColors = activeMonths.map(m => pptHex(EDITORIAL_PALETTE[m.idx % EDITORIAL_PALETTE.length]));

        const addHeader = (slide, eyebrow, titleText, rightText) => {
            slide.background = { color: contentBg };
            if (tpl === 'modern-light') {
                slide.addShape(pptx.ShapeType.rect, { x: 0, y: 0, w: 13.33, h: 0.08, fill: { color: C_PRIMARY } });
            }
            slide.addText(eyebrow.toUpperCase(), { x: 0.55, y: 0.3, w: 9.2, h: 0.25, fontSize: 10, bold: true, color: C_PRIMARY });
            slide.addText(titleText, { x: 0.55, y: 0.52, w: 9.5, h: 0.45, fontSize: 19, bold: true, color: contentText });
            if (rightText) {
                slide.addText(rightText, { x: 9.6, y: 0.45, w: 3.15, h: 0.35, fontSize: 10, color: contentMuted, align: 'right' });
            }
            if (logoInfo) {
                const lh = 0.36;
                const lw = Math.min(1.2, lh * (logoInfo.ratio || 1.6));
                slide.addImage({ data: logoInfo.data, x: 13.33 - 0.55 - lw, y: 0.22, w: lw, h: lh });
            }
        };

        // 1. SLIDE COVER & 6 SCORECARD CARDS (CENTERED 3x2 GRID)
        const s1 = pptx.addSlide();
        s1.background = { color: heroBg };
        if (isHeroLight) {
            s1.addShape(pptx.ShapeType.rect, { x: 0, y: 0, w: 13.33, h: 0.1, fill: { color: C_PRIMARY } });
        }
        if (logoInfo) {
            const lh = 0.56;
            const lw = Math.min(1.9, lh * (logoInfo.ratio || 1.6));
            s1.addImage({ data: logoInfo.data, x: 0.65, y: 0.36, w: lw, h: lh });
        }
        s1.addText(KPI_DATA.subtitle || 'BSI GRUP · DMER (MARKOM)', {
            x: logoInfo ? 2.4 : 0.65, y: 0.42, w: 6.5, h: 0.32,
            fontSize: 10.5, bold: true, color: isHeroLight ? C_PRIMARY : 'BAE6FD',
        });
        s1.addText('Laporan Capaian KPI', { x: 0.9, y: 0.96, w: 11.53, h: 0.68, fontSize: 34, bold: true, color: heroText, align: 'center' });
        s1.addText(`5 Strategi & Aktivasi BJS — ${KPI_DATA.institutionShort || 'BSI Grup'}`, { x: 0.9, y: 1.64, w: 11.53, h: 0.62, fontSize: 29, bold: true, color: isHeroLight ? C_PRIMARY : C_ACCENT, align: 'center' });
        s1.addText(
            `Evaluasi ${campuses.length} unit kampus periode ${activeRangeLabel}: 1. OCTE, 2. OCTH, 3. OCTS/OCSS (klaster ${KPI_DATA.activePmbPeriod || '-'}), 4. OCFO, 5. OCFS, dan 6. Aktivasi BJS.`,
            { x: 1.25, y: 2.34, w: 10.83, h: 0.65, fontSize: 13.5, color: heroSub, align: 'center' }
        );

        const heroCards = [
            { lbl: '1. OCTE (Two Event)', val: formatInt(totals.octe), sub: `Target ${targets.octe}/bln`, col: C_GREEN },
            { lbl: '2. OCTH (Two Hangout)', val: formatInt(totals.octh), sub: `Target ${targets.octh}/bln`, col: C_ACCENT },
            { lbl: '3. OCTS / OCSS (Sixty)', val: formatInt(totals.ocss), sub: `Target ${targets.ocss}/kampus`, col: C_PRIMARY },
            { lbl: '4. OCFO (Five OJT)', val: formatInt(totals.ocfo), sub: `Target ${targets.ocfo}/bln`, col: heroSub },
            { lbl: '5. OCFS (Five Spanduk)', val: formatInt(totals.ocfs), sub: `Target ${targets.ocfs}/bln`, col: C_RED },
            { lbl: '6. Aktivasi BJS', val: formatInt(totals.bjs_active), sub: `${formatPct(totals.bjs_active || 0, totals.ocss || 0)} · ${formatInt(totals.mou_uploaded || 0)} MoU`, col: C_GREEN },
        ];
        const cardW = 3.82;
        const cardH = 1.56;
        const cardGapX = 0.24;
        const startX = (13.33 - (cardW * 3 + cardGapX * 2)) / 2;
        heroCards.forEach((hc, idx) => {
            const col = idx % 3;
            const row = Math.floor(idx / 3);
            const cx = startX + col * (cardW + cardGapX);
            const cy = row === 0 ? 3.35 : 5.13;
            s1.addShape(pptx.ShapeType.roundRect, {
                x: cx, y: cy, w: cardW, h: cardH,
                fill: { color: isHeroLight ? 'F1F5F9' : '1E293B' },
                line: { color: isHeroLight ? 'CBD5E1' : '334155', pt: 1.2 },
                rectRadius: 0.12,
            });
            s1.addText(hc.lbl, { x: cx + 0.2, y: cy + 0.16, w: cardW - 0.4, h: 0.28, fontSize: 11.5, bold: true, color: heroSub });
            s1.addText(hc.val, { x: cx + 0.2, y: cy + 0.48, w: cardW - 0.4, h: 0.62, fontSize: 28, bold: true, color: heroText });
            s1.addText(hc.sub, { x: cx + 0.2, y: cy + 1.14, w: cardW - 0.4, h: 0.3, fontSize: 10.5, bold: true, color: hc.col });
        });

        // Helper: Monthly KPI slide (OCTE, OCTH, OCFO, OCFS)
        const addMonthlyKpiSlide = (partLabel, key, titleTxt, tgt) => {
            const sl = pptx.addSlide();
            addHeader(sl, `BAGIAN ${partLabel} · ${key.toUpperCase()}`, titleTxt, `Rentang: ${activeRangeLabel} · Target: ${tgt}/bln`);
            const sorted = [...campuses].sort((a, b) => sumCampusOverIndices(b, key, idxs) - sumCampusOverIndices(a, key, idxs)).slice(0, 16);
            sl.addShape(pptx.ShapeType.roundRect, { x: 0.55, y: 1.15, w: 12.23, h: 5.95, fill: { color: contentCardBg }, line: { color: contentBorder, pt: 1 }, rectRadius: 0.08 });
            if (sorted.length > 0) {
                const cLabels = sorted.map(i => shortenCampusName(i.name).slice(0, 18));
                sl.addChart(pptx.ChartType.bar, activeMonths.map((m) => ({
                    name: m.label,
                    labels: cLabels,
                    values: sorted.map(i => Number((i[key] || [])[m.idx] || 0)),
                })), {
                    x: 0.72, y: 1.32, w: 11.9, h: 5.6,
                    barGrouping: 'clustered',
                    chartColors: pptColors,
                    showLegend: true, legendPos: 't', showValue: true,
                    dataLabelFontSize: 8, catAxisLabelFontSize: 8.5,
                    valAxisLabelColor: contentMuted, catAxisLabelColor: contentMuted,
                });
            }
        };

        // 2. OCTE & 3. OCTH
        addMonthlyKpiSlide('1/6', 'octe', '1. One Campus Two Event (OCTE) — Top 16 Kampus', targets.octe);
        addMonthlyKpiSlide('2/6', 'octh', '2. One Campus Two Hangout (OCTH) — Top 16 Kampus', targets.octh);

        // 4. OCTS / OCSS
        const s4 = pptx.addSlide();
        addHeader(s4, 'BAGIAN 3/6 · OCTS / OCSS', '3. One Campus Sixty School (OCTS / OCSS)', `${totals.ocss || 0} Mitra · Target ${targets.ocss}/kampus`);
        const topOcss = [...campuses].sort((a, b) => Number(b.ocss_total || 0) - Number(a.ocss_total || 0)).slice(0, 12);
        s4.addShape(pptx.ShapeType.roundRect, { x: 0.55, y: 1.15, w: 6.0, h: 5.95, fill: { color: contentCardBg }, line: { color: contentBorder, pt: 1 }, rectRadius: 0.08 });
        s4.addText('Total Sekolah Mitra vs. BJS Aktif (Top 12)', { x: 0.72, y: 1.28, w: 5.65, h: 0.3, fontSize: 11.5, bold: true, color: contentText });
        if (topOcss.length > 0) {
            const sLabels = topOcss.map(i => shortenCampusName(i.name).slice(0, 16));
            s4.addChart(pptx.ChartType.bar, [
                { name: 'Total Mitra', labels: sLabels, values: topOcss.map(i => Number(i.ocss_total || 0)) },
                { name: 'BJS Aktif', labels: sLabels, values: topOcss.map(i => Number(i.bjs_active || 0)) },
            ], {
                x: 0.7, y: 1.65, w: 5.7, h: 5.3,
                barGrouping: 'clustered', chartColors: ['1D56D8', C_GREEN],
                showLegend: true, legendPos: 't', showValue: true, dataLabelFontSize: 8,
                catAxisLabelFontSize: 8, valAxisLabelColor: contentMuted, catAxisLabelColor: contentMuted,
            });
        }
        s4.addShape(pptx.ShapeType.roundRect, { x: 6.78, y: 1.15, w: 6.0, h: 5.95, fill: { color: contentCardBg }, line: { color: contentBorder, pt: 1 }, rectRadius: 0.08 });
        s4.addText(`Input Sekolah Baru per Bulan (${activeRangeLabel})`, { x: 6.95, y: 1.28, w: 5.65, h: 0.3, fontSize: 11.5, bold: true, color: contentText });
        s4.addChart(pptx.ChartType.bar, [{
            name: 'Input Sekolah Baru',
            labels: activeMonths.map(m => m.label),
            values: activeMonths.map(m => campuses.reduce((acc, c) => acc + Number((c.ocss || [])[m.idx] || 0), 0)),
        }], {
            x: 6.92, y: 1.65, w: 5.7, h: 5.3,
            chartColors: ['1D56D8'], showLegend: true, legendPos: 't', showValue: true,
            valAxisLabelColor: contentMuted, catAxisLabelColor: contentMuted,
        });

        // 5. OCFO & 6. OCFS
        addMonthlyKpiSlide('4/6', 'ocfo', '4. One Campus Five OJT (OCFO) — Top 16 Kampus', targets.ocfo);
        addMonthlyKpiSlide('5/6', 'ocfs', '5. One Campus Five Spanduk (OCFS) — Top 16 Kampus', targets.ocfs);

        // 7. AKTIVASI BJS
        const s7 = pptx.addSlide();
        addHeader(s7, 'BAGIAN 6/6 · AKTIVASI BJS', '6. Aktivasi BJS — Pipeline MoU & Keaktifan Mitra', `${totals.bjs_active || 0}/${totals.ocss || 0} BJS Aktif (${formatPct(totals.bjs_active || 0, totals.ocss || 0)})`);
        const topBjs = [...campuses].sort((a, b) => Number(b.bjs_active || 0) - Number(a.bjs_active || 0) || Number(b.mou_uploaded || 0) - Number(a.mou_uploaded || 0)).slice(0, 12);
        s7.addShape(pptx.ShapeType.roundRect, { x: 0.55, y: 1.15, w: 7.45, h: 5.95, fill: { color: contentCardBg }, line: { color: contentBorder, pt: 1 }, rectRadius: 0.08 });
        s7.addText('Pipeline: Mitra -> MoU Terupload -> BJS Aktif (Top 12)', { x: 0.72, y: 1.28, w: 7.1, h: 0.3, fontSize: 11.5, bold: true, color: contentText });
        if (topBjs.length > 0) {
            const bLabels = topBjs.map(i => shortenCampusName(i.name).slice(0, 16));
            s7.addChart(pptx.ChartType.bar, [
                { name: 'Total Mitra', labels: bLabels, values: topBjs.map(i => Number(i.ocss_total || 0)) },
                { name: 'MoU Terupload', labels: bLabels, values: topBjs.map(i => Number(i.mou_uploaded || 0)) },
                { name: 'BJS Aktif', labels: bLabels, values: topBjs.map(i => Number(i.bjs_active || 0)) },
            ], {
                x: 0.68, y: 1.65, w: 7.2, h: 5.3,
                barGrouping: 'clustered', chartColors: ['1D56D8', 'D47316', C_GREEN],
                showLegend: true, legendPos: 't', showValue: true, dataLabelFontSize: 7.5,
                catAxisLabelFontSize: 8, valAxisLabelColor: contentMuted, catAxisLabelColor: contentMuted,
            });
        }
        s7.addShape(pptx.ShapeType.roundRect, { x: 8.22, y: 1.15, w: 4.56, h: 5.95, fill: { color: contentCardBg }, line: { color: contentBorder, pt: 1 }, rectRadius: 0.08 });
        s7.addText(`Verifikasi BJS Aktif / Bln (${activeRangeLabel})`, { x: 8.38, y: 1.28, w: 4.2, h: 0.3, fontSize: 11.5, bold: true, color: contentText });
        s7.addChart(pptx.ChartType.bar, [{
            name: 'BJS Aktif',
            labels: activeMonths.map(m => m.label),
            values: activeMonths.map(m => campuses.reduce((acc, c) => acc + Number((c.bjs_monthly_active || [])[m.idx] || 0), 0)),
        }], {
            x: 8.35, y: 1.65, w: 4.3, h: 5.3,
            chartColors: [C_GREEN], showLegend: true, legendPos: 't', showValue: true,
            valAxisLabelColor: contentMuted, catAxisLabelColor: contentMuted,
        });

        // 8. MATRIKS LENGKAP SELURUH KAMPUS (PAGINATED 14 BARIS / SLIDE)
        const pageSize = 14;
        const totalPages = Math.max(1, Math.ceil(campuses.length / pageSize));
        for (let page = 0; page < totalPages; page++) {
            const slice = campuses.slice(page * pageSize, (page + 1) * pageSize);
            const sm = pptx.addSlide();
            const pageTitle = totalPages > 1
                ? `Matriks KPI & BJS Seluruh Kampus (Bagian ${page + 1} / ${totalPages})`
                : `Matriks KPI & BJS Seluruh Kampus (${campuses.length} Unit)`;
            addHeader(sm, 'MATRIKS KINERJA LENGKAP', pageTitle, `Evaluasi ${lastM.label} · Rentang ${activeRangeLabel}`);

            const tblRows = [[
                { text: 'No', options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: 'Nama Kampus', options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' } } },
                { text: `OCTE (${lastM.short}/Tot)`, options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: `OCTH (${lastM.short}/Tot)`, options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: 'OCTS (Mitra)', options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: `OCFO (${lastM.short}/Tot)`, options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: `OCFS (${lastM.short}/Tot)`, options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: 'BJS Aktif / MoU', options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
            ]];

            slice.forEach((c, idx) => {
                const rowNo = page * pageSize + idx + 1;
                const eL = Number((c.octe || [])[lastM.idx] || 0), eSum = sumCampusOverIndices(c, 'octe', idxs);
                const hL = Number((c.octh || [])[lastM.idx] || 0), hSum = sumCampusOverIndices(c, 'octh', idxs);
                const sTot = Number(c.ocss_total || 0);
                const oL = Number((c.ocfo || [])[lastM.idx] || 0), oSum = sumCampusOverIndices(c, 'ocfo', idxs);
                const fL = Number((c.ocfs || [])[lastM.idx] || 0), fSum = sumCampusOverIndices(c, 'ocfs', idxs);
                const bAct = Number(c.bjs_active || 0), mUp = Number(c.mou_uploaded || 0);

                const cellStyle = (ok) => ok
                    ? { color: C_GREEN, bold: true, fill: { color: contentCardBg }, align: 'center' }
                    : { color: 'FFFFFF', bold: true, fill: { color: C_RED }, align: 'center' };

                tblRows.push([
                    { text: String(rowNo), options: { align: 'center', color: contentText, fill: { color: contentCardBg } } },
                    { text: c.name, options: { bold: true, color: contentText, fill: { color: contentCardBg } } },
                    { text: `${eL} / ${eSum}`, options: cellStyle(eL >= targets.octe) },
                    { text: `${hL} / ${hSum}`, options: cellStyle(hL >= targets.octh) },
                    { text: `${sTot}`, options: cellStyle(sTot >= targets.ocss) },
                    { text: `${oL} / ${oSum}`, options: cellStyle(oL >= targets.ocfo) },
                    { text: `${fL} / ${fSum}`, options: cellStyle(fL >= targets.ocfs) },
                    { text: `${bAct} / ${mUp}`, options: cellStyle(bAct > 0) },
                ]);
            });

            sm.addTable(tblRows, {
                x: 0.55, y: 1.15, w: 12.23,
                colW: [0.5, 3.53, 1.35, 1.35, 1.35, 1.35, 1.35, 1.45],
                rowH: 0.36, fontSize: 9.2,
                border: { type: 'solid', color: contentBorder, pt: 0.7 },
                valign: 'middle',
            });
        }

        // 9. SLIDE PENUTUP: RENCANA TINDAK LANJUT
        const sl = pptx.addSlide();
        sl.background = { color: heroBg };
        if (isHeroLight) {
            sl.addShape(pptx.ShapeType.rect, { x: 0, y: 0, w: 13.33, h: 0.1, fill: { color: C_PRIMARY } });
        }
        sl.addText('RENCANA TINDAK LANJUT', { x: 0.65, y: 0.4, w: 8, h: 0.28, fontSize: 10.5, bold: true, color: isHeroLight ? C_PRIMARY : C_ACCENT });
        sl.addText(`Prioritas Akselerasi KPI & BJS — ${KPI_DATA.institutionShort || 'BSI Grup'}`, { x: 0.65, y: 0.68, w: 11.5, h: 0.5, fontSize: 22, bold: true, color: heroText });

        const totalUnits = campuses.length || 1;
        const metCounts = {
            octe: campuses.filter(c => Number((c.octe || [])[lastM.idx] || 0) >= targets.octe).length,
            octh: campuses.filter(c => Number((c.octh || [])[lastM.idx] || 0) >= targets.octh).length,
            ocss: campuses.filter(c => Number(c.ocss_total || 0) >= targets.ocss).length,
            ocfo: campuses.filter(c => Number((c.ocfo || [])[lastM.idx] || 0) >= targets.ocfo).length,
            ocfs: campuses.filter(c => Number((c.ocfs || [])[lastM.idx] || 0) >= targets.ocfs).length,
        };
        const zeroCampuses = campuses.filter(c => (Number((c.octe || [])[lastM.idx] || 0) + Number((c.octh || [])[lastM.idx] || 0) + Number((c.ocfs || [])[lastM.idx] || 0)) === 0).length;

        const closingPills = [
            `OCTE (${lastM.short}): ${metCounts.octe}/${totalUnits}`,
            `OCTH (${lastM.short}): ${metCounts.octh}/${totalUnits}`,
            `OCTS: ${metCounts.ocss}/${totalUnits}`,
            `OCFO (${lastM.short}): ${metCounts.ocfo}/${totalUnits}`,
            `OCFS (${lastM.short}): ${metCounts.ocfs}/${totalUnits}`,
            `BJS: ${totals.bjs_active || 0}/${totals.ocss || 0}`,
        ];
        closingPills.forEach((pTxt, idx) => {
            const px = 0.65 + idx * 2.02;
            sl.addShape(pptx.ShapeType.roundRect, {
                x: px, y: 1.32, w: 1.92, h: 0.4,
                fill: { color: isHeroLight ? 'EFF6FF' : '1E293B' },
                line: { color: C_PRIMARY, pt: 1 }, rectRadius: 0.2,
            });
            sl.addText(pTxt, { x: px, y: 1.32, w: 1.92, h: 0.4, fontSize: 9.2, bold: true, color: heroText, align: 'center', valign: 'middle' });
        });

        const actions = [
            {
                t: '1. Akselerasi Aktivasi BJS & MoU',
                d: `Dari ${totals.ocss || 0} sekolah mitra, ${totals.mou_uploaded || 0} sudah unggah MoU dan ${totals.bjs_active || 0} BJS Aktif (${totals.bjs_revision || 0} perlu revisi). Kejar unggahan MoU bagi ${totals.no_mou || 0} mitra tersisa.`,
            },
            {
                t: `2. Pendampingan ${zeroCampuses} Kampus Minim Aktivitas`,
                d: `Terdapat ${zeroCampuses} unit kampus dengan realisasi nol pada OCTE, OCTH, dan OCFS pada ${lastM.short}. Jadwalkan minimal ${targets.octe} event & ${targets.octh} hangout lebih awal.`,
            },
            {
                t: '3. Reaktivasi Spanduk (OCFS) & OJT (OCFO)',
                d: `Target ${lastM.short} terpenuhi oleh ${metCounts.ocfo}/${totalUnits} kampus (OCFO) dan ${metCounts.ocfs}/${totalUnits} kampus (OCFS). Pastikan tanggal pasang spanduk & periode magang tercatat akurat.`,
            },
            {
                t: '4. Kelengkapan 4 Dokumen Event (OCTE & OCTH)',
                d: 'Pastikan seluruh event disetujui melengkapi Proposal, Laporan, Dokumentasi Foto, dan Dokumentasi Video agar terhitung sah sebagai Selesai.',
            },
        ];
        actions.forEach((ac, idx) => {
            const col = idx % 2;
            const row = Math.floor(idx / 2);
            const ax = 0.65 + col * 6.12;
            const ay = 2.0 + row * 2.35;
            sl.addShape(pptx.ShapeType.roundRect, {
                x: ax, y: ay, w: 5.9, h: 2.15,
                fill: { color: isHeroLight ? 'FFFFFF' : '1E293B' },
                line: { color: isHeroLight ? 'CBD5E1' : '334155', pt: 1 }, rectRadius: 0.12,
            });
            sl.addText(ac.t, { x: ax + 0.22, y: ay + 0.18, w: 5.46, h: 0.4, fontSize: 13.5, bold: true, color: isHeroLight ? C_PRIMARY : C_ACCENT });
            sl.addText(ac.d, { x: ax + 0.22, y: ay + 0.68, w: 5.46, h: 1.3, fontSize: 11.5, color: heroSub });
        });

        sl.addText(`${KPI_DATA.institutionName || 'BSI Grup'} · Evaluasi KPI Markom (${activeRangeLabel})`, {
            x: 0.65, y: 6.9, w: 12.0, h: 0.35, fontSize: 10, color: heroSub,
        });

        const safeName = String(KPI_DATA.institutionShort || 'KPI-Markom').replace(/[^a-z0-9]+/gi, '-');
        const safePeriod = String((KPI_DATA.startMonth || '') + '_' + (KPI_DATA.endMonth || 'export')).replace(/[^0-9a-z_-]+/gi, '');
        await pptx.writeFile({ fileName: `Presentasi-KPI-Markom-${safeName}-${safePeriod}.pptx` });
    } catch (err) {
        console.error(err);
        alert('Gagal membuat file PPTX: ' + (err?.message || 'Terjadi kesalahan.'));
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }
}
</script>

<style>
.kpi-deck-shell {
    --slide-primary: #1D4ED8;
    --slide-accent: #F59E0B;
    --slide-dark: #0B1120;
    position: relative;
    font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    background: var(--slide-dark);
    border-radius: 16px;
    padding: 12px 16px 16px;
    color: #F8FAFC;
    box-shadow: 0 20px 50px rgba(2, 6, 23, 0.35);
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.kpi-deck-shell:fullscreen {
    border-radius: 0;
    padding: 12px 24px 18px;
    height: 100vh;
    width: 100vw;
    box-sizing: border-box;
}

.kpi-topbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 4px 2px;
}

.kpi-topbar-left {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.kpi-ratio-pill {
    background: var(--slide-primary);
    color: #FFFFFF;
    font-weight: 800;
    font-size: 11px;
    padding: 3px 9px;
    border-radius: 999px;
    letter-spacing: 0.04em;
}

.kpi-topbar-logo {
    height: 24px;
    max-width: 90px;
    object-fit: contain;
    background: #FFFFFF;
    border-radius: 5px;
    padding: 2px 5px;
}

.kpi-deck-title { font-size: 14px; font-weight: 700; color: #FFFFFF; }
.kpi-deck-subtitle { font-size: 13px; color: #94A3B8; }

.kpi-topbar-right {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.kpi-nav-btn {
    background: rgba(255, 255, 255, 0.09);
    color: #E2E8F0;
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 999px;
    padding: 5px 12px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}
.kpi-nav-btn:hover { background: rgba(255, 255, 255, 0.18); }
.kpi-campus-trigger-btn.is-filtered {
    background: color-mix(in srgb, var(--slide-accent) 20%, rgba(255, 255, 255, 0.08));
    border-color: var(--slide-accent);
    color: #FDE68A;
}

.kpi-dots {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: rgba(255, 255, 255, 0.06);
    padding: 5px 10px;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.1);
}

.kpi-dot {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: rgba(148, 163, 184, 0.45);
    border: none;
    padding: 0;
    cursor: pointer;
    transition: all 0.2s ease;
}
.kpi-dot.active { width: 22px; background: var(--slide-primary); }

.kpi-counter {
    font-size: 12px;
    font-weight: 800;
    color: #FFFFFF;
    min-width: 34px;
    text-align: center;
}

.kpi-fullscreen-btn {
    background: var(--slide-primary);
    color: #FFFFFF;
    border: none;
    border-radius: 999px;
    padding: 6px 14px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}

.kpi-stage-wrap {
    width: 100%;
    display: flex;
    justify-content: center;
    align-items: center;
    flex: 1;
    min-height: 0;
}

.kpi-stage {
    width: 100%;
    aspect-ratio: 16 / 9;
    max-height: calc(100vh - 96px);
    position: relative;
    overflow: hidden;
    border-radius: 14px;
}

.kpi-slide {
    display: none;
    width: 100%;
    height: 100%;
    box-sizing: border-box;
    padding: 22px 28px;
    flex-direction: column;
    justify-content: space-between;
    overflow-y: auto;
}
.kpi-slide.active { display: flex; }

/* Template 1: Executive Dark & Light */
.tpl-executive-navy .kpi-slide-hero {
    background: radial-gradient(circle at 88% 18%, color-mix(in srgb, var(--slide-primary) 34%, transparent), transparent 52%),
                linear-gradient(135deg, var(--slide-dark) 0%, color-mix(in srgb, var(--slide-primary) 26%, var(--slide-dark)) 100%);
    color: #F8FAFC;
}
.tpl-executive-navy .kpi-slide-content { background: #FFFFFF; color: #0F172A; }

/* Template 2: Modern Clean Corporate */
.tpl-modern-light .kpi-slide-hero,
.tpl-modern-light .kpi-slide-content {
    background: linear-gradient(180deg, #FFFFFF 0%, #F8FAFC 100%);
    color: #0F172A;
    border-top: 5px solid var(--slide-primary);
}
.tpl-modern-light .kpi-slide-hero .hero-line-1 { color: #0F172A; }
.tpl-modern-light .kpi-slide-hero .hero-line-2 { color: var(--slide-primary); }
.tpl-modern-light .kpi-slide-hero p { color: #475569; }
.tpl-modern-light .kpi-hero-badge { background: color-mix(in srgb, var(--slide-primary) 12%, #fff); color: var(--slide-primary); border-color: color-mix(in srgb, var(--slide-primary) 30%, #fff); }
.tpl-modern-light .kpi-glass-card { background: #FFFFFF; border-color: #E2E8F0; color: #0F172A; box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06); }
.tpl-modern-light .kpi-glass-card .lbl { color: #64748B; }
.tpl-modern-light .kpi-glass-card .val { color: var(--slide-primary); }
.tpl-modern-light .kpi-closing-title { color: #0F172A; }
.tpl-modern-light .kpi-closing-label { color: #475569; }
.tpl-modern-light .kpi-action-card { background: #FFFFFF; border-color: #E2E8F0; color: #334155; box-shadow: 0 4px 12px rgba(15,23,42,0.05); }
.tpl-modern-light .kpi-action-card h3 { color: var(--slide-primary); }
.tpl-modern-light .kpi-action-card p { color: #475569; }
.tpl-modern-light .kpi-closing-footer { color: #64748B; border-top-color: #CBD5E1; }

/* Template 3: Midnight Pitch Deck */
.tpl-midnight-pro .kpi-slide-hero,
.tpl-midnight-pro .kpi-slide-content {
    background: radial-gradient(circle at 85% 15%, color-mix(in srgb, var(--slide-primary) 30%, transparent), transparent 50%),
                linear-gradient(135deg, var(--slide-dark) 0%, #0F172A 100%);
    color: #F8FAFC;
}
.tpl-midnight-pro .kpi-slide-head h2,
.tpl-midnight-pro .kpi-card-title { color: #F8FAFC; }
.tpl-midnight-pro .kpi-slide-insight { color: #CBD5E1; }
.tpl-midnight-pro .kpi-card-box,
.tpl-midnight-pro .kpi-filter-strip {
    background: rgba(255, 255, 255, 0.05);
    border-color: rgba(255, 255, 255, 0.14);
    color: #F1F5F9;
}
.tpl-midnight-pro .kpi-card-sub,
.tpl-midnight-pro .kpi-helper-meta { color: #94A3B8; }
.tpl-midnight-pro .kpi-tab { background: rgba(255,255,255,0.08); color: #E2E8F0; border-color: rgba(255,255,255,0.16); }
.tpl-midnight-pro .kpi-select,
.tpl-midnight-pro .kpi-select-sm { background: #1E293B; color: #F8FAFC; border-color: rgba(255,255,255,0.22); }
.tpl-midnight-pro .kpi-month-chip { background: rgba(255,255,255,0.08); color: #CBD5E1; border-color: rgba(255,255,255,0.18); }
.tpl-midnight-pro .kpi-table td { border-bottom-color: rgba(255,255,255,0.09); color: #E2E8F0; }
.tpl-midnight-pro .kpi-table tfoot td { background: rgba(15,23,42,0.85); color: #F8FAFC; border-color: rgba(255,255,255,0.3); }

/* Hero Elements (Centered Executive Composition) */
.kpi-slide-hero[data-slide="1"] {
    padding: 24px 36px;
}
.kpi-hero-top { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.kpi-hero-brand-wrap { display: flex; align-items: center; gap: 12px; }
.kpi-hero-logo { height: 42px; max-width: 145px; object-fit: contain; background: #FFFFFF; padding: 4px 8px; border-radius: 8px; }
.kpi-hero-badge {
    display: inline-block;
    padding: 5px 14px;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--slide-primary) 55%, #ffffff);
    background: color-mix(in srgb, var(--slide-primary) 24%, transparent);
    color: #BAE6FD;
    font-size: 11.5px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.kpi-hero-format { font-size: 11.5px; color: #94A3B8; }
.kpi-hero-center-body {
    margin: auto;
    width: 100%;
    max-width: 1140px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 18px;
}
.kpi-hero-main {
    margin: 0 auto;
    max-width: 880px;
    text-align: center;
}
.kpi-hero-main h1 { margin: 0 0 10px 0; font-size: clamp(26px, 3.1vw, 44px); line-height: 1.12; font-weight: 800; }
.hero-line-1 { display: block; color: #FFFFFF; }
.hero-line-2 { display: block; color: var(--slide-accent); }
.kpi-hero-main p { margin: 0; font-size: clamp(13px, 1.08vw, 15.5px); line-height: 1.55; color: #CBD5E1; }

.kpi-hero-campus-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 10px 14px;
    padding: 8px 16px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.14);
}
.kpi-hero-campus-summary {
    font-size: 12px;
    color: #E2E8F0;
}
.kpi-hero-campus-actions {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.kpi-hero-picker-btn {
    background: var(--slide-primary);
    color: #FFFFFF;
    border: 1px solid color-mix(in srgb, var(--slide-primary) 70%, #ffffff);
    border-radius: 999px;
    padding: 5px 13px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: filter 0.15s ease;
}
.kpi-hero-picker-btn:hover { filter: brightness(1.12); }
.kpi-hero-reset-btn {
    background: rgba(16, 185, 129, 0.18);
    color: #6EE7B7;
    border: 1px solid rgba(16, 185, 129, 0.5);
    border-radius: 999px;
    padding: 5px 12px;
    font-size: 11.5px;
    font-weight: 700;
    cursor: pointer;
    align-items: center;
    gap: 4px;
}
.kpi-hero-reset-btn:hover { background: rgba(16, 185, 129, 0.3); }

.tpl-modern-light .kpi-hero-campus-bar {
    background: #FFFFFF;
    border-color: #CBD5E1;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
}
.tpl-modern-light .kpi-hero-campus-summary { color: #334155; }
.tpl-modern-light .kpi-hero-reset-btn {
    background: #DCFCE7;
    color: #047857;
    border-color: #86EFAC;
}

.kpi-hero-cards {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    width: 100%;
    max-width: 1120px;
    margin: 0 auto;
    padding-top: 0;
    border-top: none;
}
.kpi-glass-card {
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.16);
    border-radius: 14px;
    padding: 18px 22px;
    min-height: 118px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 6px;
    text-align: left;
    color: inherit;
    box-shadow: 0 10px 24px rgba(2, 6, 23, 0.22);
}
.kpi-card-top-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
}
.kpi-card-go {
    font-size: 11px;
    font-weight: 700;
    color: #94A3B8;
    opacity: 0.72;
    transition: transform 0.15s ease, opacity 0.15s ease;
}
.kpi-glass-clickable:hover .kpi-card-go {
    opacity: 1;
    color: var(--slide-accent);
    transform: translateX(2px);
}
.kpi-glass-clickable { cursor: pointer; transition: transform 0.15s ease, border-color 0.15s ease, background 0.15s ease; }
.kpi-glass-clickable:hover { transform: translateY(-2px); border-color: var(--slide-accent); background: rgba(255, 255, 255, 0.12); }
.kpi-glass-card .lbl { font-size: 13px; font-weight: 700; color: #CBD5E1; }
.kpi-glass-card .val { font-size: clamp(30px, 2.9vw, 42px); font-weight: 800; color: #FFFFFF; line-height: 1.1; font-variant-numeric: tabular-nums; }
.kpi-glass-card .sub { font-size: 12px; font-weight: 700; }

/* Campus Picker Modal */
.kpi-picker-overlay {
    position: absolute;
    inset: 0;
    z-index: 40;
    background: rgba(2, 6, 23, 0.72);
    backdrop-filter: blur(4px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 18px;
    border-radius: 14px;
}
.kpi-picker-dialog {
    width: 100%;
    max-width: 820px;
    max-height: 88%;
    background: #FFFFFF;
    color: #0F172A;
    border-radius: 14px;
    border: 1px solid #CBD5E1;
    box-shadow: 0 24px 55px rgba(2, 6, 23, 0.45);
    display: flex;
    flex-direction: column;
    overflow: hidden;
}
.kpi-picker-head {
    padding: 14px 18px;
    border-bottom: 1px solid #E2E8F0;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
}
.kpi-picker-close {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    border: 1px solid #CBD5E1;
    background: #F8FAFC;
    color: #334155;
    font-size: 18px;
    line-height: 1;
    cursor: pointer;
}
.kpi-picker-close:hover { background: #E2E8F0; }
.kpi-picker-toolbar {
    padding: 10px 18px;
    background: #F8FAFC;
    border-bottom: 1px solid #E2E8F0;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}
.kpi-picker-search {
    flex: 1;
    min-width: 210px;
    padding: 7px 11px;
    border: 1px solid #CBD5E1;
    border-radius: 8px;
    font-size: 13px;
    color: #0F172A;
    background: #FFFFFF;
}
.kpi-picker-quick-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}
.kpi-picker-action-btn {
    padding: 6px 10px;
    border-radius: 8px;
    border: 1px solid #CBD5E1;
    background: #FFFFFF;
    color: #334155;
    font-size: 11.5px;
    font-weight: 700;
    cursor: pointer;
}
.kpi-picker-action-btn:hover { background: #F1F5F9; }
.kpi-picker-action-btn.is-primary {
    background: #EFF6FF;
    color: #1D4ED8;
    border-color: #93C5FD;
}
.kpi-picker-grid {
    flex: 1;
    min-height: 160px;
    overflow-y: auto;
    padding: 12px 18px;
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
    gap: 8px;
}
.kpi-picker-item {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    padding: 8px 10px;
    border-radius: 9px;
    border: 1px solid #E2E8F0;
    background: #FFFFFF;
    cursor: pointer;
    transition: border-color 0.14s ease, background 0.14s ease;
}
.kpi-picker-item:hover { border-color: #93C5FD; background: #F8FAFC; }
.kpi-picker-item.is-checked {
    border-color: #2563EB;
    background: #EFF6FF;
}
.kpi-picker-item input[type="checkbox"] {
    margin-top: 2px;
    width: 15px;
    height: 15px;
    accent-color: #1D4ED8;
    cursor: pointer;
}
.kpi-picker-name {
    font-size: 12px;
    font-weight: 700;
    color: #0F172A;
    line-height: 1.3;
}
.kpi-picker-meta {
    font-size: 10.5px;
    color: #64748B;
    margin-top: 2px;
    font-family: 'JetBrains Mono', monospace;
}
.kpi-picker-foot {
    padding: 12px 18px;
    border-top: 1px solid #E2E8F0;
    background: #F8FAFC;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
}
.kpi-picker-apply-btn {
    padding: 7px 16px;
    border-radius: 8px;
    border: 1px solid #1D4ED8;
    background: #1D4ED8;
    color: #FFFFFF;
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
}
.kpi-picker-apply-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.c-green { color: #10B981; }
.c-amber { color: var(--slide-accent); }
.c-blue { color: #60A5FA; }
.c-red { color: #F87171; }
.c-muted { color: #CBD5E1; }
.c-primary { color: var(--slide-primary); }

/* Content Slide Header & Insight */
.kpi-slide-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 8px;
}
.kpi-eyebrow {
    display: block;
    font-size: 10.5px;
    font-weight: 800;
    letter-spacing: 0.07em;
    color: var(--slide-primary);
    text-transform: uppercase;
}
.kpi-eyebrow-accent {
    display: block;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.07em;
    color: var(--slide-accent);
    text-transform: uppercase;
}
.kpi-slide-head h2 {
    margin: 2px 0 3px 0;
    font-size: clamp(16.5px, 1.55vw, 22px);
    font-weight: 800;
    color: #0F172A;
}
.kpi-slide-insight {
    margin: 0;
    font-size: 12px;
    line-height: 1.45;
    color: #334155;
    max-width: 96ch;
}

.kpi-tab-group { display: flex; gap: 5px; flex-wrap: wrap; }
.kpi-tab {
    background: #FFFFFF;
    color: #334155;
    border: 1px solid #CBD5E1;
    border-radius: 999px;
    padding: 5px 11px;
    font-size: 11.5px;
    font-weight: 700;
    cursor: pointer;
}
.kpi-tab.active {
    background: var(--slide-primary);
    color: #FFFFFF;
    border-color: var(--slide-primary);
}

/* Filter Strip with Live Month Range + Campus Filters */
.kpi-filter-strip {
    background: #F8FAFC;
    border: 1px solid #E2E8F0;
    border-radius: 10px;
    padding: 7px 10px;
    margin-bottom: 9px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.kpi-range-controls {
    display: flex;
    align-items: center;
    gap: 5px;
    flex-wrap: wrap;
}
.kpi-strip-label { font-size: 11px; font-weight: 800; color: #334155; margin-right: 2px; }
.tpl-midnight-pro .kpi-strip-label { color: #CBD5E1; }

.kpi-select-sm {
    background: #FFFFFF;
    color: #0F172A;
    border: 1px solid #CBD5E1;
    border-radius: 6px;
    padding: 3px 7px;
    font-size: 11px;
    font-weight: 700;
}
.kpi-month-chips { display: inline-flex; align-items: center; gap: 3px; flex-wrap: wrap; }
.kpi-month-chip {
    background: #FFFFFF;
    color: #64748B;
    border: 1px solid #CBD5E1;
    border-radius: 6px;
    padding: 2px 7px;
    font-size: 10.5px;
    font-weight: 700;
    cursor: pointer;
}
.kpi-month-chip.active {
    background: var(--slide-primary);
    color: #FFFFFF;
    border-color: var(--slide-primary);
}
.kpi-chip-reset {
    background: transparent;
    color: var(--slide-primary);
    border: 1px dashed var(--slide-primary);
    border-radius: 6px;
    padding: 2px 7px;
    font-size: 10.5px;
    font-weight: 700;
    cursor: pointer;
}

.kpi-right-filters {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.kpi-series-toggle,
.kpi-campus-filter-pills { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; }

.kpi-pill-filter {
    background: #FFFFFF;
    color: #334155;
    border: 1px solid #CBD5E1;
    border-radius: 999px;
    padding: 3px 9px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
}
.kpi-pill-filter.active {
    background: color-mix(in srgb, var(--slide-primary) 16%, #fff);
    color: var(--slide-primary);
    border-color: var(--slide-primary);
}
.kpi-pill-filter.pill-green.active { background: #DCFCE7; color: #047857; border-color: #047857; }
.kpi-pill-filter.pill-red.active { background: #FEE2E2; color: #991B1B; border-color: #991B1B; }

/* Interactive Slide Body Layouts */
.kpi-slide-body {
    flex: 1;
    min-height: 0;
    display: grid;
    gap: 12px;
}
.kpi-slide-body.view-chart { grid-template-columns: 1fr; }
.kpi-slide-body.view-chart .kpi-panel-table { display: none; }

.kpi-slide-body.view-table { grid-template-columns: 1fr; }
.kpi-slide-body.view-table .kpi-panel-chart { display: none; }

.kpi-slide-body.view-split { grid-template-columns: 52% 1fr; }

.kpi-card-box {
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 10px;
    padding: 12px 14px;
    display: flex;
    flex-direction: column;
    min-height: 0;
}
.kpi-card-head-row {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 4px;
}
.kpi-card-title { font-size: 13.5px; font-weight: 800; color: #0F172A; }
.kpi-helper-meta { font-size: 11px; font-weight: 600; color: #64748B; }
.kpi-card-sub { font-size: 11px; color: #64748B; }

.kpi-chart-hscroll {
    flex: 1;
    min-height: 190px;
    width: 100%;
    overflow-x: auto;
    overflow-y: hidden;
}
.kpi-chart-canvas-inner {
    position: relative;
    height: 100%;
    min-height: 190px;
}
.kpi-canvas-wrap { position: relative; flex: 1; min-height: 190px; width: 100%; }

.kpi-split-40-60 {
    display: grid;
    grid-template-columns: 44% 1fr;
    gap: 14px;
    flex: 1;
    min-height: 0;
}

.kpi-badge-soft { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; }
.badge-blue { background: #DBEAFE; color: #1D4ED8; }
.badge-green { background: #F0FDF4; color: #047857; border: 1px solid #86EFAC; }

.kpi-select {
    background: #FFFFFF;
    color: #0F172A;
    border: 1px solid #CBD5E1;
    border-radius: 8px;
    padding: 5px 10px;
    font-size: 12px;
    font-weight: 700;
}
.kpi-select-dark {
    background: rgba(15, 23, 42, 0.85);
    color: #FFFFFF;
    border: 1px solid rgba(255, 255, 255, 0.25);
    border-radius: 8px;
    padding: 6px 10px;
    font-size: 12px;
    font-weight: 700;
}

/* Editorial Table Styling inside Slides */
.kpi-table-scroll { overflow: auto; flex: 1; }
.kpi-table { width: 100%; border-collapse: collapse; font-size: 11.8px; }
.kpi-table th {
    position: sticky;
    top: 0;
    background: #0F172A;
    color: #FFFFFF;
    font-weight: 700;
    text-align: left;
    padding: 8px 10px;
    z-index: 2;
    white-space: nowrap;
}
.kpi-th-sort { cursor: pointer; user-select: none; transition: background 0.15s ease; }
.kpi-th-sort:hover { background: #1E293B; }
.kpi-sort-icon { display: inline-block; margin-left: 4px; font-size: 10px; opacity: 0.45; }
.kpi-sort-icon.is-active { opacity: 1; color: #FBBF24; }
.kpi-table td {
    padding: 6px 10px;
    border-bottom: 1px solid #E5E7EB;
    vertical-align: middle;
}
.kpi-table tfoot td {
    position: sticky;
    bottom: 0;
    background: #F8FAFC;
    color: #0F172A;
    font-weight: 800;
    padding: 8px 10px;
    border-top: 2px solid #0F172A;
    border-bottom: 2px solid #0F172A;
    z-index: 2;
}
.kpi-matrix-table th:nth-child(n+3),
.kpi-matrix-table td:nth-child(n+3) { text-align: center; }

.kpr-mono {
    font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-variant-numeric: tabular-nums;
}
.cell-ok { color: #047857; font-weight: 800; }
.cell-miss { background: #991B1B !important; color: #FFFFFF !important; font-weight: 800; }
.cell-total { color: #1D4ED8; font-weight: 800; }

.kpi-status-ok { background: #F0FDF4; color: #047857; border: 1px solid #86EFAC; padding: 2px 8px; border-radius: 999px; font-size: 10.5px; font-weight: 800; white-space: nowrap; }
.kpi-status-warn { background: #FFFBEB; color: #B45309; border: 1px solid #FCD34D; padding: 2px 8px; border-radius: 999px; font-size: 10.5px; font-weight: 800; white-space: nowrap; }
.kpi-status-miss { background: #991B1B; color: #FFFFFF; padding: 2px 8px; border-radius: 999px; font-size: 10.5px; font-weight: 800; white-space: nowrap; }

/* Slide 9 Closing */
.kpi-closing-title { color: #FFFFFF !important; }
.kpi-closing-label { font-size: 12px; color: #CBD5E1; font-weight: 600; }
.kpi-closing-pills { display: flex; flex-wrap: wrap; gap: 7px; margin-bottom: 10px; }
.kpi-closing-pill { padding: 4px 11px; border-radius: 999px; font-size: 11px; font-weight: 700; }
.pill-ok { background: rgba(16, 185, 129, 0.22); border: 1px solid rgba(16, 185, 129, 0.5); color: #6EE7B7; }
.pill-warn { background: rgba(153, 27, 27, 0.45); border: 1px solid rgba(248, 113, 113, 0.6); color: #FECACA; }

.kpi-closing-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; flex: 1; }
.kpi-action-card { background: rgba(255, 255, 255, 0.06); border: 1px solid rgba(255, 255, 255, 0.14); border-radius: 12px; padding: 14px 16px; }
.kpi-action-card h3 { margin: 0 0 6px 0; font-size: 14px; font-weight: 800; color: var(--slide-accent); }
.kpi-action-card p { margin: 0; font-size: 12.2px; line-height: 1.5; color: #CBD5E1; }

.kpi-closing-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 11.5px;
    color: #94A3B8;
    padding-top: 10px;
    margin-top: 10px;
    border-top: 1px solid rgba(255, 255, 255, 0.12);
}

@media (max-width: 1180px) {
    .kpi-hero-cards { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .kpi-slide-body.view-split { grid-template-columns: 1fr; }
}

@media (max-width: 960px) {
    .kpi-stage { aspect-ratio: auto; min-height: 580px; max-height: none; }
    .kpi-hero-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .kpi-split-40-60, .kpi-closing-grid { grid-template-columns: 1fr; }
}

@media (max-width: 580px) {
    .kpi-hero-cards { grid-template-columns: 1fr; }
}
</style>
<?php endif; ?>
