<?php
// src/login.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';

if (isset($_SESSION['user'])) {
    header('Location: /index.php');
    exit;
}

$profil = getProfilMadrasah($pdo);
$error  = '';

$logoKemenag = (!empty($profil['logo_kemenag_path']) && file_exists(__DIR__ . $profil['logo_kemenag_path']))
    ? $profil['logo_kemenag_path'] : null;

$logoMin = (!empty($profil['logo_path']) && file_exists(__DIR__ . $profil['logo_path']))
    ? $profil['logo_path'] : null;

$bgPath = (!empty($profil['login_bg_path']) && file_exists(__DIR__ . $profil['login_bg_path']))
    ? $profil['login_bg_path'] : null;

$namaMadrasah = !empty($profil['nama_madrasah']) ? $profil['nama_madrasah'] : 'MIN 1 PRINGSEWU';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND aktif = 1 LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'       => $user['id'],
                'nama'     => $user['nama'],
                'username' => $user['username'],
                'role'     => $user['role'],
            ];
            header('Location: /index.php');
            exit;
        } else {
            $error = 'Username atau password salah, atau akun sedang nonaktif.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login SIM-ASET - <?= e($namaMadrasah) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .bg-kemenag-default {
            background-color: #064e3b;
            background-image:
                radial-gradient(at 15% 20%, rgba(16, 185, 129, 0.35) 0px, transparent 55%),
                radial-gradient(at 85% 80%, rgba(15, 118, 110, 0.45) 0px, transparent 55%),
                linear-gradient(135deg, #022c22 0%, #064e3b 50%, #0f172a 100%);
        }
    </style>
</head>
<body class="min-h-screen relative flex items-center justify-center p-4 overflow-hidden <?= $bgPath ? 'bg-slate-950' : 'bg-kemenag-default' ?>">

    <?php if ($bgPath): ?>
        <!-- Foto Background Penuh Layar -->
        <div class="fixed inset-0 bg-cover bg-center scale-105"
             style="background-image: url('<?= e($bgPath) ?>');"></div>
        <!-- Overlay Gelap Halus agar Kartu Login Kontras -->
        <div class="fixed inset-0 bg-gradient-to-br from-slate-950/75 via-emerald-950/60 to-slate-900/80 backdrop-blur-[2px]"></div>
    <?php endif; ?>

    <div class="relative z-10 w-full max-w-md">
        <div class="bg-white/95 backdrop-blur-md rounded-2xl shadow-2xl border border-white/40 overflow-hidden">
            <div class="h-1.5 bg-gradient-to-r from-emerald-600 via-teal-500 to-emerald-700"></div>

            <div class="p-7 sm:p-8">
                <!-- Logo Kemenag & MIN 1 Pringsewu -->
                <div class="text-center mb-6">
                    <?php if ($logoKemenag || $logoMin): ?>
                        <div class="flex items-center justify-center gap-4 mb-4">
                            <?php if ($logoKemenag): ?>
                                <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl bg-white shadow-sm border border-slate-100 p-2 flex items-center justify-center">
                                    <img src="<?= e($logoKemenag) ?>" alt="Logo Kemenag" class="max-h-full max-w-full object-contain">
                                </div>
                            <?php endif; ?>
                            <?php if ($logoMin): ?>
                                <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl bg-white shadow-sm border border-slate-100 p-2 flex items-center justify-center">
                                    <img src="<?= e($logoMin) ?>" alt="Logo <?= e($namaMadrasah) ?>" class="max-h-full max-w-full object-contain">
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-gradient-to-br from-emerald-600 to-teal-700 text-white shadow-lg mb-4">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                        </div>
                    <?php endif; ?>

                    <p class="text-[11px] font-bold tracking-widest text-emerald-700 uppercase">
                        Kementerian Agama Republik Indonesia
                    </p>
                    <h1 class="text-xl font-bold text-slate-800 tracking-tight mt-1">SIM-ASET MADRASAH</h1>
                    <p class="text-sm font-semibold text-slate-600 mt-0.5"><?= e($namaMadrasah) ?></p>
                    <?php if (!empty($profil['alamat']) && $profil['alamat'] !== '-'): ?>
                        <p class="text-xs text-slate-400 mt-1"><?= e($profil['alamat']) ?></p>
                    <?php endif; ?>
                </div>

                <?php if ($error): ?>
                    <div class="mb-5 p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs flex items-center gap-2">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                        </svg>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 uppercase tracking-wider mb-1.5">Username</label>
                        <input type="text" name="username" required autofocus autocomplete="username"
                               value="<?= e($_POST['username'] ?? '') ?>"
                               placeholder="Masukkan username"
                               class="w-full px-4 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500 transition">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 uppercase tracking-wider mb-1.5">Password</label>
                        <div class="relative">
                            <input type="password" id="inputPassword" name="password" required autocomplete="current-password"
                                   placeholder="Masukkan password"
                                   class="w-full pl-4 pr-11 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500 transition">
                            <button type="button" onclick="togglePassword()" title="Lihat / Sembunyikan Password"
                                    class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit"
                            class="w-full py-2.5 mt-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white font-semibold rounded-xl shadow-md transition">
                        Masuk ke Aplikasi
                    </button>
                </form>
            </div>

            <div class="px-8 py-3.5 bg-slate-50/90 border-t border-slate-100 text-center text-[11px] text-slate-500">
                Sistem Pengelolaan Aset &amp; Persediaan &bull; <?= e($namaMadrasah) ?> &copy; <?= date('Y') ?>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const input = document.getElementById('inputPassword');
            input.type = (input.type === 'password') ? 'text' : 'password';
        }
    </script>
</body>
</html>