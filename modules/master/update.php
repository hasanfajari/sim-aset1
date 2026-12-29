<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/github_helper.php';

$user   = requireRole(['admin', 'super_admin']);
$force  = !empty($_GET['cek']);
$status = ghCheckUpdateStatus($force);

renderLayoutStart([
    'title'  => 'Update Aplikasi',
    'active' => 'update_app',
    'user'   => $user,
]);
?>

<style>
    .upd-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; margin-bottom: 16px; }
    .upd-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px 18px; }
    .upd-label { font-size: 12px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .4px; }
    .upd-val { font-size: 20px; font-weight: 800; color: #0f172a; margin-top: 4px; font-family: ui-monospace, SFMono-Regular, monospace; }
    .upd-sub { font-size: 12.5px; color: #475569; margin-top: 6px; }
    .cmd-box {
        background: #0f172a; color: #e2e8f0; padding: 14px 16px; border-radius: 9px;
        font-family: ui-monospace, SFMono-Regular, monospace; font-size: 13px;
        line-height: 1.6; overflow-x: auto; position: relative;
    }
</style>

<div class="page-head">
    <div>
        <h2>Update Aplikasi (GitHub Private)</h2>
        <small>Memantau versi kode di server sekolah terhadap commit terbaru pada repositori GitHub Private.</small>
    </div>
    <div class="actions-row">
        <a href="/modules/master/update.php?cek=1" class="btn btn-primary">Cek Update Sekarang</a>
    </div>
</div>

<?php if (!empty($status['error'])): ?>
    <div class="alert alert-err">
        <strong>Kendala Koneksi / Konfigurasi:</strong> <?= layoutEsc($status['error']) ?>
    </div>
<?php elseif ($status['has_update']): ?>
    <div class="alert" style="background:#fef3c7; border:1px solid #f59e0b; color:#92400e;">
        <strong>Pembaruan Tersedia!</strong> Ada commit baru di GitHub (<code><?= layoutEsc($status['remote_short']) ?></code>) —
        <em>"<?= layoutEsc($status['commit_message']) ?>"</em> (<?= layoutEsc($status['commit_date']) ?>).
    </div>
<?php else: ?>
    <div class="alert alert-ok">
        <strong>Aplikasi Sudah Versi Terbaru.</strong> Versi server sudah sama dengan commit terakhir di GitHub (<code><?= layoutEsc($status['local_short']) ?></code>).
    </div>
<?php endif; ?>

<div class="upd-grid">
    <div class="upd-card">
        <div class="upd-label">Versi di Server Sekolah</div>
        <div class="upd-val"><?= layoutEsc($status['local_short'] ?? '-') ?></div>
        <div class="upd-sub">Branch aktif: <strong><?= layoutEsc($status['branch'] ?? '-') ?></strong></div>
    </div>
    <div class="upd-card">
        <div class="upd-label">Versi Terbaru di GitHub</div>
        <div class="upd-val" style="color:<?= $status['has_update'] ? '#d97706' : '#059669' ?>;">
            <?= layoutEsc($status['remote_short'] ?? '-') ?>
        </div>
        <div class="upd-sub">Terakhir diperiksa: <?= layoutEsc($status['checked_at'] ?? '-') ?></div>
    </div>
    <div class="upd-card">
        <div class="upd-label">Status Repo Private</div>
        <div class="upd-val" style="font-size:15px; font-family:inherit;">
            <?= layoutEsc(($status['owner'] ?? '-') . '/' . ($status['repo'] ?? '-')) ?>
        </div>
        <div class="upd-sub">
            Token PAT:
            <?php if (!empty($status['has_token'])): ?>
                <span class="badge-sm b-green">Terpasang</span>
            <?php else: ?>
                <span class="badge-sm b-red">Belum Diisi</span>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($status['has_update']): ?>
<section class="panel">
    <h3 class="panel-title" style="margin-bottom:8px;">Cara Menerapkan Update di Server Sekolah</h3>
    <p style="font-size:13.5px; color:#475569; margin:0 0 10px;">
        Disarankan mengunduh <a href="/modules/master/backup.php">Backup Database (.sql)</a> terlebih dahulu, lalu jalankan perintah berikut di terminal server sekolah:
    </p>
    <div class="cmd-box" id="cmdPull">git pull origin <?= layoutEsc($status['branch'] ?? 'main') ?></div>
    <div style="margin-top:10px;">
        <button type="button" class="btn-sm btn-emerald" onclick="salinPerintah()">Salin Perintah</button>
        <a href="/modules/master/update.php?cek=1" class="btn-sm btn-outline" style="text-decoration:none; margin-left:6px;">Muat Ulang Status Setelah Pull</a>
    </div>
</section>
<?php endif; ?>

<section class="panel">
    <h3 class="panel-title" style="margin-bottom:10px;">5 Riwayat Pembaruan Terakhir di GitHub</h3>
    <div class="table-wrap">
        <table class="app-table">
            <thead>
                <tr>
                    <th style="width:95px;">Commit</th>
                    <th>Catatan Perubahan</th>
                    <th style="width:150px;">Pengirim</th>
                    <th style="width:140px;">Waktu</th>
                    <th style="width:115px;">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($status['commits'])): ?>
                    <tr><td colspan="5" style="text-align:center; color:#64748b; padding:18px;">Belum ada data commit yang dapat ditampilkan.</td></tr>
                <?php else: ?>
                    <?php foreach ($status['commits'] as $idx => $c): ?>
                        <?php $isCurrent = (!empty($status['local_sha']) && $c['sha'] === $status['local_sha']); ?>
                        <tr>
                            <td><code><?= layoutEsc($c['short']) ?></code></td>
                            <td><strong><?= layoutEsc($c['message']) ?></strong></td>
                            <td><?= layoutEsc($c['author']) ?></td>
                            <td style="white-space:nowrap;"><?= layoutEsc($c['date']) ?></td>
                            <td>
                                <?php if ($isCurrent): ?>
                                    <span class="badge-sm b-green">Aktif di Server</span>
                                <?php elseif ($idx === 0 && $status['has_update']): ?>
                                    <span class="badge-sm b-amber">Update Baru</span>
                                <?php else: ?>
                                    <span style="color:#94a3b8; font-size:12px;">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
function salinPerintah() {
    var teks = document.getElementById('cmdPull').textContent.trim();
    navigator.clipboard.writeText(teks).then(function () {
        alert('Perintah disalin: ' + teks);
    });
}
</script>

<?php renderLayoutEnd(); ?>