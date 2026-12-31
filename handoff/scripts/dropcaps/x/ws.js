const {chromium}=require('/opt/node-tools/node_modules/playwright');
(async()=>{const b=await chromium.launch();const p=await b.newPage();const s=await p.context().newCDPSession(p);
 for(const t of ['&nbsp;Hello','&emsp;Hello','&#x3000;Hello','&shy;Hello','&nbsp;&nbsp;“Hello','&shy;&nbsp;Hello','&#x200B;Hello']){for(const fl of ['','float:left;']){await p.setContent(`<meta charset=utf-8><style>p::first-letter{color:rgb(255,0,0);font-size:40px;background:#ccc;${fl}}</style><p>${t}</p>`);
  const snap=await s.send('DOMSnapshot.captureSnapshot',{computedStyles:['color']});const d=snap.documents[0],st=snap.strings;let r=[];
  d.layout.text.forEach((x,k)=>{if(x<0)return;const sty=d.layout.styles[k];if(!sty.length)return;const c=st[sty[0]];r.push([st[x],c.includes('255, 0')?'RED':'',Math.round(d.layout.bounds[k][0]),Math.round(d.layout.bounds[k][2])])});
  console.log(t,fl,JSON.stringify(r))}}
 await b.close();})();
