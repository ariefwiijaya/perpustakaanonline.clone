/* Skrip umum aplikasi (dipasang di inc/footer.php, jadi aktif di semua halaman):
1. toast()        notifikasi kecil di pojok kanan atas (menggantikan banner pesan)
2. konfirmasi()   dialog tanya "Yakin?" bergaya aplikasi (menggantikan confirm() bawaan browser)
   3. angka statistik naik pelan saat halaman dibuka */

// ===== 1. Toast =====
function toast(pesan, tipe = 'ok') {                    // tipe: 'ok' | 'err' | 'warn'
  let box = document.getElementById('toasts');
  if (!box) { box = document.createElement('div'); box.id = 'toasts'; document.body.appendChild(box); }
  const t = document.createElement('div');
  t.className = 'toast ' + tipe;
  t.innerHTML = '<span class="ik">' + (tipe === 'err' ? '⚠️' : tipe === 'warn' ? 'ℹ️' : '✅') + '</span><span class="isi"></span><button type="button" aria-label="Tutup">×</button>';
  t.querySelector('.isi').textContent = pesan;           // textContent: aman dari HTML yang nyelip
  const tutup = () => { t.classList.add('keluar'); setTimeout(() => t.remove(), 300); };
  t.querySelector('button').onclick = tutup;
  box.appendChild(t);
  setTimeout(tutup, tipe === 'err' ? 6000 : 4000);      // pesan error tampil lebih lama
}
if (window.FLASH) toast(window.FLASH[0], window.FLASH[1]);   // pesan dari PHP (flash) lewat inc/header.php

// ===== 2. Dialog konfirmasi =====
// Cara pakai: konfirmasi('Pesan').then(ya => { if (ya) ... })
function konfirmasi(pesan, { judul = 'Yakin?', ya = 'Ya, lanjut', batal = 'Batal', bahaya = false } = {}) {
  return new Promise(selesai => {
    const d = document.createElement('dialog');
    d.className = 'dlg-konfirmasi';
    d.innerHTML = '<h2></h2><p></p><div class="aksi"><button type="button" class="btn sec b-batal"></button><button type="button" class="btn b-ya"></button></div>';
    d.querySelector('h2').textContent = judul;
    d.querySelector('p').textContent = pesan;
    d.querySelector('.b-batal').textContent = batal;
    const tombolYa = d.querySelector('.b-ya');
    tombolYa.textContent = ya;
    if (bahaya) tombolYa.classList.add('bahaya');
    tombolYa.onclick = () => d.close('ya');
    d.querySelector('.b-batal').onclick = () => d.close('batal');
    d.addEventListener('click', e => { if (e.target === d) d.close('batal'); });          // klik di luar kotak = batal
    d.addEventListener('close', () => { d.remove(); selesai(d.returnValue === 'ya'); });    // tombol Esc juga masuk sini (= batal)
    document.body.appendChild(d);
    d.showModal();
  });
}
// Tombol atau form yang punya atribut data-konfirmasi="..." otomatis bertanya dulu sebelum dikirim.
// Atribut opsional: data-judul, data-ya (tulisan tombol), data-bahaya="1" (tombol merah)
const tanya = el => konfirmasi(el.dataset.konfirmasi, { judul: el.dataset.judul || 'Yakin?', ya: el.dataset.ya || 'Ya, lanjut', bahaya: !!el.dataset.bahaya });
document.addEventListener('click', e => {
  const b = e.target.closest('button[data-konfirmasi]');
  if (!b || b.dataset.ok || !b.form) return;
  e.preventDefault();
  tanya(b).then(ya => { if (ya) { b.dataset.ok = 1; b.form.requestSubmit(b); } });
});
document.addEventListener('submit', e => {
  const f = e.target;
  if (!f.dataset.konfirmasi || f.dataset.ok) return;
  e.preventDefault();
  tanya(f).then(ya => { if (ya) { f.dataset.ok = 1; f.requestSubmit(e.submitter || undefined); } });
});

// ===== 3. Angka statistik naik pelan (untuk angka biasa dan nominal "Rp 25.000") =====
if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
  document.querySelectorAll('.stat b').forEach(el => {
    const teks = el.textContent.trim(), rp = /^Rp ([\d.]+)$/.exec(teks);
    const n = rp ? +rp[1].replace(/\./g, '') : /^\d+$/.test(teks) ? +teks : null;
    if (!n) return;                                      // bukan angka (atau 0): biarkan apa adanya
    const format = v => rp ? 'Rp ' + Math.round(v).toLocaleString('id-ID') : String(Math.round(v));
    const mulai = performance.now();
    (function langkah(sekarang) {
      const p = Math.min(1, (sekarang - mulai) / 900);
      el.textContent = format(n * (1 - Math.pow(1 - p, 3)));       // makin lambat di akhir
      if (p < 1) requestAnimationFrame(langkah);
    })(mulai);
  });
}
