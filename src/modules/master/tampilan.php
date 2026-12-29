<?php
// src/modules/master/tampilan.php
require_once __DIR__ . '/../../config/auth.php';
requireRole(['admin', 'pengurus']);

$pageTitle = 'Tampilan & Logo Halaman Login';
$pesan = '';
$error = '';

/**
 * Helper upload gambar yang aman (validasi ekstensi & struktur gambar)
 */
function prosesUploadGambar(array $file, string $subFolder, string $prefix, ?string $pathLama): array {
    if (empty($file['name'])) {
        return ['ok' => true, 'path' => $pathLama, 'error' => ''];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => $pathLama, 'error' => 'Gagal mengunggah file (Kode error: ' . $file['error'] . ').'];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
        return ['ok' => false, 'path' => $pathLama, 'error' => 'Format gambar harus PNG, JPG, JPEG, atau WEBP.'];
    }

    if (@getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'path' => $pathLama, 'error' => 'File yang diunggah bukan gambar yang valid.'];
    }

    $targetDir = __DIR__ . '/../../uploads/' . $subFolder . '/';
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0775, true);
    }

    $namaBaru = $prefix . '_' . time() . '_' . rand(100, 999) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $targetDir . $namaBaru)) {
        return ['ok' => false, 'path' => $pathLama, 'error' => 'Gagal menyimpan gambar ke folder uploads/' . $subFolder . '. Cek izin folder.'];
    }

    // Hapus file lama agar tidak menumpuk
    if (!empty($pathLama)) {
        $fileLama = __DIR__ . '/../..' . $pathLama;
        if (file_exists($fileLama)) {
            @unlink($fileLama);
        }
    }

    return ['ok' => true, 'path' => '/uploads/' . $subFolder . '/' . $namaBaru, 'error' => ''];
}

$profil = getProfilMadrasah($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $logoMinPath     = $profil['logo_path'] ?? null;
    $logoKemenagPath = $profil['logo_kemenag_path'] ?? null;
    $loginBgPath     = $profil['login_bg_path'] ?? null;

    // 1. Hapus jika kotak reset dicentang
    if (isset($_POST['hapus_logo_kemenag']) && !empty($logoKemenagPath)) {
        $f = __DIR__ . '/../..' . $logoKemenagPath;
        if (file_exists($f)) @unlink($f);
        $logoKemenagPath = null;
    }
    if (isset($_POST['hapus_logo_min']) && !empty($logoMinPath)) {
        $f = __DIR__ . '/../..' . $logoMinPath;
        if (file_exists($f)) @unlink($f);
        $logoMinPath = null;
    }
    if (isset($_POST['hapus_login_bg']) && !empty($loginBgPath)) {
        $f = __DIR__ . '/../..' . $loginBgPath;
        if (file_exists($f)) @unlink($f);
        $loginBgPath = null;
    }

    // 2. Proses upload baru jika ada file dipilih
    $resKemenag = prosesUploadGambar($_FILES['logo_kemenag'] ?? [], 'logo', 'logo_kemenag', $logoKemenagPath);
    if (!$resKemenag['ok']) $error = $resKemenag['error'];
    else $logoKemenagPath = $resKemenag['path'];

    if ($error === '') {
        $resMin = prosesUploadGambar($_FILES['logo_min'] ?? [], 'logo', 'logo_min1', $logoMinPath);
        if (!$resMin['ok']) $error = $resMin['error'];
        else $logoMinPath = $resMin['path'];
    }

    if ($error === '') {
        $resBg = prosesUploadGambar($_FILES['login_bg'] ?? [], 'bg', 'login_bg', $loginBgPath);
        if (!$resBg['ok']) $error = $resBg['error'];
        else $loginBgPath = $resBg['path'];
    }

    // 3. Simpan perubahan ke database
    if ($error === '') {
        $stmt = $pdo->prepare("
            UPDATE pengaturan_madrasah
            SET logo_path = ?, logo_kemenag_path = ?, login_bg_path = ?
            WHERE id = 1
        ");
        $stmt->execute([$logoMinPath, $logoKemenagPath, $loginBgPath]);

        $profil = getProfilMadrasah($pdo);
        $pesan = 'Logo dan foto background halaman login berhasil diperbarui.';
    }
}

$curLogoKemenag = (!empty($profil['logo_kemenag_path']) && file_exists(__DIR__ . '/../..' . $profil['logo_kemenag_path']))
    ? $profil['logo_kemenag_path'] : '';
$curLogoMin = (!empty($profil['logo_path']) && file_exists(__DIR__ . '/../..' . $profil['logo_path']))
    ? $profil['logo_path'] : '';
$curBg = (!empty($profil['login_bg_path']) && file_exists(__DIR__ . '/../..' . $profil['login_bg_path']))
    ? $profil['login_bg_path'] : '';

require_once __DIR__ . '/../../layouts/header.php';
?>

<?php if ($pesan): ?>
    <div class="mb-4 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
        <?= e($pesan) ?>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="mb-4 p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- KIRI: Form Upload Logo & Foto Background -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
        <h2 class="font-bold text-slate-800 mb-1">Form Upload Logo &amp; Background Login</h2>
        <p class="text-xs text-slate-500 mb-5">
            Anda dapat mengunggah salah satu logo saja atau keduanya (Logo Kemenag + Logo MIN 1 Pringsewu). Logo utama juga otomatis dipakai pada Sidebar dan Kop Cetak KIR/BMN.
        </p>

        <form method="POST" enctype="multipart/form-data" class="space-y-5 text-sm">
            <!-- 1. Upload Logo Kemenag -->
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                <label class="block font-semibold text-slate-700 mb-2">1. Logo Kementerian Agama (Kemenag)</label>
                <div class="flex items-center gap-4 mb-3">
                    <div class="w-16 h-16 rounded-lg bg-white border flex items-center justify-center p-1.5 flex-shrink-0">
                        <img id="thumbKemenag" src="<?= e($curLogoKemenag) ?>" alt="Logo Kemenag"
                             class="max-h-full max-w-full object-contain <?= $curLogoKemenag ? '' : 'hidden' ?>">
                        <span id="emptyKemenag" class="text-[10px] text-slate-400 text-center <?= $curLogoKemenag ? 'hidden' : '' ?>">Belum ada</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <input type="file" name="logo_kemenag" accept="image/png,image/jpeg,image/webp"
                               onchange="previewFile(this, 'thumbKemenag', 'emptyKemenag', 'prevLogoKemenag')"
                               class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-600 file:text-white hover:file:bg-emerald-700 cursor-pointer">
                        <p class="text-[11px] text-slate-400 mt-1">Format PNG transparan disarankan.</p>
                        <?php if ($curLogoKemenag): ?>
                            <label class="inline-flex items-center gap-1.5 text-xs text-red-600 mt-1.5 cursor-pointer">
                                <input type="checkbox" name="hapus_logo_kemenag" value="1" class="rounded">
                                <span>Hapus Logo Kemenag</span>
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- 2. Upload Logo MIN 1 Pringsewu -->
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                <label class="block font-semibold text-slate-700 mb-2">2. Logo MIN 1 Pringsewu (Logo Utama)</label>
                <div class="flex items-center gap-4 mb-3">
                    <div class="w-16 h-16 rounded-lg bg-white border flex items-center justify-center p-1.5 flex-shrink-0">
                        <img id="thumbMin" src="<?= e($curLogoMin) ?>" alt="Logo MIN 1 Pringsewu"
                             class="max-h-full max-w-full object-contain <?= $curLogoMin ? '' : 'hidden' ?>">
                        <span id="emptyMin" class="text-[10px] text-slate-400 text-center <?= $curLogoMin ? 'hidden' : '' ?>">Belum ada</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <input type="file" name="logo_min" accept="image/png,image/jpeg,image/webp"
                               onchange="previewFile(this, 'thumbMin', 'emptyMin', 'prevLogoMin')"
                               class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-600 file:text-white hover:file:bg-emerald-700 cursor-pointer">
                        <p class="text-[11px] text-slate-400 mt-1">Tampil di Login, Sidebar, dan Kop Laporan.</p>
                        <?php if ($curLogoMin): ?>
                            <label class="inline-flex items-center gap-1.5 text-xs text-red-600 mt-1.5 cursor-pointer">
                                <input type="checkbox" name="hapus_logo_min" value="1" class="rounded">
                                <span>Hapus Logo MIN 1 Pringsewu</span>
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- 3. Upload Foto Background Halaman Login -->
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                <label class="block font-semibold text-slate-700 mb-2">3. Foto Background Halaman Login</label>
                <div class="mb-3">
                    <img id="thumbBg" src="<?= e($curBg) ?>" alt="Background Login"
                         class="w-full h-36 object-cover rounded-lg border bg-slate-200 <?= $curBg ? '' : 'hidden' ?>">
                    <div id="emptyBg" class="w-full h-24 rounded-lg border border-dashed border-slate-300 bg-white flex items-center justify-center text-xs text-slate-400 <?= $curBg ? 'hidden' : '' ?>">
                        Menggunakan warna gradasi hijau Kemenag bawaan
                    </div>
                </div>
                <input type="file" name="login_bg" accept="image/png,image/jpeg,image/webp"
                       onchange="previewBg(this)"
                       class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer">
                <p class="text-[11px] text-slate-400 mt-1">Gunakan foto gedung/halaman madrasah posisi mendatar (landscape, JPG/WEBP).</p>
                <?php if ($curBg): ?>
                    <label class="inline-flex items-center gap-1.5 text-xs text-red-600 mt-2 cursor-pointer">
                        <input type="checkbox" name="hapus_login_bg" value="1" class="rounded">
                        <span>Hapus Foto Background (kembali ke gradasi bawaan)</span>
                    </label>
                <?php endif; ?>
            </div>

            <button type="submit"
                    class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-xl shadow-sm transition">
                Simpan &amp; Terapkan Tampilan
            </button>
        </form>
    </div>

    <!-- KANAN: Live Preview Halaman Login -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 flex flex-col">
        <div class="flex items-center justify-between mb-3">
            <div>
                <h2 class="font-bold text-slate-800">Pratinjau Halaman Login</h2>
                <p class="text-xs text-slate-500">Perubahan langsung terlihat saat Anda memilih gambar.</p>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700 text-[11px] font-semibold">Live Preview</span>
        </div>

        <div id="previewCanvas"
             class="relative flex-1 min-h-[420px] rounded-xl overflow-hidden flex items-center justify-center p-5 bg-cover bg-center border border-slate-200"
             style="<?= $curBg ? "background-image: url('" . e($curBg) . "');" : 'background: linear-gradient(135deg, #022c22 0%, #064e3b 55%, #0f172a 100%);' ?>">
            <!-- Overlay Gelap -->
            <div class="absolute inset-0 bg-gradient-to-br from-slate-950/70 via-emerald-950/60 to-slate-900/75"></div>

            <!-- Mini Kartu Login -->
            <div class="relative z-10 w-full max-w-xs bg-white/95 backdrop-blur rounded-2xl shadow-2xl overflow-hidden">
                <div class="h-1.5 bg-gradient-to-r from-emerald-500 via-teal-500 to-emerald-700"></div>
                <div class="p-6 text-center">
                    <div class="flex items-center justify-center gap-3 mb-3">
                        <img id="prevLogoKemenag" src="<?= e($curLogoKemenag) ?>" alt="Kemenag"
                             class="h-12 w-12 object-contain <?= $curLogoKemenag ? '' : 'hidden' ?>">
                        <img id="prevLogoMin" src="<?= e($curLogoMin) ?>" alt="MIN 1 Pringsewu"
                             class="h-12 w-12 object-contain <?= $curLogoMin ? '' : 'hidden' ?>">
                    </div>
                    <div class="text-[9px] font-bold tracking-widest text-emerald-700 uppercase">
                        Kementerian Agama Republik Indonesia
                    </div>
                    <div class="text-base font-bold text-slate-800 mt-0.5">SIM-ASET MADRASAH</div>
                    <div class="text-xs font-semibold text-slate-600 mt-0.5">
                        <?= e($profil['nama_madrasah'] ?: 'MIN 1 PRINGSEWU') ?>
                    </div>

                    <div class="mt-4 space-y-2 text-left">
                        <div class="h-8 rounded-lg bg-slate-100 border border-slate-200 px-3 flex items-center text-[11px] text-slate-400">Username</div>
                        <div class="h-8 rounded-lg bg-slate-100 border border-slate-200 px-3 flex items-center text-[11px] text-slate-400">Password</div>
                        <div class="h-8 rounded-lg bg-emerald-600 text-white font-semibold text-xs flex items-center justify-center">Masuk ke Aplikasi</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function previewFile(input, thumbId, emptyId, liveId) {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function(e) {
        const thumb = document.getElementById(thumbId);
        const empty = document.getElementById(emptyId);
        const live  = document.getElementById(liveId);
        thumb.src = e.target.result;
        thumb.classList.remove('hidden');
        if (empty) empty.classList.add('hidden');
        if (live) {
            live.src = e.target.result;
            live.classList.remove('hidden');
        }
    };
    reader.readAsDataURL(file);
}

function previewBg(input) {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function(e) {
        const thumb  = document.getElementById('thumbBg');
        const empty  = document.getElementById('emptyBg');
        const canvas = document.getElementById('previewCanvas');
        thumb.src = e.target.result;
        thumb.classList.remove('hidden');
        if (empty) empty.classList.add('hidden');
        canvas.style.backgroundImage = `url('${e.target.result}')`;
    };
    reader.readAsDataURL(file);
}
</script>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>