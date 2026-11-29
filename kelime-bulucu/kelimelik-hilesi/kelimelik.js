/* Kelimelik hilesi — arayüz. Arama motoru ../motor.js (window.KelimeBulucu), anlam penceresi ve tema ../ortak.js (window.KBOrtak).
   Eldeki harfler + joker sayısı (0/1/2) + isteğe bağlı tahtadaki harfler (başta / sonda / herhangi bir yerde).
   Adres (Türkçe harf büyük ASCII, ../ ile aynı kural): ?h=harfler&j=joker&t=tahtadaki&y=b|s|i */
(function () {
  'use strict';
  var KB = window.KelimeBulucu, O = window.KBOrtak;
  function $(id) { return document.getElementById(id); }
  var sozluk = null, bekleyen = false, joker = 0, sira = 'puan', secUz = 0, tumP = false;
  var son = null; // { liste, duz, gruplar, gl, raf, ozet }
  var hInp = $('hInp'), tInp = $('tInp'), ySel = $('ySel'), sonInput = hInp;
  var esc = O.esc, sayi = function (n) { return n.toLocaleString('tr-TR'); }, SINIR = 400;

  // ---------- sözlük ----------
  fetch('../sozluk.txt?v=1').then(function (r) { if (!r.ok) throw 0; return r.text(); }).then(function (t) {
    sozluk = KB.sozlukAc(t);
    window.KBSlug = KB.slugHarita(sozluk).slug;
    $('dictInfo').textContent = sayi(sozluk.length) + ' kelime hazır';
    if (bekleyen) ara(false);
  }).catch(function () { $('dictInfo').textContent = 'Sözlük yüklenemedi; sayfayı yenile.'; });

  // ---------- puan tablosu ----------
  (function () {
    var l = KB.HARFLER.split('').map(function (c) { return [c, KB.PUAN[c]]; });
    $('kpt').innerHTML = l.map(function (x) { return '<i class="t' + O.kat(x[1] * 2) + '">' + KB.buyuk(x[0]) + '<small>' + x[1] + '</small></i>'; }).join('') + '<i class="jk">*<small>0</small></i>';
  })();

  // ---------- joker seçimi ----------
  function jokerSec(n) {
    joker = Math.max(0, Math.min(2, n | 0));
    [].forEach.call($('jseg').children, function (b) { b.setAttribute('aria-pressed', +b.getAttribute('data-j') === joker); });
    rafCiz();
  }
  $('jseg').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    jokerSec(+b.getAttribute('data-j'));
    if (son || KB.harf(hInp.value)) ara(true);
  });
  // * ya da ? yazılırsa joker sayısına çevrilir, kutuda yalnızca harf kalır
  hInp.addEventListener('input', function () {
    var v = hInp.value, n = (v.match(/[*?.]/g) || []).length;
    if (n) { hInp.value = v.replace(/[*?.]/g, ''); jokerSec(joker + n); }
    rafCiz();
  });

  // ---------- Türkçe harf tuşları ----------
  [hInp, tInp].forEach(function (el) { el.addEventListener('focus', function () { sonInput = el; }); });
  $('keys').addEventListener('mousedown', function (e) { if (e.target.closest('button')) e.preventDefault(); });
  $('keys').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    var el = sonInput;
    if (b.id === 'kSil') { sil(el); rafCiz(); return; }
    if (b.id === 'kTemiz') { hInp.value = tInp.value = ''; ySel.value = 'i'; jokerSec(0); temizle(); hInp.focus(); return; }
    yaz(el, b.getAttribute('data-c')); rafCiz();
  });
  function yaz(el, c) {
    var s = el.selectionStart == null ? el.value.length : el.selectionStart, e = el.selectionEnd == null ? s : el.selectionEnd;
    if (el.value.length - (e - s) >= el.maxLength) return;
    el.value = el.value.slice(0, s) + c + el.value.slice(e);
    try { el.setSelectionRange(s + 1, s + 1); } catch (x) {}
    el.focus();
  }
  function sil(el) {
    var s = el.selectionStart == null ? el.value.length : el.selectionStart, e = el.selectionEnd == null ? s : el.selectionEnd;
    if (s === e && s > 0) s--;
    el.value = el.value.slice(0, s) + el.value.slice(e);
    try { el.setSelectionRange(s, s); } catch (x) {}
    el.focus();
  }
  document.addEventListener('keydown', function (e) {
    if (/INPUT|SELECT|TEXTAREA/.test(document.activeElement.tagName) || e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.key === '/') { e.preventDefault(); hInp.focus(); }
    else if (/^[012]$/.test(e.key) && !document.querySelector('.modal:not([hidden])')) { jokerSec(+e.key); if (son) ara(false); }
  });

  // ---------- raf (yazdığın harfler puanlı taş olarak) ----------
  function rafCiz() {
    var r = KB.harf(hInp.value), el = $('hraf');
    if (!r && !joker) { el.innerHTML = ''; return; }
    el.innerHTML = r.split('').map(function (c) { return '<i>' + KB.buyuk(c) + '<small>' + (KB.PUAN[c] || 0) + '</small></i>'; }).join('') +
      new Array(joker + 1).join('<i class="jk">*<small>0</small></i>');
  }

  // ---------- arama ----------
  $('form').addEventListener('submit', function (e) { e.preventDefault(); ara(true); });
  ySel.addEventListener('change', function () { if (son && KB.harf(tInp.value)) ara(false); });

  function ara(kaydir) {
    var harf = KB.harf(hInp.value), g = KB.harf(tInp.value), y = g ? ySel.value : 'i';
    if (!harf && !joker) { hata('Elindeki harfleri yaz', 'Örneğin: kalemit. Jokerin varsa üstten Tek jokerli ya da Çift jokerli seç.'); adresYaz(); return; }
    if (!sozluk) { bekleyen = true; $('res').hidden = false; $('resTitle').innerHTML = 'Sözlük yükleniyor…'; $('lens').innerHTML = ''; $('resBody').innerHTML = ''; return; }
    bekleyen = false;
    var raf = harf + new Array(joker + 1).join('*');
    var kaynak = y === 'b' ? sozluk.filter(function (w) { return w.lastIndexOf(g, 0) === 0; })
      : y === 's' ? sozluk.filter(function (w) { return w.length >= g.length && w.slice(-g.length) === g; }) : sozluk;
    var liste = KB.harflerle(kaynak, raf, { gecen: g });
    // Harf sayıları aynı kaldığı sürece tahtadaki parçanın hangi konumda sayıldığı sığmayı değiştirmez; gösterim için yerine taşı.
    if (y === 'b') liste.forEach(function (x) { x.g = 0; });
    if (y === 's') liste.forEach(function (x) { x.g = x.k.length - g.length; });
    liste.forEach(function (x) { x.hep = x.k.length - g.length === raf.length; });
    var ozet = '<b>' + esc(KB.buyuk(harf)) + '</b>' + (joker ? ' + ' + joker + ' joker' : '') +
      (g ? ' · ' + { b: 'başta', s: 'sonda', i: 'içinde' }[y] + ' <b>' + esc(KB.buyuk(g)) + '</b>' : '');
    son = { liste: liste, duz: KB.puanaGore(liste), gruplar: KB.grupla(liste), gl: g.length, raf: raf, ozet: ozet };
    secUz = 0; tumP = false;
    adresYaz();
    ciz();
    if (kaydir && liste.length && matchMedia('(max-width: 820px)').matches) $('res').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function hata(b, a) { son = null; $('res').hidden = false; $('resTitle').innerHTML = ''; $('lens').innerHTML = ''; $('sortB').hidden = true; $('resBody').innerHTML = '<div class="empty"><b>' + b + '</b>' + a + '</div>'; }
  function temizle() { son = null; $('res').hidden = true; rafCiz(); adresYaz(); }

  function adresYaz() {
    var p = [], K = function (v) { return encodeURIComponent(KB.aracKod(v)); }, h = KB.harf(hInp.value), t = KB.harf(tInp.value);
    if (h) p.push('h=' + K(h));
    if (joker) p.push('j=' + joker);
    if (t) { p.push('t=' + K(t)); if (ySel.value !== 'i') p.push('y=' + ySel.value); }
    try { history.replaceState(null, '', location.pathname + (p.length ? '?' + p.join('&') : '')); } catch (e) {}
  }

  // ---------- çizim ----------
  var anim = 0;
  function harfler(x, tas) { // kelimeyi harf harf: joker turuncu, tahtadan gelen mavi
    var j = {}, out = '', gb = x.g, ge = x.g >= 0 ? x.g + son.gl : -1;
    for (var i = 0; i < x.j.length; i++) j[x.j[i]] = 1;
    for (var n = 0; n < x.k.length; n++) {
      var c = x.k[n];
      if (tas) out += '<i' + (j[n] ? ' class="jk"' : n >= gb && n < ge ? ' class="mv"' : '') + '>' + KB.buyuk(c) + '</i>';
      else { if (n === gb) out += '<u>'; out += j[n] ? '<i>' + c + '</i>' : c; if (n === ge - 1) out += '</u>'; }
    }
    return out;
  }
  function kelimeHtml(x) {
    var st = anim < 48 ? ' style="--i:' + (anim++) + '"' : '';
    return '<li data-k="' + x.k + '"' + st + (x.hep ? ' class="hep" title="Elindeki bütün taşları kullanır"' : '') + ' tabindex="0">' + harfler(x, false) + O.rozet(x.p) + '</li>';
  }
  function ciz() {
    var l = son.liste;
    $('res').hidden = false;
    if (!l.length) {
      $('resTitle').innerHTML = ''; $('lens').innerHTML = ''; $('sortB').hidden = true;
      $('resBody').innerHTML = '<div class="empty"><b>Kelime bulunamadı</b>' + son.ozet + ' ile kurulan bir kelime yok. ' +
        (joker < 2 ? 'Bir joker eklemeyi' : 'Tahtadaki harfi değiştirmeyi') + ' ya da “Herhangi bir yerde” seçmeyi dene.</div>';
      return;
    }
    var en = son.duz[0];
    $('resTitle').innerHTML = sayi(l.length) + ' kelime <small>' + son.ozet + ' · en yüksek: ' + esc(KB.buyuk(en.k)) + ' ' + en.p + ' puan</small>';
    $('sortB').hidden = false;
    var b = '<button type="button" data-u="0" class="on">Tümü<small>' + sayi(l.length) + '</small></button>';
    son.gruplar.forEach(function (g) { b += '<button type="button" data-u="' + g.uzunluk + '">' + g.uzunluk + ' harf<small>' + sayi(g.liste.length) + '</small></button>'; });
    $('lens').innerHTML = son.gruplar.length > 1 ? b : '';
    govde();
  }
  function enler(l) {
    return '<div class="kh-en">' + l.slice(0, 3).map(function (x, i) {
      return '<button type="button" data-g="' + x.k + '"><small>' + (i + 1) + '. en yüksek puan' + (x.hep ? ' · bütün taşlar' : '') + '</small>' +
        '<div class="tiles" aria-label="' + esc(KB.buyuk(x.k)) + '">' + harfler(x, true) + '</div><span class="p">' + x.p + '<em>puan · ' + x.k.length + ' harf</em></span></button>';
    }).join('') + '</div>';
  }
  function govde() {
    var h = '', duz = secUz ? son.duz.filter(function (x) { return x.k.length === secUz; }) : son.duz;
    anim = 0;
    if (duz.length > 3) h += enler(duz);
    if (sira === 'puan') {
      var lim = tumP ? duz.length : Math.min(duz.length, SINIR);
      h += '<div class="grp"><h3>Puana göre, yüksekten düşüğe <small>' + sayi(duz.length) + '</small></h3><ul class="ws">';
      for (var n = 0; n < lim; n++) h += kelimeHtml(duz[n]);
      h += '</ul>' + (lim < duz.length ? '<button type="button" class="more" data-tump="1">Tüm ' + sayi(duz.length) + ' kelimeyi göster →</button>' : '') + '</div>';
    } else {
      son.gruplar.forEach(function (g) {
        if (secUz && g.uzunluk !== secUz) return;
        var lim2 = secUz ? g.liste.length : Math.min(g.liste.length, SINIR);
        h += '<div class="grp"><h3>' + g.uzunluk + ' harfli <small>' + sayi(g.liste.length) + '</small></h3><ul class="ws">';
        for (var i = 0; i < lim2; i++) h += kelimeHtml(g.liste[i]);
        h += '</ul>' + (lim2 < g.liste.length ? '<button type="button" class="more" data-tum="' + g.uzunluk + '">Tüm ' + sayi(g.liste.length) + ' kelimeyi göster →</button>' : '') + '</div>';
      });
    }
    $('resBody').innerHTML = h;
  }
  function uzSec(u) {
    secUz = u;
    [].forEach.call($('lens').children, function (x) { x.classList.toggle('on', +x.getAttribute('data-u') === secUz); });
    govde();
  }
  $('lens').addEventListener('click', function (e) { var b = e.target.closest('button'); if (b) uzSec(+b.getAttribute('data-u')); });
  $('resBody').addEventListener('click', function (e) {
    var g = e.target.closest('[data-g]'); if (g) { O.goster(g.getAttribute('data-g')); return; }
    if (e.target.closest('[data-tump]')) { tumP = true; govde(); return; }
    var b = e.target.closest('[data-tum]'); if (b) { uzSec(+b.getAttribute('data-tum')); $('res').scrollIntoView({ block: 'start' }); }
  });
  function siraSec(s) {
    sira = s === 'uz' ? 'uz' : 'puan';
    [].forEach.call($('sortB').querySelectorAll('button[data-s]'), function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-s') === sira); });
  }
  $('sortB').addEventListener('click', function (e) {
    var b = e.target.closest('button[data-s]'); if (!b) return;
    siraSec(b.getAttribute('data-s')); try { localStorage.setItem('kh_sira', sira); } catch (x) {}
    if (son && son.liste.length) govde();
  });
  try { siraSec(localStorage.getItem('kh_sira')); } catch (e) {}

  // ---------- örnekler ----------
  document.addEventListener('click', function (e) {
    var a = e.target.closest('[data-ornek]'); if (!a) return;
    e.preventDefault(); adrestenAc(new URLSearchParams(a.getAttribute('data-ornek'))); ara(true);
  });

  // ---------- kontroller sekmesi ----------
  [['cTabDesk', 'ctlDesk'], ['cTabMob', 'ctlMob']].forEach(function (p, i, all) {
    $(p[0]).onclick = function () { all.forEach(function (q) { $(q[0]).setAttribute('aria-selected', q === p); $(q[1]).hidden = q !== p; }); };
  });
  if (matchMedia('(pointer: coarse)').matches) $('cTabMob').click();

  // ---------- başlangıç ----------
  function coz(v) { return v == null ? '' : KB.aracCoz(v); }
  function adrestenAc(p) {
    hInp.value = KB.harf(coz(p.get('h'))); tInp.value = KB.harf(coz(p.get('t')));
    ySel.value = /^[bsi]$/.test(p.get('y') || '') ? p.get('y') : 'i';
    jokerSec(+p.get('j') || 0);
  }
  var ilk = new URLSearchParams(location.search);
  adrestenAc(ilk);
  if (ilk.get('h') || ilk.get('j')) ara(false);
})();
