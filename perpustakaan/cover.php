<?php
/* Menampilkan sampul buku: pakai gambar unggahan jika ada, jika tidak sampul dibuat otomatis (SVG). */
require __DIR__ . '/config.php';
$b = DB::one('SELECT b.* FROM buku b WHERE b.id=?', [(int)($_GET['id'] ?? 0)]);
if (!$b) { http_response_code(404); exit; }
if (!empty($b['cover']) && is_file(__DIR__ . '/assets/' . $b['cover'])) { header('Location: ' . BASE . '/assets/' . $b['cover']); exit; }

$pal = [['#f59f00', '#e8590c'], ['#4f6df5', '#1c2a6e'], ['#e64980', '#862e9c'], ['#1c7ed6', '#0b3d91'],
        ['#f03e3e', '#a61e4d'], ['#7048e8', '#364fc7'], ['#12b886', '#087f5b'], ['#15aabf', '#1864ab']];
[$c1, $c2] = $pal[$b['id'] % 8];
$x = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$baris = array_slice(explode("\n", wordwrap($b['judul'], 14, "\n", true)), 0, 5);
$fs = count($baris) > 3 ? 26 : 32; $lh = $fs + 8; $y0 = 175 - (count($baris) - 1) * $lh / 2;
$tsp = '';
foreach ($baris as $i => $l) $tsp .= '<tspan x="150" y="' . ($y0 + $i * $lh) . '">' . $x($l) . '</tspan>';

header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 400"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $c1 . '"/><stop offset="1" stop-color="' . $c2 . '"/></linearGradient></defs>'
. '<rect width="300" height="400" fill="url(#g)"/><circle cx="250" cy="60" r="90" fill="#fff" opacity=".12"/><circle cx="40" cy="370" r="110" fill="#fff" opacity=".1"/>'
. '<rect x="24" y="24" width="252" height="352" rx="6" fill="none" stroke="#fff" stroke-opacity=".5" stroke-width="2"/>'
. '<text text-anchor="middle" font-family="Georgia,serif" font-size="' . $fs . '" font-weight="bold" fill="#fff">' . $tsp . '</text>'
. '<line x1="90" y1="310" x2="210" y2="310" stroke="#fff" stroke-opacity=".7" stroke-width="2"/>'
. '<text x="150" y="340" text-anchor="middle" font-family="Arial,sans-serif" font-size="16" fill="#fff">' . $x($b['penulis']) . '</text></svg>';
