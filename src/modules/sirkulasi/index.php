<?php
// src/modules/sirkulasi/index.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$pageTitle = 'Sirkulasi: Peminjaman & Pemeliharaan Aset';
$bisaEdit = in_array($_SESSION['user']['role'], ['admin', 'pengurus'], true);
$tab = ($_GET['tab'] ?? 'peminjaman') === 'pemeliharaan' ? 'pemeliharaan' : 'peminjaman';
$pesan = '';
$error = '';

if (($_GET['msg'] ?? '') === 'hapus_pinjam_ok') $pesan = 'Data peminjaman berhasil dihapus.';
if (($_GET['msg'] ?? '') === 'hapus_servis_ok') $pesan = 'Log pemeliharaan berhasil dihapus.';

// =========================================================
// A. AKSI HAPUS (GET)
// =========================================================

// 1. Hapus Peminjaman
if (isset($_GET['hapus_pinjam']) && $bisaEdit) {
    $hapusId = (int)$_GET['hapus_pinjam'];
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT aset_id, status FROM peminjaman WHERE id = ? FOR UPDATE");
        $stmt->execute([$hapusId]);
        $row = $stmt->fetch();

        if ($row) {
            $pdo->prepare("DELETE FROM peminjaman WHERE id = ?")->execute([$hapusId]);
            if ($row['status'] === 'Dipinjam') {
                $pdo->prepare("UPDATE aset_tetap SET status = 'Aktif' WHERE id = ?")->execute([$row['aset_id']]);
            }
        }
        $pdo->commit();
        header('Location: /modules/sirkulasi/index.php?tab=peminjaman&msg=hapus_pinjam_ok');
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'Gagal menghapus data peminjaman.';
    }
}

// 2. Hapus Pemeliharaan / Servis
if (isset($_GET['hapus_servis']) && $bisaEdit) {
    $hapusId = (int)$_GET['hapus_servis'];
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT aset_id, status FROM pemeliharaan WHERE id = ? FOR UPDATE");
        $stmt->execute([$hapusId]);
        $row = $stmt->fetch();

        if ($row) {
            $pdo->prepare("DELETE FROM pemeliharaan WHERE id = ?")->execute([$hapusId]);
            if ($row['status'] !== 'Selesai') {
                $pdo->prepare("UPDATE aset_tetap SET status = 'Aktif' WHERE id = ?")->execute([$row['aset_id']]);
            }
        }
        $pdo->commit();
        header('Location: /modules/sirkulasi/index.php?tab=pemeliharaan&msg=hapus_servis_ok');
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'Gagal menghapus log pemeliharaan.';
    }
}

// =========================================================
// B. AKSI SIMPAN & UPDATE (POST)
// =========================================================

// 1. Tambah Peminjaman Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'pinjam_aset' && $bisaEdit) {
    $asetId    = (int)($_POST['aset_id'] ?? 0);
    $peminjam  = trim($_POST['peminjam_nama'] ?? '');
    $keperluan = trim($_POST['keperluan'] ?? '');
    $tglPinjam = str_replace('T', ' ', $_POST['tanggal_pinjam'] ?? date('Y-m-d H:i:s'));
    $batasKmb  = str_replace('T', ' ', $_POST['batas_kembali'] ?? date('Y-m-d H:i:s'));

    if ($asetId > 0 && $peminjam !== '') {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO peminjaman (aset_id, peminjam_nama, keperluan, tanggal_pinjam, batas_kembali, status, petugas_id)
                VALUES (?, ?, ?, ?, ?, 'Dipinjam', ?)
            ");
            $stmt->execute([$asetId, $peminjam, $keperluan, $tglPinjam, $batasKmb, $_SESSION['user']['id']]);

            $pdo->prepare("UPDATE aset_tetap SET status = 'Dipinjam' WHERE id = ?")->execute([$asetId]);
            $pdo->commit();
            $pesan = 'Peminjaman berhasil dicatat.';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Gagal mencatat peminjaman.';
        }
    }
}

// 2. Update Peminjaman (Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'update_pinjam' && $bisaEdit) {
    $pinjamId   = (int)($_POST['pinjam_id'] ?? 0);
    $asetBaruId = (int)($_POST['aset_id'] ?? 0);
    $peminjam   = trim($_POST['peminjam_nama'] ?? '');
    $keperluan  = trim($_POST['keperluan'] ?? '');
    $tglPinjam  = str_replace('T', ' ', $_POST['tanggal_pinjam'] ?? '');
    $batasKmb   = str_replace('T', ' ', $_POST['batas_kembali'] ?? '');
    $kondisiKmb = $_POST['kondisi_kembali'] ?? null;

    if ($pinjamId > 0 && $asetBaruId > 0 && $peminjam !== '') {
        try {
            $pdo->beginTransaction();
            $stmtOld = $pdo->prepare("SELECT aset_id, status FROM peminjaman WHERE id = ? FOR UPDATE");
            $stmtOld->execute([$pinjamId]);
            $old = $stmtOld->fetch();

            if (!$old) {
                throw new Exception('Data peminjaman tidak ditemukan.');
            }

            // Jika barang diganti saat status masih Dipinjam, perbarui status kedua aset
            if ($old['status'] === 'Dipinjam' && (int)$old['aset_id'] !== $asetBaruId) {
                $pdo->prepare("UPDATE aset_tetap SET status = 'Aktif' WHERE id = ?")->execute([$old['aset_id']]);
                $pdo->prepare("UPDATE aset_tetap SET status = 'Dipinjam' WHERE id = ?")->execute([$asetBaruId]);
            }

            if ($old['status'] === 'Dikembalikan' && in_array($kondisiKmb, ['Baik', 'Rusak Ringan', 'Rusak Berat'], true)) {
                $pdo->prepare("
                    UPDATE peminjaman
                    SET aset_id = ?, peminjam_nama = ?, keperluan = ?, tanggal_pinjam = ?, batas_kembali = ?, kondisi_kembali = ?
                    WHERE id = ?
                ")->execute([$asetBaruId, $peminjam, $keperluan, $tglPinjam, $batasKmb, $kondisiKmb, $pinjamId]);

                $pdo->prepare("UPDATE aset_tetap SET kondisi = ? WHERE id = ?")->execute([$kondisiKmb, $asetBaruId]);
            } else {
                $pdo->prepare("
                    UPDATE peminjaman
                    SET aset_id = ?, peminjam_nama = ?, keperluan = ?, tanggal_pinjam = ?, batas_kembali = ?
                    WHERE id = ?
                ")->execute([$asetBaruId, $peminjam, $keperluan, $tglPinjam, $batasKmb, $pinjamId]);
            }

            $pdo->commit();
            $pesan = 'Data peminjaman berhasil diperbarui.';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $e->getMessage();
        }
    } else {
        $error = 'Lengkapi data peminjaman dengan benar.';
    }
}

// 3. Pengembalian Aset
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'kembali_aset' && $bisaEdit) {
    $pinjamId = (int)($_POST['pinjam_id'] ?? 0);
    $asetId   = (int)($_POST['aset_id'] ?? 0);
    $kondisi  = $_POST['kondisi_kembali'] ?? 'Baik';

    try {
        $pdo->beginTransaction();
        $pdo->prepare("
            UPDATE peminjaman SET status = 'Dikembalikan', tanggal_kembali = NOW(), kondisi_kembali = ?
            WHERE id = ?
        ")->execute([$kondisi, $pinjamId]);

        $pdo->prepare("UPDATE aset_tetap SET status = 'Aktif', kondisi = ? WHERE id = ?")->execute([$kondisi, $asetId]);
        $pdo->commit();
        $pesan = 'Pengembalian aset berhasil dicatat.';
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'Gagal memproses pengembalian.';
    }
}

// 4. Tambah Pemeliharaan / Servis Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah_servis' && $bisaEdit) {
    $asetId   = (int)($_POST['aset_id'] ?? 0);
    $tglLapor = $_POST['tanggal_lapor'] ?? date('Y-m-d');
    $keluhan  = trim($_POST['keluhan'] ?? '');
    $vendor   = trim($_POST['vendor'] ?? '');
    $biaya    = (float)($_POST['biaya'] ?? 0);

    if ($asetId > 0 && $keluhan !== '') {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("
                INSERT INTO pemeliharaan (aset_id, tanggal_lapor, keluhan, vendor, biaya, status, petugas_id)
                VALUES (?, ?, ?, ?, ?, 'Proses', ?)
            ")->execute([$asetId, $tglLapor, $keluhan, $vendor, $biaya, $_SESSION['user']['id']]);

            $pdo->prepare("UPDATE aset_tetap SET status = 'Perbaikan' WHERE id = ?")->execute([$asetId]);
            $pdo->commit();
            $tab = 'pemeliharaan';
            $pesan = 'Log pemeliharaan berhasil ditambahkan.';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Gagal mencatat pemeliharaan.';
        }
    }
}

// 5. Update Pemeliharaan / Servis (Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'update_servis' && $bisaEdit) {
    $servisId   = (int)($_POST['servis_id'] ?? 0);
    $asetBaruId = (int)($_POST['aset_id'] ?? 0);
    $tglLapor   = $_POST['tanggal_lapor'] ?? date('Y-m-d');
    $keluhan    = trim($_POST['keluhan'] ?? '');
    $vendor     = trim($_POST['vendor'] ?? '');
    $biaya      = (float)($_POST['biaya'] ?? 0);
    $statusBaru = $_POST['status'] ?? 'Proses';
    $tindakan   = trim($_POST['tindakan'] ?? '');
    $tglSelesai = !empty($_POST['tanggal_selesai']) ? $_POST['tanggal_selesai'] : null;

    if ($servisId > 0 && $asetBaruId > 0 && $keluhan !== '') {
        try {
            $pdo->beginTransaction();
            $stmtOld = $pdo->prepare("SELECT aset_id, status FROM pemeliharaan WHERE id = ? FOR UPDATE");
            $stmtOld->execute([$servisId]);
            $old = $stmtOld->fetch();

            if (!$old) {
                throw new Exception('Data pemeliharaan tidak ditemukan.');
            }

            if ($statusBaru === 'Selesai' && !$tglSelesai) {
                $tglSelesai = date('Y-m-d');
            }
            if ($statusBaru !== 'Selesai') {
                $tglSelesai = null;
            }

            $pdo->prepare("
                UPDATE pemeliharaan
                SET aset_id = ?, tanggal_lapor = ?, keluhan = ?, vendor = ?, biaya = ?,
                    status = ?, tindakan = ?, tanggal_selesai = ?
                WHERE id = ?
            ")->execute([
                $asetBaruId, $tglLapor, $keluhan, $vendor, $biaya,
                $statusBaru, $tindakan ?: null, $tglSelesai, $servisId
            ]);

            // Jika barang diganti, pulihkan aset lama
            if ((int)$old['aset_id'] !== $asetBaruId) {
                $pdo->prepare("UPDATE aset_tetap SET status = 'Aktif' WHERE id = ?")->execute([$old['aset_id']]);
            }

            // Sinkronkan status aset baru
            if ($statusBaru === 'Selesai') {
                $pdo->prepare("UPDATE aset_tetap SET status = 'Aktif', kondisi = 'Baik' WHERE id = ?")->execute([$asetBaruId]);
            } else {
                $pdo->prepare("UPDATE aset_tetap SET status = 'Perbaikan' WHERE id = ?")->execute([$asetBaruId]);
            }

            $pdo->commit();
            $tab = 'pemeliharaan';
            $pesan = 'Log pemeliharaan berhasil diperbarui.';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $e->getMessage();
        }
    } else {
        $tab = 'pemeliharaan';
        $error = 'Lengkapi data pemeliharaan dengan benar.';
    }
}

// 6. Tandai Selesai Pemeliharaan (Quick Action)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'selesai_servis' && $bisaEdit) {
    $servisId = (int)($_POST['servis_id'] ?? 0);
    $asetId   = (int)($_POST['aset_id'] ?? 0);
    $tindakan = trim($_POST['tindakan'] ?? 'Selesai diperbaiki');
    $biaya    = (float)($_POST['biaya'] ?? 0);

    try {
        $pdo->beginTransaction();
        $pdo->prepare("
            UPDATE pemeliharaan SET status = 'Selesai', tindakan = ?, biaya = ?, tanggal_selesai = CURDATE()
            WHERE id = ?
        ")->execute([$tindakan, $biaya, $servisId]);

        $pdo->prepare("UPDATE aset_tetap SET status = 'Aktif', kondisi = 'Baik' WHERE id = ?")->execute([$asetId]);
        $pdo->commit();
        $tab = 'pemeliharaan';
        $pesan = 'Pemeliharaan ditandai selesai dan aset kembali Aktif.';
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'Gagal memperbarui status pemeliharaan.';
    }
}

// =========================================================
// C. AMBIL DATA UNTUK FORM EDIT & TABEL
// =========================================================

$editPinjam = null;
if (isset($_GET['edit_pinjam']) && $bisaEdit) {
    $stmt = $pdo->prepare("SELECT * FROM peminjaman WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_pinjam']]);
    $editPinjam = $stmt->fetch() ?: null;
    if ($editPinjam) $tab = 'peminjaman';
}

$editServis = null;
if (isset($_GET['edit_servis']) && $bisaEdit) {
    $stmt = $pdo->prepare("SELECT * FROM pemeliharaan WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_servis']]);
    $editServis = $stmt->fetch() ?: null;
    if ($editServis) $tab = 'pemeliharaan';
}

// Ambil aset aktif + aset yang sedang diedit agar tetap muncul di pilihan dropdown
$extraAsetId = 0;
if ($editPinjam) $extraAsetId = (int)$editPinjam['aset_id'];
if ($editServis) $extraAsetId = (int)$editServis['aset_id'];

$stmtAset = $pdo->prepare("
    SELECT a.id, a.kode_barang, a.nup, a.nama_barang, r.nama_ruang
    FROM aset_tetap a
    JOIN ruangan r ON a.ruangan_id = r.id
    WHERE a.status = 'Aktif' OR a.id = ?
    ORDER BY a.nama_barang ASC
");
$stmtAset->execute([$extraAsetId]);
$asetTersedia = $stmtAset->fetchAll();

$daftarPinjam = $pdo->query("
    SELECT p.*, a.kode_barang, a.nup, a.nama_barang
    FROM peminjaman p
    JOIN aset_tetap a ON p.aset_id = a.id
    ORDER BY FIELD(p.status, 'Dipinjam', 'Dikembalikan'), p.tanggal_pinjam DESC
    LIMIT 50
")->fetchAll();

$daftarServis = $pdo->query("
    SELECT s.*, a.kode_barang, a.nup, a.nama_barang
    FROM pemeliharaan s
    JOIN aset_tetap a ON s.aset_id = a.id
    ORDER BY FIELD(s.status, 'Dilaporkan', 'Proses', 'Selesai'), s.tanggal_lapor DESC
    LIMIT 50
")->fetchAll();

require_once __DIR__ . '/../../layouts/header.php';
?>

<!-- Tab Navigasi -->
<div class="flex gap-2 mb-5 border-b border-slate-200">
    <a href="?tab=peminjaman" class="px-4 py-2.5 text-sm font-semibold border-b-2 <?= $tab === 'peminjaman' ? 'border-emerald-600 text-emerald-700' : 'border-transparent text-slate-500 hover:text-slate-800' ?>">
        Peminjaman Aset
    </a>
    <a href="?tab=pemeliharaan" class="px-4 py-2.5 text-sm font-semibold border-b-2 <?= $tab === 'pemeliharaan' ? 'border-emerald-600 text-emerald-700' : 'border-transparent text-slate-500 hover:text-slate-800' ?>">
        Log Pemeliharaan / Servis
    </a>
</div>

<?php if ($pesan): ?>
    <div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm"><?= e($pesan) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($tab === 'peminjaman'): ?>
    <!-- FORM TAMBAH / EDIT PEMINJAMAN -->
    <?php if ($bisaEdit): ?>
    <div class="bg-white rounded-xl border <?= $editPinjam ? 'border-blue-400 ring-2 ring-blue-100' : 'border-slate-200' ?> shadow-sm p-5 mb-6">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-bold text-slate-800 text-sm">
                <?= $editPinjam ? 'Edit Data Peminjaman #' . (int)$editPinjam['id'] : 'Catat Peminjaman Baru' ?>
            </h2>
            <?php if ($editPinjam): ?>
                <a href="?tab=peminjaman" class="text-xs text-slate-500 hover:text-slate-800 underline">Batal Edit</a>
            <?php endif; ?>
        </div>

        <form method="POST" class="grid grid-cols-1 md:grid-cols-6 gap-3 text-sm">
            <input type="hidden" name="aksi" value="<?= $editPinjam ? 'update_pinjam' : 'pinjam_aset' ?>">
            <?php if ($editPinjam): ?>
                <input type="hidden" name="pinjam_id" value="<?= (int)$editPinjam['id'] ?>">
            <?php endif; ?>

            <div class="md:col-span-2">
                <label class="block text-xs text-slate-500 mb-1">Barang Inventaris</label>
                <select name="aset_id" required class="w-full px-3 py-2 border rounded-lg bg-white">
                    <option value="">-- Pilih Aset --</option>
                    <?php foreach ($asetTersedia as $a): ?>
                        <option value="<?= $a['id'] ?>" <?= ($editPinjam && (int)$editPinjam['aset_id'] === (int)$a['id']) ? 'selected' : '' ?>>
                            <?= e($a['nama_barang'] . ' (' . $a['kode_barang'] . '-' . $a['nup'] . ') - ' . $a['nama_ruang']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs text-slate-500 mb-1">Nama Peminjam</label>
                <input type="text" name="peminjam_nama" required
                       value="<?= e($editPinjam['peminjam_nama'] ?? '') ?>"
                       placeholder="Nama Peminjam" class="w-full px-3 py-2 border rounded-lg">
            </div>

            <div>
                <label class="block text-xs text-slate-500 mb-1">Keperluan</label>
                <input type="text" name="keperluan"
                       value="<?= e($editPinjam['keperluan'] ?? '') ?>"
                       placeholder="Keperluan (cth: Rapat)" class="w-full px-3 py-2 border rounded-lg">
            </div>

            <div>
                <label class="block text-xs text-slate-500 mb-1">Waktu Pinjam</label>
                <input type="datetime-local" name="tanggal_pinjam" required
                       value="<?= $editPinjam ? date('Y-m-d\TH:i', strtotime($editPinjam['tanggal_pinjam'])) : date('Y-m-d\TH:i') ?>"
                       class="w-full px-3 py-2 border rounded-lg">
            </div>

            <div>
                <label class="block text-xs text-slate-500 mb-1">Batas Kembali</label>
                <input type="datetime-local" name="batas_kembali" required
                       value="<?= $editPinjam ? date('Y-m-d\TH:i', strtotime($editPinjam['batas_kembali'])) : date('Y-m-d\T16:00') ?>"
                       class="w-full px-3 py-2 border rounded-lg">
            </div>

            <?php if ($editPinjam && $editPinjam['status'] === 'Dikembalikan'): ?>
            <div class="md:col-span-2">
                <label class="block text-xs text-slate-500 mb-1">Kondisi Saat Dikembalikan</label>
                <select name="kondisi_kembali" class="w-full px-3 py-2 border rounded-lg bg-white">
                    <?php foreach (['Baik', 'Rusak Ringan', 'Rusak Berat'] as $k): ?>
                        <option value="<?= $k ?>" <?= ($editPinjam['kondisi_kembali'] === $k) ? 'selected' : '' ?>><?= $k ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="md:col-span-6 flex items-center gap-2 pt-1">
                <button type="submit" class="px-4 py-2 <?= $editPinjam ? 'bg-blue-600 hover:bg-blue-700' : 'bg-emerald-600 hover:bg-emerald-700' ?> text-white font-semibold rounded-lg">
                    <?= $editPinjam ? 'Simpan Perubahan' : '+ Catat Peminjaman' ?>
                </button>
                <?php if ($editPinjam): ?>
                    <a href="?tab=peminjaman" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg">Batal</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <!-- TABEL DAFTAR PEMINJAMAN -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-slate-600 border-b text-xs uppercase">
                    <tr>
                        <th class="py-3 px-4">Barang</th>
                        <th class="py-3 px-4">Peminjam & Keperluan</th>
                        <th class="py-3 px-4">Waktu Pinjam / Batas</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php if (empty($daftarPinjam)): ?>
                        <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada data peminjaman.</td></tr>
                    <?php else: ?>
                        <?php foreach ($daftarPinjam as $p): ?>
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-4">
                                <div class="font-semibold"><?= e($p['nama_barang']) ?></div>
                                <div class="font-mono text-xs text-slate-400"><?= e($p['kode_barang']) ?> / NUP <?= (int)$p['nup'] ?></div>
                            </td>
                            <td class="py-2.5 px-4">
                                <div class="font-medium"><?= e($p['peminjam_nama']) ?></div>
                                <div class="text-xs text-slate-500"><?= e($p['keperluan'] ?: '-') ?></div>
                            </td>
                            <td class="py-2.5 px-4 text-xs">
                                <div>Pinjam: <?= e($p['tanggal_pinjam']) ?></div>
                                <div class="text-slate-500">Batas: <?= e($p['batas_kembali']) ?></div>
                            </td>
                            <td class="py-2.5 px-4">
                                <?php if ($p['status'] === 'Dipinjam'): ?>
                                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-blue-100 text-blue-700">Dipinjam</span>
                                <?php else: ?>
                                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-100 text-emerald-700">Dikembalikan (<?= e($p['kondisi_kembali']) ?>)</span>
                                    <div class="text-[11px] text-slate-400 mt-0.5"><?= e($p['tanggal_kembali'] ?: '') ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-4 text-right whitespace-nowrap">
                                <?php if ($bisaEdit): ?>
                                    <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                        <?php if ($p['status'] === 'Dipinjam'): ?>
                                            <form method="POST" class="inline-flex items-center gap-1">
                                                <input type="hidden" name="aksi" value="kembali_aset">
                                                <input type="hidden" name="pinjam_id" value="<?= $p['id'] ?>">
                                                <input type="hidden" name="aset_id" value="<?= $p['aset_id'] ?>">
                                                <select name="kondisi_kembali" class="text-xs border rounded px-1.5 py-1 bg-white">
                                                    <option value="Baik">Baik</option>
                                                    <option value="Rusak Ringan">Rusak Ringan</option>
                                                    <option value="Rusak Berat">Rusak Berat</option>
                                                </select>
                                                <button type="submit" class="px-2.5 py-1 bg-emerald-600 text-white text-xs rounded hover:bg-emerald-700">
                                                    Kembalikan
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <a href="?tab=peminjaman&edit_pinjam=<?= $p['id'] ?>"
                                           class="text-xs text-blue-600 hover:underline font-medium">Edit</a>
                                        <a href="?tab=peminjaman&hapus_pinjam=<?= $p['id'] ?>"
                                           onclick="return confirm('Yakin hapus data peminjaman ini?')"
                                           class="text-xs text-red-600 hover:underline">Hapus</a>
                                    </div>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <!-- TAB PEMELIHARAAN / SERVIS -->
    <?php if ($bisaEdit): ?>
    <div class="bg-white rounded-xl border <?= $editServis ? 'border-blue-400 ring-2 ring-blue-100' : 'border-slate-200' ?> shadow-sm p-5 mb-6">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-bold text-slate-800 text-sm">
                <?= $editServis ? 'Edit Log Pemeliharaan #' . (int)$editServis['id'] : 'Catat Laporan Kerusakan / Servis' ?>
            </h2>
            <?php if ($editServis): ?>
                <a href="?tab=pemeliharaan" class="text-xs text-slate-500 hover:text-slate-800 underline">Batal Edit</a>
            <?php endif; ?>
        </div>

        <form method="POST" class="grid grid-cols-1 md:grid-cols-4 gap-3 text-sm">
            <input type="hidden" name="aksi" value="<?= $editServis ? 'update_servis' : 'tambah_servis' ?>">
            <?php if ($editServis): ?>
                <input type="hidden" name="servis_id" value="<?= (int)$editServis['id'] ?>">
            <?php endif; ?>

            <div class="md:col-span-2">
                <label class="block text-xs text-slate-500 mb-1">Barang Inventaris</label>
                <select name="aset_id" required class="w-full px-3 py-2 border rounded-lg bg-white">
                    <option value="">-- Pilih Aset --</option>
                    <?php foreach ($asetTersedia as $a): ?>
                        <option value="<?= $a['id'] ?>" <?= ($editServis && (int)$editServis['aset_id'] === (int)$a['id']) ? 'selected' : '' ?>>
                            <?= e($a['nama_barang'] . ' (' . $a['kode_barang'] . '-' . $a['nup'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs text-slate-500 mb-1">Tanggal Lapor</label>
                <input type="date" name="tanggal_lapor"
                       value="<?= e($editServis['tanggal_lapor'] ?? date('Y-m-d')) ?>" required
                       class="w-full px-3 py-2 border rounded-lg">
            </div>

            <div>
                <label class="block text-xs text-slate-500 mb-1">Teknisi / Vendor</label>
                <input type="text" name="vendor"
                       value="<?= e($editServis['vendor'] ?? '') ?>"
                       placeholder="Teknisi / Vendor" class="w-full px-3 py-2 border rounded-lg">
            </div>

            <div class="md:col-span-3">
                <label class="block text-xs text-slate-500 mb-1">Keluhan / Kerusakan</label>
                <input type="text" name="keluhan" required
                       value="<?= e($editServis['keluhan'] ?? '') ?>"
                       placeholder="Keluhan / Kerusakan (cth: AC tidak dingin)" class="w-full px-3 py-2 border rounded-lg">
            </div>

            <div>
                <label class="block text-xs text-slate-500 mb-1">Biaya (Rp)</label>
                <input type="number" name="biaya"
                       value="<?= $editServis ? (float)$editServis['biaya'] : 0 ?>" min="0"
                       placeholder="Biaya (Rp)" class="w-full px-3 py-2 border rounded-lg">
            </div>

            <?php if ($editServis): ?>
            <div>
                <label class="block text-xs text-slate-500 mb-1">Status Servis</label>
                <select name="status" class="w-full px-3 py-2 border rounded-lg bg-white">
                    <?php foreach (['Dilaporkan', 'Proses', 'Selesai'] as $st): ?>
                        <option value="<?= $st ?>" <?= ($editServis['status'] === $st) ? 'selected' : '' ?>><?= $st ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="md:col-span-2">
                <label class="block text-xs text-slate-500 mb-1">Tindakan Perbaikan</label>
                <input type="text" name="tindakan"
                       value="<?= e($editServis['tindakan'] ?? '') ?>"
                       placeholder="cth: Ganti kapasitor & isi freon" class="w-full px-3 py-2 border rounded-lg">
            </div>

            <div>
                <label class="block text-xs text-slate-500 mb-1">Tanggal Selesai</label>
                <input type="date" name="tanggal_selesai"
                       value="<?= e($editServis['tanggal_selesai'] ?? '') ?>"
                       class="w-full px-3 py-2 border rounded-lg">
            </div>
            <?php endif; ?>

            <div class="md:col-span-4 flex items-center gap-2 pt-1">
                <button type="submit" class="px-4 py-2 <?= $editServis ? 'bg-blue-600 hover:bg-blue-700' : 'bg-amber-600 hover:bg-amber-700' ?> text-white font-semibold rounded-lg">
                    <?= $editServis ? 'Simpan Perubahan' : '+ Catat Pemeliharaan' ?>
                </button>
                <?php if ($editServis): ?>
                    <a href="?tab=pemeliharaan" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg">Batal</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <!-- TABEL DAFTAR PEMELIHARAAN -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-slate-600 border-b text-xs uppercase">
                    <tr>
                        <th class="py-3 px-4">Barang</th>
                        <th class="py-3 px-4">Tanggal & Keluhan</th>
                        <th class="py-3 px-4">Vendor & Biaya</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php if (empty($daftarServis)): ?>
                        <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada log pemeliharaan.</td></tr>
                    <?php else: ?>
                        <?php foreach ($daftarServis as $s): ?>
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-4">
                                <div class="font-semibold"><?= e($s['nama_barang']) ?></div>
                                <div class="font-mono text-xs text-slate-400"><?= e($s['kode_barang']) ?> / NUP <?= (int)$s['nup'] ?></div>
                            </td>
                            <td class="py-2.5 px-4">
                                <div class="text-xs text-slate-500"><?= e($s['tanggal_lapor']) ?></div>
                                <div class="font-medium"><?= e($s['keluhan']) ?></div>
                                <?php if ($s['tindakan']): ?>
                                    <div class="text-xs text-emerald-700">Tindakan: <?= e($s['tindakan']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-4 text-xs">
                                <div><?= e($s['vendor'] ?: '-') ?></div>
                                <div class="font-semibold"><?= rupiah($s['biaya']) ?></div>
                            </td>
                            <td class="py-2.5 px-4">
                                <span class="px-2 py-0.5 rounded text-xs font-semibold <?= $s['status'] === 'Selesai' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>">
                                    <?= e($s['status']) ?>
                                </span>
                                <?php if ($s['status'] === 'Selesai' && $s['tanggal_selesai']): ?>
                                    <div class="text-[11px] text-slate-400 mt-0.5">Selesai <?= e($s['tanggal_selesai']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-4 text-right whitespace-nowrap">
                                <?php if ($bisaEdit): ?>
                                    <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                        <?php if ($s['status'] !== 'Selesai'): ?>
                                            <form method="POST" class="inline-flex items-center gap-1">
                                                <input type="hidden" name="aksi" value="selesai_servis">
                                                <input type="hidden" name="servis_id" value="<?= $s['id'] ?>">
                                                <input type="hidden" name="aset_id" value="<?= $s['aset_id'] ?>">
                                                <input type="text" name="tindakan" placeholder="Tindakan" required class="text-xs border rounded px-2 py-1 w-28">
                                                <input type="number" name="biaya" value="<?= (float)$s['biaya'] ?>" class="text-xs border rounded px-2 py-1 w-20" title="Biaya Akhir">
                                                <button type="submit" class="px-2.5 py-1 bg-emerald-600 text-white text-xs rounded hover:bg-emerald-700">
                                                    Selesai
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <a href="?tab=pemeliharaan&edit_servis=<?= $s['id'] ?>"
                                           class="text-xs text-blue-600 hover:underline font-medium">Edit</a>
                                        <a href="?tab=pemeliharaan&hapus_servis=<?= $s['id'] ?>"
                                           onclick="return confirm('Yakin hapus log pemeliharaan ini?')"
                                           class="text-xs text-red-600 hover:underline">Hapus</a>
                                    </div>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
