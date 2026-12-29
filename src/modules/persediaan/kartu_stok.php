<?php
// src/modules/persediaan/kartu_stok.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare("
    SELECT b.*, k.nama_kategori
    FROM barang_persediaan b
    JOIN kategori_aset k ON b.kategori_id = k.id
    WHERE b.id = ?
");
$stmt->execute([$id]);
$item = $stmt->fetch();

if (!$item) {
    die('Barang persediaan tidak ditemukan.');
}

$pageTitle = 'Kartu Stok: ' . $item['nama_item'];

$stmtLog = $pdo->prepare("
    SELECT t.*, u.nama AS nama_petugas
    FROM transaksi_persediaan t
    LEFT JOIN users u ON t.petugas_id = u.id
    WHERE t.item_id = ?
    ORDER BY t.tanggal DESC, t.id DESC
");
$stmtLog->execute([$id]);
$logs = $stmtLog->fetchAll();

require_once __DIR__ . '/../../layouts/header.php';
?>

<div class="mb-4 flex items-center justify-between">
    <a href="/modules/persediaan/index.php" class="text-sm text-slate-600 hover:text-slate-900">&larr; Kembali ke Daftar Gudang</a>
    <div class="text-sm font-semibold text-emerald-700">
        Stok Saat Ini: <?= (int)$item['stok_saat_ini'] ?> <?= e($item['satuan']) ?>
    </div>
</div>

<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-4 border-b bg-slate-50 flex flex-wrap justify-between text-xs text-slate-600">
        <div><strong>Kode:</strong> <?= e($item['kode_item']) ?> &bull; <strong>Kategori:</strong> <?= e($item['nama_kategori']) ?></div>
        <div><strong>Lokasi Rak:</strong> <?= e($item['lokasi_rak'] ?: '-') ?> &bull; <strong>Batas Min:</strong> <?= (int)$item['stok_minimum'] ?></div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-600 border-b text-xs uppercase">
                <tr>
                    <th class="py-3 px-4">Tanggal</th>
                    <th class="py-3 px-4">Tipe</th>
                    <th class="py-3 px-4">Jumlah</th>
                    <th class="py-3 px-4">Stok Akhir</th>
                    <th class="py-3 px-4">Sumber / Pengambil</th>
                    <th class="py-3 px-4">Keterangan</th>
                    <th class="py-3 px-4">Petugas</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <?php if (empty($logs)): ?>
                    <tr><td colspan="7" class="py-8 text-center text-slate-400">Belum ada riwayat transaksi.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $l): ?>
                    <tr>
                        <td class="py-2.5 px-4 text-xs"><?= e($l['tanggal']) ?></td>
                        <td class="py-2.5 px-4">
                            <?php
                            $cls = match($l['tipe']) {
                                'masuk'  => 'bg-emerald-100 text-emerald-700',
                                'keluar' => 'bg-amber-100 text-amber-700',
                                default  => 'bg-blue-100 text-blue-700'
                            };
                            ?>
                            <span class="px-2 py-0.5 rounded text-xs font-semibold uppercase <?= $cls ?>"><?= e($l['tipe']) ?></span>
                        </td>
                        <td class="py-2.5 px-4 font-semibold"><?= (int)$l['jumlah'] ?></td>
                        <td class="py-2.5 px-4 font-bold text-slate-800"><?= (int)$l['stok_akhir'] ?></td>
                        <td class="py-2.5 px-4 text-xs"><?= e($l['pihak_terkait'] ?: '-') ?></td>
                        <td class="py-2.5 px-4 text-xs text-slate-500"><?= e($l['keterangan'] ?: '-') ?></td>
                        <td class="py-2.5 px-4 text-xs text-slate-500"><?= e($l['nama_petugas'] ?: '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
