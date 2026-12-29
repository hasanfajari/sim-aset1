<?php
// src/layouts/header.php
requireLogin();
$profil     = getProfilMadrasah($pdo);
$currentUri = $_SERVER['REQUEST_URI'];
$user       = $_SESSION['user'];

function isRouteActive(string $path, string $currentUri): bool {
    if ($path === '/index.php') {
        return $currentUri === '/' || str_starts_with($currentUri, '/index.php');
    }
    return str_starts_with($currentUri, $path);
}

function navClass(string $path, string $currentUri): string {
    return isRouteActive($path, $currentUri)
        ? 'bg-emerald-700 text-white font-medium shadow-sm'
        : 'text-emerald-100 hover:bg-emerald-800 hover:text-white';
}

function bottomNavClass(string $path, string $currentUri): string {
    return isRouteActive($path, $currentUri)
        ? 'text-emerald-700 font-semibold'
        : 'text-slate-500 hover:text-emerald-600';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($pageTitle ?? 'Dashboard') ?> - <?= e($profil['nama_madrasah']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Haluskan geser tabel horizontal di layar sentuh HP */
        .overflow-x-auto {
            -webkit-overflow-scrolling: touch;
        }
        /* Sembunyikan navigasi saat mencetak halaman rekap */
        @media print {
            #mobileSidebar, #sidebarBackdrop, #mobileBottomNav, #topHeader {
                display: none !important;
            }
            main {
                padding: 0 !important;
            }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen flex overflow-x-hidden">

    <!-- Backdrop Gelap untuk Drawer HP -->
    <div id="sidebarBackdrop"
         onclick="closeSidebar()"
         class="fixed inset-0 bg-slate-900/60 backdrop-blur-[1px] z-40 hidden md:hidden transition-opacity"></div>

    <!-- Sidebar (Drawer di HP, Tetap Terlihat di Laptop/Desktop) -->
    <aside id="mobileSidebar"
           class="fixed inset-y-0 left-0 z-50 w-72 md:w-64 bg-emerald-900 text-white flex flex-col transform -translate-x-full md:translate-x-0 md:static md:flex-shrink-0 transition-transform duration-200 ease-in-out shadow-2xl md:shadow-none">

        <!-- Header Sidebar + Tombol Tutup di HP -->
        <div class="p-4 md:p-5 border-b border-emerald-800 flex items-center justify-between gap-2">
            <div class="flex items-center gap-3 min-w-0">
                <?php if (!empty($profil['logo_path'])): ?>
                    <img src="<?= e($profil['logo_path']) ?>" alt="Logo"
                         class="w-10 h-10 object-contain rounded-lg bg-white p-1 flex-shrink-0">
                <?php endif; ?>
                <div class="min-w-0">
                    <h2 class="font-bold text-lg tracking-wide leading-tight">SIM-ASET</h2>
                    <p class="text-xs text-emerald-300 mt-0.5 truncate"><?= e($profil['nama_madrasah']) ?></p>
                </div>
            </div>
            <button type="button" onclick="closeSidebar()" aria-label="Tutup Menu"
                    class="md:hidden p-1.5 rounded-lg text-emerald-200 hover:bg-emerald-800 hover:text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Daftar Menu Navigasi -->
        <nav class="flex-1 p-3 space-y-1 text-sm overflow-y-auto">
            <a href="/index.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg <?= navClass('/index.php', $currentUri) ?>">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                <span>Dashboard</span>
            </a>

            <div class="pt-3 pb-1 px-3 text-[11px] uppercase tracking-wider text-emerald-400 font-semibold">Inventaris</div>
            <a href="/modules/aset/index.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg <?= navClass('/modules/aset', $currentUri) ?>">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                </svg>
                <span>Aset Tetap (BMN)</span>
            </a>
            <a href="/modules/persediaan/index.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg <?= navClass('/modules/persediaan', $currentUri) ?>">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
                </svg>
                <span>Persediaan &amp; Gudang</span>
            </a>
            <a href="/modules/sirkulasi/index.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg <?= navClass('/modules/sirkulasi', $currentUri) ?>">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                </svg>
                <span>Peminjaman &amp; Servis</span>
            </a>

            <div class="pt-3 pb-1 px-3 text-[11px] uppercase tracking-wider text-emerald-400 font-semibold">Pelaporan</div>
            <a href="/modules/laporan/index.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg <?= navClass('/modules/laporan', $currentUri) ?>">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>Cetak KIR &amp; Laporan</span>
            </a>

            <?php if (in_array($user['role'], ['admin', 'pengurus'], true)): ?>
            <div class="pt-3 pb-1 px-3 text-[11px] uppercase tracking-wider text-emerald-400 font-semibold">Pengaturan</div>
            <a href="/modules/master/index.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg <?= navClass('/modules/master/index.php', $currentUri) ?>">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
                <span>Master Data &amp; Profil</span>
            </a>
            <a href="/modules/master/tampilan.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg <?= navClass('/modules/master/tampilan.php', $currentUri) ?>">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <span>Tampilan &amp; Logo Login</span>
            </a>
            <?php endif; ?>

            <?php if ($user['role'] === 'admin'): ?>
            <a href="/modules/master/users.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg <?= navClass('/modules/master/users.php', $currentUri) ?>">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                </svg>
                <span>Manajemen Pengguna</span>
            </a>
            <a href="/modules/master/backup.php" class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg <?= navClass('/modules/master/backup.php', $currentUri) ?>">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                </svg>
                <span>Backup &amp; Restore</span>
            </a>
            <?php endif; ?>
        </nav>

        <!-- Info Akun & Tombol Keluar -->
        <div class="p-4 border-t border-emerald-800 text-xs">
            <div class="font-semibold truncate"><?= e($user['nama']) ?></div>
            <div class="text-emerald-300 capitalize mb-2.5">Role: <?= e($user['role']) ?></div>
            <a href="/logout.php" class="inline-block w-full text-center py-2 bg-red-600 hover:bg-red-700 rounded-lg text-white font-semibold transition">
                Keluar
            </a>
        </div>
    </aside>

    <!-- Area Konten Utama -->
    <div class="flex-1 flex flex-col min-w-0 w-full">
        <!-- Topbar Menempel di Atas -->
        <header id="topHeader" class="sticky top-0 z-30 bg-white/95 backdrop-blur border-b border-slate-200 px-4 md:px-6 py-3 md:py-4 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <!-- Tombol Hamburger (Khusus HP) -->
                <button type="button" onclick="openSidebar()" aria-label="Buka Menu"
                        class="md:hidden p-2 -ml-1 rounded-lg text-slate-600 hover:bg-slate-100 active:bg-slate-200">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <div class="min-w-0">
                    <h1 class="text-base md:text-lg font-bold text-slate-800 truncate"><?= e($pageTitle ?? 'Dashboard') ?></h1>
                    <p class="text-[11px] text-slate-400 truncate md:hidden"><?= e($profil['nama_madrasah']) ?></p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-shrink-0">
                <span class="hidden sm:inline-block text-xs md:text-sm text-slate-500"><?= date('d M Y') ?></span>
                <span class="md:hidden px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-semibold capitalize">
                    <?= e($user['role']) ?>
                </span>
            </div>
        </header>

        <!-- Konten Halaman (Beri ruang bawah ekstra di HP agar tidak tertutup Bottom Nav) -->
        <main class="p-4 md:p-6 pb-24 md:pb-6 flex-1 min-w-0">