<?php
require __DIR__ . '/config.php'; Auth::guard();
$u = Auth::user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['simpan_email'])) {               // simpan / ubah email untuk reset password
        $em = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || mb_strlen($em) > 100) flash('Email tidak valid.', 'err');
        elseif (DB::val('SELECT COUNT(*) FROM users WHERE email=? AND id<>?', [$em, $u['id']])) flash('Email sudah dipakai akun lain.', 'err');
        else { DB::q('UPDATE users SET email=? WHERE id=?', [$em, $u['id']]); flash('Email berhasil disimpan.'); }
        header('Location: profil.php'); exit;
    }
    $me = DB::one('SELECT password FROM users WHERE id=?', [$u['id']]);
    $baru = $_POST['baru'] ?? '';
    if (!password_verify($_POST['lama'] ?? '', $me['password'])) flash('Password lama salah.', 'err');
    elseif (strlen($baru) < 6) flash('Password baru minimal 6 karakter.', 'err');
    elseif ($baru !== ($_POST['ulang'] ?? '')) flash('Konfirmasi password tidak sama.', 'err');
    else { DB::q('UPDATE users SET password=? WHERE id=?', [password_hash($baru, PASSWORD_DEFAULT), $u['id']]); flash('Password berhasil diganti.'); }
    header('Location: profil.php'); exit;
}
$d = DB::one('SELECT nama,username,email,kelas,no_hp FROM users WHERE id=?', [$u['id']]);
$judul = 'Profil'; include __DIR__ . '/inc/header.php'; ?>
<h1>Profil Saya</h1><p class="sub">Data akunmu dan pengaturan keamanan.</p>
<div class="grid2"><div class="card"><h2 style="margin-top:0">Data akun</h2>
<p><small>Nama</small><br><b><?= e($d['nama']) ?></b></p><p><small>Username</small><br><b><?= e($d['username']) ?></b></p>
<p><small>Kelas</small><br><b><?= e($d['kelas'] ?: '-') ?></b></p><p><small>No. HP</small><br><b><?= e($d['no_hp'] ?: '-') ?></b></p>
<form method="post"><?= csrf() ?><label class="f">Email (untuk reset password)</label><input type="email" name="email" value="<?= e($d['email']) ?>" required maxlength="100" placeholder="nama@gmail.com">
<p><button class="btn" name="simpan_email" value="1">Simpan email</button></p></form></div>
<div class="card"><h2 style="margin-top:0">Ganti password</h2><form method="post"><?= csrf() ?>
<label class="f">Password lama</label><input type="password" name="lama" required>
<label class="f">Password baru (min. 6 karakter)</label><input type="password" name="baru" required minlength="6">
<label class="f">Ulangi password baru</label><input type="password" name="ulang" required>
<p><button class="btn">Simpan</button></p></form></div></div>
<?php include __DIR__ . '/inc/footer.php';