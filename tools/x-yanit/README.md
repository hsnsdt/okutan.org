# X Yanıt Yardımcısı

x.com'daki her gönderinin altına bir **✨** düğmesi ekler. Basınca gönderiyi (görselleri, alıntıyı ve görünüyorsa üstteki konu gönderisini de) okur, senin üslubunla üç farklı açıdan yanıt taslağı yazar: **Deneyim**, **Ekleme**, **Soru**. "Kullan"a basınca taslak X'in yanıt kutusuna yazılır; düzeltip **sen** gönderirsin. Eklenti hiçbir şeyi kendiliğinden göndermez, beğenmez, takip etmez.

## Kurulum

1. Chrome'da `chrome://extensions` adresini aç.
2. Sağ üstten **Geliştirici modu**nu aç.
3. **Paketlenmemiş öğe yükle** → bu klasörü seç: `C:\Projelerim\OkutanWebSite\tools\x-yanit`
4. Eklentinin simgesine (turuncu konuşma balonu) bas: ayarlar açılır.
5. Sağlayıcıyı seç, API anahtarını yapıştır, **Kaydet**, sonra **Bağlantıyı dene**.
6. x.com'u yenile; gönderilerin altındaki eylem satırında ✨ görünür.

Kodda değişiklik olursa `chrome://extensions` sayfasında eklentinin ↻ (yenile) düğmesine bas ve x.com'u yenile.

## Ayarlar

- **Sağlayıcı ve model:** Claude (varsayılan `claude-opus-5-5`) ya da OpenAI (varsayılan `gpt-5-mini`). Daha ucuz Claude için `claude-sonnet-5-5` ya da `claude-haiku-5-5` yaz.
- **Yanıt dili:** Oto (gönderinin dili), EN ya da TR. Açılır pencerede de değişir, son seçim hatırlanır.
- **Beni tanı:** Kim olduğun, projelerin, nasıl konuştuğun. Köşeli parantezli yer tutucuları doldur ya da sil; yapay zekâ bunları yazmaz ve sayı uydurmaz.
- **Üslup örnekleri:** Taslağı düzeltip X'te "Yanıtla"ya bastığında son hâli kaydedilir; son 8'i her istekte örnek olarak gider, yanıtlar zamanla sana benzer.

## Maliyet

Claude Opus 5.5 ile bir tıklama kabaca 1,5–2 cent (görselli gönderide biraz daha). Sonnet ya da Haiku daha ucuzdur.

## Gizlilik

API anahtarı yalnızca bu tarayıcının eklenti deposunda durur ve yalnızca seçtiğin sağlayıcıya gider. Gönderi metni ve görsel adresi taslak yazmak için o sağlayıcıya gönderilir. Başka hiçbir yere veri gitmez.

## Geliştirme

Mantık `motor.js` içinde; testler: `node --test tests/x-yanit.test.mjs`. Bu klasör siteye yüklenmez.
