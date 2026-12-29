<?php
// src/modules/laporan/cetak_sirkulasi.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$profil = getProfilMadrasah($pdo);

$semuaPeriode = isset($_GET['semua']) && $_GET['semua'] === '1';
$bulanParam   = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $bulanParam)) {
    $bulanParam = date('Y-m');
}
$kertas = ($_GET['kertas'] ?? 'F4') === 'A4' ? 'A4' : 'F4';

$bulanIndo = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];
[$tahunPilih, $bulanPilih] = explode('-', $bulanParam);
$labelPeriode = $semuaPeriode ? 'Semua Periode' : ('Bulan ' . $bulanIndo[(int)$bulanPilih] . ' ' . $tahunPilih);
$tanggalCetak = date('d') . ' ' . $bulanIndo[(int)date('n')] . ' ' . date('Y');

// 1. Data Peminjaman
if ($semuaPeriode) {
    $daftarPinjam = $pdo->query("
        SELECT p.*, a.kode_barang, a.nup, a.nama_barang, r.nama_ruang
        FROM peminjaman p
        JOIN aset_tetap a ON p.aset_id = a.id
        JOIN ruangan r ON a.ruangan_id = r.id
        ORDER BY p.tanggal_pinjam ASC
    ")->fetchAll();
} else {
    $stPinjam = $pdo->prepare("
        SELECT p.*, a.kode_barang, a.nup, a.nama_barang, r.nama_ruang
        FROM peminjaman p
        JOIN aset_tetap a ON p.aset_id = a.id
        JOIN ruangan r ON a.ruangan_id = r.id
        WHERE DATE_FORMAT(p.tanggal_pinjam, '%Y-%m') = ?
        ORDER BY p.tanggal_pinjam ASC
    ");
    $stPinjam->execute([$bulanParam]);
    $daftarPinjam = $stPinjam->fetchAll();
}

// 2. Data Pemeliharaan / Servis
if ($semuaPeriode) {
    $daftarServis = $pdo->query("
        SELECT s.*, a.kode_barang, a.nup, a.nama_barang, r.nama_ruang
        FROM pemeliharaan s
        JOIN aset_tetap a ON s.aset_id = a.id
        JOIN ruangan r ON a.ruangan_id = r.id
        ORDER BY s.tanggal_lapor ASC
    ")->fetchAll();
} else {
    $stServis = $pdo->prepare("
        SELECT s.*, a.kode_barang, a.nup, a.nama_barang, r.nama_ruang
        FROM pemeliharaan s
        JOIN aset_tetap a ON s.aset_id = a.id
        JOIN ruangan r ON a.ruangan_id = r.id
        WHERE DATE_FORMAT(s.tanggal_lapor, '%Y-%m') = ?
        ORDER BY s.tanggal_lapor ASC
    ");
    $stServis->execute([$bulanParam]);
    $daftarServis = $stServis->fetchAll();
}

$totalBiayaServis = 0;
foreach ($daftarServis as $sv) {
    $totalBiayaServis += (float)$sv['biaya'];
}

$pageCssSize = ($kertas === 'A4') ? '297mm 210mm' : '330mm 215mm';
$sheetWidth  = ($kertas === 'A4') ? '297mm' : '330mm';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Peminjaman &amp; Servis - <?= e($labelPeriode) ?></title>
    <style>
        @page {
            size: <?= $pageCssSize ?>;
            margin: 12mm;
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
            padding: 12mm;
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
        .judul { text-align: center; margin-bottom: 12px; }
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
        .text-right { text-align: right; }
        .ttd-wrap {
            margin-top: 24px;
            width: 100%;
            display: flex;
            justify-content: space-between;
            page-break-inside: avoid;
        }
        .ttd-box { width: 38%; text-align: center; font-size: 9.5pt; }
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
        <div><strong>Laporan Peminjaman &amp; Pemeliharaan Aset</strong> &mdash; <?= e($labelPeriode) ?> (<?= e($kertas) ?> Landscape)</div>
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
            <h2>LAPORAN PEMINJAMAN DAN PEMELIHARAAN / SERVIS ASET</h2>
            <p>Periode: <strong><?= e($labelPeriode) ?></strong></p>
        </div>

        <!-- BAGIAN A: PEMINJAMAN ASET -->
        <h3 class="sub">A. Daftar Peminjaman Aset (<?= count($daftarPinjam) ?> Transaksi)</h3>
        <table class="data">
            <thead>
                <tr>
                    <th width="4%">No</th>
                    <th width="22%">Nama Barang &amp; Kode / NUP</th>
                    <th width="14%">Peminjam</th>
                    <th width="16%">Keperluan</th>
                    <th width="13%">Waktu Pinjam</th>
                    <th width="13%">Batas / Tgl Kembali</th>
                    <th width="10%">Status</th>
                    <th width="8%">Kondisi Kembali</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftarPinjam)): ?>
                    <tr><td colspan="8" class="text-center" style="padding:12px;">Tidak ada data peminjaman pada periode ini.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($daftarPinjam as $p): ?>
                    <tr>
                        <td class="text-center"><?= $no++ ?></td>
                        <td>
                            <strong><?= e($p['nama_barang']) ?></strong>
                            <br><small style="font-family:monospace;"><?= e($p['kode_barang']) ?> / NUP <?= (int)$p['nup'] ?> (<?= e($p['nama_ruang']) ?>)</small>
                        </td>
                        <td><?= e($p['peminjam_nama']) ?></td>
                        <td><?= e($p['keperluan'] ?: '-') ?></td>
                        <td class="text-center"><?= date('d/m/Y H:i', strtotime($p['tanggal_pinjam'])) ?></td>
                        <td class="text-center">
                            Batas: <?= date('d/m/Y H:i', strtotime($p['batas_kembali'])) ?>
                            <?php if (!empty($p['tanggal_kembali'])): ?>
                                <br>Kembali: <?= date('d/m/Y H:i', strtotime($p['tanggal_kembali'])) ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><strong><?= e($p['status']) ?></strong></td>
                        <td class="text-center"><?= e($p['kondisi_kembali'] ?: '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- BAGIAN B: PEMELIHARAAN / SERVIS -->
        <h3 class="sub">B. Daftar Pemeliharaan &amp; Servis Aset (<?= count($daftarServis) ?> Catatan)</h3>
        <table class="data">
            <thead>
                <tr>
                    <th width="4%">No</th>
                    <th width="20%">Nama Barang &amp; Kode / NUP</th>
                    <th width="9%">Tgl Lapor</th>
                    <th width="18%">Keluhan / Kerusakan</th>
                    <th width="12%">Vendor / Teknisi</th>
                    <th width="16%">Tindakan &amp; Tgl Selesai</th>
                    <th width="9%">Status</th>
                    <th width="12%">Biaya</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftarServis)): ?>
                    <tr><td colspan="8" class="text-center" style="padding:12px;">Tidak ada data pemeliharaan/servis pada periode ini.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($daftarServis as $s): ?>
                    <tr>
                        <td class="text-center"><?= $no++ ?></td>
                        <td>
                            <strong><?= e($s['nama_barang']) ?></strong>
                            <br><small style="font-family:monospace;"><?= e($s['kode_barang']) ?> / NUP <?= (int)$s['nup'] ?> (<?= e($s['nama_ruang']) ?>)</small>
                        </td>
                        <td class="text-center"><?= date('d/m/Y', strtotime($s['tanggal_lapor'])) ?></td>
                        <td><?= e($s['keluhan']) ?></td>
                        <td><?= e($s['vendor'] ?: '-') ?></td>
                        <td>
                            <?= e($s['tindakan'] ?: '-') ?>
                            <?php if (!empty($s['tanggal_selesai'])): ?>
                                <br><small>Selesai: <?= date('d/m/Y', strtotime($s['tanggal_selesai'])) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><strong><?= e($s['status']) ?></strong></td>
                        <td class="text-right"><?= rupiah($s['biaya']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr style="background:#f8fafc; font-weight:bold;">
                    <td colspan="7" class="text-right">TOTAL BIAYA PEMELIHARAAN / SERVIS</td>
                    <td class="text-right"><?= rupiah($totalBiayaServis) ?></td>
                </tr>
            </tfoot>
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
                <div>Pengurus Barang / Sarpras</div>
                <div class="ttd-space"></div>
                <div><strong><u><?= e($profil['pengurus_barang'] ?: '..............................') ?></u></strong></div>
                <div>NIP. <?= e($profil['nip_pengurus'] ?: '..............................') ?></div>
            </div>
        </div>
    </div>
</body>
</html>
