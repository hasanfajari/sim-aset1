<?php
// src/modules/aset/form.php
require_once __DIR__ . '/../../config/auth.php';
requireRole(['admin', 'pengurus']);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isEdit = $id > 0;
$pageTitle = $isEdit ? 'Edit Aset Tetap' : 'Tambah Aset Tetap Baru';

$data = [
    'kode_barang'     => '',
    'nup'             => 1,
    'nama_barang'     => '',
    'kategori_id'     => '',
    'ruangan_id'      => '',
    'merk_tipe'       => '',
    'tahun_perolehan' => date('Y'),
    'sumber_dana'     => 'BOS',
    'nilai_perolehan' => 0,
    'kondisi'         => 'Baik',
    'keterangan'      => '',
    'foto_path'       => null,
];

if ($isEdit) {
    $stmt = $pdo->prepare("SELECT * FROM aset_tetap WHERE id = ?");
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) {
        die('Data aset tidak ditemukan.');
    }
    $data = $found;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode_barang     = trim($_POST['kode_barang'] ?? '');
    $nup             = (int)($_POST['nup'] ?? 1);
    $nama_barang     = trim($_POST['nama_barang'] ?? '');
    $kategori_id     = (int)($_POST['kategori_id'] ?? 0);
    $ruangan_id      = (int)($_POST['ruangan_id'] ?? 0);
    $merk_tipe       = trim($_POST['merk_tipe'] ?? '');
    $tahun_perolehan = (int)($_POST['tahun_perolehan'] ?? date('Y'));
    $sumber_dana     = $_POST['sumber_dana'] ?? 'BOS';
    $nilai_perolehan = (float)($_POST['nilai_perolehan'] ?? 0);
    $kondisi         = $_POST['kondisi'] ?? 'Baik';
    $keterangan      = trim($_POST['keterangan'] ?? '');
    $fotoPath        = $data['foto_path'];

    // Proses unggah foto fisik aset
    if (!empty($_FILES['foto']['name']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $namaFile = 'aset_' . time() . '_' . rand(100, 999) . '.' . $ext;
            $tujuan = __DIR__ . '/../../uploads/foto_aset/' . $namaFile;
            if (move_uploaded_file($_FILES['foto']['tmp_name'], $tujuan)) {
                $fotoPath = '/uploads/foto_aset/' . $namaFile;
            }
        } else {
            $error = 'Format foto harus JPG, PNG, atau WEBP.';
        }
    }

    if ($error === '') {
        try {
            if ($isEdit) {
                $stmt = $pdo->prepare("
                    UPDATE aset_tetap SET
                        kode_barang = ?, nup = ?, nama_barang = ?, kategori_id = ?, ruangan_id = ?,
                        merk_tipe = ?, tahun_perolehan = ?, sumber_dana = ?, nilai_perolehan = ?,
                        kondisi = ?, foto_path = ?, keterangan = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $kode_barang, $nup, $nama_barang, $kategori_id, $ruangan_id,
                    $merk_tipe, $tahun_perolehan, $sumber_dana, $nilai_perolehan,
                    $kondisi, $fotoPath, $keterangan, $id
                ]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO aset_tetap
                        (kode_barang, nup, nama_barang, kategori_id, ruangan_id, merk_tipe,
                         tahun_perolehan, sumber_dana, nilai_perolehan, kondisi, foto_path, keterangan)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $kode_barang, $nup, $nama_barang, $kategori_id, $ruangan_id, $merk_tipe,
                    $tahun_perolehan, $sumber_dana, $nilai_perolehan, $kondisi, $fotoPath, $keterangan
                ]);
            }
            header('Location: /modules/aset/index.php');
            exit;
        } catch (PDOException $e) {
            $error = 'Gagal menyimpan. Pastikan kombinasi Kode Barang dan NUP belum pernah terdaftar.';
        }
    }
}

$daftarKategori = $pdo->query("SELECT * FROM kategori_aset WHERE jenis = 'tetap' ORDER BY kode_kategori")->fetchAll();
$daftarRuangan  = $pdo->query("SELECT * FROM ruangan ORDER BY kode_ruang")->fetchAll();

require_once __DIR__ . '/../../layouts/header.php';
?>

<div class="max-w-3xl bg-white rounded-xl border border-slate-200 shadow-sm p-6">
    <?php if ($error): ?>
        <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="space-y-4 text-sm">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="md:col-span-2">
                <label class="block font-medium text-slate-700 mb-1">Kode Barang (BMN / Internal)</label>
                <input type="text" name="kode_barang" value="<?= e($data['kode_barang']) ?>" required
                       placeholder="cth: 3.05.02.01.002" class="w-full px-3 py-2 border rounded-lg">
            </div>
            <div>
                <label class="block font-medium text-slate-700 mb-1">NUP (No. Urut)</label>
                <input type="number" name="nup" value="<?= (int)$data['nup'] ?>" min="1" required
                       class="w-full px-3 py-2 border rounded-lg">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block font-medium text-slate-700 mb-1">Nama Barang</label>
                <input type="text" name="nama_barang" value="<?= e($data['nama_barang']) ?>" required
                       placeholder="cth: Laptop Lab Komputer" class="w-full px-3 py-2 border rounded-lg">
            </div>
            <div>
                <label class="block font-medium text-slate-700 mb-1">Merk / Tipe / Spesifikasi</label>
                <input type="text" name="merk_tipe" value="<?= e($data['merk_tipe']) ?>"
                       placeholder="cth: Lenovo IdeaPad 3 Ryzen 5" class="w-full px-3 py-2 border rounded-lg">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block font-medium text-slate-700 mb-1">Kategori KIB</label>
                <select name="kategori_id" required class="w-full px-3 py-2 border rounded-lg bg-white">
                    <option value="">-- Pilih Kategori --</option>
                    <?php foreach ($daftarKategori as $k): ?>
                        <option value="<?= $k['id'] ?>" <?= ($data['kategori_id'] == $k['id']) ? 'selected' : '' ?>>
                            <?= e($k['kode_kategori'] . ' - ' . $k['nama_kategori']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block font-medium text-slate-700 mb-1">Lokasi Ruangan</label>
                <select name="ruangan_id" required class="w-full px-3 py-2 border rounded-lg bg-white">
                    <option value="">-- Pilih Ruangan --</option>
                    <?php foreach ($daftarRuangan as $r): ?>
                        <option value="<?= $r['id'] ?>" <?= ($data['ruangan_id'] == $r['id']) ? 'selected' : '' ?>>
                            <?= e($r['kode_ruang'] . ' - ' . $r['nama_ruang']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div>
                <label class="block font-medium text-slate-700 mb-1">Tahun</label>
                <input type="number" name="tahun_perolehan" value="<?= e($data['tahun_perolehan']) ?>" min="1990" max="2099" required
                       class="w-full px-3 py-2 border rounded-lg">
            </div>
            <div>
                <label class="block font-medium text-slate-700 mb-1">Sumber Dana</label>
                <select name="sumber_dana" class="w-full px-3 py-2 border rounded-lg bg-white">
                    <?php foreach (['BOS', 'DIPA', 'Komite', 'Hibah', 'Lainnya'] as $s): ?>
                        <option value="<?= $s ?>" <?= ($data['sumber_dana'] === $s) ? 'selected' : '' ?>><?= $s ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block font-medium text-slate-700 mb-1">Nilai Perolehan (Rp)</label>
                <input type="number" name="nilai_perolehan" value="<?= (float)$data['nilai_perolehan'] ?>" min="0"
                       class="w-full px-3 py-2 border rounded-lg">
            </div>
            <div>
                <label class="block font-medium text-slate-700 mb-1">Kondisi</label>
                <select name="kondisi" class="w-full px-3 py-2 border rounded-lg bg-white">
                    <?php foreach (['Baik', 'Rusak Ringan', 'Rusak Berat'] as $kon): ?>
                        <option value="<?= $kon ?>" <?= ($data['kondisi'] === $kon) ? 'selected' : '' ?>><?= $kon ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div>
            <label class="block font-medium text-slate-700 mb-1">Foto Fisik Aset (Opsional)</label>
            <?php if (!empty($data['foto_path'])): ?>
                <img src="<?= e($data['foto_path']) ?>" alt="Foto Aset" class="h-24 mb-2 rounded border">
            <?php endif; ?>
            <input type="file" name="foto" accept="image/*" class="w-full text-xs">
        </div>

        <div>
            <label class="block font-medium text-slate-700 mb-1">Keterangan Tambahan</label>
            <textarea name="keterangan" rows="2" class="w-full px-3 py-2 border rounded-lg"><?= e($data['keterangan']) ?></textarea>
        </div>

        <div class="pt-3 flex items-center gap-3">
            <button type="submit" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg">
                Simpan Aset
            </button>
            <a href="/modules/aset/index.php" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg">
                Batal
            </a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
