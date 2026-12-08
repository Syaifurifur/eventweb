<?php
$viewMode = $viewMode ?? 'report';
$selectedInstitution = $selectedInstitution ?? ($viewMode === 'report' ? 'all' : 'ubsi');
$endMonth = $endMonth ?? date('Y-m');
$institutionCounts = $institutionCounts ?? ['ubsi' => 0, 'unm' => 0, 'cu' => 0, 'all' => 0];
$brandingAll = $brandingAll ?? [];
$activeBrand = $activeBrand ?? [
    'name' => 'Universitas Bina Sarana Informatika (UBSI)',
    'short_name' => 'UBSI',
    'subtitle' => 'UBSI · DMER (MARKOM)',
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
$totals = $presentationData['totals'] ?? ['octe' => 0, 'octh' => 0, 'ocss' => 0, 'ocfo' => 0, 'ocfs' => 0, 'bjs_active' => 0, 'bjs_revision' => 0, 'bjs_pending' => 0];
$monthlyTotals = $presentationData['monthlyTotals'] ?? ['octe' => [0, 0, 0], 'octh' => [0, 0, 0], 'ocss' => [0, 0, 0], 'ocfo' => [0, 0, 0], 'ocfs' => [0, 0, 0]];
$campusesList = $presentationData['campuses'] ?? [];
$campusTotalCount = count($campusesList);
$periodLabel = (string) ($presentationData['periodLabel'] ?? '');

$m0 = $months[0]['short'] ?? 'Bln 1';
$m1 = $months[1]['short'] ?? 'Bln 2';
$m2 = $months[2]['short'] ?? 'Bln 3';

$instTabs = $viewMode === 'report'
    ? [
        'all' => ['label' => 'Gabungan BSI Grup', 'count' => (int) ($institutionCounts['all'] ?? 0), 'brand' => []],
        'ubsi' => ['label' => 'UBSI', 'count' => (int) ($institutionCounts['ubsi'] ?? 0), 'brand' => $brandingAll['ubsi'] ?? []],
        'unm' => ['label' => 'Universitas Nusa Mandiri', 'count' => (int) ($institutionCounts['unm'] ?? 0), 'brand' => $brandingAll['unm'] ?? []],
        'cu' => ['label' => 'Cyber University', 'count' => (int) ($institutionCounts['cu'] ?? 0), 'brand' => $brandingAll['cu'] ?? []],
    ]
    : [
        'ubsi' => ['label' => 'UBSI', 'count' => (int) ($institutionCounts['ubsi'] ?? 0), 'brand' => $brandingAll['ubsi'] ?? []],
        'unm' => ['label' => 'Universitas Nusa Mandiri', 'count' => (int) ($institutionCounts['unm'] ?? 0), 'brand' => $brandingAll['unm'] ?? []],
        'cu' => ['label' => 'Cyber University', 'count' => (int) ($institutionCounts['cu'] ?? 0), 'brand' => $brandingAll['cu'] ?? []],
        'all' => ['label' => 'Gabungan 3 Kampus', 'count' => (int) ($institutionCounts['all'] ?? 0), 'brand' => []],
    ];
$fullPeriodRangeLabel = $fullPeriodRangeLabel ?? $periodLabel;

$templateMeta = [
    'executive-navy' => [
        'title' => 'Executive Dark & Light',
        'desc' => 'Cover & Penutup gelap elegan, konten slide putih bersih (Gaya Referensi 16:9).',
    ],
    'modern-light' => [
        'title' => 'Modern Clean Corporate',
        'desc' => 'Seluruh 7 slide terang beraksen warna logo kampus dengan header gradien modern.',
    ],
    'midnight-pro' => [
        'title' => 'Midnight Pitch Deck',
        'desc' => 'Tampilan gelap full-widescreen bergaya glassmorphism dengan kontras tinggi.',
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
        <form method="get" action="<?= site_url('one-campus/presentation') ?>" style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
            <input type="hidden" name="view" value="<?= esc($viewMode, 'attr') ?>">
            <input type="hidden" name="institution" value="<?= esc($selectedInstitution, 'attr') ?>">
            <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.84rem; font-weight: 600;">
                Periode Akhir (3 Bulan):
                <input class="control" type="month" name="end_month" value="<?= esc($endMonth) ?>" style="width: 165px;">
            </label>
            <button type="submit" class="primary-button compact-button">Terapkan Periode</button>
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
                <a href="<?= site_url('one-campus/presentation?view=report&institution=' . urlencode($selectedInstitution) . '&end_month=' . urlencode($endMonth)) ?>"
                   class="<?= $viewMode === 'report' ? 'primary-button compact-button' : 'ghost-button compact-button' ?>"
                   style="<?= $viewMode === 'report' ? 'background:#0F172A; border-color:#0F172A; color:#fff; font-weight:700;' : 'border-color:transparent; font-weight:600;' ?>">
                    &#128202; Laporan 5 KPI + Aktivasi BJS
                </a>
                <a href="<?= site_url('one-campus/presentation?view=slides&institution=' . urlencode($selectedInstitution) . '&end_month=' . urlencode($endMonth)) ?>"
                   class="<?= $viewMode === 'slides' ? 'primary-button compact-button' : 'ghost-button compact-button' ?>"
                   style="<?= $viewMode === 'slides' ? 'background:#0F172A; border-color:#0F172A; color:#fff; font-weight:700;' : 'border-color:transparent; font-weight:600;' ?>">
                    &#127902; Slide Presentasi 16:9
                </a>
            </div>
            <?php foreach ($instTabs as $instKey => $tab): ?>
                <?php
                $isActiveTab = $selectedInstitution === $instKey;
                $tabLogo = (string) ($tab['brand']['logo_url'] ?? '');
                $tabPrimary = (string) ($tab['brand']['primary_color'] ?? ($instKey === 'all' ? '#0F172A' : '#2563EB'));
                ?>
                <a href="<?= site_url('one-campus/presentation?view=' . urlencode($viewMode) . '&institution=' . $instKey . '&end_month=' . urlencode($endMonth)) ?>"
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
                🎨 Atur Logo, Warna &amp; Template (<?= esc($editBrand['short_name'] ?? 'Kampus') ?>)
            </button>
        <?php endif; ?>
    </div>

    <!-- Pengaturan Logo, Warna (Otomatis dari Logo / Kustom) & Pilihan 3 Template Presentasi -->
    <div id="kpiBrandingStudio" style="display: none; margin-top: 16px; padding: 16px; border-radius: 12px; background: var(--surface-alt, #f8fafc); border: 1px solid var(--border-color, #e2e8f0);">
        <form action="<?= site_url('one-campus/presentation/branding') ?>" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="institution" value="<?= esc($editableInstitution) ?>">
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
                            ✨ Ambil Warna Otomatis dari Logo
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
                <button type="submit" class="primary-button compact-button" style="font-weight: 700;">💾 Simpan Pengaturan Kampus Ini</button>
            </div>
        </form>
    </div>
</section>

<?php if ($viewMode === 'report'): ?>
    @include('pages.partials.kpi_editorial_report')
<?php else: ?>
<!-- 16:9 SLIDE DECK SHELL -->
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
            <strong class="kpi-deck-title">Presentasi KPI 5 Strategi Markom — <?= esc($activeBrand['short_name'] ?? 'UBSI') ?></strong>
            <span class="kpi-deck-subtitle">&middot; <?= esc($periodLabel) ?></span>
        </div>
        <div class="kpi-topbar-right">
            <button type="button" class="kpi-nav-btn" onclick="goSlide(-1)">&lsaquo; Prev</button>
            <div class="kpi-dots" id="kpiSlideDots">
                <?php for ($s = 1; $s <= 7; $s++): ?>
                    <button type="button" class="kpi-dot <?= $s === 1 ? 'active' : '' ?>" onclick="showSlide(<?= $s ?>)" title="Slide <?= $s ?>" aria-label="Slide <?= $s ?>"></button>
                <?php endfor; ?>
            </div>
            <span class="kpi-counter" id="kpiSlideCounter">1 / 7</span>
            <button type="button" class="kpi-nav-btn" onclick="goSlide(1)">Next &rsaquo;</button>
            <button type="button" class="kpi-nav-btn" onclick="downloadKpiPptx(this)" title="Download Presentasi Keseluruhan (.pptx)">&#128229; PPTX</button>
            <button type="button" class="kpi-fullscreen-btn" onclick="toggleKpiFullscreen()" title="Layar Penuh (F)">&#x26F6; Layar Penuh (F)</button>
        </div>
    </div>

    <!-- 16:9 Viewport -->
    <div class="kpi-stage-wrap">
        <div class="kpi-stage">

            <!-- SLIDE 1: COVER / HERO -->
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
                    <span class="kpi-hero-format">Format Presentasi 16:9 (1920 &times; 1080)</span>
                </div>

                <div class="kpi-hero-main">
                    <h1>
                        <span class="hero-line-1">Laporan Capaian KPI</span>
                        <span class="hero-line-2">5 Strategi Markom &mdash; <?= esc($activeBrand['short_name'] ?? 'UBSI') ?></span>
                    </h1>
                    <p>
                        Evaluasi bulanan <strong><?= esc((string) $campusTotalCount) ?> unit kampus</strong> periode <strong><?= esc($periodLabel) ?></strong>:
                        <strong>OCTE</strong>, <strong>OCTH</strong>, <strong>OCSS</strong> (klaster <?= esc($presentationData['activePmbPeriod'] ?? '-') ?>),
                        <strong>OCFO</strong>, dan <strong>OCFS</strong> beserta rincian kegiatan &amp; verifikasi BJS.
                    </p>
                </div>

                <div class="kpi-hero-cards">
                    <div class="kpi-glass-card">
                        <span class="lbl">OCTE (Event)</span>
                        <strong class="val"><?= esc((string) ($totals['octe'] ?? 0)) ?></strong>
                        <span class="sub c-green">Target 2 / bln</span>
                    </div>
                    <div class="kpi-glass-card">
                        <span class="lbl">OCTH (Hangout)</span>
                        <strong class="val"><?= esc((string) ($totals['octh'] ?? 0)) ?></strong>
                        <span class="sub c-amber">Target 2 / bln</span>
                    </div>
                    <div class="kpi-glass-card">
                        <span class="lbl">OCSS (Sixty School)</span>
                        <strong class="val"><?= esc((string) ($totals['ocss'] ?? 0)) ?></strong>
                        <span class="sub c-blue"><?= esc((string) ($totals['bjs_active'] ?? 0)) ?> BJS Aktif</span>
                    </div>
                    <div class="kpi-glass-card">
                        <span class="lbl">OCFO (Five OJT)</span>
                        <strong class="val"><?= esc((string) ($totals['ocfo'] ?? 0)) ?></strong>
                        <span class="sub c-muted">OJT-Bulan Aktif</span>
                    </div>
                    <div class="kpi-glass-card">
                        <span class="lbl">OCFS (Five Spanduk)</span>
                        <strong class="val"><?= esc((string) ($totals['ocfs'] ?? 0)) ?></strong>
                        <span class="sub c-red">Target 5 / bln</span>
                    </div>
                </div>
            </section>

            <!-- SLIDE 2: RINGKASAN EKSEKUTIF -->
            <section class="kpi-slide kpi-slide-content" data-slide="2">
                <div class="kpi-slide-head">
                    <div>
                        <span class="kpi-eyebrow">RINGKASAN EKSEKUTIF</span>
                        <h2>Tren Realisasi Bulanan 5 Strategi (<?= esc($periodLabel) ?>)</h2>
                    </div>
                    <span class="kpi-head-meta"><?= esc((string) $campusTotalCount) ?> Unit Kampus &bull; <?= esc($activeBrand['short_name'] ?? 'UBSI') ?></span>
                </div>

                <div class="kpi-stat-strip">
                    <div class="kpi-stat-card">
                        <span class="lbl">OCTE (Total 3 Bln)</span>
                        <strong class="val c-primary"><?= esc((string) ($totals['octe'] ?? 0)) ?></strong>
                        <span class="sub"><?= esc($m0 . ' ' . $monthlyTotals['octe'][0] . ' · ' . $m1 . ' ' . $monthlyTotals['octe'][1] . ' · ' . $m2 . ' ' . $monthlyTotals['octe'][2]) ?></span>
                    </div>
                    <div class="kpi-stat-card">
                        <span class="lbl">OCTH (Total 3 Bln)</span>
                        <strong class="val c-amber"><?= esc((string) ($totals['octh'] ?? 0)) ?></strong>
                        <span class="sub"><?= esc($m0 . ' ' . $monthlyTotals['octh'][0] . ' · ' . $m1 . ' ' . $monthlyTotals['octh'][1] . ' · ' . $m2 . ' ' . $monthlyTotals['octh'][2]) ?></span>
                    </div>
                    <div class="kpi-stat-card">
                        <span class="lbl">OCFO (OJT-Bulan)</span>
                        <strong class="val c-green"><?= esc((string) ($totals['ocfo'] ?? 0)) ?></strong>
                        <span class="sub"><?= esc($m0 . ' ' . $monthlyTotals['ocfo'][0] . ' · ' . $m1 . ' ' . $monthlyTotals['ocfo'][1] . ' · ' . $m2 . ' ' . $monthlyTotals['ocfo'][2]) ?></span>
                    </div>
                    <div class="kpi-stat-card">
                        <span class="lbl">OCSS Aktif / OCFS</span>
                        <strong class="val"><?= esc((string) ($totals['ocss'] ?? 0)) ?> / <?= esc((string) ($totals['ocfs'] ?? 0)) ?></strong>
                        <span class="sub"><?= esc((string) ($totals['bjs_active'] ?? 0)) ?> BJS Terverifikasi &bull; OCFS <?= esc((string) ($totals['ocfs'] ?? 0)) ?></span>
                    </div>
                </div>

                <div class="kpi-card-box kpi-chart-box-tall">
                    <div class="kpi-card-title">Perbandingan Volume Bulanan (<?= esc($periodLabel) ?>)</div>
                    <div class="kpi-canvas-wrap"><canvas id="chartSlide2Exec"></canvas></div>
                </div>
            </section>

            <!-- SLIDE 3: GRAFIK INTERAKTIF ANTAR KAMPUS -->
            <section class="kpi-slide kpi-slide-content" data-slide="3">
                <div class="kpi-slide-head">
                    <div>
                        <span class="kpi-eyebrow">GRAFIK INTERAKTIF</span>
                        <h2 id="slide3Title">Perbandingan Antar Kampus per Bulan &mdash; OCTE</h2>
                    </div>
                    <div class="kpi-tab-group" id="slide3StrategyTabs">
                        <button type="button" class="kpi-tab active" data-strat="octe" onclick="setSlide3Strategy('octe')">OCTE</button>
                        <button type="button" class="kpi-tab" data-strat="octh" onclick="setSlide3Strategy('octh')">OCTH</button>
                        <button type="button" class="kpi-tab" data-strat="ocss" onclick="setSlide3Strategy('ocss')">OCSS</button>
                        <button type="button" class="kpi-tab" data-strat="ocfo" onclick="setSlide3Strategy('ocfo')">OCFO</button>
                        <button type="button" class="kpi-tab" data-strat="ocfs" onclick="setSlide3Strategy('ocfs')">OCFS</button>
                    </div>
                </div>

                <div class="kpi-filter-strip">
                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                        <span style="font-weight: 700; font-size: 12px; opacity: 0.75;">Filter Kampus:</span>
                        <button type="button" class="kpi-pill-filter active" data-filter="top12" onclick="setSlide3Filter('top12')">Top 12</button>
                        <button type="button" class="kpi-pill-filter" data-filter="all" onclick="setSlide3Filter('all')">Semua (<?= esc((string) $campusTotalCount) ?>)</button>
                        <button type="button" class="kpi-pill-filter pill-green" data-filter="met" onclick="setSlide3Filter('met')">Capai Target (<?= esc($m2) ?>)</button>
                        <button type="button" class="kpi-pill-filter pill-red" data-filter="missed" onclick="setSlide3Filter('missed')">Belum Capai Target</button>
                    </div>
                    <span id="slide3Helper" style="font-size: 12px; opacity: 0.75;">Menampilkan 12 kampus teratas · Target bulanan: 2</span>
                </div>

                <div class="kpi-card-box kpi-chart-box-tall">
                    <div class="kpi-canvas-wrap"><canvas id="chartSlide3Campuses"></canvas></div>
                </div>
            </section>

            <!-- SLIDE 4: ANALISIS OCSS & VERIFIKASI BJS -->
            <section class="kpi-slide kpi-slide-content" data-slide="4">
                <div class="kpi-slide-head">
                    <div>
                        <span class="kpi-eyebrow">ANALISIS ONE CAMPUS SIXTY SCHOOL (OCSS)</span>
                        <h2>Trafik Input Bulanan &amp; Status Verifikasi BJS per Kampus</h2>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <span class="kpi-badge-soft badge-blue"><?= esc((string) ($totals['ocss'] ?? 0)) ?> Sekolah Diinput</span>
                        <span class="kpi-badge-soft badge-green">
                            <?php
                            $bjsPct = ($totals['ocss'] ?? 0) > 0 ? round(($totals['bjs_active'] / $totals['ocss']) * 100, 1) : 0;
                            ?>
                            <?= esc((string) ($totals['bjs_active'] ?? 0)) ?> Terverifikasi BJS (<?= esc((string) $bjsPct) ?>%)
                        </span>
                    </div>
                </div>

                <div class="kpi-two-col">
                    <div class="kpi-card-box">
                        <div class="kpi-card-title">Trafik Input Sekolah Mitra per Bulan (<?= esc($periodLabel) ?>)</div>
                        <div class="kpi-card-sub">Klaster PMB aktif: <?= esc($presentationData['activePmbPeriod'] ?? '-') ?></div>
                        <div class="kpi-canvas-wrap"><canvas id="chartSlide4OcssTraffic"></canvas></div>
                    </div>
                    <div class="kpi-card-box">
                        <div class="kpi-card-title">Sekolah Diinput vs. Terverifikasi BJS Aktif per Kampus</div>
                        <div class="kpi-card-sub">Perbandingan jumlah sekolah mitra dan yang sudah diverifikasi Administrasi/Superadmin</div>
                        <div class="kpi-canvas-wrap"><canvas id="chartSlide4OcssBjs"></canvas></div>
                    </div>
                </div>
            </section>

            <!-- SLIDE 5: EKSPLORASI DETAIL PER KAMPUS -->
            <section class="kpi-slide kpi-slide-content" data-slide="5">
                <div class="kpi-slide-head">
                    <div>
                        <span class="kpi-eyebrow">EKSPLORASI DETAIL</span>
                        <h2>Detail 5 KPI &amp; Rincian Kegiatan per Kampus</h2>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <select id="slide5CampusSelect" class="kpi-select" onchange="renderSlide5()">
                            <?php foreach ($campusesList as $idx => $c): ?>
                                <option value="<?= esc((string) $c['id']) ?>"><?= esc(($idx + 1) . '. ' . $c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="slide5StrategySelect" class="kpi-select" onchange="renderSlide5()">
                            <option value="octe">OCTE (Event)</option>
                            <option value="octh">OCTH (Hangout)</option>
                            <option value="ocss">OCSS (Sixty School)</option>
                            <option value="ocfo">OCFO (Five OJT)</option>
                            <option value="ocfs">OCFS (Five Spanduk)</option>
                        </select>
                    </div>
                </div>

                <div class="kpi-split-40-60">
                    <div class="kpi-card-box">
                        <div class="kpi-card-title" id="slide5ChartTitle">Grafik 5 KPI Kampus Terpilih (<?= esc($m0 . ', ' . $m1 . ', ' . $m2) ?>)</div>
                        <div class="kpi-canvas-wrap"><canvas id="chartSlide5Campus"></canvas></div>
                    </div>
                    <div class="kpi-card-box" style="display: flex; flex-direction: column; min-height: 0;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <div class="kpi-card-title" id="slide5TableTitle" style="margin: 0;">Rincian Kegiatan</div>
                            <span id="slide5ItemCount" class="kpi-badge-soft badge-blue">0 item</span>
                        </div>
                        <div class="kpi-table-scroll">
                            <table class="kpi-table">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Judul / Nama</th>
                                        <th>Tanggal / Periode</th>
                                        <th>Kelengkapan / Info</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="slide5TableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SLIDE 6: MATRIKS KINERJA LENGKAP -->
            <section class="kpi-slide kpi-slide-content" data-slide="6">
                <div class="kpi-slide-head">
                    <div>
                        <span class="kpi-eyebrow">MATRIKS KINERJA LENGKAP</span>
                        <h2 id="slide6Title">Tabel KPI Seluruh Kampus (1 &ndash; <?= esc((string) $campusTotalCount) ?>) &mdash; OCTE</h2>
                    </div>
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <span class="kpi-legend-red">Merah = Belum Capai Target</span>
                        <select id="slide6StrategySelect" class="kpi-select" onchange="renderSlide6()">
                            <option value="octe">OCTE (Target 2 / bln)</option>
                            <option value="octh">OCTH (Target 2 / bln)</option>
                            <option value="ocss">OCSS (Target 60 Klaster Aktif)</option>
                            <option value="ocfo">OCFO (Target 5 / bln)</option>
                            <option value="ocfs">OCFS (Target 5 / bln)</option>
                        </select>
                    </div>
                </div>

                <div class="kpi-card-box" style="flex: 1; display: flex; flex-direction: column; min-height: 0; padding: 0; overflow: hidden;">
                    <div class="kpi-table-scroll" style="flex: 1;">
                        <table class="kpi-table kpi-matrix-table">
                            <thead id="slide6TableHead"></thead>
                            <tbody id="slide6TableBody"></tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- SLIDE 7: RENCANA TINDAK LANJUT -->
            <section class="kpi-slide kpi-slide-hero kpi-slide-closing" data-slide="7">
                <div class="kpi-slide-head" style="margin-bottom: 10px;">
                    <div>
                        <span class="kpi-eyebrow-accent">RENCANA TINDAK LANJUT</span>
                        <h2 id="slide7Title" class="kpi-closing-title">Prioritas Akselerasi KPI &mdash; Semua Kampus</h2>
                    </div>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span class="kpi-closing-label">Pilih Kampus:</span>
                        <select id="slide7CampusSelect" class="kpi-select-dark" onchange="renderSlide7()">
                            <option value="all">Semua Kampus (Ringkasan Grup)</option>
                            <?php foreach ($campusesList as $idx => $c): ?>
                                <option value="<?= esc((string) $c['id']) ?>"><?= esc(($idx + 1) . '. ' . $c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="kpi-closing-pills" id="slide7Pills"></div>
                <div class="kpi-closing-grid" id="slide7Cards"></div>

                <div class="kpi-closing-footer">
                    <span><?= esc($activeBrand['name'] ?? 'BSI Grup') ?> &middot; Evaluasi KPI Markom (<?= esc($periodLabel) ?>)</span>
                    <span>Pilih kampus di kanan atas untuk melihat rekomendasi spesifik</span>
                </div>
            </section>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/pptxgenjs@3.12.0/dist/pptxgen.bundle.js"></script>
<script>
const KPI_DATA = <?= json_encode($presentationData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const KPI_INITIAL_LOGO = <?= json_encode($logoUrl, JSON_UNESCAPED_UNICODE) ?>;

let currentSlide = 1;
const totalSlides = 7;
let slide3Strategy = 'octe';
let slide3Filter = 'top12';
const chartInstances = {};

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
        emerald: '#059669',
        red: '#DC2626',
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
            // Skip pure white / near-black pixels
            if (r > 238 && g > 238 && b > 238) continue;
            if (r < 22 && g < 22 && b < 22) continue;

            const qr = Math.round(r / 24) * 24;
            const qg = Math.round(g / 24) * 24;
            const qb = Math.round(b / 24) * 24;
            const max = Math.max(r, g, b), min = Math.min(r, g, b);
            const sat = max === 0 ? 0 : (max - min) / max;
            const key = qr + ',' + qg + ',' + qb;

            if (!buckets[key]) {
                buckets[key] = { r: 0, g: 0, b: 0, count: 0, satSum: 0 };
            }
            buckets[key].r += r;
            buckets[key].g += g;
            buckets[key].b += b;
            buckets[key].count += 1;
            buckets[key].satSum += sat;
        }

        const list = Object.values(buckets).map(b => ({
            r: b.r / b.count,
            g: b.g / b.count,
            b: b.b / b.count,
            count: b.count,
            sat: b.satSum / b.count,
        }));

        if (list.length === 0) {
            if (msgEl) msgEl.textContent = 'Logo didominasi hitam/putih; silakan atur warna secara manual.';
            return;
        }

        list.sort((x, y) => (y.count * (1 + y.sat * 1.5)) - (x.count * (1 + x.sat * 1.5)));
        const primary = list[0];
        const primaryHex = rgbToHex(primary.r, primary.g, primary.b);

        // Find a distinct secondary/accent color
        let accent = list.find(c => {
            const dist = Math.hypot(c.r - primary.r, c.g - primary.g, c.b - primary.b);
            return dist > 85;
        });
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
                if (preview) {
                    preview.src = src;
                    preview.style.display = 'block';
                }
                if (emptyText) emptyText.style.display = 'none';
                if (topLogo) {
                    topLogo.src = src;
                    topLogo.style.display = 'inline-block';
                }
                if (heroLogo) {
                    heroLogo.src = src;
                    heroLogo.style.display = 'inline-block';
                }
                setTimeout(() => extractColorsFromLogoPreview(), 120);
            };
            reader.readAsDataURL(file);
        });
    }

    showSlide(1);
    rebuildAllCharts();
    renderSlide5();
    renderSlide6();
    renderSlide7();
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

    // Resize active chart cleanly
    setTimeout(() => {
        Object.values(chartInstances).forEach(ch => {
            if (ch && typeof ch.resize === 'function') ch.resize();
        });
    }, 60);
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
        document.exitFullscreen?.().catch(() => {});
    }
}

document.addEventListener('keydown', (e) => {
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
    return getBrandColors().isMidnight ? '#CBD5E1' : '#475569';
}

function chartCommonGridColor() {
    return getBrandColors().isMidnight ? 'rgba(148, 163, 184, 0.14)' : 'rgba(148, 163, 184, 0.22)';
}

function rebuildAllCharts() {
    if (typeof Chart === 'undefined') return;
    renderSlide2Chart();
    renderSlide3Chart();
    renderSlide4Charts();
    renderSlide5Chart();
}

function renderSlide2Chart() {
    const canvas = document.getElementById('chartSlide2Exec');
    if (!canvas || typeof Chart === 'undefined') return;
    destroyChart('slide2');
    const c = getBrandColors();
    const labels = (KPI_DATA.months || []).map(m => m.label);
    const mt = KPI_DATA.monthlyTotals || {};
    const txtColor = chartCommonTextColor();

    chartInstances['slide2'] = new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                { label: 'OCTE', data: mt.octe || [0, 0, 0], backgroundColor: c.primary, borderRadius: 6 },
                { label: 'OCTH', data: mt.octh || [0, 0, 0], backgroundColor: c.accent, borderRadius: 6 },
                { label: 'OCFO', data: mt.ocfo || [0, 0, 0], backgroundColor: c.emerald, borderRadius: 6 },
                { label: 'OCFS', data: mt.ocfs || [0, 0, 0], backgroundColor: '#64748B', borderRadius: 6 },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { labels: { color: txtColor, font: { weight: '700' } } } },
            scales: {
                x: { ticks: { color: txtColor }, grid: { display: false } },
                y: { beginAtZero: true, ticks: { color: txtColor, precision: 0 }, grid: { color: chartCommonGridColor() } },
            },
        },
    });
}

function setSlide3Strategy(strat) {
    slide3Strategy = strat;
    document.querySelectorAll('#slide3StrategyTabs .kpi-tab').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.strat === strat);
    });
    renderSlide3Chart();
}

function setSlide3Filter(filter) {
    slide3Filter = filter;
    document.querySelectorAll('.kpi-pill-filter').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.filter === filter);
    });
    renderSlide3Chart();
}

function campusTotalForStrategy(campus, strat) {
    if (strat === 'ocss') return Number(campus.ocss_total || 0);
    const arr = campus[strat] || [0, 0, 0];
    return Number(arr[0] || 0) + Number(arr[1] || 0) + Number(arr[2] || 0);
}

function campusLatestForStrategy(campus, strat) {
    if (strat === 'ocss') return Number(campus.ocss_total || 0);
    const arr = campus[strat] || [0, 0, 0];
    return Number(arr[2] || 0);
}

function renderSlide3Chart() {
    const canvas = document.getElementById('chartSlide3Campuses');
    if (!canvas || typeof Chart === 'undefined') return;
    destroyChart('slide3');
    const c = getBrandColors();
    const txtColor = chartCommonTextColor();
    const target = Number((KPI_DATA.targets || {})[slide3Strategy] || 2);
    const stratNames = { octe: 'OCTE', octh: 'OCTH', ocss: 'OCSS (Klaster Aktif)', ocfo: 'OCFO', ocfs: 'OCFS' };

    const titleEl = document.getElementById('slide3Title');
    if (titleEl) titleEl.textContent = 'Perbandingan Antar Kampus per Bulan — ' + (stratNames[slide3Strategy] || slide3Strategy.toUpperCase());

    let list = [...(KPI_DATA.campuses || [])];
    list.sort((a, b) => campusTotalForStrategy(b, slide3Strategy) - campusTotalForStrategy(a, slide3Strategy));

    if (slide3Filter === 'top12') {
        list = list.slice(0, 12);
    } else if (slide3Filter === 'met') {
        list = list.filter(item => campusLatestForStrategy(item, slide3Strategy) >= target);
    } else if (slide3Filter === 'missed') {
        list = list.filter(item => campusLatestForStrategy(item, slide3Strategy) < target);
    }

    const helperEl = document.getElementById('slide3Helper');
    if (helperEl) {
        helperEl.textContent = `Menampilkan ${list.length} kampus · Target: ${target} (${slide3Strategy === 'ocss' ? 'Total Klaster' : 'Per Bulan'})`;
    }

    const labels = list.map(item => item.name.replace(/^UBSI\s+/i, ''));
    const months = KPI_DATA.months || [];
    const targetLine = list.map(() => target);

    const datasets = slide3Strategy === 'ocss'
        ? [
            { label: 'Total Sekolah Klaster Aktif', data: list.map(i => Number(i.ocss_total || 0)), backgroundColor: c.primary, borderRadius: 4 },
            { label: 'BJS Aktif Terverifikasi', data: list.map(i => Number(i.bjs_active || 0)), backgroundColor: c.emerald, borderRadius: 4 },
            { label: 'Target (' + target + ')', data: targetLine, type: 'line', borderColor: c.red, borderWidth: 2, borderDash: [5, 4], pointRadius: 0 },
        ]
        : [
            { label: months[0]?.label || 'Bln 1', data: list.map(i => (i[slide3Strategy] || [0, 0, 0])[0]), backgroundColor: c.primary, borderRadius: 4 },
            { label: months[1]?.label || 'Bln 2', data: list.map(i => (i[slide3Strategy] || [0, 0, 0])[1]), backgroundColor: c.accent, borderRadius: 4 },
            { label: months[2]?.label || 'Bln 3', data: list.map(i => (i[slide3Strategy] || [0, 0, 0])[2]), backgroundColor: c.emerald, borderRadius: 4 },
            { label: 'Target (' + target + '/bln)', data: targetLine, type: 'line', borderColor: c.red, borderWidth: 2, borderDash: [5, 4], pointRadius: 0 },
        ];

    chartInstances['slide3'] = new Chart(canvas, {
        type: 'bar',
        data: { labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { labels: { color: txtColor, font: { weight: '700' } } } },
            scales: {
                x: { ticks: { color: txtColor, maxRotation: 35, minRotation: 0, font: { size: 10 } }, grid: { display: false } },
                y: { beginAtZero: true, ticks: { color: txtColor, precision: 0 }, grid: { color: chartCommonGridColor() } },
            },
        },
    });
}

function renderSlide4Charts() {
    if (typeof Chart === 'undefined') return;
    const c = getBrandColors();
    const txtColor = chartCommonTextColor();

    const c1 = document.getElementById('chartSlide4OcssTraffic');
    if (c1) {
        destroyChart('slide4Traffic');
        const months = (KPI_DATA.months || []).map(m => m.label);
        const ocssData = KPI_DATA.ocssMonthlyInputs || { monthly: [0, 0, 0], cumulative: [0, 0, 0] };
        chartInstances['slide4Traffic'] = new Chart(c1, {
            type: 'bar',
            data: {
                labels: months,
                datasets: [
                    { label: 'Input Baru / Bulan', data: ocssData.monthly, backgroundColor: c.primary, borderRadius: 6, order: 2 },
                    { label: 'Akumulasi Periode Ini', data: ocssData.cumulative, type: 'line', borderColor: c.accent, backgroundColor: c.accent, borderWidth: 3, tension: 0.25, order: 1 },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { labels: { color: txtColor, font: { weight: '700' } } } },
                scales: {
                    x: { ticks: { color: txtColor }, grid: { display: false } },
                    y: { beginAtZero: true, ticks: { color: txtColor, precision: 0 }, grid: { color: chartCommonGridColor() } },
                },
            },
        });
    }

    const c2 = document.getElementById('chartSlide4OcssBjs');
    if (c2) {
        destroyChart('slide4Bjs');
        const top = [...(KPI_DATA.campuses || [])]
            .sort((a, b) => Number(b.ocss_total || 0) - Number(a.ocss_total || 0))
            .slice(0, 12);
        chartInstances['slide4Bjs'] = new Chart(c2, {
            type: 'bar',
            data: {
                labels: top.map(i => i.name.replace(/^UBSI\s+/i, '')),
                datasets: [
                    { label: 'Sudah Diinput', data: top.map(i => Number(i.ocss_total || 0)), backgroundColor: c.primary, borderRadius: 4 },
                    { label: 'Terverifikasi BJS (Aktif)', data: top.map(i => Number(i.bjs_active || 0)), backgroundColor: c.emerald, borderRadius: 4 },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { labels: { color: txtColor, font: { weight: '700' } } } },
                scales: {
                    x: { ticks: { color: txtColor, font: { size: 10 } }, grid: { display: false } },
                    y: { beginAtZero: true, ticks: { color: txtColor, precision: 0 }, grid: { color: chartCommonGridColor() } },
                },
            },
        });
    }
}

function getSelectedSlide5Campus() {
    const cid = Number(document.getElementById('slide5CampusSelect')?.value || 0);
    return (KPI_DATA.campuses || []).find(c => Number(c.id) === cid) || (KPI_DATA.campuses || [])[0] || null;
}

function renderSlide5() {
    renderSlide5Chart();
    const campus = getSelectedSlide5Campus();
    const strat = document.getElementById('slide5StrategySelect')?.value || 'octe';
    const tbody = document.getElementById('slide5TableBody');
    const titleEl = document.getElementById('slide5TableTitle');
    const countEl = document.getElementById('slide5ItemCount');
    if (!tbody) return;

    if (!campus) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:16px;">Belum ada data kampus untuk pilihan ini.</td></tr>';
        return;
    }

    const items = (campus.items || {})[strat] || [];
    if (titleEl) titleEl.textContent = `Kegiatan ${strat.toUpperCase()} — ${campus.name}`;
    if (countEl) countEl.textContent = `${items.length} item`;

    if (items.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; padding:18px; opacity:0.7;">Belum ada catatan ${strat.toUpperCase()} pada periode ini.</td></tr>`;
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

function renderSlide5Chart() {
    const canvas = document.getElementById('chartSlide5Campus');
    if (!canvas || typeof Chart === 'undefined') return;
    destroyChart('slide5');
    const campus = getSelectedSlide5Campus();
    if (!campus) return;

    const c = getBrandColors();
    const txtColor = chartCommonTextColor();
    const months = KPI_DATA.months || [];
    const stratKeys = ['octe', 'octh', 'ocss', 'ocfo', 'ocfs'];

    chartInstances['slide5'] = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: ['OCTE', 'OCTH', 'OCSS (Input)', 'OCFO', 'OCFS'],
            datasets: [
                { label: months[0]?.short || 'Bln 1', data: stratKeys.map(k => Number((campus[k] || [0, 0, 0])[0])), backgroundColor: c.primary, borderRadius: 4 },
                { label: months[1]?.short || 'Bln 2', data: stratKeys.map(k => Number((campus[k] || [0, 0, 0])[1])), backgroundColor: c.accent, borderRadius: 4 },
                { label: months[2]?.short || 'Bln 3', data: stratKeys.map(k => Number((campus[k] || [0, 0, 0])[2])), backgroundColor: c.emerald, borderRadius: 4 },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { labels: { color: txtColor, font: { weight: '700' } } } },
            scales: {
                x: { ticks: { color: txtColor }, grid: { display: false } },
                y: { beginAtZero: true, ticks: { color: txtColor, precision: 0 }, grid: { color: chartCommonGridColor() } },
            },
        },
    });
}

function renderSlide6() {
    const strat = document.getElementById('slide6StrategySelect')?.value || 'octe';
    const thead = document.getElementById('slide6TableHead');
    const tbody = document.getElementById('slide6TableBody');
    const titleEl = document.getElementById('slide6Title');
    if (!thead || !tbody) return;

    const campuses = KPI_DATA.campuses || [];
    const months = KPI_DATA.months || [];
    const target = Number((KPI_DATA.targets || {})[strat] || 2);
    if (titleEl) {
        titleEl.textContent = `Tabel KPI Seluruh Kampus (1 – ${campuses.length}) — ${strat.toUpperCase()}`;
    }

    if (strat === 'ocss') {
        thead.innerHTML = `
            <tr>
                <th>No</th>
                <th>Nama Kampus</th>
                <th>Klaster Aktif</th>
                <th>BJS Aktif</th>
                <th>Perlu Revisi</th>
                <th>Target OCSS</th>
                <th>Status</th>
            </tr>
        `;
        tbody.innerHTML = campuses.map((c, idx) => {
            const total = Number(c.ocss_total || 0);
            const met = total >= target;
            return `
                <tr>
                    <td>${idx + 1}</td>
                    <td><strong>${escapeHtml(c.name)}</strong></td>
                    <td class="${met ? 'cell-ok' : 'cell-miss'}">${total}</td>
                    <td class="cell-ok">${Number(c.bjs_active || 0)}</td>
                    <td>${Number(c.bjs_revision || 0)}</td>
                    <td class="cell-total">${target}</td>
                    <td><span class="${met ? 'kpi-status-ok' : 'kpi-status-miss'}">${met ? 'Tercapai' : 'Belum Tercapai'}</span></td>
                </tr>
            `;
        }).join('');
        return;
    }

    thead.innerHTML = `
        <tr>
            <th>No</th>
            <th>Nama Kampus</th>
            <th>${escapeHtml(months[0]?.label || 'Bln 1')}</th>
            <th>${escapeHtml(months[1]?.label || 'Bln 2')}</th>
            <th>${escapeHtml(months[2]?.label || 'Bln 3')}</th>
            <th>Total 3 Bln</th>
            <th>Status (${escapeHtml(months[2]?.short || 'Bln 3')})</th>
        </tr>
    `;

    tbody.innerHTML = campuses.map((c, idx) => {
        const vals = c[strat] || [0, 0, 0];
        const v0 = Number(vals[0] || 0), v1 = Number(vals[1] || 0), v2 = Number(vals[2] || 0);
        const total = v0 + v1 + v2;
        const metLatest = v2 >= target;
        return `
            <tr>
                <td>${idx + 1}</td>
                <td><strong>${escapeHtml(c.name)}</strong></td>
                <td class="${v0 >= target ? 'cell-ok' : 'cell-miss'}">${v0}</td>
                <td class="${v1 >= target ? 'cell-ok' : 'cell-miss'}">${v1}</td>
                <td class="${v2 >= target ? 'cell-ok' : 'cell-miss'}">${v2}</td>
                <td class="cell-total">${total}</td>
                <td><span class="${metLatest ? 'kpi-status-ok' : 'kpi-status-miss'}">${metLatest ? 'Tercapai' : 'Belum Tercapai'}</span></td>
            </tr>
        `;
    }).join('');
}

function renderSlide7() {
    const val = document.getElementById('slide7CampusSelect')?.value || 'all';
    const titleEl = document.getElementById('slide7Title');
    const pillsEl = document.getElementById('slide7Pills');
    const cardsEl = document.getElementById('slide7Cards');
    if (!pillsEl || !cardsEl) return;

    const campuses = KPI_DATA.campuses || [];
    const targets = KPI_DATA.targets || { octe: 2, octh: 2, ocss: 60, ocfo: 5, ocfs: 5 };
    const latestShort = (KPI_DATA.months || [])[2]?.short || 'Bln Akhir';

    if (val === 'all') {
        if (titleEl) titleEl.textContent = `Prioritas Akselerasi KPI — Semua Kampus (${campuses.length} Unit)`;
        const totalUnits = campuses.length || 1;
        const metCounts = {
            octe: campuses.filter(c => (c.octe?.[2] || 0) >= targets.octe).length,
            octh: campuses.filter(c => (c.octh?.[2] || 0) >= targets.octh).length,
            ocss: campuses.filter(c => (c.ocss_total || 0) >= targets.ocss).length,
            ocfo: campuses.filter(c => (c.ocfo?.[2] || 0) >= targets.ocfo).length,
            ocfs: campuses.filter(c => (c.ocfs?.[2] || 0) >= targets.ocfs).length,
        };
        const zeroCampuses = campuses.filter(c => ((c.octe?.[2] || 0) + (c.octh?.[2] || 0) + (c.ocfs?.[2] || 0)) === 0).length;
        const totals = KPI_DATA.totals || {};

        pillsEl.innerHTML = [
            { lbl: `OCTE (${latestShort}): ${metCounts.octe}/${totalUnits} capai target`, ok: metCounts.octe >= totalUnits / 2 },
            { lbl: `OCTH (${latestShort}): ${metCounts.octh}/${totalUnits} capai target`, ok: metCounts.octh >= totalUnits / 2 },
            { lbl: `OCSS (Klaster): ${metCounts.ocss}/${totalUnits} capai target`, ok: metCounts.ocss >= totalUnits / 2 },
            { lbl: `OCFO (${latestShort}): ${metCounts.ocfo}/${totalUnits} capai target`, ok: metCounts.ocfo >= totalUnits / 2 },
            { lbl: `OCFS (${latestShort}): ${metCounts.ocfs}/${totalUnits} capai target`, ok: metCounts.ocfs >= totalUnits / 2 },
        ].map(p => `<span class="kpi-closing-pill ${p.ok ? 'pill-ok' : 'pill-warn'}">${escapeHtml(p.lbl)}</span>`).join('');

        cardsEl.innerHTML = `
            <div class="kpi-action-card">
                <h3>1. Akselerasi Verifikasi BJS (OCSS)</h3>
                <p>Dari <strong>${totals.ocss || 0} sekolah</strong> pada klaster PMB aktif, baru <strong>${totals.bjs_active || 0} sekolah</strong> berstatus BJS Aktif (${totals.bjs_revision || 0} perlu revisi). Perlu percepatan verifikasi MoU oleh Administrasi/Superadmin dan tindak lanjut revisi dari kampus.</p>
            </div>
            <div class="kpi-action-card">
                <h3>2. Pendampingan ${zeroCampuses} Kampus Minim Aktivitas</h3>
                <p>Terdapat <strong>${zeroCampuses} unit kampus</strong> yang realisasi kegiatan OCTE, OCTH, dan OCFS pada bulan ${escapeHtml(latestShort)} masih nol. Perlu penjadwalan minimal 2 event &amp; 2 hangout untuk periode berikutnya.</p>
            </div>
            <div class="kpi-action-card">
                <h3>3. Reaktivasi Pemasangan Spanduk (OCFS)</h3>
                <p>Pencapaian OCFS bulan ${escapeHtml(latestShort)} baru terpenuhi oleh <strong>${metCounts.ocfs} dari ${totalUnits} kampus</strong>. Pastikan pemasangan dan pelaporan foto spanduk sesuai tanggal pasang (<code>installed_at</code>) bulan berjalan.</p>
            </div>
            <div class="kpi-action-card">
                <h3>4. Kelengkapan 4 Dokumen Event (OCTE &amp; OCTH)</h3>
                <p>Pastikan setiap event disetujui segera melengkapi <strong>4 dokumen wajib</strong> (Proposal, Laporan, Dokumentasi Foto, dan Video) agar status event terhitung sah sebagai <em>Selesai</em> pada KPI Markom.</p>
            </div>
        `;
        return;
    }

    const campus = campuses.find(c => String(c.id) === String(val));
    if (!campus) return;
    if (titleEl) titleEl.textContent = `Rekomendasi Akselerasi — ${campus.name}`;

    const metrics = [
        { key: 'OCTE', cur: Number(campus.octe?.[2] || 0), tgt: targets.octe },
        { key: 'OCTH', cur: Number(campus.octh?.[2] || 0), tgt: targets.octh },
        { key: 'OCSS', cur: Number(campus.ocss_total || 0), tgt: targets.ocss },
        { key: 'OCFO', cur: Number(campus.ocfo?.[2] || 0), tgt: targets.ocfo },
        { key: 'OCFS', cur: Number(campus.ocfs?.[2] || 0), tgt: targets.ocfs },
    ];

    pillsEl.innerHTML = metrics.map(m => {
        const gap = Math.max(0, m.tgt - m.cur);
        const ok = gap === 0;
        const text = ok ? `${m.key}: ${m.cur}/${m.tgt} (Tercapai)` : `${m.key}: ${m.cur}/${m.tgt} (Kurang ${gap})`;
        return `<span class="kpi-closing-pill ${ok ? 'pill-ok' : 'pill-warn'}">${escapeHtml(text)}</span>`;
    }).join('');

    cardsEl.innerHTML = `
        <div class="kpi-action-card">
            <h3>1. Target Event &amp; Hangout (${escapeHtml(latestShort)})</h3>
            <p>Realisasi OCTE: <strong>${metrics[0].cur}/${metrics[0].tgt}</strong> dan OCTH: <strong>${metrics[1].cur}/${metrics[1].tgt}</strong>. Fokuskan pengajuan event &amp; open house lebih awal agar lolos approval dan melengkapi 4 dokumen sebelum akhir bulan.</p>
        </div>
        <div class="kpi-action-card">
            <h3>2. Kemitraan Sekolah &amp; BJS (OCSS)</h3>
            <p>Total input klaster aktif: <strong>${campus.ocss_total || 0}/${targets.ocss} sekolah</strong>, dengan <strong>${campus.bjs_active || 0} BJS Aktif</strong> dan <strong>${campus.bjs_revision || 0} perlu revisi</strong>. Segera lengkapi atau revisi MoU sekolah mitra.</p>
        </div>
        <div class="kpi-action-card">
            <h3>3. Peserta Magang OJT (OCFO)</h3>
            <p>Peserta OJT aktif pada ${escapeHtml(latestShort)}: <strong>${metrics[3].cur}/${metrics[3].tgt} peserta</strong>. Pastikan tanggal mulai dan selesai periode magang OJT tercatat akurat di modul One Campus Five OJT.</p>
        </div>
        <div class="kpi-action-card">
            <h3>4. Pemasangan Spanduk (OCFS)</h3>
            <p>Jumlah spanduk terpasang pada ${escapeHtml(latestShort)}: <strong>${metrics[4].cur}/${metrics[4].tgt} titik</strong>. Lengkapi titik strategis sekolah/wilayah kampus beserta foto bukti pemasangan.</p>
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
        const C_GREEN = '059669';
        const C_RED = 'DC2626';
        const C_SLATE = '64748B';
        const isAllDark = tpl === 'midnight-pro';
        const isHeroLight = tpl === 'modern-light';
        const contentBg = isAllDark ? C_DARK : 'F8FAFC';
        const contentCardBg = isAllDark ? '1E293B' : 'FFFFFF';
        const contentText = isAllDark ? 'F8FAFC' : '0F172A';
        const contentMuted = isAllDark ? '94A3B8' : '64748B';
        const contentBorder = isAllDark ? '334155' : 'E2E8F0';
        const heroBg = isHeroLight ? 'FFFFFF' : C_DARK;
        const heroText = isHeroLight ? '0F172A' : 'FFFFFF';
        const heroSub = isHeroLight ? '475569' : 'CBD5E1';

        const pptx = new PptxGenJS();
        pptx.layout = 'LAYOUT_WIDE';
        pptx.title = `Presentasi KPI 5 Strategi Markom — ${KPI_DATA.institutionShort || 'KPI Markom'}`;
        pptx.author = 'EventHub DMER (Markom)';

        const logoInfo = await resolveLogoPngDataUrl();
        const months = KPI_DATA.months || [];
        const m0 = months[0]?.short || 'Bln 1';
        const m1 = months[1]?.short || 'Bln 2';
        const m2 = months[2]?.short || 'Bln 3';
        const totals = KPI_DATA.totals || {};
        const mt = KPI_DATA.monthlyTotals || {};
        const targets = KPI_DATA.targets || { octe: 2, octh: 2, ocss: 60, ocfo: 5, ocfs: 5 };
        const campuses = KPI_DATA.campuses || [];

        const addHeader = (slide, eyebrow, titleText, rightText) => {
            slide.background = { color: contentBg };
            if (tpl === 'modern-light') {
                slide.addShape(pptx.ShapeType.rect, { x: 0, y: 0, w: 13.33, h: 0.08, fill: { color: C_PRIMARY } });
            }
            slide.addText(eyebrow.toUpperCase(), { x: 0.55, y: 0.35, w: 9.2, h: 0.25, fontSize: 10, bold: true, color: C_PRIMARY });
            slide.addText(titleText, { x: 0.55, y: 0.58, w: 9.5, h: 0.45, fontSize: 20, bold: true, color: contentText });
            if (rightText) {
                slide.addText(rightText, { x: 9.8, y: 0.48, w: 3.0, h: 0.35, fontSize: 10, color: contentMuted, align: 'right' });
            }
            if (logoInfo) {
                const lh = 0.38;
                const lw = Math.min(1.2, lh * (logoInfo.ratio || 1.6));
                slide.addImage({ data: logoInfo.data, x: 13.33 - 0.55 - lw, y: 0.24, w: lw, h: lh });
            }
        };

        // SLIDE 1: COVER / HERO
        const s1 = pptx.addSlide();
        s1.background = { color: heroBg };
        if (isHeroLight) {
            s1.addShape(pptx.ShapeType.rect, { x: 0, y: 0, w: 13.33, h: 0.1, fill: { color: C_PRIMARY } });
        }
        if (logoInfo) {
            const lh = 0.65;
            const lw = Math.min(2.0, lh * (logoInfo.ratio || 1.6));
            s1.addImage({ data: logoInfo.data, x: 0.65, y: 0.5, w: lw, h: lh });
        }
        s1.addText(KPI_DATA.subtitle || 'DMER (MARKOM)', {
            x: logoInfo ? 2.5 : 0.65, y: 0.58, w: 5.5, h: 0.38,
            fontSize: 11, bold: true, color: isHeroLight ? C_PRIMARY : 'BAE6FD',
        });
        s1.addText('Laporan Capaian KPI', { x: 0.65, y: 1.75, w: 11.8, h: 0.75, fontSize: 36, bold: true, color: heroText });
        s1.addText(`5 Strategi Markom — ${KPI_DATA.institutionShort || ''}`, { x: 0.65, y: 2.45, w: 11.8, h: 0.75, fontSize: 34, bold: true, color: isHeroLight ? C_PRIMARY : C_ACCENT });
        s1.addText(
            `Evaluasi bulanan ${campuses.length} unit kampus periode ${KPI_DATA.periodLabel || ''}: OCTE, OCTH, OCSS (klaster ${KPI_DATA.activePmbPeriod || '-'}), OCFO, dan OCFS beserta rincian kegiatan & verifikasi BJS.`,
            { x: 0.65, y: 3.35, w: 11.0, h: 0.85, fontSize: 15, color: heroSub }
        );

        const heroCards = [
            { lbl: 'OCTE (Event)', val: String(totals.octe || 0), sub: 'Target 2 / bln', col: C_GREEN },
            { lbl: 'OCTH (Hangout)', val: String(totals.octh || 0), sub: 'Target 2 / bln', col: C_ACCENT },
            { lbl: 'OCSS (Sixty School)', val: String(totals.ocss || 0), sub: `${totals.bjs_active || 0} BJS Aktif`, col: C_PRIMARY },
            { lbl: 'OCFO (Five OJT)', val: String(totals.ocfo || 0), sub: 'OJT-Bulan Aktif', col: heroSub },
            { lbl: 'OCFS (Spanduk)', val: String(totals.ocfs || 0), sub: 'Target 5 / bln', col: C_RED },
        ];
        heroCards.forEach((hc, idx) => {
            const cx = 0.65 + idx * 2.44;
            s1.addShape(pptx.ShapeType.roundRect, {
                x: cx, y: 5.05, w: 2.28, h: 1.75,
                fill: { color: isHeroLight ? 'F1F5F9' : '1E293B' },
                line: { color: isHeroLight ? 'CBD5E1' : '334155', pt: 1 },
                rectRadius: 0.12,
            });
            s1.addText(hc.lbl, { x: cx + 0.16, y: 5.2, w: 1.96, h: 0.3, fontSize: 10.5, bold: true, color: heroSub });
            s1.addText(hc.val, { x: cx + 0.16, y: 5.55, w: 1.96, h: 0.65, fontSize: 28, bold: true, color: heroText });
            s1.addText(hc.sub, { x: cx + 0.16, y: 6.28, w: 1.96, h: 0.3, fontSize: 10.5, bold: true, color: hc.col });
        });

        // SLIDE 2: RINGKASAN EKSEKUTIF
        const s2 = pptx.addSlide();
        addHeader(s2, 'RINGKASAN EKSEKUTIF', `Tren Realisasi Bulanan 5 Strategi (${KPI_DATA.periodLabel || ''})`, `${campuses.length} Unit Kampus`);
        const s2Cards = [
            { lbl: 'OCTE (Total 3 Bln)', val: String(totals.octe || 0), sub: `${m0} ${mt.octe?.[0] || 0} · ${m1} ${mt.octe?.[1] || 0} · ${m2} ${mt.octe?.[2] || 0}`, col: C_PRIMARY },
            { lbl: 'OCTH (Total 3 Bln)', val: String(totals.octh || 0), sub: `${m0} ${mt.octh?.[0] || 0} · ${m1} ${mt.octh?.[1] || 0} · ${m2} ${mt.octh?.[2] || 0}`, col: C_ACCENT },
            { lbl: 'OCFO (OJT-Bulan)', val: String(totals.ocfo || 0), sub: `${m0} ${mt.ocfo?.[0] || 0} · ${m1} ${mt.ocfo?.[1] || 0} · ${m2} ${mt.ocfo?.[2] || 0}`, col: C_GREEN },
            { lbl: 'OCSS / OCFS', val: `${totals.ocss || 0} / ${totals.ocfs || 0}`, sub: `${totals.bjs_active || 0} BJS Aktif · OCFS ${totals.ocfs || 0}`, col: contentText },
        ];
        s2Cards.forEach((sc, idx) => {
            const cx = 0.55 + idx * 3.08;
            s2.addShape(pptx.ShapeType.roundRect, { x: cx, y: 1.2, w: 2.94, h: 1.25, fill: { color: contentCardBg }, line: { color: contentBorder, pt: 1 }, rectRadius: 0.1 });
            s2.addText(sc.lbl, { x: cx + 0.14, y: 1.3, w: 2.66, h: 0.25, fontSize: 10, bold: true, color: contentMuted });
            s2.addText(sc.val, { x: cx + 0.14, y: 1.56, w: 2.66, h: 0.45, fontSize: 22, bold: true, color: sc.col });
            s2.addText(sc.sub, { x: cx + 0.14, y: 2.05, w: 2.66, h: 0.28, fontSize: 9.5, color: contentMuted });
        });

        const monthLabels = months.map(m => m.label);
        s2.addShape(pptx.ShapeType.roundRect, { x: 0.55, y: 2.65, w: 12.23, h: 4.45, fill: { color: contentCardBg }, line: { color: contentBorder, pt: 1 }, rectRadius: 0.1 });
        s2.addChart(pptx.ChartType.bar, [
            { name: 'OCTE', labels: monthLabels, values: mt.octe || [0, 0, 0] },
            { name: 'OCTH', labels: monthLabels, values: mt.octh || [0, 0, 0] },
            { name: 'OCFO', labels: monthLabels, values: mt.ocfo || [0, 0, 0] },
            { name: 'OCFS', labels: monthLabels, values: mt.ocfs || [0, 0, 0] },
        ], {
            x: 0.75, y: 2.8, w: 11.83, h: 4.15,
            barGrouping: 'clustered',
            chartColors: [C_PRIMARY, C_ACCENT, C_GREEN, C_SLATE],
            showLegend: true, legendPos: 't',
            valAxisLabelColor: contentMuted, catAxisLabelColor: contentMuted,
        });

        // SLIDE 3: PERBANDINGAN ANTAR KAMPUS — OCTE & OCTH (TOP 12)
        const s3 = pptx.addSlide();
        addHeader(s3, 'PERBANDINGAN ANTAR KAMPUS', 'Realisasi OCTE & OCTH (Top 12 Kampus)', `Target: OCTE ${targets.octe}/bln · OCTH ${targets.octh}/bln`);
        const topOcte = [...campuses].sort((a, b) => campusTotalForStrategy(b, 'octe') - campusTotalForStrategy(a, 'octe')).slice(0, 12);
        const topOcth = [...campuses].sort((a, b) => campusTotalForStrategy(b, 'octh') - campusTotalForStrategy(a, 'octh')).slice(0, 12);

        const addCampusBarCard = (slide, list, strat, boxX, titleTxt) => {
            slide.addShape(pptx.ShapeType.roundRect, { x: boxX, y: 1.2, w: 6.0, h: 5.85, fill: { color: contentCardBg }, line: { color: contentBorder, pt: 1 }, rectRadius: 0.1 });
            slide.addText(titleTxt, { x: boxX + 0.16, y: 1.32, w: 5.68, h: 0.3, fontSize: 12, bold: true, color: contentText });
            if (list.length > 0) {
                const cLabels = list.map(i => i.name.replace(/^UBSI\s+/i, '').slice(0, 16));
                slide.addChart(pptx.ChartType.bar, [
                    { name: m0, labels: cLabels, values: list.map(i => Number((i[strat] || [0, 0, 0])[0])) },
                    { name: m1, labels: cLabels, values: list.map(i => Number((i[strat] || [0, 0, 0])[1])) },
                    { name: m2, labels: cLabels, values: list.map(i => Number((i[strat] || [0, 0, 0])[2])) },
                ], {
                    x: boxX + 0.12, y: 1.68, w: 5.76, h: 5.2,
                    barGrouping: 'clustered',
                    chartColors: [C_PRIMARY, C_ACCENT, C_GREEN],
                    showLegend: true, legendPos: 't',
                    catAxisLabelFontSize: 8, valAxisLabelColor: contentMuted, catAxisLabelColor: contentMuted,
                });
            }
        };
        addCampusBarCard(s3, topOcte, 'octe', 0.55, `OCTE (One Campus Two Event) — ${m0}, ${m1}, ${m2}`);
        addCampusBarCard(s3, topOcth, 'octh', 6.78, `OCTH (One Campus Two Hangout) — ${m0}, ${m1}, ${m2}`);

        // SLIDE 4: ANALISIS OCSS & VERIFIKASI BJS
        const s4 = pptx.addSlide();
        const bjsPct = (totals.ocss || 0) > 0 ? ((totals.bjs_active / totals.ocss) * 100).toFixed(1) : '0';
        addHeader(s4, 'ANALISIS ONE CAMPUS SIXTY SCHOOL (OCSS)', 'Trafik Input Bulanan & Verifikasi BJS', `${totals.ocss || 0} Diinput · ${totals.bjs_active || 0} BJS Aktif (${bjsPct}%)`);
        s4.addShape(pptx.ShapeType.roundRect, { x: 0.55, y: 1.2, w: 6.0, h: 5.85, fill: { color: contentCardBg }, line: { color: contentBorder, pt: 1 }, rectRadius: 0.1 });
        s4.addText(`Input Sekolah Baru per Bulan (${KPI_DATA.periodLabel || ''})`, { x: 0.72, y: 1.32, w: 5.65, h: 0.3, fontSize: 12, bold: true, color: contentText });
        s4.addChart(pptx.ChartType.bar, [
            { name: 'Input Baru / Bulan', labels: monthLabels, values: KPI_DATA.ocssMonthlyInputs?.monthly || [0, 0, 0] },
            { name: 'Akumulasi Periode Ini', labels: monthLabels, values: KPI_DATA.ocssMonthlyInputs?.cumulative || [0, 0, 0] },
        ], {
            x: 0.7, y: 1.72, w: 5.7, h: 5.15,
            barGrouping: 'clustered',
            chartColors: [C_PRIMARY, C_ACCENT],
            showLegend: true, legendPos: 't',
            valAxisLabelColor: contentMuted, catAxisLabelColor: contentMuted,
        });

        s4.addShape(pptx.ShapeType.roundRect, { x: 6.78, y: 1.2, w: 6.0, h: 5.85, fill: { color: contentCardBg }, line: { color: contentBorder, pt: 1 }, rectRadius: 0.1 });
        s4.addText('Total Sekolah Diinput vs. Verifikasi BJS Aktif (Top 12)', { x: 6.95, y: 1.32, w: 5.65, h: 0.3, fontSize: 12, bold: true, color: contentText });
        const topOcss = [...campuses].sort((a, b) => Number(b.ocss_total || 0) - Number(a.ocss_total || 0)).slice(0, 12);
        if (topOcss.length > 0) {
            const sLabels = topOcss.map(i => i.name.replace(/^UBSI\s+/i, '').slice(0, 16));
            s4.addChart(pptx.ChartType.bar, [
                { name: 'Sudah Diinput', labels: sLabels, values: topOcss.map(i => Number(i.ocss_total || 0)) },
                { name: 'BJS Aktif', labels: sLabels, values: topOcss.map(i => Number(i.bjs_active || 0)) },
            ], {
                x: 6.9, y: 1.72, w: 5.75, h: 5.15,
                barGrouping: 'clustered',
                chartColors: [C_PRIMARY, C_GREEN],
                showLegend: true, legendPos: 't',
                catAxisLabelFontSize: 8, valAxisLabelColor: contentMuted, catAxisLabelColor: contentMuted,
            });
        }

        // SLIDE 5: PERBANDINGAN ANTAR KAMPUS — OCFO & OCFS (TOP 12)
        const s5 = pptx.addSlide();
        addHeader(s5, 'PERBANDINGAN ANTAR KAMPUS', 'Realisasi OCFO (Five OJT) & OCFS (Five Spanduk)', `Target: OCFO ${targets.ocfo}/bln · OCFS ${targets.ocfs}/bln`);
        const topOcfo = [...campuses].sort((a, b) => campusTotalForStrategy(b, 'ocfo') - campusTotalForStrategy(a, 'ocfo')).slice(0, 12);
        const topOcfs = [...campuses].sort((a, b) => campusTotalForStrategy(b, 'ocfs') - campusTotalForStrategy(a, 'ocfs')).slice(0, 12);
        addCampusBarCard(s5, topOcfo, 'ocfo', 0.55, `OCFO (One Campus Five OJT) — ${m0}, ${m1}, ${m2}`);
        addCampusBarCard(s5, topOcfs, 'ocfs', 6.78, `OCFS (One Campus Five Spanduk) — ${m0}, ${m1}, ${m2}`);

        // SLIDE 6+: MATRIKS KINERJA LENGKAP SELURUH KAMPUS (PAGINATED 14 BARIS / SLIDE)
        const pageSize = 14;
        const totalPages = Math.max(1, Math.ceil(campuses.length / pageSize));
        for (let page = 0; page < totalPages; page++) {
            const slice = campuses.slice(page * pageSize, (page + 1) * pageSize);
            const sm = pptx.addSlide();
            const pageTitle = totalPages > 1
                ? `Matriks KPI Seluruh Kampus (Bagian ${page + 1} / ${totalPages})`
                : `Matriks KPI Seluruh Kampus (${campuses.length} Unit)`;
            addHeader(sm, 'MATRIKS KINERJA LENGKAP', pageTitle, `Bulan Evaluasi Akhir: ${months[2]?.label || m2} (Merah = Belum Target)`);

            const tblRows = [[
                { text: 'No', options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: 'Nama Kampus', options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' } } },
                { text: `OCTE (${m2} / 3 Bln)`, options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: `OCTH (${m2} / 3 Bln)`, options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: 'OCSS (Klaster / BJS)', options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: `OCFO (${m2} / 3 Bln)`, options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: `OCFS (${m2} / 3 Bln)`, options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
                { text: 'Capaian Target', options: { bold: true, color: 'FFFFFF', fill: { color: '0F172A' }, align: 'center' } },
            ]];

            slice.forEach((c, idx) => {
                const rowNo = page * pageSize + idx + 1;
                const e2 = Number(c.octe?.[2] || 0), eSum = campusTotalForStrategy(c, 'octe');
                const h2 = Number(c.octh?.[2] || 0), hSum = campusTotalForStrategy(c, 'octh');
                const sTot = Number(c.ocss_total || 0), sBjs = Number(c.bjs_active || 0);
                const o2 = Number(c.ocfo?.[2] || 0), oSum = campusTotalForStrategy(c, 'ocfo');
                const f2 = Number(c.ocfs?.[2] || 0), fSum = campusTotalForStrategy(c, 'ocfs');

                const metCount = (e2 >= targets.octe ? 1 : 0) + (h2 >= targets.octh ? 1 : 0) + (sTot >= targets.ocss ? 1 : 0) + (o2 >= targets.ocfo ? 1 : 0) + (f2 >= targets.ocfs ? 1 : 0);
                const cellStyle = (ok) => ok
                    ? { color: C_GREEN, bold: true, fill: { color: contentCardBg }, align: 'center' }
                    : { color: 'FFFFFF', bold: true, fill: { color: C_RED }, align: 'center' };

                tblRows.push([
                    { text: String(rowNo), options: { align: 'center', color: contentText, fill: { color: contentCardBg } } },
                    { text: c.name, options: { bold: true, color: contentText, fill: { color: contentCardBg } } },
                    { text: `${e2} / ${eSum}`, options: cellStyle(e2 >= targets.octe) },
                    { text: `${h2} / ${hSum}`, options: cellStyle(h2 >= targets.octh) },
                    { text: `${sTot} (${sBjs} BJS)`, options: cellStyle(sTot >= targets.ocss) },
                    { text: `${o2} / ${oSum}`, options: cellStyle(o2 >= targets.ocfo) },
                    { text: `${f2} / ${fSum}`, options: cellStyle(f2 >= targets.ocfs) },
                    { text: `${metCount}/5 Strategi`, options: cellStyle(metCount === 5) },
                ]);
            });

            sm.addTable(tblRows, {
                x: 0.55, y: 1.2, w: 12.23,
                colW: [0.55, 3.38, 1.4, 1.4, 1.6, 1.3, 1.3, 1.3],
                rowH: 0.36,
                fontSize: 9.5,
                border: { type: 'solid', color: contentBorder, pt: 0.7 },
                valign: 'middle',
            });
        }

        // SLIDE AKHIR: RENCANA TINDAK LANJUT
        const sl = pptx.addSlide();
        sl.background = { color: heroBg };
        if (isHeroLight) {
            sl.addShape(pptx.ShapeType.rect, { x: 0, y: 0, w: 13.33, h: 0.1, fill: { color: C_PRIMARY } });
        }
        sl.addText('RENCANA TINDAK LANJUT', { x: 0.65, y: 0.4, w: 8, h: 0.28, fontSize: 10.5, bold: true, color: isHeroLight ? C_PRIMARY : C_ACCENT });
        sl.addText(`Prioritas Akselerasi KPI — ${KPI_DATA.institutionShort || 'Semua Kampus'}`, { x: 0.65, y: 0.68, w: 11.5, h: 0.5, fontSize: 22, bold: true, color: heroText });

        const totalUnits = campuses.length || 1;
        const metCounts = {
            octe: campuses.filter(c => (c.octe?.[2] || 0) >= targets.octe).length,
            octh: campuses.filter(c => (c.octh?.[2] || 0) >= targets.octh).length,
            ocss: campuses.filter(c => (c.ocss_total || 0) >= targets.ocss).length,
            ocfo: campuses.filter(c => (c.ocfo?.[2] || 0) >= targets.ocfo).length,
            ocfs: campuses.filter(c => (c.ocfs?.[2] || 0) >= targets.ocfs).length,
        };
        const zeroCampuses = campuses.filter(c => ((c.octe?.[2] || 0) + (c.octh?.[2] || 0) + (c.ocfs?.[2] || 0)) === 0).length;

        const closingPills = [
            `OCTE (${m2}): ${metCounts.octe}/${totalUnits}`,
            `OCTH (${m2}): ${metCounts.octh}/${totalUnits}`,
            `OCSS (Klaster): ${metCounts.ocss}/${totalUnits}`,
            `OCFO (${m2}): ${metCounts.ocfo}/${totalUnits}`,
            `OCFS (${m2}): ${metCounts.ocfs}/${totalUnits}`,
        ];
        closingPills.forEach((pTxt, idx) => {
            sl.addShape(pptx.ShapeType.roundRect, {
                x: 0.65 + idx * 2.44, y: 1.32, w: 2.32, h: 0.4,
                fill: { color: isHeroLight ? 'EFF6FF' : '1E293B' },
                line: { color: C_PRIMARY, pt: 1 },
                rectRadius: 0.2,
            });
            sl.addText(pTxt, { x: 0.65 + idx * 2.44, y: 1.32, w: 2.32, h: 0.4, fontSize: 10, bold: true, color: heroText, align: 'center', valign: 'middle' });
        });

        const actions = [
            {
                t: '1. Akselerasi Verifikasi BJS (OCSS)',
                d: `Dari ${totals.ocss || 0} sekolah di klaster PMB aktif, ${totals.bjs_active || 0} berstatus BJS Aktif (${totals.bjs_revision || 0} perlu revisi). Percepat proses review & verifikasi Administrasi/Superadmin.`,
            },
            {
                t: `2. Pendampingan ${zeroCampuses} Kampus Minim Aktivitas`,
                d: `Terdapat ${zeroCampuses} unit kampus dengan realisasi nol pada OCTE, OCTH, dan OCFS di bulan ${m2}. Jadwalkan minimal 2 event & 2 hangout lebih awal.`,
            },
            {
                t: '3. Reaktivasi Pemasangan Spanduk (OCFS)',
                d: `Target OCFS bulan ${m2} terpenuhi oleh ${metCounts.ocfs} dari ${totalUnits} kampus. Pastikan tanggal pemasangan (installed_at) & foto bukti tercatat sesuai bulan berjalan.`,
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
                line: { color: isHeroLight ? 'CBD5E1' : '334155', pt: 1 },
                rectRadius: 0.12,
            });
            sl.addText(ac.t, { x: ax + 0.22, y: ay + 0.18, w: 5.46, h: 0.4, fontSize: 14, bold: true, color: isHeroLight ? C_PRIMARY : C_ACCENT });
            sl.addText(ac.d, { x: ax + 0.22, y: ay + 0.68, w: 5.46, h: 1.3, fontSize: 12, color: heroSub });
        });

        sl.addText(`${KPI_DATA.institutionName || 'BSI Grup'} · Evaluasi KPI Markom (${KPI_DATA.periodLabel || ''})`, {
            x: 0.65, y: 6.9, w: 12.0, h: 0.35, fontSize: 10, color: heroSub,
        });

        const safeName = String(KPI_DATA.institutionShort || 'KPI-Markom').replace(/[^a-z0-9]+/gi, '-');
        const safePeriod = String(KPI_DATA.endMonth || 'export').replace(/[^0-9-]+/g, '');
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

.kpi-deck-title {
    font-size: 14px;
    font-weight: 700;
    color: #FFFFFF;
}

.kpi-deck-subtitle {
    font-size: 13px;
    color: #94A3B8;
}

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

.kpi-nav-btn:hover {
    background: rgba(255, 255, 255, 0.18);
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

.kpi-dot.active {
    width: 22px;
    background: var(--slide-primary);
}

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
    padding: 26px 32px;
    flex-direction: column;
    justify-content: space-between;
    overflow-y: auto;
}

.kpi-slide.active {
    display: flex;
}

/* Template 1: Executive Dark & Light (Default) */
.tpl-executive-navy .kpi-slide-hero {
    background: radial-gradient(circle at 88% 18%, color-mix(in srgb, var(--slide-primary) 34%, transparent), transparent 52%),
                linear-gradient(135deg, var(--slide-dark) 0%, color-mix(in srgb, var(--slide-primary) 26%, var(--slide-dark)) 100%);
    color: #F8FAFC;
}

.tpl-executive-navy .kpi-slide-content {
    background: #F8FAFC;
    color: #0F172A;
}

/* Template 2: Modern Clean Corporate (All Light) */
.tpl-modern-light .kpi-slide-hero,
.tpl-modern-light .kpi-slide-content {
    background: linear-gradient(180deg, #FFFFFF 0%, #F1F5F9 100%);
    color: #0F172A;
    border-top: 6px solid var(--slide-primary);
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

/* Template 3: Midnight Pitch Deck (All Dark) */
.tpl-midnight-pro .kpi-slide-hero,
.tpl-midnight-pro .kpi-slide-content {
    background: radial-gradient(circle at 85% 15%, color-mix(in srgb, var(--slide-primary) 30%, transparent), transparent 50%),
                linear-gradient(135deg, var(--slide-dark) 0%, #0F172A 100%);
    color: #F8FAFC;
}

.tpl-midnight-pro .kpi-slide-head h2,
.tpl-midnight-pro .kpi-card-title,
.tpl-midnight-pro .kpi-stat-card .val { color: #F8FAFC; }
.tpl-midnight-pro .kpi-stat-card,
.tpl-midnight-pro .kpi-card-box,
.tpl-midnight-pro .kpi-filter-strip {
    background: rgba(255, 255, 255, 0.05);
    border-color: rgba(255, 255, 255, 0.14);
    color: #F1F5F9;
}
.tpl-midnight-pro .kpi-stat-card .lbl,
.tpl-midnight-pro .kpi-stat-card .sub,
.tpl-midnight-pro .kpi-card-sub,
.tpl-midnight-pro .kpi-head-meta { color: #94A3B8; }
.tpl-midnight-pro .kpi-tab { background: rgba(255,255,255,0.08); color: #E2E8F0; border-color: rgba(255,255,255,0.16); }
.tpl-midnight-pro .kpi-select { background: #1E293B; color: #F8FAFC; border-color: rgba(255,255,255,0.2); }
.tpl-midnight-pro .kpi-table td { border-bottom-color: rgba(255,255,255,0.09); color: #E2E8F0; }

/* Shared Slide Elements */
.kpi-hero-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

.kpi-hero-brand-wrap {
    display: flex;
    align-items: center;
    gap: 12px;
}

.kpi-hero-logo {
    height: 44px;
    max-width: 150px;
    object-fit: contain;
    background: #FFFFFF;
    padding: 4px 8px;
    border-radius: 8px;
}

.kpi-hero-badge {
    display: inline-block;
    padding: 5px 14px;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--slide-primary) 55%, #ffffff);
    background: color-mix(in srgb, var(--slide-primary) 24%, transparent);
    color: #BAE6FD;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.kpi-hero-format {
    font-size: 12px;
    color: #94A3B8;
}

.kpi-hero-main {
    margin: auto 0;
    max-width: 84%;
}

.kpi-hero-main h1 {
    margin: 0 0 12px 0;
    font-size: clamp(24px, 3.2vw, 44px);
    line-height: 1.12;
    font-weight: 800;
}

.hero-line-1 { display: block; color: #FFFFFF; }
.hero-line-2 { display: block; color: var(--slide-accent); }

.kpi-hero-main p {
    margin: 0;
    font-size: clamp(13px, 1.15vw, 17px);
    line-height: 1.55;
    color: #CBD5E1;
}

.kpi-hero-cards {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 12px;
    padding-top: 14px;
    border-top: 1px solid rgba(255, 255, 255, 0.14);
}

.kpi-glass-card {
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 12px;
    padding: 12px 14px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.kpi-glass-card .lbl { font-size: 11px; font-weight: 700; color: #94A3B8; }
.kpi-glass-card .val { font-size: clamp(22px, 2.2vw, 32px); font-weight: 800; color: #FFFFFF; line-height: 1.15; }
.kpi-glass-card .sub { font-size: 11px; font-weight: 700; }

.c-green { color: #10B981; }
.c-amber { color: var(--slide-accent); }
.c-blue { color: #60A5FA; }
.c-red { color: #F87171; }
.c-muted { color: #CBD5E1; }
.c-primary { color: var(--slide-primary); }

.kpi-slide-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 14px;
    flex-wrap: wrap;
    margin-bottom: 12px;
}

.kpi-eyebrow {
    display: block;
    font-size: 11px;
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
    margin: 2px 0 0 0;
    font-size: clamp(18px, 1.8vw, 25px);
    font-weight: 800;
    color: #0F172A;
}

.kpi-head-meta { font-size: 12px; font-weight: 600; color: #64748B; }

.kpi-stat-strip {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 12px;
}

.kpi-stat-card {
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 12px;
    padding: 12px 14px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.kpi-stat-card .lbl { font-size: 11px; font-weight: 700; color: #64748B; }
.kpi-stat-card .val { font-size: clamp(20px, 2vw, 28px); font-weight: 800; line-height: 1.15; }
.kpi-stat-card .sub { font-size: 11px; color: #64748B; }

.kpi-card-box {
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 12px;
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    min-height: 0;
}

.kpi-chart-box-tall { flex: 1; }
.kpi-card-title { font-size: 14px; font-weight: 800; color: #0F172A; margin-bottom: 4px; }
.kpi-card-sub { font-size: 11.5px; color: #64748B; margin-bottom: 8px; }
.kpi-canvas-wrap { position: relative; flex: 1; min-height: 180px; width: 100%; }

.kpi-tab-group { display: flex; gap: 6px; flex-wrap: wrap; }
.kpi-tab {
    background: #FFFFFF;
    color: #334155;
    border: 1px solid #CBD5E1;
    border-radius: 999px;
    padding: 5px 12px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}
.kpi-tab.active {
    background: var(--slide-primary);
    color: #FFFFFF;
    border-color: var(--slide-primary);
}

.kpi-filter-strip {
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 10px;
    padding: 8px 12px;
    margin-bottom: 12px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.kpi-pill-filter {
    background: #F1F5F9;
    color: #334155;
    border: 1px solid #CBD5E1;
    border-radius: 999px;
    padding: 4px 10px;
    font-size: 11.5px;
    font-weight: 700;
    cursor: pointer;
}
.kpi-pill-filter.active {
    background: color-mix(in srgb, var(--slide-primary) 16%, #fff);
    color: var(--slide-primary);
    border-color: var(--slide-primary);
}
.kpi-pill-filter.pill-green.active { background: #DCFCE7; color: #15803D; border-color: #16A34A; }
.kpi-pill-filter.pill-red.active { background: #FEE2E2; color: #B91C1C; border-color: #DC2626; }

.kpi-two-col {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
    flex: 1;
    min-height: 0;
}

.kpi-split-40-60 {
    display: grid;
    grid-template-columns: 42% 1fr;
    gap: 14px;
    flex: 1;
    min-height: 0;
}

.kpi-badge-soft {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
}
.badge-blue { background: #DBEAFE; color: #1D4ED8; }
.badge-green { background: #DCFCE7; color: #15803D; }

.kpi-select {
    background: #FFFFFF;
    color: #0F172A;
    border: 1px solid #CBD5E1;
    border-radius: 8px;
    padding: 6px 10px;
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

.kpi-legend-red {
    background: #DC2626;
    color: #FFFFFF;
    font-size: 11.5px;
    font-weight: 800;
    padding: 5px 10px;
    border-radius: 8px;
}

.kpi-table-scroll {
    overflow: auto;
    flex: 1;
}

.kpi-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
}

.kpi-table th {
    position: sticky;
    top: 0;
    background: #0F172A;
    color: #FFFFFF;
    font-weight: 700;
    text-align: left;
    padding: 8px 10px;
    z-index: 2;
}

.kpi-table td {
    padding: 7px 10px;
    border-bottom: 1px solid #E2E8F0;
}

.kpi-matrix-table th:nth-child(n+3),
.kpi-matrix-table td:nth-child(n+3) {
    text-align: center;
}

.cell-ok { color: #059669; font-weight: 800; }
.cell-miss { background: #DC2626 !important; color: #FFFFFF !important; font-weight: 800; }
.cell-total { color: var(--slide-primary); font-weight: 800; }
.kpi-status-ok { background: #DCFCE7; color: #15803D; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 800; }
.kpi-status-miss { background: #DC2626; color: #FFFFFF; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 800; }

.kpi-closing-title { color: #FFFFFF !important; }
.kpi-closing-label { font-size: 12px; color: #CBD5E1; font-weight: 600; }

.kpi-closing-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 12px;
}

.kpi-closing-pill {
    padding: 5px 12px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
}
.pill-ok { background: rgba(16, 185, 129, 0.22); border: 1px solid rgba(16, 185, 129, 0.5); color: #6EE7B7; }
.pill-warn { background: rgba(220, 38, 38, 0.24); border: 1px solid rgba(248, 113, 113, 0.5); color: #FECACA; }

.kpi-closing-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    flex: 1;
}

.kpi-action-card {
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 12px;
    padding: 14px 16px;
}

.kpi-action-card h3 {
    margin: 0 0 6px 0;
    font-size: 14.5px;
    font-weight: 800;
    color: var(--slide-accent);
}

.kpi-action-card p {
    margin: 0;
    font-size: 12.5px;
    line-height: 1.5;
    color: #CBD5E1;
}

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

@media (max-width: 960px) {
    .kpi-stage { aspect-ratio: auto; min-height: 540px; max-height: none; }
    .kpi-hero-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .kpi-stat-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .kpi-two-col, .kpi-split-40-60, .kpi-closing-grid { grid-template-columns: 1fr; }
}
</style>
<?php endif; ?>
