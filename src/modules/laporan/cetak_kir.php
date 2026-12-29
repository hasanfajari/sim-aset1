<?php
// src/modules/laporan/cetak_kir.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$ruanganId = isset($_GET['ruangan_id']) ? (int)$_GET['ruangan_id'] : 0;
$kertas    = ($_GET['kertas'] ?? 'F4') === 'A4' ? 'A4' : 'F4';

$stmtR = $pdo->prepare("SELECT * FROM ruangan WHERE id = ?");
$stmtR->execute([$ruanganId]);
$ruangan = $stmtR->fetch();

if (!$ruangan) {
    die('Ruangan tidak ditemukan.');
}

$profil = getProfilMadrasah($pdo);

// Ambil daftar aset aktif di ruangan tersebut
$stmtA = $pdo->prepare("
    SELECT a.*, k.kode_kategori
    FROM aset_tetap a
    JOIN kategori_aset k ON a.kategori_id = k.id
    WHERE a.ruangan_id = ? AND a.status != 'Dihapus'
    ORDER BY a.nama_barang ASC, a.nup ASC
");
$stmtA->execute([$ruanganId]);
$daftarAset = $stmtA->fetchAll();

// Format tanggal Indonesia
$bulanIndo = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];
$tanggalCetak = date('d') . ' ' . $bulanIndo[(int)date('n')] . ' ' . date('Y');
$pageCssSize  = ($kertas === 'A4') ? '210mm 297mm' : '215mm 330mm';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>KIR - <?= e($ruangan['nama_ruang']) ?></title>
    <style>
        @page {
            size: <?= $pageCssSize ?>;
            margin: 15mm 15mm 15mm 15mm;
        }
        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 11pt;
            color: #000;
            background: #e2e8f0;
            margin: 0;
            padding: 20px;
        }
        .toolbar {
            max-width: 215mm;
            margin: 0 auto 15px auto;
            background: #fff;
            padding: 12px 16px;
            border-radius: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-family: sans-serif;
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
            font-size: 13px;
        }
        .sheet {
            width: <?= ($kertas === 'A4') ? '210mm' : '215mm' ?>;
            min-height: <?= ($kertas === 'A4') ? '297mm' : '330mm' ?>;
            margin: 0 auto;
            background: #fff;
            padding: 15mm;
            box-sizing: border-box;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
        }
        .kop {
            display: flex;
            align-items: center;
            border-bottom: 3px double #000;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }
        .kop img {
            height: 68px;
            margin-right: 14px;
        }
        .kop-text {
            flex: 1;
            text-align: center;
        }
        .kop-text h1 {
            margin: 0;
            font-size: 15pt;
            text-transform: uppercase;
        }
        .kop-text p {
            margin: 2px 0 0 0;
            font-size: 10pt;
        }
        .judul {
            text-align: center;
            margin-bottom: 14px;
        }
        .judul h2 {
            margin: 0;
            font-size: 13pt;
            text-decoration: underline;
        }
        .meta {
            width: 100%;
            margin-bottom: 10px;
            font-size: 10.5pt;
        }
        .meta td {
            padding: 2px 4px;
        }
        table.data {
            width: 100%;
            border-collapse: collapse;
            font-size: 10pt;
        }
        table.data th, table.data td {
            border: 1px solid #000;
            padding: 5px 6px;
        }
        table.data th {
            background: #f1f5f9;
            text-align: center;
        }
        .ttd-wrap {
            margin-top: 28px;
            width: 100%;
            display: flex;
            justify-content: space-between;
            page-break-inside: avoid;
        }
        .ttd-box {
            width: 44%;
            text-align: center;
        }
        .ttd-space {
            height: 65px;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .sheet { box-shadow: none; width: auto; min-height: auto; padding: 0; margin: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong>Pratinjau KIR (<?= e($kertas) ?>)</strong> &mdash; <?= e($ruangan['nama_ruang']) ?>
        </div>
        <button class="btn" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <div class="sheet">
        <!-- Kop Madrasah -->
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
            <h2>KARTU INVENTARIS RUANGAN (KIR)</h2>
        </div>

        <table class="meta">
            <tr>
                <td width="18%"><strong>Nama Ruangan</strong></td>
                <td width="37%">: <?= e($ruangan['nama_ruang']) ?></td>
                <td width="18%"><strong>Kode Ruangan</strong></td>
                <td width="27%">: <?= e($ruangan['kode_ruang']) ?></td>
            </tr>
            <tr>
                <td><strong>Penanggung Jawab</strong></td>
                <td>: <?= e($ruangan['pj_nama'] ?: '-') ?></td>
                <td><strong>Tanggal Cetak</strong></td>
                <td>: <?= $tanggalCetak ?></td>
            </tr>
        </table>

        <table class="data">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th width="16%">Kode Barang / NUP</th>
                    <th width="26%">Nama Barang</th>
                    <th width="18%">Merk / Tipe</th>
                    <th width="8%">Tahun</th>
                    <th width="10%">Sumber</th>
                    <th width="17%">Kondisi &amp; Ket.</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftarAset)): ?>
                    <tr>
                        <td colspan="7" style="text-align:center; padding:16px;">Tidak ada aset terdaftar di ruangan ini.</td>
                    </tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($daftarAset as $a): ?>
                    <tr>
                        <td style="text-align:center;"><?= $no++ ?></td>
                        <td style="font-family:monospace; font-size:9pt;"><?= e($a['kode_barang']) ?> / <?= (int)$a['nup'] ?></td>
                        <td><?= e($a['nama_barang']) ?></td>
                        <td><?= e($a['merk_tipe'] ?: '-') ?></td>
                        <td style="text-align:center;"><?= e($a['tahun_perolehan']) ?></td>
                        <td style="text-align:center;"><?= e($a['sumber_dana']) ?></td>
                        <td>
                            <strong><?= e($a['kondisi']) ?></strong>
                            <?= !empty($a['keterangan']) ? '<br><small>' . e($a['keterangan']) . '</small>' : '' ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <p style="font-size:9.5pt; margin-top:10px;">
            <em>Catatan: Dilarang memindahkan barang inventaris dari ruangan ini tanpa sepengetahuan Pengurus Barang / Sarpras.</em>
        </p>

        <!-- Blok Tanda Tangan -->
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
                <div>Penanggung Jawab Ruangan</div>
                <div class="ttd-space"></div>
                <div><strong><u><?= e($ruangan['pj_nama'] ?: ($profil['pengurus_barang'] ?: '..............................')) ?></u></strong></div>
                <div>NIP. <?= e($ruangan['pj_nip'] ?: ($profil['nip_pengurus'] ?: '..............................')) ?></div>
            </div>
        </div>
    </div>
</body>
</html>
