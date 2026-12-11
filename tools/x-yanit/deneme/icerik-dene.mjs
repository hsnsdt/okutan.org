// Sahte X sayfasında içerik betiği denemesi (headless Chrome, CDP). Çalıştır: node tools/x-yanit/deneme/icerik-dene.mjs
import { spawn } from 'node:child_process'; import fs from 'node:fs';
const PORT=9336; const ch=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new',`--remote-debugging-port=${PORT}`,'--user-data-dir='+process.env.TEMP+'/xy-deneme-prof','--window-size=900,900','about:blank'],{stdio:'ignore'});
const sleep=ms=>new Promise(r=>setTimeout(r,ms)); let ws;
for(let i=0;i<40;i++){try{const l=await (await fetch(`http://127.0.0.1:${PORT}/json`)).json();ws=new WebSocket(l.find(t=>t.type==='page').webSocketDebuggerUrl);break}catch{await sleep(250)}}
await new Promise(r=>ws.onopen=r); let id=0; const P=new Map(); const hatalar=[];
ws.onmessage=e=>{const m=JSON.parse(e.data); if(m.method==='Runtime.exceptionThrown')hatalar.push(m.params.exceptionDetails.exception?.description||m.params.exceptionDetails.text); if(P.has(m.id)){P.get(m.id)(m);P.delete(m.id)}};
const send=(m,p={})=>new Promise(r=>{const i=++id;P.set(i,r);ws.send(JSON.stringify({id:i,method:m,params:p}))});
const ev=async e=>{const r=await send('Runtime.evaluate',{expression:e,awaitPromise:true,returnByValue:true,userGesture:true}); if(r.result?.exceptionDetails) return 'EXC '+r.result.exceptionDetails.exception?.description; return r.result?.result?.value};
await send('Runtime.enable'); await send('Page.enable');
await send('Page.addScriptToEvaluateOnNewDocument',{source:`
 window.__mesajlar=[]; const D={dil:'auto'};
 Object.defineProperty(window,'chrome',{configurable:true,value:{storage:{local:{get:async k=>({[k]:D[k]}),set:async o=>Object.assign(D,o)}},
 runtime:{sendMessage:async m=>{window.__mesajlar.push(m); if(m.tur==='kaydet')return {ok:true};
   await new Promise(r=>setTimeout(r,200));
   return {ok:true,taslaklar:[{aci:'experience',metin:'Took me 2 years to hit that with LaunchShots, congrats on the speed',uzunluk:66,uzun:false},{aci:'question',metin:'What moved the needle most in month 10-14?',uzunluk:42,uzun:false},{aci:'addition',metin:'x'.repeat(290),uzunluk:290,uzun:true}]}}}}});`});
await send('Page.navigate',{url:'file:///C:/Projelerim/OkutanWebSite/tools/x-yanit/deneme/sahte-x.html'}); await sleep(800);
// içerik betiklerini sayfaya yükle (manifest sırası)
for (const f of ['motor.js','icerik.js']) await ev(fs.readFileSync('C:/Projelerim/OkutanWebSite/tools/x-yanit/'+f,'utf8')+';1');
console.log('dugme sayisi', await ev(`document.querySelectorAll('.xy-dugme').length`));
await ev(`document.querySelector('#t1 .xy-dugme').click();1`); await sleep(700);
console.log('kartlar', await ev(`[...document.querySelectorAll('.xy-kart')].map(k=>k.querySelector('.xy-aci').textContent+'|'+k.querySelector('.xy-sayac').className).join(' ; ')`));
console.log('gonderilen', await ev(`JSON.stringify(window.__mesajlar[0])`));
const s=await send('Page.captureScreenshot',{format:'png'}); // fs.writeFileSync('icerik1.png',Buffer.from(s.result.data,'base64'));
await ev(`document.querySelectorAll('.xy-dil-b')[2].click();1`); await sleep(600);
console.log('TR dil', await ev(`window.__mesajlar.at(-1).dil`));
await ev(`document.querySelector('.xy-kullan').click();1`); await sleep(1200);
console.log('pencere kapandi', await ev(`!document.querySelector('.xy-pencere')`));
console.log('editor', await ev(`document.querySelector('[data-testid=tweetTextarea_0]').innerText`));
await ev(`document.querySelector('[data-testid=tweetTextarea_0]').focus(); document.execCommand('insertText',false,' 🚀'); document.querySelector('[data-testid=tweetButton]').click();1`); await sleep(300);
console.log('kaydet', await ev(`JSON.stringify(window.__mesajlar.filter(m=>m.tur==='kaydet'))`));
await ev(`document.querySelector('#t2 .xy-dugme').click();1`); await sleep(400);
console.log('bos gonderi', await ev(`document.querySelector('.xy-hata')?.textContent`));
await ev(`document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}));1`);
console.log('esc kapatti', await ev(`!document.querySelector('.xy-pencere')`));
await ev(`const a=document.createElement('article');a.dataset.testid='tweet';a.innerHTML='<div data-testid=tweetText>new</div><div role=group></div>';document.body.appendChild(a);1`); await sleep(200);
console.log('yeni gonderiye dugme', await ev(`document.querySelectorAll('.xy-dugme').length`));
console.log('hatalar', hatalar);
ws.close(); ch.kill();
