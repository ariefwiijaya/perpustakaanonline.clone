<?php
/* Ulasan buku: semua pengguna bisa melihat rating & komentar.
   Anggota yang SUDAH mengembalikan buku ini boleh menulis / mengubah ulasannya (1 ulasan per anggota per buku).
   Pemilik ulasan boleh menghapus ulasannya sendiri; petugas boleh menghapus ulasan apa pun. */
require __DIR__ . '/config.php'; Auth::guard();
$u = Auth::user(); $adm = Auth::isAdmin(); $id = (int)($_GET['id'] ?? 0);

$b = DB::one('SELECT b.*,k.nama kategori FROM buku b JOIN kategori k ON k.id=b.kategori_id WHERE b.id=?', [$id]);
if (!$b) { flash('Buku tidak ditemukan.', 'err'); header('Location: katalog.php'); exit; }

// syarat menulis ulasan: anggota yang pernah mengembalikan buku ini
$boleh = !$adm && (int)DB::val("SELECT COUNT(*) FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id
                                WHERE p.user_id=? AND d.buku_id=? AND d.status='dikembalikan'", [$u['id'], $id]) > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['hapus'])) {
            $r = DB::one('SELECT user_id FROM ulasan WHERE id=? AND buku_id=?', [(int)$_POST['hapus'], $id]);
            if (!$r || (!$adm && (int)$r['user_id'] !== (int)$u['id'])) throw new Exception('Ulasan tidak ditemukan.');
            DB::q('DELETE FROM ulasan WHERE id=?', [(int)$_POST['hapus']]);
            flash('Ulasan dihapus.');
        } else {
            if (!$boleh) throw new Exception('Ulasan hanya bisa ditulis setelah kamu mengembalikan buku ini.');
            $rt = (int)($_POST['rating'] ?? 0); $km = trim($_POST['komentar'] ?? '');
            if ($rt < 1 || $rt > 5) throw new Exception('Pilih rating 1 sampai 5 bintang.');
            if (mb_strlen($km) > 500) throw new Exception('Komentar maksimal 500 karakter.');
            DB::q('INSERT INTO ulasan (user_id,buku_id,rating,komentar) VALUES (?,?,?,?)
                  ON DUPLICATE KEY UPDATE rating=VALUES(rating),komentar=VALUES(komentar),created_at=NOW()',
                  [$u['id'], $id, $rt, $km !== '' ? $km : null]);
            flash('Ulasan disimpan. Terima kasih!');
        }
    } catch (PDOException $ex) { flash('Kesalahan database.', 'err');
    } catch (Exception $ex) { flash($ex->getMessage(), 'err'); }
    header('Location: ulasan.php?id=' . $id); exit;
}

$list = DB::all('SELECT l.*,u.nama FROM ulasan l JOIN users u ON u.id=l.user_id WHERE l.buku_id=? ORDER BY l.created_at DESC', [$id]);
$jml = count($list); $rata = $jml ? array_sum(array_column($list, 'rating')) / $jml : 0;
$mine = null; foreach ($list as $l) if ((int)$l['user_id'] === (int)$u['id']) $mine = $l;
$judul = 'Ulasan ' . $b['judul']; include __DIR__ . '/inc/header.php'; ?>
<p><a href="<?= BASE ?>/katalog.php">&larr; Kembali ke katalog</a></p>
<div class="card"><div class="dtl">
  <div class="cover"><img src="<?= BASE ?>/cover.php?id=<?= (int)$b['id'] ?>" alt="Sampul <?= e($b['judul']) ?>"></div>
  <div><h1><?= e($b['judul']) ?></h1><p class="sub" style="margin-bottom:8px"><?= e($b['penulis']) ?> · <?= e($b['kategori']) ?> · <?= (int)$b['tahun'] ?></p>
    <?php if ($jml): ?><p style="margin:0"><span class="bt" style="color:#f5a623;font-size:1.3rem"><?= bintang((int)round($rata)) ?></span> <b><?= number_format($rata, 1, ',', '.') ?></b> dari 5 <small>(<?= $jml ?> ulasan)</small></p>
    <?php else: ?><p class="sub" style="margin:0">Belum ada ulasan untuk buku ini.</p><?php endif; ?></div>
</div></div>

<?php if ($boleh): ?>
<h2><?= $mine ? 'Ulasanmu (bisa diubah)' : 'Tulis ulasan' ?></h2>
<div class="card"><form method="post"><?= csrf() ?>
  <label class="f" style="margin-top:0">Rating</label>
  <div class="bintang"><?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" name="rating" id="r<?= $i ?>" value="<?= $i ?>" <?= $mine && (int)$mine['rating'] === $i ? 'checked' : '' ?>><label for="r<?= $i ?>" title="<?= $i ?> bintang">★</label><?php endfor; ?></div>
  <label class="f">Komentar (boleh kosong, maks. 500 karakter)</label>
  <textarea name="komentar" rows="4" maxlength="500" placeholder="Ceritakan pendapatmu tentang buku ini..."><?= e($mine['komentar'] ?? '') ?></textarea>
  <p><button class="btn"><?= $mine ? 'Simpan perubahan' : 'Kirim ulasan' ?></button></p>
</form></div>
<?php elseif ($adm): ?>
<div class="alert warn">Petugas tidak menulis ulasan, tapi bisa menghapus ulasan yang tidak pantas.</div>
<?php else: ?>
<div class="alert warn">Kamu bisa menulis ulasan setelah <b>mengembalikan</b> buku ini. <a href="<?= BASE ?>/riwayat.php">Lihat riwayat</a></div>
<?php endif; ?>

<h2>Ulasan pembaca</h2>
<?php foreach ($list as $l): ?>
<div class="card ulasan"><div>
  <b><?= e($l['nama']) ?></b> <small>· <?= tgl($l['created_at']) ?></small><br>
  <span class="bt"><?= bintang((int)$l['rating']) ?></span>
  <?php if ($l['komentar']): ?><p><?= nl2br(e($l['komentar'])) ?></p><?php endif; ?></div>
  <?php if ($adm || (int)$l['user_id'] === (int)$u['id']): ?>
  <form method="post" data-konfirmasi="Hapus ulasan ini?" data-judul="Hapus ulasan" data-ya="Ya, hapus" data-bahaya="1"><?= csrf() ?><button class="btn sm red" name="hapus" value="<?= (int)$l['id'] ?>">Hapus</button></form>
  <?php endif; ?></div>
<?php endforeach; ?>
<?php if (!$list): ?><?= kosong('⭐', 'Belum ada ulasan', 'Jadilah yang pertama mengulas buku ini setelah selesai membacanya.') ?><?php endif; ?>
<?php include __DIR__ . '/inc/footer.php';
