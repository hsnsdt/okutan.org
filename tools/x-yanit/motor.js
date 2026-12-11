// X Yanıt Yardımcısı: saf mantık (istem, istek gövdeleri, yanıt ayrıştırma).
// Tarayıcıda window.XYanit / self.XYanit, Node'da module.exports.
(function (kok, fabrika) {
  if (typeof module === 'object' && module.exports) module.exports = fabrika();
  else kok.XYanit = fabrika();
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  const VARSAYILAN_PROFIL = [
    'I am Sedat Okutan, an independent (solo) developer from İzmir, Türkiye. I build and run my own products, from idea to launch.',
    '',
    'My products:',
    '- ProofEarn (proofearn.com): directory and marketplace of real businesses whose revenue is verified straight from the payment provider with a read-only key. Founders list for free; businesses can be bought and sold through Escrow.com.',
    '- LaunchShots (launchshots.app): free App Store and Google Play screenshot maker in the browser. Device frames, 25 languages, store-ready ZIP. Verified revenue: about $255/month from optional supporter payments.',
    '- Plan Your Layout (planyourlayout.com): free floor plan editor in the browser, 2D drawing, one-click 3D walk-through, PDF/DXF export.',
    '- Kelimeler: Turkish online word game for iOS and Android (Android rating 4.8).',
    '- kitaplar.org (book community), sebze.net (vegetable gardening community), browser games on okutan.org.',
    '- 8 apps shipped on Google Play over the years.',
    '',
    'Numbers I have not filled in yet: [follower count?], [total users?]',
    '',
    'How I talk: short, friendly, honest, a bit nerdy. I like concrete technical details and real numbers. I share what worked and what failed. No hype, no buzzwords.'
  ].join('\n');

  const SEMA = {
    type: 'object',
    properties: {
      replies: {
        type: 'array',
        items: {
          type: 'object',
          properties: {
            angle: { type: 'string', enum: ['experience', 'addition', 'question'] },
            text: { type: 'string' }
          },
          required: ['angle', 'text'],
          additionalProperties: false
        }
      }
    },
    required: ['replies'],
    additionalProperties: false
  };

  const KURALLAR = [
    'Write replies to a post on X (Twitter) as the person described below.',
    'Rules for every reply:',
    '- At most 280 characters; aim for 80-200.',
    '- Specific to this post and concrete. React to what it actually says or shows.',
    '- No hashtags. No links. At most one emoji, usually none.',
    '- Never open with stock phrases like "Great post", "This!", "So true", "Love this", and never open by praising the author.',
    '- Mention one of my products only if it is directly relevant to the post; most replies should not mention any.',
    '- Never invent numbers or facts about me. Use only what the profile says. Never write a placeholder in square brackets.',
    '- Sound like a real person typing on a phone, not like an assistant.',
    'Write exactly three replies, each from a different angle:',
    '- "experience": something from my own experience building products.',
    '- "addition": a useful addition, tip or counterpoint.',
    '- "question": a thoughtful question that invites the author to answer.',
    'Return JSON: {"replies":[{"angle":"experience|addition|question","text":"..."}]}'
  ].join('\n');

  function istemKur({ gonderi, profil, ornekler, dil, yonlendirme }) {
    const ornek = (ornekler || []).slice(0, 8);
    let system = KURALLAR + '\n\nWho I am:\n' + (profil || '');
    if (ornek.length) system += '\n\nExamples of how I actually write replies:\n' + ornek.map(o => '- ' + o).join('\n');

    const satir = [];
    if (gonderi.ust) satir.push('Earlier post in the thread:\n' + gonderi.ust);
    satir.push('Post by ' + (gonderi.yazar || 'unknown') + ':\n' + (gonderi.metin && gonderi.metin.trim()
      ? gonderi.metin
      : '(The post has no text; look at the attached image' + (gonderi.gorselSayisi > 1 ? 's' : '') + '.)'));
    if (gonderi.alinti) satir.push('It quotes this post:\n' + gonderi.alinti);
    if (gonderi.gorselSayisi > 0) satir.push('The post has ' + gonderi.gorselSayisi + ' image(s), attached above.');
    satir.push(dil === 'tr' ? 'Write the replies in Turkish.'
      : dil === 'en' ? 'Write the replies in English.'
      : 'Write the replies in the same language as the post.');
    if (yonlendirme && yonlendirme.trim()) satir.push('Extra instruction from me: ' + yonlendirme.trim());
    return { system, user: satir.join('\n\n') };
  }

  function claudeGovde({ model, istem, gorseller }) {
    const icerik = (gorseller || []).slice(0, 2).map(url => ({ type: 'image', source: { type: 'url', url } }));
    icerik.push({ type: 'text', text: istem.user });
    return {
      model,
      max_tokens: 2000,
      system: istem.system,
      output_config: { effort: 'low', format: { type: 'json_schema', schema: SEMA } },
      messages: [{ role: 'user', content: icerik }]
    };
  }

  function openaiGovde({ model, istem, gorseller }) {
    const icerik = (gorseller || []).slice(0, 2).map(url => ({ type: 'image_url', image_url: { url } }));
    icerik.push({ type: 'text', text: istem.user });
    return {
      model,
      response_format: { type: 'json_object' },
      messages: [{ role: 'system', content: istem.system }, { role: 'user', content: icerik }]
    };
  }

  function claudeMetni(cevap) {
    if (cevap && cevap.stop_reason === 'refusal') throw new Error('reddedildi');
    if (cevap && cevap.stop_reason === 'max_tokens') throw new Error('kesildi');
    const blok = ((cevap && cevap.content) || []).find(b => b.type === 'text');
    return blok ? blok.text : '';
  }

  function openaiMetni(cevap) {
    const c = cevap && cevap.choices && cevap.choices[0];
    if (c && c.finish_reason === 'length') throw new Error('kesildi');
    return (c && c.message && c.message.content) || '';
  }

  const URL_RE = /https?:\/\/\S+/g;
  const RESIM_RE = /\p{Extended_Pictographic}/u;

  function uzunluk(metin) {
    let n = 0;
    const urlsiz = String(metin).replace(URL_RE, () => { n += 23; return ''; });
    for (const ch of urlsiz) n += RESIM_RE.test(ch) ? 2 : 1;
    return n;
  }

  function taslak(aci, metin) {
    const m = String(metin).trim();
    const u = uzunluk(m);
    return { aci, metin: m, uzunluk: u, uzun: u > 280 };
  }

  function jsonBul(metin) {
    try { return JSON.parse(metin); } catch (e) { /* devam */ }
    const a = metin.indexOf('{'), b = metin.lastIndexOf('}');
    if (a >= 0 && b > a) { try { return JSON.parse(metin.slice(a, b + 1)); } catch (e) { /* devam */ } }
    return null;
  }

  function yanitAyikla(metin) {
    const m = String(metin || '').trim();
    if (!m) return [];
    const j = jsonBul(m);
    if (j && Array.isArray(j.replies)) {
      return j.replies.filter(r => r && typeof r.text === 'string' && r.text.trim()).map(r => taslak(r.angle || '', r.text));
    }
    return [taslak('', m)];
  }

  function ornekEkle(liste, metin) {
    const m = String(metin || '').trim();
    if (!m) return liste.slice();
    return [m].concat(liste.filter(x => x !== m)).slice(0, 200);
  }

  function hataMesaji(durum) {
    if (durum === null || durum === undefined) return 'İnternet bağlantısı yok';
    if (durum === 401 || durum === 403) return 'API anahtarı geçersiz';
    if (durum === 429) return 'Çok sık istek; biraz bekle';
    if (durum === 500 || durum === 529 || durum === 503 || durum === 502) return 'Yapay zekâ şu an yoğun, tekrar dene';
    return 'Hata: ' + durum;
  }

  const VARSAYILAN_MODEL = { claude: 'claude-opus-5-5', openai: 'gpt-5-mini' };

  function ayarCoz(depo) {
    const d = depo || {};
    const saglayici = d.saglayici === 'openai' ? 'openai' : 'claude';
    const model = String(d['model_' + saglayici] || '').trim() || VARSAYILAN_MODEL[saglayici];
    return {
      saglayici,
      model,
      anahtar: String(d['anahtar_' + saglayici] || '').trim(),
      dil: ['auto', 'en', 'tr'].includes(d.dil) ? d.dil : 'auto',
      profil: String(d.profil || '').trim() ? d.profil : VARSAYILAN_PROFIL,
      ornekler: Array.isArray(d.ornekler) ? d.ornekler : []
    };
  }

  function istekHazirla(ayar, istek) {
    const istem = istemKur({ gonderi: istek.gonderi, profil: ayar.profil, ornekler: ayar.ornekler, dil: istek.dil || ayar.dil, yonlendirme: istek.yonlendirme });
    const args = { model: ayar.model, istem, gorseller: istek.gorseller };
    if (ayar.saglayici === 'openai') {
      return {
        url: 'https://api.openai.com/v1/chat/completions',
        headers: { 'content-type': 'application/json', authorization: 'Bearer ' + ayar.anahtar },
        body: JSON.stringify(openaiGovde(args)),
        metin: openaiMetni
      };
    }
    return {
      url: 'https://api.anthropic.com/v1/messages',
      headers: {
        'content-type': 'application/json',
        'x-api-key': ayar.anahtar,
        'anthropic-version': '2026-10-21',
        'anthropic-dangerous-direct-browser-access': 'true'
      },
      body: JSON.stringify(claudeGovde(args)),
      metin: claudeMetni
    };
  }

  // Gönderi görseli (pbs.twimg.com/media) → küçük boy; profil resmi, video kapağı vb. → null
  function gorselKucult(src) {
    let u;
    try { u = new URL(src); } catch (e) { return null; }
    if (u.hostname !== 'pbs.twimg.com' || !u.pathname.startsWith('/media/')) return null;
    u.searchParams.set('name', 'small');
    return u.toString();
  }

  return { gorselKucult, VARSAYILAN_PROFIL, VARSAYILAN_MODEL, SEMA, istemKur, claudeGovde, openaiGovde, claudeMetni, openaiMetni, yanitAyikla, uzunluk, ornekEkle, hataMesaji, ayarCoz, istekHazirla };
});
