# X Yanıt Yardımcısı (Chrome eklentisi): tasarım

Tarih: 2026-12-11 · Sahibi: Sedat Okutan

## Neden
Sedat, @sedat_okutan hesabında 2–3 bin gerçek takipçiden oluşan bir bağımsız geliştirici ("indie & dev") ağı kurmak istiyor; yeni proje çıktığında bu ağ ilk itkiyi veriyor. Bu çevrede büyüme en çok başkalarının gönderilerine yazılan iyi yanıtlarla oluyor. Bugün bunu elle yapıyor: X'te "indie & dev" listesini açıyor, gönderiyi ChatGPT'ye kopyalıyor, yorum yazdırıyor, X'e yapıştırıp yayınlıyor. Eklenti aradaki kopyala-yapıştır döngüsünü kaldırır; okuma ve gönderme yine onda.

## Hedefler
- x.com'daki her gönderinin altında "✨ Yanıt" düğmesi (liste, ana akış, gönderi sayfası; nerede gönderi varsa).
- Basınca gönderiyi (metin, yazar, görünüyorsa alıntılanan gönderi ve üstteki konu gönderisi) okuyup **3 farklı açıdan** yanıt taslağı üretir: kendi deneyiminden bir gözlem, işe yarar bir ekleme/ipucu, düşündüren bir soru.
- Seçilen taslak X'in yanıt kutusuna yazılır; Sedat düzeltir ve **kendisi** gönderir.
- **Yanıt dili seçimi** (Sedat istedi): açılır pencerede `Oto · EN · TR` düğmeleri. Oto = gönderinin dili; EN/TR taslakları o dilde yazdırır. Son seçim hatırlanır; ayarlarda varsayılan seçilir.
- "Yeniden yaz" ve tek satırlık yönlendirme alanı ("daha kısa", "esprili", "Türkçe").
- "Beni tanı" ayarı: kim olduğu, projeleri ve gerçek sayıları, nasıl konuştuğu. Ön doldurulmuş gelir, Sedat düzenler.
- Kullanılan son taslaklar yerelde saklanır; son 8'i üslup örneği olarak isteme eklenir (yanıtlar zamanla ona benzesin).

## Hedef dışı
- Otomatik gönderme, beğenme, takip etme, DM. Arka planda tarama. Sunucu tarafı, X API'si. Telefon.

## Olmaması gerekenler (çalışsa bile başarısızlık sayılır)
- Yapay zekâ kokan yanıtlar: "Great post!", "This! 🔥", tire ve ünlem yığını, hashtag, gereksiz emoji, her yanıtta proje reklamı.
- Hesabın işaretlenmesine yol açacak her davranış (otomatik etkileşim yok; düğme yalnızca tıklamayla çalışır).
- API anahtarının sızması: anahtar yalnızca `chrome.storage.local`'da, depoya ve sohbete girmez; Sedat ayarlar sayfasına kendisi yapıştırır.

## Kısıtlar
- Chrome, Manifest V3, harici paket ve derleme yok (sitenin genel kuralı: vanilla JS).
- Konum: `tools/x-yanit/` (tools/ siteye yüklenmez). "Paketlenmemiş uzantı yükle" ile kurulur.
- Arayüz dili Türkçe; yanıt dili gönderinin dilini izler (çoğunlukla İngilizce).
- Proje kuralı: mantık arayüzden ayrı. İstem kurucu, yanıt ayrıştırıcı ve gönderi metni temizleyici `tools/x-yanit/motor.js` (UMD) içinde, `tests/x-yanit.test.mjs` ile `node --test`.
- Ad olarak yalnızca "Sedat Okutan".

## Yaklaşımlar
- **A) Chrome eklentisi (seçildi).** Sedat'ın bugünkü alışkanlığına oturuyor (listeyi zaten tarayıcıda okuyor), ücretsiz (yalnızca yapay zekâ çağrısı), en hızlı kurulan. Eksisi: yalnızca bilgisayarda.
- B) Sunucu + Telegram: cPanel cron'u listeyi X API'siyle okuyup taslakları Telegram'a yollar. Telefonda çalışır ama X API'si ücretli ve taslaklar bayatlayabilir. Reddedildi.
- C) İkisi: önce A, gerekirse sonra B.

## Verilen kararlar
- Yapay zekâ sağlayıcısı ayardan seçilir: **Claude** (varsayılan model `claude-opus-5-5`, `output_config.effort: "low"`) ya da **OpenAI**. Çağrı arka plan service worker'ından ham `fetch` ile (derleme adımı olmadığı için SDK paketlenemez); Anthropic başlıkları `x-api-key`, `anthropic-version: 2026-10-21`, `anthropic-dangerous-direct-browser-access: true`. Claude'da JSON için `output_config.format` (`json_schema`, her nesnede `additionalProperties:false`); görseller `{"type":"image","source":{"type":"url","url":…}}`. Model adı ayarda değiştirilebilir (daha ucuz için `claude-sonnet-5-5` ya da `claude-haiku-5-5` yazılabilir). *(Benim kararım: Sedat bugün ChatGPT kullanıyor, ikisini de destekleyelim.)*
- Yanıt kuralları istemde sabit: en çok 280 karakter (varsayılan hedef 80–200), gönderiye özgü ve somut, hashtag yok, bağlantı yok, proje adı yalnızca doğrudan ilgiliyse, gönderinin dilinde, yazara övgüyle başlama.
- Model çıktısı JSON (`{"replies":[{"angle":"...","text":"..."}]}`); ayrıştırıcı bozuk/kod bloğu içindeki JSON'u da tolere eder, 280'i aşanı işaretler.

- **Üslup örnekleri (benim kararım):** saklanan metin, Sedat'ın düzeltip gönderdiği son hâl. X'in yanıt gönder düğmesine (`[data-testid="tweetButton"]`, yanıt penceresi içindeki) tıklandığı anda düzenleyicideki metin okunur ve kaydedilir; okunamazsa seçilen taslak kaydedilir. Eklenti yalnızca okur, tıklamayı engellemez ya da değiştirmez.
- **"Beni tanı" ön dolumu (benim kararım):** yalnızca kendi sitesinde ve ProofEarn'de herkese açık olan bilgiler (proje listesi ve tek satırlık tanımları, LaunchShots $255/ay doğrulanmış gelir, Kelimeler Android 4.8 puan, Google Play'de 8 uygulama, İzmir). Bilinmeyen sayılar boş yer tutucu (`[kullanıcı sayısı?]`) olarak kalır; model yer tutucuyu asla yanıta yazmaz, sayı uydurmaz.
- **Bağlam (benim kararım):** yalnızca ekranda görünen bağlam kullanılır; üst gönderi DOM'da yoksa ek istek atılmaz. Gönderideki görseller (en çok 2, X'in küçültülmüş `pbs.twimg.com` adresi) modele görsel olarak gider; iki sağlayıcı da destekler, tıklama başına maliyet birkaç kuruş artar.
- **Canlı deneme:** Sedat'ın onayına bağlı (aşağıda).

## Kurucuya bırakılanlar
- X DOM'unda düğmenin yeri ve seçiciler (`article[data-testid="tweet"]`, eylem çubuğu `[role="group"]`), MutationObserver ile yeni gönderilere ekleme.
- Taslağı yanıt kutusuna yazma yolu (yanıt düğmesine basıp açılan düzenleyiciye `execCommand('insertText')` ya da eşdeğeri; X'in Draft.js düzenleyicisi metni algılamalı, "Yanıtla" düğmesi etkinleşmeli).
- Açılır pencerenin görünümü (X'in açık/koyu temasına uyumlu, Nunito gerekmez; X'in kendi yazı tipi).
- Hata durumları (anahtar yok, ağ hatası, oran sınırı) için kısa Türkçe mesajlar.
