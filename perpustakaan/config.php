<?php
/* Konfigurasi aplikasi. Sesuaikan jika perlu. */
define('DB_HOST', 'localhost');
define('DB_NAME', 'db_perpustakaan');
define('DB_USER', 'root');
define('DB_PASS', '');
define('BASE', '/perpustakaan');   // nama folder di htdocs
define('LAMA_PINJAM', 7);          // hari, tanggal kembali ditentukan otomatis
define('MAKS_PINJAM', 3);          // maksimal buku yang boleh dipinjam bersamaan
define('PERPANJANG_HARI', 3);      // tambahan hari kalau anggota memperpanjang (cuma boleh 1x)
define('MAKS_GAGAL', 5);           // salah login sebanyak ini -> dikunci sementara
define('KUNCI_MENIT', 10);         // lama dikunci (menit)

/* ---- Pembayaran denda oleh anggota (diverifikasi petugas) ---- */
define('BAYAR_METODE', ['tunai' => 'Tunai ke petugas', 'transfer' => 'Transfer bank', 'qris' => 'QRIS / e-wallet']);
define('REKENING', ['bank' => 'BCA', 'nomor' => '1234567890', 'nama' => 'Perpustakaan wjaya']);   // GANTI dengan rekening asli
define('QRIS_GAMBAR', 'qris.png');     // simpan foto QRIS perpustakaan di folder assets
define('BAYAR_INFO', [                 // GANTI sesuai rekening / nomor perpustakaan yang asli
    'tunai'    => 'Serahkan uang pas ke petugas perpustakaan, lalu petugas akan mengonfirmasi pembayaranmu.',
    'transfer' => 'Transfer ke rekening di bawah ini, lalu isi 4 digit terakhir rekening pengirim atau nomor referensi.',
    'qris'     => 'Scan QRIS di bawah ini dengan m-banking atau e-wallet, lalu isi nomor referensi transaksi.',
]);

date_default_timezone_set('Asia/Jakarta');
session_start();
require_once __DIR__ . '/inc/classes.php';

// Proteksi CSRF untuk semua form POST
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
    http_response_code(400); exit('Token form tidak valid, silakan muat ulang halaman.');
}