// X Yanıt Yardımcısı: x.com sayfasında ✨ düğmesi, taslak penceresi, yanıt kutusuna yazma.
// Hiçbir şeyi kendisi göndermez; yalnızca Sedat tıklayınca çalışır.
(function () {
  'use strict';
  const X = window.XYanit;
  const ACI = { experience: 'Deneyim', addition: 'Ekleme', question: 'Soru' };
  let uyarildi = false;
  let pencere = null;     // açık taslak penceresi
  let sonTaslak = null;   // {metin, ed}: eklentinin yazdığı son taslak ve yazıldığı düzenleyici

  // ---------- gönderiyi okuma ----------
  function gonderiOku(art) {
    const metinler = [...art.querySelectorAll('[data-testid="tweetText"]')];
    const ana = metinler.find(t => !t.closest('div[role="link"]'));
    const alinti = metinler.find(t => t.closest('div[role="link"]'));
    let yazar = '';
    const ad = art.querySelector('[data-testid="User-Name"]');
    if (ad) {
      const s = [...ad.querySelectorAll('span')].map(x => x.textContent.trim()).find(t => /^@\w+$/.test(t));
      yazar = s || '';
    }
    const gorseller = [...art.querySelectorAll('[data-testid="tweetPhoto"] img')]
      .map(i => X.gorselKucult(i.src)).filter(Boolean).slice(0, 2);
    let ust = '';
    if (location.pathname.includes('/status/')) {
      const hepsi = [...document.querySelectorAll('article[data-testid="tweet"]')];
      const i = hepsi.indexOf(art);
      if (i > 0) {
        const u = hepsi[i - 1].querySelector('[data-testid="tweetText"]');
        ust = u ? u.innerText.trim() : '';
      }
    }
    return {
      gonderi: {
        metin: ana ? ana.innerText.trim() : '',
        yazar,
        alinti: alinti ? alinti.innerText.trim() : '',
        ust,
        gorselSayisi: gorseller.length
      },
      gorseller
    };
  }

  // ---------- düğme ----------
  function dugmeEkle(art) {
    const grup = art.querySelector('[role="group"]');
    if (!grup) {
      if (!uyarildi) { console.warn('[x-yanit] Eylem çubuğu bulunamadı; X sayfa yapısı değişmiş olabilir.'); uyarildi = true; }
      return;
    }
    if (grup.querySelector('.xy-dugme')) return; // X çubuğu yeniden çizerse düğme yeniden eklenir
    const d = document.createElement('button');
    d.type = 'button';
    d.className = 'xy-dugme';
    d.title = 'Yanıt taslağı yaz (X Yanıt Yardımcısı)';
    d.setAttribute('aria-label', 'Yanıt taslağı yaz');
    d.textContent = '✨';
    d.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); pencereAc(art, d); });
    grup.appendChild(d);
  }

  function tara(kok) {
    (kok.querySelectorAll ? kok : document).querySelectorAll('article[data-testid="tweet"]').forEach(dugmeEkle);
  }

  // ---------- pencere ----------
  function koyuMu() {
    const m = getComputedStyle(document.body).backgroundColor.match(/\d+/g);
    if (!m) return matchMedia('(prefers-color-scheme: dark)').matches;
    const [r, g, b] = m.map(Number);
    return (0.299 * r + 0.587 * g + 0.114 * b) < 128;
  }

  function el(etiket, sinif, metin) {
    const e = document.createElement(etiket);
    if (sinif) e.className = sinif;
    if (metin !== undefined) e.textContent = metin;
    return e;
  }

  function pencereKapat() {
    if (pencere) { pencere.remove(); pencere = null; }
  }

  async function pencereAc(art, dugme) {
    pencereKapat();
    const okunan = gonderiOku(art);
    const p = el('div', 'xy-pencere' + (koyuMu() ? ' xy-koyu' : ''));
    p.setAttribute('role', 'dialog');
    p.setAttribute('aria-label', 'Yanıt taslakları');
    p.addEventListener('click', e => e.stopPropagation());

    const ust = el('div', 'xy-ust');
    ust.appendChild(el('b', '', '✨ Yanıt taslakları'));
    const dilKutu = el('div', 'xy-dil');
    const { dil: kayitliDil } = await chrome.storage.local.get('dil');
    let dil = ['auto', 'en', 'tr'].includes(kayitliDil) ? kayitliDil : 'auto';
    for (const [k, ad] of [['auto', 'Oto'], ['en', 'EN'], ['tr', 'TR']]) {
      const b = el('button', 'xy-dil-b' + (k === dil ? ' xy-secili' : ''), ad);
      b.type = 'button';
      b.addEventListener('click', () => {
        dil = k;
        chrome.storage.local.set({ dil: k });
        dilKutu.querySelectorAll('button').forEach(x => x.classList.toggle('xy-secili', x === b));
        uret();
      });
      dilKutu.appendChild(b);
    }
    ust.appendChild(dilKutu);
    const kapat = el('button', 'xy-kapat', '×');
    kapat.type = 'button';
    kapat.setAttribute('aria-label', 'Kapat');
    kapat.addEventListener('click', pencereKapat);
    ust.appendChild(kapat);
    p.appendChild(ust);

    const liste = el('div', 'xy-liste');
    p.appendChild(liste);

    const alt = el('div', 'xy-alt');
    const yon = el('input', 'xy-yon');
    yon.placeholder = 'Yönlendir: daha kısa, esprili, Türkçe…';
    yon.addEventListener('keydown', e => { if (e.key === 'Enter') uret(); e.stopPropagation(); });
    const yeniden = el('button', 'xy-yeniden', 'Yeniden yaz');
    yeniden.type = 'button';
    yeniden.addEventListener('click', () => uret());
    alt.appendChild(yon);
    alt.appendChild(yeniden);
    p.appendChild(alt);

    document.body.appendChild(p);
    pencere = p;
    konumla(p, dugme);

    if (!okunan.gonderi.metin && !okunan.gonderi.alinti && !okunan.gorseller.length) {
      liste.replaceChildren(el('div', 'xy-hata', 'Bu gönderide okunacak bir şey yok'));
      return;
    }

    async function uret() {
      liste.replaceChildren(el('div', 'xy-yukleniyor', 'Yazıyor…'));
      yeniden.disabled = true;
      let r;
      try {
        r = await chrome.runtime.sendMessage({ tur: 'taslak', gonderi: okunan.gonderi, gorseller: okunan.gorseller, dil, yonlendirme: yon.value });
      } catch (e) {
        r = { ok: false, hata: 'Eklenti yenilendi; sayfayı yenile' };
      }
      if (pencere !== p) return;
      yeniden.disabled = false;
      if (!r || !r.ok) {
        liste.replaceChildren(el('div', 'xy-hata', (r && r.hata) || 'Beklenmeyen hata'));
        return;
      }
      liste.replaceChildren(...r.taslaklar.map(t => kart(t, art)));
    }
    uret();
  }

  function kart(t, art) {
    const k = el('div', 'xy-kart');
    const bas = el('div', 'xy-kart-bas');
    bas.appendChild(el('span', 'xy-aci', ACI[t.aci] || 'Taslak'));
    bas.appendChild(el('span', 'xy-sayac' + (t.uzun ? ' xy-uzun' : ''), t.uzunluk + '/280'));
    k.appendChild(bas);
    k.appendChild(el('div', 'xy-metin', t.metin));
    const kullan = el('button', 'xy-kullan', 'Kullan');
    kullan.type = 'button';
    kullan.addEventListener('click', () => kullanTaslak(art, t.metin));
    k.appendChild(kullan);
    return k;
  }

  function konumla(p, dugme) {
    const r = dugme.getBoundingClientRect();
    const g = Math.min(420, window.innerWidth - 16);
    p.style.width = g + 'px';
    let sol = r.left + window.scrollX - g + r.width;
    sol = Math.max(window.scrollX + 8, Math.min(sol, window.scrollX + window.innerWidth - g - 8));
    p.style.left = sol + 'px';
    p.style.top = (r.bottom + window.scrollY + 6) + 'px';
  }

  // ---------- yanıt kutusuna yazma ----------
  function bekle(bul, ms) {
    return new Promise(coz => {
      const bitis = Date.now() + ms;
      (function dene() {
        const e = bul();
        if (e || Date.now() > bitis) return coz(e || null);
        setTimeout(dene, 80);
      })();
    });
  }

  const EDITOR = '[data-testid="tweetTextarea_0"]';

  async function kullanTaslak(art, metin) {
    pencereKapat();
    const yanitla = art.querySelector('[data-testid="reply"]');
    let ed;
    if (yanitla) {
      // Yalnızca tıklamadan sonra açılan yanıt penceresindeki kutu; ana sayfanın
      // üstündeki "Neler oluyor?" kutusuna asla yazma.
      const onceki = new Set(document.querySelectorAll(EDITOR));
      yanitla.click();
      ed = await bekle(() => [...document.querySelectorAll('[role="dialog"] ' + EDITOR)].find(e => !onceki.has(e)), 3000);
    } else {
      ed = document.querySelector('[role="dialog"] ' + EDITOR);
    }
    if (!ed) return panoyaKopyala(metin);
    ed.focus();
    document.execCommand('selectAll', false);
    document.execCommand('insertText', false, metin);
    await new Promise(r => setTimeout(r, 250));
    if (!ed.innerText.replace(/\s+/g, ' ').includes(metin.slice(0, 20).replace(/\s+/g, ' '))) return panoyaKopyala(metin);
    sonTaslak = { metin, ed };
  }

  async function panoyaKopyala(metin) {
    try { await navigator.clipboard.writeText(metin); bildir('Metin panoya kopyalandı, yanıt kutusuna yapıştır'); }
    catch (e) { bildir('Yanıt kutusu bulunamadı'); }
  }

  function bildir(metin) {
    const b = el('div', 'xy-bildirim' + (koyuMu() ? ' xy-koyu' : ''), metin);
    document.body.appendChild(b);
    setTimeout(() => b.remove(), 3500);
  }

  // ---------- gönderilen son hâli üslup örneği olarak kaydet ----------
  document.addEventListener('click', e => {
    const gonder = e.target.closest && e.target.closest('[data-testid="tweetButton"],[data-testid="tweetButtonInline"]');
    if (!gonder || !sonTaslak) return;
    const { ed } = sonTaslak;
    if (!ed.isConnected) { sonTaslak = null; return; }           // pencere gönderilmeden kapanmış
    if (gonder.getAttribute('aria-disabled') === 'true' || gonder.disabled) return; // gönderilemiyor
    const kap = gonder.closest('[role="dialog"]');
    if (!kap || !kap.contains(ed)) return;                          // başka bir kutunun düğmesi
    const son = ed.innerText.trim();
    sonTaslak = null;
    if (son) chrome.runtime.sendMessage({ tur: 'kaydet', metin: son }).catch(() => {});
  }, true);

  // ---------- kapatma ----------
  document.addEventListener('keydown', e => { if (e.key === 'Escape') pencereKapat(); });
  document.addEventListener('click', () => pencereKapat());

  // ---------- başlat ----------
  tara(document);
  new MutationObserver(kayitlar => {
    for (const k of kayitlar) for (const n of k.addedNodes) if (n.nodeType === 1) {
      const art = n.closest && n.closest('article[data-testid="tweet"]');
      if (art) dugmeEkle(art);   // gönderinin içine sonradan gelen parça (eylem çubuğu vb.)
      else tara(n);
    }
  }).observe(document.body, { childList: true, subtree: true });
})();
