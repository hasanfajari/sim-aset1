<?php
// src/modules/laporan/index.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$pageTitle = 'Pusat Pelaporan & Cetak Dokumen';

// Daftar ruangan beserta jumlah aset
$daftarRuangan = $pdo->query("
    SELECT r.*, COUNT(a.id) AS total_aset
    FROM ruangan r
    LEFT JOIN aset_tetap a ON a.ruangan_id = r.id AND a.status != 'Dihapus'
    GROUP BY r.id
    ORDER BY r.kode_ruang ASC
")->fetchAll();

// Daftar kategori aset tetap untuk filter laporan BMN
$daftarKategori = $pdo->query("
    SELECT id, kode_kategori, nama_kategori
    FROM kategori_aset
    WHERE jenis = 'tetap'
    ORDER BY kode_kategori ASC
")->fetchAll();

// Rekapitulasi Aset Tetap per Kategori (KIB)
$rekapKib = $pdo->query("
    SELECT
        k.kode_kategori,
        k.nama_kategori,
        COUNT(a.id) AS total_unit,
        SUM(CASE WHEN a.kondisi = 'Baik' THEN 1 ELSE 0 END) AS jml_baik,
        SUM(CASE WHEN a.kondisi = 'Rusak Ringan' THEN 1 ELSE 0 END) AS jml_rr,
        SUM(CASE WHEN a.kondisi = 'Rusak Berat' THEN 1 ELSE 0 END) AS jml_rb,
        COALESCE(SUM(a.nilai_perolehan), 0) AS total_nilai
    FROM kategori_aset k
    LEFT JOIN aset_tetap a ON a.kategori_id = k.id AND a.status != 'Dihapus'
    WHERE k.jenis = 'tetap'
    GROUP BY k.id
    ORDER BY k.kode_kategori ASC
")->fetchAll();

$grandUnit  = 0;
$grandNilai = 0;
foreach ($rekapKib as $rk) {
    $grandUnit  += (int)$rk['total_unit'];
    $grandNilai += (float)$rk['total_nilai'];
}

require_once __DIR__ . '/../../layouts/header.php';
?>

<!-- Baris 1: Laporan Aset BMN (PDF) & Cetak KIR -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <!-- 1. Laporan Daftar Aset BMN (PDF) -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="font-bold text-slate-800 mb-1">1. Laporan Daftar Aset BMN (PDF)</h2>
        <p class="text-xs text-slate-500 mb-4">
            Daftar seluruh aset tetap/BMN beserta total nilai perolehan, rekap kondisi, dan tanda tangan Kepala Madrasah serta Pengurus Barang.
        </p>

        <form action="/modules/laporan/cetak_bmn.php" method="GET" target="_blank" class="space-y-3 text-sm">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Filter Kategori KIB</label>
                    <select name="kategori_id" class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                        <option value="">-- Semua Kategori --</option>
                        <?php foreach ($daftarKategori as $k): ?>
                            <option value="<?= $k['id'] ?>"><?= e($k['kode_kategori'] . ' - ' . $k['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Filter Ruangan</label>
                    <select name="ruangan_id" class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                        <option value="">-- Semua Ruangan --</option>
                        <?php foreach ($daftarRuangan as $r): ?>
                            <option value="<?= $r['id'] ?>"><?= e($r['kode_ruang'] . ' - ' . $r['nama_ruang']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Filter Kondisi</label>
                    <select name="kondisi" class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                        <option value="">-- Semua Kondisi --</option>
                        <option value="Baik">Baik</option>
                        <option value="Rusak Ringan">Rusak Ringan</option>
                        <option value="Rusak Berat">Rusak Berat</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Ukuran Kertas (Landscape)</label>
                    <select name="kertas" class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                        <option value="F4">F4 / Folio (33 x 21.5 cm)</option>
                        <option value="A4">A4 (29.7 x 21 cm)</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg text-xs">
                Buka PDF Laporan BMN
            </button>
        </form>
    </div>

    <!-- 2. Cetak KIR per Ruangan -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="font-bold text-slate-800 mb-1">2. Cetak Kartu Inventaris Ruangan (KIR)</h2>
        <p class="text-xs text-slate-500 mb-4">
            Format siap cetak dan tempel di dinding ruangan/kelas lengkap dengan kop madrasah dan penanggung jawab ruangan.
        </p>

        <form action="/modules/laporan/cetak_kir.php" method="GET" target="_blank" class="space-y-3 text-sm">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Pilih Ruangan</label>
                <select name="ruangan_id" required class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                    <option value="">-- Pilih Ruangan --</option>
                    <?php foreach ($daftarRuangan as $r): ?>
                        <option value="<?= $r['id'] ?>">
                            <?= e($r['kode_ruang'] . ' - ' . $r['nama_ruang'] . ' (' . $r['total_aset'] . ' unit)') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Ukuran Kertas (Portrait)</label>
                <select name="kertas" class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                    <option value="F4">F4 / Folio (21.5 x 33 cm)</option>
                    <option value="A4">A4 (21 x 29.7 cm)</option>
                </select>
            </div>

            <button type="submit" class="px-5 py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-lg text-xs">
                Buka Pratinjau Cetak KIR
            </button>
        </form>
    </div>
</div>

<!-- Baris 2: Laporan Persediaan Bulanan & Laporan Peminjaman/Servis -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <!-- 3. Laporan Persediaan & Sirkulasi Gudang Bulanan -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="font-bold text-slate-800 mb-1">3. Laporan Persediaan &amp; Gudang Bulanan (PDF)</h2>
        <p class="text-xs text-slate-500 mb-4">
            Memuat rekap stok barang habis pakai yang tersedia serta seluruh rincian transaksi masuk/keluar selama 1 bulan.
        </p>

        <form action="/modules/laporan/cetak_persediaan.php" method="GET" target="_blank" class="space-y-3 text-sm">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Pilih Bulan Laporan</label>
                    <input type="month" name="bulan" value="<?= date('Y-m') ?>" required
                           class="w-full px-3 py-2 border rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Ukuran Kertas</label>
                    <select name="kertas" class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                        <option value="F4">F4 / Folio (21.5 x 33 cm)</option>
                        <option value="A4">A4 (21 x 29.7 cm)</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg text-xs">
                Buka PDF Persediaan &amp; Sirkulasi
            </button>
        </form>
    </div>

    <!-- 4. Laporan Peminjaman & Pemeliharaan / Servis -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="font-bold text-slate-800 mb-1">4. Laporan Peminjaman &amp; Servis Aset (PDF)</h2>
        <p class="text-xs text-slate-500 mb-4">
            Memuat daftar peminjaman barang portabel dan log pemeliharaan/servis beserta total biaya perbaikan.
        </p>

        <form action="/modules/laporan/cetak_sirkulasi.php" method="GET" target="_blank" class="space-y-3 text-sm">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Pilih Bulan</label>
                    <input type="month" name="bulan" value="<?= date('Y-m') ?>"
                           class="w-full px-3 py-2 border rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Ukuran Kertas (Landscape)</label>
                    <select name="kertas" class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                        <option value="F4">F4 / Folio (33 x 21.5 cm)</option>
                        <option value="A4">A4 (29.7 x 21 cm)</option>
                    </select>
                </div>
            </div>

            <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer">
                <input type="checkbox" name="semua" value="1" class="rounded">
                <span>Tampilkan seluruh periode (abaikan pilihan bulan)</span>
            </label>

            <div>
                <button type="submit" class="px-5 py-2 bg-amber-600 hover:bg-amber-700 text-white font-semibold rounded-lg text-xs">
                    Buka PDF Peminjaman &amp; Servis
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Baris 3: Ekspor CSV / Excel -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 mb-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-bold text-slate-800 text-sm">Ekspor Data Mentah (Excel / LibreOffice Calc)</h2>
            <p class="text-xs text-slate-500">Unduh format CSV (UTF-8) untuk rekonsiliasi atau olah data lanjutan.</p>
        </div>
        <div class="flex flex-wrap gap-2 text-xs">
            <a href="/modules/laporan/export_csv.php?jenis=aset"
               class="px-4 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-semibold rounded-lg">
                Unduh CSV Aset BMN
            </a>
            <a href="/modules/laporan/export_csv.php?jenis=persediaan"
               class="px-4 py-2 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-semibold rounded-lg">
                Unduh CSV Persediaan Gudang
            </a>
        </div>
    </div>
</div>

<!-- Baris 4: Rekapitulasi Aset per Kategori (KIB) -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b bg-slate-50 flex items-center justify-between">
        <h2 class="font-bold text-slate-800 text-sm">Rekapitulasi Aset Tetap per Kategori (KIB)</h2>
        <button onclick="window.print()" class="text-xs px-3 py-1.5 bg-slate-800 text-white rounded-lg hover:bg-slate-900">
            Cetak Rekap Ini
        </button>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-600 border-b text-xs uppercase">
                <tr>
                    <th class="py-3 px-4">Kode</th>
                    <th class="py-3 px-4">Kategori KIB</th>
                    <th class="py-3 px-4 text-center">Total Unit</th>
                    <th class="py-3 px-4 text-center">Baik</th>
                    <th class="py-3 px-4 text-center">Rusak Ringan</th>
                    <th class="py-3 px-4 text-center">Rusak Berat</th>
                    <th class="py-3 px-4 text-right">Total Nilai Perolehan</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <?php foreach ($rekapKib as $rk): ?>
                <tr>
                    <td class="py-2.5 px-4 font-mono text-xs font-semibold"><?= e($rk['kode_kategori']) ?></td>
                    <td class="py-2.5 px-4 font-medium"><?= e($rk['nama_kategori']) ?></td>
                    <td class="py-2.5 px-4 text-center font-semibold"><?= (int)$rk['total_unit'] ?></td>
                    <td class="py-2.5 px-4 text-center text-emerald-700"><?= (int)$rk['jml_baik'] ?></td>
                    <td class="py-2.5 px-4 text-center text-amber-600"><?= (int)$rk['jml_rr'] ?></td>
                    <td class="py-2.5 px-4 text-center text-red-600"><?= (int)$rk['jml_rb'] ?></td>
                    <td class="py-2.5 px-4 text-right font-medium"><?= rupiah($rk['total_nilai']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="bg-slate-50 font-bold border-t-2 border-slate-300">
                <tr>
                    <td colspan="2" class="py-3 px-4">TOTAL KESELURUHAN</td>
                    <td class="py-3 px-4 text-center"><?= $grandUnit ?></td>
                    <td colspan="3"></td>
                    <td class="py-3 px-4 text-right text-emerald-700"><?= rupiah($grandNilai) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
