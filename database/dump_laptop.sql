/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19-11.4.13-MariaDB, for debian-linux-gnu (x86_64)
--
-- Host: localhost    Database: aset_madrasah
-- ------------------------------------------------------
-- Server version	11.4.13-MariaDB-ubu2404

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;

--
-- Table structure for table `aset_tetap`
--

DROP TABLE IF EXISTS `aset_tetap`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `aset_tetap` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_barang` varchar(50) NOT NULL,
  `nup` int(11) NOT NULL DEFAULT 1,
  `nama_barang` varchar(150) NOT NULL,
  `kategori_id` int(11) NOT NULL,
  `ruangan_id` int(11) NOT NULL,
  `merk_tipe` varchar(120) DEFAULT NULL,
  `tahun_perolehan` year(4) NOT NULL,
  `sumber_dana` enum('BOS','DIPA','Komite','Hibah','Lainnya') NOT NULL DEFAULT 'BOS',
  `nilai_perolehan` decimal(15,2) NOT NULL DEFAULT 0.00,
  `kondisi` enum('Baik','Rusak Ringan','Rusak Berat') NOT NULL DEFAULT 'Baik',
  `status` enum('Aktif','Dipinjam','Perbaikan','Usulan Hapus','Dihapus') NOT NULL DEFAULT 'Aktif',
  `foto_path` varchar(255) DEFAULT NULL,
  `dokumen_path` varchar(255) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_kode_nup` (`kode_barang`,`nup`),
  KEY `fk_aset_kategori` (`kategori_id`),
  KEY `fk_aset_ruangan` (`ruangan_id`),
  CONSTRAINT `fk_aset_kategori` FOREIGN KEY (`kategori_id`) REFERENCES `kategori_aset` (`id`),
  CONSTRAINT `fk_aset_ruangan` FOREIGN KEY (`ruangan_id`) REFERENCES `ruangan` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `aset_tetap`
--

LOCK TABLES `aset_tetap` WRITE;
/*!40000 ALTER TABLE `aset_tetap` DISABLE KEYS */;
INSERT INTO `aset_tetap` VALUES
(1,'20260102022',1,'Komputer Labolatorium',2,4,'SPC',2026,'BOS',6500000.00,'Baik','Aktif','/uploads/foto_aset/aset_1795607547_488.jpeg',NULL,'','2026-11-25 11:52:27','2026-11-25 11:59:16');
/*!40000 ALTER TABLE `aset_tetap` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `barang_persediaan`
--

DROP TABLE IF EXISTS `barang_persediaan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `barang_persediaan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_item` varchar(30) NOT NULL,
  `nama_item` varchar(150) NOT NULL,
  `kategori_id` int(11) NOT NULL,
  `satuan` varchar(30) NOT NULL DEFAULT 'Pcs',
  `stok_saat_ini` int(11) NOT NULL DEFAULT 0,
  `stok_minimum` int(11) NOT NULL DEFAULT 5,
  `lokasi_rak` varchar(50) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode_item` (`kode_item`),
  KEY `fk_persediaan_kat` (`kategori_id`),
  CONSTRAINT `fk_persediaan_kat` FOREIGN KEY (`kategori_id`) REFERENCES `kategori_aset` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `barang_persediaan`
--

LOCK TABLES `barang_persediaan` WRITE;
/*!40000 ALTER TABLE `barang_persediaan` DISABLE KEYS */;
INSERT INTO `barang_persediaan` VALUES
(1,'ATK-001','Kertas HVS 70 Gram F4',6,'Pcs',2,5,'Lemari 1','2026-11-25 11:53:42');
/*!40000 ALTER TABLE `barang_persediaan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kategori_aset`
--

DROP TABLE IF EXISTS `kategori_aset`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kategori_aset` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_kategori` varchar(20) NOT NULL,
  `nama_kategori` varchar(100) NOT NULL,
  `jenis` enum('tetap','persediaan') NOT NULL DEFAULT 'tetap',
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode_kategori` (`kode_kategori`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kategori_aset`
--

LOCK TABLES `kategori_aset` WRITE;
/*!40000 ALTER TABLE `kategori_aset` DISABLE KEYS */;
INSERT INTO `kategori_aset` VALUES
(1,'KIB-A','Tanah','tetap'),
(2,'KIB-B','Peralatan dan Mesin','tetap'),
(3,'KIB-C','Gedung dan Bangunan','tetap'),
(4,'KIB-D','Jalan, Irigasi dan Jaringan','tetap'),
(5,'KIB-E','Aset Tetap Lainnya (Buku/Perpus)','tetap'),
(6,'ATK','Alat Tulis Kantor','persediaan'),
(7,'BRT','Bahan Kebersihan & Rumah Tangga','persediaan'),
(8,'UKM','Obat-obatan & Perlengkapan UKS','persediaan');
/*!40000 ALTER TABLE `kategori_aset` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `mutasi_aset`
--

DROP TABLE IF EXISTS `mutasi_aset`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mutasi_aset` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aset_id` int(11) NOT NULL,
  `ruangan_asal_id` int(11) NOT NULL,
  `ruangan_tujuan_id` int(11) NOT NULL,
  `tanggal_mutasi` date NOT NULL,
  `alasan` text DEFAULT NULL,
  `petugas_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_mutasi_aset` (`aset_id`),
  KEY `fk_mutasi_asal` (`ruangan_asal_id`),
  KEY `fk_mutasi_tujuan` (`ruangan_tujuan_id`),
  KEY `fk_mutasi_petugas` (`petugas_id`),
  CONSTRAINT `fk_mutasi_asal` FOREIGN KEY (`ruangan_asal_id`) REFERENCES `ruangan` (`id`),
  CONSTRAINT `fk_mutasi_aset` FOREIGN KEY (`aset_id`) REFERENCES `aset_tetap` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mutasi_petugas` FOREIGN KEY (`petugas_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mutasi_tujuan` FOREIGN KEY (`ruangan_tujuan_id`) REFERENCES `ruangan` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `mutasi_aset`
--

LOCK TABLES `mutasi_aset` WRITE;
/*!40000 ALTER TABLE `mutasi_aset` DISABLE KEYS */;
/*!40000 ALTER TABLE `mutasi_aset` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pemeliharaan`
--

DROP TABLE IF EXISTS `pemeliharaan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pemeliharaan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aset_id` int(11) NOT NULL,
  `tanggal_lapor` date NOT NULL,
  `keluhan` text NOT NULL,
  `tindakan` text DEFAULT NULL,
  `vendor` varchar(120) DEFAULT NULL,
  `biaya` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tanggal_selesai` date DEFAULT NULL,
  `status` enum('Dilaporkan','Proses','Selesai') NOT NULL DEFAULT 'Dilaporkan',
  `bukti_path` varchar(255) DEFAULT NULL,
  `petugas_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_pelihara_aset` (`aset_id`),
  KEY `fk_pelihara_petugas` (`petugas_id`),
  CONSTRAINT `fk_pelihara_aset` FOREIGN KEY (`aset_id`) REFERENCES `aset_tetap` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pelihara_petugas` FOREIGN KEY (`petugas_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pemeliharaan`
--

LOCK TABLES `pemeliharaan` WRITE;
/*!40000 ALTER TABLE `pemeliharaan` DISABLE KEYS */;
INSERT INTO `pemeliharaan` VALUES
(1,1,'2026-11-25','Service mainboard','selesai','Raka KOM',800000.00,'2026-11-25','Selesai',NULL,1);
/*!40000 ALTER TABLE `pemeliharaan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `peminjaman`
--

DROP TABLE IF EXISTS `peminjaman`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `peminjaman` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `aset_id` int(11) NOT NULL,
  `peminjam_nama` varchar(120) NOT NULL,
  `keperluan` varchar(200) DEFAULT NULL,
  `tanggal_pinjam` datetime NOT NULL,
  `batas_kembali` datetime NOT NULL,
  `tanggal_kembali` datetime DEFAULT NULL,
  `kondisi_kembali` enum('Baik','Rusak Ringan','Rusak Berat') DEFAULT NULL,
  `status` enum('Dipinjam','Dikembalikan') NOT NULL DEFAULT 'Dipinjam',
  `petugas_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_pinjam_aset` (`aset_id`),
  KEY `fk_pinjam_petugas` (`petugas_id`),
  CONSTRAINT `fk_pinjam_aset` FOREIGN KEY (`aset_id`) REFERENCES `aset_tetap` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pinjam_petugas` FOREIGN KEY (`petugas_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `peminjaman`
--

LOCK TABLES `peminjaman` WRITE;
/*!40000 ALTER TABLE `peminjaman` DISABLE KEYS */;
/*!40000 ALTER TABLE `peminjaman` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pengaturan_madrasah`
--

DROP TABLE IF EXISTS `pengaturan_madrasah`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengaturan_madrasah` (
  `id` int(11) NOT NULL DEFAULT 1,
  `nama_madrasah` varchar(150) NOT NULL,
  `nsm` varchar(30) DEFAULT NULL,
  `npsn` varchar(30) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `login_bg_path` varchar(255) DEFAULT NULL,
  `kepala_madrasah` varchar(120) DEFAULT NULL,
  `nip_kamad` varchar(30) DEFAULT NULL,
  `pengurus_barang` varchar(120) DEFAULT NULL,
  `nip_pengurus` varchar(30) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengaturan_madrasah`
--

LOCK TABLES `pengaturan_madrasah` WRITE;
/*!40000 ALTER TABLE `pengaturan_madrasah` DISABLE KEYS */;
INSERT INTO `pengaturan_madrasah` VALUES
(1,'MIN 1 Pringsewu','111118100001','675944','Pager Sari Pekon Fajar Agung Barat Kecamatan Pringsewu Kabupaten Pringsewu 35373','/uploads/logo/logo_madrasah_1795607735.jpg','/uploads/bg/login_bg_1795610356.jpg','Umi Kalsum, S.Ag., M.Pd.I','197403202007102003','Nur Rohmiatul Lailiyah, S.Pd','','2026-11-25 12:39:16');
/*!40000 ALTER TABLE `pengaturan_madrasah` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ruangan`
--

DROP TABLE IF EXISTS `ruangan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ruangan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_ruang` varchar(20) NOT NULL,
  `nama_ruang` varchar(100) NOT NULL,
  `pj_nama` varchar(120) DEFAULT NULL,
  `pj_nip` varchar(30) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode_ruang` (`kode_ruang`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ruangan`
--

LOCK TABLES `ruangan` WRITE;
/*!40000 ALTER TABLE `ruangan` DISABLE KEYS */;
INSERT INTO `ruangan` VALUES
(1,'R-KAMAD','Ruang Kepala Madrasah','Kepala Madrasah',NULL,NULL),
(2,'R-GURU','Ruang Guru','Koordinator Guru',NULL,NULL),
(3,'R-TU','Ruang Tata Usaha','Staf TU',NULL,NULL),
(4,'R-LABKOM','Laboratorium Komputer','Penanggung Jawab Lab',NULL,NULL),
(5,'R-PERPUS','Perpustakaan','Pustakawan',NULL,NULL),
(6,'R-UKS','Ruang UKS','Pembina UKS',NULL,NULL),
(7,'R-GUDANG','Gudang Persediaan','Pengurus Barang',NULL,NULL),
(8,'R-KLS1A','Kelas 1A','Fatullailah, S.Pd','Wali Kelas',NULL);
/*!40000 ALTER TABLE `ruangan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transaksi_persediaan`
--

DROP TABLE IF EXISTS `transaksi_persediaan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `transaksi_persediaan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) NOT NULL,
  `tipe` enum('masuk','keluar','opname') NOT NULL,
  `jumlah` int(11) NOT NULL,
  `stok_akhir` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `pihak_terkait` varchar(120) DEFAULT NULL COMMENT 'Sumber pembelian atau nama pengambil',
  `keterangan` text DEFAULT NULL,
  `petugas_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_trans_item` (`item_id`),
  KEY `fk_trans_petugas` (`petugas_id`),
  CONSTRAINT `fk_trans_item` FOREIGN KEY (`item_id`) REFERENCES `barang_persediaan` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_trans_petugas` FOREIGN KEY (`petugas_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transaksi_persediaan`
--

LOCK TABLES `transaksi_persediaan` WRITE;
/*!40000 ALTER TABLE `transaksi_persediaan` DISABLE KEYS */;
INSERT INTO `transaksi_persediaan` VALUES
(1,1,'masuk',10,10,'2026-11-25','Belanja Bendahara','Kebutuhan Perkantoran',1,'2026-11-25 11:53:26'),
(2,1,'keluar',8,2,'2026-11-25','Amelia','',1,'2026-11-25 11:53:42');
/*!40000 ALTER TABLE `transaksi_persediaan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(120) NOT NULL,
  `nip` varchar(30) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','pengurus','kamad','guru') NOT NULL DEFAULT 'guru',
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES
(1,'Administrator Aset','-','admin','$2y$10$Wq0TQydl0mHg6qvoNrEUKeAYgY8LQ/175kefY.c4zRwya3AwCbFvK','admin',1,'2026-11-25 11:38:54'),
(2,'Hasan Fajari','199403202020121006','hasan.fajari','$2y$10$6r6IEiVsBoGxyA8bA7799uBjtTEX0FKA7nyJaGjGSt/EQ9sZnkl4C','admin',1,'2026-11-25 12:26:01');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

-- Dump completed on 2026-11-25 19:42:26
