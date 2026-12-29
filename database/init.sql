SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabel Pengguna
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(120) NOT NULL,
    nip VARCHAR(30) NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'pengurus', 'kamad', 'guru') NOT NULL DEFAULT 'guru',
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Pengaturan Profil & Kop Madrasah
CREATE TABLE IF NOT EXISTS pengaturan_madrasah (
    id INT PRIMARY KEY DEFAULT 1,
    nama_madrasah VARCHAR(150) NOT NULL,
    nsm VARCHAR(30) NULL,
    npsn VARCHAR(30) NULL,
    alamat TEXT NULL,
    logo_path VARCHAR(255) NULL,
    kepala_madrasah VARCHAR(120) NULL,
    nip_kamad VARCHAR(30) NULL,
    pengurus_barang VARCHAR(120) NULL,
    nip_pengurus VARCHAR(30) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. Master Ruangan (Untuk KIR)
CREATE TABLE IF NOT EXISTS ruangan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_ruang VARCHAR(20) NOT NULL UNIQUE,
    nama_ruang VARCHAR(100) NOT NULL,
    pj_nama VARCHAR(120) NULL,
    pj_nip VARCHAR(30) NULL,
    keterangan TEXT NULL
) ENGINE=InnoDB;

-- 4. Master Kategori Aset
CREATE TABLE IF NOT EXISTS kategori_aset (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_kategori VARCHAR(20) NOT NULL UNIQUE,
    nama_kategori VARCHAR(100) NOT NULL,
    jenis ENUM('tetap', 'persediaan') NOT NULL DEFAULT 'tetap'
) ENGINE=InnoDB;

-- 5. Aset Tetap (Inventaris / BMN)
CREATE TABLE IF NOT EXISTS aset_tetap (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_barang VARCHAR(50) NOT NULL,
    nup INT NOT NULL DEFAULT 1,
    nama_barang VARCHAR(150) NOT NULL,
    kategori_id INT NOT NULL,
    ruangan_id INT NOT NULL,
    merk_tipe VARCHAR(120) NULL,
    tahun_perolehan YEAR NOT NULL,
    sumber_dana ENUM('BOS', 'DIPA', 'Komite', 'Hibah', 'Lainnya') NOT NULL DEFAULT 'BOS',
    nilai_perolehan DECIMAL(15,2) NOT NULL DEFAULT 0,
    kondisi ENUM('Baik', 'Rusak Ringan', 'Rusak Berat') NOT NULL DEFAULT 'Baik',
    status ENUM('Aktif', 'Dipinjam', 'Perbaikan', 'Usulan Hapus', 'Dihapus') NOT NULL DEFAULT 'Aktif',
    foto_path VARCHAR(255) NULL,
    dokumen_path VARCHAR(255) NULL,
    keterangan TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_kode_nup (kode_barang, nup),
    CONSTRAINT fk_aset_kategori FOREIGN KEY (kategori_id) REFERENCES kategori_aset(id),
    CONSTRAINT fk_aset_ruangan FOREIGN KEY (ruangan_id) REFERENCES ruangan(id)
) ENGINE=InnoDB;

-- 6. Riwayat Mutasi Antar Ruangan
CREATE TABLE IF NOT EXISTS mutasi_aset (
    id INT AUTO_INCREMENT PRIMARY KEY,
    aset_id INT NOT NULL,
    ruangan_asal_id INT NOT NULL,
    ruangan_tujuan_id INT NOT NULL,
    tanggal_mutasi DATE NOT NULL,
    alasan TEXT NULL,
    petugas_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mutasi_aset FOREIGN KEY (aset_id) REFERENCES aset_tetap(id) ON DELETE CASCADE,
    CONSTRAINT fk_mutasi_asal FOREIGN KEY (ruangan_asal_id) REFERENCES ruangan(id),
    CONSTRAINT fk_mutasi_tujuan FOREIGN KEY (ruangan_tujuan_id) REFERENCES ruangan(id),
    CONSTRAINT fk_mutasi_petugas FOREIGN KEY (petugas_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 7. Log Pemeliharaan / Servis
CREATE TABLE IF NOT EXISTS pemeliharaan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    aset_id INT NOT NULL,
    tanggal_lapor DATE NOT NULL,
    keluhan TEXT NOT NULL,
    tindakan TEXT NULL,
    vendor VARCHAR(120) NULL,
    biaya DECIMAL(15,2) NOT NULL DEFAULT 0,
    tanggal_selesai DATE NULL,
    status ENUM('Dilaporkan', 'Proses', 'Selesai') NOT NULL DEFAULT 'Dilaporkan',
    bukti_path VARCHAR(255) NULL,
    petugas_id INT NULL,
    CONSTRAINT fk_pelihara_aset FOREIGN KEY (aset_id) REFERENCES aset_tetap(id) ON DELETE CASCADE,
    CONSTRAINT fk_pelihara_petugas FOREIGN KEY (petugas_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 8. Sirkulasi Peminjaman Aset
CREATE TABLE IF NOT EXISTS peminjaman (
    id INT AUTO_INCREMENT PRIMARY KEY,
    aset_id INT NOT NULL,
    peminjam_nama VARCHAR(120) NOT NULL,
    keperluan VARCHAR(200) NULL,
    tanggal_pinjam DATETIME NOT NULL,
    batas_kembali DATETIME NOT NULL,
    tanggal_kembali DATETIME NULL,
    kondisi_kembali ENUM('Baik', 'Rusak Ringan', 'Rusak Berat') NULL,
    status ENUM('Dipinjam', 'Dikembalikan') NOT NULL DEFAULT 'Dipinjam',
    petugas_id INT NULL,
    CONSTRAINT fk_pinjam_aset FOREIGN KEY (aset_id) REFERENCES aset_tetap(id) ON DELETE CASCADE,
    CONSTRAINT fk_pinjam_petugas FOREIGN KEY (petugas_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 9. Master Barang Persediaan (Gudang / Habis Pakai)
CREATE TABLE IF NOT EXISTS barang_persediaan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_item VARCHAR(30) NOT NULL UNIQUE,
    nama_item VARCHAR(150) NOT NULL,
    kategori_id INT NOT NULL,
    satuan VARCHAR(30) NOT NULL DEFAULT 'Pcs',
    stok_saat_ini INT NOT NULL DEFAULT 0,
    stok_minimum INT NOT NULL DEFAULT 5,
    lokasi_rak VARCHAR(50) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_persediaan_kat FOREIGN KEY (kategori_id) REFERENCES kategori_aset(id)
) ENGINE=InnoDB;

-- 10. Transaksi Kartu Stok Persediaan
CREATE TABLE IF NOT EXISTS transaksi_persediaan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    tipe ENUM('masuk', 'keluar', 'opname') NOT NULL,
    jumlah INT NOT NULL,
    stok_akhir INT NOT NULL,
    tanggal DATE NOT NULL,
    pihak_terkait VARCHAR(120) NULL COMMENT 'Sumber pembelian atau nama pengambil',
    keterangan TEXT NULL,
    petugas_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_trans_item FOREIGN KEY (item_id) REFERENCES barang_persediaan(id) ON DELETE CASCADE,
    CONSTRAINT fk_trans_petugas FOREIGN KEY (petugas_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ==========================================
-- DATA AWAL (SEEDING)
-- ==========================================

-- Akun Admin Default -> username: admin | password: password
INSERT INTO users (nama, nip, username, password_hash, role) VALUES
('Administrator Aset', '-', 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

INSERT INTO pengaturan_madrasah (id, nama_madrasah, alamat, kepala_madrasah, pengurus_barang) VALUES
(1, 'Madrasah Ibtidaiyah Negeri', 'Alamat Madrasah', 'Nama Kepala Madrasah', 'Nama Pengurus Barang');

INSERT INTO kategori_aset (kode_kategori, nama_kategori, jenis) VALUES
('KIB-A', 'Tanah', 'tetap'),
('KIB-B', 'Peralatan dan Mesin', 'tetap'),
('KIB-C', 'Gedung dan Bangunan', 'tetap'),
('KIB-D', 'Jalan, Irigasi dan Jaringan', 'tetap'),
('KIB-E', 'Aset Tetap Lainnya (Buku/Perpus)', 'tetap'),
('ATK', 'Alat Tulis Kantor', 'persediaan'),
('BRT', 'Bahan Kebersihan & Rumah Tangga', 'persediaan'),
('UKM', 'Obat-obatan & Perlengkapan UKS', 'persediaan');

INSERT INTO ruangan (kode_ruang, nama_ruang, pj_nama) VALUES
('R-KAMAD', 'Ruang Kepala Madrasah', 'Kepala Madrasah'),
('R-GURU', 'Ruang Guru', 'Koordinator Guru'),
('R-TU', 'Ruang Tata Usaha', 'Staf TU'),
('R-LABKOM', 'Laboratorium Komputer', 'Penanggung Jawab Lab'),
('R-PERPUS', 'Perpustakaan', 'Pustakawan'),
('R-UKS', 'Ruang UKS', 'Pembina UKS'),
('R-GUDANG', 'Gudang Persediaan', 'Pengurus Barang');
