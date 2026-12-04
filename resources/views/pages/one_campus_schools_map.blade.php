<?php
$campuses = $campuses ?? [];
$selectedOneCampusId = $selectedOneCampusId ?? null;
$selectedRecCampusId = (int) ($selectedRecCampusId ?? ($selectedOneCampusId ?: (($campuses[0]['id'] ?? 0))));
$isCampusScopedUser = ! empty($isCampusScopedUser);
$selectedOneCampusName = $selectedOneCampusName ?? '';
$campusRecEndpoint = site_url('one-campus/schools/map/campus-recommendations');
$conflictsEndpoint = site_url('one-campus/schools/map/conflicts');
$defaultPmbPeriod = $defaultPmbPeriod ?? 'Agustus 2026 - September 2027';
$selectedPmbPeriod = $selectedPmbPeriod ?? $defaultPmbPeriod;
$availablePmbPeriods = $availablePmbPeriods ?? [$defaultPmbPeriod => $defaultPmbPeriod];
$pmbPeriodCounts = $pmbPeriodCounts ?? [];
$mapSchools = $mapSchools ?? [];
$mapCampuses = $mapCampuses ?? [];
$cityCoverage = $cityCoverage ?? [];
$mapSummary = $mapSummary ?? [
    'total_schools' => count($mapSchools),
    'bjs_active' => 0,
    'city_count' => count($cityCoverage),
    'pmb_total' => 0,
    'conflict_count' => 0,
];

$backQuery = ($selectedOneCampusId ? ('?campus_id=' . urlencode((string) $selectedOneCampusId) . '&') : '?')
    . 'pmb_period=' . urlencode($selectedPmbPeriod);
$mapBaseUrl = site_url('one-campus/schools/map');
$schoolsUrl = site_url('one-campus/schools') . $backQuery;
$recommendationsUrl = site_url('one-campus/schools/map/recommendations');
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" crossorigin="">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" crossorigin="">

<div class="toolbar">
    <div>
        <span class="eyebrow">KPI Markom &bull; One Campus Sixty School</span>
        <h2>Peta Pemetaan Sekolah Mitra &amp; Peluang Wilayah</h2>
    </div>
    <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
        <a href="<?= $schoolsUrl ?>" class="ghost-button compact-button">
            &larr; Kembali ke Tabel Sixty School
        </a>
    </div>
</div>

<!-- Filter Kampus & Klaster PMB -->
<section class="panel" style="margin-bottom: 16px;">
    <form class="report-filter-bar" action="<?= $mapBaseUrl ?>" method="get" data-campus-combobox style="margin-bottom: 12px;">
        <label class="combo-field">
            Filter kampus
            <input
                class="control"
                type="text"
                list="school-map-campus-options"
                value="<?= esc($selectedOneCampusName) ?>"
                placeholder="Cari ID atau nama kampus"
                autocomplete="off"
            >
            <input type="hidden" name="campus_id" value="<?= esc((string) ($selectedOneCampusId ?? '')) ?>">
            <datalist id="school-map-campus-options">
                <?php foreach ($campuses as $campus): ?>
                    <option value="ID <?= esc((string) $campus['id']) ?> - <?= esc($campus['name']) ?>" data-id="<?= esc((string) $campus['id']) ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </label>
        <input type="hidden" name="pmb_period" value="<?= esc($selectedPmbPeriod, 'attr') ?>">
        <div class="report-filter-actions">
            <button class="primary-button compact-button" type="submit">Terapkan Kampus</button>
            <a class="ghost-button compact-button" href="<?= $mapBaseUrl . '?pmb_period=' . urlencode($selectedPmbPeriod) ?>">Semua Kampus</a>
        </div>
    </form>

    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding-top: 10px; border-top: 1px solid var(--line, #e2e8f0);">
        <span style="font-size: 0.84rem; font-weight: 700; color: var(--text-main, #1e293b); margin-right: 4px;">
            Klaster Tahun PMB:
        </span>
        <?php foreach ($availablePmbPeriods as $pKey => $pLabel): ?>
            <?php $isActive = ($selectedPmbPeriod === $pKey); ?>
            <a href="<?= $mapBaseUrl . '?pmb_period=' . urlencode($pKey) . ($selectedOneCampusId ? '&campus_id=' . urlencode((string) $selectedOneCampusId) : '') ?>"
               class="<?= $isActive ? 'primary-button compact-button' : 'ghost-button compact-button' ?>"
               style="<?= $isActive ? 'background: #0d9488; border-color: #0d9488; color: #ffffff; font-weight: 700;' : '' ?>">
                <?= esc($pLabel) ?>
                <span style="display: inline-block; padding: 1px 7px; margin-left: 6px; border-radius: 999px; font-size: 0.74rem; background: <?= $isActive ? 'rgba(255,255,255,0.28)' : 'var(--border-color, #cbd5e1)' ?>; color: <?= $isActive ? '#ffffff' : 'inherit' ?>;">
                    <?= esc((string) ($pmbPeriodCounts[$pKey] ?? 0)) ?>
                </span>
            </a>
        <?php endforeach; ?>
        <?php $isAll = ($selectedPmbPeriod === 'all'); ?>
        <a href="<?= $mapBaseUrl . '?pmb_period=all' . ($selectedOneCampusId ? '&campus_id=' . urlencode((string) $selectedOneCampusId) : '') ?>"
           class="<?= $isAll ? 'primary-button compact-button' : 'ghost-button compact-button' ?>"
           style="<?= $isAll ? 'background: #0d9488; border-color: #0d9488; color: #ffffff; font-weight: 700;' : '' ?>">
            Semua Periode PMB
            <span style="display: inline-block; padding: 1px 7px; margin-left: 6px; border-radius: 999px; font-size: 0.74rem; background: <?= $isAll ? 'rgba(255,255,255,0.28)' : 'var(--border-color, #cbd5e1)' ?>; color: <?= $isAll ? '#ffffff' : 'inherit' ?>;">
                <?= esc((string) ($pmbPeriodCounts['all'] ?? 0)) ?>
            </span>
        </a>
    </div>
</section>

<!-- Ringkasan Peta -->
<div class="metric-grid" style="margin-bottom: 16px;">
    <div class="metric-card tone-blue" style="min-height: 102px; padding: 14px 16px;">
        <span>Sekolah di Peta</span>
        <strong><?= esc(number_format((int) $mapSummary['total_schools'])) ?></strong>
        <small style="text-transform: none; font-weight: 500;" id="mapVisibleCounter">Menampilkan <?= esc((string) count($mapSchools)) ?> sekolah</small>
    </div>
    <div class="metric-card tone-green" style="min-height: 102px; padding: 14px 16px;">
        <span>MoU Aktif Terverifikasi</span>
        <strong><?= esc(number_format((int) $mapSummary['bjs_active'])) ?></strong>
        <small style="text-transform: none; font-weight: 500;">Status BJS Aktif</small>
    </div>
    <div class="metric-card tone-violet" style="min-height: 102px; padding: 14px 16px;">
        <span>Kota / Kab Terjangkau</span>
        <strong><?= esc(number_format((int) $mapSummary['city_count'])) ?></strong>
        <small style="text-transform: none; font-weight: 500;">Wilayah memiliki sekolah mitra</small>
    </div>
    <div class="metric-card tone-amber" style="min-height: 102px; padding: 14px 16px;">
        <span>Total Perolehan PMB</span>
        <strong><?= esc(number_format((int) $mapSummary['pmb_total'])) ?></strong>
        <small style="text-transform: none; font-weight: 500;">Mahasiswa baru dari mitra</small>
    </div>
    <?php $conflictCount = (int) ($mapSummary['conflict_count'] ?? 0); ?>
    <div class="metric-card <?= $conflictCount > 0 ? 'tone-red' : 'tone-green' ?>"
         style="min-height: 102px; padding: 14px 16px; cursor: pointer;"
         title="Klik untuk membuka tab Data Bentrok di tabel Rekomendasi Sekolah"
         onclick="if (typeof switchCampusRecTier === 'function') { switchCampusRecTier('conflicts', true); }">
        <span>Data Bentrok (Sesama Institusi)</span>
        <strong id="metricConflictCount"><?= esc(number_format($conflictCount)) ?></strong>
        <small style="text-transform: none; font-weight: 500;">Klik lihat klaim ganda &amp; radius</small>
    </div>
</div>

<!-- Peta Interaktif -->
<section class="panel" style="margin-bottom: 18px;">
    <div class="ocss-map-controls">
        <div class="ocss-map-pills" role="group" aria-label="Filter status sekolah">
            <button type="button" class="primary-button compact-button ocss-map-status-btn is-selected" data-status="all">Semua</button>
            <button type="button" class="ghost-button compact-button ocss-map-status-btn" data-status="aktif"><span class="ocss-dot ocss-dot-green"></span> BJS Aktif</button>
            <button type="button" class="ghost-button compact-button ocss-map-status-btn" data-status="uploaded"><span class="ocss-dot ocss-dot-blue"></span> MoU Terupload</button>
            <button type="button" class="ghost-button compact-button ocss-map-status-btn" data-status="revision"><span class="ocss-dot ocss-dot-red"></span> Perlu Revisi</button>
            <button type="button" class="ghost-button compact-button ocss-map-status-btn" data-status="no_mou"><span class="ocss-dot ocss-dot-gray"></span> Belum MoU</button>
            <button type="button" class="ghost-button compact-button ocss-map-status-btn" data-status="conflict"><span class="ocss-dot ocss-dot-conflict"></span> Bentrok</button>
        </div>

        <div class="ocss-map-right-controls">
            <select id="mapTypeFilter" class="control" style="width: 120px; padding: 6px 10px; font-size: 0.82rem;">
                <option value="all">Semua Jenis</option>
                <option value="SMA">SMA</option>
                <option value="SMK">SMK</option>
                <option value="MA">MA</option>
            </select>
            <input type="search" id="mapSearchInput" class="control" placeholder="Cari sekolah, NPSN, kota, kampus..." style="width: 220px; padding: 6px 10px; font-size: 0.82rem;">
            <label class="ocss-map-toggle">
                <input type="checkbox" id="toggleCampusPins" checked>
                <span>Pin Kampus</span>
            </label>
            <label class="ocss-map-toggle">
                <input type="checkbox" id="toggleCampusRadius">
                <span>Radius</span>
            </label>
            <select id="mapRadiusKm" class="control" style="width: auto; padding: 5px 8px; font-size: 0.8rem;" title="Atur radius jarak kampus (km)">
                <option value="5">5 km</option>
                <option value="10" selected>10 km</option>
                <option value="15">15 km</option>
                <option value="20">20 km</option>
            </select>
            <label class="ocss-map-toggle">
                <input type="checkbox" id="toggleMapCluster" checked>
                <span>Cluster</span>
            </label>
            <button type="button" class="ghost-button compact-button" id="btnResetMapView" title="Reset tampilan peta ke seluruh wilayah">
                Reset Peta
            </button>
        </div>
    </div>

    <div id="campusPinEditBanner" class="ocss-pin-edit-banner" style="display: none;">
        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px;">
            <div>
                <strong id="campusPinEditTitle" style="font-size: 0.92rem; color: #6d28d9;">Atur Pin Kampus</strong>
                <div class="ocss-muted-inline">Geser pin di peta, klik langsung titik gedung di peta, atau tempel koordinat / link Google Maps.</div>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                <button type="button" id="btnSaveCampusPin" class="primary-button compact-button" style="background: #7c3aed; border-color: #7c3aed; color: #fff;">&#128190; Simpan Pin</button>
                <button type="button" id="btnResetCampusPin" class="ghost-button compact-button">&#8634; Reset Default</button>
                <button type="button" id="btnCancelCampusPin" class="ghost-button compact-button">Batal</button>
            </div>
        </div>
        <div style="display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px;">
            <label style="font-size: 0.76rem; font-weight: 700; display: flex; flex-direction: column; gap: 3px;">
                Latitude
                <input type="number" step="any" id="campusPinEditLat" class="control" style="width: 145px; padding: 5px 8px; font-size: 0.8rem;">
            </label>
            <label style="font-size: 0.76rem; font-weight: 700; display: flex; flex-direction: column; gap: 3px;">
                Longitude
                <input type="number" step="any" id="campusPinEditLng" class="control" style="width: 145px; padding: 5px 8px; font-size: 0.8rem;">
            </label>
            <label style="font-size: 0.76rem; font-weight: 700; display: flex; flex-direction: column; gap: 3px; flex: 1 1 260px;">
                Tempel Link Google Maps / Koordinat
                <input type="text" id="campusPinEditPaste" class="control" placeholder="Tempel link Google Maps atau &quot;-6.3733, 106.8322&quot;" style="padding: 5px 8px; font-size: 0.8rem;">
            </label>
        </div>
        <div id="campusPinEditStatus" class="ocss-muted-inline" style="margin-top: 6px; font-weight: 600;"></div>
    </div>

    <div id="campusPinSavedToast" style="display: none; margin-bottom: 10px; padding: 8px 12px; border-radius: 8px; background: rgba(22, 163, 74, 0.12); border: 1px solid rgba(22, 163, 74, 0.35); color: #15803d; font-size: 0.82rem; font-weight: 700;"></div>

    <div id="schoolPartnerMap" class="ocss-map-canvas"></div>

    <div class="ocss-map-legend">
        <span><span class="ocss-dot ocss-dot-green"></span> BJS Aktif Terverifikasi</span>
        <span><span class="ocss-dot ocss-dot-blue"></span> MoU Terupload / Direvisi</span>
        <span><span class="ocss-dot ocss-dot-red"></span> Perlu Revisi</span>
        <span><span class="ocss-dot ocss-dot-gray"></span> Belum Upload MoU</span>
        <span><span class="ocss-dot ocss-dot-conflict"></span> Bentrok Sesama Institusi</span>
        <span><span class="ocss-dot ocss-dot-campus"></span> Lokasi Kampus (<?= esc((string) count($mapCampuses)) ?>)</span>
        <span class="ocss-muted-inline" style="margin-left: auto;">
            Tip: Sekolah tanpa titik presisi dikelompokkan di area kota/kecamatan &mdash; klik pin lalu pilih <strong>Akuratkan Titik</strong> untuk mengunci koordinat GPS aslinya.
        </span>
    </div>
</section>

<!-- Rekomendasi Target Sekolah & Deteksi Jarak & Bentrok per Kampus -->
<section class="panel" id="section-campus-recommendations" style="margin-bottom: 18px; border-top: 3px solid #7c3aed;">
    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px;">
        <div>
            <span class="eyebrow" style="color: #7c3aed;">Berbasis Jarak GPS Kampus &bull; Deteksi Bentrok Khusus Sesama Institusi (UBSI &harr; UBSI, UNM &harr; UNM)</span>
            <h3 style="margin: 2px 0 0 0;">Rekomendasi Target Sekolah &amp; Deteksi Jarak per Kampus</h3>
        </div>
        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
            <label style="font-size: 0.82rem; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
                Kampus:
                <select id="campusRecSelect" class="control" style="min-width: 240px; padding: 6px 10px; font-size: 0.84rem;" <?= $isCampusScopedUser ? 'disabled' : '' ?>>
                    <?php foreach ($campuses as $cOpt): ?>
                        <option value="<?= esc((string) $cOpt['id'], 'attr') ?>" <?= ((int) $cOpt['id'] === $selectedRecCampusId) ? 'selected' : '' ?>>
                            <?= esc($cOpt['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
    </div>

    <div id="campusRecInfoBar" class="ocss-campus-info-bar">
        <div style="min-width: 0; flex: 1 1 320px;">
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 4px;">
                <strong id="campusRecName" style="font-size: 0.96rem;">Memuat data kampus...</strong>
                <span id="campusRecTargetBadge" class="status status-aktif" style="font-size: 0.74rem;">0 / 60 Sekolah</span>
                <span id="campusRecHistBadge" class="ocss-chip" style="display: none; background: rgba(217,119,6,0.14); color: #b45309; font-weight: 700;"></span>
                <button type="button" id="campusRecFocusMapBtn" class="ghost-button compact-button" style="display: none; font-size: 0.72rem;">&#128205; Fokus Peta</button>
                <button type="button" id="campusRecEditPinBtn" class="ghost-button compact-button" style="display: none; font-size: 0.72rem; border-color: #7c3aed; color: #6d28d9;">&#128205; Atur Pin Kampus</button>
                <a id="campusRecMapsLink" href="#" target="_blank" rel="noopener noreferrer" class="ghost-button compact-button" style="display: none; font-size: 0.72rem;">&#8599; Google Maps Kampus</a>
            </div>
            <div id="campusRecAddress" class="ocss-muted-inline" style="margin-bottom: 4px;"></div>
            <div id="campusRecZones" class="ocss-muted-inline"></div>
            <div id="campusRecNearbyBar" style="margin-top: 6px; display: flex; flex-wrap: wrap; align-items: center; gap: 6px;"></div>
        </div>
    </div>

    <div class="ocss-map-controls" style="margin-top: 12px;">
        <div class="ocss-map-pills" role="group" aria-label="Kategori rekomendasi kampus">
            <button type="button" class="primary-button compact-button ocss-campus-tier-btn" data-tier="ring1">
                &#128205; Ring 1 Terdekat &le; <span id="ring1RadiusLabel">10</span> km (<span id="countTierRing1">0</span>)
            </button>
            <button type="button" class="ghost-button compact-button ocss-campus-tier-btn" data-tier="renewal">
                &#128293; Renewal Periode Lalu (<span id="countTierRenewal">0</span>)
            </button>
            <button type="button" class="ghost-button compact-button ocss-campus-tier-btn" data-tier="ring2">
                &#128506; Ring 2 Wilayah Sekitar (<span id="countTierRing2">0</span>)
            </button>
            <button type="button" class="ghost-button compact-button ocss-campus-tier-btn" data-tier="conflicts">
                &#9888; Data Bentrok (<span id="countTierConflicts">0</span>)
            </button>
        </div>

        <div class="ocss-map-right-controls">
            <select id="campusRecRadiusKm" class="control" style="width: auto; padding: 6px 10px; font-size: 0.82rem;" title="Atur radius jarak deteksi kampus">
                <option value="5">Radius 5 km</option>
                <option value="10" selected>Radius 10 km</option>
                <option value="15">Radius 15 km</option>
                <option value="20">Radius 20 km</option>
            </select>
            <select id="campusRecType" class="control" style="width: 120px; padding: 6px 10px; font-size: 0.82rem;">
                <option value="">Semua Jenis</option>
                <option value="SMA">SMA</option>
                <option value="SMK">SMK</option>
                <option value="MA">MA</option>
            </select>
            <select id="campusRecSort" class="control" style="width: auto; padding: 6px 10px; font-size: 0.82rem;" title="Urutan daftar rekomendasi sekolah">
                <option value="distance" selected>Urut: Jarak Terdekat</option>
                <option value="hist_pmb">Urut: PMB 2026 Tertinggi</option>
            </select>
            <input type="search" id="campusRecSearch" class="control" placeholder="Cari sekolah, NPSN, kecamatan..." style="width: 220px; padding: 6px 10px; font-size: 0.82rem;">
        </div>
    </div>

    <div class="table-control-bar" style="margin-bottom: 10px;">
        <span id="campusRecPageSummary" class="table-page-summary">Memuat data rekomendasi...</span>
        <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.8rem; font-weight: 600;">
            Tampil:
            <select id="campusRecPerPage" class="control" style="width: auto; padding: 4px 8px; font-size: 0.8rem;">
                <option value="10">10 / hal</option>
                <option value="15" selected>15 / hal</option>
                <option value="25">25 / hal</option>
                <option value="50">50 / hal</option>
            </select>
        </label>
    </div>

    <div class="table-wrap">
        <table class="data-table ocss-table">
            <thead id="campusRecTableHead">
                <tr>
                    <th style="width: 48px;">No</th>
                    <th style="width: 110px;">NPSN</th>
                    <th style="min-width: 240px;">Nama Sekolah &amp; Alamat</th>
                    <th style="width: 130px;">Jenis &amp; Status</th>
                    <th style="min-width: 170px;">Kecamatan &amp; Kota</th>
                    <th style="min-width: 185px;">Jarak &amp; Zona Kampus</th>
                    <th style="width: 205px;">Aksi</th>
                </tr>
            </thead>
            <tbody id="campusRecTableBody">
                <tr>
                    <td colspan="7"><span class="ocss-muted-inline">Memuat rekomendasi sekolah...</span></td>
                </tr>
            </tbody>
        </table>
    </div>
    <nav id="campusRecPagination" class="pagination-bar table-pagination-bar" aria-label="Navigasi rekomendasi sekolah kampus"></nav>
</section>

<input type="hidden" id="mapCsrfToken" value="<?= esc(csrf_hash(), 'attr') ?>">

<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js" crossorigin=""></script>
<script>
const OCSS_MAP_SCHOOLS = <?= json_encode($mapSchools, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const OCSS_MAP_CAMPUSES = <?= json_encode($mapCampuses, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const OCSS_SELECTED_PMB_PERIOD = <?= json_encode($selectedPmbPeriod, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const OCSS_CAMPUS_REC_ENDPOINT = <?= json_encode($campusRecEndpoint, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const OCSS_SCHOOLS_LIST_BASE = <?= json_encode(site_url('one-campus/schools'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function escMapHtml(str) {
    return String(str == null ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

let schoolMap = null;
let schoolLayerGroup = null;
let campusLayerGroup = null;
let radiusLayerGroup = null;
let conflictOverlayLayerGroup = null;
let campusPinEditLayerGroup = null;
let activeStatusFilter = 'all';
const markerBySchoolId = new Map();
let editingCampusPin = null;
let editingCampusMarker = null;
let editingCampusCircle = null;
let campusPinToastTimer = null;

function classifySchoolStatus(s) {
    if (s.bjs_status === 'Aktif') return 'aktif';
    if (s.bjs_status === 'Perlu Revisi') return 'revision';
    if (s.has_mou || s.bjs_status === 'Sudah Direvisi') return 'uploaded';
    return 'no_mou';
}

function colorForCategory(cat) {
    switch (cat) {
        case 'aktif': return { fill: '#16a34a', stroke: '#14532d', label: '✓ BJS Aktif' };
        case 'revision': return { fill: '#dc2626', stroke: '#7f1d1d', label: '⚠ Perlu Revisi' };
        case 'uploaded': return { fill: '#0284c7', stroke: '#0c4a6e', label: '📄 MoU Terupload' };
        default: return { fill: '#64748b', stroke: '#334155', label: 'Belum MoU' };
    }
}

function buildSchoolPopupNode(s, colorMeta) {
    const wrap = document.createElement('div');
    wrap.style.minWidth = '235px';
    wrap.style.maxWidth = '290px';
    wrap.style.fontSize = '12.5px';
    wrap.style.lineHeight = '1.45';

    const title = document.createElement('div');
    title.style.fontWeight = '800';
    title.style.fontSize = '13.5px';
    title.style.marginBottom = '3px';
    title.textContent = s.school_name || '-';
    wrap.appendChild(title);

    const badge = document.createElement('div');
    badge.style.display = 'inline-block';
    badge.style.padding = '1px 7px';
    badge.style.borderRadius = '999px';
    badge.style.fontSize = '11px';
    badge.style.fontWeight = '700';
    badge.style.color = '#fff';
    badge.style.background = colorMeta.fill;
    badge.style.marginBottom = '6px';
    badge.textContent = colorMeta.label;
    wrap.appendChild(badge);

    const addLine = (label, val) => {
        if (!val) return;
        const row = document.createElement('div');
        const b = document.createElement('strong');
        b.textContent = label + ': ';
        row.appendChild(b);
        row.appendChild(document.createTextNode(val));
        wrap.appendChild(row);
    };

    addLine('NPSN', s.npsn || '-');
    addLine('Jenis', (s.school_type || 'SMA') + ' (' + (s.school_status || 'Negeri') + ')');
    addLine('Kampus', s.campus_name || '-');
    addLine('Wilayah', [s.district ? ('Kec. ' + s.district) : '', s.city].filter(Boolean).join(', '));
    addLine('PMB', (s.pmb_count || 0) + ' Mahasiswa');

    if ((s.hist_pmb_2026_inst || 0) > 0) {
        const histLine = document.createElement('div');
        histLine.style.fontSize = '11px';
        histLine.style.color = '#b45309';
        histLine.style.fontWeight = '600';
        histLine.textContent = 'Ref. PMB 2026 (Terpisah): ' + (s.hist_pmb_2026_campus || 0) + ' Mhs kampus ini'
            + ((s.hist_pmb_2026_inst > (s.hist_pmb_2026_campus || 0)) ? (' / ' + s.hist_pmb_2026_inst + ' Mhs ' + (s.institution_label || 'Institusi')) : '');
        wrap.appendChild(histLine);
    }

    if (s.is_conflict) {
        const conflictBox = document.createElement('div');
        conflictBox.style.marginTop = '6px';
        conflictBox.style.padding = '5px 7px';
        conflictBox.style.borderRadius = '6px';
        conflictBox.style.background = 'rgba(220,38,38,0.1)';
        conflictBox.style.border = '1px solid rgba(220,38,38,0.35)';
        conflictBox.style.color = '#991b1b';
        conflictBox.style.fontSize = '11px';
        conflictBox.style.fontWeight = '700';
        const otherList = Array.isArray(s.conflict_campuses) && s.conflict_campuses.length > 0
            ? s.conflict_campuses.join(', ')
            : 'kampus lain';
        conflictBox.textContent = '⚠ Bentrok sesama ' + (s.institution_label || 'Institusi') + ' dengan: ' + otherList;
        wrap.appendChild(conflictBox);
    }

    const precNote = document.createElement('div');
    precNote.style.marginTop = '5px';
    precNote.style.fontSize = '11px';
    precNote.style.color = s.precision === 'exact' ? '#059669' : '#64748b';
    precNote.textContent = s.precision === 'exact'
        ? '✓ Titik lokasi GPS tersimpan'
        : '• Posisi perkiraan wilayah (' + (s.city || 'kota') + ')';
    wrap.appendChild(precNote);

    const actions = document.createElement('div');
    actions.style.display = 'flex';
    actions.style.flexWrap = 'wrap';
    actions.style.gap = '6px';
    actions.style.marginTop = '8px';

    const editA = document.createElement('a');
    editA.href = s.edit_url || '#';
    editA.className = 'ghost-button compact-button';
    editA.style.fontSize = '11px';
    editA.style.padding = '3px 8px';
    editA.textContent = '✎ Kelola';
    actions.appendChild(editA);

    const gmapsA = document.createElement('a');
    gmapsA.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(s.precision === 'exact' ? (s.lat + ',' + s.lng) : ((s.school_name || '') + ' ' + (s.city || '')));
    gmapsA.target = '_blank';
    gmapsA.rel = 'noopener noreferrer';
    gmapsA.className = 'ghost-button compact-button';
    gmapsA.style.fontSize = '11px';
    gmapsA.style.padding = '3px 8px';
    gmapsA.textContent = '↗ Google Maps';
    actions.appendChild(gmapsA);

    const geoBtn = document.createElement('button');
    geoBtn.type = 'button';
    geoBtn.className = 'primary-button compact-button';
    geoBtn.style.fontSize = '11px';
    geoBtn.style.padding = '3px 8px';
    geoBtn.style.background = '#0d9488';
    geoBtn.style.borderColor = '#0d9488';
    geoBtn.textContent = '🎯 Akuratkan Titik';
    geoBtn.onclick = () => geocodeSchoolPoint(s, geoBtn);
    actions.appendChild(geoBtn);

    wrap.appendChild(actions);
    return wrap;
}

async function geocodeSchoolPoint(s, btn) {
    if (!s || !s.geocode_url || !btn) return;
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Mencari GPS...';
    try {
        const csrf = document.getElementById('mapCsrfToken')?.value || '';
        const body = new URLSearchParams();
        body.set('mode', 'geocode');
        if (csrf) body.set('_token', csrf);
        const res = await fetch(s.geocode_url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            },
            body: body.toString(),
        });
        const data = await res.json();
        if (data.status === 'success' && typeof data.latitude === 'number' && typeof data.longitude === 'number') {
            s.lat = data.latitude;
            s.lng = data.longitude;
            s.precision = 'exact';
            renderSchoolMarkers(false);
            const marker = markerBySchoolId.get(s.id);
            if (marker && schoolMap) {
                schoolMap.setView([s.lat, s.lng], 15);
                marker.openPopup();
            }
        } else {
            btn.textContent = 'Tidak ketemu';
            window.setTimeout(() => { btn.textContent = orig; btn.disabled = false; }, 1800);
        }
    } catch (err) {
        console.error(err);
        btn.textContent = 'Gagal';
        window.setTimeout(() => { btn.textContent = orig; btn.disabled = false; }, 1800);
    }
}

function getFilteredMapSchools() {
    const typeVal = document.getElementById('mapTypeFilter')?.value || 'all';
    const q = (document.getElementById('mapSearchInput')?.value || '').trim().toLowerCase();

    return OCSS_MAP_SCHOOLS.filter((s) => {
        if (activeStatusFilter === 'conflict') {
            if (!s.is_conflict) return false;
        } else if (activeStatusFilter !== 'all' && classifySchoolStatus(s) !== activeStatusFilter) {
            return false;
        }
        if (typeVal !== 'all' && String(s.school_type || '').toUpperCase() !== typeVal) {
            return false;
        }
        if (q !== '') {
            const hay = [s.school_name, s.npsn, s.city, s.district, s.campus_name, s.campus_code].join(' ').toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });
}

function getSelectedRadiusKm() {
    const val = Number(document.getElementById('mapRadiusKm')?.value || 10);
    return [5, 10, 15, 20].includes(val) ? val : 10;
}

function renderCampusLayers() {
    if (!schoolMap || !campusLayerGroup || !radiusLayerGroup) return;
    campusLayerGroup.clearLayers();
    radiusLayerGroup.clearLayers();

    const showCampuses = document.getElementById('toggleCampusPins')?.checked ?? true;
    const showRadius = document.getElementById('toggleCampusRadius')?.checked ?? false;
    const radiusMeters = getSelectedRadiusKm() * 1000;

    OCSS_MAP_CAMPUSES.forEach((c) => {
        if (showCampuses) {
            const icon = L.divIcon({
                className: 'ocss-campus-pin-wrap',
                html: '<div class="ocss-campus-pin" title="' + escMapHtml(c.name) + '">K</div>',
                iconSize: [26, 26],
                iconAnchor: [13, 13],
            });
            const m = L.marker([c.lat, c.lng], { icon });
            m.bindPopup(() => buildCampusPopupNode(c));
            campusLayerGroup.addLayer(m);
        }
        if (showRadius) {
            const circle = L.circle([c.lat, c.lng], {
                radius: radiusMeters,
                color: '#7c3aed',
                weight: 1.2,
                fillColor: '#7c3aed',
                fillOpacity: 0.06,
                dashArray: '4 4',
            });
            radiusLayerGroup.addLayer(circle);
        }
    });
}

function buildCampusPopupNode(c) {
    const wrap = document.createElement('div');
    wrap.style.minWidth = '225px';
    wrap.style.maxWidth = '285px';
    wrap.style.fontSize = '12.5px';
    wrap.style.lineHeight = '1.45';

    const title = document.createElement('div');
    title.style.fontWeight = '800';
    title.style.marginBottom = '3px';
    title.textContent = '🏫 ' + (c.name || '-');
    wrap.appendChild(title);

    const cityDiv = document.createElement('div');
    cityDiv.style.fontSize = '12px';
    cityDiv.textContent = 'Wilayah: ' + (c.city || '-');
    wrap.appendChild(cityDiv);

    if (c.address) {
        const addrDiv = document.createElement('div');
        addrDiv.style.fontSize = '11.5px';
        addrDiv.style.color = '#475569';
        addrDiv.style.marginTop = '2px';
        addrDiv.textContent = c.address;
        wrap.appendChild(addrDiv);
    }

    if (c.coverage_districts) {
        const zoneDiv = document.createElement('div');
        zoneDiv.style.fontSize = '11px';
        zoneDiv.style.color = '#0f766e';
        zoneDiv.style.marginTop = '3px';
        const b = document.createElement('strong');
        b.textContent = 'Zona Ring 1: ';
        zoneDiv.appendChild(b);
        zoneDiv.appendChild(document.createTextNode(c.coverage_districts));
        wrap.appendChild(zoneDiv);
    }

    const actions = document.createElement('div');
    actions.style.display = 'flex';
    actions.style.flexWrap = 'wrap';
    actions.style.gap = '6px';
    actions.style.marginTop = '8px';

    const gmapsA = document.createElement('a');
    gmapsA.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(c.lat + ',' + c.lng);
    gmapsA.target = '_blank';
    gmapsA.rel = 'noopener noreferrer';
    gmapsA.className = 'ghost-button compact-button';
    gmapsA.style.fontSize = '11px';
    gmapsA.style.padding = '3px 8px';
    gmapsA.textContent = '↗ Google Maps Kampus';
    actions.appendChild(gmapsA);

    if (c.can_edit_pin) {
        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'primary-button compact-button';
        editBtn.style.fontSize = '11px';
        editBtn.style.padding = '3px 8px';
        editBtn.style.background = '#7c3aed';
        editBtn.style.borderColor = '#7c3aed';
        editBtn.style.color = '#fff';
        editBtn.textContent = '📍 Atur Pin Kampus';
        editBtn.onclick = () => startCampusPinEdit(c);
        actions.appendChild(editBtn);
    }

    wrap.appendChild(actions);
    return wrap;
}

function parseLatLngFromText(raw) {
    const text = String(raw || '').trim();
    if (!text) return null;
    const patterns = [
        /@(-?\d+(?:\.\d+)?),\s*(-?\d+(?:\.\d+)?)/,
        /!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/,
        /[?&](?:q|query|ll)=(-?\d+(?:\.\d+)?),\s*(-?\d+(?:\.\d+)?)/,
        /^\s*(-?\d+(?:\.\d+)?)\s*[,;\s]\s*(-?\d+(?:\.\d+)?)\s*$/,
    ];
    for (const re of patterns) {
        const m = text.match(re);
        if (m) {
            const lat = Number(m[1]);
            const lng = Number(m[2]);
            if (Number.isFinite(lat) && Number.isFinite(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
                return { lat: Number(lat.toFixed(7)), lng: Number(lng.toFixed(7)) };
            }
        }
    }
    return null;
}

function updateEditingPinPosition(lat, lng, panMap = false) {
    if (!editingCampusPin) return;
    const nLat = Number(Number(lat).toFixed(7));
    const nLng = Number(Number(lng).toFixed(7));
    if (!Number.isFinite(nLat) || !Number.isFinite(nLng)) return;

    const latIn = document.getElementById('campusPinEditLat');
    const lngIn = document.getElementById('campusPinEditLng');
    if (latIn) latIn.value = String(nLat);
    if (lngIn) lngIn.value = String(nLng);

    if (editingCampusMarker) {
        editingCampusMarker.setLatLng([nLat, nLng]);
    }
    if (editingCampusCircle) {
        editingCampusCircle.setLatLng([nLat, nLng]);
    }
    if (panMap && schoolMap) {
        schoolMap.panTo([nLat, nLng]);
    }
}

function stopCampusPinEdit() {
    editingCampusPin = null;
    editingCampusMarker = null;
    editingCampusCircle = null;
    if (campusPinEditLayerGroup) {
        campusPinEditLayerGroup.clearLayers();
    }
    const banner = document.getElementById('campusPinEditBanner');
    if (banner) banner.style.display = 'none';
    const pasteIn = document.getElementById('campusPinEditPaste');
    if (pasteIn) pasteIn.value = '';
    const statusEl = document.getElementById('campusPinEditStatus');
    if (statusEl) statusEl.textContent = '';
    if (schoolMap) {
        schoolMap.getContainer().style.cursor = '';
    }
}

function startCampusPinEdit(campusObj) {
    if (!schoolMap || !campusPinEditLayerGroup || !campusObj) return;
    const matched = OCSS_MAP_CAMPUSES.find((x) => Number(x.id) === Number(campusObj.id));
    const target = matched ? { ...matched, ...campusObj } : { ...campusObj };
    if (!target.can_edit_pin) return;

    const lat = typeof target.lat === 'number' ? target.lat : -6.2088;
    const lng = typeof target.lng === 'number' ? target.lng : 106.8456;

    stopCampusPinEdit();
    editingCampusPin = target;

    const banner = document.getElementById('campusPinEditBanner');
    const titleEl = document.getElementById('campusPinEditTitle');
    const latIn = document.getElementById('campusPinEditLat');
    const lngIn = document.getElementById('campusPinEditLng');
    if (titleEl) titleEl.textContent = 'Atur Pin: ' + (target.name || 'Kampus');
    if (latIn) latIn.value = String(lat);
    if (lngIn) lngIn.value = String(lng);
    if (banner) banner.style.display = 'block';

    const editIcon = L.divIcon({
        className: 'ocss-campus-pin-wrap',
        html: '<div class="ocss-campus-pin ocss-campus-pin-editing" title="Geser ke titik gedung kampus">K</div>',
        iconSize: [34, 34],
        iconAnchor: [17, 17],
    });
    editingCampusMarker = L.marker([lat, lng], { icon: editIcon, draggable: true }).addTo(campusPinEditLayerGroup);
    editingCampusCircle = L.circle([lat, lng], {
        radius: getSelectedRadiusKm() * 1000,
        color: '#7c3aed',
        weight: 2,
        fillColor: '#7c3aed',
        fillOpacity: 0.1,
        dashArray: '5 4',
    }).addTo(campusPinEditLayerGroup);

    editingCampusMarker.on('drag', (e) => {
        const ll = e.target.getLatLng();
        if (editingCampusCircle) editingCampusCircle.setLatLng(ll);
        if (latIn) latIn.value = String(Number(ll.lat.toFixed(7)));
        if (lngIn) lngIn.value = String(Number(ll.lng.toFixed(7)));
    });
    editingCampusMarker.on('dragend', (e) => {
        const ll = e.target.getLatLng();
        updateEditingPinPosition(ll.lat, ll.lng, false);
    });

    schoolMap.closePopup();
    schoolMap.setView([lat, lng], 17);
    schoolMap.getContainer().style.cursor = 'crosshair';
    banner?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

async function saveCampusPinEdit(mode = 'manual') {
    if (!editingCampusPin || !editingCampusPin.update_coords_url) return;
    const statusEl = document.getElementById('campusPinEditStatus');
    const saveBtn = document.getElementById('btnSaveCampusPin');
    const resetBtn = document.getElementById('btnResetCampusPin');
    const latVal = Number(document.getElementById('campusPinEditLat')?.value);
    const lngVal = Number(document.getElementById('campusPinEditLng')?.value);

    if (mode !== 'reset_default' && (!Number.isFinite(latVal) || !Number.isFinite(lngVal))) {
        if (statusEl) {
            statusEl.style.color = '#dc2626';
            statusEl.textContent = 'Koordinat latitude/longitude belum valid.';
        }
        return;
    }

    if (saveBtn) saveBtn.disabled = true;
    if (resetBtn) resetBtn.disabled = true;
    if (statusEl) {
        statusEl.style.color = '#6d28d9';
        statusEl.textContent = 'Menyimpan koordinat kampus...';
    }

    try {
        const csrf = document.getElementById('mapCsrfToken')?.value || '';
        const body = new URLSearchParams();
        body.set('mode', mode);
        if (mode !== 'reset_default') {
            body.set('latitude', String(latVal));
            body.set('longitude', String(lngVal));
        }
        if (csrf) body.set('_token', csrf);

        const res = await fetch(editingCampusPin.update_coords_url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            },
            body: body.toString(),
        });
        const data = await res.json();
        if (!res.ok || data.status !== 'success') {
            if (statusEl) {
                statusEl.style.color = '#dc2626';
                statusEl.textContent = data.message || 'Gagal menyimpan koordinat kampus.';
            }
            return;
        }

        const updatedItem = OCSS_MAP_CAMPUSES.find((x) => Number(x.id) === Number(data.campus_id));
        if (updatedItem) {
            updatedItem.lat = Number(data.latitude);
            updatedItem.lng = Number(data.longitude);
        }

        stopCampusPinEdit();
        renderCampusLayers();
        loadCampusRecommendations(activeCampusRecPage);

        const toast = document.getElementById('campusPinSavedToast');
        if (toast) {
            toast.textContent = '✓ ' + (data.message || 'Pin kampus diperbarui.') + ' (' + data.latitude + ', ' + data.longitude + ')';
            toast.style.display = 'block';
            if (campusPinToastTimer) clearTimeout(campusPinToastTimer);
            campusPinToastTimer = setTimeout(() => { toast.style.display = 'none'; }, 4500);
        }
    } catch (err) {
        console.error(err);
        if (statusEl) {
            statusEl.style.color = '#dc2626';
            statusEl.textContent = 'Terjadi kesalahan koneksi saat menyimpan pin kampus.';
        }
    } finally {
        if (saveBtn) saveBtn.disabled = false;
        if (resetBtn) resetBtn.disabled = false;
    }
}

function focusConflictOnMap(campusesList, schoolPoint, radiusKm) {
    if (!schoolMap || !conflictOverlayLayerGroup) return;
    conflictOverlayLayerGroup.clearLayers();
    const bounds = [];
    const palette = ['#dc2626', '#7c3aed', '#d97706', '#0284c7'];
    const radiusMeters = Number(radiusKm || 10) * 1000;

    (campusesList || []).forEach((cp, idx) => {
        if (typeof cp.lat !== 'number' || typeof cp.lng !== 'number') return;
        const col = palette[idx % palette.length];
        const circle = L.circle([cp.lat, cp.lng], {
            radius: radiusMeters,
            color: col,
            weight: 2,
            fillColor: col,
            fillOpacity: 0.08,
            dashArray: '6 4',
        }).bindPopup('<strong>🏫 ' + escMapHtml(cp.name || '-') + '</strong><br>Radius analisis: ' + radiusKm + ' km');
        conflictOverlayLayerGroup.addLayer(circle);

        const pin = L.circleMarker([cp.lat, cp.lng], {
            radius: 8,
            color: '#ffffff',
            weight: 2,
            fillColor: col,
            fillOpacity: 1,
        }).bindTooltip(cp.name || '', { permanent: false, direction: 'top' });
        conflictOverlayLayerGroup.addLayer(pin);
        bounds.push([cp.lat, cp.lng]);
    });

    if (schoolPoint && typeof schoolPoint.lat === 'number' && typeof schoolPoint.lng === 'number') {
        const ring = L.circleMarker([schoolPoint.lat, schoolPoint.lng], {
            radius: 13,
            color: '#dc2626',
            weight: 3,
            fillColor: '#f59e0b',
            fillOpacity: 0.45,
        }).bindPopup('<strong>&#9888; ' + escMapHtml(schoolPoint.name || 'Sekolah Bentrok') + '</strong>' + (schoolPoint.sub ? ('<br><span style="font-size:11.5px;">' + escMapHtml(schoolPoint.sub) + '</span>') : ''));
        conflictOverlayLayerGroup.addLayer(ring);
        bounds.push([schoolPoint.lat, schoolPoint.lng]);
        ring.openPopup();
    }

    if (bounds.length > 0) {
        schoolMap.fitBounds(bounds, { padding: [55, 55], maxZoom: 13 });
        document.getElementById('schoolPartnerMap')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

function renderSchoolMarkers(fitBounds = true) {
    if (!schoolMap) return;
    if (schoolLayerGroup) {
        schoolMap.removeLayer(schoolLayerGroup);
    }
    markerBySchoolId.clear();

    const useCluster = (document.getElementById('toggleMapCluster')?.checked ?? true) && typeof L.markerClusterGroup === 'function';
    schoolLayerGroup = useCluster
        ? L.markerClusterGroup({ chunkedLoading: true, maxClusterRadius: 42 })
        : L.layerGroup();

    const filtered = getFilteredMapSchools();
    const counter = document.getElementById('mapVisibleCounter');
    if (counter) {
        counter.textContent = 'Menampilkan ' + filtered.length + ' sekolah';
    }

    const bounds = [];
    filtered.forEach((s) => {
        const cat = classifySchoolStatus(s);
        const colorMeta = colorForCategory(cat);
        const marker = L.circleMarker([s.lat, s.lng], {
            radius: s.is_conflict ? 9 : (s.precision === 'exact' ? 8 : 6.5),
            color: s.is_conflict ? '#dc2626' : colorMeta.stroke,
            weight: s.is_conflict ? 3 : (s.precision === 'exact' ? 2 : 1.5),
            fillColor: colorMeta.fill,
            fillOpacity: 0.92,
        });
        marker.bindPopup(() => buildSchoolPopupNode(s, colorMeta));
        schoolLayerGroup.addLayer(marker);
        markerBySchoolId.set(s.id, marker);
        bounds.push([s.lat, s.lng]);
    });

    schoolMap.addLayer(schoolLayerGroup);

    if (fitBounds && bounds.length > 0) {
        schoolMap.fitBounds(bounds, { padding: [36, 36], maxZoom: 13 });
    }
}

let activeCampusRecTier = 'ring1';
let activeCampusRecPage = 1;
let campusRecTimer = null;

function debouncedCampusRecLoad() {
    if (campusRecTimer) clearTimeout(campusRecTimer);
    campusRecTimer = setTimeout(() => loadCampusRecommendations(1), 280);
}

function switchCampusRecTier(tier, scrollToSection = false) {
    activeCampusRecTier = ['ring1', 'renewal', 'ring2', 'conflicts'].includes(tier) ? tier : 'ring1';
    document.querySelectorAll('.ocss-campus-tier-btn').forEach((b) => {
        const match = (b.dataset.tier || '') === activeCampusRecTier;
        b.classList.toggle('primary-button', match);
        b.classList.toggle('ghost-button', !match);
    });
    loadCampusRecommendations(1);
    if (scrollToSection) {
        document.getElementById('section-campus-recommendations')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function renderCampusRecTableHeader(tier) {
    const thead = document.getElementById('campusRecTableHead');
    if (!thead) return;
    thead.replaceChildren();
    const tr = document.createElement('tr');
    const cols = tier === 'conflicts'
        ? [
            ['No', 'width:48px;'],
            ['Sekolah & Wilayah', 'min-width:210px;'],
            ['Jenis Bentrok', 'width:155px;'],
            ['Perbandingan Kampus & Jarak', 'min-width:270px;'],
            ['Rekomendasi / Keterangan', 'min-width:200px;'],
            ['Aksi', 'width:185px;'],
        ]
        : [
            ['No', 'width:48px;'],
            ['NPSN', 'width:105px;'],
            ['Nama Sekolah & Alamat', 'min-width:230px;'],
            ['Jenis & Status', 'width:125px;'],
            ['Kecamatan & Kota', 'min-width:165px;'],
            ['Jarak & Zona Kampus', 'min-width:190px;'],
            ['Aksi', 'width:215px;'],
        ];
    cols.forEach(([label, styleText]) => {
        const th = document.createElement('th');
        th.setAttribute('style', styleText);
        th.textContent = label;
        tr.appendChild(th);
    });
    thead.appendChild(tr);
}

async function geocodeRecConflictRow(geocodeUrl, btn) {
    if (!geocodeUrl || !btn) return;
    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Mencari GPS...';
    try {
        const csrf = document.getElementById('mapCsrfToken')?.value || '';
        const body = new URLSearchParams();
        body.set('mode', 'geocode');
        if (csrf) body.set('_token', csrf);
        const res = await fetch(geocodeUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            },
            body: body.toString(),
        });
        const data = await res.json();
        if (data.status === 'success' && typeof data.latitude === 'number') {
            loadCampusRecommendations(activeCampusRecPage);
        } else {
            btn.textContent = 'Tidak ketemu';
            setTimeout(() => { btn.textContent = orig; btn.disabled = false; }, 1800);
        }
    } catch (err) {
        console.error(err);
        btn.textContent = 'Gagal';
        setTimeout(() => { btn.textContent = orig; btn.disabled = false; }, 1800);
    }
}

function renderCampusRecPagination(pag) {
    const nav = document.getElementById('campusRecPagination');
    const summaryEl = document.getElementById('campusRecPageSummary');
    if (summaryEl) {
        summaryEl.textContent = (pag.total_items || 0) > 0
            ? (pag.from + '-' + pag.to + ' dari ' + pag.total_items + ' data')
            : '0 data';
    }
    if (!nav) return;
    nav.replaceChildren();
    const totalPages = Number(pag.total_pages || 1);
    const currentPage = Number(pag.page || 1);
    nav.hidden = totalPages <= 1;
    if (totalPages <= 1) return;

    const makeBtn = (label, page, isActive = false, isDisabled = false) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ghost-button compact-button' + (isActive ? ' is-active' : '');
        btn.textContent = label;
        btn.disabled = isDisabled;
        btn.addEventListener('click', () => {
            loadCampusRecommendations(page);
            document.getElementById('section-campus-recommendations')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        return btn;
    };

    nav.appendChild(makeBtn('Sebelumnya', Math.max(1, currentPage - 1), false, currentPage === 1));

    const pagesWrap = document.createElement('div');
    pagesWrap.className = 'pagination-pages';
    for (let p = 1; p <= totalPages; p += 1) {
        if (p === 1 || p === totalPages || Math.abs(p - currentPage) <= 1) {
            pagesWrap.appendChild(makeBtn(String(p), p, p === currentPage));
        } else if (Math.abs(p - currentPage) === 2) {
            const ell = document.createElement('span');
            ell.className = 'pagination-ellipsis';
            ell.textContent = '...';
            pagesWrap.appendChild(ell);
        }
    }

    nav.appendChild(pagesWrap);
    nav.appendChild(makeBtn('Berikutnya', Math.min(totalPages, currentPage + 1), false, currentPage === totalPages));
}

async function loadCampusRecommendations(page = 1) {
    const campusSelect = document.getElementById('campusRecSelect');
    const tbody = document.getElementById('campusRecTableBody');
    if (!campusSelect || !tbody) return;

    const cid = campusSelect.value;
    if (!cid) return;

    activeCampusRecPage = Math.max(1, Number(page || 1));
    const perPage = Number(document.getElementById('campusRecPerPage')?.value || 15);
    const radiusKm = Number(document.getElementById('campusRecRadiusKm')?.value || 10);
    const typeVal = document.getElementById('campusRecType')?.value || '';
    const sortVal = document.getElementById('campusRecSort')?.value || 'distance';
    const qVal = (document.getElementById('campusRecSearch')?.value || '').trim();

    const radiusLabelEl = document.getElementById('ring1RadiusLabel');
    if (radiusLabelEl) radiusLabelEl.textContent = String(radiusKm);

    renderCampusRecTableHeader(activeCampusRecTier);
    const colSpan = activeCampusRecTier === 'conflicts' ? 6 : 7;
    tbody.innerHTML = '<tr><td colspan="' + colSpan + '"><span class="ocss-muted-inline">Memuat data sekolah & jarak kampus...</span></td></tr>';

    try {
        const url = new URL(OCSS_CAMPUS_REC_ENDPOINT, window.location.origin);
        url.searchParams.set('campus_id', cid);
        url.searchParams.set('pmb_period', OCSS_SELECTED_PMB_PERIOD);
        url.searchParams.set('radius_km', String(radiusKm));
        url.searchParams.set('tier', activeCampusRecTier);
        url.searchParams.set('page', String(activeCampusRecPage));
        url.searchParams.set('per_page', String(perPage));
        url.searchParams.set('sort', sortVal);
        if (typeVal) url.searchParams.set('type', typeVal);
        if (qVal) url.searchParams.set('q', qVal);

        const res = await fetch(url.toString());
        const data = await res.json();
        if (data.status !== 'success' || !data.campus) {
            tbody.innerHTML = '<tr><td colspan="' + colSpan + '"><span class="ocss-muted-inline">Data rekomendasi kampus tidak tersedia.</span></td></tr>';
            return;
        }

        const c = data.campus;
        const counts = data.counts || { renewal: 0, ring1: 0, ring2: 0, conflicts: 0 };
        const pag = data.pagination || { page: 1, per_page: perPage, total_items: 0, total_pages: 1, from: 0, to: 0 };
        document.getElementById('campusRecName').textContent = (c.name || '-') + (c.institution_label ? (' [' + c.institution_label + ']') : '');
        document.getElementById('campusRecTargetBadge').textContent = (c.partner_count || 0) + ' / 60 Sekolah (Kurang ' + (c.target_remaining ?? 60) + ')';
        const histBadgeEl = document.getElementById('campusRecHistBadge');
        if (histBadgeEl) {
            const histSum = c.hist_pmb_2026_summary || {};
            if ((histSum.campus_students || 0) > 0) {
                histBadgeEl.textContent = 'Ref. PMB 2026: ' + histSum.campus_students + ' Mhs (' + (histSum.campus_schools || 0) + ' SLTA) • Terpisah dari KPI';
                histBadgeEl.style.display = 'inline-flex';
            } else {
                histBadgeEl.style.display = 'none';
            }
        }
        document.getElementById('campusRecAddress').textContent = c.address ? ('📍 ' + c.address) : ('Wilayah: ' + (c.city || '-'));
        document.getElementById('campusRecZones').textContent = 'Zona Kota: ' + (c.coverage_cities || '-') + (c.coverage_districts ? ('  •  Ring 1 Kec.: ' + c.coverage_districts) : '');

        const nearbyBar = document.getElementById('campusRecNearbyBar');
        if (nearbyBar) {
            nearbyBar.replaceChildren();
            const nearbyList = Array.isArray(c.nearby_same_inst) ? c.nearby_same_inst : [];
            if (nearbyList.length > 0) {
                const lbl = document.createElement('span');
                lbl.className = 'ocss-muted-inline';
                lbl.style.fontWeight = '700';
                lbl.textContent = 'Kampus ' + (c.institution_label || '') + ' Berdekatan (Irisan ' + radiusKm + ' km):';
                nearbyBar.appendChild(lbl);

                nearbyList.slice(0, 6).forEach((nb) => {
                    const nbBtn = document.createElement('button');
                    nbBtn.type = 'button';
                    nbBtn.className = 'ghost-button compact-button';
                    nbBtn.style.fontSize = '0.72rem';
                    nbBtn.style.padding = '2px 8px';
                    nbBtn.textContent = '⭕ ' + (nb.name || '-') + ' (' + nb.distance_km + ' km)';
                    nbBtn.title = 'Klik untuk melihat irisan radius dengan ' + (nb.name || '');
                    nbBtn.onclick = () => focusConflictOnMap([{ name: c.name, lat: c.lat, lng: c.lng }, nb], null, radiusKm);
                    nearbyBar.appendChild(nbBtn);
                });
            }
        }

        const gmapsLink = document.getElementById('campusRecMapsLink');
        if (gmapsLink) {
            if (typeof c.lat === 'number' && typeof c.lng === 'number') {
                gmapsLink.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(c.lat + ',' + c.lng);
                gmapsLink.style.display = 'inline-flex';
            } else {
                gmapsLink.style.display = 'none';
            }
        }

        const focusBtn = document.getElementById('campusRecFocusMapBtn');
        if (focusBtn) {
            if (typeof c.lat === 'number' && typeof c.lng === 'number') {
                focusBtn.style.display = 'inline-flex';
                focusBtn.onclick = () => focusConflictOnMap([{ name: c.name, lat: c.lat, lng: c.lng }], null, radiusKm);
            } else {
                focusBtn.style.display = 'none';
            }
        }

        const editPinBtn = document.getElementById('campusRecEditPinBtn');
        if (editPinBtn) {
            if (c.can_edit_pin && c.update_coords_url) {
                editPinBtn.style.display = 'inline-flex';
                editPinBtn.onclick = () => startCampusPinEdit(c);
            } else {
                editPinBtn.style.display = 'none';
            }
        }

        document.getElementById('countTierRing1').textContent = String(counts.ring1 || 0);
        document.getElementById('countTierRenewal').textContent = String(counts.renewal || 0);
        document.getElementById('countTierRing2').textContent = String(counts.ring2 || 0);
        document.getElementById('countTierConflicts').textContent = String(counts.conflicts || 0);
        renderCampusRecPagination(pag);

        tbody.replaceChildren();
        const items = Array.isArray(data.items) ? data.items : [];
        if (items.length === 0) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = colSpan;
            const span = document.createElement('span');
            span.className = 'ocss-muted-inline';
            span.textContent = activeCampusRecTier === 'conflicts'
                ? 'Tidak ada data bentrok sesama institusi pada radius ' + radiusKm + ' km untuk kampus ini.'
                : (activeCampusRecTier === 'renewal'
                    ? 'Tidak ada sekolah periode lalu yang belum diperpanjang untuk kampus ini.'
                    : 'Tidak ada sekolah belum bermitra pada radius/pencarian ini.');
            td.appendChild(span);
            tr.appendChild(td);
            tbody.appendChild(tr);
            return;
        }

        const startNo = Number(pag.from || 1);
        items.forEach((item, idx) => {
            const tr = document.createElement('tr');

            const tdNo = document.createElement('td');
            tdNo.className = 'ocss-muted-inline';
            tdNo.textContent = String(startNo + idx);
            tr.appendChild(tdNo);

            if (activeCampusRecTier === 'conflicts') {
                const tdSch = document.createElement('td');
                const titleDiv = document.createElement('div');
                titleDiv.style.fontWeight = '700';
                titleDiv.textContent = item.name || '-';
                tdSch.appendChild(titleDiv);
                const subDiv = document.createElement('div');
                subDiv.className = 'ocss-muted-inline';
                const distLabel = (item.district && item.district !== '-') ? (/^kec\.?\s+/i.test(item.district) ? item.district : ('Kec. ' + item.district)) : '';
                subDiv.textContent = (item.npsn ? ('NPSN ' + item.npsn + ' • ') : '') + (item.city || '-') + (distLabel ? (' (' + distLabel + ')') : '');
                tdSch.appendChild(subDiv);
                tr.appendChild(tdSch);

                const tdKind = document.createElement('td');
                const kindBadge = document.createElement('span');
                kindBadge.className = 'ocss-chip';
                const isDup = item.conflict_type === 'duplicate';
                kindBadge.style.background = isDup ? 'rgba(220,38,38,0.14)' : 'rgba(217,119,6,0.14)';
                kindBadge.style.color = isDup ? '#b91c1c' : '#b45309';
                kindBadge.textContent = item.conflict_label || (isDup ? 'Klaim Ganda' : 'Lintas Radius');
                tdKind.appendChild(kindBadge);
                tr.appendChild(tdKind);

                const tdComp = document.createElement('td');
                if (isDup) {
                    (item.claims || []).forEach((cl) => {
                        const row = document.createElement('div');
                        row.style.marginBottom = '5px';
                        row.style.padding = '4px 7px';
                        row.style.borderRadius = '6px';
                        row.style.border = cl.campus_id === item.recommended_campus_id ? '1px solid rgba(22,163,74,0.4)' : '1px solid rgba(148,163,184,0.3)';
                        row.style.background = cl.campus_id === item.recommended_campus_id ? 'rgba(22,163,74,0.06)' : 'rgba(148,163,184,0.05)';
                        const top = document.createElement('div');
                        top.style.display = 'flex';
                        top.style.flexWrap = 'wrap';
                        top.style.gap = '6px';
                        const st = document.createElement('strong');
                        st.style.fontSize = '0.8rem';
                        st.textContent = cl.campus_name || '-';
                        top.appendChild(st);
                        if (cl.distance_km !== null && cl.distance_km !== undefined) {
                            const db = document.createElement('span');
                            db.className = 'ocss-chip';
                            db.style.background = cl.within_radius ? 'rgba(22,163,74,0.14)' : 'rgba(220,38,38,0.12)';
                            db.style.color = cl.within_radius ? '#15803d' : '#b91c1c';
                            db.textContent = cl.distance_km + ' km' + (cl.in_ring1 ? ' (Ring 1)' : '');
                            top.appendChild(db);
                        }
                        row.appendChild(top);
                        const meta = document.createElement('div');
                        meta.className = 'ocss-muted-inline';
                        meta.textContent = 'BJS: ' + (cl.bjs_status || '-') + ' • PMB: ' + (cl.pmb_count || 0) + ' Mhs'
                            + ((item.hist_pmb_2026_inst || 0) > 0 ? (' • Ref. PMB 2026: ' + (cl.hist_pmb_2026 || 0) + ' Mhs ') : ' ');
                        const ed = document.createElement('a');
                        ed.href = cl.edit_url || '#';
                        ed.style.fontWeight = '700';
                        ed.style.color = '#0284c7';
                        ed.textContent = '[Kelola]';
                        meta.appendChild(ed);
                        row.appendChild(meta);
                        tdComp.appendChild(row);
                    });
                } else {
                    const cc = item.claiming_campus || {};
                    const nc = item.closer_campus || {};
                    const d1 = document.createElement('div');
                    d1.style.fontSize = '0.8rem';
                    d1.innerHTML = '';
                    const b1 = document.createElement('strong');
                    b1.textContent = 'Pengklaim: ';
                    d1.appendChild(b1);
                    d1.appendChild(document.createTextNode((cc.name || '-')
                        + (cc.distance_km !== null && cc.distance_km !== undefined ? (' (' + cc.distance_km + ' km)') : '')
                        + ((item.hist_pmb_2026_inst || 0) > 0 ? (' • Ref. PMB 2026: ' + (cc.hist_pmb_2026 || 0) + ' Mhs') : '')));
                    tdComp.appendChild(d1);
                    const d2 = document.createElement('div');
                    d2.style.fontSize = '0.8rem';
                    d2.style.color = '#6d28d9';
                    d2.style.marginTop = '2px';
                    const b2 = document.createElement('strong');
                    b2.textContent = 'Lebih Dekat: ';
                    d2.appendChild(b2);
                    d2.appendChild(document.createTextNode((nc.name || '-')
                        + (nc.distance_km !== null && nc.distance_km !== undefined ? (' (' + nc.distance_km + ' km)') : '')
                        + ((item.hist_pmb_2026_inst || 0) > 0 ? (' • Ref. PMB 2026: ' + (nc.hist_pmb_2026 || 0) + ' Mhs') : '')));
                    tdComp.appendChild(d2);
                }
                tr.appendChild(tdComp);

                const tdRec = document.createElement('td');
                if (isDup && item.recommended_campus_name) {
                    const rs = document.createElement('div');
                    rs.style.fontWeight = '700';
                    rs.style.color = '#15803d';
                    rs.textContent = '✓ ' + item.recommended_campus_name;
                    tdRec.appendChild(rs);
                }
                const rr = document.createElement('div');
                rr.className = 'ocss-muted-inline';
                rr.textContent = item.recommendation_reason || '-';
                tdRec.appendChild(rr);
                tr.appendChild(tdRec);

                const tdAct = document.createElement('td');
                const actWrap = document.createElement('div');
                actWrap.style.display = 'flex';
                actWrap.style.flexWrap = 'wrap';
                actWrap.style.gap = '6px';

                const mapBtn = document.createElement('button');
                mapBtn.type = 'button';
                mapBtn.className = 'primary-button compact-button';
                mapBtn.style.background = '#dc2626';
                mapBtn.style.borderColor = '#dc2626';
                mapBtn.style.fontSize = '0.72rem';
                mapBtn.textContent = '📍 Radius Peta';
                mapBtn.onclick = () => {
                    const campList = isDup
                        ? (item.claims || []).map((cl) => ({ name: cl.campus_name, lat: cl.campus_lat, lng: cl.campus_lng }))
                        : [item.claiming_campus, item.closer_campus].filter(Boolean);
                    focusConflictOnMap(campList, { lat: item.lat, lng: item.lng, name: item.name, sub: item.recommendation_reason }, radiusKm);
                };
                actWrap.appendChild(mapBtn);

                if (!isDup && item.edit_url) {
                    const edA = document.createElement('a');
                    edA.href = item.edit_url;
                    edA.className = 'ghost-button compact-button';
                    edA.style.fontSize = '0.72rem';
                    edA.textContent = '✎ Kelola';
                    actWrap.appendChild(edA);
                }

                if (item.geo_precision !== 'exact' && item.geocode_url) {
                    const geoBtn = document.createElement('button');
                    geoBtn.type = 'button';
                    geoBtn.className = 'ghost-button compact-button';
                    geoBtn.style.fontSize = '0.72rem';
                    geoBtn.textContent = '🎯 Akuratkan GPS';
                    geoBtn.onclick = () => geocodeRecConflictRow(item.geocode_url, geoBtn);
                    actWrap.appendChild(geoBtn);
                }

                tdAct.appendChild(actWrap);
                tr.appendChild(tdAct);
                tbody.appendChild(tr);
                return;
            }

            const tdNpsn = document.createElement('td');
            const codeEl = document.createElement('code');
            codeEl.textContent = item.npsn || '-';
            tdNpsn.appendChild(codeEl);
            tr.appendChild(tdNpsn);

            const tdName = document.createElement('td');
            const nameDiv = document.createElement('div');
            nameDiv.style.fontWeight = '700';
            nameDiv.textContent = item.name || '-';
            tdName.appendChild(nameDiv);
            if (item.address && item.address !== '-') {
                const addrDiv = document.createElement('div');
                addrDiv.className = 'ocss-muted-inline';
                addrDiv.style.fontSize = '0.74rem';
                addrDiv.textContent = item.address;
                tdName.appendChild(addrDiv);
            }
            tr.appendChild(tdName);

            const tdType = document.createElement('td');
            const typeChip = document.createElement('span');
            typeChip.className = 'ocss-chip';
            typeChip.textContent = (item.school_type || 'SMA') + ' (' + (item.school_status || '-') + ')';
            tdType.appendChild(typeChip);
            tr.appendChild(tdType);

            const tdArea = document.createElement('td');
            const distDiv = document.createElement('div');
            distDiv.style.fontWeight = '600';
            distDiv.style.fontSize = '0.82rem';
            if (activeCampusRecTier === 'renewal') {
                distDiv.textContent = item.district || '-';
            } else {
                const dTxt = item.district || '-';
                distDiv.textContent = (dTxt !== '-' && /^kec\.?\s+/i.test(dTxt)) ? dTxt : (dTxt !== '-' ? ('Kec. ' + dTxt) : '-');
            }
            tdArea.appendChild(distDiv);
            const cityDiv = document.createElement('div');
            cityDiv.className = 'ocss-muted-inline';
            cityDiv.textContent = item.city || '-';
            tdArea.appendChild(cityDiv);
            tr.appendChild(tdArea);

            const tdDist = document.createElement('td');
            if (item.distance_km !== null && item.distance_km !== undefined) {
                const distRow = document.createElement('div');
                distRow.style.display = 'flex';
                distRow.style.flexWrap = 'wrap';
                distRow.style.alignItems = 'center';
                distRow.style.gap = '5px';
                distRow.style.marginBottom = '4px';

                const kmBadge = document.createElement('span');
                kmBadge.className = 'ocss-chip';
                kmBadge.style.fontWeight = '700';
                kmBadge.style.background = item.within_radius ? 'rgba(22,163,74,0.14)' : 'rgba(124,58,237,0.12)';
                kmBadge.style.color = item.within_radius ? '#15803d' : '#6d28d9';
                kmBadge.textContent = item.distance_km + ' km';
                distRow.appendChild(kmBadge);

                const precSpan = document.createElement('span');
                precSpan.className = 'ocss-muted-inline';
                precSpan.style.fontSize = '0.7rem';
                precSpan.style.color = item.geo_precision === 'exact' ? '#059669' : '#64748b';
                precSpan.textContent = item.geo_precision === 'exact' ? 'GPS Dapodik' : 'Est. Kec.';
                distRow.appendChild(precSpan);

                tdDist.appendChild(distRow);
            } else {
                const badgeChip = document.createElement('span');
                badgeChip.className = 'ocss-chip';
                badgeChip.style.background = activeCampusRecTier === 'renewal' ? 'rgba(217,119,6,0.14)' : 'rgba(124,58,237,0.12)';
                badgeChip.style.color = activeCampusRecTier === 'renewal' ? '#b45309' : '#6d28d9';
                badgeChip.textContent = item.badge || '-';
                tdDist.appendChild(badgeChip);
            }

            if (activeCampusRecTier === 'renewal' && item.badge) {
                const renChip = document.createElement('div');
                renChip.className = 'ocss-chip';
                renChip.style.background = 'rgba(217,119,6,0.14)';
                renChip.style.color = '#b45309';
                renChip.textContent = item.badge;
                tdDist.appendChild(renChip);
            }

            if ((item.hist_pmb_2026_inst || 0) > 0) {
                const histChip = document.createElement('div');
                histChip.className = 'ocss-chip';
                histChip.style.marginTop = '4px';
                histChip.style.background = (item.hist_pmb_2026_campus || 0) > 0 ? 'rgba(234,88,12,0.14)' : 'rgba(217,119,6,0.12)';
                histChip.style.color = (item.hist_pmb_2026_campus || 0) > 0 ? '#c2410c' : '#b45309';
                histChip.style.fontWeight = '700';
                if ((item.hist_pmb_2026_campus || 0) > 0) {
                    histChip.textContent = '🔥 Ref. PMB 2026: ' + item.hist_pmb_2026_campus + ' Mhs'
                        + (item.hist_pmb_2026_inst > item.hist_pmb_2026_campus ? (' (Total ' + (c.institution_label || 'Inst.') + ': ' + item.hist_pmb_2026_inst + ')') : '');
                } else {
                    histChip.textContent = '📊 Ref. PMB 2026: ' + item.hist_pmb_2026_inst + ' Mhs (' + (c.institution_label || 'Inst.') + ')';
                }
                tdDist.appendChild(histChip);
            }

            if (item.closer_to_other_same_inst && item.nearest_other_campus_name) {
                const warnEl = document.createElement('div');
                warnEl.style.marginTop = '4px';
                warnEl.style.fontSize = '0.72rem';
                warnEl.style.fontWeight = '700';
                warnEl.style.color = '#b45309';
                warnEl.textContent = '⚠ Lebih dekat ke ' + item.nearest_other_campus_name + ' (' + item.nearest_other_distance_km + ' km)';
                tdDist.appendChild(warnEl);
            }
            tr.appendChild(tdDist);

            const tdAct = document.createElement('td');
            const actWrap = document.createElement('div');
            actWrap.style.display = 'flex';
            actWrap.style.flexWrap = 'wrap';
            actWrap.style.gap = '6px';

            if (item.npsn) {
                const addUrl = new URL(OCSS_SCHOOLS_LIST_BASE, window.location.origin);
                addUrl.searchParams.set('pmb_period', OCSS_SELECTED_PMB_PERIOD === 'all' ? <?= json_encode($defaultPmbPeriod, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?> : OCSS_SELECTED_PMB_PERIOD);
                addUrl.searchParams.set('campus_id', String(c.id));
                addUrl.searchParams.set('prefill_npsn', item.npsn);

                const targetLink = document.createElement('a');
                targetLink.href = addUrl.pathname + addUrl.search + '#drawer-add-school';
                targetLink.className = 'primary-button compact-button';
                targetLink.style.background = '#0d9488';
                targetLink.style.borderColor = '#0d9488';
                targetLink.style.color = '#fff';
                targetLink.style.fontSize = '0.72rem';
                targetLink.textContent = '+ Jadikan Target';
                actWrap.appendChild(targetLink);
            }

            if (typeof item.lat === 'number' && typeof item.lng === 'number') {
                const pinBtn = document.createElement('button');
                pinBtn.type = 'button';
                pinBtn.className = 'ghost-button compact-button';
                pinBtn.style.fontSize = '0.72rem';
                pinBtn.textContent = '📍 Peta';
                pinBtn.onclick = () => {
                    const campList = [{ name: c.name, lat: c.lat, lng: c.lng }];
                    if (item.closer_to_other_same_inst && typeof item.nearest_other_campus_lat === 'number' && typeof item.nearest_other_campus_lng === 'number') {
                        campList.push({
                            name: item.nearest_other_campus_name,
                            lat: item.nearest_other_campus_lat,
                            lng: item.nearest_other_campus_lng,
                        });
                    }
                    const subText = (item.distance_km !== null ? ('Jarak ke ' + c.name + ': ' + item.distance_km + ' km') : '')
                        + (item.closer_to_other_same_inst ? (' • Lebih dekat ke ' + item.nearest_other_campus_name + ' (' + item.nearest_other_distance_km + ' km)') : '');
                    focusConflictOnMap(campList, { lat: item.lat, lng: item.lng, name: item.name, sub: subText }, radiusKm);
                };
                actWrap.appendChild(pinBtn);
            }

            if (item.npsn) {
                const copyBtn = document.createElement('button');
                copyBtn.type = 'button';
                copyBtn.className = 'ghost-button compact-button';
                copyBtn.style.fontSize = '0.72rem';
                copyBtn.textContent = 'Salin';
                copyBtn.title = 'Salin NPSN ' + item.npsn;
                copyBtn.onclick = () => {
                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(item.npsn);
                        copyBtn.textContent = '✓';
                        setTimeout(() => { copyBtn.textContent = 'Salin'; }, 1400);
                    }
                };
                actWrap.appendChild(copyBtn);
            } else if (typeof item.lat !== 'number') {
                const dash = document.createElement('span');
                dash.className = 'ocss-muted-inline';
                dash.textContent = '-';
                actWrap.appendChild(dash);
            }

            tdAct.appendChild(actWrap);
            tr.appendChild(tdAct);
            tbody.appendChild(tr);
        });
    } catch (err) {
        console.error(err);
        tbody.innerHTML = '<tr><td colspan="' + colSpan + '"><span class="ocss-muted-inline">Gagal memuat data rekomendasi kampus.</span></td></tr>';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const mapEl = document.getElementById('schoolPartnerMap');
    if (!mapEl || typeof L === 'undefined') return;

    schoolMap = L.map(mapEl).setView([-6.6, 107.6], 7);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(schoolMap);

    radiusLayerGroup = L.layerGroup().addTo(schoolMap);
    campusLayerGroup = L.layerGroup().addTo(schoolMap);
    conflictOverlayLayerGroup = L.layerGroup().addTo(schoolMap);
    campusPinEditLayerGroup = L.layerGroup().addTo(schoolMap);

    schoolMap.on('click', (e) => {
        if (editingCampusPin && e && e.latlng) {
            updateEditingPinPosition(e.latlng.lat, e.latlng.lng, false);
        }
    });

    const handleManualPinInput = () => {
        if (!editingCampusPin) return;
        const lat = Number(document.getElementById('campusPinEditLat')?.value);
        const lng = Number(document.getElementById('campusPinEditLng')?.value);
        if (Number.isFinite(lat) && Number.isFinite(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
            if (editingCampusMarker) editingCampusMarker.setLatLng([lat, lng]);
            if (editingCampusCircle) editingCampusCircle.setLatLng([lat, lng]);
            schoolMap.panTo([lat, lng]);
        }
    };
    document.getElementById('campusPinEditLat')?.addEventListener('change', handleManualPinInput);
    document.getElementById('campusPinEditLng')?.addEventListener('change', handleManualPinInput);
    document.getElementById('campusPinEditPaste')?.addEventListener('input', (e) => {
        const parsed = parseLatLngFromText(e.target.value);
        if (parsed) {
            updateEditingPinPosition(parsed.lat, parsed.lng, true);
            const statusEl = document.getElementById('campusPinEditStatus');
            if (statusEl) {
                statusEl.style.color = '#059669';
                statusEl.textContent = 'Koordinat terbaca: ' + parsed.lat + ', ' + parsed.lng + ' — klik Simpan Pin untuk menerapkan.';
            }
        }
    });
    document.getElementById('btnSaveCampusPin')?.addEventListener('click', () => saveCampusPinEdit('manual'));
    document.getElementById('btnResetCampusPin')?.addEventListener('click', () => saveCampusPinEdit('reset_default'));
    document.getElementById('btnCancelCampusPin')?.addEventListener('click', stopCampusPinEdit);

    renderCampusLayers();
    renderSchoolMarkers(true);

    document.querySelectorAll('.ocss-map-status-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.ocss-map-status-btn').forEach((b) => {
                b.classList.remove('primary-button', 'is-selected');
                b.classList.add('ghost-button');
            });
            btn.classList.remove('ghost-button');
            btn.classList.add('primary-button', 'is-selected');
            activeStatusFilter = btn.dataset.status || 'all';
            renderSchoolMarkers(false);
        });
    });

    const syncRadiusAndReload = (newRadius) => {
        const mapSel = document.getElementById('mapRadiusKm');
        const recSel = document.getElementById('campusRecRadiusKm');
        if (mapSel && mapSel.value !== newRadius) mapSel.value = newRadius;
        if (recSel && recSel.value !== newRadius) recSel.value = newRadius;
        renderCampusLayers();
        loadCampusRecommendations(1);
    };

    document.getElementById('mapTypeFilter')?.addEventListener('change', () => renderSchoolMarkers(false));
    document.getElementById('mapSearchInput')?.addEventListener('input', () => renderSchoolMarkers(false));
    document.getElementById('toggleCampusPins')?.addEventListener('change', renderCampusLayers);
    document.getElementById('toggleCampusRadius')?.addEventListener('change', renderCampusLayers);
    document.getElementById('mapRadiusKm')?.addEventListener('change', (e) => syncRadiusAndReload(e.target.value));
    document.getElementById('toggleMapCluster')?.addEventListener('change', () => renderSchoolMarkers(false));
    document.getElementById('btnResetMapView')?.addEventListener('click', () => {
        conflictOverlayLayerGroup?.clearLayers();
        renderSchoolMarkers(true);
    });

    document.querySelectorAll('.ocss-campus-tier-btn').forEach((btn) => {
        btn.addEventListener('click', () => switchCampusRecTier(btn.dataset.tier || 'ring1', false));
    });
    document.getElementById('campusRecSelect')?.addEventListener('change', () => loadCampusRecommendations(1));
    document.getElementById('campusRecRadiusKm')?.addEventListener('change', (e) => syncRadiusAndReload(e.target.value));
    document.getElementById('campusRecType')?.addEventListener('change', () => loadCampusRecommendations(1));
    document.getElementById('campusRecSort')?.addEventListener('change', () => loadCampusRecommendations(1));
    document.getElementById('campusRecPerPage')?.addEventListener('change', () => loadCampusRecommendations(1));
    document.getElementById('campusRecSearch')?.addEventListener('input', debouncedCampusRecLoad);
    loadCampusRecommendations(1);
});
</script>

<style>
.ocss-map-controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 12px;
}
.ocss-map-pills,
.ocss-map-right-controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}
.ocss-map-toggle {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
    padding: 4px 8px;
    border: 1px solid var(--line, #e2e8f0);
    border-radius: 6px;
}
.ocss-map-canvas {
    width: 100%;
    height: 540px;
    border-radius: 10px;
    border: 1px solid var(--line, #cbd5e1);
    overflow: hidden;
    z-index: 1;
}
.ocss-map-legend {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 14px;
    margin-top: 10px;
    font-size: 0.78rem;
    color: var(--text-main, #334155);
}
.ocss-dot {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 999px;
    vertical-align: middle;
}
.ocss-dot-green { background: #16a34a; }
.ocss-dot-blue { background: #0284c7; }
.ocss-dot-red { background: #dc2626; }
.ocss-dot-gray { background: #64748b; }
.ocss-dot-conflict { background: #f59e0b; border: 2px solid #dc2626; }
.ocss-dot-campus { background: #7c3aed; }
.ocss-campus-pin {
    width: 26px;
    height: 26px;
    border-radius: 999px;
    background: #7c3aed;
    color: #fff;
    border: 2px solid #fff;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.35);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 800;
}
.ocss-campus-pin-editing {
    width: 34px;
    height: 34px;
    background: #db2777;
    border: 3px solid #fff;
    box-shadow: 0 0 0 5px rgba(219, 39, 119, 0.28), 0 4px 12px rgba(0, 0, 0, 0.45);
    font-size: 14px;
    cursor: grab;
}
.ocss-pin-edit-banner {
    margin-bottom: 12px;
    padding: 12px 14px;
    border-radius: 10px;
    border: 2px solid #7c3aed;
    background: rgba(124, 58, 237, 0.06);
}
html.dark .ocss-pin-edit-banner {
    background: rgba(124, 58, 237, 0.14);
}
.ocss-campus-info-bar {
    padding: 12px 14px;
    border-radius: 9px;
    border: 1px solid rgba(124, 58, 237, 0.25);
    background: rgba(124, 58, 237, 0.05);
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.ocss-table th,
.ocss-table td {
    padding: 10px 12px;
    vertical-align: top;
}
.ocss-chip {
    display: inline-flex;
    align-items: center;
    padding: 1px 7px;
    border-radius: 5px;
    font-size: 0.72rem;
    font-weight: 600;
    background: rgba(148, 163, 184, 0.16);
}
.ocss-chip-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
.ocss-muted-inline { color: var(--muted, #64748b); font-size: 0.78rem; }
html.dark .ocss-map-legend { color: #e2e8f0; }
</style>
