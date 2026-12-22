<?php
/* Halaman Masuk + Daftar dalam satu file.
login.php          -> form masuk
   login.php?daftar=1 -> form registrasi anggota baru (role selalu 'anggota') */
require __DIR__ . '/config.php';
if (Auth::user()) { header('Location: index.php'); exit; }
$lupa = isset($_GET['lupa']);              // mode lupa password
$daftar = isset($_GET['daftar']);          // mode tampilan: false = masuk, true = daftar
$err = ''; $ok = isset($_GET['reset']) ? 'Password berhasil diganti. Silakan masuk dengan password barunya.' : ''; $old = ['nama' => '', 'username' => '', 'kelas' => '', 'no_hp' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($lupa) {
        /* ===== LUPA PASSWORD: cocokkan username + No. HP yang didaftarkan, lalu simpan password baru (khusus anggota) ===== */
        try {
            $user = strtolower(trim($_POST['username'] ?? '')); $hp = trim($_POST['no_hp'] ?? '');
            $baru = $_POST['password'] ?? ''; $baru2 = $_POST['password2'] ?? '';
            if ($sisa = Auth::sisaKunci($user)) throw new Exception("Terlalu banyak percobaan. Coba lagi $sisa menit lagi.");
            if (strlen($baru) < 6) throw new Exception('Password baru minimal 6 karakter.');
            if ($baru !== $baru2) throw new Exception('Konfirmasi password tidak sama.');
            $u = DB::one("SELECT id,no_hp FROM users WHERE username=? AND role='anggota'", [$user]);
            $angka = fn($x) => preg_replace('/\D/', '', (string)$x);          // bandingkan angkanya saja (spasi / tanda - diabaikan)
            if (!$u || $angka($hp) === '' || $angka($u['no_hp']) !== $angka($hp)) {          // satu pesan untuk semua kemungkinan salah
                Auth::catatGagal($user);                              // dihitung seperti salah login (dibatasi)
                throw new Exception('Username atau No. HP tidak cocok. Kalau No. HP belum terdaftar, minta petugas mereset passwordmu.');
            }
            DB::q('UPDATE users SET password=? WHERE id=?', [password_hash($baru, PASSWORD_DEFAULT), $u['id']]);
            Auth::bersihkanGagal($user);
            header('Location: login.php?reset=1'); exit;
        } catch (Exception $ex) { $err = $ex->getMessage(); }
    } elseif (!$daftar) {
        /* ===== PROSES LOGIN (ditambah batas percobaan gagal) ===== */
        $user = trim($_POST['username'] ?? ''); $pw = $_POST['password'] ?? '';
        if ($user === '') $err = 'Username wajib diisi.';                      // validasi isian kosong
        elseif ($pw === '') $err = 'Password wajib diisi.';
        elseif ($sisa = Auth::sisaKunci($user)) $err = "Terlalu banyak percobaan gagal. Coba lagi $sisa menit lagi.";
        elseif (Auth::login($user, $pw)) {
            Auth::bersihkanGagal($user);
            flash('Selamat datang kembali, ' . explode(' ', trim(Auth::user()['nama']))[0] . '! 👋');      // pesan sukses login (toast di beranda)
            header('Location: index.php'); exit;
        } else {
            Auth::catatGagal($user);
            $sisa = Auth::sisaKunci($user);          // kalau ini percobaan ke-MAKS_GAGAL, langsung terkunci
            $err = $sisa ? "Terlalu banyak percobaan gagal. Akun dikunci $sisa menit."
                        : 'Username atau password salah. Sisa percobaan: ' . max(0, MAKS_GAGAL - Auth::jumlahGagal($user)) . '.';
        }
    } else {
        /* ===== PROSES REGISTRASI ===== */
        try {
            foreach ($old as $k => $_) $old[$k] = trim($_POST[$k] ?? '');
            $old['username'] = strtolower($old['username']);
            $pass = $_POST['password'] ?? ''; $pass2 = $_POST['password2'] ?? '';

            if ($old['nama'] === '' || mb_strlen($old['nama']) > 100) throw new Exception('Nama lengkap wajib diisi (maks. 100 karakter).');
            if (!preg_match('/^[a-z0-9_.]{4,30}$/', $old['username'])) throw new Exception('Username 4-30 karakter: huruf kecil, angka, titik, atau underscore.');
            if (strlen($pass) < 6) throw new Exception('Password minimal 6 karakter.');
            if ($pass !== $pass2) throw new Exception('Konfirmasi password tidak sama.');
            if (mb_strlen($old['kelas']) > 30) throw new Exception('Kelas maksimal 30 karakter.');
            if ($old['no_hp'] !== '' && !preg_match('/^[0-9+]{8,15}$/', $old['no_hp'])) throw new Exception('No. HP tidak valid.');
            if (DB::val('SELECT COUNT(*) FROM users WHERE username=?', [$old['username']])) throw new Exception('Username sudah dipakai, coba yang lain.');

            // role dipaksa 'anggota' supaya tidak ada yang bisa mendaftar sebagai admin
            DB::q('INSERT INTO users (nama,username,password,kelas,no_hp,role) VALUES (?,?,?,?,?,?)',
                [$old['nama'], $old['username'], password_hash($pass, PASSWORD_DEFAULT), $old['kelas'] ?: null, $old['no_hp'] ?: null, 'anggota']);

            Auth::login($old['username'], $pass);          // langsung masuk setelah daftar
            flash('Registrasi berhasil, selamat datang di wjaya Perpustakaan!');
            header('Location: index.php'); exit;
        } catch (PDOException $ex) {
            $err = $ex->getCode() == 23000 ? 'Username sudah dipakai, coba yang lain.' : 'Kesalahan database.';
        } catch (Exception $ex) { $err = $ex->getMessage(); }
    }
}
// Punggung buku untuk hiasan rak: [lebar, tinggi, warna]
$rak = [[26,150,'#47a96c'],[20,185,'#e9e2d0'],[32,165,'#d9a441'],[22,200,'#7a9a7e'],[28,140,'#e9e2d0'],[24,178,'#c8553d'],
        [34,195,'#2f5a47'],[20,155,'#d9a441'],[26,190,'#e9e2d0'],[30,145,'#7a9a7e'],[22,172,'#c8553d'],[28,205,'#e9e2d0']];
?><!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $lupa ? 'Lupa password' : ($daftar ? 'Daftar' : 'Masuk') ?> · wjaya Perpustakaan</title>
<script>if (localStorage.getItem('tema') === 'gelap') document.documentElement.dataset.tema = 'gelap'</script>
<style>
/* Gaya halaman ini ditulis di sini supaya halaman lain tidak ikut berubah */
@import url('https://fonts.googleapis.com/css2?family=Lora:wght@500;600;700&display=swap');
:root{--hijau:#1f3a2e;--krem:#f3efe6;--tinta:#22251f;--abu:#6f6f63;--garis:#d6d0bf;--aksen:#c8553d}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:grid;grid-template-columns:5fr 6fr;background:var(--krem);color:var(--tinta);font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif}
h1,h2,.nama{font-family:Lora,Georgia,'Times New Roman',serif}

/* Kiri: gelap */
.kiri{background:var(--hijau);color:#e9e2d0;padding:44px 48px 0;display:flex;flex-direction:column;justify-content:space-between;overflow:hidden}
.nama{font-size:1.25rem;font-weight:700;letter-spacing:.2px}
.kiri h2{font-size:2.1rem;line-height:1.25;font-weight:600;margin:0 0 12px;max-width:380px}
.kiri p{margin:0;color:#b9c2b4;max-width:360px;line-height:1.6;font-size:.95rem}
.rak{display:flex;align-items:flex-end;gap:3px;margin-top:40px;border-bottom:10px solid #14281f;padding:0 4px}
.rak i{display:block;border-radius:3px 3px 0 0;box-shadow:inset -4px 0 0 rgba(0,0,0,.12),inset 0 12px 0 -8px rgba(0,0,0,.18)}

/* Kanan: terang */
.kanan{display:flex;align-items:center;justify-content:center;padding:40px 24px}
.box{width:100%;max-width:360px}
.box h1{font-size:2rem;font-weight:700;margin:0 0 6px}
.sub{color:var(--abu);margin:0 0 22px;font-size:.95rem}
label{display:block;font-size:.82rem;font-weight:600;margin:14px 0 5px}
input{width:100%;padding:10px 12px;border:1px solid var(--garis);border-radius:6px;font:inherit;background:#fbf9f4;color:var(--tinta)}
input:focus{outline:0;border-color:var(--hijau);box-shadow:0 0 0 3px rgba(31,58,46,.15);background:#fff}
.pw{position:relative}.pw input{padding-right:64px}
.pw button{position:absolute;right:6px;top:50%;transform:translateY(-50%);border:0;background:none;cursor:pointer;font:inherit;font-size:.78rem;color:var(--abu);padding:6px}
.pw button:hover{color:var(--hijau)}
.go{width:100%;margin-top:22px;padding:11px;border:0;border-radius:6px;background:var(--hijau);color:#fff;font:inherit;font-weight:600;cursor:pointer}
.go:hover{background:#2a4d3d}
.alert{margin:0 0 6px;padding:10px 12px;border-left:3px solid var(--aksen);background:#f7e4dd;color:#7a2a18;font-size:.9rem}
.ganti{margin:20px 0 0;font-size:.9rem;color:var(--abu)}.ganti a{color:var(--hijau);font-weight:700}
.demo{margin:10px 0 0;font-size:.78rem;color:var(--abu)}

.alert.ok{border-left-color:#2f8f5b;background:#e3f4ea;color:#1c5a36}
/* Mode gelap (pilihan yang sama dengan tombol tema di halaman lain) */
.tema{position:fixed;top:14px;right:16px;z-index:5;width:38px;height:38px;border-radius:50%;border:1px solid var(--garis);background:#fff;cursor:pointer;font-size:1.05rem}
html[data-tema=gelap]{--krem:#131b16;--tinta:#e8e6dc;--abu:#a9aea0;--garis:#34413a}
html[data-tema=gelap] .tema{background:#26342c}
html[data-tema=gelap] input{background:#1b261f;color:var(--tinta)}
html[data-tema=gelap] input:focus{background:#222f27;border-color:#7fcaa0;box-shadow:0 0 0 3px rgba(127,202,160,.2)}
html[data-tema=gelap] .alert{background:#3b2a25;color:#ffb4a2}
html[data-tema=gelap] .alert.ok{background:#1f3a2e;color:#a8e0c0}
html[data-tema=gelap] .ganti a,html[data-tema=gelap] .pw button:hover{color:#8fd3ac}
html[data-tema=gelap] .go{background:#2f6a4c}html[data-tema=gelap] .go:hover{background:#3a7d5b}

@media(max-width:820px){
    body{grid-template-columns:1fr}
    .kiri{padding:22px 24px}.kiri h2,.kiri p,.rak{display:none}
    .kanan{align-items:flex-start;padding-top:28px}
}
</style></head><body>

<button type="button" id="tema" class="tema" title="Ganti tema terang / gelap">🌙</button>
<aside class="kiri">
    <div class="nama">wjaya Perpustakaan</div>
    <div>
    <h2>Temukan dunia pengetahuan dalam setiap halaman. Masuk dan mulai perjalanan literasimu bersama kami.</h2>
    <p>Maksimal <?= (int)MAKS_PINJAM ?> buku sekali pinjam, lama pinjam bisa kamu atur sendiri (1 sampai <?= (int)MAKS_LAMA ?> hari).</p>
</div>
<div class="rak"><?php foreach ($rak as [$w, $h, $c]): ?><i style="width:<?= $w ?>px;height:<?= $h ?>px;background:<?= $c ?>"></i><?php endforeach; ?></div>
</aside>

<main class="kanan"><div class="box">
    <h1><?= $lupa ? 'Lupa password' : ($daftar ? 'Daftar' : 'Masuk') ?></h1>
    <p class="sub"><?= $lupa ? 'Isi username dan No. HP yang kamu daftarkan, lalu buat password baru.' : ($daftar ? 'Buat akun anggota untuk mulai meminjam buku.' : 'Masukkan username dan password kamu.') ?></p>
    <?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>
    <?php if ($ok): ?><div class="alert ok"><?= e($ok) ?></div><?php endif; ?>
        
        <?php if ($lupa): ?>
            <form method="post" action="?lupa=1" autocomplete="off"><?= csrf() ?>
        <label>Username</label><input name="username" value="<?= e($_POST['username'] ?? '') ?>" required autofocus>
        <label>No. HP yang didaftarkan</label><input name="no_hp" inputmode="tel" required>
        <label>Password baru (min. 6 karakter)</label><div class="pw"><input type="password" name="password" required minlength="6"><button type="button">Lihat</button></div>
        <label>Ulangi password baru</label><div class="pw"><input type="password" name="password2" required minlength="6"><button type="button">Lihat</button></div>
        <button class="go">Ganti password</button>
        </form>
        <p class="ganti">Ingat passwordnya? <a href="login.php">Masuk</a></p>
        <p class="demo">Tidak punya No. HP terdaftar, atau akun petugas? Minta petugas mereset passwordmu lewat Kelola Data &rarr; Anggota.</p>
        <?php elseif (!$daftar): ?>
            <form method="post"><?= csrf() ?>
        <label>Username</label><input name="username" value="<?= e($_POST['username'] ?? '') ?>" required autofocus>
        <label>Password</label><div class="pw"><input type="password" name="password" required><button type="button">Lihat</button></div>
        <button class="go">Masuk</button>
        </form>
        <p class="ganti">Belum punya akun? <a href="?daftar=1">Daftar</a> &nbsp;·&nbsp; <a href="?lupa=1">Lupa password?</a></p>
    <p class="demo">Contoh akun: admin / admin123 (petugas) · budi / anggota123 (anggota)</p>
            <?php else: ?>
            <form method="post" action="?daftar=1" autocomplete="off"><?= csrf() ?>
            <label>Nama lengkap</label><input name="nama" value="<?= e($old['nama']) ?>" required maxlength="100" autofocus>
            <label>Username</label><input name="username" value="<?= e($old['username']) ?>" required minlength="4" maxlength="30" pattern="[a-zA-Z0-9_.]+">
        <label>Password (min. 6 karakter)</label><div class="pw"><input type="password" name="password" required minlength="6"><button type="button">Lihat</button></div>
        <label>Ulangi password</label><div class="pw"><input type="password" name="password2" required minlength="6"><button type="button">Lihat</button></div>
        <label>Kelas (boleh kosong)</label><input name="kelas" value="<?= e($old['kelas']) ?>" maxlength="30" placeholder="XI PPLG 1">
        <label>No. HP (isi supaya bisa reset password)</label><input name="no_hp" value="<?= e($old['no_hp']) ?>" inputmode="tel">
            <button class="go">Buat akun</button>
            </form>
            <p class="ganti">Sudah punya akun? <a href="login.php">Masuk</a></p>
    <?php endif; ?>
</div></main>

<script>
// Tombol ganti tema terang / gelap (disimpan di localStorage)
(function () {
    const t = document.getElementById('tema'), html = document.documentElement;
    t.textContent = html.dataset.tema === 'gelap' ? '☀️' : '🌙';
    t.addEventListener('click', () => {
        const gelap = html.dataset.tema !== 'gelap';
        if (gelap) html.dataset.tema = 'gelap'; else delete html.dataset.tema;
        t.textContent = gelap ? '☀️' : '🌙';
        localStorage.setItem('tema', gelap ? 'gelap' : 'terang');
    });
})();

// Tombol "Lihat": tampilkan / sembunyikan password
document.querySelectorAll('.pw button').forEach(b => b.addEventListener('click', () => {
    const i = b.previousElementSibling, p = i.type === 'password';
    i.type = p ? 'text' : 'password'; b.textContent = p ? 'Tutup' : 'Lihat';
}));
</script>
</body></html>