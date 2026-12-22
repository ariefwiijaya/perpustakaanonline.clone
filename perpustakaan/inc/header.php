<?php
/* Header + navbar yang di-include semua halaman. Menu anggota dan petugas berbeda; juga menampilkan pesan flash. */
$u = Auth::user(); $adm = Auth::isAdmin();
$menu = ['Beranda' => '/index.php', 'Katalog' => '/katalog.php', 'Riwayat' => '/riwayat.php', 'Denda' => '/denda.php'];
if ($adm) $menu = ['Beranda' => '/index.php', 'Katalog & Pinjam' => '/katalog.php', 'Pengembalian' => '/admin/pengembalian.php',
                  'Riwayat' => '/riwayat.php', 'Kelola Data' => '/admin/crud.php', 'Laporan' => '/admin/laporan.php']; ?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($judul ?? 'Perpustakaan') ?> · wjaya Perpustakaan</title>
<link rel="stylesheet" href="<?= BASE ?>/assets/style.css?v=<?= filemtime(__DIR__ . '/../assets/style.css') ?>"><?php if (!$adm): ?><script>if (localStorage.getItem('tema') === 'gelap') document.documentElement.dataset.tema = 'gelap'; // mode malam khusus anggota; dipasang sebelum halaman tampil biar tidak kedip</script><?php endif; ?></head><body>
<nav class="nav"><div class="wrap navin">
  <a class="brand" href="<?= BASE ?>/index.php">📚 wjaya Perpustakaan</a>
  <input type="checkbox" id="tg" hidden><label for="tg" class="burger">☰</label>
  <div class="links">
    <?php foreach ($menu as $n => $l): ?><a href="<?= BASE . $l ?>" class="<?= strpos($_SERVER['PHP_SELF'], $l) !== false ? 'on' : '' ?>"><?= $n ?></a><?php endforeach; ?>
    <?php if (!$adm): ?><button type="button" id="tema" class="tema" title="Mode malam / terang">🌙</button><?php endif; ?>
    <span class="who"><?= e($u['nama']) ?> (<?= $adm ? 'Petugas' : 'Anggota' ?>)</span>
    <form method="post" action="<?= BASE ?>/logout.php" class="fout"><?= csrf() ?><button class="out">Keluar</button></form>
  </div></div></nav>
<main class="wrap">
<?php if (!empty($_SESSION['flash'])): [$m, $t] = $_SESSION['flash']; unset($_SESSION['flash']); ?>
  <?php /* pesan ditampilkan sebagai toast oleh assets/app.js; <noscript> cadangan kalau JavaScript mati */ ?>
  <script>window.FLASH = <?= json_encode([$m, $t], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
  <noscript><div class="alert <?= e($t) ?>"><?= e($m) ?></div></noscript><?php endif; ?>