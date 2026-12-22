<?php
/* Katalog buku + proses peminjaman.
  Bagian atas (PHP) memproses form pinjam. Bagian bawah (JavaScript) mengambil data buku dari api/buku.php,
   menampilkan kartu buku, mengatur pilihan (maks. MAKS_PINJAM), favorit, dan dialog konfirmasi. */
require __DIR__ . '/config.php'; Auth::guard();
$u = Auth::user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {       // proses peminjaman
    try {
        $uid = Auth::isAdmin() ? (int)($_POST['user_id'] ?? 0) : $u['id'];
        if (!$uid) throw new Exception('Pilih anggota peminjam.');
        $pid = Peminjaman::pinjam($uid, $_POST['buku'] ?? [], (int)($_POST['lama'] ?? LAMA_PINJAM));
        flash('Peminjaman berhasil dicatat.'); header('Location: bukti.php?id=' . $pid); exit;
    } catch (Exception $ex) { flash($ex->getMessage(), 'err'); header('Location: katalog.php'); exit; }
}
$judul = 'Katalog'; include __DIR__ . '/inc/header.php';
$kat = DB::all('SELECT id,nama FROM kategori ORDER BY nama');   // isi pilihan filter kategori
?>
<h1>Katalog Buku</h1>
<p class="sub">Centang satu atau lebih buku (maks. <?= MAKS_PINJAM ?>), lama pinjam bebas 1 sampai <?= MAKS_LAMA ?> hari (kamu yang atur). Klik ℹ️ untuk detail buku.</p>

<div class="filter">
  <input id="q" placeholder="🔍 Cari judul atau penulis...">
  <select id="kat">
    <option value="0">Semua kategori</option>
    <?php foreach ($kat as $k): ?><option value="<?= $k['id'] ?>"><?= e($k['nama']) ?></option><?php endforeach; ?>
  </select>
  <button type="button" class="btn sec" id="favBtn">🤍 Favorit saya</button>
</div>

<form method="post" id="fPinjam"><?= csrf() ?>
  <div class="books" id="grid"></div>
  <div id="hid"></div>

  <div class="bar">
    <span><b id="n">0</b> buku dipilih</span>
    <span>
      <?php if (Auth::isAdmin()): ?>
        <select name="user_id" required>
          <option value="">Pilih anggota...</option>
          <?php foreach (DB::all("SELECT id,nama,kelas FROM users WHERE role='anggota' ORDER BY nama") as $a): ?>
            <option value="<?= $a['id'] ?>"><?= e($a['nama'] . ' ' . $a['kelas']) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <label class="lama">Lama <input type="number" name="lama" id="lama" value="<?= LAMA_PINJAM ?>" min="1" max="<?= MAKS_LAMA ?>" required> hari</label>
      <button class="btn">Pinjam sekarang</button>
    </span>
  </div>
</form>

<dialog id="dlg">
  <div id="dlgIsi"></div>
  <p style="text-align:right;margin:14px 0 0"><button class="btn sec" onclick="dlg.close()">Tutup</button></p>
</dialog>

<!-- Dialog konfirmasi sebelum meminjam -->
<dialog id="konf">
  <h2 style="margin:0 0 8px">Yakin mau meminjam buku ini?</h2>
  <p class="sub" style="margin:0 0 6px"><?= Auth::isAdmin() ? 'Buku yang akan dipinjamkan:' : 'Buku yang akan kamu pinjam:' ?></p>
  <ul id="konfList" style="margin:0 0 10px;padding-left:20px"></ul>
  <p class="sub" id="konfInfo" style="margin:0 0 16px"></p>
  <p style="text-align:right;margin:0"><button type="button" class="btn sec" onclick="konf.close()">Batal</button>
     <button type="button" class="btn" id="konfYa">Ya, pinjam</button></p>
</dialog>

<script>
const BASE='<?= BASE ?>', MAKS=<?= MAKS_PINJAM ?>, MAKS_LAMA=<?= MAKS_LAMA ?>, CSRF='<?= $_SESSION['csrf'] ?>';
// true = semua buku langsung tampil | false = tampil setelah mencari / memilih kategori
const TAMPIL_AWAL = true;

const grid=document.getElementById('grid'), q=document.getElementById('q'), kat=document.getElementById('kat'),
      n=document.getElementById('n'), hid=document.getElementById('hid'), dlg=document.getElementById('dlg'), favBtn=document.getElementById('favBtn');
const warna=['#4f6df5','#e8590c','#2f9e6b','#c2255c','#7048e8','#1098ad'];
let data={}, seq=0, timer;
let favOnly=new URLSearchParams(location.search).has('fav');   // dibuka dari tombol "Favorit saya" di beranda
const judulMap={};   // id buku -> judul, dipakai di dialog konfirmasi
const sel=new Set();

const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const kosongHtml=(ikon,judul,isi)=>`<div class="kosong" style="grid-column:1/-1"><div class="ikon">${ikon}</div><b>${esc(judul)}</b><p>${esc(isi)}</p></div>`;   // tampilan "belum ada data"
const sampul=b=>`<img src="${BASE}/cover.php?id=${b.id}" alt="Sampul ${esc(b.judul)}" loading="lazy">`;

// ambil buku dari api/buku.php sesuai kata kunci, kategori, dan filter favorit, lalu gambar kartunya
async function load(){
  const kosong = !q.value.trim() && kat.value==='0' && !favOnly;
  if(!TAMPIL_AWAL && kosong){
    grid.innerHTML='<p>Ketik judul atau pilih kategori dulu untuk melihat buku.</p>'; data={}; return;
  }
  const my=++seq;
  try{
    const r=await fetch(`${BASE}/api/buku.php?q=${encodeURIComponent(q.value)}&kategori=${kat.value}&fav=${favOnly?1:0}`);
    if(!r.ok) throw new Error('HTTP '+r.status);
    const d=await r.json();
    if(my!==seq) return;
    data={}; d.forEach(b=>{ data[b.id]=b; judulMap[b.id]=b.judul; });
    grid.innerHTML=d.map(b=>`<label class="buku ${b.stok_tersedia<1?'habis':''}">
      <input type="checkbox" value="${b.id}" ${sel.has(String(b.id))?'checked':''} ${b.stok_tersedia<1?'disabled':''}>
      <button type="button" class="info" data-id="${b.id}">ℹ️ Detail</button>
      <button type="button" class="fav" data-id="${b.id}" title="Tambah / hapus favorit">${b.fav==1?'❤️':'🤍'}</button>
      <div class="cover" style="background:${warna[b.id%6]}">${sampul(b)}</div>
      <div class="bi"><b>${esc(b.judul)}</b><small>${esc(b.penulis)} · ${b.tahun}</small>
      <small>${esc(b.kategori)}</small>
      ${b.jml_ulasan>0?`<small class="bintang-kecil">★ ${b.rating} (${b.jml_ulasan} ulasan)</small>`:''}
      <span class="badge ${b.stok_tersedia>0?'green':'red'}">${b.stok_tersedia>0?'Tersedia '+b.stok_tersedia:'Habis'}</span></div></label>`).join('')
      || (favOnly ? kosongHtml('🤍','Belum ada buku favorit','Klik ikon hati di sampul buku untuk menambahkannya.') : kosongHtml('🔍','Buku tidak ditemukan','Coba kata kunci atau kategori lain.'));
  }catch(err){
    console.error(err);
    grid.innerHTML='<p>Gagal memuat buku. Cek api/buku.php (lihat Console di F12).</p>';
  }
}

// perbarui jumlah buku terpilih + input tersembunyi yang dikirim ke server saat form disubmit
function hitung(){
  n.textContent=sel.size;
  hid.innerHTML=[...sel].map(id=>`<input type="hidden" name="buku[]" value="${esc(id)}">`).join('');
}

grid.addEventListener('change',e=>{
  const c=e.target; if(c.type!=='checkbox') return;
  if(c.checked){
    if(sel.size>=MAKS){ c.checked=false; toast('Maksimal '+MAKS+' buku sekali pinjam.','warn'); return; }
    sel.add(c.value);
  } else sel.delete(c.value);
  hitung();
});

grid.addEventListener('click',e=>{
  const i=e.target.closest('.info'); if(!i) return;
  e.preventDefault();
  const b=data[i.dataset.id];
  document.getElementById('dlgIsi').innerHTML=`<div class="dtl"><div class="cover" style="background:${warna[b.id%6]}">${sampul(b)}</div><div>
    <h2 style="margin:0 0 6px">${esc(b.judul)}</h2><p class="sub" style="margin:0 0 10px">${esc(b.penulis)}</p>
    <p><small>Penerbit</small><br><b>${esc(b.penerbit)}</b></p>
    <p><small>Tahun terbit</small><br><b>${b.tahun}</b></p>
    <p><small>Kategori</small><br><b>${esc(b.kategori)}</b></p>
    <p><small>Rating</small><br><b>${b.jml_ulasan>0?'★ '+b.rating+' dari 5 ('+b.jml_ulasan+' ulasan)':'Belum ada ulasan'}</b> · <a href="${BASE}/ulasan.php?id=${b.id}">Lihat ulasan</a></p>
    <span class="badge ${b.stok_tersedia>0?'green':'red'}">${b.stok_tersedia>0?'Tersedia '+b.stok_tersedia+' dari '+b.stok_total:'Sedang habis'}</span></div></div>`;
  dlg.showModal();
});

// ===== Konfirmasi sebelum meminjam =====
const konf=document.getElementById('konf'), fPinjam=document.getElementById('fPinjam');
fPinjam.addEventListener('submit',e=>{
  e.preventDefault();                                   // tahan dulu, tanya konfirmasi
  if(!sel.size){ toast('Pilih minimal satu buku dulu.','warn'); return; }
  document.getElementById('konfList').innerHTML=[...sel].map(id=>`<li>${esc(judulMap[id]||'Buku #'+id)}</li>`).join('');
  const lamaEl=document.getElementById('lama'), LAMA=parseInt(lamaEl.value,10);
  if(!(LAMA>=1 && LAMA<=MAKS_LAMA)){ toast('Lama pinjam harus 1 sampai '+MAKS_LAMA+' hari.','warn'); lamaEl.focus(); return; }
  const tempo=new Date(Date.now()+LAMA*864e5).toLocaleDateString('id-ID',{day:'2-digit',month:'short',year:'numeric'});
  const u=fPinjam.querySelector('select[name=user_id]');   // hanya ada untuk petugas
  document.getElementById('konfInfo').textContent=(u?'Peminjam: '+u.options[u.selectedIndex].text+'. ':'')+'Lama pinjam '+LAMA+' hari, jatuh tempo '+tempo+'.';
  konf.showModal();
});
document.getElementById('konfYa').addEventListener('click',()=>{ konf.close(); fPinjam.submit(); });   // lanjut kirim form

// ===== Favorit (wishlist) =====
grid.addEventListener('click',async e=>{
  const f=e.target.closest('.fav'); if(!f) return;
  e.preventDefault();
  try{
    const r=await fetch(`${BASE}/api/favorit.php`,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:`csrf=${CSRF}&buku_id=${f.dataset.id}`});
    if(!r.ok) throw new Error('HTTP '+r.status);
    const d=await r.json();
    f.textContent=d.fav?'❤️':'🤍';
    data[f.dataset.id].fav=d.fav?1:0;
    if(favOnly && !d.fav) load();          // di tampilan favorit, buku yang dihapus langsung hilang
  }catch(err){ toast('Gagal mengubah favorit.','err'); console.error(err); }
});
function tandaiFavBtn(){ favBtn.textContent=(favOnly?'❤️':'🤍')+' Favorit saya'; favBtn.classList.toggle('on',favOnly); }
favBtn.addEventListener('click',()=>{ favOnly=!favOnly; tandaiFavBtn(); load(); });
tandaiFavBtn();

q.addEventListener('input',()=>{ clearTimeout(timer); timer=setTimeout(load,250); });
kat.addEventListener('change',load);

load();
hitung();
</script>
<?php include __DIR__ . '/inc/footer.php';