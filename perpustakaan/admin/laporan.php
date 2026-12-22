<?php
require __DIR__ . '/../config.php'; Auth::guard('admin');
$dari = $_GET['dari'] ?? date('Y-m-01'); $sampai = $_GET['sampai'] ?? date('Y-m-d');
$rows = DB::all("SELECT p.id,u.nama,b.judul,p.tgl_pinjam,p.jatuh_tempo,d.tgl_kembali,d.status,
    (SELECT COALESCE(SUM(jumlah),0) FROM denda WHERE detail_id=d.id) denda
    FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id JOIN users u ON u.id=p.user_id JOIN buku b ON b.id=d.buku_id
    WHERE p.tgl_pinjam BETWEEN ? AND ? ORDER BY p.tgl_pinjam DESC,d.id DESC", [$dari, $sampai]);
    if (isset($_GET['csv'])) {                                  // ekspor CSV (bisa dibuka di Excel)
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename=laporan_perpustakaan.csv');
    $o = fopen('php://output', 'w'); fputcsv($o, ['ID', 'Anggota', 'Buku', 'Tgl Pinjam', 'Jatuh Tempo', 'Tgl Kembali', 'Status', 'Denda']);
    foreach ($rows as $r) fputcsv($o, $r); exit;
}
$total = count($rows); $kembali = count(array_filter($rows, fn($r) => $r['status'] === 'dikembalikan'));
$aktif = count(array_filter($rows, fn($r) => in_array($r['status'], ['dipinjam', 'diajukan']))); $sumDenda = array_sum(array_column($rows, 'denda'));
$judul = 'Laporan'; include __DIR__ . '/../inc/header.php'; ?>
<h1>Laporan Peminjaman</h1><p class="sub">Periode <?= tgl($dari) ?> s/d <?= tgl($sampai) ?></p>
<form class="filter" method="get"><input type="date" name="dari" value="<?= e($dari) ?>"><input type="date" name="sampai" value="<?= e($sampai) ?>">
<button class="btn">Tampilkan</button><a class="btn sec" href="?dari=<?= e($dari) ?>&sampai=<?= e($sampai) ?>&csv=1">Unduh CSV</a><button type="button" class="btn sec" onclick="print()">Cetak</button></form>
<div class="stats"><?php foreach ([['Total buku dipinjam', $total], ['Sudah kembali', $kembali], ['Masih dipinjam', $aktif], ['Total denda', rp($sumDenda)]] as [$l, $v]): ?>
    <div class="card stat"><b><?= e($v) ?></b><span><?= $l ?></span></div><?php endforeach; ?></div>
    <div class="scroll"><table class="tbl"><tr><th>#</th><th>Anggota</th><th>Buku</th><th>Pinjam</th><th>Jatuh tempo</th><th>Kembali</th><th>Status</th><th>Denda</th></tr>
    <?php foreach ($rows as $r): ?><tr><td><?= $r['id'] ?></td><td><?= e($r['nama']) ?></td><td><?= e($r['judul']) ?></td><td><?= tgl($r['tgl_pinjam']) ?></td>
        <td><?= tgl($r['jatuh_tempo']) ?></td><td><?= tgl($r['tgl_kembali']) ?></td><td><?= badge($r) ?></td><td><?= $r['denda'] ? rp($r['denda']) : '-' ?></td></tr><?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8">Tidak ada data pada periode ini.</td></tr><?php endif; ?></table></div>
        <?php include __DIR__ . '/../inc/footer.php';
