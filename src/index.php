<?php
// src/index.php
require_once __DIR__ . '/config/auth.php';
requireLogin();

$pageTitle = 'Dashboard Ringkasan';

// 1. Statistik Aset Tetap
$statAset = $pdo->query("
    SELECT
        COUNT(*) AS total_aset,
        COALESCE(SUM(nilai_perolehan), 0) AS total_nilai,
        SUM(CASE WHEN kondisi = 'Baik' THEN 1 ELSE 0 END) AS jml_baik,
        SUM(CASE WHEN kondisi = 'Rusak Ringan' THEN 1 ELSE 0 END) AS jml_rr,
        SUM(CASE WHEN kondisi = 'Rusak Berat' THEN 1 ELSE 0 END) AS jml_rb
    FROM aset_tetap
    WHERE status != 'Dihapus'
")->fetch();

// 2. Jumlah Ruangan & Peminjaman Aktif
$totalRuangan = (int)$pdo->query("SELECT COUNT(*) FROM ruangan")->fetchColumn();
$pinjamAktif  = (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'Dipinjam'")->fetchColumn();

// 3. Barang Persediaan yang Stoknya Menipis
$stokMenipis = $pdo->query("
    SELECT kode_item, nama_item, stok_saat_ini, stok_minimum, satuan
    FROM barang_persediaan
    WHERE stok_saat_ini <= stok_minimum
    ORDER BY stok_saat_ini ASC
    LIMIT 5
")->fetchAll();

require_once __DIR__ . '/layouts/header.php';
?>

<!-- Kartu Statistik Utama -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs font-semibold text-slate-500 uppercase">Total Aset Tetap</div>
        <div class="text-2xl font-bold text-slate-800 mt-1"><?= (int)$statAset['total_aset'] ?> Unit</div>
        <div class="text-xs text-slate-400 mt-1">Tersebar di <?= $totalRuangan ?> ruangan</div>
    </div>

    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs font-semibold text-slate-500 uppercase">Total Nilai Aset</div>
        <div class="text-2xl font-bold text-emerald-700 mt-1"><?= rupiah($statAset['total_nilai']) ?></div>
        <div class="text-xs text-slate-400 mt-1">Akumulasi nilai perolehan</div>
    </div>

    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs font-semibold text-slate-500 uppercase">Kondisi Aset</div>
        <div class="flex items-center gap-3 mt-2 text-sm">
            <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-700 font-semibold">Baik: <?= (int)$statAset['jml_baik'] ?></span>
            <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-700 font-semibold">RR: <?= (int)$statAset['jml_rr'] ?></span>
            <span class="px-2 py-0.5 rounded bg-red-100 text-red-700 font-semibold">RB: <?= (int)$statAset['jml_rb'] ?></span>
        </div>
    </div>

    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs font-semibold text-slate-500 uppercase">Peminjaman Aktif</div>
        <div class="text-2xl font-bold text-blue-600 mt-1"><?= $pinjamAktif ?> Barang</div>
        <div class="text-xs text-slate-400 mt-1">Sedang dipinjam</div>
    </div>
</div>

<!-- Panel Peringatan Stok Gudang -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
    <h2 class="font-bold text-slate-800 mb-3">Peringatan Stok Persediaan Menipis</h2>
    <?php if (empty($stokMenipis)): ?>
        <p class="text-sm text-slate-500">Belum ada barang persediaan yang berada di bawah batas minimum.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-slate-600 border-b">
                    <tr>
                        <th class="py-2 px-3">Kode</th>
                        <th class="py-2 px-3">Nama Barang</th>
                        <th class="py-2 px-3">Sisa Stok</th>
                        <th class="py-2 px-3">Batas Min.</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php foreach ($stokMenipis as $item): ?>
                    <tr>
                        <td class="py-2 px-3 font-mono text-xs"><?= e($item['kode_item']) ?></td>
                        <td class="py-2 px-3 font-medium"><?= e($item['nama_item']) ?></td>
                        <td class="py-2 px-3 text-red-600 font-bold"><?= (int)$item['stok_saat_ini'] ?> <?= e($item['satuan']) ?></td>
                        <td class="py-2 px-3 text-slate-500"><?= (int)$item['stok_minimum'] ?> <?= e($item['satuan']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/layouts/footer.php'; ?>
