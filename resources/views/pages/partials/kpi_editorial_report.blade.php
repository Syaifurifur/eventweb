<?php
/**
 * Editorial 5-KPI + Aktivasi BJS Executive Report (FT / Economist publication style).
 * Variables expected from parent view (kpi_presentation.blade.php):
 * - $campusesList, $months, $totals, $monthlyTotals, $presentationData, $activeBrand, $selectedInstitution, $fullPeriodRangeLabel
 */

$campusesSortedAlpha = $campusesList ?? [];
usort($campusesSortedAlpha, static fn (array $a, array $b): int => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

$unitCount = count($campusesSortedAlpha);
$unitDiv = max(1, $unitCount);

$targets = $presentationData['targets'] ?? ['octe' => 2, 'octh' => 2, 'ocss' => 60, 'ocfo' => 5, 'ocfs' => 5];
$monthsList = is_array($months ?? null) && count($months) > 0
    ? array_values($months)
    : [['ym' => date('Y-m'), 'year' => date('Y'), 'short' => date('M'), 'label' => date('M Y'), 'full' => date('F')]];
$monthCount = count($monthsList);
$lastIdx = max(0, $monthCount - 1);
$mFirstShort = (string) ($monthsList[0]['short'] ?? 'Bln 1');
$mLastShort = (string) ($monthsList[$lastIdx]['short'] ?? 'Bln Akhir');
$mLastLabel = (string) ($monthsList[$lastIdx]['label'] ?? $mLastShort);
$rangeShortLabel = $monthCount <= 1 ? $mLastLabel : ($mFirstShort . '–' . $mLastLabel);
$activePmbPeriod = (string) ($presentationData['activePmbPeriod'] ?? 'Agustus 2026 - September 2027');
$fullRangeTitle = (string) ($fullPeriodRangeLabel ?? ($presentationData['fullPeriodRangeLabel'] ?? $periodLabel));

$seriesPalette = [
    '#1D56D8', '#D47316', '#0A7E5C', '#7C3AED',
    '#0284C7', '#BE185D', '#4D7C0F', '#B45309',
    '#0F766E', '#4338CA', '#DC2626', '#475569',
];

$reportScopeTitle = match ($selectedInstitution ?? 'all') {
    'ubsi' => 'UBSI',
    'unm' => 'Universitas Nusa Mandiri (UNM)',
    'cu' => 'Cyber University',
    default => 'DMER BSI Grup',
};

$shortenCampusName = static function (string $name): string {
    $clean = trim($name);
    if (stripos($clean, 'CYBER UNIVERSITY') !== false) {
        return 'Cyber University';
    }
    $clean = preg_replace('/^(UBSI|UNM)\s+KAMPUS\s+/i', '$1 ', $clean) ?? $clean;
    return trim($clean);
};

$fmtInt = static fn (int $n): string => number_format($n, 0, ',', '.');
$fmtPct = static fn (int $num, int $den): string => $den > 0 ? number_format(($num / $den) * 100, 1, '.', '') . '%' : '0.0%';

// Precompute target achievement counts per KPI dynamically across all loaded months
$metMonthly = [];
foreach (['octe', 'octh', 'ocfo', 'ocfs'] as $k) {
    $tgt = (int) ($targets[$k] ?? 2);
    $perMonthCounts = array_fill(0, $monthCount, 0);
    foreach ($campusesSortedAlpha as $c) {
        $vals = $c[$k] ?? [];
        for ($mIdx = 0; $mIdx < $monthCount; $mIdx++) {
            if ((int) ($vals[$mIdx] ?? 0) >= $tgt) {
                $perMonthCounts[$mIdx]++;
            }
        }
    }
    $metMonthly[$k] = $perMonthCounts;
}

$ocssMetCount = 0;
$bjsAnyCampusCount = 0;
$bjsFullMouCampusCount = 0;
foreach ($campusesSortedAlpha as $c) {
    if ((int) ($c['ocss_total'] ?? 0) >= (int) ($targets['ocss'] ?? 60)) {
        $ocssMetCount++;
    }
    if ((int) ($c['bjs_active'] ?? 0) > 0) {
        $bjsAnyCampusCount++;
    }
    if ((int) ($c['ocss_total'] ?? 0) > 0 && (int) ($c['bjs_active'] ?? 0) >= (int) ($c['ocss_total'] ?? 0)) {
        $bjsFullMouCampusCount++;
    }
}

$totalOcssMitra = (int) ($totals['ocss'] ?? 0);
$totalMouUploaded = (int) ($totals['mou_uploaded'] ?? 0);
$totalNoMou = (int) ($totals['no_mou'] ?? max(0, $totalOcssMitra - $totalMouUploaded));
$totalBjsActive = (int) ($totals['bjs_active'] ?? 0);
$totalBjsRevision = (int) ($totals['bjs_revision'] ?? 0);
$totalBjsRevised = (int) ($totals['bjs_revised'] ?? 0);
$totalBjsWaiting = (int) ($totals['bjs_waiting'] ?? 0);
$totalBjsPendingReview = $totalBjsRevised + $totalBjsWaiting;

// Helper: Top N contributors string for a strategy
$topContributorsText = static function (array $list, callable $scoreFn, string $unitWord) use ($shortenCampusName): string {
    $copy = $list;
    usort($copy, static fn (array $a, array $b): int => $scoreFn($b) <=> $scoreFn($a));
    $parts = [];
    foreach (array_slice($copy, 0, 2) as $item) {
        $val = (int) $scoreFn($item);
        if ($val <= 0) {
            continue;
        }
        $parts[] = $shortenCampusName((string) ($item['name'] ?? '')) . ' (' . number_format($val, 0, ',', '.') . ' ' . $unitWord . ')';
    }
    return implode(' dan ', $parts);
};

// Reusable SVG horizontal-scroll grouped bar chart renderer
$renderEditorialGroupedBarChart = static function (array $config) use ($shortenCampusName): void {
    $headline = (string) ($config['headline'] ?? '');
    $items = $config['items'] ?? [];
    $series = $config['series'] ?? [];
    $targetValue = $config['target'] ?? null;
    $targetLabel = (string) ($config['targetLabel'] ?? '');
    $caption = (string) ($config['caption'] ?? '');

    if ($items === [] || $series === []) {
        echo '<p class="kpr-muted">Belum ada data kampus untuk ditampilkan pada grafik.</p>';
        return;
    }

    $seriesCount = count($series);
    $barW = $seriesCount >= 7 ? 10 : ($seriesCount >= 4 ? 13 : ($seriesCount >= 3 ? 16 : 22));
    $barGap = $seriesCount >= 6 ? 2 : 3;
    $groupInnerW = ($seriesCount * $barW) + max(0, $seriesCount - 1) * $barGap;
    $groupPitch = max(56, $groupInnerW + ($seriesCount >= 6 ? 18 : 26));
    $padLeft = 42;
    $padRight = 24;
    $padTop = 22;
    $padBottom = 104;
    $plotH = 220;
    $svgH = $padTop + $plotH + $padBottom;
    $svgW = max(960, $padLeft + $padRight + (count($items) * $groupPitch));

    $maxVal = is_numeric($targetValue) ? (float) $targetValue : 0.0;
    foreach ($items as $row) {
        foreach ($series as $s) {
            $v = (float) (($s['value'])($row));
            if ($v > $maxVal) {
                $maxVal = $v;
            }
        }
    }
    if ($maxVal <= 0) {
        $maxVal = 5.0;
    }

    // Compute clean ceiling & 5 grid steps
    $rawStep = $maxVal / 5.0;
    $mag = 10 ** floor(log10(max(0.1, $rawStep)));
    $norm = $rawStep / $mag;
    if ($norm <= 1.0) { $niceStep = 1.0 * $mag; }
    elseif ($norm <= 2.0) { $niceStep = 2.0 * $mag; }
    elseif ($norm <= 2.5 && $mag >= 2) { $niceStep = 2.5 * $mag; }
    elseif ($norm <= 5.0) { $niceStep = 5.0 * $mag; }
    else { $niceStep = 10.0 * $mag; }
    $niceStep = max(1, (int) ceil($niceStep));
    $yMax = max($niceStep * 5, (int) (ceil($maxVal / $niceStep) * $niceStep));
    if ($yMax < (int) ceil($maxVal * 1.08)) {
        $yMax += $niceStep;
    }
    $tickCount = max(1, (int) round($yMax / $niceStep));
    ?>
    <div class="kpr-chart-block">
        <?php if ($headline !== ''): ?>
            <h3 class="kpr-chart-headline"><?= esc($headline) ?></h3>
        <?php endif; ?>

        <div class="kpr-chart-legend">
            <?php foreach ($series as $s): ?>
                <span class="kpr-legend-item">
                    <span class="kpr-legend-swatch" style="background: <?= esc($s['color'], 'attr') ?>;"></span>
                    <?= esc($s['label']) ?>
                </span>
            <?php endforeach; ?>
            <?php if ($targetValue !== null && $targetLabel !== ''): ?>
                <span class="kpr-legend-item">
                    <span class="kpr-legend-dash"></span>
                    <?= esc($targetLabel) ?>
                </span>
            <?php endif; ?>
        </div>

        <div class="kpr-chart-scroll">
            <svg width="<?= esc((string) $svgW, 'attr') ?>"
                 height="<?= esc((string) $svgH, 'attr') ?>"
                 viewBox="0 0 <?= esc((string) $svgW, 'attr') ?> <?= esc((string) $svgH, 'attr') ?>"
                 role="img"
                 aria-label="<?= esc($headline ?: 'Grafik Capaian KPI per Kampus', 'attr') ?>"
                 style="display: block;">
                <?php for ($t = 0; $t <= $tickCount; $t++): ?>
                    <?php
                    $tickVal = $t * $niceStep;
                    $yPos = $padTop + $plotH - (($tickVal / $yMax) * $plotH);
                    ?>
                    <line x1="<?= $padLeft ?>" y1="<?= round($yPos, 2) ?>" x2="<?= $svgW - $padRight ?>" y2="<?= round($yPos, 2) ?>"
                          stroke="<?= $t === 0 ? '#94A3B8' : '#E5E7EB' ?>" stroke-width="1" />
                    <text x="<?= $padLeft - 8 ?>" y="<?= round($yPos + 3.5, 2) ?>"
                          text-anchor="end" font-size="10.5" fill="#64748B" class="kpr-mono-svg"><?= esc((string) $tickVal) ?></text>
                <?php endfor; ?>

                <?php foreach ($items as $idx => $row): ?>
                    <?php
                    $groupCenterX = $padLeft + ($idx * $groupPitch) + ($groupPitch / 2);
                    $startX = $groupCenterX - ($groupInnerW / 2);
                    $shortName = $shortenCampusName((string) ($row['name'] ?? '-'));
                    ?>
                    <?php foreach ($series as $sIdx => $s): ?>
                        <?php
                        $val = max(0, (int) (($s['value'])($row)));
                        $bx = $startX + ($sIdx * ($barW + $barGap));
                        $bh = ($val / $yMax) * $plotH;
                        $by = $padTop + $plotH - $bh;
                        $labelY = max(11, $by - 4);
                        ?>
                        <?php if ($val > 0): ?>
                            <rect x="<?= round($bx, 2) ?>" y="<?= round($by, 2) ?>" width="<?= $barW ?>" height="<?= round(max(1.5, $bh), 2) ?>"
                                  rx="2" ry="2" fill="<?= esc($s['color'], 'attr') ?>">
                                <title><?= esc(($row['name'] ?? '-') . ' · ' . $s['label'] . ': ' . $val) ?></title>
                            </rect>
                        <?php endif; ?>
                        <text x="<?= round($bx + ($barW / 2), 2) ?>" y="<?= round($labelY, 2) ?>"
                              text-anchor="middle" font-size="9.5" font-weight="<?= $val > 0 ? '700' : '500' ?>"
                              fill="<?= $val > 0 ? '#0F172A' : '#64748B' ?>" class="kpr-mono-svg"><?= esc((string) $val) ?></text>
                    <?php endforeach; ?>

                    <?php
                    $lx = $groupCenterX;
                    $ly = $padTop + $plotH + 12;
                    ?>
                    <text x="<?= round($lx, 2) ?>" y="<?= round($ly, 2) ?>"
                          transform="rotate(-36 <?= round($lx, 2) ?> <?= round($ly, 2) ?>)"
                          text-anchor="end" font-size="10.5" font-weight="600" fill="#1E293B"><?= esc($shortName) ?></text>
                <?php endforeach; ?>

                <?php if ($targetValue !== null && is_numeric($targetValue)): ?>
                    <?php
                    $tVal = (float) $targetValue;
                    $ty = $padTop + $plotH - (($tVal / $yMax) * $plotH);
                    ?>
                    <line x1="<?= $padLeft ?>" y1="<?= round($ty, 2) ?>" x2="<?= $svgW - $padRight ?>" y2="<?= round($ty, 2) ?>"
                          stroke="#991B1B" stroke-width="1.6" stroke-dasharray="5 3" />
                <?php endif; ?>
            </svg>
        </div>

        <?php if ($caption !== ''): ?>
            <p class="kpr-chart-caption"><?= esc($caption) ?></p>
        <?php endif; ?>
    </div>
    <?php
};

// Reusable renderer for monthly-target KPI sections (OCTE, OCTH, OCFO, OCFS)
$renderMonthlyKpiSection = static function (array $cfg) use (
    $campusesSortedAlpha, $unitCount, $targets, $monthlyTotals, $totals, $metMonthly,
    $monthsList, $monthCount, $lastIdx, $mLastShort, $rangeShortLabel, $seriesPalette,
    $fmtInt, $fmtPct, $topContributorsText, $renderEditorialGroupedBarChart
): void {
    $id = $cfg['id'];
    $key = $cfg['key'];
    $title = $cfg['title'];
    $unitWord = $cfg['unitWord'];
    $target = (int) ($targets[$key] ?? 2);
    $totalRange = (int) ($totals[$key] ?? 0);
    $mt = $monthlyTotals[$key] ?? array_fill(0, $monthCount, 0);
    $met = $metMonthly[$key] ?? array_fill(0, $monthCount, 0);
    $metLatest = (int) ($met[$lastIdx] ?? 0);
    $topStr = $topContributorsText(
        $campusesSortedAlpha,
        static fn (array $c): int => (int) array_sum($c[$key] ?? []),
        $unitWord
    );

    $sortedDesc = $campusesSortedAlpha;
    usort($sortedDesc, static function (array $a, array $b) use ($key): int {
        $sa = array_sum($a[$key] ?? []);
        $sb = array_sum($b[$key] ?? []);
        if ($sb !== $sa) {
            return $sb <=> $sa;
        }
        return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
    });
    $topCampus = $sortedDesc[0] ?? null;
    $topCampusVal = $topCampus ? (int) array_sum($topCampus[$key] ?? []) : 0;

    $monthBreakdownParts = [];
    $metFooterParts = [];
    $monthShortList = [];
    for ($mIdx = 0; $mIdx < $monthCount; $mIdx++) {
        $mShort = (string) ($monthsList[$mIdx]['short'] ?? ('Bln ' . ($mIdx + 1)));
        $monthShortList[] = $mShort;
        $monthBreakdownParts[] = esc($mShort) . ': ' . esc($fmtInt((int) ($mt[$mIdx] ?? 0)));
        $metFooterParts[] = esc($mShort) . ' ' . esc((string) ((int) ($met[$mIdx] ?? 0)));
    }
    ?>
    <section class="kpr-section" id="<?= esc($id, 'attr') ?>">
        <h2 class="kpr-h2"><?= esc($title) ?></h2>
        <p class="kpr-lead">
            Total capaian <strong><?= esc($fmtInt($totalRange)) ?> <?= esc($unitWord) ?></strong>
            sepanjang periode <?= esc($rangeShortLabel) ?>
            (<?= implode(', ', $monthBreakdownParts) ?>).
            Sebanyak <strong><?= esc((string) $metLatest) ?> dari <?= esc((string) $unitCount) ?> kampus</strong>
            (<?= esc($fmtPct($metLatest, max(1, $unitCount))) ?>) memenuhi target bulanan (&ge; <?= esc((string) $target) ?> <?= esc($unitWord) ?>) pada <?= esc($mLastShort) ?><?php if ($topStr !== ''): ?>, dengan kontributor terbesar <?= esc($topStr) ?><?php endif; ?>.
        </p>

        <div class="kpr-table-wrap">
            <table class="kpr-table">
                <thead>
                    <tr>
                        <th style="width: 44px; text-align: right;">No</th>
                        <th style="min-width: 240px;">Nama Kampus</th>
                        <?php for ($mIdx = 0; $mIdx < $monthCount; $mIdx++): ?>
                            <th class="kpr-num"><?= esc((string) ($monthsList[$mIdx]['label'] ?? ('Bln ' . ($mIdx + 1)))) ?></th>
                        <?php endfor; ?>
                        <th class="kpr-num">Total <?= esc((string) $monthCount) ?> Bln</th>
                        <th class="kpr-center" style="width: 145px;">Status <?= esc($mLastShort) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($campusesSortedAlpha as $idx => $c): ?>
                        <?php
                        $vals = $c[$key] ?? [];
                        $sumRange = 0;
                        $vLatest = (int) ($vals[$lastIdx] ?? 0);
                        $okLatest = $vLatest >= $target;
                        ?>
                        <tr>
                            <td class="kpr-mono kpr-num kpr-muted"><?= esc((string) ($idx + 1)) ?></td>
                            <td class="kpr-campus-cell"><?= esc((string) ($c['name'] ?? '-')) ?></td>
                            <?php for ($mIdx = 0; $mIdx < $monthCount; $mIdx++): ?>
                                <?php
                                $vm = (int) ($vals[$mIdx] ?? 0);
                                $sumRange += $vm;
                                ?>
                                <td class="kpr-mono kpr-num <?= $vm >= $target ? 'kpr-cell-ok' : 'kpr-cell-miss' ?>"><?= esc($fmtInt($vm)) ?></td>
                            <?php endfor; ?>
                            <td class="kpr-mono kpr-num kpr-cell-total"><?= esc($fmtInt($sumRange)) ?></td>
                            <td class="kpr-center">
                                <span class="kpr-pill <?= $okLatest ? 'kpr-pill-ok' : 'kpr-pill-miss' ?>">
                                    <?= $okLatest ? 'Tercapai' : 'Belum Tercapai' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2">
                            Total <?= esc((string) $unitCount) ?> Kampus (Capai Target: <?= implode(' · ', $metFooterParts) ?>)
                        </td>
                        <?php for ($mIdx = 0; $mIdx < $monthCount; $mIdx++): ?>
                            <td class="kpr-mono kpr-num"><?= esc($fmtInt((int) ($mt[$mIdx] ?? 0))) ?></td>
                        <?php endfor; ?>
                        <td class="kpr-mono kpr-num"><?= esc($fmtInt($totalRange)) ?></td>
                        <td class="kpr-mono kpr-center"><?= esc((string) $metLatest) ?>/<?= esc((string) $unitCount) ?> (<?= esc($fmtPct($metLatest, max(1, $unitCount))) ?>)</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <?php
        $chartHeadline = $topCampusVal > 0
            ? (($cfg['chartHeadlinePrefix'] ?? strtoupper($key) . ': ') . ($topCampus ? preg_replace('/^(UBSI|UNM)\s+KAMPUS\s+/i', '$1 ', (string) $topCampus['name']) : '-') . ' memimpin dengan ' . $fmtInt($topCampusVal) . ' ' . $unitWord . ', sementara ' . $metLatest . '/' . $unitCount . ' kampus penuhi target ' . $mLastShort)
            : ('Belum ada realisasi ' . strtoupper($key) . ' pada periode ' . $rangeShortLabel);

        $chartSeries = [];
        for ($mIdx = 0; $mIdx < $monthCount; $mIdx++) {
            $idxCapture = $mIdx;
            $chartSeries[] = [
                'label' => (string) ($monthsList[$mIdx]['label'] ?? ('Bln ' . ($mIdx + 1))),
                'color' => $seriesPalette[$mIdx % count($seriesPalette)],
                'value' => static fn (array $r): int => (int) ($r[$key][$idxCapture] ?? 0),
            ];
        }

        $renderEditorialGroupedBarChart([
            'headline' => $chartHeadline,
            'items' => $sortedDesc,
            'series' => $chartSeries,
            'target' => $target,
            'targetLabel' => 'Target Bulanan: ' . $target,
            'caption' => 'Satuan: ' . $unitWord . ' per bulan · Menampilkan seluruh ' . $unitCount . ' kampus dalam 1 bagan mendatar (geser ke samping untuk melihat seluruh kampus). Angka di atas setiap batang menunjukkan realisasi (' . implode(', ', $monthShortList) . '); garis merah putus-putus menandai target bulanan (' . $target . ').',
        ]);
        ?>
    </section>
    <?php
};
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">

<article class="kpr-paper" id="kpiEditorialReport">
    <header class="kpr-header">
        <h1 class="kpr-h1">
            Laporan Capaian KPI 5 Strategi &amp; Aktivasi BJS &mdash; <?= esc($reportScopeTitle) ?> (<?= esc($fullRangeTitle) ?>)
        </h1>
        <p class="kpr-intro">
            Rekapitulasi lengkap <strong><?= esc((string) $unitCount) ?> unit kampus</strong> yang dipisahkan untuk setiap KPI
            beserta status <strong>Aktivasi BJS</strong> pada klaster PMB aktif (<?= esc($activePmbPeriod) ?>).
            Setiap bagian diawali tabel data per bulan (sel berwarna merah menandakan capaian di bawah target atau BJS belum aktif) diikuti bagan batang mendatar dengan angka langsung di atas setiap batang.
        </p>

        <!-- 6-Column Horizontal KPI Scorecard Strip -->
        <div class="kpr-scorecard-strip">
            <div class="kpr-scorecard-item">
                <div class="kpr-score-val"><?= esc($fmtInt((int) ($totals['octe'] ?? 0))) ?></div>
                <div class="kpr-score-lbl">OCTE (Two Event)</div>
                <div class="kpr-score-meta">Target <?= esc((string) ($targets['octe'] ?? 2)) ?>/bln &middot; <?= esc((string) ($metMonthly['octe'][$lastIdx] ?? 0)) ?>/<?= esc((string) $unitCount) ?> capai <?= esc($mLastShort) ?></div>
            </div>
            <div class="kpr-scorecard-item">
                <div class="kpr-score-val"><?= esc($fmtInt((int) ($totals['octh'] ?? 0))) ?></div>
                <div class="kpr-score-lbl">OCTH (Two Hangout)</div>
                <div class="kpr-score-meta">Target <?= esc((string) ($targets['octh'] ?? 2)) ?>/bln &middot; <?= esc((string) ($metMonthly['octh'][$lastIdx] ?? 0)) ?>/<?= esc((string) $unitCount) ?> capai <?= esc($mLastShort) ?></div>
            </div>
            <div class="kpr-scorecard-item">
                <div class="kpr-score-val"><?= esc($fmtInt($totalOcssMitra)) ?></div>
                <div class="kpr-score-lbl">OCTS / OCSS (Sixty School)</div>
                <div class="kpr-score-meta">Target <?= esc((string) ($targets['ocss'] ?? 60)) ?> &middot; <?= esc((string) $ocssMetCount) ?>/<?= esc((string) $unitCount) ?> capai &ge;60</div>
            </div>
            <div class="kpr-scorecard-item">
                <div class="kpr-score-val"><?= esc($fmtInt((int) ($totals['ocfo'] ?? 0))) ?></div>
                <div class="kpr-score-lbl">OCFO (Five OJT)</div>
                <div class="kpr-score-meta">Target <?= esc((string) ($targets['ocfo'] ?? 5)) ?>/bln &middot; <?= esc((string) ($metMonthly['ocfo'][$lastIdx] ?? 0)) ?>/<?= esc((string) $unitCount) ?> capai <?= esc($mLastShort) ?></div>
            </div>
            <div class="kpr-scorecard-item">
                <div class="kpr-score-val"><?= esc($fmtInt((int) ($totals['ocfs'] ?? 0))) ?></div>
                <div class="kpr-score-lbl">OCFS (Five Spanduk)</div>
                <div class="kpr-score-meta">Target <?= esc((string) ($targets['ocfs'] ?? 5)) ?>/bln &middot; <?= esc((string) ($metMonthly['ocfs'][$lastIdx] ?? 0)) ?>/<?= esc((string) $unitCount) ?> capai <?= esc($mLastShort) ?></div>
            </div>
            <div class="kpr-scorecard-item">
                <div class="kpr-score-val kpr-score-val-emerald"><?= esc($fmtInt($totalBjsActive)) ?></div>
                <div class="kpr-score-lbl">Aktivasi BJS</div>
                <div class="kpr-score-meta"><?= esc($fmtPct($totalBjsActive, max(1, $totalOcssMitra))) ?> dari <?= esc($fmtInt($totalOcssMitra)) ?> mitra &middot; <?= esc($fmtInt($totalMouUploaded)) ?> MoU</div>
            </div>
        </div>

        <!-- Anchor Jump Navigation -->
        <nav class="kpr-jump-nav" aria-label="Daftar Bagian KPI">
            <a href="#kpi-octe">1. OCTE (Two Event)</a>
            <a href="#kpi-octh">2. OCTH (Two Hangout)</a>
            <a href="#kpi-octs">3. OCTS / OCSS (Sixty School)</a>
            <a href="#kpi-ocfo">4. OCFO (Five OJT)</a>
            <a href="#kpi-ocfs">5. OCFS (Five Spanduk)</a>
            <a href="#kpi-bjs">6. Aktivasi BJS</a>
        </nav>
    </header>

    <main>
        <?php
        // 1. OCTE
        $renderMonthlyKpiSection([
            'id' => 'kpi-octe',
            'key' => 'octe',
            'title' => 'One Campus Two Event (OCTE) — Target ' . ($targets['octe'] ?? 2) . ' Event per Bulan',
            'unitWord' => 'event',
            'chartHeadlinePrefix' => 'OCTE: ',
        ]);

        // 2. OCTH
        $renderMonthlyKpiSection([
            'id' => 'kpi-octh',
            'key' => 'octh',
            'title' => 'One Campus Two Hangout / Open House (OCTH) — Target ' . ($targets['octh'] ?? 2) . ' Kegiatan per Bulan',
            'unitWord' => 'kegiatan',
            'chartHeadlinePrefix' => 'OCTH: ',
        ]);
        ?>

        <!-- 3. OCTS / OCSS (Sixty School) -->
        <?php
        $ocssTarget = (int) ($targets['ocss'] ?? 60);
        $ocssMt = $monthlyTotals['ocss'] ?? array_fill(0, $monthCount, 0);
        $ocssDesc = $campusesSortedAlpha;
        usort($ocssDesc, static function (array $a, array $b): int {
            $sa = (int) ($a['ocss_total'] ?? 0);
            $sb = (int) ($b['ocss_total'] ?? 0);
            if ($sb !== $sa) {
                return $sb <=> $sa;
            }
            return ((int) ($b['bjs_active'] ?? 0)) <=> ((int) ($a['bjs_active'] ?? 0));
        });
        $ocssTopStr = $topContributorsText($campusesSortedAlpha, static fn (array $c): int => (int) ($c['ocss_total'] ?? 0), 'sekolah');
        $ocssInputParts = [];
        for ($mIdx = 0; $mIdx < $monthCount; $mIdx++) {
            $ocssInputParts[] = esc((string) ($monthsList[$mIdx]['short'] ?? ('Bln ' . ($mIdx + 1)))) . ': ' . esc($fmtInt((int) ($ocssMt[$mIdx] ?? 0)));
        }
        ?>
        <section class="kpr-section" id="kpi-octs">
            <h2 class="kpr-h2">One Campus Sixty School (OCTS / OCSS) &mdash; Target <?= esc((string) $ocssTarget) ?> Sekolah Mitra</h2>
            <p class="kpr-lead">
                Pada klaster aktif (<strong><?= esc($activePmbPeriod) ?></strong>), tercatat total
                <strong><?= esc($fmtInt($totalOcssMitra)) ?> sekolah mitra</strong> dari <?= esc((string) $unitCount) ?> kampus
                (input periode <?= implode(', ', $ocssInputParts) ?>).
                Sebanyak <strong><?= esc((string) $ocssMetCount) ?> dari <?= esc((string) $unitCount) ?> kampus</strong>
                (<?= esc($fmtPct($ocssMetCount, $unitDiv)) ?>) telah mencapai target &ge; <?= esc((string) $ocssTarget) ?> sekolah,
                dengan <strong><?= esc($fmtInt($totalBjsActive)) ?> sekolah terverifikasi BJS Aktif</strong><?php if ($ocssTopStr !== ''): ?>; kontributor utama <?= esc($ocssTopStr) ?><?php endif; ?>.
            </p>

            <div class="kpr-table-wrap">
                <table class="kpr-table">
                    <thead>
                        <tr>
                            <th style="width: 44px; text-align: right;">No</th>
                            <th style="min-width: 240px;">Nama Kampus</th>
                            <?php for ($mIdx = 0; $mIdx < $monthCount; $mIdx++): ?>
                                <th class="kpr-num">Input <?= esc((string) ($monthsList[$mIdx]['short'] ?? ('Bln ' . ($mIdx + 1)))) ?></th>
                            <?php endfor; ?>
                            <th class="kpr-num">Total Mitra</th>
                            <th class="kpr-num">Verif. BJS</th>
                            <th class="kpr-center" style="width: 145px;">Status Target</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($campusesSortedAlpha as $idx => $c): ?>
                            <?php
                            $vals = $c['ocss'] ?? [];
                            $totMitra = (int) ($c['ocss_total'] ?? 0);
                            $bjsAct = (int) ($c['bjs_active'] ?? 0);
                            $okTarget = $totMitra >= $ocssTarget;
                            ?>
                            <tr>
                                <td class="kpr-mono kpr-num kpr-muted"><?= esc((string) ($idx + 1)) ?></td>
                                <td class="kpr-campus-cell"><?= esc((string) ($c['name'] ?? '-')) ?></td>
                                <?php for ($mIdx = 0; $mIdx < $monthCount; $mIdx++): ?>
                                    <?php $vi = (int) ($vals[$mIdx] ?? 0); ?>
                                    <td class="kpr-mono kpr-num <?= ($mIdx === $lastIdx) ? ($okTarget ? 'kpr-cell-ok' : 'kpr-cell-miss') : '' ?>"><?= esc($fmtInt($vi)) ?></td>
                                <?php endfor; ?>
                                <td class="kpr-mono kpr-num <?= $okTarget ? 'kpr-cell-ok' : 'kpr-cell-miss' ?>"><?= esc($fmtInt($totMitra)) ?></td>
                                <td class="kpr-mono kpr-num <?= $bjsAct > 0 ? 'kpr-cell-ok' : 'kpr-cell-miss' ?>"><?= esc($fmtInt($bjsAct)) ?></td>
                                <td class="kpr-center">
                                    <span class="kpr-pill <?= $okTarget ? 'kpr-pill-ok' : 'kpr-pill-miss' ?>">
                                        <?= $okTarget ? 'Tercapai' : 'Belum Tercapai' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2">
                                Total <?= esc((string) $unitCount) ?> Kampus (Capai Target &ge;<?= esc((string) $ocssTarget) ?>: <?= esc((string) $ocssMetCount) ?>/<?= esc((string) $unitCount) ?> &middot; BJS Aktif: <?= esc($fmtInt($totalBjsActive)) ?>/<?= esc($fmtInt($totalOcssMitra)) ?>)
                            </td>
                            <?php for ($mIdx = 0; $mIdx < $monthCount; $mIdx++): ?>
                                <td class="kpr-mono kpr-num"><?= esc($fmtInt((int) ($ocssMt[$mIdx] ?? 0))) ?></td>
                            <?php endfor; ?>
                            <td class="kpr-mono kpr-num"><?= esc($fmtInt($totalOcssMitra)) ?></td>
                            <td class="kpr-mono kpr-num"><?= esc($fmtInt($totalBjsActive)) ?></td>
                            <td class="kpr-mono kpr-center"><?= esc((string) $ocssMetCount) ?>/<?= esc((string) $unitCount) ?> (<?= esc($fmtPct($ocssMetCount, $unitDiv)) ?>)</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <?php
            $renderEditorialGroupedBarChart([
                'headline' => 'Sebanyak ' . $fmtInt($totalOcssMitra) . ' sekolah mitra tercatat di klaster aktif, dengan ' . $fmtInt($totalBjsActive) . ' sekolah telah berstatus BJS Aktif',
                'items' => $ocssDesc,
                'series' => [
                    ['label' => 'Total Sekolah Mitra (Klaster Aktif)', 'color' => '#1D56D8', 'value' => static fn (array $r): int => (int) ($r['ocss_total'] ?? 0)],
                    ['label' => 'Diverifikasi BJS (Aktif)', 'color' => '#0A7E5C', 'value' => static fn (array $r): int => (int) ($r['bjs_active'] ?? 0)],
                ],
                'target' => $ocssTarget,
                'targetLabel' => 'Target: ' . $ocssTarget,
                'caption' => 'Satuan: jumlah sekolah mitra · Menampilkan seluruh ' . $unitCount . ' kampus dalam 1 bagan mendatar (geser ke samping untuk melihat seluruh kampus). Angka di atas setiap batang menunjukkan total sekolah diinput dan terverifikasi BJS aktif; garis merah putus-putus menandai target (' . $ocssTarget . ').',
            ]);
            ?>
        </section>

        <?php
        // 4. OCFO
        $renderMonthlyKpiSection([
            'id' => 'kpi-ocfo',
            'key' => 'ocfo',
            'title' => 'One Campus Five OJT (OCFO) — Target ' . ($targets['ocfo'] ?? 5) . ' Peserta OJT Aktif per Bulan',
            'unitWord' => 'peserta OJT',
            'chartHeadlinePrefix' => 'OCFO: ',
        ]);

        // 5. OCFS
        $renderMonthlyKpiSection([
            'id' => 'kpi-ocfs',
            'key' => 'ocfs',
            'title' => 'One Campus Five Spanduk (OCFS) — Target ' . ($targets['ocfs'] ?? 5) . ' Spanduk per Bulan',
            'unitWord' => 'spanduk',
            'chartHeadlinePrefix' => 'OCFS: ',
        ]);
        ?>

        <!-- 6. AKTIVASI BJS (BEASISWA JALUR SEKOLAH) -->
        <?php
        $bjsDesc = $campusesSortedAlpha;
        usort($bjsDesc, static function (array $a, array $b): int {
            $ba = (int) ($a['bjs_active'] ?? 0);
            $bb = (int) ($b['bjs_active'] ?? 0);
            if ($bb !== $ba) {
                return $bb <=> $ba;
            }
            $ma = (int) ($a['mou_uploaded'] ?? 0);
            $mb = (int) ($b['mou_uploaded'] ?? 0);
            if ($mb !== $ma) {
                return $mb <=> $ma;
            }
            return ((int) ($b['ocss_total'] ?? 0)) <=> ((int) ($a['ocss_total'] ?? 0));
        });
        $bjsTopStr = $topContributorsText($campusesSortedAlpha, static fn (array $c): int => (int) ($c['bjs_active'] ?? 0), 'BJS Aktif');
        $bjsRatioAll = $fmtPct($totalBjsActive, max(1, $totalOcssMitra));
        $mouRatioAll = $fmtPct($totalMouUploaded, max(1, $totalOcssMitra));
        ?>
        <section class="kpr-section" id="kpi-bjs">
            <h2 class="kpr-h2">Aktivasi BJS (Beasiswa Jalur Sekolah) &mdash; Monitoring Verifikasi MoU &amp; Keaktifan Mitra</h2>
            <p class="kpr-lead">
                Dari total <strong><?= esc($fmtInt($totalOcssMitra)) ?> sekolah mitra</strong> pada klaster PMB aktif (<?= esc($activePmbPeriod) ?>),
                sebanyak <strong><?= esc($fmtInt($totalMouUploaded)) ?> sekolah (<?= esc($mouRatioAll) ?>)</strong> telah mengunggah dokumen MoU,
                dan <strong><?= esc($fmtInt($totalBjsActive)) ?> sekolah (<?= esc($bjsRatioAll) ?>)</strong> resmi berstatus <strong>BJS Aktif</strong>
                (<?= esc((string) $bjsAnyCampusCount) ?> dari <?= esc((string) $unitCount) ?> kampus memiliki minimal 1 BJS aktif).
                Masih terdapat <strong><?= esc($fmtInt($totalBjsPendingReview)) ?> sekolah</strong> menunggu verifikasi / sudah direvisi,
                <strong><?= esc($fmtInt($totalBjsRevision)) ?> sekolah</strong> berstatus <em>Perlu Revisi</em>, dan
                <strong><?= esc($fmtInt($totalNoMou)) ?> sekolah</strong> belum unggah MoU<?php if ($bjsTopStr !== ''): ?>; aktivasi tertinggi oleh <?= esc($bjsTopStr) ?><?php endif; ?>.
            </p>

            <div class="kpr-table-wrap">
                <table class="kpr-table">
                    <thead>
                        <tr>
                            <th style="width: 44px; text-align: right;">No</th>
                            <th style="min-width: 240px;">Nama Kampus</th>
                            <th class="kpr-num">Total Mitra</th>
                            <th class="kpr-num">MoU Terupload</th>
                            <th class="kpr-num">Menunggu / Direvisi</th>
                            <th class="kpr-num">Perlu Revisi</th>
                            <th class="kpr-num">BJS Aktif</th>
                            <th class="kpr-center" style="width: 170px;">Status Aktivasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($campusesSortedAlpha as $idx => $c): ?>
                            <?php
                            $totMitra = (int) ($c['ocss_total'] ?? 0);
                            $mouUp = (int) ($c['mou_uploaded'] ?? 0);
                            $pendVerif = (int) ($c['bjs_waiting'] ?? 0) + (int) ($c['bjs_revised'] ?? 0);
                            $needRev = (int) ($c['bjs_revision'] ?? 0);
                            $bjsAct = (int) ($c['bjs_active'] ?? 0);
                            $actPct = $totMitra > 0 ? round(($bjsAct / $totMitra) * 100, 1) : 0.0;

                            if ($bjsAct > 0 && $needRev === 0) {
                                $pillClass = 'kpr-pill-ok';
                                $pillText = 'Aktif (' . number_format($actPct, 1, '.', '') . '%)';
                            } elseif ($bjsAct > 0 && $needRev > 0) {
                                $pillClass = 'kpr-pill-warn';
                                $pillText = 'Parsial · ' . $needRev . ' Revisi';
                            } elseif ($needRev > 0) {
                                $pillClass = 'kpr-pill-miss';
                                $pillText = 'Perlu Revisi (' . $needRev . ')';
                            } elseif ($pendVerif > 0) {
                                $pillClass = 'kpr-pill-warn';
                                $pillText = 'Proses Verif. (' . $pendVerif . ')';
                            } else {
                                $pillClass = 'kpr-pill-miss';
                                $pillText = 'Belum Aktif';
                            }
                            ?>
                            <tr>
                                <td class="kpr-mono kpr-num kpr-muted"><?= esc((string) ($idx + 1)) ?></td>
                                <td class="kpr-campus-cell"><?= esc((string) ($c['name'] ?? '-')) ?></td>
                                <td class="kpr-mono kpr-num <?= $totMitra > 0 ? '' : 'kpr-cell-miss' ?>"><?= esc($fmtInt($totMitra)) ?></td>
                                <td class="kpr-mono kpr-num <?= $mouUp > 0 ? 'kpr-cell-ok' : 'kpr-cell-miss' ?>"><?= esc($fmtInt($mouUp)) ?></td>
                                <td class="kpr-mono kpr-num <?= $pendVerif > 0 ? 'kpr-cell-warn' : 'kpr-muted' ?>"><?= esc($fmtInt($pendVerif)) ?></td>
                                <td class="kpr-mono kpr-num <?= $needRev > 0 ? 'kpr-cell-miss' : 'kpr-muted' ?>"><?= esc($fmtInt($needRev)) ?></td>
                                <td class="kpr-mono kpr-num <?= $bjsAct > 0 ? 'kpr-cell-ok' : 'kpr-cell-miss' ?>"><?= esc($fmtInt($bjsAct)) ?></td>
                                <td class="kpr-center">
                                    <span class="kpr-pill <?= esc($pillClass, 'attr') ?>"><?= esc($pillText) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2">
                                Total <?= esc((string) $unitCount) ?> Kampus (Punya BJS Aktif: <?= esc((string) $bjsAnyCampusCount) ?>/<?= esc((string) $unitCount) ?> &middot; Rasio Aktivasi: <?= esc($bjsRatioAll) ?>)
                            </td>
                            <td class="kpr-mono kpr-num"><?= esc($fmtInt($totalOcssMitra)) ?></td>
                            <td class="kpr-mono kpr-num"><?= esc($fmtInt($totalMouUploaded)) ?></td>
                            <td class="kpr-mono kpr-num"><?= esc($fmtInt($totalBjsPendingReview)) ?></td>
                            <td class="kpr-mono kpr-num"><?= esc($fmtInt($totalBjsRevision)) ?></td>
                            <td class="kpr-mono kpr-num"><?= esc($fmtInt($totalBjsActive)) ?></td>
                            <td class="kpr-mono kpr-center"><?= esc($fmtInt($totalBjsActive)) ?>/<?= esc($fmtInt($totalOcssMitra)) ?> (<?= esc($bjsRatioAll) ?>)</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <?php
            $renderEditorialGroupedBarChart([
                'headline' => 'Pipeline Aktivasi BJS: ' . $fmtInt($totalOcssMitra) . ' Mitra → ' . $fmtInt($totalMouUploaded) . ' MoU Terupload → ' . $fmtInt($totalBjsActive) . ' BJS Aktif (' . $bjsRatioAll . ')',
                'items' => $bjsDesc,
                'series' => [
                    ['label' => 'Total Sekolah Mitra', 'color' => '#1D56D8', 'value' => static fn (array $r): int => (int) ($r['ocss_total'] ?? 0)],
                    ['label' => 'MoU Terupload', 'color' => '#D47316', 'value' => static fn (array $r): int => (int) ($r['mou_uploaded'] ?? 0)],
                    ['label' => 'BJS Aktif Terverifikasi', 'color' => '#0A7E5C', 'value' => static fn (array $r): int => (int) ($r['bjs_active'] ?? 0)],
                ],
                'target' => null,
                'targetLabel' => '',
                'caption' => 'Satuan: jumlah sekolah · Diurutkan dari kampus dengan BJS Aktif terbanyak. Menampilkan pipeline aktivasi BJS seluruh ' . $unitCount . ' kampus secara mendatar (geser ke samping untuk melihat seluruh kampus).',
            ]);
            ?>
        </section>
    </main>

    <footer class="kpr-footer">
        <h2 class="kpr-h2">Sumber Data</h2>
        <ol class="kpr-source-list">
            <li><code>events</code> (Program One Campus Two Event &amp; Two Hangout) &mdash; Rekapitulasi event disetujui/berjalan untuk <?= esc((string) $unitCount) ?> unit kampus periode <?= esc($fullRangeTitle) ?>.</li>
            <li><code>one_campus_school_reports</code> (Sixty School &amp; Aktivasi BJS) &mdash; Data detail sekolah mitra, unggahan dokumen MoU, dan status verifikasi BJS pada klaster aktif (<code><?= esc($activePmbPeriod) ?></code>).</li>
            <li><code>one_campus_ojt_reports</code> (One Campus Five OJT) &mdash; Catatan peserta OJT aktif per bulan pada periode <?= esc($fullRangeTitle) ?>.</li>
            <li><code>one_campus_banner_reports</code> (One Campus Five Spanduk) &mdash; Data pemasangan spanduk terverifikasi berdasarkan tanggal pasang (<code>installed_at</code>).</li>
            <li>Laporan diperbarui langsung (<em>real-time</em>) dari database EventHub pada <code><?= esc(date('d M Y H:i')) ?> WIB</code>.</li>
        </ol>
    </footer>
</article>

<style>
.kpr-paper {
    background: #FFFFFF;
    color: #0F172A;
    font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    padding: 32px 36px 42px;
    border-radius: 12px;
    border: 1px solid #E2E8F0;
    line-height: 1.55;
}

.kpr-header {
    padding-bottom: 18px;
    border-bottom: 2px solid #0F172A;
    margin-bottom: 28px;
}

.kpr-h1 {
    margin: 0 0 12px 0;
    font-size: clamp(24px, 2.5vw, 38px);
    font-weight: 800;
    letter-spacing: -0.02em;
    line-height: 1.15;
    color: #0F172A;
}

.kpr-intro {
    margin: 0 0 22px 0;
    max-width: 78ch;
    font-size: 14.5px;
    line-height: 1.6;
    color: #334155;
}

.kpr-scorecard-strip {
    display: grid;
    grid-template-columns: repeat(6, minmax(140px, 1fr));
    gap: 18px;
    padding: 16px 0;
    border-top: 1px solid #E2E8F0;
    border-bottom: 1px solid #E2E8F0;
}

.kpr-scorecard-item {
    min-width: 0;
}

.kpr-score-val {
    font-size: clamp(24px, 2vw, 30px);
    font-weight: 800;
    line-height: 1.1;
    color: #1D4ED8;
    margin-bottom: 4px;
    font-variant-numeric: tabular-nums;
}

.kpr-score-val-emerald {
    color: #047857;
}

.kpr-score-lbl {
    font-size: 12.5px;
    font-weight: 700;
    color: #0F172A;
    margin-bottom: 2px;
}

.kpr-score-meta {
    font-size: 11.5px;
    color: #64748B;
}

.kpr-jump-nav {
    display: flex;
    flex-wrap: wrap;
    gap: 18px;
    padding: 14px 0 4px;
    border-bottom: 1px solid #CBD5E1;
}

.kpr-jump-nav a {
    color: #1D4ED8;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
}

.kpr-jump-nav a:hover {
    text-decoration: underline;
}

.kpr-section {
    padding-top: 24px;
    margin-top: 34px;
    border-top: 2px solid #0F172A;
}

.kpr-section:first-child {
    margin-top: 0;
    padding-top: 4px;
    border-top: none;
}

.kpr-h2 {
    margin: 0 0 10px 0;
    font-size: clamp(19px, 1.7vw, 24px);
    font-weight: 800;
    letter-spacing: -0.015em;
    color: #0F172A;
}

.kpr-lead {
    margin: 0 0 18px 0;
    max-width: 78ch;
    font-size: 14px;
    line-height: 1.62;
    color: #334155;
}

.kpr-table-wrap {
    width: 100%;
    overflow-x: auto;
    margin-bottom: 24px;
}

.kpr-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
    color: #0F172A;
}

.kpr-table thead th {
    padding: 9px 12px;
    text-align: left;
    font-size: 12px;
    font-weight: 700;
    color: #334155;
    border-top: 1px solid #CBD5E1;
    border-bottom: 2px solid #0F172A;
    white-space: nowrap;
}

.kpr-table thead th.kpr-num {
    text-align: right;
}

.kpr-table thead th.kpr-center {
    text-align: center;
}

.kpr-table tbody td {
    padding: 8px 12px;
    border-bottom: 1px solid #E5E7EB;
    vertical-align: middle;
}

.kpr-table tbody tr:hover td:not(.kpr-cell-miss) {
    background: #F8FAFC;
}

.kpr-table tfoot td {
    padding: 10px 12px;
    font-weight: 700;
    color: #0F172A;
    border-top: 1.5px solid #0F172A;
    border-bottom: 1.5px solid #0F172A;
    background: #FFFFFF;
}

.kpr-mono,
.kpr-mono-svg {
    font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-variant-numeric: tabular-nums;
}

.kpr-num {
    text-align: right;
    white-space: nowrap;
}

.kpr-center {
    text-align: center;
    white-space: nowrap;
}

.kpr-campus-cell {
    font-weight: 500;
    color: #0F172A;
    white-space: nowrap;
}

.kpr-muted {
    color: #64748B;
}

.kpr-cell-ok {
    color: #047857;
    font-weight: 700;
}

.kpr-cell-warn {
    color: #B45309;
    font-weight: 700;
}

.kpr-cell-total {
    color: #1D4ED8;
    font-weight: 700;
}

.kpr-cell-miss {
    background: #991B1B !important;
    color: #FFFFFF !important;
    font-weight: 700;
}

.kpr-pill {
    display: inline-block;
    padding: 2px 10px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    line-height: 1.45;
}

.kpr-pill-ok {
    background: #F0FDF4;
    color: #047857;
    border: 1px solid #86EFAC;
}

.kpr-pill-warn {
    background: #FFFBEB;
    color: #B45309;
    border: 1px solid #FCD34D;
}

.kpr-pill-miss {
    background: #991B1B;
    color: #FFFFFF;
    border: 1px solid #991B1B;
}

.kpr-chart-block {
    margin-top: 8px;
}

.kpr-chart-headline {
    margin: 0 0 10px 0;
    font-size: 16px;
    font-weight: 700;
    color: #0F172A;
}

.kpr-chart-legend {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 18px;
    margin-bottom: 10px;
    font-size: 12px;
    font-weight: 600;
    color: #334155;
}

.kpr-legend-item {
    display: inline-flex;
    align-items: center;
    gap: 7px;
}

.kpr-legend-swatch {
    width: 11px;
    height: 11px;
    border-radius: 2px;
    display: inline-block;
}

.kpr-legend-dash {
    width: 22px;
    height: 0;
    border-top: 2px dashed #991B1B;
    display: inline-block;
}

.kpr-chart-scroll {
    width: 100%;
    overflow-x: auto;
    padding-bottom: 6px;
}

.kpr-chart-caption {
    margin: 6px 0 0 0;
    font-size: 11.5px;
    color: #64748B;
}

.kpr-footer {
    margin-top: 38px;
    padding-top: 24px;
    border-top: 2px solid #0F172A;
}

.kpr-source-list {
    margin: 10px 0 0 18px;
    padding: 0;
    font-size: 13px;
    line-height: 1.85;
    color: #334155;
}

.kpr-source-list code {
    font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 12px;
    background: #F1F5F9;
    padding: 1px 6px;
    border-radius: 4px;
    color: #0F172A;
}

@media (max-width: 1180px) {
    .kpr-scorecard-strip {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 680px) {
    .kpr-paper {
        padding: 20px 16px;
    }
    .kpr-scorecard-strip {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media print {
    .sidebar,
    .navbar-header,
    .kpr-controls-panel,
    .kpr-jump-nav {
        display: none !important;
    }
    .dashboard-main,
    .dashboard-main-body {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
    }
    .kpr-paper {
        border: none !important;
        padding: 0 !important;
    }
    .kpr-cell-miss,
    .kpr-pill-miss {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}
</style>
