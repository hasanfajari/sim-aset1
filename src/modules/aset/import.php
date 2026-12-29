<?php
// src/modules/aset/import.php
require_once __DIR__ . '/../../config/auth.php';
requireRole(['admin', 'pengurus']);

$pageTitle = 'Impor Data Aset Tetap (BMN) dari Excel';
$pesan = '';
$error = '';
$ringkasan = null;

// Ambil master kategori & ruangan untuk referensi & mapping
$daftarKategori = $pdo->query("SELECT id, kode_kategori, nama_kategori FROM kategori_aset WHERE jenis = 'tetap' ORDER BY kode_kategori")->fetchAll();
$daftarRuangan  = $pdo->query("SELECT id, kode_ruang, nama_ruang FROM ruangan ORDER BY kode_ruang")->fetchAll();

// Proses simpan hasil parsing Excel (JSON) ke database
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'proses_import') {
    $rawJson         = $_POST['payload_json'] ?? '';
    $modeDuplikat    = ($_POST['mode_duplikat'] ?? 'skip') === 'update' ? 'update' : 'skip';
    $autoBuatRuang   = isset($_POST['auto_buat_ruang']);
    $defaultKatId    = (int)($_POST['default_kategori_id'] ?? 0);
    $defaultRuangId  = (int)($_POST['default_ruang_id'] ?? 0);

    $rows = json_decode($rawJson, true);

    if (!is_array($rows) || empty($rows)) {
        $error = 'Data Excel kosong atau format tidak valid.';
    } else {
        // Siapkan peta pencarian Kategori (kode & nama -> id)
        $mapKategori = [];
        foreach ($daftarKategori as $k) {
            $mapKategori[strtolower(trim($k['kode_kategori']))] = (int)$k['id'];
            $mapKategori[strtolower(trim($k['nama_kategori']))] = (int)$k['id'];
            // Dukungan singkatan huruf saja: A, B, C, D, E
            $huruf = strtolower(str_replace('KIB-', '', $k['kode_kategori']));
            $mapKategori[$huruf] = (int)$k['id'];
        }

        // Siapkan peta pencarian Ruangan (kode & nama -> id)
        $mapRuangan = [];
        foreach ($daftarRuangan as $r) {
            $mapRuangan[strtolower(trim($r['kode_ruang']))] = (int)$r['id'];
            $mapRuangan[strtolower(trim($r['nama_ruang']))] = (int)$r['id'];
        }

        $jmlMasuk  = 0;
        $jmlUpdate = 0;
        $jmlSkip   = 0;
        $barisGagal = [];

        try {
            $pdo->beginTransaction();

            $stmtCek = $pdo->prepare("SELECT id FROM aset_tetap WHERE kode_barang = ? AND nup = ? LIMIT 1");
            $stmtIns = $pdo->prepare("
                INSERT INTO aset_tetap
                    (kode_barang, nup, nama_barang, kategori_id, ruangan_id, merk_tipe,
                     tahun_perolehan, sumber_dana, nilai_perolehan, kondisi, keterangan)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtUpd = $pdo->prepare("
                UPDATE aset_tetap SET
                    nama_barang = ?, kategori_id = ?, ruangan_id = ?, merk_tipe = ?,
                    tahun_perolehan = ?, sumber_dana = ?, nilai_perolehan = ?, kondisi = ?, keterangan = ?
                WHERE id = ?
            ");
            $stmtInsRuang = $pdo->prepare("INSERT INTO ruangan (kode_ruang, nama_ruang) VALUES (?, ?)");

            foreach ($rows as $idx => $r) {
                $noBaris = $idx + 2; // Baris ke-1 adalah header Excel

                $kodeBarang = trim((string)($r['kode_barang'] ?? ''));
                $nup        = max(1, (int)($r['nup'] ?? 1));
                $namaBarang = trim((string)($r['nama_barang'] ?? ''));

                if ($kodeBarang === '' || $namaBarang === '') {
                    $barisGagal[] = "Baris $noBaris: Kode Barang atau Nama Barang kosong.";
                    continue;
                }

                // 1. Mapping Kategori
                $katRaw = strtolower(trim((string)($r['kategori'] ?? '')));
                $kategoriId = $mapKategori[$katRaw] ?? $defaultKatId;
                if ($kategoriId <= 0) {
                    $barisGagal[] = "Baris $noBaris ($namaBarang): Kategori '{$r['kategori']}' tidak ditemukan.";
                    continue;
                }

                // 2. Mapping Ruangan
                $ruangRaw = trim((string)($r['ruangan'] ?? ''));
                $ruangKey = strtolower($ruangRaw);
                $ruanganId = $mapRuangan[$ruangKey] ?? 0;

                if ($ruanganId <= 0 && $ruangRaw !== '' && $autoBuatRuang) {
                    // Buat kode ruang unik otomatis
                    $slug = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $ruangRaw));
                    $kodeBaru = 'R-' . substr($slug ?: 'RUANG', 0, 10) . '-' . rand(10, 99);
                    $stmtInsRuang->execute([$kodeBaru, $ruangRaw]);
                    $ruanganId = (int)$pdo->lastInsertId();
                    $mapRuangan[$ruangKey] = $ruanganId;
                    $mapRuangan[strtolower($kodeBaru)] = $ruanganId;
                }

                if ($ruanganId <= 0) {
                    $ruanganId = $defaultRuangId;
                }
                if ($ruanganId <= 0) {
                    $barisGagal[] = "Baris $noBaris ($namaBarang): Ruangan '$ruangRaw' tidak ditemukan.";
                    continue;
                }

                // 3. Normalisasi Tahun, Sumber Dana, Nilai & Kondisi
                $merkTipe = trim((string)($r['merk_tipe'] ?? ''));
                $tahun    = (int)($r['tahun_perolehan'] ?? date('Y'));
                if ($tahun < 1950 || $tahun > 2099) {
                    $tahun = (int)date('Y');
                }

                $sumberRaw = strtoupper(trim((string)($r['sumber_dana'] ?? 'BOS')));
                $sumberDana = match (true) {
                    str_contains($sumberRaw, 'DIPA') || str_contains($sumberRaw, 'APBN') => 'DIPA',
                    str_contains($sumberRaw, 'KOMITE') => 'Komite',
                    str_contains($sumberRaw, 'HIBAH')  => 'Hibah',
                    str_contains($sumberRaw, 'BOS')    => 'BOS',
                    default => 'Lainnya'
                };

                // Bersihkan format mata uang (cth: "Rp 1.500.000,00" -> 1500000)
                $nilaiStr = preg_replace('/[^0-9]/', '', (string)($r['nilai_perolehan'] ?? '0'));
                $nilaiPerolehan = (float)($nilaiStr ?: 0);

                $kondisiRaw = strtoupper(trim((string)($r['kondisi'] ?? 'BAIK')));
                $kondisi = match (true) {
                    $kondisiRaw === 'RR' || str_contains($kondisiRaw, 'RINGAN') => 'Rusak Ringan',
                    $kondisiRaw === 'RB' || str_contains($kondisiRaw, 'BERAT')  => 'Rusak Berat',
                    default => 'Baik'
                };

                $keterangan = trim((string)($r['keterangan'] ?? ''));

                // 4. Cek Duplikat (Kode Barang + NUP)
                $stmtCek->execute([$kodeBarang, $nup]);
                $existing = $stmtCek->fetch();

                if ($existing) {
                    if ($modeDuplikat === 'update') {
                        $stmtUpd->execute([
                            $namaBarang, $kategoriId, $ruanganId, $merkTipe,
                            $tahun, $sumberDana, $nilaiPerolehan, $kondisi, $keterangan,
                            $existing['id']
                        ]);
                        $jmlUpdate++;
                    } else {
                        $jmlSkip++;
                    }
                } else {
                    $stmtIns->execute([
                        $kodeBarang, $nup, $namaBarang, $kategoriId, $ruanganId, $merkTipe,
                        $tahun, $sumberDana, $nilaiPerolehan, $kondisi, $keterangan
                    ]);
                    $jmlMasuk++;
                }
            }

            $pdo->commit();
            $ringkasan = [
                'masuk'  => $jmlMasuk,
                'update' => $jmlUpdate,
                'skip'   => $jmlSkip,
                'gagal'  => $barisGagal,
            ];
            $pesan = 'Proses impor selesai dijalankan.';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Terjadi kesalahan saat menyimpan ke database: ' . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../layouts/header.php';
?>

<!-- Library SheetJS untuk membaca & membuat file Excel (.xlsx/.xls/.csv) -->
<script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>

<div class="mb-4 flex items-center justify-between">
    <a href="/modules/aset/index.php" class="text-sm text-slate-600 hover:text-slate-900">&larr; Kembali ke Daftar Aset</a>
    <button type="button" onclick="unduhTemplateExcel()"
            class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-lg">
        Unduh Template Excel (.xlsx)
    </button>
</div>

<?php if ($pesan): ?>
    <div class="mb-4 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-sm">
        <div class="font-bold mb-1"><?= e($pesan) ?></div>
        <?php if ($ringkasan): ?>
            <ul class="list-disc list-inside text-xs space-y-0.5 mt-2">
                <li><strong><?= $ringkasan['masuk'] ?></strong> aset baru berhasil ditambahkan.</li>
                <li><strong><?= $ringkasan['update'] ?></strong> aset lama berhasil diperbarui.</li>
                <li><strong><?= $ringkasan['skip'] ?></strong> baris dilewati (Kode Barang + NUP sudah ada).</li>
                <li><strong><?= count($ringkasan['gagal']) ?></strong> baris dilewati karena data tidak lengkap/tidak cocok.</li>
            </ul>
            <?php if (!empty($ringkasan['gagal'])): ?>
                <div class="mt-3 p-2.5 bg-white rounded border border-red-200 text-red-700 text-xs max-h-36 overflow-y-auto">
                    <strong>Detail Baris Dilewati:</strong>
                    <ul class="list-disc list-inside mt-1">
                        <?php foreach ($ringkasan['gagal'] as $g): ?>
                            <li><?= e($g) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm"><?= e($error) ?></div>
<?php endif; ?>

<!-- Langkah 1: Pilih File Excel & Pengaturan Impor -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 mb-6">
    <h2 class="font-bold text-slate-800 mb-1">1. Pilih File Excel (.xlsx, .xls, atau .csv)</h2>
    <p class="text-xs text-slate-500 mb-4">
        Pastikan baris pertama file Excel berisi judul kolom:
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">kode_barang</code>,
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">nup</code>,
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">nama_barang</code>,
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">kategori</code>,
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">ruangan</code>,
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">merk_tipe</code>,
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">tahun_perolehan</code>,
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">sumber_dana</code>,
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">nilai_perolehan</code>,
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">kondisi</code>,
        <code class="bg-slate-100 px-1.5 py-0.5 rounded">keterangan</code>.
    </p>

    <div class="border-2 border-dashed border-slate-300 rounded-xl p-6 text-center bg-slate-50">
        <input type="file" id="fileExcel" accept=".xlsx,.xls,.csv" onchange="bacaFileExcel(this)"
               class="block mx-auto text-sm text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-emerald-600 file:text-white hover:file:bg-emerald-700 cursor-pointer">
        <p id="statusFile" class="text-xs text-slate-500 mt-2">Belum ada file dipilih.</p>
    </div>
</div>

<!-- Langkah 2: Pratinjau & Konfirmasi Impor (Muncul otomatis setelah file dipilih) -->
<form method="POST" id="formImport" class="hidden bg-white rounded-xl border border-slate-200 shadow-sm p-6">
    <input type="hidden" name="aksi" value="proses_import">
    <input type="hidden" name="payload_json" id="payload_json">

    <h2 class="font-bold text-slate-800 mb-4 border-b pb-2">2. Pengaturan & Pratinjau Data</h2>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4 text-sm bg-slate-50 p-4 rounded-lg border">
        <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Jika Kode Barang + NUP Sudah Ada</label>
            <select name="mode_duplikat" class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                <option value="skip">Lewati (Jangan timpa data lama)</option>
                <option value="update">Perbarui (Timpa dengan data Excel)</option>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Kategori Default (Jika Kosong/Tidak Cocok)</label>
            <select name="default_kategori_id" class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                <?php foreach ($daftarKategori as $k): ?>
                    <option value="<?= $k['id'] ?>" <?= $k['kode_kategori'] === 'KIB-B' ? 'selected' : '' ?>>
                        <?= e($k['kode_kategori'] . ' - ' . $k['nama_kategori']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Ruangan Cadangan (Jika Kosong)</label>
            <select name="default_ruang_id" class="w-full px-3 py-2 border rounded-lg bg-white text-xs">
                <option value="0">-- Tolak baris jika ruangan tidak ada --</option>
                <?php foreach ($daftarRuangan as $r): ?>
                    <option value="<?= $r['id'] ?>"><?= e($r['kode_ruang'] . ' - ' . $r['nama_ruang']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="md:col-span-3">
            <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                <input type="checkbox" name="auto_buat_ruang" value="1" checked class="rounded text-emerald-600">
                <span>Otomatis buat master ruangan baru jika nama/kode ruangan di Excel belum terdaftar di sistem.</span>
            </label>
        </div>
    </div>

    <!-- Tabel Pratinjau 20 Baris Pertama -->
    <div class="overflow-x-auto border rounded-lg mb-4 max-h-80">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-100 text-slate-700 border-b sticky top-0">
                <tr>
                    <th class="py-2 px-3">No</th>
                    <th class="py-2 px-3">Kode Barang</th>
                    <th class="py-2 px-3">NUP</th>
                    <th class="py-2 px-3">Nama Barang</th>
                    <th class="py-2 px-3">Kategori</th>
                    <th class="py-2 px-3">Ruangan</th>
                    <th class="py-2 px-3">Merk/Tipe</th>
                    <th class="py-2 px-3">Tahun</th>
                    <th class="py-2 px-3">Sumber</th>
                    <th class="py-2 px-3">Nilai</th>
                    <th class="py-2 px-3">Kondisi</th>
                </tr>
            </thead>
            <tbody id="previewBody" class="divide-y"></tbody>
        </table>
    </div>

    <div class="flex items-center justify-between">
        <span id="infoJumlahBaris" class="text-xs text-slate-500"></span>
        <button type="submit" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg text-sm">
            Mulai Impor ke Database
        </button>
    </div>
</form>

<script>
// Normalisasi nama kolom Excel agar fleksibel terhadap spasi & huruf besar/kecil
function normalisasiBaris(rawRow) {
    const clean = {};
    for (const [k, v] of Object.entries(rawRow)) {
        const key = k.toString().toLowerCase().trim().replace(/[^a-z0-9]+/g, '_');
        clean[key] = v;
    }
    return {
        kode_barang:     clean.kode_barang ?? clean.kode ?? '',
        nup:             clean.nup ?? clean.no_urut ?? 1,
        nama_barang:     clean.nama_barang ?? clean.nama_aset ?? clean.uraian_barang ?? '',
        kategori:        clean.kategori ?? clean.kode_kategori ?? clean.kib ?? '',
        ruangan:         clean.ruangan ?? clean.kode_ruang ?? clean.nama_ruang ?? clean.lokasi ?? '',
        merk_tipe:       clean.merk_tipe ?? clean.merk ?? clean.tipe ?? clean.spesifikasi ?? '',
        tahun_perolehan: clean.tahun_perolehan ?? clean.tahun ?? new Date().getFullYear(),
        sumber_dana:     clean.sumber_dana ?? clean.sumber ?? 'BOS',
        nilai_perolehan: clean.nilai_perolehan ?? clean.nilai ?? clean.harga ?? 0,
        kondisi:         clean.kondisi ?? 'Baik',
        keterangan:      clean.keterangan ?? clean.ket ?? ''
    };
}

function bacaFileExcel(input) {
    const file = input.files[0];
    if (!file) return;

    document.getElementById('statusFile').textContent = 'Membaca file: ' + file.name + '...';

    const reader = new FileReader();
    reader.onload = function(e) {
        try {
            const data = new Uint8Array(e.target.result);
            const workbook = XLSX.read(data, { type: 'array' });
            const sheetPertama = workbook.Sheets[workbook.SheetNames[0]];
            const jsonRaw = XLSX.utils.sheet_to_json(sheetPertama, { defval: '' });

            if (jsonRaw.length === 0) {
                alert('File Excel kosong atau tidak memiliki baris data.');
                return;
            }

            const hasil = jsonRaw.map(normalisasiBaris);
            document.getElementById('payload_json').value = JSON.stringify(hasil);

            // Render pratinjau maksimal 30 baris pertama agar ringan di browser
            const tbody = document.getElementById('previewBody');
            tbody.innerHTML = '';
            hasil.slice(0, 30).forEach((row, i) => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="py-1.5 px-3 text-slate-400">${i + 1}</td>
                    <td class="py-1.5 px-3 font-mono">${escapeHtml(row.kode_barang)}</td>
                    <td class="py-1.5 px-3">${escapeHtml(row.nup)}</td>
                    <td class="py-1.5 px-3 font-medium">${escapeHtml(row.nama_barang)}</td>
                    <td class="py-1.5 px-3">${escapeHtml(row.kategori)}</td>
                    <td class="py-1.5 px-3">${escapeHtml(row.ruangan)}</td>
                    <td class="py-1.5 px-3">${escapeHtml(row.merk_tipe)}</td>
                    <td class="py-1.5 px-3">${escapeHtml(row.tahun_perolehan)}</td>
                    <td class="py-1.5 px-3">${escapeHtml(row.sumber_dana)}</td>
                    <td class="py-1.5 px-3">${escapeHtml(row.nilai_perolehan)}</td>
                    <td class="py-1.5 px-3">${escapeHtml(row.kondisi)}</td>
                `;
                tbody.appendChild(tr);
            });

            document.getElementById('statusFile').textContent = `Berhasil membaca ${hasil.length} baris dari "${file.name}".`;
            document.getElementById('infoJumlahBaris').textContent =
                hasil.length > 30
                    ? `Menampilkan 30 dari total ${hasil.length} baris yang siap diimpor.`
                    : `Total ${hasil.length} baris siap diimpor.`;

            document.getElementById('formImport').classList.remove('hidden');
        } catch (err) {
            alert('Gagal membaca file Excel: ' + err.message);
        }
    };
    reader.readAsArrayBuffer(file);
}

function escapeHtml(val) {
    return String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

// Generate file .xlsx template langsung di browser beserta sheet referensi kode
function unduhTemplateExcel() {
    const contohData = [
        {
            kode_barang: '3.05.02.01.002',
            nup: 1,
            nama_barang: 'Laptop Lab Komputer',
            kategori: 'KIB-B',
            ruangan: 'R-LABKOM',
            merk_tipe: 'Lenovo IdeaPad 3',
            tahun_perolehan: 2025,
            sumber_dana: 'BOS',
            nilai_perolehan: 7500000,
            kondisi: 'Baik',
            keterangan: 'Pengadaan tahap 1'
        },
        {
            kode_barang: '3.05.01.04.001',
            nup: 1,
            nama_barang: 'Lemari Arsip Besi',
            kategori: 'KIB-B',
            ruangan: 'R-TU',
            merk_tipe: 'Brother 2 Pintu',
            tahun_perolehan: 2024,
            sumber_dana: 'DIPA',
            nilai_perolehan: 2800000,
            kondisi: 'Baik',
            keterangan: ''
        }
    ];

    const refKategori = <?= json_encode($daftarKategori) ?>;
    const refRuangan  = <?= json_encode($daftarRuangan) ?>;

    const wb = XLSX.utils.book_new();
    const wsData = XLSX.utils.json_to_sheet(contohData);
    XLSX.utils.book_append_sheet(wb, wsData, 'Data_Aset_BMN');

    const wsRef = XLSX.utils.json_to_sheet([
        ...refKategori.map(k => ({ Jenis_Referensi: 'Kategori KIB', Kode: k.kode_kategori, Nama: k.nama_kategori })),
        ...refRuangan.map(r => ({ Jenis_Referensi: 'Ruangan', Kode: r.kode_ruang, Nama: r.nama_ruang }))
    ]);
    XLSX.utils.book_append_sheet(wb, wsRef, 'Referensi_Kode');

    XLSX.writeFile(wb, 'Template_Import_Aset_BMN.xlsx');
}
</script>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
