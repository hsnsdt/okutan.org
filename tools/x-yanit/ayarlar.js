// X Yanıt Yardımcısı: ayarlar sayfası.
(function () {
  const X = window.XYanit;
  const $ = id => document.getElementById(id);
  const ALANLAR = ['saglayici', 'anahtar_claude', 'anahtar_openai', 'model_claude', 'model_openai', 'dil', 'profil'];

  function durum(metin) { $('durum').textContent = metin; if (metin) setTimeout(() => { if ($('durum').textContent === metin) $('durum').textContent = ''; }, 3000); }

  function saglayiciGoster() {
    const s = $('saglayici').value;
    document.querySelectorAll('[data-s]').forEach(el => el.classList.toggle('gizli', el.dataset.s !== s));
  }

  async function yukle() {
    const d = await chrome.storage.local.get(null);
    const a = X.ayarCoz(d);
    $('saglayici').value = a.saglayici;
    for (const k of ['anahtar_claude', 'anahtar_openai', 'model_claude', 'model_openai']) $(k).value = d[k] || '';
    $('dil').value = a.dil;
    $('profil').value = a.profil;
    $('ornekSayi').textContent = a.ornekler.length;
    saglayiciGoster();
  }

  async function kaydet() {
    const yeni = {};
    for (const k of ALANLAR) yeni[k] = $(k).value.trim();
    await chrome.storage.local.set(yeni);
    durum('Kaydedildi ✓');
  }

  $('saglayici').addEventListener('change', saglayiciGoster);
  document.querySelectorAll('[data-goster]').forEach(b => b.addEventListener('click', () => {
    const i = $(b.dataset.goster);
    i.type = i.type === 'password' ? 'text' : 'password';
    b.textContent = i.type === 'password' ? 'Göster' : 'Gizle';
  }));
  $('profilSifirla').addEventListener('click', () => { $('profil').value = X.VARSAYILAN_PROFIL; });
  $('ornekSil').addEventListener('click', async () => {
    await chrome.storage.local.set({ ornekler: [] });
    $('ornekSayi').textContent = '0';
    durum('Örnekler silindi');
  });
  $('kaydet').addEventListener('click', kaydet);
  $('dene').addEventListener('click', async () => {
    await kaydet();
    $('deneme').textContent = 'Deneniyor…';
    const r = await chrome.runtime.sendMessage({
      tur: 'taslak',
      gonderi: { metin: 'Testing my new side project today. Any tips for a first launch?', yazar: '@test', gorselSayisi: 0 },
      gorseller: [],
      dil: $('dil').value
    });
    $('deneme').textContent = r.ok
      ? 'Bağlantı çalışıyor. Örnek taslaklar:\n\n' + r.taslaklar.map(t => '• ' + t.metin).join('\n')
      : 'Olmadı: ' + r.hata;
  });

  yukle();
})();
