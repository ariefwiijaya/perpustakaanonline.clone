<?php
/* API JSON: tambah / hapus buku dari favorit (toggle). POST /api/favorit.php  (buku_id, csrf). Harus login. */
require __DIR__ . '/../config.php';      // config.php sekaligus memeriksa token CSRF untuk semua POST
header('Content-Type: application/json; charset=utf-8');
if (!Auth::user()) { http_response_code(401); echo json_encode(['error' => 'Belum login']); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['error' => 'Gunakan POST']); exit; }

$uid = (int)Auth::user()['id']; $bid = (int)($_POST['buku_id'] ?? 0);
if (!DB::val('SELECT COUNT(*) FROM buku WHERE id=?', [$bid])) { http_response_code(404); echo json_encode(['error' => 'Buku tidak ada']); exit; }

if (DB::val('SELECT COUNT(*) FROM favorit WHERE user_id=? AND buku_id=?', [$uid, $bid])) {
    DB::q('DELETE FROM favorit WHERE user_id=? AND buku_id=?', [$uid, $bid]); $fav = false;      // sudah favorit -> hapus
} else {
    DB::q('INSERT INTO favorit (user_id,buku_id) VALUES (?,?)', [$uid, $bid]); $fav = true;       // belum -> tambahkan
}
echo json_encode(['fav' => $fav]);
