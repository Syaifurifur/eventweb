<?php
$campuses = $campuses ?? [];
$categories = $categories ?? [];
$activeCampuses = count(array_filter($campuses, static fn (array $campus): bool => empty($campus['deleted_at'])));
$activeCategories = count(array_filter($categories, static fn (array $category): bool => empty($category['deleted_at'])));
?>

<div class="toolbar">
    <div>
        <span class="eyebrow">Admin only</span>
        <h2>Master data event</h2>
    </div>
    <div class="toolbar-summary">
        <span class="status status-aktif"><?= esc((string) $activeCampuses) ?> kampus</span>
        <span class="status status-review"><?= esc((string) $activeCategories) ?> kategori</span>
    </div>
</div>

<section class="master-data-grid">
    <article class="panel">
        <div class="panel-header">
            <div>
                <span class="eyebrow">Kampus pelaksana</span>
                <h2>Tambah kampus</h2>
            </div>
        </div>
        <form class="stacked-form" action="<?= site_url('master-data/campuses') ?>" method="post">
            <?= csrf_field() ?>
            <label>
                Nama kampus
                <input class="control" type="text" name="name" placeholder="Contoh: UBSI KAMPUS BEKASI" value="<?= esc(old('name') ?? '') ?>" required>
            </label>
            <label>
                Kota / Kabupaten
                <input class="control" type="text" name="city" placeholder="Kosongkan untuk isi otomatis (mis. BEKASI)" value="<?= esc(old('city') ?? '') ?>">
            </label>
            <label>
                Alamat Lengkap Kampus
                <textarea class="control" name="address" rows="2" placeholder="Opsional — diisi otomatis jika nama kampus dikenal"><?= esc(old('address') ?? '') ?></textarea>
            </label>
            <label>
                Zona Kota Rekomendasi (pisahkan koma)
                <input class="control" type="text" name="coverage_cities" placeholder="Contoh: BEKASI, JAKARTA TIMUR" value="<?= esc(old('coverage_cities') ?? '') ?>">
            </label>
            <label>
                Zona Kecamatan Ring 1 (pisahkan koma)
                <input class="control" type="text" name="coverage_districts" placeholder="Contoh: RAWALUMBU, BEKASI TIMUR" value="<?= esc(old('coverage_districts') ?? '') ?>">
            </label>
            <button class="primary-button" type="submit">Simpan Kampus</button>
        </form>
    </article>

    <article class="panel">
        <div class="panel-header">
            <div>
                <span class="eyebrow">Kategori event</span>
                <h2>Tambah kategori</h2>
            </div>
        </div>
        <form class="stacked-form" action="<?= site_url('master-data/categories') ?>" method="post">
            <?= csrf_field() ?>
            <label>
                Nama kategori
                <input class="control" type="text" name="name" placeholder="Contoh: Seminar" value="<?= esc(old('name') ?? '') ?>" required>
            </label>
            <button class="primary-button" type="submit">Simpan Kategori</button>
        </form>
    </article>
</section>

<section class="master-data-grid">
    <article class="panel">
        <div class="panel-header" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px;">
            <div>
                <span class="eyebrow">Daftar</span>
                <h2>Kampus pelaksana</h2>
            </div>
            <form action="<?= site_url('master-data/campuses/seed-locations') ?>" method="post" style="margin: 0;">
                <?= csrf_field() ?>
                <button class="ghost-button compact-button" type="submit" style="border-color: #0d9488; color: #0d9488; font-weight: 700;">
                    &#128205; Isi Otomatis Alamat &amp; Zona Kampus
                </button>
            </form>
        </div>
        <div class="table-wrap">
            <table class="data-table compact-admin-table">
                <thead>
                    <tr>
                        <th>Kampus, Alamat &amp; Zona</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($campuses as $campus): ?>
                        <tr>
                            <td>
                                <form class="inline-edit-form" action="<?= site_url('master-data/campuses/' . $campus['id'] . '/update') ?>" method="post">
                                    <?= csrf_field() ?>
                                    <input class="control compact" type="text" name="name" value="<?= esc($campus['name']) ?>" required>
                                    <button class="ghost-button compact-button" type="submit">Update</button>
                                </form>
                                <?php if (! empty($campus['address']) || ! empty($campus['city'])): ?>
                                    <div style="margin-top: 6px; font-size: 0.78rem; color: var(--muted, #64748b); line-height: 1.4;">
                                        <strong><?= esc($campus['city'] ?? '-') ?></strong>
                                        <?php if (! empty($campus['address'])): ?>
                                            &bull; <?= esc($campus['address']) ?>
                                        <?php endif; ?>
                                        <?php if (is_numeric($campus['latitude'] ?? null) && is_numeric($campus['longitude'] ?? null)): ?>
                                            <a href="https://www.google.com/maps/search/?api=1&query=<?= esc((string) $campus['latitude'] . ',' . (string) $campus['longitude'], 'url') ?>" target="_blank" rel="noopener noreferrer" style="margin-left: 6px; color: #0284c7; font-weight: 700;">
                                                &#8599; Maps
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (! empty($campus['coverage_districts'])): ?>
                                    <div style="margin-top: 3px; font-size: 0.72rem; color: #0f766e;">
                                        <strong>Ring 1:</strong> <?= esc($campus['coverage_districts']) ?>
                                    </div>
                                <?php endif; ?>
                                <details style="margin-top: 6px;">
                                    <summary style="cursor: pointer; font-size: 0.74rem; color: #0284c7; font-weight: 600;">Edit Alamat, Koordinat &amp; Zona</summary>
                                    <form action="<?= site_url('master-data/campuses/' . $campus['id'] . '/update') ?>" method="post" style="margin-top: 8px; display: grid; gap: 6px; padding: 8px; border: 1px solid var(--line, #e2e8f0); border-radius: 6px;">
                                        <?= csrf_field() ?>
                                        <input class="control compact" type="text" name="name" value="<?= esc($campus['name'], 'attr') ?>" placeholder="Nama Kampus" required>
                                        <input class="control compact" type="text" name="city" value="<?= esc($campus['city'] ?? '', 'attr') ?>" placeholder="Kota / Kabupaten">
                                        <textarea class="control compact" name="address" rows="2" placeholder="Alamat lengkap kampus"><?= esc($campus['address'] ?? '') ?></textarea>
                                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 6px;">
                                            <input class="control compact" type="text" name="latitude" value="<?= esc((string) ($campus['latitude'] ?? ''), 'attr') ?>" placeholder="Latitude (cth: -6.2456)">
                                            <input class="control compact" type="text" name="longitude" value="<?= esc((string) ($campus['longitude'] ?? ''), 'attr') ?>" placeholder="Longitude (cth: 107.0018)">
                                        </div>
                                        <input class="control compact" type="text" name="coverage_cities" value="<?= esc($campus['coverage_cities'] ?? '', 'attr') ?>" placeholder="Zona Kota (pisahkan koma)">
                                        <input class="control compact" type="text" name="coverage_districts" value="<?= esc($campus['coverage_districts'] ?? '', 'attr') ?>" placeholder="Zona Kecamatan Ring 1 (pisahkan koma)">
                                        <button class="primary-button compact-button" type="submit">Simpan Lokasi &amp; Zona</button>
                                    </form>
                                </details>
                            </td>
                            <td>
                                <span class="status <?= empty($campus['deleted_at']) ? 'status-aktif' : 'status-nonaktif' ?>">
                                    <?= empty($campus['deleted_at']) ? 'aktif' : 'nonaktif' ?>
                                </span>
                            </td>
                            <td>
                                <?php if (empty($campus['deleted_at'])): ?>
                                    <form class="inline-form" action="<?= site_url('master-data/campuses/' . $campus['id'] . '/delete') ?>" method="post">
                                        <?= csrf_field() ?>
                                        <button class="danger-button compact-button" type="submit">Nonaktifkan</button>
                                    </form>
                                <?php else: ?>
                                    <span class="status status-nonaktif">arsip</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </article>

    <article class="panel">
        <div class="panel-header">
            <div>
                <span class="eyebrow">Daftar</span>
                <h2>Kategori event</h2>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data-table compact-admin-table">
                <thead>
                    <tr>
                        <th>Nama kategori</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $category): ?>
                        <tr>
                            <td>
                                <form class="inline-edit-form" action="<?= site_url('master-data/categories/' . $category['id'] . '/update') ?>" method="post">
                                    <?= csrf_field() ?>
                                    <input class="control compact" type="text" name="name" value="<?= esc($category['name']) ?>" required>
                                    <button class="ghost-button compact-button" type="submit">Update</button>
                                </form>
                            </td>
                            <td>
                                <span class="status <?= empty($category['deleted_at']) ? 'status-aktif' : 'status-nonaktif' ?>">
                                    <?= empty($category['deleted_at']) ? 'aktif' : 'nonaktif' ?>
                                </span>
                            </td>
                            <td>
                                <?php if (empty($category['deleted_at'])): ?>
                                    <form class="inline-form" action="<?= site_url('master-data/categories/' . $category['id'] . '/delete') ?>" method="post">
                                        <?= csrf_field() ?>
                                        <button class="danger-button compact-button" type="submit">Nonaktifkan</button>
                                    </form>
                                <?php else: ?>
                                    <span class="status status-nonaktif">arsip</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </article>
</section>
