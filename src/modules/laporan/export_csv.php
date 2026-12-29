<?php
// src/modules/laporan/export_csv.php
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$jenis = $_GET['jenis'] ?? 'aset';
$tgl   = date('Y-m-d');

if ($jenis === 'persediaan') {
    $filename = "stok_persediaan_madrasah_{$tgl}.csv";
    $rows = $pdo->query("
        SELECT b.kode_item, b.nama_item, k.nama_kategori, b.satuan, b.stok_saat_ini, b.stok_minimum, b.lokasi_rak
        FROM barang_persediaan b
        JOIN kategori_aset k ON b.kategori_id = k.id
        ORDER BY b.nama_item ASC
    ")->fetchAll();

    $headers = ['Kode Item', 'Nama Barang', 'Kategori', 'Satuan', 'Stok Saat Ini', 'Stok Minimum', 'Lokasi Rak'];
} else {
    $filename = "daftar_aset_tetap_madrasah_{$tgl}.csv";
    $rows = $pdo->query("
        SELECT a.kode_barang, a.nup, a.nama_barang, k.kode_kategori, k.nama_kategori,
               r.kode_ruang, r.nama_ruang, a.merk_tipe, a.tahun_perolehan, a.sumber_dana,
               a.nilai_perolehan, a.kondisi, a.status, a.keterangan
        FROM aset_tetap a
        JOIN kategori_aset k ON a.kategori_id = k.id
        JOIN ruangan r ON a.ruangan_id = r.id
        WHERE a.status != 'Dihapus'
        ORDER BY r.kode_ruang ASC, a.kode_barang ASC, a.nup ASC
    ")->fetchAll();

    $headers = [
        'Kode Barang', 'NUP', 'Nama Barang', 'Kode KIB', 'Kategori',
        'Kode Ruang', 'Nama Ruangan', 'Merk/Tipe', 'Tahun', 'Sumber Dana',
        'Nilai Perolehan', 'Kondisi', 'Status', 'Keterangan'
    ];
}

header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"$filename\"");

$output = fopen('php://output', 'w');
// Tambahkan UTF-8 BOM agar Excel/Calc mengenali karakter dengan benar
fwrite($output, "\xEF\xBB\xBF");

fputcsv($output, $headers);
foreach ($rows as $row) {
    fputcsv($output, array_values($row));
}
fclose($output);
exit;
