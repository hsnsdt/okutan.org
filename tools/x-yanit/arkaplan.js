// X Yanıt Yardımcısı: API çağrıları burada (anahtar sayfaya hiç inmez).
importScripts('motor.js');
const X = self.XYanit;

const ayarOku = () => chrome.storage.local.get(null).then(X.ayarCoz);

async function taslakUret(istek) {
  const ayar = await ayarOku();
  if (!ayar.anahtar) return { ok: false, hata: 'Önce ayarlardan API anahtarını gir' };
  const r = X.istekHazirla(ayar, istek);
  let res;
  try {
    res = await fetch(r.url, { method: 'POST', headers: r.headers, body: r.body });
  } catch (e) {
    return { ok: false, hata: X.hataMesaji(null) };
  }
  if (!res.ok) {
    console.warn('[x-yanit] API', res.status);
    return { ok: false, hata: X.hataMesaji(res.status) };
  }
  try {
    const taslaklar = X.yanitAyikla(r.metin(await res.json()));
    if (!taslaklar.length) return { ok: false, hata: 'Boş yanıt geldi, tekrar dene' };
    return { ok: true, taslaklar };
  } catch (e) {
    return { ok: false, hata: e.message === 'reddedildi' ? 'Yapay zekâ bu gönderiye yanıt yazmadı'
      : e.message === 'kesildi' ? 'Yanıt yarıda kesildi, tekrar dene' : 'Yanıt okunamadı, tekrar dene' };
  }
}

async function ornekKaydet(metin) {
  const { ornekler = [] } = await chrome.storage.local.get('ornekler');
  await chrome.storage.local.set({ ornekler: X.ornekEkle(ornekler, metin) });
  return { ok: true };
}

chrome.runtime.onMessage.addListener((mesaj, _gonderen, cevapla) => {
  const is = mesaj && mesaj.tur === 'taslak' ? taslakUret(mesaj)
    : mesaj && mesaj.tur === 'kaydet' ? ornekKaydet(mesaj.metin)
    : null;
  if (!is) return false;
  is.then(cevapla, () => cevapla({ ok: false, hata: 'Beklenmeyen hata' }));
  return true; // yanıt eşzamansız
});

chrome.action.onClicked.addListener(() => chrome.runtime.openOptionsPage());
