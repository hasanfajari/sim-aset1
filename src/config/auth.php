<?php
// src/config/auth.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/database.php';

// Cek apakah user sudah login
function requireLogin(): void {
    if (!isset($_SESSION['user'])) {
        header('Location: /login.php');
        exit;
    }
}

// Cek hak akses berdasarkan role (contoh: requireRole(['admin', 'pengurus']))
function requireRole(array $allowedRoles): void {
    requireLogin();
    if (!in_array($_SESSION['user']['role'], $allowedRoles, true)) {
        http_response_code(403);
        die("<h2 style='font-family:sans-serif;text-align:center;margin-top:50px;'>403 - Akses Ditolak</h2><p style='text-align:center;font-family:sans-serif;'>Anda tidak memiliki izin untuk membuka halaman ini. <a href='/index.php'>Kembali ke Dashboard</a></p>");
    }
}

// Ambil data profil madrasah untuk kop & judul aplikasi
function getProfilMadrasah(PDO $pdo): array {
    $stmt = $pdo->query("SELECT * FROM pengaturan_madrasah WHERE id = 1 LIMIT 1");
    $data = $stmt->fetch();
    return $data ?: [
        'nama_madrasah' => 'Aset Madrasah',
        'alamat' => '-',
        'kepala_madrasah' => '-',
        'pengurus_barang' => '-'
    ];
}

// Helper keamanan output HTML (mencegah XSS)
function e(?string $str): string {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

// Helper format mata uang Rupiah
function rupiah(float|int|null $angka): string {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}
