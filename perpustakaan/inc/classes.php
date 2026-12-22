<?php
/* ===== Kelas-kelas utama (OOP) ===== */

/** Koneksi database (PDO) + helper query */
class DB {
    private static ?PDO $pdo = null;
    static function pdo(): PDO {
        if (!self::$pdo) {
            self::$pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        }
        return self::$pdo;
    }
    /** Jalankan query berparameter (tanda ? diisi dari array), aman dari SQL injection */
    static function q(string $sql, array $a = []): PDOStatement { $s = self::pdo()->prepare($sql); $s->execute($a); return $s; }
    static function all(string $sql, array $a = []): array { return self::q($sql, $a)->fetchAll(); }
    static function one(string $sql, array $a = []): ?array { return self::q($sql, $a)->fetch() ?: null; }
    static function val(string $sql, array $a = []) { return self::q($sql, $a)->fetchColumn(); }
}

/** Login, logout, dan pembatasan akses berdasarkan role */
class Auth {
    /** Cek username & password; kalau cocok, simpan data user di session */
    static function login(string $u, string $p): bool {
        $r = DB::one('SELECT * FROM users WHERE username=?', [$u]);
        if ($r && password_verify($p, $r['password'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int)$r['id'], 'nama' => $r['nama'], 'role' => $r['role']];
            return true;
        }
        return false;
    }
    static function user(): ?array { return $_SESSION['user'] ?? null; }
    static function isAdmin(): bool { return (self::user()['role'] ?? '') === 'admin'; }
    /** Halaman wajib login; kalau $role diisi ('admin'/'anggota'), role user harus sama */
    static function guard(?string $role = null): void {
        $u = self::user();
        if (!$u) { header('Location: ' . BASE . '/login.php'); exit; }
        if ($role && $u['role'] !== $role) { http_response_code(403); exit('Akses ditolak: halaman khusus ' . $role); }
    }
    static function logout(): void { $_SESSION = []; session_destroy(); }

    /** Batas percobaan login: salah MAKS_GAGAL kali dalam KUNCI_MENIT menit -> dikunci (per username + alamat IP).
        Mengembalikan sisa menit terkunci, atau 0 kalau belum terkunci. */
    static function sisaKunci(string $u): int {
        $r = DB::one('SELECT COUNT(*) n, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(MAX(waktu), INTERVAL ? MINUTE)) detik
                    FROM login_gagal WHERE username=? AND ip=? AND waktu > DATE_SUB(NOW(), INTERVAL ? MINUTE)',
                    [KUNCI_MENIT, mb_substr($u, 0, 50), $_SERVER['REMOTE_ADDR'] ?? '', KUNCI_MENIT]);
        return ($r['n'] >= MAKS_GAGAL && $r['detik'] > 0) ? (int)ceil($r['detik'] / 60) : 0;
    }
    /** Jumlah salah login (username + IP ini) dalam KUNCI_MENIT menit terakhir */
    static function jumlahGagal(string $u): int {
        return (int)DB::val('SELECT COUNT(*) FROM login_gagal WHERE username=? AND ip=? AND waktu > DATE_SUB(NOW(), INTERVAL ? MINUTE)',
                            [mb_substr($u, 0, 50), $_SERVER['REMOTE_ADDR'] ?? '', KUNCI_MENIT]);
    }
    static function catatGagal(string $u): void {
        DB::q('DELETE FROM login_gagal WHERE waktu < DATE_SUB(NOW(), INTERVAL 1 DAY)');       // bersihkan catatan lama
        DB::q('INSERT INTO login_gagal (username,ip) VALUES (?,?)', [mb_substr($u, 0, 50), $_SERVER['REMOTE_ADDR'] ?? '']);
    }
    static function bersihkanGagal(string $u): void {
        DB::q('DELETE FROM login_gagal WHERE username=? AND ip=?', [mb_substr($u, 0, 50), $_SERVER['REMOTE_ADDR'] ?? '']);
    }
}

/** Alur peminjaman & pengembalian */
class Peminjaman {
    /** Anggota/petugas meminjam 1 atau lebih buku. Mengembalikan id transaksi. */
        static function pinjam(int $uid, array $bukuIds, int $lama = LAMA_PINJAM): int {
        if ($lama < 1 || $lama > MAKS_LAMA) throw new Exception('Lama pinjam harus 1 sampai ' . MAKS_LAMA . ' hari.');
        $ids = array_values(array_unique(array_map('intval', $bukuIds)));
        if (!$ids) throw new Exception('Pilih minimal satu buku.');
        $aktif = (int)DB::val("SELECT COUNT(*) FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id
                            WHERE p.user_id=? AND d.status IN ('dipinjam','diajukan')", [$uid]);
        if ($aktif + count($ids) > MAKS_PINJAM)
            throw new Exception('Batas peminjaman ' . MAKS_PINJAM . " buku (saat ini dipinjam: $aktif).");

        $pdo = DB::pdo(); $pdo->beginTransaction();
        try {
            foreach ($ids as $b) {                       // cek stok & duplikat
                $buku = DB::one('SELECT judul,stok_tersedia FROM buku WHERE id=? FOR UPDATE', [$b]);
                if (!$buku || $buku['stok_tersedia'] < 1) throw new Exception('Stok habis: ' . ($buku['judul'] ?? 'buku tidak ada'));
                $dobel = DB::val("SELECT COUNT(*) FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id
                                    WHERE p.user_id=? AND d.buku_id=? AND d.status IN ('dipinjam','diajukan')", [$uid, $b]);
                if ($dobel) throw new Exception('Buku "' . $buku['judul'] . '" masih Anda pinjam.');
            }
            // sistem menentukan tanggal pinjam & tanggal kembali
            DB::q('INSERT INTO peminjaman (user_id,tgl_pinjam,jatuh_tempo) VALUES (?,CURDATE(),DATE_ADD(CURDATE(),INTERVAL ? DAY))', [$uid, $lama]);
            $pid = (int)$pdo->lastInsertId();
            foreach ($ids as $b) {
                DB::q('INSERT INTO peminjaman_detail (peminjaman_id,buku_id) VALUES (?,?)', [$pid, $b]);
                DB::q('UPDATE buku SET stok_tersedia=stok_tersedia-1 WHERE id=?', [$b]);
            }
            $pdo->commit();
            return $pid;
        } catch (Exception $e) { $pdo->rollBack(); throw $e; }
    }

    /** Jumlah hari lewat jatuh tempo (0 kalau belum lewat) */
    static function hariTerlambat(string $jatuhTempo): int {
        $d = (new DateTime(date('Y-m-d')))->diff(new DateTime($jatuhTempo));
        return $d->invert ? $d->days : 0;
    }

    /** Petugas mencatat pengembalian: cek tanggal, hitung denda (telat/rusak/hilang). Mengembalikan total denda. */
    static function kembalikan(int $detailId, string $kondisi): int {
        if (!in_array($kondisi, ['baik', 'rusak', 'hilang'])) throw new Exception('Kondisi tidak valid.');
        $d = DB::one("SELECT d.*,p.jatuh_tempo,p.user_id FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id
                        WHERE d.id=? AND d.status IN ('dipinjam','diajukan')", [$detailId]);
        if (!$d) throw new Exception('Data peminjaman tidak ditemukan / sudah dikembalikan.');
        $rate = array_column(DB::all('SELECT jenis,nominal FROM denda_aturan'), 'nominal', 'jenis');
        $telat = self::hariTerlambat($d['jatuh_tempo']);
        $rows = [];
        if ($telat > 0) $rows[] = ['terlambat', "$telat hari", $telat * (int)($rate['terlambat'] ?? 0)];
        if ($kondisi !== 'baik') $rows[] = [$kondisi, "Buku $kondisi", (int)($rate[$kondisi] ?? 0)];

        $pdo = DB::pdo(); $pdo->beginTransaction();
        try {
            DB::q('UPDATE peminjaman_detail SET status=?,kondisi=?,tgl_kembali=CURDATE() WHERE id=?',
                    [$kondisi === 'hilang' ? 'hilang' : 'dikembalikan', $kondisi, $detailId]);
            if ($kondisi === 'hilang') DB::q('UPDATE buku SET stok_total=GREATEST(0,stok_total-1) WHERE id=?', [$d['buku_id']]);
            else DB::q('UPDATE buku SET stok_tersedia=stok_tersedia+1 WHERE id=?', [$d['buku_id']]);
            $total = 0;
            foreach ($rows as [$j, $ket, $jml]) {
                DB::q('INSERT INTO denda (detail_id,user_id,jenis,keterangan,jumlah) VALUES (?,?,?,?,?)', [$detailId, $d['user_id'], $j, $ket, $jml]);
                $total += $jml;
            }
            $pdo->commit();
            return $total;
        } catch (Exception $e) { $pdo->rollBack(); throw $e; }
    }

    /** Anggota menyerahkan buku -> mengajukan pengembalian, menunggu dicatat petugas */
    static function ajukan(int $detailId, int $uid): void {
        DB::q("UPDATE peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id SET d.status='diajukan'
                WHERE d.id=? AND p.user_id=? AND d.status='dipinjam'", [$detailId, $uid]);
    }

    /** Anggota memperpanjang peminjaman: jatuh tempo +PERPANJANG_HARI hari. Cuma 1x dan belum boleh telat.
        Jatuh tempo disimpan per transaksi, jadi semua buku di transaksi yang sama ikut diperpanjang. */
    static function perpanjang(int $detailId, int $uid): void {
        $p = DB::one("SELECT p.id,p.jatuh_tempo,p.diperpanjang FROM peminjaman_detail d JOIN peminjaman p ON p.id=d.peminjaman_id
                        WHERE d.id=? AND p.user_id=? AND d.status='dipinjam'", [$detailId, $uid]);
        if (!$p) throw new Exception('Data peminjaman tidak ditemukan.');
        if ($p['diperpanjang']) throw new Exception('Peminjaman ini sudah pernah diperpanjang.');
        if (self::hariTerlambat($p['jatuh_tempo']) > 0) throw new Exception('Sudah lewat jatuh tempo, tidak bisa diperpanjang. Kembalikan ke petugas ya.');
        DB::q('UPDATE peminjaman SET jatuh_tempo=DATE_ADD(jatuh_tempo,INTERVAL ? DAY),diperpanjang=1 WHERE id=?', [PERPANJANG_HARI, $p['id']]);
    }
}

/** Pembayaran denda: anggota mengajukan bayar -> status 'menunggu' -> petugas konfirmasi (lunas) atau tolak (kembali 'belum') */
class Denda {
    /** Anggota membayar satu atau lebih denda miliknya. Mengembalikan jumlah rupiah yang diajukan. */
    static function ajukanBayar(array $ids, int $uid, string $metode, string $ref): int {
        if (!array_key_exists($metode, BAYAR_METODE)) throw new Exception('Pilih cara pembayaran dulu.');
        $ref = trim($ref);
        if ($metode !== 'tunai' && mb_strlen($ref) < 4) throw new Exception('Isi nomor referensi / 4 digit terakhir pembayaran sebagai bukti.');
        if (mb_strlen($ref) > 60) throw new Exception('Nomor referensi maksimal 60 karakter.');
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) throw new Exception('Pilih denda yang mau dibayar.');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::all("SELECT id,jumlah FROM denda WHERE user_id=? AND status='belum' AND id IN ($in)", array_merge([$uid], $ids));
        if (count($rows) !== count($ids)) throw new Exception('Ada denda yang tidak ditemukan atau sudah dibayar.');
        DB::q("UPDATE denda SET status='menunggu',metode=?,ref_bayar=?,tgl_bayar=NOW() WHERE user_id=? AND status='belum' AND id IN ($in)",
              array_merge([$metode, $ref !== '' ? $ref : null, $uid], $ids));
        return (int)array_sum(array_column($rows, 'jumlah'));
    }
    /** Petugas mengonfirmasi denda sudah diterima (juga dipakai kalau anggota bayar tunai langsung) */
    static function lunas(int $id): void {
        DB::q("UPDATE denda SET status='lunas',metode=COALESCE(metode,'tunai'),tgl_bayar=COALESCE(tgl_bayar,NOW()) WHERE id=? AND status<>'lunas'", [$id]);
    }
    /** Petugas menolak pembayaran (mis. uang belum masuk): denda kembali 'belum' supaya anggota bisa mengajukan lagi */
    static function tolak(int $id): void {
        DB::q("UPDATE denda SET status='belum',metode=NULL,ref_bayar=NULL,tgl_bayar=NULL WHERE id=? AND status='menunggu'", [$id]);
    }
}

/* ===== Fungsi bantu ===== */
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rp($n): string { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
function tgl($d): string { return $d ? date('d M Y', strtotime($d)) : '-'; }
function csrf(): string { return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">'; }
function flash(string $m, string $t = 'ok'): void { $_SESSION['flash'] = [$m, $t]; }
function badge(array $r): string {
    $s = $r['status'];
    if (in_array($s, ['dipinjam', 'diajukan']) && Peminjaman::hariTerlambat($r['jatuh_tempo']) > 0) return '<span class="badge red">Terlambat</span>';
    return ['dipinjam' => '<span class="badge blue">Dipinjam</span>', 'diajukan' => '<span class="badge amber">Menunggu petugas</span>',
            'dikembalikan' => '<span class="badge green">Dikembalikan</span>', 'hilang' => '<span class="badge red">Hilang</span>'][$s];
}
function bintang(int $n): string { return str_repeat('★', $n) . str_repeat('☆', 5 - $n); }   // 4 -> ★★★★☆
/** Kotak "belum ada data" yang ramah: ikon, judul, keterangan, dan tombol ajakan (opsional) */
function kosong(string $ikon, string $judul, string $teks = '', string $url = '', string $tombol = ''): string {
    return '<div class="card" style="text-align:center;padding:36px 20px;margin:16px 0">'
    . '<div style="font-size:2.6rem;line-height:1">' . $ikon . '</div>'
        . '<h2 style="margin:12px 0 4px">' . e($judul) . '</h2>'
        . ($teks !== '' ? '<p class="sub" style="margin:0 0 14px">' . e($teks) . '</p>' : '')
        . ($url !== '' && $tombol !== '' ? '<a class="btn" href="' . e($url) . '">' . e($tombol) . '</a>' : '')
    . '</div>';
}

/* ===== Pencarian & paginasi tabel (dipakai di Kelola Data dan Riwayat) ===== */
/** Simpan baris yang salah satu kolomnya memuat kata $q (tanpa peduli huruf besar/kecil) */
function cari(array $rows, string $q, array $kolom): array {
    if ($q === '') return $rows;
    return array_values(array_filter($rows, function ($r) use ($q, $kolom) {
        foreach ($kolom as $k) if (mb_stripos((string)($r[$k] ?? ''), $q) !== false) return true;
        return false;
    }));
}
/** Ambil baris untuk halaman yang diminta (?h=2). Mengembalikan [baris, jumlah halaman, halaman sekarang] */
function halaman(array $rows, int $per = 10): array {
    $jml = max(1, (int)ceil(count($rows) / $per));
    $h = min(max(1, (int)($_GET['h'] ?? 1)), $jml);
    return [array_slice($rows, ($h - 1) * $per, $per), $jml, $h];
}
/** Tombol nomor halaman; parameter lain di URL (q, e, status) tetap dibawa */
function pager(int $jml, int $h): string {
    if ($jml < 2) return '';
    $o = '<div class="tabs pager">';
    for ($i = 1; $i <= $jml; $i++) $o .= '<a class="' . ($i === $h ? 'on' : '') . '" href="?' . e(http_build_query(array_merge($_GET, ['h' => $i]))) . '">' . $i . '</a>';
    return $o . '</div>';
}
if (!defined('MAKS_LAMA')) define('MAKS_LAMA', 14);   // lama pinjam paling lama yang boleh dipilih (hari); bisa ditulis di config.php