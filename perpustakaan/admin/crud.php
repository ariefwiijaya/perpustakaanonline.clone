<?php
/* CRUD generik untuk: buku, kategori, anggota, denda. Definisi tiap data ada di array $E.
   Format field: [nama_kolom, label, tipe, opsi (array atau SQL id,nama), optional?] */
require __DIR__ . '/../config.php'; Auth::guard('admin');
$E = [
    'buku' => ['Buku', 'buku', '', ['judul' => 'Judul', 'penulis' => 'Penulis', 'kategori' => 'Kategori', 'tahun' => 'Tahun', 'stok_total' => 'Stok', 'stok_tersedia' => 'Tersedia'],
    "SELECT b.*,k.nama kategori FROM buku b JOIN kategori k ON k.id=b.kategori_id ORDER BY b.judul",
    [['judul', 'Judul', 'text'], ['penulis', 'Penulis', 'text'], ['penerbit', 'Penerbit', 'text'], ['tahun', 'Tahun terbit', 'number'],
    ['kategori_id', 'Kategori', 'select', 'SELECT id,nama FROM kategori ORDER BY nama'], ['stok_total', 'Jumlah stok', 'number']]],
 'kategori' => ['Kategori', 'kategori', '', ['nama' => 'Nama', 'deskripsi' => 'Deskripsi'], 'SELECT * FROM kategori ORDER BY nama',
    [['nama', 'Nama kategori', 'text'], ['deskripsi', 'Deskripsi', 'text', null, 1]]],
    'anggota' => ['Anggota', 'users', "AND role='anggota'", ['nama' => 'Nama', 'username' => 'Username', 'kelas' => 'Kelas', 'no_hp' => 'No. HP'],
   "SELECT * FROM users WHERE role='anggota' ORDER BY nama",
    [['nama', 'Nama lengkap', 'text'], ['username', 'Username', 'text'], ['password', 'Password (kosongkan jika tidak diubah)', 'password'],
    ['kelas', 'Kelas', 'text', null, 1], ['no_hp', 'No. HP', 'text', null, 1], ['email', 'Email (untuk reset password)', 'email', null, 1]]],
 'denda' => ['Denda', 'denda_aturan', '', ['jenis' => 'Jenis denda', 'nominal' => 'Nominal', 'keterangan' => 'Keterangan'], 'SELECT * FROM denda_aturan ORDER BY id',
    [['jenis', 'Jenis denda', 'select', ['terlambat' => 'Terlambat (per hari)', 'rusak' => 'Buku rusak', 'hilang' => 'Buku hilang']],
    ['nominal', 'Nominal (Rp)', 'number'], ['keterangan', 'Keterangan', 'text', null, 1]]],
];
$e = $_GET['e'] ?? 'buku'; if (!isset($E[$e])) $e = 'buku';
[$nama, $tabel, $w, $cols, $sqlList, $fields] = $E[$e];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['hapus'])) {
            DB::q("DELETE FROM $tabel WHERE id=? $w", [(int)$_POST['hapus']]); flash("Data $nama dihapus.");
        } else {
            $id = (int)($_POST['id'] ?? 0); $n = []; $v = [];
            foreach ($fields as $f) {
                $val = trim($_POST[$f[0]] ?? '');
                if ($f[2] === 'password') { if ($val === '') { if ($id) continue; throw new Exception('Password wajib diisi.'); } $val = password_hash($val, PASSWORD_DEFAULT); }
                elseif ($val === '' && empty($f[4])) throw new Exception("Kolom {$f[1]} wajib diisi.");
                $n[] = $f[0]; $v[] = $val === '' ? null : $val;
            }
            if ($e === 'buku' && !empty($_FILES['cover']['name'])) {          // sampul buku (boleh dikosongkan)
                $f = $_FILES['cover'];
                if ($f['error'] !== UPLOAD_ERR_OK) throw new Exception('Gagal mengunggah gambar sampul.');
                if ($f['size'] > 2 * 1024 * 1024) throw new Exception('Ukuran gambar maksimal 2 MB.');
                $tipe = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'])] ?? null;   // cek isi file, bukan cuma nama
                if (!$tipe) throw new Exception('Sampul harus berupa gambar JPG, PNG, atau WEBP.');
                $fileSampul = (trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($_POST['judul'] ?? '')), '-') ?: 'buku') . '-' . time() . '.' . $tipe;   // nama file aman + unik
                if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/../assets/' . $fileSampul)) throw new Exception('Gagal menyimpan gambar. Cek folder assets.');
                $n[] = 'cover'; $v[] = $fileSampul;
            }
            if (!$id && $e === 'anggota') { $n[] = 'role'; $v[] = 'anggota'; }
            if ($e === 'buku') {                       // sinkronkan stok tersedia dengan stok total
                $baru = (int)$_POST['stok_total'];
                if ($id) DB::q('UPDATE buku SET stok_tersedia=GREATEST(0,stok_tersedia+?) WHERE id=?', [$baru - (int)DB::val('SELECT stok_total FROM buku WHERE id=?', [$id]), $id]);
                else { $n[] = 'stok_tersedia'; $v[] = $baru; }
            }
            if ($id) { $v[] = $id; DB::q("UPDATE $tabel SET " . implode('=?,', $n) . "=? WHERE id=? $w", $v); }
            else DB::q("INSERT INTO $tabel (" . implode(',', $n) . ') VALUES (' . implode(',', array_fill(0, count($n), '?')) . ')', $v);
            flash("Data $nama disimpan.");
        }
    } catch (PDOException $ex) {
        flash($ex->getCode() == 23000 ? 'Gagal: data kembar atau masih dipakai transaksi lain.' : 'Kesalahan database.', 'err');
    } catch (Exception $ex) { flash($ex->getMessage(), 'err'); }
    header("Location: crud.php?e=$e"); exit;
}
$edit = isset($_GET['id']) ? (DB::one("SELECT * FROM $tabel WHERE id=? $w", [(int)$_GET['id']]) ?: []) : null;
$q = trim($_GET['q'] ?? '');                              // kata pencarian
$rows = cari(DB::all($sqlList), $q, array_keys($cols));
[$rows, $totHal, $hal] = halaman($rows);                   // 10 data per halaman
$judul = "Kelola $nama"; include __DIR__ . '/../inc/header.php'; ?>
<h1>Kelola Data</h1><p class="sub">Tambah, ubah, dan hapus data perpustakaan.</p>
<div class="tabs"><?php foreach ($E as $k => $d): ?><a class="<?= $k === $e ? 'on' : '' ?>" href="?e=<?= $k ?>"><?= $d[0] ?></a><?php endforeach; ?></div>
    <?php if ($edit !== null): ?>
        <div class="card" style="margin-bottom:16px"><h2 style="margin-top:0"><?= $edit ? 'Ubah' : 'Tambah' ?> <?= $nama ?></h2>
        <form method="post" enctype="multipart/form-data"><?= csrf() ?><input type="hidden" name="id" value="<?= $edit['id'] ?? 0 ?>"><div class="grid2">
            <?php foreach ($fields as $f): $val = $f[2] === 'password' ? '' : ($edit[$f[0]] ?? ''); ?>
            <div><label class="f"><?= $f[1] ?></label>
            <?php if ($f[2] === 'select'): ?><select name="<?= $f[0] ?>" required>
    <?php $opt = is_array($f[3]) ? $f[3] : array_column(DB::all($f[3]), 'nama', 'id'); foreach ($opt as $k => $l): ?>
        <option value="<?= e($k) ?>" <?= (string)$val === (string)$k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <?php else: ?><input type="<?= $f[2] ?>" name="<?= $f[0] ?>" value="<?= e($val) ?>" <?= empty($f[4]) && !($f[2] === 'password' && $edit) ? 'required' : '' ?> <?= $f[2] === 'number' ? 'min="0"' : '' ?>><?php endif; ?></div>
            <?php endforeach; ?>
            <?php if ($e === 'buku'): ?><div><label class="f">Sampul buku (JPG/PNG/WEBP, maks. 2 MB, boleh kosong)</label><input type="file" name="cover" accept="image/jpeg,image/png,image/webp">
            <?php if (!empty($edit['cover'])): ?><small>Sampul sekarang: <?= e($edit['cover']) ?></small><?php endif; ?></div><?php endif; ?></div><p><button class="btn">Simpan</button> <a class="btn sec" href="?e=<?= $e ?>">Batal</a></p></form></div>
            <?php else: ?><p><a class="btn" href="?e=<?= $e ?>&id=0">+ Tambah <?= $nama ?></a></p><?php endif; ?><form class="filter" method="get"><input type="hidden" name="e" value="<?= e($e) ?>"><input name="q" value="<?= e($q) ?>" placeholder="🔍 Cari di data <?= e(strtolower($nama)) ?>..."><button class="btn">Cari</button></form>
<div class="scroll"><table class="tbl"><tr><?php foreach ($cols as $l): ?><th><?= $l ?></th><?php endforeach; ?><th></th></tr>
                <?php foreach ($rows as $r): ?><tr><?php foreach ($cols as $k => $l): ?><td><?= $k === 'nominal' ? rp($r[$k]) : e($r[$k]) ?></td><?php endforeach; ?>
                    <td style="white-space:nowrap"><a class="btn sm sec" href="?e=<?= $e ?>&id=<?= $r['id'] ?>">Ubah</a>
                    <form method="post" style="display:inline" onsubmit="return confirm('Hapus data ini?')"><?= csrf() ?><button class="btn sm red" name="hapus" value="<?= $r['id'] ?>">Hapus</button></form></td></tr><?php endforeach; ?>
                    <?php if (!$rows): ?><tr><td colspan="9">Belum ada data.</td></tr><?php endif; ?></table></div><?= pager($totHal, $hal) ?>
                    <?php include __DIR__ . '/../inc/footer.php';