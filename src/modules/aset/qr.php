<?php
// src/modules/aset/qr.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$profil = getProfilMadrasah($pdo);
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$ruanganId = isset($_GET['ruangan_id']) && $_GET['ruangan_id'] !== '' ? (int)$_GET['ruangan_id'] : 0;

$sql = "
    SELECT a.*, r.kode_ruang, r.nama_ruang
    FROM aset_tetap a
    JOIN ruangan r ON a.ruangan_id = r.id
    WHERE 1=1
";
$params = [];

if ($id > 0) {
    $sql .= " AND a.id = ?";
    $params[] = $id;
} elseif ($ruanganId > 0) {
    $sql .= " AND a.ruangan_id = ?";
    $params[] = $ruanganId;
}

$sql .= " ORDER BY r.kode_ruang, a.kode_barang, a.nup";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cetak Stiker QR Aset</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: white; }
            .stiker { break-inside: avoid; }
        }
    </style>
</head>
<body class="bg-slate-100 p-6">
    <div class="no-print max-w-5xl mx-auto mb-5 flex items-center justify-between bg-white p-4 rounded-xl border">
        <div>
            <h1 class="font-bold text-slate-800">Pratinjau Cetak Stiker QR Aset</h1>
            <p class="text-xs text-slate-500">Total <?= count($items) ?> label siap cetak.</p>
        </div>
        <button onclick="window.print()" class="px-4 py-2 bg-emerald-600 text-white font-semibold rounded-lg text-sm">
            Cetak / Simpan PDF
        </button>
    </div>

    <div class="max-w-5xl mx-auto grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
        <?php foreach ($items as $item): ?>
        <?php
            $qrText = "ASET: {$item['nama_barang']} | KODE: {$item['kode_barang']}-{$item['nup']} | RUANG: {$item['nama_ruang']} | THN: {$item['tahun_perolehan']}";
        ?>
        <div class="stiker bg-white border-2 border-slate-800 rounded-lg p-3 flex items-center gap-3">
            <div id="qr-<?= $item['id'] ?>" class="flex-shrink-0"></div>
            <div class="min-w-0 text-[11px] leading-tight">
                <div class="font-bold uppercase text-[10px] text-emerald-800 truncate border-b border-slate-300 pb-1 mb-1">
                    <?= e($profil['nama_madrasah']) ?>
                </div>
                <div class="font-bold text-slate-900 truncate"><?= e($item['nama_barang']) ?></div>
                <div class="font-mono text-[10px] text-slate-700 mt-0.5">
                    <?= e($item['kode_barang']) ?> / NUP <?= (int)$item['nup'] ?>
                </div>
                <div class="text-slate-600 mt-0.5 truncate"><?= e($item['nama_ruang']) ?></div>
                <div class="text-slate-500 text-[10px] mt-0.5">
                    Thn <?= e($item['tahun_perolehan']) ?> &bull; <?= e($item['sumber_dana']) ?>
                </div>
            </div>
        </div>
        <script>
            new QRCode(document.getElementById("qr-<?= $item['id'] ?>"), {
                text: <?= json_encode($qrText) ?>,
                width: 72,
                height: 72,
                correctLevel: QRCode.CorrectLevel.M
            });
        </script>
        <?php endforeach; ?>
    </div>
</body>
</html>
