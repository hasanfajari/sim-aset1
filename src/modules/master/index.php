<?php
// src/modules/master/index.php
require_once __DIR__ . '/../../config/auth.php';
requireRole(['admin', 'pengurus']);

$pageTitle = 'Master Data & Profil Madrasah';
$pesan = '';
$error = '';

// 1. Proses Simpan Profil Madrasah
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan_profil') {
    $nama_madrasah   = trim($_POST['nama_madrasah'] ?? '');
    $nsm             = trim($_POST['nsm'] ?? '');
    $npsn            = trim($_POST['npsn'] ?? '');
    $alamat          = trim($_POST['alamat'] ?? '');
    $kepala_madrasah = trim($_POST['kepala_madrasah'] ?? '');
    $nip_kamad       = trim($_POST['nip_kamad'] ?? '');
    $pengurus_barang = trim($_POST['pengurus_barang'] ?? '');
    $nip_pengurus    = trim($_POST['nip_pengurus'] ?? '');

    $profilLama = getProfilMadrasah($pdo);
    $logoPath   = $profilLama['logo_path'] ?? null;

    if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
            $dirLogo = __DIR__ . '/../../uploads/logo/';
            if (!is_dir($dirLogo)) mkdir($dirLogo, 0775, true);

            $namaFile = 'logo_madrasah_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $dirLogo . $namaFile)) {
                if (!empty($logoPath) && file_exists(__DIR__ . '/../..' . $logoPath)) {
                    @unlink(__DIR__ . '/../..' . $logoPath);
                }
                $logoPath = '/uploads/logo/' . $namaFile;
            }
        } else {
            $error = 'Format logo harus PNG, JPG, atau WEBP.';
        }
    }

    if ($error === '') {
        $stmt = $pdo->prepare("
            UPDATE pengaturan_madrasah
            SET nama_madrasah = ?, nsm = ?, npsn = ?, alamat = ?, logo_path = ?,
                kepala_madrasah = ?, nip_kamad = ?, pengurus_barang = ?, nip_pengurus = ?
            WHERE id = 1
        ");
        $stmt->execute([
            $nama_madrasah, $nsm, $npsn, $alamat, $logoPath,
            $kepala_madrasah, $nip_kamad, $pengurus_barang, $nip_pengurus
        ]);
        $pesan = 'Profil madrasah berhasil diperbarui.';
    }
}

// 2. Proses Tambah Ruangan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah_ruangan') {
    $kode = strtoupper(trim($_POST['kode_ruang'] ?? ''));
    $nama = trim($_POST['nama_ruang'] ?? '');
    $pj   = trim($_POST['pj_nama'] ?? '');
    $nip  = trim($_POST['pj_nip'] ?? '');

    if ($kode !== '' && $nama !== '') {
        try {
            $stmt = $pdo->prepare("INSERT INTO ruangan (kode_ruang, nama_ruang, pj_nama, pj_nip) VALUES (?, ?, ?, ?)");
            $stmt->execute([$kode, $nama, $pj, $nip]);
            $pesan = "Ruangan '$nama' berhasil ditambahkan.";
        } catch (PDOException $e) {
            $error = 'Kode ruangan sudah digunakan. Gunakan kode lain.';
        }
    } else {
        $error = 'Kode dan Nama Ruangan wajib diisi.';
    }
}

// 3. Proses Update (Edit) Ruangan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'update_ruangan') {
    $ruangId = (int)($_POST['ruang_id'] ?? 0);
    $kode    = strtoupper(trim($_POST['kode_ruang'] ?? ''));
    $nama    = trim($_POST['nama_ruang'] ?? '');
    $pj      = trim($_POST['pj_nama'] ?? '');
    $nip     = trim($_POST['pj_nip'] ?? '');

    if ($ruangId > 0 && $kode !== '' && $nama !== '') {
        try {
            $stmt = $pdo->prepare("
                UPDATE ruangan
                SET kode_ruang = ?, nama_ruang = ?, pj_nama = ?, pj_nip = ?
                WHERE id = ?
            ");
            $stmt->execute([$kode, $nama, $pj, $nip, $ruangId]);
            header('Location: /modules/master/index.php?msg=edit_ruang_ok');
            exit;
        } catch (PDOException $e) {
            $error = 'Gagal memperbarui ruangan. Pastikan kode ruangan tidak sama dengan ruangan lain.';
        }
    } else {
        $error = 'Kode dan Nama Ruangan wajib diisi.';
    }
}

// 4. Proses Hapus Ruangan
if (isset($_GET['hapus_ruang'])) {
    $idHapus = (int)$_GET['hapus_ruang'];
    try {
        $stmt = $pdo->prepare("DELETE FROM ruangan WHERE id = ?");
        $stmt->execute([$idHapus]);
        header('Location: /modules/master/index.php?msg=hapus_ruang_ok');
        exit;
    } catch (PDOException $e) {
        $error = 'Ruangan tidak bisa dihapus karena masih memiliki aset di dalamnya.';
    }
}

if (($_GET['msg'] ?? '') === 'edit_ruang_ok')  $pesan = 'Data ruangan berhasil diperbarui.';
if (($_GET['msg'] ?? '') === 'hapus_ruang_ok') $pesan = 'Ruangan berhasil dihapus.';

// Ambil data ruangan yang sedang diedit (jika ada parameter ?edit_ruang=ID)
$editRuang = null;
if (isset($_GET['edit_ruang'])) {
    $stmtEdit = $pdo->prepare("SELECT * FROM ruangan WHERE id = ?");
    $stmtEdit->execute([(int)$_GET['edit_ruang']]);
    $editRuang = $stmtEdit->fetch() ?: null;
}

$profil        = getProfilMadrasah($pdo);
$daftarRuangan = $pdo->query("SELECT * FROM ruangan ORDER BY kode_ruang ASC")->fetchAll();

require_once __DIR__ . '/../../layouts/header.php';
?>

<?php if ($pesan): ?>
    <div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm"><?= e($pesan) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm"><?= e($error) ?></div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Panel 1: Profil Madrasah -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <div class="flex items-center justify-between mb-4 border-b pb-2">
            <h2 class="font-bold text-slate-800">Profil &amp; Kop Madrasah</h2>
            <a href="/modules/master/tampilan.php" class="text-xs text-emerald-700 hover:underline font-medium">
                Atur Logo &amp; Background Login &rarr;
            </a>
        </div>

        <form method="POST" enctype="multipart/form-data" class="space-y-4 text-sm">
            <input type="hidden" name="aksi" value="simpan_profil">

            <div>
                <label class="block font-medium text-slate-700 mb-1">Nama Madrasah</label>
                <input type="text" name="nama_madrasah" value="<?= e($profil['nama_madrasah']) ?>" required
                       class="w-full px-3 py-2 border rounded-lg">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-medium text-slate-700 mb-1">NSM</label>
                    <input type="text" name="nsm" value="<?= e($profil['nsm'] ?? '') ?>" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label class="block font-medium text-slate-700 mb-1">NPSN</label>
                    <input type="text" name="npsn" value="<?= e($profil['npsn'] ?? '') ?>" class="w-full px-3 py-2 border rounded-lg">
                </div>
            </div>

            <div>
                <label class="block font-medium text-slate-700 mb-1">Alamat Lengkap</label>
                <textarea name="alamat" rows="2" class="w-full px-3 py-2 border rounded-lg"><?= e($profil['alamat'] ?? '') ?></textarea>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Kepala Madrasah</label>
                    <input type="text" name="kepala_madrasah" value="<?= e($profil['kepala_madrasah'] ?? '') ?>" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label class="block font-medium text-slate-700 mb-1">NIP Kepala Madrasah</label>
                    <input type="text" name="nip_kamad" value="<?= e($profil['nip_kamad'] ?? '') ?>" class="w-full px-3 py-2 border rounded-lg">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Pengurus Barang</label>
                    <input type="text" name="pengurus_barang" value="<?= e($profil['pengurus_barang'] ?? '') ?>" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label class="block font-medium text-slate-700 mb-1">NIP Pengurus Barang</label>
                    <input type="text" name="nip_pengurus" value="<?= e($profil['nip_pengurus'] ?? '') ?>" class="w-full px-3 py-2 border rounded-lg">
                </div>
            </div>

            <div>
                <label class="block font-medium text-slate-700 mb-1">Logo Madrasah (PNG/JPG)</label>
                <?php if (!empty($profil['logo_path'])): ?>
                    <img src="<?= e($profil['logo_path']) ?>" alt="Logo" class="h-14 mb-2 border rounded p-1">
                <?php endif; ?>
                <input type="file" name="logo" accept="image/*" class="w-full text-xs">
            </div>

            <button type="submit" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg">
                Simpan Profil
            </button>
        </form>
    </div>

    <!-- Panel 2: Master Ruangan (Tambah + Edit + Hapus) -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <div class="flex items-center justify-between mb-4 border-b pb-2">
            <h2 class="font-bold text-slate-800">Master Ruangan (Lokasi KIR)</h2>
            <?php if ($editRuang): ?>
                <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-700 text-xs font-semibold">Mode Edit</span>
            <?php endif; ?>
        </div>

        <form method="POST"
              class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-5 text-sm p-4 rounded-lg border <?= $editRuang ? 'bg-blue-50/70 border-blue-300 ring-2 ring-blue-100' : 'bg-slate-50 border-slate-200' ?>">
            <input type="hidden" name="aksi" value="<?= $editRuang ? 'update_ruangan' : 'tambah_ruangan' ?>">
            <?php if ($editRuang): ?>
                <input type="hidden" name="ruang_id" value="<?= (int)$editRuang['id'] ?>">
            <?php endif; ?>

            <div>
                <label class="block text-xs text-slate-500 mb-1">Kode Ruangan</label>
                <input type="text" name="kode_ruang" required
                       value="<?= e($editRuang['kode_ruang'] ?? '') ?>"
                       placeholder="cth: R-KLS1A" class="w-full px-3 py-2 border rounded-lg bg-white">
            </div>
            <div>
                <label class="block text-xs text-slate-500 mb-1">Nama Ruangan</label>
                <input type="text" name="nama_ruang" required
                       value="<?= e($editRuang['nama_ruang'] ?? '') ?>"
                       placeholder="cth: Kelas 1A" class="w-full px-3 py-2 border rounded-lg bg-white">
            </div>
            <div>
                <label class="block text-xs text-slate-500 mb-1">Nama Penanggung Jawab</label>
                <input type="text" name="pj_nama"
                       value="<?= e($editRuang['pj_nama'] ?? '') ?>"
                       placeholder="Nama Penanggung Jawab" class="w-full px-3 py-2 border rounded-lg bg-white">
            </div>
            <div>
                <label class="block text-xs text-slate-500 mb-1">NIP Penanggung Jawab</label>
                <input type="text" name="pj_nip"
                       value="<?= e($editRuang['pj_nip'] ?? '') ?>"
                       placeholder="NIP Penanggung Jawab" class="w-full px-3 py-2 border rounded-lg bg-white">
            </div>

            <div class="sm:col-span-2 flex items-center gap-2 pt-1">
                <button type="submit"
                        class="px-4 py-2 <?= $editRuang ? 'bg-blue-600 hover:bg-blue-700' : 'bg-slate-800 hover:bg-slate-900' ?> text-white font-medium rounded-lg text-xs">
                    <?= $editRuang ? 'Simpan Perubahan Ruangan' : '+ Tambah Ruangan' ?>
                </button>
                <?php if ($editRuang): ?>
                    <a href="/modules/master/index.php"
                       class="px-4 py-2 bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 rounded-lg text-xs font-medium">
                        Batal
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <div class="overflow-x-auto max-h-[30rem] overflow-y-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-slate-600 border-b text-xs uppercase sticky top-0">
                    <tr>
                        <th class="py-2 px-3">Kode</th>
                        <th class="py-2 px-3">Nama Ruangan</th>
                        <th class="py-2 px-3">Penanggung Jawab</th>
                        <th class="py-2 px-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php foreach ($daftarRuangan as $r): ?>
                    <?php $sedangDiedit = ($editRuang && (int)$editRuang['id'] === (int)$r['id']); ?>
                    <tr class="<?= $sedangDiedit ? 'bg-blue-50/70' : 'hover:bg-slate-50' ?>">
                        <td class="py-2.5 px-3 font-mono text-xs"><?= e($r['kode_ruang']) ?></td>
                        <td class="py-2.5 px-3 font-medium"><?= e($r['nama_ruang']) ?></td>
                        <td class="py-2.5 px-3 text-xs">
                            <div class="text-slate-700"><?= e($r['pj_nama'] ?: '-') ?></div>
                            <?php if (!empty($r['pj_nip'])): ?>
                                <div class="text-[11px] text-slate-400">NIP: <?= e($r['pj_nip']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="py-2.5 px-3 text-right whitespace-nowrap space-x-2 text-xs">
                            <a href="?edit_ruang=<?= $r['id'] ?>" class="text-blue-600 hover:underline font-medium">Edit</a>
                            <a href="?hapus_ruang=<?= $r['id'] ?>" onclick="return confirm('Hapus ruangan ini?')"
                               class="text-red-600 hover:underline">Hapus</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>