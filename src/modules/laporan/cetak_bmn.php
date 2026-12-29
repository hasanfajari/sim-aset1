<?php
// src/modules/laporan/cetak_bmn.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$profil = getProfilMadrasah($pdo);

$fKategori = isset($_GET['kategori_id']) && $_GET['kategori_id'] !== '' ? (int)$_GET['kategori_id'] : 0;
$fRuangan  = isset($_GET['ruangan_id']) && $_GET['ruangan_id'] !== '' ? (int)$_GET['ruangan_id'] : 0;
$fKondisi  = trim($_GET['kondisi'] ?? '');
$kertas    = ($_GET['kertas'] ?? 'F4') === 'A4' ? 'A4' : 'F4';

$sql = "
    SELECT a.*, k.kode_kategori, k.nama_kategori, r.kode_ruang, r.nama_ruang
    FROM aset_tetap a
    JOIN kategori_aset k ON a.kategori_id = k.id
    JOIN ruangan r ON a.ruangan_id = r.id
    WHERE a.status != 'Dihapus'
";
$params = [];
$ketFilter = [];

if ($fKategori > 0) {
    $sql .= " AND a.kategori_id = ?";
    $params[] = $fKategori;
    $st = $pdo->prepare("SELECT kode_kategori, nama_kategori FROM kategori_aset WHERE id = ?");
    $st->execute([$fKategori]);
    if ($rk = $st->fetch()) $ketFilter[] = 'Kategori: ' . $rk['kode_kategori'] . ' (' . $rk['nama_kategori'] . ')';
}
if ($fRuangan > 0) {
    $sql .= " AND a.ruangan_id = ?";
    $params[] = $fRuangan;
    $st = $pdo->prepare("SELECT nama_ruang FROM ruangan WHERE id = ?");
    $st->execute([$fRuangan]);
    if ($rr = $st->fetch()) $ketFilter[] = 'Ruangan: ' . $rr['nama_ruang'];
}
if (in_array($fKondisi, ['Baik', 'Rusak Ringan', 'Rusak Berat'], true)) {
    $sql .= " AND a.kondisi = ?";
    $params[] = $fKondisi;
    $ketFilter[] = 'Kondisi: ' . $fKondisi;
}

$sql .= " ORDER BY k.kode_kategori ASC, a.kode_barang ASC, a.nup ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftarAset = $stmt->fetchAll();

// Hitung ringkasan
$totalNilai = 0;
$jmlBaik = 0;
$jmlRR = 0;
$jmlRB = 0;
foreach ($daftarAset as $a) {
    $totalNilai += (float)$a['nilai_perolehan'];
    if ($a['kondisi'] === 'Baik') $jmlBaik++;
    elseif ($a['kondisi'] === 'Rusak Ringan') $jmlRR++;
    else $jmlRB++;
}

$bulanIndo = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];
$tanggalCetak = date('d') . ' ' . $bulanIndo[(int)date('n')] . ' ' . date('Y');
$pageCssSize  = ($kertas === 'A4') ? '297mm 210mm' : '330mm 215mm';
$sheetWidth   = ($kertas === 'A4') ? '297mm' : '330mm';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Daftar Aset BMN - <?= e($profil['nama_madrasah']) ?></title>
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
        .judul { text-align: center; margin-bottom: 10px; }
        .judul h2 { margin: 0; font-size: 12pt; text-decoration: underline; }
        .judul p { margin: 4px 0 0 0; font-size: 9pt; }
        table.data { width: 100%; border-collapse: collapse; font-size: 8.8pt; }
        table.data th, table.data td { border: 1px solid #000; padding: 4pt; vertical-align: top; }
        table.data th { background: #f1f5f9; text-align: center; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .ringkasan {
            margin-top: 10px;
            font-size: 9pt;
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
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
        <div><strong>Pratinjau Laporan Daftar Aset BMN</strong> (<?= e($kertas) ?> Landscape &bull; <?= count($daftarAset) ?> unit)</div>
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
            <h2>LAPORAN DAFTAR ASET BARANG MILIK NEGARA (BMN / INVENTARIS)</h2>
            <p>
                Per Tanggal: <?= $tanggalCetak ?>
                <?= !empty($ketFilter) ? ' &nbsp;|&nbsp; ' . e(implode(' &bull; ', $ketFilter)) : ' &nbsp;|&nbsp; Seluruh Kategori &amp; Ruangan' ?>
            </p>
        </div>

        <table class="data">
            <thead>
                <tr>
                    <th width="3%">No</th>
                    <th width="13%">Kode Barang / NUP</th>
                    <th width="18%">Nama Barang</th>
                    <th width="8%">KIB</th>
                    <th width="13%">Merk / Tipe</th>
                    <th width="12%">Lokasi Ruangan</th>
                    <th width="5%">Thn</th>
                    <th width="6%">Sumber</th>
                    <th width="8%">Kondisi</th>
                    <th width="11%">Nilai Perolehan</th>
                    <th width="3%">Ket.</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftarAset)): ?>
                    <tr><td colspan="11" class="text-center" style="padding:14px;">Tidak ada data aset BMN yang sesuai filter.</td></tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($daftarAset as $a): ?>
                    <tr>
                        <td class="text-center"><?= $no++ ?></td>
                        <td style="font-family:monospace; font-size:8pt;"><?= e($a['kode_barang']) ?> / <?= (int)$a['nup'] ?></td>
                        <td><?= e($a['nama_barang']) ?></td>
                        <td class="text-center"><?= e($a['kode_kategori']) ?></td>
                        <td><?= e($a['merk_tipe'] ?: '-') ?></td>
                        <td><?= e($a['nama_ruang']) ?></td>
                        <td class="text-center"><?= e($a['tahun_perolehan']) ?></td>
                        <td class="text-center"><?= e($a['sumber_dana']) ?></td>
                        <td class="text-center"><?= e($a['kondisi']) ?></td>
                        <td class="text-right"><?= rupiah($a['nilai_perolehan']) ?></td>
                        <td><?= e($a['keterangan'] ?: '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr style="background:#f8fafc; font-weight:bold;">
                    <td colspan="9" class="text-right">TOTAL NILAI PEROLEHAN (<?= count($daftarAset) ?> UNIT)</td>
                    <td class="text-right"><?= rupiah($totalNilai) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

        <div class="ringkasan">
            <span><strong>Rekap Kondisi:</strong></span>
            <span>Baik: <strong><?= $jmlBaik ?></strong></span>
            <span>Rusak Ringan: <strong><?= $jmlRR ?></strong></span>
            <span>Rusak Berat: <strong><?= $jmlRB ?></strong></span>
        </div>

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
