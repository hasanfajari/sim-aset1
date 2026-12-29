<?php
// src/modules/laporan/cetak_persediaan.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$profil = getProfilMadrasah($pdo);

$bulanParam = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $bulanParam)) {
    $bulanParam = date('Y-m');
}
$kertas = ($_GET['kertas'] ?? 'F4') === 'A4' ? 'A4' : 'F4';

[$tahunPilih, $bulanPilih] = explode('-', $bulanParam);
$bulanIndo = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];
$labelPeriode = $bulanIndo[(int)$bulanPilih] . ' ' . $tahunPilih;
$tanggalCetak = date('d') . ' ' . $bulanIndo[(int)date('n')] . ' ' . date('Y');

// 1. Rekap seluruh barang persediaan + mutasi masuk/keluar pada bulan terpilih
$stmtStok = $pdo->prepare("
    SELECT b.*, k.kode_kategori, k.nama_kategori,
        COALESCE(SUM(CASE WHEN t.tipe = 'masuk' THEN t.jumlah ELSE 0 END), 0) AS masuk_bulan,
        COALESCE(SUM(CASE WHEN t.tipe = 'keluar' THEN t.jumlah ELSE 0 END), 0) AS keluar_bulan
    FROM barang_persediaan b
    JOIN kategori_aset k ON b.kategori_id = k.id
    LEFT JOIN transaksi_persediaan t
        ON t.item_id = b.id AND DATE_FORMAT(t.tanggal, '%Y-%m') = ?
    GROUP BY b.id, k.kode_kategori, k.nama_kategori
    ORDER BY k.kode_kategori ASC, b.nama_item ASC
");
$stmtStok->execute([$bulanParam]);
$daftarStok = $stmtStok->fetchAll();

// 2. Log sirkulasi persediaan selama bulan terpilih
$stmtLog = $pdo->prepare("
    SELECT t.*, b.kode_item, b.nama_item, b.satuan, u.nama AS nama_petugas
    FROM transaksi_persediaan t
    JOIN barang_persediaan b ON t.item_id = b.id
    LEFT JOIN users u ON t.petugas_id = u.id
    WHERE DATE_FORMAT(t.tanggal, '%Y-%m') = ?
    ORDER BY t.tanggal ASC, t.id ASC
");
$stmtLog->execute([$bulanParam]);
$logSirkulasi = $stmtLog->fetchAll();

$pageCssSize = ($kertas === 'A4') ? '210mm 297mm' : '215mm 330mm';
$sheetWidth  = ($kertas === 'A4') ? '210mm' : '215mm';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Persediaan &amp; Gudang - <?= e($labelPeriode) ?></title>
    <style>
        @page {
            size: <?= $pageCssSize ?>;
            margin: 14mm;
        }
        body {
            font-family: "Bookman Old Style", "Times New Roman", serif;
            font-size: 9.5pt;
            color: #000;
            background: #e2e8f0;
            margin: 0;
            padding: 16px;
        }
        .toolbar {
            max-width: <?= $sheetWidth ?>;
            margin: 0 auto 12px auto;
            background: #fff;
            padding: 10px 16px;
            border-radius: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-family: sans-serif;
            font-size: 13px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        .btn {
            background: #059669;
            color: #fff;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }
        .sheet {
            width: <?= $sheetWidth ?>;
            margin: 0 auto;
            background: #fff;
            padding: 14mm;
            box-sizing: border-box;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
        }
        .kop {
            display: flex;
            align-items: center;
            border-bottom: 3px double #000;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .kop img { height: 64px; margin-right: 14px; }
        .kop-text { flex: 1; text-align: center; }
        .kop-text h1 { margin: 0; font-size: 14pt; text-transform: uppercase; }
        .kop-text p { margin: 2px 0 0 0; font-size: 9.5pt; }
        .judul { text-align: center; margin-bottom: 14px; }
        .judul h2 { margin: 0; font-size: 12pt; text-decoration: underline; }
        .judul p { margin: 4px 0 0 0; font-size: 9.5pt; }
        h3.sub {
            font-size: 10pt;
            margin: 16px 0 6px 0;
            text-transform: uppercase;
        }
        table.data { width: 100%; border-collapse: collapse; font-size: 8.8pt; }
        table.data th, table.data td { border: 1px solid #000; padding: 4pt; vertical-align: top; }
        table.data th { background: #f1f5f9; text-align: center; }
        .text-center { text-align: center; }
        .ttd-wrap {
            margin-top: 26px;
            width: 100%;
            display: flex;
            justify-content: space-between;
            page-break-inside: avoid;
        }
        .ttd-box { width: 44%; text-align: center; font-size: 9.5pt; }
        .ttd-space { height: 60px; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .sheet { box-shadow: none; width: auto; padding: 0; margin: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div><strong>Laporan Persediaan &amp; Gudang</strong> &mdash; Periode <?= e($labelPeriode) ?> (<?= e($kertas) ?>)</div>
        <button class="btn" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <div class="sheet">
        <div class="kop">
            <?php if (!empty($profil['logo_path'])): ?>
                <img src="<?= e($profil['logo_path']) ?>" alt="Logo">
            <?php endif; ?>
            <div class="kop-text">
                <h1><?= e($profil['nama_madrasah']) ?></h1>
                <p><?= e($profil['alamat'] ?? '') ?></p>
                <?php if (!empty($profil['nsm']) || !empty($profil['npsn'])): ?>
                    <p>NSM: <?= e($profil['nsm'] ?: '-') ?> &nbsp;|&nbsp; NPSN: <?= e($profil['npsn'] ?: '-') ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="judul">
            <h2>LAPORAN PERSEDIAAN BARANG DAN SIRKULASI GUDANG</h2>
            <p>Periode Bulan: <strong><?= e($labelPeriode) ?></strong></p>
        </div>

        <!-- BAGIAN A: DAFTAR PERSEDIAAN SAAT INI -->
        <h3 class="sub">A. Rekapitulasi Stok Persediaan Gudang</h3>
        <table class="data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="12%">Kode</th>
                    <th width="27%">Nama Barang</th>
                    <th width="14%">Kategori</th>
                    <th width="8%">Satuan</th>
                    <th width="8%">Masuk<br>(Bln Ini)</th>
                    <th width="8%">Keluar<br>(Bln Ini)</th>
                    <th width="9%">Stok<br>Tersedia</th>
                    <th width="9%">Rak / Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftarStok)): ?>
                    <tr><td colspan="9" class="text-center" style="padding:12px;">Belum ada data barang persediaan.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($daftarStok as $s): ?>
                    <?php $menipis = (int)$s['stok_saat_ini'] <= (int)$s['stok_minimum']; ?>
                    <tr>
                        <td class="text-center"><?= $no++ ?></td>
                        <td style="font-family:monospace; font-size:8pt;"><?= e($s['kode_item']) ?></td>
                        <td><?= e($s['nama_item']) ?></td>
                        <td><?= e($s['nama_kategori']) ?></td>
                        <td class="text-center"><?= e($s['satuan']) ?></td>
                        <td class="text-center"><?= (int)$s['masuk_bulan'] ?></td>
                        <td class="text-center"><?= (int)$s['keluar_bulan'] ?></td>
                        <td class="text-center"><strong><?= (int)$s['stok_saat_ini'] ?></strong></td>
                        <td class="text-center">
                            <?= e($s['lokasi_rak'] ?: '-') ?>
                            <?= $menipis ? '<br><small><em>(Menipis)</em></small>' : '' ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- BAGIAN B: SIRKULASI SELAMA SEBULAN -->
        <h3 class="sub">B. Rincian Sirkulasi Barang Masuk / Keluar (<?= e($labelPeriode) ?>)</h3>
        <table class="data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="12%">Tanggal</th>
                    <th width="24%">Nama Barang</th>
                    <th width="10%">Jenis</th>
                    <th width="8%">Jumlah</th>
                    <th width="9%">Stok Akhir</th>
                    <th width="16%">Sumber / Pengambil</th>
                    <th width="16%">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logSirkulasi)): ?>
                    <tr><td colspan="8" class="text-center" style="padding:12px;">Tidak ada transaksi sirkulasi barang pada bulan <?= e($labelPeriode) ?>.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($logSirkulasi as $l): ?>
                    <tr>
                        <td class="text-center"><?= $no++ ?></td>
                        <td class="text-center"><?= date('d/m/Y', strtotime($l['tanggal'])) ?></td>
                        <td>
                            <?= e($l['nama_item']) ?>
                            <br><small style="font-family:monospace;"><?= e($l['kode_item']) ?></small>
                        </td>
                        <td class="text-center" style="text-transform:uppercase;"><strong><?= e($l['tipe']) ?></strong></td>
                        <td class="text-center"><?= (int)$l['jumlah'] ?> <?= e($l['satuan']) ?></td>
                        <td class="text-center"><?= (int)$l['stok_akhir'] ?></td>
                        <td><?= e($l['pihak_terkait'] ?: '-') ?></td>
                        <td><?= e($l['keterangan'] ?: '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="ttd-wrap">
            <div class="ttd-box">
                <div>Mengetahui,</div>
                <div>Kepala Madrasah</div>
                <div class="ttd-space"></div>
                <div><strong><u><?= e($profil['kepala_madrasah'] ?: '..............................') ?></u></strong></div>
                <div>NIP. <?= e($profil['nip_kamad'] ?: '..............................') ?></div>
            </div>
            <div class="ttd-box">
                <div>Pringsewu, <?= $tanggalCetak ?></div>
                <div>Pengurus Barang Persediaan</div>
                <div class="ttd-space"></div>
                <div><strong><u><?= e($profil['pengurus_barang'] ?: '..............................') ?></u></strong></div>
                <div>NIP. <?= e($profil['nip_pengurus'] ?: '..............................') ?></div>
            </div>
        </div>
    </div>
</body>
</html>
