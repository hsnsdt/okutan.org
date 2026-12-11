// Bulgu denemeleri: geç açılan yanıt penceresi, yanlış kayıt, yeniden çizim. Çalıştır: node tools/x-yanit/deneme/icerik-dene2.mjs
import { spawn } from 'node:child_process'; import fs from 'node:fs';
const PORT=9337; const ch=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new',`--remote-debugging-port=${PORT}`,'--user-data-dir='+process.env.TEMP+'/xy-deneme-prof','about:blank'],{stdio:'ignore'});
const sleep=ms=>new Promise(r=>setTimeout(r,ms)); let ws;
for(let i=0;i<40;i++){try{const l=await (await fetch(`http://127.0.0.1:${PORT}/json`)).json();ws=new WebSocket(l.find(t=>t.type==='page').webSocketDebuggerUrl);break}catch{await sleep(250)}}
await new Promise(r=>ws.onopen=r); let id=0; const P=new Map(); const hatalar=[];
ws.onmessage=e=>{const m=JSON.parse(e.data); if(m.method==='Runtime.consoleAPICalled'&&m.params.type==='warning')(globalThis.uyarilar=globalThis.uyarilar||[]).push(m.params.args.map(x=>x.value).join(' ')); if(m.method==='Runtime.exceptionThrown')hatalar.push(m.params.exceptionDetails.exception?.description||m.params.exceptionDetails.text); if(P.has(m.id)){P.get(m.id)(m);P.delete(m.id)}};
const send=(m,p={})=>new Promise(r=>{const i=++id;P.set(i,r);ws.send(JSON.stringify({id:i,method:m,params:p}))});
const ev=async e=>{const r=await send('Runtime.evaluate',{expression:e,awaitPromise:true,returnByValue:true,userGesture:true}); if(r.result?.exceptionDetails) return 'EXC '+r.result.exceptionDetails.exception?.description; return r.result?.result?.value};
await send('Runtime.enable'); await send('Page.enable');
await send('Page.addScriptToEvaluateOnNewDocument',{source:`
 window.__m=[]; Object.defineProperty(window,'chrome',{configurable:true,value:{storage:{local:{get:async k=>({}),set:async o=>{}}},
 runtime:{sendMessage:async m=>{window.__m.push(m); return m.tur==='kaydet'?{ok:true}:{ok:true,taslaklar:[{aci:'question',metin:'What was the hardest part of the first launch?',uzunluk:46,uzun:false}]}}}}});`});
await send('Page.navigate',{url:'file:///C:/Projelerim/OkutanWebSite/tools/x-yanit/deneme/sahte-x2.html'}); await sleep(800);
for (const f of ['motor.js','icerik.js']) await ev(fs.readFileSync('C:/Projelerim/OkutanWebSite/tools/x-yanit/'+f,'utf8')+';1');
const sonuc={};
// I1: geç açılan yanıt penceresi, üstte ana yazı kutusu varken
await ev(`document.querySelector('#t1 .xy-dugme').click();1`); await sleep(400);
await ev(`document.querySelector('.xy-kullan').click();1`); await sleep(1500);
sonuc.I1_ana_bos = await ev(`document.getElementById('anaEd').innerText.trim()===''`);
sonuc.I1_dialogda = await ev(`(document.getElementById('dlgEd')||{}).innerText||''`);
// I2a: kapalı (aria-disabled) gönder düğmesi kayıt yapmaz
await ev(`document.getElementById('kapali').click();1`); await sleep(200);
sonuc.I2_kapali_kayit_yok = await ev(`window.__m.filter(m=>m.tur==='kaydet').length===0`);
// I2b: pencere gönderilmeden kapanır, sonra ana kutudan kendi gönderisi -> kayıt yok
await ev(`document.querySelector('[role=dialog]').remove(); document.getElementById('anaEd').innerText='my own unrelated tweet'; document.querySelector('[data-testid=tweetButtonInline]').click();1`); await sleep(200);
sonuc.I2_alakasiz_kayit_yok = await ev(`window.__m.filter(m=>m.tur==='kaydet').length===0`);
// I2c: doğru akış hâlâ kaydeder
await ev(`document.getElementById('anaEd').innerText=''; document.querySelector('#t1 .xy-dugme').click();1`); await sleep(400);
await ev(`document.querySelector('.xy-kullan').click();1`); await sleep(1500);
await ev(`document.getElementById('gonder').click();1`); await sleep(200);
sonuc.I2_dogru_kayit = await ev(`JSON.stringify(window.__m.filter(m=>m.tur==='kaydet').map(m=>m.metin))`);
// I5a: eylem çubuğu yeniden çizilirse düğme geri gelir
await ev(`const g=document.getElementById('g1'); const y=g.cloneNode(false); y.innerHTML='<button data-testid=reply>r</button>'; g.replaceWith(y);1`); await sleep(300);
sonuc.I5_yeniden_cizim = await ev(`!!document.querySelector('#t1 [role=group] .xy-dugme')`);
// I5b: gönderi önce, eylem çubuğu sonra gelirse düğme eklenir
await ev(`const a=document.createElement('article');a.dataset.testid='tweet';a.id='t3';a.innerHTML='<div data-testid=tweetText>late</div>';document.body.appendChild(a);1`); await sleep(150);
(await ev(`const g2=document.createElement('div');g2.setAttribute('role','group');document.getElementById('t3').appendChild(g2);1`)); await sleep(300);
sonuc.I5_gec_cubuk = await ev(`!!document.querySelector('#t3 .xy-dugme')`); 
// Çubuksuz gönderi önizlemesi (ör. /compose/post içindeki alıntı) uyarı üretmemeli
await ev(`const o=document.createElement('article');o.dataset.testid='tweet';o.innerHTML='<div data-testid=tweetText>preview</div>';document.body.appendChild(o);1`); await sleep(200);
sonuc.uyari_yok = (globalThis.uyarilar||[]).length===0;
console.log(JSON.stringify(sonuc,null,1)); console.log('hatalar',hatalar);
ws.close(); ch.kill();
