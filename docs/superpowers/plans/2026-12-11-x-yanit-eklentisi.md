# X Yanıt Yardımcısı Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** x.com'daki her gönderiye "✨ Yanıt" düğmesi ekleyen, Sedat'ın üslubuyla 3 yanıt taslağı yazıp seçileni yanıt kutusuna koyan Chrome eklentisi.

**Architecture:** Manifest V3. Saf mantık `motor.js` (UMD, `window.XYanit` / `module.exports`) içinde ve Node testli. İçerik betiği (`icerik.js`) X DOM'una düğme ve açılır pencere ekler, gönderiyi okur, arka plana mesaj atar. Service worker (`arkaplan.js`) API'yi `fetch` ile çağırır. Ayarlar sayfası `chrome.storage.local`'a yazar.

**Tech Stack:** Vanilla JS, Chrome MV3, Claude Messages API (ham HTTP), OpenAI Chat Completions (ham HTTP), `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-11-x-yanit-eklentisi-design.md`

## Global Constraints

- Klasör `tools/x-yanit/` (siteye yüklenmez). Harici paket, derleme yok. Değişken adları ASCII.
- Arayüz Türkçe. Ad olarak yalnızca "Sedat Okutan".
- Asla otomatik gönderme/beğenme/takip yok; eklenti yalnızca tıklamayla çalışır, X'in "Yanıtla" düğmesine kendisi basmaz.
- API anahtarı yalnızca `chrome.storage.local`; depoda, günlükte, hata mesajında görünmez.
- Claude: `POST https://api.anthropic.com/v1/messages`, başlıklar `x-api-key`, `anthropic-version: 2026-10-21`, `anthropic-dangerous-direct-browser-access: true`, `content-type: application/json`; varsayılan model `claude-opus-5-5`, `output_config: {effort: "low", format: {type: "json_schema", schema}}`, `thinking` gönderilmez, `temperature` gönderilmez, `max_tokens: 2000`. Görsel bloğu `{"type":"image","source":{"type":"url","url":U}}`.
- OpenAI: `POST https://api.openai.com/v1/chat/completions`, `Authorization: Bearer`, varsayılan model `gpt-5-mini` (ayardan değişir), `response_format: {type: "json_object"}`, görsel `{"type":"image_url","image_url":{"url":U}}`.
- Yanıt kuralları (istemde, kelimesi kelimesine): en çok 280 karakter, hedef 80–200; gönderiye özgü ve somut; hashtag yok; bağlantı yok; emoji en çok 1; "Great post", "This!", "So true", "Love this" gibi kalıplarla başlama; yazarı övmeyle başlama; proje adı yalnızca doğrudan ilgiliyse; sayı uydurma, `[...]` yer tutucularını asla yazma; üç taslak üç farklı açıdan: `experience` (kendi deneyiminden), `addition` (işe yarar ekleme/ipucu), `question` (düşündüren soru).
- Dil: `auto` = gönderinin dili; `en` / `tr` = o dil.

## Review Focus

- Metni olmayan, yalnızca görsel içeren gönderi: düğme çalışır, istem "gönderi metni yok, görsele bak" der, görsel yoksa düğme "Bu gönderide okunacak bir şey yok" der.
- Modelin JSON'u kod bloğu içinde ya da önünde/arkasında metinle döndürmesi: ayrıştırıcı yine 3 taslağı çıkarır; hiç JSON yoksa düz metni tek taslak sayar.
- 280 sınırı: X bağlantıları 23, emojileri 2 sayar; `uzunluk()` bunu yaklaşık hesaplar, 280'i aşan taslak kırmızı işaretlenir ama kullanılabilir.
- API hataları (401 anahtar yanlış, 429 sınır, 529/500 yoğunluk, ağ yok, anahtar girilmemiş): açılır pencerede Türkçe tek satır, anahtar hiçbir zaman yazılmaz.
- X DOM'u değişirse (eylem çubuğu bulunamaz): düğme eklenmez, sayfa bozulmaz, konsola tek uyarı.

---

### Task 1: Motor (`motor.js`) ve testleri

**Files:**
- Create: `tools/x-yanit/motor.js`
- Test: `tests/x-yanit.test.mjs`

**Interfaces:**
- Produces (hepsi `XYanit` nesnesinde):
  - `VARSAYILAN_PROFIL: string` — Sedat Okutan, İzmir, bağımsız geliştirici; projeler ve tek satırları: ProofEarn (doğrulanmış gelirli işletme dizini ve pazarı), LaunchShots (ücretsiz App Store/Google Play ekran görüntüsü aracı, 25 dil, doğrulanmış $255/ay), Plan Your Layout (tarayıcıda kat planı, 3D), Kelimeler (Türkçe online kelime oyunu, Android 4.8), kitaplar.org, sebze.net, okutan.org tarayıcı oyunları; Google Play'de 8 uygulama; `[takipçi sayısı?]` gibi bilinmeyenler yer tutucu; üslup: kısa, samimi, dürüst, teknik ayrıntıyı sever.
  - `istemKur({gonderi:{metin:string, yazar:string, alinti?:string, ust?:string, gorselSayisi:number}, profil:string, ornekler:string[], dil:'auto'|'en'|'tr', yonlendirme?:string}) -> {system:string, user:string}`
  - `SEMA: object` — `{type:'object', properties:{replies:{type:'array', items:{type:'object', properties:{angle:{type:'string', enum:['experience','addition','question']}, text:{type:'string'}}, required:['angle','text'], additionalProperties:false}}}, required:['replies'], additionalProperties:false}`
  - `claudeGovde({model, istem:{system,user}, gorseller:string[]}) -> object` (Global Constraints'teki gövde; görseller kullanıcı içeriğinde metinden önce, en çok 2)
  - `openaiGovde({model, istem, gorseller}) -> object`
  - `claudeMetni(cevapJson) -> string` (ilk `type:'text'` bloğu; `stop_reason==='refusal'` ise `Error('reddedildi')`)
  - `openaiMetni(cevapJson) -> string`
  - `yanitAyikla(metin:string) -> Array<{aci:string, metin:string, uzunluk:number, uzun:boolean}>`
  - `uzunluk(metin:string) -> number` (URL = 23; `\p{Extended_Pictographic}` = 2; diğer kod noktası = 1)
  - `ornekEkle(liste:string[], metin:string) -> string[]` (başa ekler, aynısı varsa önce çıkarır, boş metni yok sayar, en çok 200)
  - `hataMesaji(durum:number|null, govde?:string) -> string` (401/403 → "API anahtarı geçersiz", 429 → "Çok sık istek; biraz bekle", 500/529 → "Yapay zekâ şu an yoğun, tekrar dene", null → "İnternet bağlantısı yok", diğer → "Hata: <durum>")

- [ ] **Step 1: Write the failing tests** (`tests/x-yanit.test.mjs`, `createRequire` ile `motor.js`'i yükle)

```js
test('istem dili ve kuralları içerir', () => {
  const p = X.istemKur({gonderi:{metin:'Shipped v2 today', yazar:'@a', gorselSayisi:0}, profil:'P', ornekler:['ex1'], dil:'tr'});
  assert.match(p.system, /280/); assert.match(p.system, /hashtag/i); assert.match(p.user, /Shipped v2 today/);
  assert.match(p.system + p.user, /Turkish|Türkçe/); assert.match(p.system, /ex1/); assert.match(p.system, /P/);
});
test('metinsiz gönderi görsele yönlendirir', () => {
  const p = X.istemKur({gonderi:{metin:'', yazar:'@a', gorselSayisi:2}, profil:'P', ornekler:[], dil:'auto'});
  assert.match(p.user, /no text|metin yok/i);
});
test('claude gövdesi', () => {
  const g = X.claudeGovde({model:'claude-opus-5-5', istem:{system:'S', user:'U'}, gorseller:['https://pbs.twimg.com/a.jpg','b','c']});
  assert.equal(g.model, 'claude-opus-5-5'); assert.equal(g.output_config.effort, 'low');
  assert.equal(g.output_config.format.type, 'json_schema'); assert.equal(g.thinking, undefined); assert.equal(g.temperature, undefined);
  const c = g.messages[0].content; assert.equal(c.filter(b => b.type === 'image').length, 2);
  assert.deepEqual(c[0], {type:'image', source:{type:'url', url:'https://pbs.twimg.com/a.jpg'}}); assert.equal(c.at(-1).type, 'text');
});
test('ayrıştırıcı kod bloğunu ve gevezeliği tolere eder', () => {
  const r = X.yanitAyikla('Here:\n```json\n{"replies":[{"angle":"question","text":"Why?"},{"angle":"addition","text":"Try X"},{"angle":"experience","text":"Same here"}]}\n```');
  assert.equal(r.length, 3); assert.equal(r[0].metin, 'Why?');
  assert.deepEqual(X.yanitAyikla('just text').map(x => x.metin), ['just text']);
});
test('uzunluk X gibi sayar', () => {
  assert.equal(X.uzunluk('a https://example.com/very/long/path'), 25);
  assert.equal(X.uzunluk('ok 🚀'), 5);
  assert.equal(X.yanitAyikla(JSON.stringify({replies:[{angle:'addition', text:'x'.repeat(281)}]}))[0].uzun, true);
});
test('örnek listesi', () => {
  let l = []; for (let i = 0; i < 205; i++) l = X.ornekEkle(l, 'm' + i);
  assert.equal(l.length, 200); assert.equal(l[0], 'm204');
  assert.deepEqual(X.ornekEkle(['a','b'], 'b'), ['b','a']); assert.deepEqual(X.ornekEkle(['a'], '  '), ['a']);
});
test('claude reddi ve hata mesajları', () => {
  assert.throws(() => X.claudeMetni({stop_reason:'refusal', content:[]}), /reddedildi/);
  assert.equal(X.claudeMetni({stop_reason:'end_turn', content:[{type:'thinking', thinking:''},{type:'text', text:'T'}]}), 'T');
  assert.equal(X.hataMesaji(401), 'API anahtarı geçersiz'); assert.equal(X.hataMesaji(null), 'İnternet bağlantısı yok');
});
test('varsayılan profil uydurma sayı içermez ve adı doğru', () => {
  assert.match(X.VARSAYILAN_PROFIL, /Sedat Okutan/); assert.doesNotMatch(X.VARSAYILAN_PROFIL, /Hüsnü|Husnu/i);
});
```

- [ ] **Step 2:** `node --test tests/x-yanit.test.mjs` → FAIL (modül yok)
- [ ] **Step 3:** `motor.js`'i yukarıdaki imzalarla yaz. `yanitAyikla`: önce `JSON.parse`, olmazsa ilk `{`…son `}` arası, olmazsa düz metin tek taslak. Sistem istemi İngilizce yazılır (model için), Global Constraints'teki kurallar + profil + "Examples of how Sedat actually writes:" altında `ornekler.slice(0,8)`.
- [ ] **Step 4:** `node --test tests/x-yanit.test.mjs` → PASS
- [ ] **Step 5:** Commit `X yanıt eklentisi: motor ve testler`

### Task 2: Arka plan, manifest, ayarlar

**Files:**
- Create: `tools/x-yanit/manifest.json`, `tools/x-yanit/arkaplan.js`, `tools/x-yanit/ayarlar.html`, `tools/x-yanit/ayarlar.js`, `tools/x-yanit/simge-128.png`

**Interfaces:**
- Consumes: Task 1'in `XYanit` işlevleri (`importScripts('motor.js')`).
- Produces: `chrome.runtime.sendMessage({tur:'taslak', gonderi, gorseller:string[], dil, yonlendirme})` → `{ok:true, taslaklar:Array<{aci,metin,uzunluk,uzun}>}` ya da `{ok:false, hata:string}`; `{tur:'kaydet', metin}` → `{ok:true}` (örnek listesine ekler).
- Depolama anahtarları (`chrome.storage.local`): `saglayici` ('claude'|'openai'), `anahtar_claude`, `anahtar_openai`, `model_claude`, `model_openai`, `dil` ('auto'|'en'|'tr'), `profil`, `ornekler` (string[]).

- [ ] **Step 1:** `manifest.json`: MV3, ad "X Yanıt Yardımcısı", `permissions:["storage"]`, `host_permissions:["https://api.anthropic.com/*","https://api.openai.com/*"]`, `background.service_worker:"arkaplan.js"`, `content_scripts` `matches:["https://x.com/*"]` → `motor.js`, `icerik.js`, `icerik.css`; `options_page:"ayarlar.html"`. Simge headless Chrome ile canvas'tan (turuncu `#ff5a1f` zemin, beyaz ✨ benzeri yıldız çizimi).
- [ ] **Step 2:** `arkaplan.js`: mesajı al, ayarları oku, anahtar yoksa `{ok:false, hata:'Önce ayarlardan API anahtarını gir'}`; `fetch` ağ hatasında `hataMesaji(null)`, `!res.ok` ise `hataMesaji(res.status)`; yanıtı `claudeMetni`/`openaiMetni` → `yanitAyikla`. Hata durumunda konsola anahtar içermeyen kısa kayıt.
- [ ] **Step 3:** `ayarlar.html/js`: sağlayıcı seçimi, iki anahtar alanı (`type=password`, "Göster" düğmesi), iki model alanı (boşsa varsayılan), varsayılan dil (Oto/EN/TR), profil `textarea` (boşsa `VARSAYILAN_PROFIL` ile dolu), kayıtlı örnek sayısı + "Örnekleri sil", "Kaydet" ve "Bağlantıyı dene" (tek küçük istek: `{tur:'taslak'}` sahte gönderi "Testing my new side project" ile; sonucu gösterir).
- [ ] **Step 4:** Doğrulama: Chrome'da `chrome://extensions` → Paketlenmemiş yükle → hata yok; ayarlar sayfası açılır, kaydet → yeniden aç → değerler duruyor. (Bağlantı denemesi anahtar gerektirir; anahtarı Sedat girer.)
- [ ] **Step 5:** Commit `X yanıt eklentisi: arka plan, manifest, ayarlar`

### Task 3: İçerik betiği (düğme, açılır pencere, yanıt kutusuna yazma, gönderileni kaydetme)

**Files:**
- Create: `tools/x-yanit/icerik.js`, `tools/x-yanit/icerik.css`, `tools/x-yanit/README.md`

**Interfaces:**
- Consumes: Task 2'nin mesajları; `XYanit.uzunluk`.

- [ ] **Step 1:** `MutationObserver` ile her `article[data-testid="tweet"]` için bir kez (`data-xy` işareti) eylem çubuğuna (`[role="group"]`) "✨" düğmesi ekle; bulunamazsa atla (konsola tek uyarı, sayfa başına bir kez).
- [ ] **Step 2:** Gönderiyi oku: `[data-testid="tweetText"]` (ilki gönderi, içteki alıntı `div[role="link"] [data-testid="tweetText"]` → `alinti`), yazar `[data-testid="User-Name"]` içindeki `@…`, görseller `[data-testid="tweetPhoto"] img` → `src`'de `name=` parametresini `small` yap, en çok 2; gönderi sayfasındaysa (`/status/`) üstteki ilk article metni → `ust`.
- [ ] **Step 3:** Açılır pencere (düğmenin altında, X'in koyu/açık temasına göre `prefers-color-scheme` ve `body` arka plan renginden): `Oto · EN · TR` düğmeleri (son seçim `dil`'e yazılır), yükleniyor göstergesi, 3 taslak kartı (açı etiketi Türkçe: Deneyim / Ekleme / Soru; karakter sayacı, >280 kırmızı), "Kullan" düğmeleri, "Yeniden yaz" + yönlendirme girişi, hata satırı. Esc ve dışarı tıklama kapatır.
- [ ] **Step 4:** "Kullan": gönderinin `[data-testid="reply"]` düğmesine tıkla, `[data-testid="tweetTextarea_0"]` belirene kadar bekle (en çok 3 sn), odakla, `document.execCommand('insertText', false, metin)`; "Yanıtla" etkinleşmezse metni panoya kopyalayıp "Metin panoya kopyalandı, yapıştır" göster.
- [ ] **Step 5:** Gönderileni kaydet: belge düzeyinde yakalama aşamasında `click` dinle; hedef `[data-testid="tweetButton"]` ya da `tweetButtonInline` ise ve o an düzenleyicide eklentinin yazdığı bir taslak varsa, düzenleyici metnini `{tur:'kaydet'}` ile gönder. Olayı engelleme, değiştirme.
- [ ] **Step 6:** `README.md` (Türkçe): kurulum (paketlenmemiş yükle), anahtar nereden alınır, ayarlar, maliyet notu, gizlilik (anahtar yalnızca bu tarayıcıda).
- [ ] **Step 7:** Canlı doğrulama — Sedat'ın onayıyla ve yalnızca şu sınırla: x.com'da bir gönderide ✨ → taslaklar gelir → "Kullan" → metin yanıt kutusunda, "Yanıtla" etkin görünür → **"Yanıtla"ya basma**, metni sil, kutuyu kapat. Onay yoksa bu adımı Sedat elle yapar.
- [ ] **Step 8:** Commit `X yanıt eklentisi: içerik betiği ve kurulum notları`
