const {chromium}=require('/opt/node-tools/node_modules/playwright');
const fs=require('fs');
const D='/tmp/claude-0/s/258799677505/scratchpad/dropcaps';
const cases=JSON.parse(fs.readFileSync(D+'/cases.json'));
(async()=>{const b=await chromium.launch();const p=await b.newPage();const s=await p.context().newCDPSession(p);const out=[];
 for(let i=0;i<cases.length;i++){await p.goto(`file://${D}/c${i}.html`);
  const snap=await s.send('DOMSnapshot.captureSnapshot',{computedStyles:['color']});
  const d=snap.documents[0],st=snap.strings;let t='';
  d.layout.text.forEach((x,k)=>{if(x<0)return;const sty=d.layout.styles[k];if(!sty.length)return;const c=st[sty[0]];if(c==='rgb(255, 0, 0)'||c==='rgb(0, 0, 255)')t+=st[x];});
  out.push(t);}
 fs.writeFileSync(D+'/chr.json',JSON.stringify(out));await b.close();})();
