<?php /* Penutup halaman (footer + skrip tombol tema), pasangan dari header.php */ ?>
</main><footer class="foot">Aplikasi Perpustakaan · XI PPLG 1 · Ayo budayakan membaca 📖</footer>
<?php $fileJs = __DIR__ . '/../assets/app.js'; if (is_file($fileJs)): ?><script src="<?= BASE ?>/assets/app.js?v=<?= filemtime($fileJs) ?>"></script><?php endif; ?>
<script>
// Tombol ganti tema: pilihan disimpan di localStorage
(function () {
    const tombol = document.getElementById('tema'), html = document.documentElement;
  if (!tombol) return;   // petugas tidak punya tombol tema
function pasang(gelap) {
    if (gelap) html.dataset.tema = 'gelap'; else delete html.dataset.tema;
    tombol.textContent = gelap ? '☀️' : '🌙';
    localStorage.setItem('tema', gelap ? 'gelap' : 'terang');
}
tombol.textContent = html.dataset.tema === 'gelap' ? '☀️' : '🌙';
tombol.addEventListener('click', () => pasang(html.dataset.tema !== 'gelap'));
})();
</script>
</body></html>