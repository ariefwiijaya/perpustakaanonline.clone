<?php
/* Denda anggota: lihat denda + bayar lewat aplikasi (tunai / transfer / QRIS).
   Alur: belum -> (anggota bayar) menunggu -> (petugas konfirmasi) lunas. Petugas bisa menolak: kembali ke belum. */
require __DIR__ . '/config.php'; Auth::guard();
if (Auth::isAdmin()) { header('Location: admin/pengembalian.php'); exit; }
$u = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {          // anggota mengajukan pembayaran
    try {
        $tot = Denda::ajukanBayar((array)($_POST['ids'] ?? []), (int)$u['id'], $_POST['metode'] ?? '', $_POST['ref'] ?? '');
        flash('Pembayaran ' . rp($tot) . ' diajukan. Tunggu konfirmasi petugas ya.');
    } catch (PDOException $ex) { flash('Kesalahan database.', 'err');
    } catch (Exception $ex) { flash($ex->getMessage(), 'err'); }
    header('Location: denda.php'); exit;
}

$rows = DB::all('SELECT dn.*,b.judul FROM denda dn JOIN peminjaman_detail d ON d.id=dn.detail_id JOIN buku b ON b.id=d.buku_id WHERE dn.user_id=? ORDER BY dn.id DESC', [$u['id']]);
$belum = 0; $menunggu = 0; $idBelum = [];
foreach ($rows as $r) {
    if ($r['status'] === 'belum') { $belum += $r['jumlah']; $idBelum[] = (int)$r['id']; }
    elseif ($r['status'] === 'menunggu') $menunggu += $r['jumlah'];
}
$aturan = DB::all('SELECT * FROM denda_aturan ORDER BY id');
$st = ['belum' => ['red', 'Belum lunas'], 'menunggu' => ['amber', 'Menunggu verifikasi'], 'lunas' => ['green', 'Lunas']];
$judul = 'Denda Saya'; include __DIR__ . '/inc/header.php'; ?>
<h1>Denda Saya 💰</h1><p class="sub">Denda dicatat petugas saat buku dikembalikan. Kamu bisa bayar lewat sini, lalu petugas akan memverifikasi.</p>
<div class="stats">
    <div class="card stat <?= $belum ? 'c4' : 'c2' ?>"><i><?= $belum ? '⚠️' : '✅' ?></i><b><?= rp($belum) ?></b><span><?= $belum ? 'Denda belum lunas' : 'Tidak ada denda tertunggak' ?></span></div>
    <?php if ($menunggu): ?><div class="card stat c3"><i>⏳</i><b><?= rp($menunggu) ?></b><span>Menunggu verifikasi petugas</span></div><?php endif; ?>
</div>
<?php if ($belum): ?><p><button type="button" class="btn" id="bayarSemua">Bayar semua denda (<?= rp($belum) ?>)</button></p><?php endif; ?>

<div class="scroll"><table class="tbl"><tr><th>Tanggal</th><th>Buku</th><th>Jenis</th><th>Keterangan</th><th>Jumlah</th><th>Status</th><th></th></tr>
<?php foreach ($rows as $r): [$kls, $lb] = $st[$r['status']]; ?><tr>
    <td><?= tgl($r['created_at']) ?></td><td><?= e($r['judul']) ?></td><td><?= e(ucfirst($r['jenis'])) ?></td><td><?= e($r['keterangan']) ?></td><td><?= rp($r['jumlah']) ?></td>
    <td><span class="badge <?= $kls ?>"><?= $lb ?></span>
    <?php if ($r['status'] !== 'belum' && $r['metode']): ?><br><small>via <?= e(BAYAR_METODE[$r['metode']] ?? $r['metode']) ?><?= $r['tgl_bayar'] ? ', ' . tgl($r['tgl_bayar']) : '' ?></small><?php endif; ?></td>
        <td><?php if ($r['status'] === 'belum'): ?><button type="button" class="btn sm" data-bayar="<?= (int)$r['id'] ?>" data-jumlah="<?= (int)$r['jumlah'] ?>">Bayar</button><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7">Belum ada denda. Pertahankan ya! 🎉</td></tr><?php endif; ?></table></div>

<h2>Ketentuan denda</h2><div class="stats"><?php foreach ($aturan as $a): ?><div class="card"><b><?= rp($a['nominal']) ?></b><br><small><?= e(ucfirst($a['jenis'])) ?> — <?= e($a['keterangan']) ?></small></div><?php endforeach; ?></div>

<!-- Dialog pembayaran -->
<dialog id="dlgBayar">
    <form method="post"><?= csrf() ?>
    <h2 style="margin:0 0 4px">Bayar denda</h2>
    <p class="sub" style="margin:0 0 4px">Total yang dibayar: <b id="bTotal"></b></p>
    <div id="bIds"></div>
    <label class="f">Cara pembayaran</label>
    <select name="metode" id="bMetode"><?php foreach (BAYAR_METODE as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
    <p class="sub" id="bInfo" style="margin:10px 0 0"></p>

    <div id="bTransfer" class="card" style="margin-top:10px" hidden>
        <small><?= e(REKENING['bank']) ?> a.n. <?= e(REKENING['nama']) ?></small><br>
        <b id="bNorek" style="font-size:1.5rem;letter-spacing:1px"><?= e(REKENING['nomor']) ?></b>
        <button type="button" class="btn sm sec" id="bSalin">Salin</button>
    </div>

    <div id="bQris" style="text-align:center;margin-top:10px" hidden>
        <?php if (is_file(__DIR__ . '/assets/' . QRIS_GAMBAR)): ?>
            <img src="<?= BASE ?>/assets/<?= e(QRIS_GAMBAR) ?>" alt="Kode QRIS perpustakaan" style="width:100%;max-width:240px;border-radius:8px">
        <?php else: ?>
            <p class="sub">Gambar QRIS belum tersedia. Minta QRIS ke petugas.</p>
        <?php endif; ?>
    </div>
    <label class="f" id="bRefLabel">Nomor referensi</label>
    <input name="ref" id="bRef" maxlength="60" placeholder="Contoh: 4 digit terakhir rekening / no. referensi">
    <p style="text-align:right;margin:16px 0 0"><button type="button" class="btn sec" onclick="dlgBayar.close()">Batal</button>
    <button class="btn">Kirim pembayaran</button></p>
</form>
</dialog>
<script>
const INFO = <?= json_encode(BAYAR_INFO, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, ID_BELUM = <?= json_encode($idBelum) ?>;
const dlgBayar = document.getElementById('dlgBayar'), bMetode = document.getElementById('bMetode'), bRef = document.getElementById('bRef');
function pilihMetode() {                       // petunjuk + wajib/tidaknya nomor referensi mengikuti cara bayar
const tunai = bMetode.value === 'tunai';
    document.getElementById('bInfo').textContent = INFO[bMetode.value] || '';
    document.getElementById('bTransfer').hidden = bMetode.value !== 'transfer';
    document.getElementById('bQris').hidden = bMetode.value !== 'qris';
    bRef.required = !tunai; bRef.disabled = tunai;
    document.getElementById('bRefLabel').textContent = tunai ? 'Nomor referensi (tidak perlu untuk tunai)' : 'Nomor referensi (wajib)';
    if (tunai) bRef.value = '';
}
function bukaBayar(ids, total) {
    document.getElementById('bIds').innerHTML = ids.map(i => `<input type="hidden" name="ids[]" value="${i}">`).join('');
    document.getElementById('bTotal').textContent = 'Rp ' + total.toLocaleString('id-ID');
    pilihMetode(); dlgBayar.showModal();
}
bMetode.addEventListener('change', pilihMetode);
document.getElementById('bSalin').addEventListener('click', e => {   // salin nomor rekening
    const tombol = e.target, nomor = document.getElementById('bNorek').textContent;
    navigator.clipboard.writeText(nomor).then(() => tombol.textContent = 'Tersalin').catch(() => tombol.textContent = 'Salin manual ya');
});
document.querySelectorAll('[data-bayar]').forEach(b => b.addEventListener('click', () => bukaBayar([b.dataset.bayar], +b.dataset.jumlah)));
const semua = document.getElementById('bayarSemua');
if (semua) semua.addEventListener('click', () => bukaBayar(ID_BELUM, <?= (int)$belum ?>));
</script>
<?php include __DIR__ . '/inc/footer.php';