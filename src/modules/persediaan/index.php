<?php
// src/modules/persediaan/index.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$pageTitle = 'Persediaan & Gudang (Habis Pakai)';
$bisaEdit = in_array($_SESSION['user']['role'], ['admin', 'pengurus'], true);
$pesan = '';
$error = '';

// 1. Proses Tambah Master Barang Persediaan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah_item' && $bisaEdit) {
    $kode     = strtoupper(trim($_POST['kode_item'] ?? ''));
    $nama     = trim($_POST['nama_item'] ?? '');
    $katId    = (int)($_POST['kategori_id'] ?? 0);
    $satuan   = trim($_POST['satuan'] ?? 'Pcs');
    $stokMin  = max(0, (int)($_POST['stok_minimum'] ?? 5));
    $rak      = trim($_POST['lokasi_rak'] ?? '');

    if ($kode !== '' && $nama !== '' && $katId > 0) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO barang_persediaan (kode_item, nama_item, kategori_id, satuan, stok_saat_ini, stok_minimum, lokasi_rak)
                VALUES (?, ?, ?, ?, 0, ?, ?)
            ");
            $stmt->execute([$kode, $nama, $katId, $satuan, $stokMin, $rak]);
            $pesan = "Barang persediaan '$nama' berhasil ditambahkan.";
        } catch (PDOException $e) {
            $error = 'Kode item sudah digunakan. Gunakan kode lain.';
        }
    } else {
        $error = 'Kode, Nama Barang, dan Kategori wajib diisi.';
    }
}

// 2. Proses Transaksi Stok (Masuk / Keluar / Opname)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'transaksi_stok' && $bisaEdit) {
    $itemId   = (int)($_POST['item_id'] ?? 0);
    $tipe     = $_POST['tipe'] ?? 'masuk';
    $jumlah   = (int)($_POST['jumlah'] ?? 0);
    $tanggal  = $_POST['tanggal'] ?? date('Y-m-d');
    $pihak    = trim($_POST['pihak_terkait'] ?? '');
    $ket      = trim($_POST['keterangan'] ?? '');

    if ($itemId > 0 && ($jumlah > 0 || ($tipe === 'opname' && $jumlah >= 0))) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT stok_saat_ini, nama_item FROM barang_persediaan WHERE id = ? FOR UPDATE");
            $stmt->execute([$itemId]);
            $item = $stmt->fetch();

            if (!$item) {
                throw new Exception('Barang tidak ditemukan.');
            }

            $stokLama = (int)$item['stok_saat_ini'];
            if ($tipe === 'masuk') {
                $stokBaru = $stokLama + $jumlah;
            } elseif ($tipe === 'keluar') {
                if ($jumlah > $stokLama) {
                    throw new Exception("Stok tidak mencukupi. Sisa stok saat ini: $stokLama.");
                }
                $stokBaru = $stokLama - $jumlah;
            } else {
                // Stock opname: jumlah adalah stok fisik hasil hitung ulang
                $stokBaru = $jumlah;
            }

            // Update stok saat ini
            $upd = $pdo->prepare("UPDATE barang_persediaan SET stok_saat_ini = ? WHERE id = ?");
            $upd->execute([$stokBaru, $itemId]);

            // Catat ke Kartu Stok
            $ins = $pdo->prepare("
                INSERT INTO transaksi_persediaan (item_id, tipe, jumlah, stok_akhir, tanggal, pihak_terkait, keterangan, petugas_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([$itemId, $tipe, $jumlah, $stokBaru, $tanggal, $pihak, $ket, $_SESSION['user']['id']]);

            $pdo->commit();
            $pesan = "Transaksi ($tipe) untuk '{$item['nama_item']}' berhasil. Stok akhir: $stokBaru.";
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        }
    } else {
        $error = 'Pilih barang dari daftar pencarian dan masukkan jumlah yang valid.';
    }
}

$daftarKategori = $pdo->query("SELECT * FROM kategori_aset WHERE jenis = 'persediaan' ORDER BY kode_kategori")->fetchAll();
$daftarItem = $pdo->query("
    SELECT b.*, k.nama_kategori
    FROM barang_persediaan b
    JOIN kategori_aset k ON b.kategori_id = k.id
    ORDER BY b.nama_item ASC
")->fetchAll();

// Siapkan data JSON untuk pencarian cepat di browser
$dataBarangJson = json_encode(array_map(static function ($i) {
    return [
        'id'     => (int)$i['id'],
        'kode'   => $i['kode_item'],
        'nama'   => $i['nama_item'],
        'stok'   => (int)$i['stok_saat_ini'],
        'min'    => (int)$i['stok_minimum'],
        'satuan' => $i['satuan'],
        'rak'    => $i['lokasi_rak'] ?: '-',
    ];
}, $daftarItem), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

require_once __DIR__ . '/../../layouts/header.php';
?>

<?php if ($pesan): ?>
    <div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm"><?= e($pesan) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($bisaEdit): ?>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <!-- Form 1: Transaksi Masuk / Keluar / Opname -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <h2 class="font-bold text-slate-800 mb-3 border-b pb-2">Catat Transaksi Stok</h2>
        <form method="POST" id="formTransaksiStok" class="space-y-3 text-sm">
            <input type="hidden" name="aksi" value="transaksi_stok">

            <!-- Searchable Combobox Pilih Barang -->
            <div class="relative" id="wrapperCariBarang">
                <label class="block font-medium text-slate-700 mb-1">Pilih Barang (Ketik Nama / Kode)</label>
                <input type="hidden" name="item_id" id="item_id_hidden">

                <div class="relative">
                    <input type="text" id="inputCariBarang" autocomplete="off"
                           placeholder="Ketik nama barang, kode, atau rak..."
                           class="w-full px-3 py-2 pr-9 border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    <button type="button" id="btnResetBarang" title="Hapus pilihan"
                            class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 w-5 h-5 rounded-full bg-slate-200 hover:bg-slate-300 text-slate-600 text-xs flex items-center justify-center font-bold">
                        &times;
                    </button>
                </div>

                <!-- Dropdown Hasil Pencarian -->
                <div id="dropdownHasilBarang"
                     class="hidden absolute z-30 mt-1 w-full bg-white border border-slate-300 rounded-lg shadow-lg max-h-60 overflow-y-auto divide-y divide-slate-100">
                </div>

                <div id="infoBarangTerpilih" class="hidden mt-1.5 text-xs text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-1.5 rounded-md"></div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Jenis</label>
                    <select name="tipe" class="w-full px-3 py-2 border rounded-lg bg-white">
                        <option value="masuk">Barang Masuk</option>
                        <option value="keluar">Barang Keluar</option>
                        <option value="opname">Stock Opname</option>
                    </select>
                </div>
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Jumlah</label>
                    <input type="number" name="jumlah" min="0" required class="w-full px-3 py-2 border rounded-lg" placeholder="0">
                </div>
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Tanggal</label>
                    <input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" required class="w-full px-3 py-2 border rounded-lg">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Sumber / Nama Pengambil</label>
                    <input type="text" name="pihak_terkait" placeholder="cth: Toko ATK / Bu Siti (Kls 3A)" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Keterangan</label>
                    <input type="text" name="keterangan" placeholder="cth: Pembelian BOS / Kebutuhan Ujian" class="w-full px-3 py-2 border rounded-lg">
                </div>
            </div>

            <button type="submit" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg">
                Simpan Transaksi
            </button>
        </form>
    </div>

    <!-- Form 2: Tambah Master Barang Baru -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <h2 class="font-bold text-slate-800 mb-3 border-b pb-2">Tambah Jenis Barang Baru</h2>
        <form method="POST" class="space-y-3 text-sm">
            <input type="hidden" name="aksi" value="tambah_item">

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Kode Item</label>
                    <input type="text" name="kode_item" required placeholder="ATK-001" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div class="col-span-2">
                    <label class="block font-medium text-slate-700 mb-1">Nama Barang</label>
                    <input type="text" name="nama_item" required placeholder="Kertas HVS F4 70gr" class="w-full px-3 py-2 border rounded-lg">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Kategori</label>
                    <select name="kategori_id" required class="w-full px-3 py-2 border rounded-lg bg-white">
                        <?php foreach ($daftarKategori as $k): ?>
                            <option value="<?= $k['id'] ?>"><?= e($k['kode_kategori'] . ' - ' . $k['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Satuan</label>
                    <input type="text" name="satuan" value="Pcs" required placeholder="Rim / Box / Pcs" class="w-full px-3 py-2 border rounded-lg">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Batas Stok Minimum</label>
                    <input type="number" name="stok_minimum" value="5" min="0" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label class="block font-medium text-slate-700 mb-1">Lokasi Rak Gudang</label>
                    <input type="text" name="lokasi_rak" placeholder="Rak A1" class="w-full px-3 py-2 border rounded-lg">
                </div>
            </div>

            <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-lg">
                + Tambah Barang
            </button>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Tabel Daftar Stok Gudang -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-3 border-b bg-slate-50 font-bold text-slate-800 text-sm">Daftar Stok Gudang Saat Ini</div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-600 border-b text-xs uppercase">
                <tr>
                    <th class="py-3 px-4">Kode</th>
                    <th class="py-3 px-4">Nama Barang</th>
                    <th class="py-3 px-4">Kategori</th>
                    <th class="py-3 px-4">Rak</th>
                    <th class="py-3 px-4">Stok Saat Ini</th>
                    <th class="py-3 px-4">Min.</th>
                    <th class="py-3 px-4 text-right">Riwayat</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <?php if (empty($daftarItem)): ?>
                    <tr><td colspan="7" class="py-8 text-center text-slate-400">Belum ada barang persediaan.</td></tr>
                <?php else: ?>
                    <?php foreach ($daftarItem as $i): ?>
                    <?php $menipis = $i['stok_saat_ini'] <= $i['stok_minimum']; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="py-2.5 px-4 font-mono text-xs"><?= e($i['kode_item']) ?></td>
                        <td class="py-2.5 px-4 font-medium"><?= e($i['nama_item']) ?></td>
                        <td class="py-2.5 px-4 text-xs text-slate-500"><?= e($i['nama_kategori']) ?></td>
                        <td class="py-2.5 px-4 text-xs"><?= e($i['lokasi_rak'] ?: '-') ?></td>
                        <td class="py-2.5 px-4 font-bold <?= $menipis ? 'text-red-600' : 'text-emerald-700' ?>">
                            <?= (int)$i['stok_saat_ini'] ?> <?= e($i['satuan']) ?>
                            <?php if ($menipis): ?>
                                <span class="ml-1 px-1.5 py-0.5 text-[10px] bg-red-100 text-red-700 rounded">Menipis</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-2.5 px-4 text-xs text-slate-500"><?= (int)$i['stok_minimum'] ?></td>
                        <td class="py-2.5 px-4 text-right">
                            <a href="/modules/persediaan/kartu_stok.php?id=<?= $i['id'] ?>" class="text-xs text-blue-600 hover:underline font-medium">
                                Kartu Stok &rarr;
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($bisaEdit): ?>
<script>
(function() {
    const daftarBarang = <?= $dataBarangJson ?>;
    const wrapper      = document.getElementById('wrapperCariBarang');
    const inputCari    = document.getElementById('inputCariBarang');
    const hiddenId     = document.getElementById('item_id_hidden');
    const dropdown     = document.getElementById('dropdownHasilBarang');
    const btnReset     = document.getElementById('btnResetBarang');
    const infoTerpilih = document.getElementById('infoBarangTerpilih');
    const form         = document.getElementById('formTransaksiStok');

    let hasilAktif = [];
    let indexSorot = -1;

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function filterBarang(keyword) {
        const kataKunci = keyword.toLowerCase().trim().split(/\s+/).filter(Boolean);
        if (kataKunci.length === 0) {
            return daftarBarang.slice(0, 30);
        }
        return daftarBarang.filter(item => {
            const gabungan = `${item.kode} ${item.nama} ${item.rak}`.toLowerCase();
            return kataKunci.every(kata => gabungan.includes(kata));
        });
    }

    function renderDropdown(items) {
        hasilAktif = items;
        indexSorot = items.length > 0 ? 0 : -1;

        if (items.length === 0) {
            dropdown.innerHTML = `<div class="px-3 py-3 text-xs text-slate-400 text-center">Barang tidak ditemukan.</div>`;
            dropdown.classList.remove('hidden');
            return;
        }

        dropdown.innerHTML = items.map((item, idx) => {
            const menipis = item.stok <= item.min;
            const stokBadge = menipis
                ? `<span class="px-2 py-0.5 rounded bg-red-100 text-red-700 font-semibold">Stok: ${item.stok} ${escHtml(item.satuan)}</span>`
                : `<span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-700 font-semibold">Stok: ${item.stok} ${escHtml(item.satuan)}</span>`;

            return `
                <div data-index="${idx}"
                     class="opsi-barang px-3 py-2.5 cursor-pointer flex items-center justify-between gap-2 text-xs ${idx === 0 ? 'bg-emerald-50' : 'hover:bg-slate-50'}">
                    <div class="min-w-0">
                        <div class="font-semibold text-slate-800 truncate">${escHtml(item.nama)}</div>
                        <div class="text-[11px] text-slate-500 font-mono">Kode: ${escHtml(item.kode)} &bull; Rak: ${escHtml(item.rak)}</div>
                    </div>
                    <div class="flex-shrink-0">${stokBadge}</div>
                </div>
            `;
        }).join('');

        dropdown.classList.remove('hidden');

        dropdown.querySelectorAll('.opsi-barang').forEach(el => {
            el.addEventListener('mousedown', function(e) {
                e.preventDefault();
                const idx = parseInt(this.getAttribute('data-index'), 10);
                pilihBarang(hasilAktif[idx]);
            });
        });
    }

    function perbaruiSorotan() {
        const opsiEls = dropdown.querySelectorAll('.opsi-barang');
        opsiEls.forEach((el, idx) => {
            if (idx === indexSorot) {
                el.classList.add('bg-emerald-50');
                el.classList.remove('hover:bg-slate-50');
                el.scrollIntoView({ block: 'nearest' });
            } else {
                el.classList.remove('bg-emerald-50');
                el.classList.add('hover:bg-slate-50');
            }
        });
    }

    function pilihBarang(item) {
        if (!item) return;
        hiddenId.value = item.id;
        inputCari.value = `${item.kode} - ${item.nama}`;
        btnReset.classList.remove('hidden');
        infoTerpilih.innerHTML = `Terpilih: <strong>${escHtml(item.nama)}</strong> &bull; Sisa stok saat ini: <strong>${item.stok} ${escHtml(item.satuan)}</strong>`;
        infoTerpilih.classList.remove('hidden');
        dropdown.classList.add('hidden');
    }

    function resetPilihan() {
        hiddenId.value = '';
        inputCari.value = '';
        btnReset.classList.add('hidden');
        infoTerpilih.classList.add('hidden');
        inputCari.focus();
        renderDropdown(filterBarang(''));
    }

    inputCari.addEventListener('focus', function() {
        renderDropdown(filterBarang(this.value));
    });

    inputCari.addEventListener('input', function() {
        // Kosongkan ID terpilih jika teks diubah manual agar tidak salah kirim item lama
        hiddenId.value = '';
        infoTerpilih.classList.add('hidden');
        btnReset.classList.toggle('hidden', this.value.length === 0);
        renderDropdown(filterBarang(this.value));
    });

    inputCari.addEventListener('keydown', function(e) {
        if (dropdown.classList.contains('hidden')) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (hasilAktif.length > 0) {
                indexSorot = (indexSorot + 1) % hasilAktif.length;
                perbaruiSorotan();
            }
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (hasilAktif.length > 0) {
                indexSorot = (indexSorot - 1 + hasilAktif.length) % hasilAktif.length;
                perbaruiSorotan();
            }
        } else if (e.key === 'Enter') {
            if (indexSorot >= 0 && hasilAktif[indexSorot]) {
                e.preventDefault();
                pilihBarang(hasilAktif[indexSorot]);
            }
        } else if (e.key === 'Escape') {
            dropdown.classList.add('hidden');
        }
    });

    btnReset.addEventListener('click', resetPilihan);

    document.addEventListener('click', function(e) {
        if (!wrapper.contains(e.target)) {
            dropdown.classList.add('hidden');
        }
    });

    form.addEventListener('submit', function(e) {
        if (!hiddenId.value) {
            e.preventDefault();
            alert('Silakan pilih barang dari daftar hasil pencarian terlebih dahulu.');
            inputCari.focus();
            renderDropdown(filterBarang(inputCari.value));
        }
    });
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
