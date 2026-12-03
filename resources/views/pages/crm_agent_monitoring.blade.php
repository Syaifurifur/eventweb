<?php
$agentMonitoring = $agentMonitoring ?? [];
$autoAssignHistory = $autoAssignHistory ?? [];
$availablePmbPeriods = $availablePmbPeriods ?? [];
$selectedPmbPeriod = $selectedPmbPeriod ?? 'all';
$currentUser = $crmUser ?? [];
$isAdmin = $isAdmin ?? false;
$canRebalance = ! empty($canRebalance);
$rebalanceSummary = session('rebalance_summary');
$monitoringReturnUrl = site_url('crm/monitoring' . ($selectedPmbPeriod !== '' ? '?pmb_period=' . urlencode($selectedPmbPeriod) : ''));
$scopeText = $isAdmin
    ? (($campusScope ?? null) !== null ? 'Kampus pelaksana sesuai akun (Kepala Kampus)' : 'Semua kampus (Admin)')
    : 'Data agent yang sedang login';
$summary = [
    'agents' => count($agentMonitoring),
    'assigned' => array_sum(array_map(static fn (array $row): int => (int) ($row['assigned'] ?? 0), $agentMonitoring)),
    'auto_assigned' => array_sum(array_map(static fn (array $row): int => (int) ($row['auto_assigned'] ?? 0), $agentMonitoring)),
    'followed_up' => array_sum(array_map(static fn (array $row): int => (int) ($row['followed_up'] ?? 0), $agentMonitoring)),
    'interested' => array_sum(array_map(static fn (array $row): int => (int) ($row['interested'] ?? 0), $agentMonitoring)),
];
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<x-head :title="$title ?? 'Monitoring Agent'" />
<body class="crm-page dark:bg-neutral-800 bg-neutral-100 dark:text-white">
    @include('components.crm_topbar', ['crmActivePage' => 'monitoring', 'currentUser' => $currentUser, 'isAdmin' => $isAdmin])

    <main class="crm-content">
        <?php if (session('success')): ?>
            <div class="alert success"><?= esc(session('success')) ?></div>
        <?php endif; ?>
        <?php if (session('error')): ?>
            <div class="alert error"><?= esc(session('error')) ?></div>
        <?php endif; ?>

        <?php if ($canRebalance && is_array($rebalanceSummary) && ! empty($rebalanceSummary['items'])): ?>
            <section style="background:linear-gradient(135deg, #eef2ff 0%, #f0f9ff 100%); border:1px solid #93c5fd; border-radius:14px; padding:16px 18px; margin-bottom:18px;" aria-label="Ringkasan Hasil Bagi Rata Ulang">
                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
                    <strong style="font-size:15px; color:#1e3a8a;">
                        🔄 Hasil Bagi Rata Ulang (Rebalance): <?= esc((string) ($rebalanceSummary['total_moved'] ?? 0)) ?> Data Fresh Dipindahkan
                    </strong>
                    <span style="font-size:12px; color:#1d4ed8;">
                        <?= esc((string) ($rebalanceSummary['locked_protected'] ?? 0)) ?> data yang sudah di-follow-up tetap aman
                    </span>
                </div>
                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(220px, 1fr)); gap:10px;">
                    <?php foreach ($rebalanceSummary['items'] as $rebItem): ?>
                        <div style="background:#ffffff; border:1px solid #bfdbfe; border-radius:10px; padding:10px 12px;">
                            <strong style="display:block; font-size:13px; color:#0f172a;"><?= esc($rebItem['agent_name'] ?? 'Agent') ?></strong>
                            <small style="display:block; font-size:11px; color:#64748b;"><?= esc($rebItem['campus_name'] ?? '-') ?></small>
                            <div style="margin-top:4px; font-size:12px; color:#1e293b;">
                                <?= esc((string) ($rebItem['before'] ?? 0)) ?> &rarr; <strong><?= esc((string) ($rebItem['after'] ?? 0)) ?> data</strong>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <section class="crm-monitor-hero">
            <div>
                <span>Monitoring Agent &amp; Distribusi Data</span>
                <h1>Grading Follow Up &amp; Auto Assign</h1>
                <p><?= esc($scopeText) ?></p>
            </div>
            <div class="crm-monitor-summary">
                <span><b><?= esc((string) $summary['agents']) ?></b> Agent</span>
                <span><b><?= esc((string) $summary['assigned']) ?></b> Total Data</span>
                <span><b><?= esc((string) $summary['auto_assigned']) ?></b> Auto Assign</span>
                <span><b><?= esc((string) $summary['followed_up']) ?></b> Follow up</span>
                <span><b><?= esc((string) $summary['interested']) ?></b> Minat</span>
            </div>
        </section>

        <?php if ($availablePmbPeriods !== [] || $canRebalance): ?>
            <div style="background: var(--surface, #ffffff); border: 1px solid var(--line, #e2e8f0); border-radius: 12px; padding: 12px 16px; margin-bottom: 18px; display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <span style="font-size:13px; font-weight:700; color:var(--ink, #1e293b);">🎯 Klaster Masa PMB:</span>
                    <a href="<?= site_url('crm/monitoring?pmb_period=all') ?>" class="<?= $selectedPmbPeriod === 'all' ? 'primary-button compact-button' : 'ghost-button compact-button' ?>">
                        Semua Klaster PMB
                    </a>
                    <?php foreach ($availablePmbPeriods as $pKey => $pLabel): ?>
                        <a href="<?= site_url('crm/monitoring?pmb_period=' . urlencode($pKey)) ?>" class="<?= $selectedPmbPeriod === $pKey ? 'primary-button compact-button' : 'ghost-button compact-button' ?>">
                            <?= esc($pLabel) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php if ($canRebalance): ?>
                    <form action="<?= site_url('crm/leads/rebalance') ?>" method="post" class="inline-form" onsubmit="return confirm('Khusus Superadmin &amp; Kepala Kampus: Bagi rata ulang data antar agent aktif pada klaster PMB ini?\n\nHanya data FRESH (Tahap 1 &amp; belum di-follow-up) yang dipindahkan agar progres agent lain tetap aman.');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="pmb_period" value="<?= esc($selectedPmbPeriod, 'attr') ?>">
                        <input type="hidden" name="return_url" value="<?= esc($monitoringReturnUrl, 'attr') ?>">
                        <button type="submit" class="primary-button compact-button" style="background:#4f46e5; border-color:#4f46e5; font-weight:700;">
                            🔄 Bagi Rata Ulang (Rebalance)
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <section class="crm-monitor-report">
            <div class="crm-agent-monitor-header">
                <div>
                    <span>Laporan Agent &amp; Distribusi</span>
                    <h2>Performa &amp; Jumlah Data Ter-share per Agent</h2>
                </div>
                <small>Menampilkan jumlah data hasil Auto Assign, assign manual, total data ter-share, dan grade performa follow-up.</small>
            </div>

            <div class="crm-monitor-table-wrap">
                <table class="crm-monitor-table">
                    <thead>
                        <tr>
                            <th>Agent</th>
                            <th>Kampus</th>
                            <th>Total Data</th>
                            <th>Dari Auto Assign</th>
                            <th>Manual</th>
                            <th>Follow Up</th>
                            <th>Tahap 2</th>
                            <th>Tahap 3</th>
                            <th>Closing</th>
                            <th>Minat</th>
                            <th>Ragu</th>
                            <th>Menolak</th>
                            <th>Tidak Respon</th>
                            <th>Konversi</th>
                            <th>Skor</th>
                            <th>Grade</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($agentMonitoring as $row): ?>
                            <tr>
                                <td><strong><?= esc($row['name']) ?></strong></td>
                                <td><?= esc($row['campus'] !== '' ? $row['campus'] : '-') ?></td>
                                <td><strong><?= esc((string) $row['assigned']) ?></strong></td>
                                <td>
                                    <span style="display:inline-block; padding:2px 8px; border-radius:999px; background:#ecfdf5; color:#047857; font-weight:800; border:1px solid #a7f3d0;">
                                        <?= esc((string) ($row['auto_assigned'] ?? 0)) ?>
                                    </span>
                                </td>
                                <td><?= esc((string) ($row['manual_assigned'] ?? 0)) ?></td>
                                <td>
                                    <?= esc((string) $row['followed_up']) ?>
                                    <small><?= esc((string) $row['follow_up_rate']) ?>%</small>
                                </td>
                                <td><?= esc((string) $row['stage2']) ?></td>
                                <td><?= esc((string) $row['stage3']) ?></td>
                                <td><?= esc((string) $row['closing']) ?></td>
                                <td><?= esc((string) $row['interested']) ?></td>
                                <td><?= esc((string) $row['hesitant']) ?></td>
                                <td><?= esc((string) $row['rejected']) ?></td>
                                <td><?= esc((string) $row['no_response']) ?></td>
                                <td><?= esc((string) $row['conversion_rate']) ?>%</td>
                                <td><strong><?= esc((string) $row['score']) ?></strong></td>
                                <td><span class="crm-grade-pill compact <?= esc($row['grade_class']) ?>"><?= esc($row['grade']) ?></span></td>
                                <td><?= esc($row['status']) ?></td>
                                <td>
                                    <a class="ghost-button compact-button" href="<?= site_url('crm?agent_id=' . urlencode((string) $row['id']) . '&pmb_period=' . urlencode($selectedPmbPeriod)) ?>" style="font-size:11.5px; padding:4px 9px; white-space:nowrap;">
                                        Lihat Data &rarr;
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($agentMonitoring === []): ?>
                            <tr>
                                <td colspan="18" class="crm-empty">Belum ada agent aktif untuk dimonitor.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if ($isAdmin): ?>
            <section class="crm-monitor-report" id="riwayat-auto-assign" style="margin-top:20px;">
                <div class="crm-agent-monitor-header">
                    <div>
                        <span>Log Pembagian Rata</span>
                        <h2>Riwayat Pembagian Auto Assign</h2>
                    </div>
                    <small>Menampilkan riwayat pembagian otomatis oleh Admin/Kepala Kampus beserta jumlah data yang diterima tiap agent.</small>
                </div>

                <?php if ($autoAssignHistory === []): ?>
                    <p style="margin:12px 0 0; color:#64748b; font-size:13px;">Belum ada riwayat pembagian Auto Assign pada cakupan dan klaster PMB ini.</p>
                <?php else: ?>
                    <div style="display:grid; gap:12px; margin-top:12px;">
                        <?php foreach ($autoAssignHistory as $history): ?>
                            <article style="background:var(--surface, #ffffff); border:1px solid var(--line, #e2e8f0); border-radius:10px; padding:14px 16px;">
                                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                                    <div>
                                        <?php $isRebalanceLog = (($history['action'] ?? 'auto_assign') === 'rebalance'); ?>
                                        <span style="display:inline-block; margin-right:6px; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:800; <?= $isRebalanceLog ? 'background:#eef2ff; color:#4338ca; border:1px solid #c7d2fe;' : 'background:#ecfdf5; color:#047857; border:1px solid #a7f3d0;' ?>">
                                            <?= $isRebalanceLog ? '🔄 Bagi Rata Ulang' : '⚖️ Auto Assign' ?>
                                        </span>
                                        <strong style="font-size:13.5px; color:var(--ink, #0f172a);">
                                            <?= esc(! empty($history['timestamp']) ? date('d M Y, H.i', strtotime((string) $history['timestamp'])) : '-') ?>
                                        </strong>
                                        <span style="font-size:12.5px; color:#64748b; margin-left:8px;">
                                            Dibagikan oleh: <strong><?= esc($history['actor_name'] ?? 'Admin CRM') ?></strong>
                                        </span>
                                    </div>
                                    <span style="display:inline-block; padding:3px 10px; border-radius:999px; background:#eff6ff; color:#1d4ed8; font-size:12px; font-weight:800; border:1px solid #bfdbfe;">
                                        Total Ter-share: <?= esc((string) ($history['total_shared'] ?? 0)) ?> Data (<?= esc((string) count($history['agents'] ?? [])) ?> Agent)
                                    </span>
                                </div>
                                <div style="display:flex; flex-wrap:wrap; gap:8px;">
                                    <?php foreach ($history['agents'] ?? [] as $item): ?>
                                        <a href="<?= site_url('crm?agent_id=' . urlencode((string) ($item['agent_id'] ?? 0)) . '&pmb_period=' . urlencode($selectedPmbPeriod)) ?>"
                                           style="display:inline-flex; align-items:center; gap:6px; padding:5px 10px; border-radius:8px; background:#f8fafc; border:1px solid #cbd5e1; text-decoration:none; color:#0f172a; font-size:12px;">
                                            <strong><?= esc($item['agent_name'] ?? 'Agent') ?></strong>
                                            <?php if (! empty($item['campus_name'])): ?>
                                                <small style="color:#64748b;">(<?= esc($item['campus_name']) ?>)</small>
                                            <?php endif; ?>
                                            <span style="padding:1px 7px; border-radius:999px; background:#dcfce7; color:#166534; font-weight:800;">
                                                <?= esc((string) ($item['count'] ?? 0)) ?> data
                                            </span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>
    <x-script />
</body>
</html>
