<?php
$crmUser = $crmUser ?? (session('crmUser') ?? []);
$users = $users ?? [];
$campuses = $campuses ?? [];
$campusScope = $campusScope ?? null;
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<x-head :title="$title ?? 'Manajemen User CRM'" />
<body class="crm-page dark:bg-neutral-800 bg-neutral-100 dark:text-white">
    @include('components.crm_topbar', ['crmActivePage' => 'users', 'currentUser' => $crmUser, 'isAdmin' => true])

    <main class="crm-content" style="max-width: 1260px; margin: 0 auto;">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:18px;">
            <div>
                <h1 style="margin:0; font-size:22px; font-weight:800; color:var(--ink, #0f172a);">👥 Manajemen User CRM</h1>
                <p style="margin:4px 0 0; font-size:13px; color:#64748b;">Kelola akun Admin CRM dan Agent Follow-Up WhatsApp yang memiliki akses ke CRM Workspace.</p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a class="ghost-button compact-button" href="<?= site_url('crm/monitoring') ?>">📊 Monitoring Agent</a>
                <a class="primary-button compact-button" href="<?= site_url('crm') ?>">&larr; Kembali ke Data Siswa CRM</a>
            </div>
        </div>

        <?php if (session('success')): ?>
            <div class="alert success"><?= esc(session('success')) ?></div>
        <?php endif; ?>
        <?php if (session('error')): ?>
            <div class="alert error"><?= esc(session('error')) ?></div>
        <?php endif; ?>

        <div style="display:grid; grid-template-columns: minmax(300px, 370px) minmax(0, 1fr); gap:20px; align-items:start;">
            <section class="crm-side-card" style="box-shadow:0 4px 16px rgba(15,23,42,0.06);">
                <h2>+ Tambah User CRM Baru</h2>
                <form action="<?= site_url('crm/users') ?>" method="post" class="crm-upload-form">
                    <?= csrf_field() ?>
                    <label>
                        Username
                        <input class="control" type="text" name="username" value="<?= esc(old('username') ?? '') ?>" placeholder="contoh: agent_bekasi" required>
                    </label>
                    <label>
                        Nama Lengkap
                        <input class="control" type="text" name="full_name" value="<?= esc(old('full_name') ?? '') ?>" placeholder="Nama lengkap agent/admin" required>
                    </label>
                    <label>
                        Role CRM
                        <select class="control" name="role">
                            <option value="Agent" <?= old('role') === 'Agent' ? 'selected' : '' ?>>Agent</option>
                            <option value="Admin" <?= old('role') === 'Admin' ? 'selected' : '' ?>>Admin</option>
                        </select>
                    </label>
                    <?php if ($campusScope === null): ?>
                        <label>
                            Kampus Agent (Opsional)
                            <select class="control" name="campus_id">
                                <option value="">Semua Kampus (Global)</option>
                                <?php foreach ($campuses as $campus): ?>
                                    <option value="<?= esc((string) $campus['id'], 'attr') ?>" <?= (string) old('campus_id') === (string) $campus['id'] ? 'selected' : '' ?>>
                                        <?= esc($campus['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                    <label>
                        Status
                        <select class="control" name="status">
                            <option value="Active" <?= old('status') === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= old('status') === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </label>
                    <label>
                        Password Awal (min. 6 karakter)
                        <input class="control" type="password" name="password" required minlength="6" placeholder="Minimal 6 karakter">
                    </label>
                    <button class="crm-upload-button" type="submit" style="padding:10px 16px;">Simpan User CRM</button>
                </form>
            </section>

            <section class="crm-board" style="box-shadow:0 4px 16px rgba(15,23,42,0.06);">
                <div class="crm-board-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                    <h2>Daftar Akun CRM (<?= esc((string) count($users)) ?>)</h2>
                    <input type="search" id="crm-user-search" class="control" style="max-width:260px; background:#fff; color:#111827;" placeholder="Cari nama, username, role, kampus...">
                </div>
                <div class="crm-table-wrap">
                    <table class="crm-table" style="min-width:680px;">
                        <thead>
                            <tr>
                                <th>Nama &amp; Username</th>
                                <th>Role</th>
                                <th>Kampus</th>
                                <th>Status</th>
                                <th>Terakhir Login</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($users === []): ?>
                                <tr>
                                    <td colspan="6" class="crm-empty">Belum ada akun CRM.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                    <?php
                                        $isDeleted = ! empty($user['deleted_at']);
                                        $searchText = strtolower(implode(' ', [
                                            $user['full_name'] ?? '',
                                            $user['username'] ?? '',
                                            $user['role'] ?? '',
                                            $user['campus_name'] ?? '',
                                            $user['status'] ?? '',
                                            $isDeleted ? 'terhapus nonaktif' : '',
                                        ]));
                                    ?>
                                    <tr data-crm-user-row data-search="<?= esc($searchText, 'attr') ?>" style="<?= $isDeleted ? 'opacity:0.55;' : '' ?>">
                                        <td>
                                            <strong style="display:block; color:#0f172a;"><?= esc($user['full_name'] ?? '-') ?></strong>
                                            <small><?= esc($user['username'] ?? '-') ?></small>
                                        </td>
                                        <td>
                                            <span style="display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700; background:<?= ($user['role'] ?? '') === 'Admin' ? '#dbeafe' : '#dcfce7' ?>; color:<?= ($user['role'] ?? '') === 'Admin' ? '#1d4ed8' : '#166534' ?>;">
                                                <?= esc($user['role'] ?? 'Agent') ?>
                                            </span>
                                        </td>
                                        <td><?= esc($user['campus_name'] ?? 'Semua Kampus') ?></td>
                                        <td>
                                            <?php if ($isDeleted): ?>
                                                <span style="display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700; background:#fee2e2; color:#b91c1c;">Terhapus</span>
                                            <?php elseif (($user['status'] ?? '') === 'Active'): ?>
                                                <span style="display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700; background:#dcfce7; color:#15803d;">Active</span>
                                            <?php else: ?>
                                                <span style="display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700; background:#fef3c7; color:#b45309;"><?= esc($user['status'] ?? 'Inactive') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:12px; color:#64748b;"><?= ! empty($user['last_login_at']) ? esc(date('d M Y, H.i', strtotime((string) $user['last_login_at']))) : '-' ?></td>
                                        <td>
                                            <?php if (! $isDeleted && (int) ($user['id'] ?? 0) !== (int) ($crmUser['id'] ?? 0)): ?>
                                                <form action="<?= site_url('crm/users/' . $user['id'] . '/delete') ?>" method="post" onsubmit="return confirm('Nonaktifkan akun CRM <?= esc($user['full_name'] ?? '', 'attr') ?>?');">
                                                    <?= csrf_field() ?>
                                                    <button class="crm-icon-action crm-delete" type="submit" style="min-height:32px; padding:4px 10px;">Nonaktifkan</button>
                                                </form>
                                            <?php elseif ((int) ($user['id'] ?? 0) === (int) ($crmUser['id'] ?? 0)): ?>
                                                <span style="font-size:11px; color:#64748b; font-weight:700;">Akun Anda</span>
                                            <?php else: ?>
                                                <span style="font-size:11px; color:#94a3b8;">Sudah dihapus</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>

    <script>
    (function () {
        const searchInput = document.getElementById('crm-user-search');
        const rows = document.querySelectorAll('[data-crm-user-row]');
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
