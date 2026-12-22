<?php
/* Bukti peminjaman: dibuka setelah meminjam (katalog.php) atau dari nomor transaksi di riwayat.php.
   Anggota hanya boleh melihat bukti miliknya sendiri, petugas boleh melihat semua. */
require __DIR__ . '/config.php'; Auth::guard();
$u = Auth::user(); $id = (int)($_GET['id'] ?? 0);

// Ambil data transaksi (anggota dibatasi ke transaksi miliknya)
$sql = 'SELECT p.*,u.nama,u.kelas FROM peminjaman p JOIN users u ON u.id=p.user_id WHERE p.id=?';
$a = [$id];
if (!Auth::isAdmin()) { $sql .= ' AND p.user_id=?'; $a[] = $u['id']; }
$p = DB::one($sql, $a);
if (!$p) { flash('Bukti peminjaman tidak ditemukan.', 'err'); header('Location: riwayat.php'); exit; }

// Daftar buku dalam transaksi ini
$buku = DB::all('SELECT b.judul,b.penulis,d.status FROM peminjaman_detail d JOIN buku b ON b.id=d.buku_id WHERE d.peminjaman_id=? ORDER BY d.id', [$id]);

$judul = 'Bukti Peminjaman'; include __DIR__ . '/inc/header.php'; ?>
<div class="card bukti">
  <h1>Bukti Peminjaman</h1>
  <p class="sub">Simpan atau tunjukkan bukti ini ke petugas saat mengembalikan buku.</p>
  <dl>
    <dt>No. transaksi</dt><dd>#<?= (int)$p['id'] ?></dd>
    <dt>Peminjam</dt><dd><?= e($p['nama']) ?><?= $p['kelas'] ? ' (' . e($p['kelas']) . ')' : '' ?></dd>
    <dt>Tanggal pinjam</dt><dd><?= tgl($p['tgl_pinjam']) ?></dd>
    <dt>Jatuh tempo</dt><dd><b><?= tgl($p['jatuh_tempo']) ?></b> (<?= (int)(new DateTime($p['tgl_pinjam']))->diff(new DateTime($p['jatuh_tempo']))->days ?> hari)</dd>
  </dl>
  <h2>Buku yang dipinjam</h2>
  <div class="scroll"><table class="tbl"><tr><th>#</th><th>Judul</th><th>Penulis</th><th>Status</th></tr>
    <?php foreach ($buku as $i => $b): ?>
      <tr><td><?= $i + 1 ?></td><td><?= e($b['judul']) ?></td><td><?= e($b['penulis']) ?></td>
      <td><?= badge(['status' => $b['status'], 'jatuh_tempo' => $p['jatuh_tempo']]) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <p class="sub" style="margin-top:14px">Keterlambatan dikenakan denda sesuai ketentuan perpustakaan.</p>
  <p class="noprint"><button class="btn" onclick="print()">Cetak bukti</button>
  <a class="btn sec" href="<?= BASE ?>/riwayat.php">Lihat riwayat</a>
  <a class="btn sec" href="<?= BASE ?>/katalog.php">Pinjam lagi</a></p>
</div>
<?php include __DIR__ . '/inc/footer.php';
