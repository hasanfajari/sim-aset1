<?php
// src/modules/master/backup.php
require_once __DIR__ . '/../../config/auth.php';
requireRole(['admin']); // Khusus Admin

$pageTitle = 'Backup & Restore Data';
$pesan = '';
$error = '';

$uploadsDir = realpath(__DIR__ . '/../../uploads') ?: (__DIR__ . '/../../uploads');

/**
 * Membuat dump SQL lengkap seluruh tabel database menggunakan PDO
 */
function buatSqlDump(PDO $pdo): string {
    $lines = [];
    $lines[] = "-- =====================================================";
    $lines[] = "-- BACKUP DATABASE SISTEM PENGELOLAAN ASET MADRASAH";
    $lines[] = "-- Tanggal: " . date('Y-m-d H:i:s');
    $lines[] = "-- =====================================================";
    $lines[] = "";
    $lines[] = "SET NAMES utf8mb4;";
    $lines[] = "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';";
    $lines[] = "SET FOREIGN_KEY_CHECKS = 0;";
    $lines[] = "";

    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);

    foreach ($tables as $tRow) {
        $table = $tRow[0];
        $lines[] = "-- -----------------------------------------------------";
        $lines[] = "-- Struktur tabel `$table`";
        $lines[] = "-- -----------------------------------------------------";
        $lines[] = "DROP TABLE IF EXISTS `$table`;";

        $createRow = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
        $lines[] = $createRow['Create Table'] . ";";
        $lines[] = "";

        $stmt = $pdo->query("SELECT * FROM `$table`");
        $batch = [];
        $columnsSql = '';

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if ($columnsSql === '') {
                $cols = array_map(static fn($c) => "`$c`", array_keys($row));
                $columnsSql = implode(', ', $cols);
            }

            $vals = [];
            foreach ($row as $val) {
                $vals[] = ($val === null) ? 'NULL' : $pdo->quote((string)$val);
            }
            $batch[] = '(' . implode(', ', $vals) . ')';

            if (count($batch) >= 50) {
                $lines[] = "INSERT INTO `$table` ($columnsSql) VALUES\n" . implode(",\n", $batch) . ";";
                $batch = [];
            }
        }

        if (!empty($batch)) {
            $lines[] = "INSERT INTO `$table` ($columnsSql) VALUES\n" . implode(",\n", $batch) . ";";
        }
        $lines[] = "";
    }

    $lines[] = "SET FOREIGN_KEY_CHECKS = 1;";
    $lines[] = "";

    return implode("\n", $lines);
}

/**
 * Memecah skrip SQL menjadi query individual dengan aman terhadap string & komentar
 */
function pecahQuerySql(string $sql): array {
    $queries = [];
    $buffer  = '';
    $len     = strlen($sql);
    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;

    for ($i = 0; $i < $len; $i++) {
        $ch   = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        // Lewati komentar baris (-- atau #) saat di luar string
        if (!$inSingle && !$inDouble && !$inBacktick) {
            if (($ch === '-' && $next === '-') || $ch === '#') {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                continue;
            }
            // Lewati komentar blok (/* ... */)
            if ($ch === '/' && $next === '*') {
                $i += 2;
                while ($i + 1 < $len && !($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                    $i++;
                }
                $i++;
                continue;
            }
        }

        // Tangani karakter escape di dalam tanda kutip
        if (($inSingle || $inDouble) && $ch === '\\' && $i + 1 < $len) {
            $buffer .= $ch . $next;
            $i++;
            continue;
        }

        if ($ch === "'" && !$inDouble && !$inBacktick) {
            // Tangani kutip tunggal ganda ('')
            if ($inSingle && $next === "'") {
                $buffer .= "''";
                $i++;
                continue;
            }
            $inSingle = !$inSingle;
        } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
            $inDouble = !$inDouble;
        } elseif ($ch === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
        }

        if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $queries[] = $trimmed;
            }
            $buffer = '';
        } else {
            $buffer .= $ch;
        }
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $queries[] = $trimmed;
    }

    return $queries;
}

/**
 * Mengeksekusi seluruh perintah SQL hasil dump ke database
 */
function jalankanSqlRestore(PDO $pdo, string $sqlContent): int {
    // Hapus UTF-8 BOM jika ada
    $sqlContent = preg_replace('/^\xEF\xBB\xBF/', '', $sqlContent);
    $queries = pecahQuerySql($sqlContent);

    if (empty($queries)) {
        throw new Exception('File SQL kosong atau tidak mengandung perintah valid.');
    }

    $executed = 0;
    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
        foreach ($queries as $q) {
            $pdo->exec($q);
            $executed++;
        }
    } finally {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
    }

    return $executed;
}

/**
 * Menghitung ukuran & jumlah file dalam folder uploads
 */
function infoFolderUploads(string $dir): array {
    $totalSize = 0;
    $totalFile = 0;
    if (is_dir($dir)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $totalSize += $file->getSize();
                $totalFile++;
            }
        }
    }
    return ['jumlah' => $totalFile, 'ukuran' => $totalSize];
}

function formatUkuran(int $bytes): string {
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024)    return number_format($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}

// =========================================================
// A. AKSI UNDUH BACKUP (.SQL ATAU FULL .ZIP)
// =========================================================

if (isset($_GET['aksi']) && $_GET['aksi'] === 'download_sql') {
    @set_time_limit(300);
    $sql = buatSqlDump($pdo);
    $filename = 'backup_db_aset_madrasah_' . date('Y-m-d_His') . '.sql';

    header('Content-Type: application/sql; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header('Content-Length: ' . strlen($sql));
    echo $sql;
    exit;
}

if (isset($_GET['aksi']) && $_GET['aksi'] === 'download_full') {
    if (!class_exists('ZipArchive')) {
        $error = 'Ekstensi PHP Zip belum aktif. Jalankan "docker compose up -d --build" terlebih dahulu.';
    } else {
        @set_time_limit(300);
        $tmpZip = tempnam(sys_get_temp_dir(), 'aset_bak_');
        $zip = new ZipArchive();

        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $error = 'Gagal membuat file arsip ZIP sementara.';
        } else {
            // 1. Masukkan dump database
            $zip->addFromString('database.sql', buatSqlDump($pdo));

            // 2. Masukkan seluruh file di folder uploads/
            if (is_dir($uploadsDir)) {
                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($uploadsDir, FilesystemIterator::SKIP_DOTS)
                );
                foreach ($it as $file) {
                    if ($file->isFile()) {
                        $fullPath = $file->getRealPath();
                        $relPath  = 'uploads/' . ltrim(str_replace('\\', '/', substr($fullPath, strlen($uploadsDir))), '/');
                        $zip->addFile($fullPath, $relPath);
                    }
                }
            }
            $zip->close();

            $filename = 'backup_full_aset_madrasah_' . date('Y-m-d_His') . '.zip';
            header('Content-Type: application/zip');
            header("Content-Disposition: attachment; filename=\"$filename\"");
            header('Content-Length: ' . filesize($tmpZip));
            readfile($tmpZip);
            @unlink($tmpZip);
            exit;
        }
    }
}

// =========================================================
// B. AKSI RESTORE (.ZIP ATAU .SQL)
// =========================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'restore') {
    @set_time_limit(300);

    if (empty($_FILES['file_backup']['name'])) {
        $error = 'Pilih file backup (.zip atau .sql) terlebih dahulu.';
    } elseif ($_FILES['file_backup']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Gagal mengunggah file (Kode error PHP: ' . $_FILES['file_backup']['error'] . '). Pastikan ukuran file tidak melebihi 100 MB.';
    } else {
        $tmpFile = $_FILES['file_backup']['tmp_name'];
        $ext     = strtolower(pathinfo($_FILES['file_backup']['name'], PATHINFO_EXTENSION));

        try {
            if ($ext === 'sql') {
                $sqlContent = file_get_contents($tmpFile);
                $jmlQuery = jalankanSqlRestore($pdo, $sqlContent);
                $pesan = "Restore database (.sql) berhasil! Total $jmlQuery perintah SQL dieksekusi.";
            } elseif ($ext === 'zip') {
                if (!class_exists('ZipArchive')) {
                    throw new Exception('Ekstensi PHP Zip belum aktif di server.');
                }

                $zip = new ZipArchive();
                if ($zip->open($tmpFile) !== true) {
                    throw new Exception('File ZIP rusak atau tidak dapat dibuka.');
                }

                // 1. Cari dan validasi database.sql di dalam ZIP
                $sqlContent = $zip->getFromName('database.sql');
                if ($sqlContent === false) {
                    $zip->close();
                    throw new Exception('File "database.sql" tidak ditemukan di dalam arsip ZIP.');
                }

                // 2. Pulihkan database terlebih dahulu
                $jmlQuery = jalankanSqlRestore($pdo, $sqlContent);

                // 3. Ekstrak folder uploads/ dengan pengamanan path & ekstensi
                $extTerlarang = ['php', 'phtml', 'php5', 'phar', 'sh', 'exe', 'htaccess'];
                $jmlFileDipulihkan = 0;

                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = str_replace('\\', '/', $zip->getNameIndex($i));

                    // Hanya proses file di dalam folder uploads/ dan tolak path traversal
                    if (!str_starts_with($entryName, 'uploads/') || str_ends_with($entryName, '/') || str_contains($entryName, '..')) {
                        continue;
                    }

                    $entryExt = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                    if (in_array($entryExt, $extTerlarang, true)) {
                        continue;
                    }

                    $relTarget  = substr($entryName, strlen('uploads/'));
                    $targetPath = rtrim($uploadsDir, '/') . '/' . ltrim($relTarget, '/');
                    $targetDir  = dirname($targetPath);

                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0775, true);
                    }

                    $isiFile = $zip->getFromIndex($i);
                    if ($isiFile !== false && file_put_contents($targetPath, $isiFile) !== false) {
                        $jmlFileDipulihkan++;
                    }
                }
                $zip->close();

                $pesan = "Restore penuh (.zip) berhasil! Database dipulihkan ($jmlQuery query) dan $jmlFileDipulihkan file foto/logo/dokumen dikembalikan.";
            } else {
                $error = 'Format file tidak didukung. Gunakan file .zip (Backup Penuh) atau .sql (Backup Database).';
            }
        } catch (Exception $e) {
            $error = 'Proses restore gagal: ' . $e->getMessage();
        }
    }
}

// Statistik ringkas sistem saat ini
$jmlAset   = (int)$pdo->query("SELECT COUNT(*) FROM aset_tetap")->fetchColumn();
$jmlStok   = (int)$pdo->query("SELECT COUNT(*) FROM barang_persediaan")->fetchColumn();
$jmlRuang  = (int)$pdo->query("SELECT COUNT(*) FROM ruangan")->fetchColumn();
$jmlUser   = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$infoMedia = infoFolderUploads($uploadsDir);

require_once __DIR__ . '/../../layouts/header.php';
?>

<?php if ($pesan): ?>
    <div class="mb-4 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-sm">
        <div class="font-bold"><?= e($pesan) ?></div>
        <div class="text-xs mt-1 text-emerald-700">
            Jika data akun/profil berubah, silakan muat ulang halaman atau login ulang dengan akun yang ada pada file backup tersebut.
        </div>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="mb-4 p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm"><?= e($error) ?></div>
<?php endif; ?>

<!-- Ringkasan Data Saat Ini -->
<div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-6 text-sm">
    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs text-slate-500">Aset BMN</div>
        <div class="text-lg font-bold text-slate-800"><?= $jmlAset ?> Unit</div>
    </div>
    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs text-slate-500">Item Persediaan</div>
        <div class="text-lg font-bold text-slate-800"><?= $jmlStok ?> Jenis</div>
    </div>
    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs text-slate-500">Ruangan</div>
        <div class="text-lg font-bold text-slate-800"><?= $jmlRuang ?> Ruang</div>
    </div>
    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm">
        <div class="text-xs text-slate-500">Pengguna</div>
        <div class="text-lg font-bold text-slate-800"><?= $jmlUser ?> Akun</div>
    </div>
    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm col-span-2 md:col-span-1">
        <div class="text-xs text-slate-500">File Media (Uploads)</div>
        <div class="text-lg font-bold text-emerald-700"><?= $infoMedia['jumlah'] ?> File</div>
        <div class="text-[11px] text-slate-400"><?= formatUkuran($infoMedia['ukuran']) ?></div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Panel 1: BACKUP -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="font-bold text-slate-800 mb-1">1. Unduh Backup Data</h2>
        <p class="text-xs text-slate-500 mb-5">
            Simpan salinan cadangan secara berkala sebelum berpindah perangkat atau melakukan pembaruan besar.
        </p>

        <div class="space-y-4">
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200">
                <div class="font-bold text-emerald-900 text-sm">Backup Penuh — Database + Foto &amp; Logo (.zip)</div>
                <p class="text-xs text-emerald-800 mt-1 mb-3">
                    <strong>Disarankan untuk pindah perangkat/server.</strong> Mencakup seluruh tabel database ditambah seluruh foto aset, logo madrasah, dan background login.
                </p>
                <a href="?aksi=download_full"
                   class="inline-block px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg">
                    Unduh Backup Penuh (.zip)
                </a>
            </div>

            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                <div class="font-bold text-slate-800 text-sm">Backup Database Saja (.sql)</div>
                <p class="text-xs text-slate-600 mt-1 mb-3">
                    Ukuran file sangat kecil, cocok untuk backup harian cepat atau arsip teks SQL.
                </p>
                <a href="?aksi=download_sql"
                   class="inline-block px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-lg">
                    Unduh Database Saja (.sql)
                </a>
            </div>
        </div>
    </div>

    <!-- Panel 2: RESTORE -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="font-bold text-slate-800 mb-1">2. Restore (Pulihkan Data)</h2>
        <p class="text-xs text-slate-500 mb-4">
            Unggah file <code>.zip</code> (Backup Penuh) atau <code>.sql</code> untuk memulihkan seluruh data aplikasi.
        </p>

        <div class="mb-4 p-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-xs">
            <strong>Perhatian:</strong> Proses restore akan <strong>menimpa seluruh data database saat ini</strong> dengan data di dalam file backup. Unduh backup kondisi saat ini terlebih dahulu sebelum melakukan restore jika masih diperlukan.
        </div>

        <form method="POST" enctype="multipart/form-data"
              onsubmit="return confirm('PERINGATAN: Seluruh data saat ini akan ditimpa dengan isi file backup yang Anda pilih. Lanjutkan proses Restore?');"
              class="space-y-4 text-sm">
            <input type="hidden" name="aksi" value="restore">

            <div class="border-2 border-dashed border-slate-300 rounded-xl p-5 bg-slate-50 text-center">
                <input type="file" name="file_backup" accept=".zip,.sql" required
                       class="block mx-auto text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer">
                <p class="text-[11px] text-slate-400 mt-2">Format didukung: .zip atau .sql (Maksimal 100 MB)</p>
            </div>

            <button type="submit"
                    class="w-full py-2.5 bg-red-600 hover:bg-red-700 text-white font-semibold rounded-lg text-sm transition">
                Mulai Restore Data Sekarang
            </button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
