-- Database Aplikasi Perpustakaan | Import lewat phpMyAdmin (tab Import)
CREATE DATABASE IF NOT EXISTS db_perpustakaan CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE db_perpustakaan;
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS denda, peminjaman_detail, peminjaman, denda_aturan, buku, kategori, users;
SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE users (            -- admin/petugas & anggota
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','anggota') NOT NULL DEFAULT 'anggota',
  kelas VARCHAR(30) NULL,
  no_hp VARCHAR(20) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE kategori (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(60) NOT NULL UNIQUE,
  deskripsi VARCHAR(200) NULL
) ENGINE=InnoDB;

CREATE TABLE buku (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kategori_id INT NOT NULL,
  judul VARCHAR(150) NOT NULL,
  penulis VARCHAR(100) NOT NULL,
  penerbit VARCHAR(100) NOT NULL,
  tahun INT NOT NULL,
  stok_total INT NOT NULL DEFAULT 1,
  stok_tersedia INT NOT NULL DEFAULT 1,
  FOREIGN KEY (kategori_id) REFERENCES kategori(id)
) ENGINE=InnoDB;

CREATE TABLE denda_aturan (     -- nominal denda yang dikelola admin (CRUD Denda)
  id INT AUTO_INCREMENT PRIMARY KEY,
  jenis ENUM('terlambat','rusak','hilang') NOT NULL UNIQUE,
  nominal INT NOT NULL,
  keterangan VARCHAR(150) NULL
) ENGINE=InnoDB;

CREATE TABLE peminjaman (       -- 1 transaksi bisa berisi banyak buku
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  tgl_pinjam DATE NOT NULL,
  jatuh_tempo DATE NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE peminjaman_detail (
  id INT AUTO_INCREMENT PRIMARY KEY,
  peminjaman_id INT NOT NULL,
  buku_id INT NOT NULL,
  status ENUM('dipinjam','diajukan','dikembalikan','hilang') NOT NULL DEFAULT 'dipinjam',
  kondisi ENUM('baik','rusak','hilang') NULL,
  tgl_kembali DATE NULL,
  FOREIGN KEY (peminjaman_id) REFERENCES peminjaman(id) ON DELETE CASCADE,
  FOREIGN KEY (buku_id) REFERENCES buku(id)
) ENGINE=InnoDB;

CREATE TABLE denda (            -- denda yang tercatat saat pengembalian
  id INT AUTO_INCREMENT PRIMARY KEY,
  detail_id INT NOT NULL,
  user_id INT NOT NULL,
  jenis ENUM('terlambat','rusak','hilang') NOT NULL,
  keterangan VARCHAR(100) NULL,
  jumlah INT NOT NULL,
  status ENUM('belum','lunas') NOT NULL DEFAULT 'belum',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (detail_id) REFERENCES peminjaman_detail(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- DATA AWAL (login: admin / admin123 ; budi & siti / anggota123)
INSERT INTO users (nama,username,password,role,kelas,no_hp) VALUES
('Petugas Perpustakaan','admin','$2b$10$IRizy9ua5DxHhUnzpcTb3OCYdXlb4iJllBjrDZC92gqumsQvrQffC','admin',NULL,'081200000001'),
('Budi Santoso','budi','$2b$10$islh4OG6xsk6aVcgKokBbeSUHgz2LisEqX86LIeWH7IU.r07faohW','anggota','XI PPLG 1','081200000002'),
('Siti Aisyah','siti','$2b$10$islh4OG6xsk6aVcgKokBbeSUHgz2LisEqX86LIeWH7IU.r07faohW','anggota','XI PPLG 1','081200000003');

INSERT INTO kategori (nama,deskripsi) VALUES
('Novel','Cerita fiksi populer'),('Komik','Komik & manga'),('Teknologi','Pemrograman dan komputer'),('Pelajaran','Buku pendukung sekolah');

INSERT INTO buku (kategori_id,judul,penulis,penerbit,tahun,stok_total,stok_tersedia) VALUES
(1,'Laskar Pelangi','Andrea Hirata','Bentang Pustaka',2005,4,4),
(1,'Bumi','Tere Liye','Gramedia',2014,3,3),
(1,'Dilan 1990','Pidi Baiq','Pastel Books',2014,2,2),
(2,'Detektif Conan Vol. 1','Gosho Aoyama','Elex Media',2000,3,3),
(2,'One Piece Vol. 1','Eiichiro Oda','Elex Media',2003,2,2),
(3,'Belajar PHP & MySQL','Abdul Kadir','Andi',2019,5,5),
(3,'Dasar HTML & CSS','Jon Duckett','Wiley',2011,3,3),
(4,'Matematika Kelas XI','Kemendikbud','Kemendikbud',2022,6,6);

INSERT INTO denda_aturan (jenis,nominal,keterangan) VALUES
('terlambat',1000,'Per hari per buku'),
('rusak',25000,'Per buku rusak'),
('hilang',75000,'Per buku hilang');
