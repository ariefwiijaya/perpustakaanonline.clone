<?php
require __DIR__ . '/../config.php'; Auth::guard('admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['lunas'])) { Denda::lunas((int)$_POST['lunas']); flash('Denda dikonfirmasi lunas.'); }
        elseif (isset($_POST['tolak'])) { Denda::tolak((int)$_POST['tolak']); flash('Pembayaran ditolak, denda kembali berstatus belum lunas.', 'warn'); }
        else {
            $tot = Peminjaman::kembalikan((int)$_POST['detail'], $_POST['kondisi'] ?? 'baik');
            flash($tot ? 'Pengembalian dicatat. Denda: ' . rp($tot) : 'Pengembalian dicatat, tanpa denda.');
        }
    } catch (PDOException $ex) { flash('Kesalahan database.', 'err');
    } catch (Exception $ex) { flash($ex->getMessage(), 'err'); }
    header('Location: pengembalian.php'); exit;
}
$rows = DB::all("SELECT d.id did,p.id,u.nama,b.judul,p.tgl_pinjam,p.jatuh_tempo,d.status FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id
    JOIN users u ON u.id=p.user_id JOIN buku b ON b.id=d.buku_id WHERE d.status IN ('dipinjam','diajukan') ORDER BY d.status='diajukan' DESC, p.jatuh_tempo");
    $denda = DB::all("SELECT dn.*,u.nama FROM denda dn JOIN users u ON u.id=dn.user_id WHERE dn.status IN ('belum','menunggu') ORDER BY dn.status='menunggu' DESC, dn.id DESC");
    $rate = (int)DB::val("SELECT nominal FROM denda_aturan WHERE jenis='terlambat'");
    $judul = 'Pengembalian'; include __DIR__ . '/../inc/header.php'; ?>
    <h1>Pengembalian Buku</h1><p class="sub">Periksa buku yang diserahkan, pilih kondisinya, lalu catat. Denda telat (<?= rp($rate) ?>/hari) dan rusak/hilang dihitung otomatis sesuai menu Denda.</p>
    <div class="scroll"><table class="tbl"><tr><th>Anggota</th><th>Buku</th><th>Jatuh tempo</th><th>Status</th><th>Telat</th><th>Kondisi & catat</th></tr>
    <?php foreach ($rows as $r): $t = Peminjaman::hariTerlambat($r['jatuh_tempo']); ?><tr><td><?= e($r['nama']) ?></td><td><?= e($r['judul']) ?></td>
    <td><?= tgl($r['jatuh_tempo']) ?></td><td><?= badge($r) ?></td><td><?= $t ? "$t hari (" . rp($t * $rate) . ')' : '-' ?></td>
    <td><form method="post" style="display:flex;gap:6px"><?= csrf() ?><input type="hidden" name="detail" value="<?= $r['did'] ?>">
    <select name="kondisi" style="width:auto"><option value="baik">Baik</option><option value="rusak">Rusak</option><option value="hilang">Hilang</option></select>
    <button class="btn sm">Catat kembali</button></form></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6">Tidak ada buku yang sedang dipinjam. 🎉</td></tr><?php endif; ?></table></div>
        <h2>Denda belum lunas</h2>
        <p class="sub">Pembayaran yang diajukan anggota (status <b>Menunggu</b>) perlu dicek dulu: konfirmasi kalau uangnya sudah masuk, tolak kalau belum.</p>
        <div class="scroll"><table class="tbl"><tr><th>Anggota</th><th>Jenis</th><th>Keterangan</th><th>Jumlah</th><th>Pembayaran</th><th></th></tr>
        <?php foreach ($denda as $d): ?><tr><td><?= e($d['nama']) ?></td><td><?= e($d['jenis']) ?></td><td><?= e($d['keterangan']) ?></td><td><?= rp($d['jumlah']) ?></td>
            <td><?php if ($d['status'] === 'menunggu'): ?><span class="badge amber">Menunggu verifikasi</span><br><small><?= e(BAYAR_METODE[$d['metode']] ?? $d['metode']) ?><?= $d['ref_bayar'] ? ' · ref: ' . e($d['ref_bayar']) : '' ?><?= $d['tgl_bayar'] ? ' · ' . tgl($d['tgl_bayar']) : '' ?></small>
                <?php else: ?><span class="badge red">Belum bayar</span><?php endif; ?></td>
            <td style="white-space:nowrap"><form method="post" style="display:inline"><?= csrf() ?><button class="btn sm sec" name="lunas" value="<?= $d['id'] ?>"><?= $d['status'] === 'menunggu' ? 'Konfirmasi lunas' : 'Tandai lunas' ?></button></form>
                <?php if ($d['status'] === 'menunggu'): ?><form method="post" style="display:inline" data-konfirmasi="Tolak pembayaran ini? Denda kembali berstatus belum lunas." data-judul="Tolak pembayaran" data-ya="Ya, tolak" data-bahaya="1"><?= csrf() ?><button class="btn sm red" name="tolak" value="<?= $d['id'] ?>">Tolak</button></form><?php endif; ?></td></tr><?php endforeach; ?>
            <?php if (!$denda): ?><tr><td colspan="6">Tidak ada denda tertunggak.</td></tr><?php endif; ?></table></div>
            <?php include __DIR__ . '/../inc/footer.php';