<?php
/* Beranda (halaman pertama setelah login).
Anggota : ringkasan pinjaman, denda, pengingat jatuh tempo.
Petugas : statistik perpustakaan, grafik peminjaman, transaksi terbaru.
   Keduanya melihat daftar buku terpopuler. */
require __DIR__ . '/config.php'; Auth::guard();

/* Kotak "belum ada data". Dibuat di sini kalau belum ada di classes.php, jadi tidak perlu mengubah file lain. */
if (!function_exists('kosong')) {
      function kosong(string $ikon, string $judul, string $teks = '', string $url = '', string $tombol = ''): string {
      return '<div class="card" style="text-align:center;padding:36px 20px;margin:16px 0">'
            . '<div style="font-size:2.6rem;line-height:1">' . $ikon . '</div>'
            . '<h2 style="margin:12px 0 4px">' . e($judul) . '</h2>'
            . ($teks !== '' ? '<p class="sub" style="margin:0 0 14px">' . e($teks) . '</p>' : '')
            . ($url !== '' && $tombol !== '' ? '<a class="btn" href="' . e($url) . '">' . e($tombol) . '</a>' : '')
            . '</div>';
}
}

$u = Auth::user(); $adm = Auth::isAdmin(); $judul = 'Beranda'; include __DIR__ . '/inc/header.php';
// status yang dianggap masih dipinjam
$aktif = "d.status IN ('dipinjam','diajukan')"; $pinjaman = []; $dendaBelum = 0; $recent = [];
// nilai awal semua variabel, supaya tidak pernah muncul "Undefined variable"
$telat = 0; $populer = []; $jtDekat = 0; $perBulan = []; $perKat = []; $segera = [];

// ===== data untuk petugas: kartu statistik + transaksi terbaru =====
if ($adm) {
      $s = [['Judul buku', DB::val('SELECT COUNT(*) FROM buku')], ['Anggota', DB::val("SELECT COUNT(*) FROM users WHERE role='anggota'")],
            ['Sedang dipinjam', DB::val("SELECT COUNT(*) FROM peminjaman_detail d WHERE $aktif")],
            ['Terlambat', DB::val("SELECT COUNT(*) FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id WHERE $aktif AND p.jatuh_tempo<CURDATE()")],
            ['Denda belum lunas', rp(DB::val("SELECT COALESCE(SUM(jumlah),0) FROM denda WHERE status='belum'"))]];
            $svg = '<svg style="color:var(--c)" width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">';
            $ikon = [
        $svg . '<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/></svg>',   // judul buku
      $svg . '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>'
           . '<path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',     // anggota
      '📖', '⏰', '💰'];
      $recent = DB::all("SELECT p.id,u.nama,b.judul,p.tgl_pinjam,p.jatuh_tempo,d.status FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id
            JOIN users u ON u.id=p.user_id JOIN buku b ON b.id=d.buku_id ORDER BY d.id DESC LIMIT 6");
} else {
    // ===== data untuk anggota: buku yang sedang dipinjam + denda =====
$pinjaman = DB::all("SELECT b.id,b.judul,b.cover,p.tgl_pinjam,p.jatuh_tempo FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id JOIN buku b ON b.id=d.buku_id
                  WHERE p.user_id=? AND $aktif ORDER BY p.jatuh_tempo", [$u['id']]);
                  $dendaBelum = (int)DB::val("SELECT COALESCE(SUM(jumlah),0) FROM denda WHERE user_id=? AND status='belum'", [$u['id']]);
                  $s = [['Sedang dipinjam', count($pinjaman)], ['Jatuh tempo terdekat', $pinjaman ? tgl($pinjaman[0]['jatuh_tempo']) : '-'], ['Denda belum lunas', rp($dendaBelum)]];
                  $ikon = ['📖', '📅', '💰'];
}
$jam = (int)date('G'); $sapa = $jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 18 ? 'Selamat sore' : 'Selamat malam'));   // sapaan sesuai jam (WIB)
$bln = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
// buku anggota yang jatuh tempo hari ini / besok (belum telat)
foreach ($pinjaman as $p) {
      $sisa = (int)(new DateTime(date('Y-m-d')))->diff(new DateTime($p['jatuh_tempo']))->format('%r%a');
      if ($sisa >= 0 && $sisa <= 1) $segera[] = [$p['judul'], $sisa];
}
if ($adm) {   // petugas: jumlah buku yang jatuh tempo hari ini / besok
$jtDekat = (int)DB::val("SELECT COUNT(*) FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id
                        WHERE $aktif AND p.jatuh_tempo BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 1 DAY)");
}
if ($adm) {   // data grafik: peminjaman 6 bulan terakhir + peminjaman per kategori
    for ($i = 5; $i >= 0; $i--) $perBulan[date('Y-m', strtotime("first day of -$i month"))] = 0;   // isi 0 dulu supaya bulan kosong tetap tampil
foreach (DB::all("SELECT DATE_FORMAT(p.tgl_pinjam,'%Y-%m') bln, COUNT(*) n FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id
                  WHERE p.tgl_pinjam >= DATE_SUB(DATE_FORMAT(CURDATE(),'%Y-%m-01'), INTERVAL 5 MONTH) GROUP BY bln") as $r) $perBulan[$r['bln']] = (int)$r['n'];
                  $perKat = DB::all('SELECT k.nama, COUNT(d.id) n FROM kategori k LEFT JOIN buku b ON b.kategori_id=k.id LEFT JOIN peminjaman_detail d ON d.buku_id=b.id GROUP BY k.id,k.nama ORDER BY n DESC');
                  $maksB = max($perBulan) ?: 1; $maksK = max(array_column($perKat, 'n') ?: [1]) ?: 1;
}
// 4 buku yang paling sering dipinjam (untuk semua role)
$populer = DB::all('SELECT b.id,b.judul,b.penulis,b.cover,COUNT(d.id) n FROM buku b LEFT JOIN peminjaman_detail d ON d.buku_id=b.id GROUP BY b.id ORDER BY n DESC,b.judul LIMIT 4');
// jumlah buku anggota yang sudah lewat jatuh tempo
$telat = count(array_filter($pinjaman, fn($p) => Peminjaman::hariTerlambat($p['jatuh_tempo']) > 0));
?>
<div class="hero"><h1><?= $sapa ?>, <?= e(explode(' ', trim($u['nama']))[0]) ?> 👋</h1><p><?= $adm ? 'Ringkasan perpustakaan hari ini.' : 'Mau baca apa hari ini? Ada banyak buku seru menunggumu.' ?></p></div>
<?php foreach ($segera as [$jd, $sisa]): ?><div class="alert warn">⏰ Buku <b><?= e($jd) ?></b> jatuh tempo <?= $sisa ? 'besok' : 'hari ini' ?>. Kembalikan ke petugas, atau <a href="<?= BASE ?>/riwayat.php">perpanjang di Riwayat</a>.</div><?php endforeach; ?>
<?php if ($adm && $jtDekat): ?><div class="alert warn">⏰ Ada <b><?= $jtDekat ?></b> buku yang jatuh tempo hari ini atau besok. <a href="<?= BASE ?>/admin/pengembalian.php">Lihat pengembalian</a></div><?php endif; ?>
<?php if ($telat): ?><div class="alert err">⚠️ Kamu punya <b><?= $telat ?></b> buku yang sudah lewat jatuh tempo. Segera kembalikan ke petugas ya!</div><?php endif; ?>
<?php if ($dendaBelum): ?><div class="alert warn">💰 Ada denda belum lunas <b><?= rp($dendaBelum) ?></b>. <a href="<?= BASE ?>/denda.php">Lihat detail denda</a></div><?php endif; ?>
<div class="stats"><?php foreach ($s as $i => [$l, $v]): ?><div class="card stat c<?= $i + 1 ?>"><i><?= $ikon[$i] ?></i><b><?= e($v) ?></b><span><?= $l ?></span></div><?php endforeach; ?></div>
<p><a class="btn" href="<?= BASE ?>/katalog.php">Cari & pinjam buku</a> <a class="btn sec" href="<?= BASE ?>/riwayat.php">Lihat riwayat</a> <a class="btn sec" href="<?= BASE ?>/katalog.php?fav=1">❤️ Favorit saya</a>
<?php if (!$adm): ?><a class="btn sec" href="<?= BASE ?>/denda.php">Denda saya</a><?php endif; ?> <a class="btn sec" href="<?= BASE ?>/profil.php">Ganti password</a></p>
<?php if (!$adm && !$pinjaman): ?><?= kosong('📚', 'Belum ada buku yang kamu pinjam', 'Yuk pilih bacaan pertamamu dari katalog.', BASE . '/katalog.php', 'Lihat katalog') ?><?php endif; ?>
<?php if ($pinjaman): ?><h2>📖 Sedang kamu pinjam</h2><div class="pj-list">
<?php foreach ($pinjaman as $p): $sisa = (int)(new DateTime(date('Y-m-d')))->diff(new DateTime($p['jatuh_tempo']))->format('%r%a');
[$kls, $tx] = $sisa < 0 ? ['red', 'Terlambat ' . abs($sisa) . ' hari'] : ($sisa <= 2 ? ['amber', $sisa ? "Sisa $sisa hari" : 'Hari ini terakhir!'] : ['green', "Sisa $sisa hari"]);
// bar sisa waktu: penuh saat baru dipinjam, menyusut mendekati jatuh tempo (merah penuh kalau telat)
$total = max(1, (int)(new DateTime($p['tgl_pinjam']))->diff(new DateTime($p['jatuh_tempo']))->days);
$pct = $sisa < 0 ? 100 : max(5, round($sisa / $total * 100));
$warna = ['green' => '#2f9e6b', 'amber' => '#e8a317', 'red' => '#d6304f'][$kls]; ?>
<div class="card pj"><div class="mini"><img src="<?= BASE ?>/cover.php?id=<?= (int)$p['id'] ?>" alt=""></div>
<div><b><?= e($p['judul']) ?></b><small>Kembali: <?= tgl($p['jatuh_tempo']) ?></small><span class="badge <?= $kls ?>"><?= $tx ?></span>
<div class="sisa"><i style="width:<?= $pct ?>%;background:<?= $warna ?>"></i></div></div></div><?php endforeach; ?></div><?php endif; ?>

<?php if ($adm): ?><div class="grafik">
<div class="card"><h2 style="margin-top:0">Peminjaman 6 bulan terakhir</h2><div class="kolom">
<?php foreach ($perBulan as $b => $n): ?><div><span><?= $n ?></span><i style="height:<?= round($n / $maksB * 75) ?>%"></i><small><?= $bln[(int)substr($b, 5, 2) - 1] ?></small></div><?php endforeach; ?></div></div>
<div class="card"><h2 style="margin-top:0">Kategori paling sering dipinjam</h2>
<?php foreach ($perKat as $k): ?><div class="baris"><span><?= e($k['nama']) ?></span><div class="trek"><i style="width:<?= round($k['n'] / $maksK * 100) ?>%"></i></div><b><?= $k['n'] ?></b></div><?php endforeach; ?></div>
</div><?php endif; ?>

<?php if ($adm && $recent): ?><h2>Transaksi terbaru</h2><div class="scroll"><table class="tbl"><tr><th>Anggota</th><th>Buku</th><th>Pinjam</th><th>Jatuh tempo</th><th>Status</th></tr>
<?php foreach ($recent as $r): ?><tr><td><?= e($r['nama']) ?></td><td><?= e($r['judul']) ?></td><td><?= tgl($r['tgl_pinjam']) ?></td><td><?= tgl($r['jatuh_tempo']) ?></td><td><?= badge($r) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>

<h2>🔥 Buku terpopuler</h2><div class="pop-grid">
<?php foreach ($populer as $i => $b): ?><a class="card pop" href="<?= BASE ?>/katalog.php"><span class="rank">#<?= $i + 1 ?></span>
<div class="pcover"><img src="<?= BASE ?>/cover.php?id=<?= (int)$b['id'] ?>" alt=""></div>
<b><?= e($b['judul']) ?></b><small><?= e($b['penulis']) ?> · dipinjam <?= $b['n'] ?>x</small></a><?php endforeach; ?></div>
<?php include __DIR__ . '/inc/footer.php';