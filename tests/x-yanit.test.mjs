// X Yanıt Yardımcısı motor testleri: node --test tests/x-yanit.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const X = require('../tools/x-yanit/motor.js');

test('istem dili ve kuralları içerir', () => {
  const p = X.istemKur({ gonderi: { metin: 'Shipped v2 today', yazar: '@a', gorselSayisi: 0 }, profil: 'PROFIL-METNI', ornekler: ['ex1'], dil: 'tr' });
  assert.match(p.system, /280/);
  assert.match(p.system, /hashtag/i);
  assert.match(p.user, /Shipped v2 today/);
  assert.match(p.system + p.user, /Turkish/);
  assert.match(p.system, /ex1/);
  assert.match(p.system, /PROFIL-METNI/);
});

test('oto dil gönderinin dilini ister, en İngilizce ister', () => {
  const g = { metin: 'x', yazar: '@a', gorselSayisi: 0 };
  assert.match(X.istemKur({ gonderi: g, profil: '', ornekler: [], dil: 'auto' }).user, /same language as the post/i);
  assert.match(X.istemKur({ gonderi: g, profil: '', ornekler: [], dil: 'en' }).user, /English/);
});

test('yönlendirme, alıntı ve üst gönderi isteme girer', () => {
  const p = X.istemKur({ gonderi: { metin: 'm', yazar: '@a', alinti: 'QUOTED', ust: 'PARENT', gorselSayisi: 0 }, profil: '', ornekler: [], dil: 'auto', yonlendirme: 'daha kısa' });
  assert.match(p.user, /QUOTED/);
  assert.match(p.user, /PARENT/);
  assert.match(p.user, /daha kısa/);
});

test('örnekler en çok 8 tane girer', () => {
  const ornekler = Array.from({ length: 12 }, (_, i) => 'ornek' + i);
  const p = X.istemKur({ gonderi: { metin: 'm', yazar: '@a', gorselSayisi: 0 }, profil: '', ornekler, dil: 'auto' });
  assert.match(p.system, /ornek7/);
  assert.doesNotMatch(p.system, /ornek8/);
});

test('metinsiz gönderi görsele yönlendirir', () => {
  const p = X.istemKur({ gonderi: { metin: '', yazar: '@a', gorselSayisi: 2 }, profil: 'P', ornekler: [], dil: 'auto' });
  assert.match(p.user, /no text/i);
});

test('claude gövdesi', () => {
  const g = X.claudeGovde({ model: 'claude-opus-5-5', istem: { system: 'S', user: 'U' }, gorseller: ['https://pbs.twimg.com/a.jpg', 'b', 'c'] });
  assert.equal(g.model, 'claude-opus-5-5');
  assert.equal(g.max_tokens, 2000);
  assert.equal(g.system, 'S');
  assert.equal(g.output_config.effort, 'low');
  assert.equal(g.output_config.format.type, 'json_schema');
  assert.deepEqual(g.output_config.format.schema, X.SEMA);
  assert.equal(g.thinking, undefined);
  assert.equal(g.temperature, undefined);
  const c = g.messages[0].content;
  assert.equal(c.filter(b => b.type === 'image').length, 2);
  assert.deepEqual(c[0], { type: 'image', source: { type: 'url', url: 'https://pbs.twimg.com/a.jpg' } });
  assert.deepEqual(c.at(-1), { type: 'text', text: 'U' });
});

test('şemanın her nesnesinde additionalProperties false', () => {
  assert.equal(X.SEMA.additionalProperties, false);
  assert.equal(X.SEMA.properties.replies.items.additionalProperties, false);
  assert.deepEqual(X.SEMA.properties.replies.items.properties.angle.enum, ['experience', 'addition', 'question']);
});

test('openai gövdesi', () => {
  const g = X.openaiGovde({ model: 'gpt-5-mini', istem: { system: 'S', user: 'U' }, gorseller: ['https://i/a.jpg'] });
  assert.equal(g.model, 'gpt-5-mini');
  assert.deepEqual(g.response_format, { type: 'json_object' });
  assert.deepEqual(g.messages[0], { role: 'system', content: 'S' });
  assert.deepEqual(g.messages[1].content[0], { type: 'image_url', image_url: { url: 'https://i/a.jpg' } });
  assert.deepEqual(g.messages[1].content.at(-1), { type: 'text', text: 'U' });
});

test('ayrıştırıcı kod bloğunu ve gevezeliği tolere eder', () => {
  const r = X.yanitAyikla('Here:\n```json\n{"replies":[{"angle":"question","text":"Why?"},{"angle":"addition","text":"Try X"},{"angle":"experience","text":"Same here"}]}\n```');
  assert.equal(r.length, 3);
  assert.equal(r[0].metin, 'Why?');
  assert.equal(r[0].aci, 'question');
  assert.deepEqual(X.yanitAyikla('just text').map(x => x.metin), ['just text']);
  assert.deepEqual(X.yanitAyikla('   '), []);
});

test('uzunluk X gibi sayar', () => {
  assert.equal(X.uzunluk('a https://example.com/very/long/path'), 25);
  assert.equal(X.uzunluk('ok 🚀'), 5);
  assert.equal(X.uzunluk('çğış'), 4);
  const r = X.yanitAyikla(JSON.stringify({ replies: [{ angle: 'addition', text: 'x'.repeat(281) }] }));
  assert.equal(r[0].uzun, true);
  assert.equal(r[0].uzunluk, 281);
});

test('örnek listesi', () => {
  let l = [];
  for (let i = 0; i < 205; i++) l = X.ornekEkle(l, 'm' + i);
  assert.equal(l.length, 200);
  assert.equal(l[0], 'm204');
  assert.deepEqual(X.ornekEkle(['a', 'b'], 'b'), ['b', 'a']);
  assert.deepEqual(X.ornekEkle(['a'], '  '), ['a']);
});

test('claude metni, ret ve openai metni', () => {
  assert.throws(() => X.claudeMetni({ stop_reason: 'refusal', content: [] }), /reddedildi/);
  assert.equal(X.claudeMetni({ stop_reason: 'end_turn', content: [{ type: 'thinking', thinking: '' }, { type: 'text', text: 'T' }] }), 'T');
  assert.equal(X.openaiMetni({ choices: [{ message: { content: 'O' } }] }), 'O');
});

test('hata mesajları', () => {
  assert.equal(X.hataMesaji(401), 'API anahtarı geçersiz');
  assert.equal(X.hataMesaji(403), 'API anahtarı geçersiz');
  assert.equal(X.hataMesaji(429), 'Çok sık istek; biraz bekle');
  assert.equal(X.hataMesaji(529), 'Yapay zekâ şu an yoğun, tekrar dene');
  assert.equal(X.hataMesaji(500), 'Yapay zekâ şu an yoğun, tekrar dene');
  assert.equal(X.hataMesaji(null), 'İnternet bağlantısı yok');
  assert.equal(X.hataMesaji(418), 'Hata: 418');
});

test('varsayılan profil adı doğru, yer tutucu taşır', () => {
  assert.match(X.VARSAYILAN_PROFIL, /Sedat Okutan/);
  assert.doesNotMatch(X.VARSAYILAN_PROFIL, /Hüsnü|Husnu/i);
  assert.match(X.VARSAYILAN_PROFIL, /ProofEarn/);
  assert.match(X.VARSAYILAN_PROFIL, /\[[^\]]+\?\]/);
});

test('sistem istemi yer tutucu yazmamayı söyler', () => {
  const p = X.istemKur({ gonderi: { metin: 'm', yazar: '@a', gorselSayisi: 0 }, profil: '', ornekler: [], dil: 'auto' });
  assert.match(p.system, /placeholder/i);
  assert.match(p.system, /Great post/);
});

test('ayarCoz varsayılanları doldurur', () => {
  const a = X.ayarCoz({});
  assert.equal(a.saglayici, 'claude');
  assert.equal(a.model, 'claude-opus-5-5');
  assert.equal(a.anahtar, '');
  assert.equal(a.dil, 'auto');
  assert.equal(a.profil, X.VARSAYILAN_PROFIL);
  assert.deepEqual(a.ornekler, []);
  const o = X.ayarCoz({ saglayici: 'openai', anahtar_openai: 'k', model_openai: '', dil: 'tr', profil: 'P', ornekler: ['x'] });
  assert.equal(o.model, 'gpt-5-mini');
  assert.equal(o.anahtar, 'k');
  assert.equal(o.dil, 'tr');
  assert.equal(o.profil, 'P');
  assert.equal(X.ayarCoz({ model_claude: ' claude-haiku-5-5 ' }).model, 'claude-haiku-5-5');
});

test('istekHazirla claude başlıkları ve adresi', () => {
  const ayar = X.ayarCoz({ anahtar_claude: 'KEY' });
  const r = X.istekHazirla(ayar, { gonderi: { metin: 'hi', yazar: '@a', gorselSayisi: 0 }, gorseller: [], dil: 'auto' });
  assert.equal(r.url, 'https://api.anthropic.com/v1/messages');
  assert.equal(r.headers['x-api-key'], 'KEY');
  assert.equal(r.headers['anthropic-version'], '2026-10-21');
  assert.equal(r.headers['anthropic-dangerous-direct-browser-access'], 'true');
  assert.equal(r.headers['content-type'], 'application/json');
  assert.equal(JSON.parse(r.body).model, 'claude-opus-5-5');
  assert.equal(r.metin, X.claudeMetni);
});

test('istekHazirla openai ve isteğin dili ayardan önce gelir', () => {
  const ayar = X.ayarCoz({ saglayici: 'openai', anahtar_openai: 'OK', dil: 'tr' });
  const r = X.istekHazirla(ayar, { gonderi: { metin: 'hi', yazar: '@a', gorselSayisi: 0 }, gorseller: [], dil: 'en' });
  assert.equal(r.url, 'https://api.openai.com/v1/chat/completions');
  assert.equal(r.headers.authorization, 'Bearer OK');
  assert.match(JSON.parse(r.body).messages[1].content.at(-1).text, /English/);
  assert.equal(r.metin, X.openaiMetni);
});

test('gorselKucult X görselini small boyuta çevirir, diğerine dokunmaz', () => {
  assert.equal(X.gorselKucult('https://pbs.twimg.com/media/AbC?format=jpg&name=900x900'), 'https://pbs.twimg.com/media/AbC?format=jpg&name=small');
  assert.equal(X.gorselKucult('https://pbs.twimg.com/media/AbC?format=png'), 'https://pbs.twimg.com/media/AbC?format=png&name=small');
  assert.equal(X.gorselKucult('https://pbs.twimg.com/profile_images/1/a.jpg'), null);
  assert.equal(X.gorselKucult('blob:https://x.com/123'), null);
});

test('token sınırında kesilen yanıt hata verir, ham JSON taslak olmaz', () => {
  assert.throws(() => X.claudeMetni({ stop_reason: 'max_tokens', content: [{ type: 'text', text: '{"replies":[{"angle":"exp' }] }), /kesildi/);
  assert.throws(() => X.openaiMetni({ choices: [{ finish_reason: 'length', message: { content: '{"rep' } }] }), /kesildi/);
});
