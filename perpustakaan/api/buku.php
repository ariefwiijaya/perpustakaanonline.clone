<?php
/* API JSON pencarian buku: GET /api/buku.php?q=judul&kategori=id&fav=1 (harus login)
   Setiap buku membawa kolom "rating" (rata-rata bintang), "jml_ulasan", dan "fav" (1 = sudah difavoritkan pengguna ini). fav=1 -> hanya tampilkan buku favorit. */
require __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
if (!Auth::user()) { http_response_code(401); echo json_encode(['error' => 'Belum login']); exit; }
$q = '%' . trim($_GET['q'] ?? '') . '%'; $k = (int)($_GET['kategori'] ?? 0); $favSaja = !empty($_GET['fav']);
$sql = 'SELECT b.*,k.nama AS kategori,(f.buku_id IS NOT NULL) AS fav,
        (SELECT ROUND(AVG(l.rating),1) FROM ulasan l WHERE l.buku_id=b.id) AS rating,
        (SELECT COUNT(*) FROM ulasan l WHERE l.buku_id=b.id) AS jml_ulasan FROM buku b JOIN kategori k ON k.id=b.kategori_id
        LEFT JOIN favorit f ON f.buku_id=b.id AND f.user_id=?
        WHERE (b.judul LIKE ? OR b.penulis LIKE ?)';
$a = [(int)Auth::user()['id'], $q, $q];
if ($k) { $sql .= ' AND b.kategori_id=?'; $a[] = $k; }
if ($favSaja) $sql .= ' AND f.buku_id IS NOT NULL';
echo json_encode(DB::all($sql . ' ORDER BY b.judul', $a), JSON_UNESCAPED_UNICODE);