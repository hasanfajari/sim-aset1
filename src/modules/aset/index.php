<?php
// src/modules/aset/index.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$pageTitle = 'Daftar Aset Tetap (BMN / Inventaris)';
$bisaEdit  = in_array($_SESSION['user']['role'], ['admin', 'pengurus'], true);
$pesan = '';
$error = '';

/**
 * Helper hapus file foto fisik aset jika ada
 */
function hapusFotoAset(?string $fotoPath): void {
    if (!empty($fotoPath) && str_starts_with($fotoPath, '/uploads/foto_aset/')) {
        $fullPath = __DIR__ . '/../..' . $fotoPath;
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }
    }
}

/**
 * Helper menyusun URL pagination sambil mempertahankan semua filter aktif
 */
function urlHalaman(int $halaman, array $filterAktif): string {
    $query = array_merge($filterAktif, ['page' => $halaman]);
    $query = array_filter($query, static fn($v) => $v !== '' && $v !== null);
    return '/modules/aset/index.php?' . http_build_query($query);
}

// Parameter Filter & Pagination
$fRuang   = trim($_GET['ruangan_id'] ?? '');
$fKondisi = trim($_GET['kondisi'] ?? '');
$fTahun   = trim($_GET['tahun'] ?? '');
$fCari    = trim($_GET['q'] ?? '');

$opsiPerPage = [25, 50, 100, 250];
$perPage     = (int)($_GET['per_page'] ?? 50);
if (!in_array($perPage, $opsiPerPage, true)) {
    $perPage = 50;
}
$page = max(1, (int)($_GET['page'] ?? 1));

$filterAktif = [
    'q'          => $fCari,
    'ruangan_id' => $fRuang,
    'kondisi'    => $fKondisi,
    'tahun'      => $fTahun,
    'per_page'   => $perPage,
];

// 1. Proses Hapus Massal (Checkbox Terpilih di Halaman Aktif)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hapus_massal' && $bisaEdit) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $_POST['ids'] ?? []), static fn($v) => $v > 0)));

    if (empty($ids)) {
        $error = 'Pilih minimal satu data aset yang akan dihapus.';
    } else {
        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));

            $stmtFoto = $pdo->prepare("SELECT foto_path FROM aset_tetap WHERE id IN ($placeholders)");
            $stmtFoto->execute($ids);
            $daftarFoto = $stmtFoto->fetchAll(PDO::FETCH_COLUMN);

            $stmtDel = $pdo->prepare("DELETE FROM aset_tetap WHERE id IN ($placeholders)");
            $stmtDel->execute($ids);
            $jmlTerhapus = $stmtDel->rowCount();

            foreach ($daftarFoto as $fp) {
                hapusFotoAset($fp);
            }

            $redirectParams = array_filter(array_merge($filterAktif, [
                'page' => $page,
                'msg'  => 'hapus_massal_ok',
                'jml'  => $jmlTerhapus,
            ]), static fn($v) => $v !== '' && $v !== null);

            header('Location: /modules/aset/index.php?' . http_build_query($redirectParams));
            exit;
        } catch (PDOException $e) {
            $error = 'Gagal menghapus data aset terpilih: ' . $e->getMessage();
        }
    }
}

// 2. Proses Hapus Satuan
if (isset($_GET['hapus']) && $bisaEdit) {
    $idHapus = (int)$_GET['hapus'];
    $stmtFoto = $pdo->prepare("SELECT foto_path FROM aset_tetap WHERE id = ?");
    $stmtFoto->execute([$idHapus]);
    $fotoPath = $stmtFoto->fetchColumn();

    $stmt = $pdo->prepare("DELETE FROM aset_tetap WHERE id = ?");
    $stmt->execute([$idHapus]);
    hapusFotoAset($fotoPath ?: null);

    $redirectParams = array_filter(array_merge($filterAktif, [
        'page' => $page,
        'msg'  => 'hapus_ok',
    ]), static fn($v) => $v !== '' && $v !== null);

    header('Location: /modules/aset/index.php?' . http_build_query($redirectParams));
    exit;
}

if (($_GET['msg'] ?? '') === 'hapus_ok') {
    $pesan = 'Satu data aset berhasil dihapus.';
} elseif (($_GET['msg'] ?? '') === 'hapus_massal_ok') {
    $jml = (int)($_GET['jml'] ?? 0);
    $pesan = "$jml data aset berhasil dihapus secara massal.";
}

// 3. Susun Kondisi WHERE untuk Query Hitung & Query Data
$whereSql = " WHERE 1=1";
$params   = [];

if ($fRuang !== '') {
    $whereSql .= " AND a.ruangan_id = ?";
    $params[] = (int)$fRuang;
}
if ($fKondisi !== '') {
    $whereSql .= " AND a.kondisi = ?";
    $params[] = $fKondisi;
}
if ($fTahun !== '' && ctype_digit($fTahun)) {
    $whereSql .= " AND a.tahun_perolehan = ?";
    $params[] = (int)$fTahun;
}
if ($fCari !== '') {
    $whereSql .= " AND (a.nama_barang LIKE ? OR a.kode_barang LIKE ? OR a.merk_tipe LIKE ?)";
    $like = "%$fCari%";
    array_push($params, $like, $like, $like);
}

// 4. Hitung Total Data Sesuai Filter
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM aset_tetap a" . $whereSql);
$stmtCount->execute($params);
$totalData  = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalData / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// 5. Ambil Data Halaman Aktif (LIMIT & OFFSET sudah dipastikan integer)
$sqlData = "
    SELECT a.*, r.nama_ruang, r.kode_ruang, k.nama_kategori
    FROM aset_tetap a
    JOIN ruangan r ON a.ruangan_id = r.id
    JOIN kategori_aset k ON a.kategori_id = k.id
    {$whereSql}
    ORDER BY a.id DESC
    LIMIT {$perPage} OFFSET {$offset}
";
$stmt = $pdo->prepare($sqlData);
$stmt->execute($params);
$daftarAset = $stmt->fetchAll();

// Data untuk Dropdown Filter
$daftarRuangan = $pdo->query("SELECT id, kode_ruang, nama_ruang FROM ruangan ORDER BY kode_ruang")->fetchAll();
$daftarTahun   = $pdo->query("SELECT DISTINCT tahun_perolehan FROM aset_tetap ORDER BY tahun_perolehan DESC")->fetchAll(PDO::FETCH_COLUMN);

$mulaiBaris  = $totalData > 0 ? ($offset + 1) : 0;
$sampaiBaris = min($offset + $perPage, $totalData);

require_once __DIR__ . '/../../layouts/header.php';
?>

<?php if ($pesan): ?>
    <div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm"><?= e($pesan) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm"><?= e($error) ?></div>
<?php endif; ?>

<!-- Baris Aksi & Filter -->
<div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm mb-4 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:flex lg:flex-wrap items-center gap-2 text-sm w-full lg:w-auto">
            <input type="text" name="q" value="<?= e($fCari) ?>" placeholder="Cari nama / kode / merk..."
                   class="px-3 py-2 border rounded-lg w-full lg:w-48">

            <select name="ruangan_id" class="px-3 py-2 border rounded-lg bg-white">
                <option value="">-- Semua Ruangan --</option>
                <?php foreach ($daftarRuangan as $r): ?>
                    <option value="<?= $r['id'] ?>" <?= ($fRuang == $r['id']) ? 'selected' : '' ?>>
                        <?= e($r['kode_ruang'] . ' - ' . $r['nama_ruang']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="tahun" class="px-3 py-2 border rounded-lg bg-white">
                <option value="">-- Semua Tahun --</option>
                <?php foreach ($daftarTahun as $thn): ?>
                    <option value="<?= e((string)$thn) ?>" <?= ($fTahun === (string)$thn) ? 'selected' : '' ?>>
                        Tahun <?= e((string)$thn) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="kondisi" class="px-3 py-2 border rounded-lg bg-white">
                <option value="">-- Semua Kondisi --</option>
                <?php foreach (['Baik', 'Rusak Ringan', 'Rusak Berat'] as $k): ?>
                    <option value="<?= $k ?>" <?= ($fKondisi === $k) ? 'selected' : '' ?>><?= $k ?></option>
                <?php endforeach; ?>
            </select>

            <select name="per_page" onchange="this.form.submit()" class="px-3 py-2 border rounded-lg bg-white" title="Jumlah baris per halaman">
                <?php foreach ($opsiPerPage as $opt): ?>
                    <option value="<?= $opt ?>" <?= ($perPage === $opt) ? 'selected' : '' ?>><?= $opt ?> / hal</option>
                <?php endforeach; ?>
            </select>

            <div class="flex items-center gap-2">
                <button type="submit" class="px-4 py-2 bg-slate-800 text-white rounded-lg hover:bg-slate-900">Filter</button>
                <a href="/modules/aset/index.php" class="px-3 py-2 text-slate-500 hover:text-slate-800">Reset</a>
            </div>
        </form>

        <div class="flex flex-wrap items-center gap-2 text-sm">
            <a href="/modules/aset/qr.php?ruangan_id=<?= e($fRuang) ?>" target="_blank"
               class="px-3 py-2 bg-amber-500 hover:bg-amber-600 text-white font-medium rounded-lg">
                Cetak QR <?= $fRuang ? 'Ruangan Ini' : 'Semua' ?>
            </a>
            <?php if ($bisaEdit): ?>
            <a href="/modules/aset/import.php"
               class="px-3 py-2 bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg">
                Impor Excel
            </a>
            <a href="/modules/aset/form.php"
               class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg">
                + Tambah Aset
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Ringkasan Jumlah Data -->
    <div class="text-xs text-slate-500 border-t pt-2.5 flex flex-wrap items-center justify-between gap-2">
        <span>
            Menampilkan <strong><?= number_format($mulaiBaris) ?>&ndash;<?= number_format($sampaiBaris) ?></strong>
            dari total <strong><?= number_format($totalData) ?></strong> data aset
            <?= $fTahun !== '' ? '(Tahun ' . e($fTahun) . ')' : '' ?>
        </span>
        <span>Halaman <strong><?= $page ?></strong> dari <strong><?= $totalPages ?></strong></span>
    </div>
</div>

<!-- Form Pembungkus Tabel untuk Hapus Massal -->
<form method="POST" id="formBulkDelete" onsubmit="return konfirmasiHapusMassal();">
    <input type="hidden" name="aksi" value="hapus_massal">

    <?php if ($bisaEdit && !empty($daftarAset)): ?>
    <div id="bulkActionBar" class="mb-3 px-4 py-3 rounded-xl border border-slate-200 bg-white shadow-sm flex flex-wrap items-center justify-between gap-3 text-sm">
        <div class="flex items-center gap-3">
            <label class="inline-flex items-center gap-2 cursor-pointer font-medium text-slate-700 select-none">
                <input type="checkbox" id="checkAllBar" class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500">
                <span>Pilih Semua di Halaman Ini (<?= count($daftarAset) ?> data)</span>
            </label>
            <span id="labelTerpilih" class="text-xs px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 font-semibold">
                0 dipilih
            </span>
        </div>

        <button type="submit" id="btnHapusMassal" disabled
                class="px-4 py-2 rounded-lg text-xs font-semibold text-white bg-red-600 hover:bg-red-700 disabled:bg-slate-300 disabled:cursor-not-allowed transition">
            Hapus Data Terpilih
        </button>
    </div>
    <?php endif; ?>

    <!-- Tabel Daftar Aset -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-slate-600 border-b text-xs uppercase">
                    <tr>
                        <?php if ($bisaEdit): ?>
                        <th class="py-3 px-4 w-10 text-center">
                            <input type="checkbox" id="checkAllHeader" title="Pilih Semua di Halaman Ini"
                                   class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 cursor-pointer">
                        </th>
                        <?php endif; ?>
                        <th class="py-3 px-4 w-12">No</th>
                        <th class="py-3 px-4">Foto</th>
                        <th class="py-3 px-4">Kode &amp; NUP</th>
                        <th class="py-3 px-4">Nama Barang &amp; Merk</th>
                        <th class="py-3 px-4">Ruangan</th>
                        <th class="py-3 px-4">Tahun / Sumber</th>
                        <th class="py-3 px-4">Nilai</th>
                        <th class="py-3 px-4">Kondisi</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php if (empty($daftarAset)): ?>
                        <tr>
                            <td colspan="<?= $bisaEdit ? 10 : 9 ?>" class="py-8 text-center text-slate-400">
                                Belum ada data aset yang sesuai filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $noUrut = $offset + 1; foreach ($daftarAset as $a): ?>
                        <?php
                            $hapusUrl = '/modules/aset/index.php?' . http_build_query(array_filter(array_merge($filterAktif, [
                                'page'  => $page,
                                'hapus' => $a['id'],
                            ]), static fn($v) => $v !== '' && $v !== null));
                        ?>
                        <tr class="hover:bg-slate-50 row-aset">
                            <?php if ($bisaEdit): ?>
                            <td class="py-2.5 px-4 text-center">
                                <input type="checkbox" name="ids[]" value="<?= (int)$a['id'] ?>"
                                       class="check-item w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 cursor-pointer">
                            </td>
                            <?php endif; ?>
                            <td class="py-2.5 px-4 text-xs text-slate-400"><?= $noUrut++ ?></td>
                            <td class="py-2.5 px-4">
                                <?php if (!empty($a['foto_path'])): ?>
                                    <img src="<?= e($a['foto_path']) ?>" alt="Foto" class="w-12 h-12 object-cover rounded border">
                                <?php else: ?>
                                    <div class="w-12 h-12 rounded bg-slate-100 border flex items-center justify-center text-[10px] text-slate-400">No Foto</div>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-4">
                                <div class="font-mono text-xs font-semibold"><?= e($a['kode_barang']) ?></div>
                                <div class="text-xs text-slate-400">NUP: <?= (int)$a['nup'] ?></div>
                            </td>
                            <td class="py-2.5 px-4">
                                <div class="font-semibold text-slate-800"><?= e($a['nama_barang']) ?></div>
                                <div class="text-xs text-slate-500"><?= e($a['merk_tipe'] ?: '-') ?> &bull; <?= e($a['nama_kategori']) ?></div>
                            </td>
                            <td class="py-2.5 px-4 text-xs"><?= e($a['nama_ruang']) ?></td>
                            <td class="py-2.5 px-4 text-xs">
                                <div class="font-medium"><?= e((string)$a['tahun_perolehan']) ?></div>
                                <div class="text-slate-400"><?= e($a['sumber_dana']) ?></div>
                            </td>
                            <td class="py-2.5 px-4 font-medium text-xs"><?= rupiah($a['nilai_perolehan']) ?></td>
                            <td class="py-2.5 px-4">
                                <?php
                                $badge = match($a['kondisi']) {
                                    'Baik' => 'bg-emerald-100 text-emerald-700',
                                    'Rusak Ringan' => 'bg-amber-100 text-amber-700',
                                    default => 'bg-red-100 text-red-700'
                                };
                                ?>
                                <span class="px-2 py-0.5 rounded text-xs font-semibold <?= $badge ?>"><?= e($a['kondisi']) ?></span>
                            </td>
                            <td class="py-2.5 px-4 text-right space-x-2 text-xs whitespace-nowrap">
                                <a href="/modules/aset/qr.php?id=<?= $a['id'] ?>" target="_blank" class="text-amber-600 hover:underline font-medium">QR</a>
                                <?php if ($bisaEdit): ?>
                                    <a href="/modules/aset/form.php?id=<?= $a['id'] ?>" class="text-blue-600 hover:underline font-medium">Edit</a>
                                    <a href="<?= e($hapusUrl) ?>" onclick="return confirm('Yakin hapus aset ini?')" class="text-red-600 hover:underline">Hapus</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Navigasi Pagination -->
        <?php if ($totalPages > 1): ?>
        <?php
            $startPage = max(1, $page - 2);
            $endPage   = min($totalPages, $page + 2);
        ?>
        <div class="px-4 py-3.5 border-t bg-slate-50 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="text-slate-500">
                Halaman <strong><?= $page ?></strong> / <strong><?= $totalPages ?></strong>
                (<?= number_format($totalData) ?> aset)
            </div>

            <div class="flex flex-wrap items-center gap-1">
                <?php if ($page > 1): ?>
                    <a href="<?= e(urlHalaman(1, $filterAktif)) ?>" class="px-2.5 py-1.5 rounded border bg-white hover:bg-slate-100 text-slate-700">&laquo; Awal</a>
                    <a href="<?= e(urlHalaman($page - 1, $filterAktif)) ?>" class="px-2.5 py-1.5 rounded border bg-white hover:bg-slate-100 text-slate-700">&lsaquo; Prev</a>
                <?php else: ?>
                    <span class="px-2.5 py-1.5 rounded border bg-slate-100 text-slate-400 cursor-not-allowed">&laquo; Awal</span>
                    <span class="px-2.5 py-1.5 rounded border bg-slate-100 text-slate-400 cursor-not-allowed">&lsaquo; Prev</span>
                <?php endif; ?>

                <?php if ($startPage > 1): ?>
                    <a href="<?= e(urlHalaman(1, $filterAktif)) ?>" class="px-2.5 py-1.5 rounded border bg-white hover:bg-slate-100 text-slate-700">1</a>
                    <?php if ($startPage > 2): ?>
                        <span class="px-1.5 text-slate-400">...</span>
                    <?php endif; ?>
                <?php endif; ?>

                <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                    <?php if ($p === $page): ?>
                        <span class="px-3 py-1.5 rounded border border-emerald-600 bg-emerald-600 text-white font-semibold"><?= $p ?></span>
                    <?php else: ?>
                        <a href="<?= e(urlHalaman($p, $filterAktif)) ?>" class="px-2.5 py-1.5 rounded border bg-white hover:bg-slate-100 text-slate-700"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($endPage < $totalPages): ?>
                    <?php if ($endPage < $totalPages - 1): ?>
                        <span class="px-1.5 text-slate-400">...</span>
                    <?php endif; ?>
                    <a href="<?= e(urlHalaman($totalPages, $filterAktif)) ?>" class="px-2.5 py-1.5 rounded border bg-white hover:bg-slate-100 text-slate-700"><?= $totalPages ?></a>
                <?php endif; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= e(urlHalaman($page + 1, $filterAktif)) ?>" class="px-2.5 py-1.5 rounded border bg-white hover:bg-slate-100 text-slate-700">Next &rsaquo;</a>
                    <a href="<?= e(urlHalaman($totalPages, $filterAktif)) ?>" class="px-2.5 py-1.5 rounded border bg-white hover:bg-slate-100 text-slate-700">Akhir &raquo;</a>
                <?php else: ?>
                    <span class="px-2.5 py-1.5 rounded border bg-slate-100 text-slate-400 cursor-not-allowed">Next &rsaquo;</span>
                    <span class="px-2.5 py-1.5 rounded border bg-slate-100 text-slate-400 cursor-not-allowed">Akhir &raquo;</span>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</form>

<?php if ($bisaEdit): ?>
<script>
(function() {
    const checkAllHeader = document.getElementById('checkAllHeader');
    const checkAllBar    = document.getElementById('checkAllBar');
    const items          = Array.from(document.querySelectorAll('.check-item'));
    const labelTerpilih  = document.getElementById('labelTerpilih');
    const btnHapus       = document.getElementById('btnHapusMassal');
    const bulkBar        = document.getElementById('bulkActionBar');

    function sinkronStatus() {
        const terpilih = items.filter(cb => cb.checked).length;
        const semua    = items.length > 0 && terpilih === items.length;

        if (checkAllHeader) {
            checkAllHeader.checked = semua;
            checkAllHeader.indeterminate = terpilih > 0 && !semua;
        }
        if (checkAllBar) {
            checkAllBar.checked = semua;
            checkAllBar.indeterminate = terpilih > 0 && !semua;
        }

        if (labelTerpilih) {
            labelTerpilih.textContent = `${terpilih} dipilih`;
            labelTerpilih.className = terpilih > 0
                ? 'text-xs px-2.5 py-1 rounded-full bg-red-100 text-red-700 font-semibold'
                : 'text-xs px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 font-semibold';
        }

        if (btnHapus) {
            btnHapus.disabled = terpilih === 0;
            btnHapus.textContent = terpilih > 0 ? `Hapus Terpilih (${terpilih})` : 'Hapus Data Terpilih';
        }

        if (bulkBar) {
            bulkBar.classList.toggle('border-red-300', terpilih > 0);
            bulkBar.classList.toggle('bg-red-50/40', terpilih > 0);
        }

        items.forEach(cb => {
            const tr = cb.closest('tr');
            if (tr) tr.classList.toggle('bg-red-50/60', cb.checked);
        });
    }

    function setSemua(status) {
        items.forEach(cb => { cb.checked = status; });
        sinkronStatus();
    }

    if (checkAllHeader) checkAllHeader.addEventListener('change', e => setSemua(e.target.checked));
    if (checkAllBar)    checkAllBar.addEventListener('change', e => setSemua(e.target.checked));
    items.forEach(cb => cb.addEventListener('change', sinkronStatus));

    window.konfirmasiHapusMassal = function() {
        const terpilih = items.filter(cb => cb.checked).length;
        if (terpilih === 0) {
            alert('Pilih minimal satu data aset terlebih dahulu.');
            return false;
        }
        return confirm(`Yakin ingin menghapus ${terpilih} data aset yang dipilih pada halaman ini? Data tidak bisa dikembalikan kecuali melalui Restore.`);
    };
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>