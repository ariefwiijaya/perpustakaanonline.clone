<?php
require __DIR__ . '/config.php'; Auth::guard();
$u = Auth::user();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !Auth::isAdmin()) {   // anggota mengajukan pengembalian
    try {
        if (isset($_POST['perpanjang'])) {
            Peminjaman::perpanjang((int)$_POST['perpanjang'], $u['id']); flash('Berhasil diperpanjang ' . PERPANJANG_HARI . ' hari.');
        } else {
            Peminjaman::ajukan((int)$_POST['ajukan'], $u['id']); flash('Pengembalian diajukan. Serahkan bukunya ke petugas.');
        }
    } catch (Exception $ex) { flash($ex->getMessage(), 'err'); }
    header('Location: riwayat.php'); exit;
}
$st = $_GET['status'] ?? ''; $w = []; $a = [];
if (!Auth::isAdmin()) { $w[] = 'p.user_id=?'; $a[] = $u['id']; }
if (in_array($st, ['dipinjam', 'diajukan', 'dikembalikan', 'hilang'])) { $w[] = 'd.status=?'; $a[] = $st; }
$rows = DB::all("SELECT d.id did,d.buku_id,p.id,p.diperpanjang,u.nama,b.judul,p.tgl_pinjam,p.jatuh_tempo,d.tgl_kembali,d.status,
    (SELECT COALESCE(SUM(jumlah),0) FROM denda WHERE detail_id=d.id) denda
    FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id JOIN users u ON u.id=p.user_id JOIN buku b ON b.id=d.buku_id"
    . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY d.id DESC', $a);
    $judul = 'Riwayat'; include __DIR__ . '/inc/header.php'; ?>
    <h1>Riwayat Peminjaman & Pengembalian</h1><p class="sub"><?= Auth::isAdmin() ? 'Seluruh transaksi anggota.' : 'Pantau buku yang kamu pinjam dan dendamu di sini.' ?></p>
    <div class="tabs"><?php foreach (['' => 'Semua', 'dipinjam' => 'Dipinjam', 'diajukan' => 'Menunggu petugas', 'dikembalikan' => 'Dikembalikan', 'hilang' => 'Hilang'] as $k => $l): ?>
        <a class="<?= $st === $k ? 'on' : '' ?>" href="?status=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></div>
        <div class="scroll"><table class="tbl"><tr><th>#</th><?php if (Auth::isAdmin()): ?><th>Anggota</th><?php endif; ?><th>Buku</th><th>Pinjam</th><th>Jatuh tempo</th><th>Kembali</th><th>Status</th><th>Denda</th><th></th></tr>
            <?php foreach ($rows as $r): ?><tr><td><a href="<?= BASE ?>/bukti.php?id=<?= $r['id'] ?>"><?= $r['id'] ?></a></td>
                <?php if (Auth::isAdmin()): ?><td><?= e($r['nama']) ?></td><?php endif; ?>
                    <td><?= e($r['judul']) ?></td><td><?= tgl($r['tgl_pinjam']) ?></td><td><?= tgl($r['jatuh_tempo']) ?></td><td><?= tgl($r['tgl_kembali']) ?></td><td><?= badge($r) ?><?= $r['diperpanjang'] ? ' <small title="Sudah diperpanjang">🔁</small>' : '' ?></td>
                    <td><?= $r['denda'] ? rp($r['denda']) : '-' ?></td><td>
                        <?php if (!Auth::isAdmin() && $r['status'] === 'dipinjam'): ?><form method="post" style="display:flex;gap:6px"><?= csrf() ?>
                            <button class="btn sm sec" name="ajukan" value="<?= $r['did'] ?>">Kembalikan</button>
                            <?php if (!$r['diperpanjang'] && Peminjaman::hariTerlambat($r['jatuh_tempo']) == 0): ?>
                            <button class="btn sm" name="perpanjang" value="<?= $r['did'] ?>" data-konfirmasi="Perpanjang <?= PERPANJANG_HARI ?> hari? Cuma bisa 1x." data-judul="Perpanjang peminjaman" data-ya="Ya, perpanjang">Perpanjang</button><?php endif; ?></form><?php endif; ?>
                            <?php if (!Auth::isAdmin() && $r['status'] === 'dikembalikan'): ?><a class="btn sm sec" href="<?= BASE ?>/ulasan.php?id=<?= $r['buku_id'] ?>">★ Ulasan</a><?php endif; ?>
                            <?php if (Auth::isAdmin() && in_array($r['status'], ['dipinjam', 'diajukan'])): ?><a class="btn sm sec" href="<?= BASE ?>/admin/pengembalian.php">Proses</a><?php endif; ?></td></tr><?php endforeach; ?>
                                <?php if (!$rows): ?><tr><td colspan="9">Belum ada data.</td></tr><?php endif; ?></table></div>
                                <?php include __DIR__ . '/inc/footer.php';