const {chromium}=require('/opt/node-tools/node_modules/playwright');
const fs=require('fs'),cp=require('child_process');
const D='/tmp/claude-0/s/258799677505/scratchpad/dropcaps';
const cases=JSON.parse(fs.readFileSync(D+'/cases.json'));
const doc=(c)=>{const sel=c[2]||'p, pre';const inner=c[1];
 const body=c[2]&&c[2].endsWith('.t')?inner.replace(/^<div/,'<div class="t"'):inner;
 const s=sel.split(', ').map(x=>x+'::first-letter').join(', ');
 return `<!DOCTYPE html><meta charset=utf-8><style>${s}{color:rgb(255,0,0)} a{color:black;text-decoration:none}</style>${body}`;};
(async()=>{const b=await chromium.launch();const p=await b.newPage();
 for(let i=0;i<cases.length;i++){fs.writeFileSync(`${D}/c${i}.html`,doc(cases[i]));await p.goto(`file://${D}/c${i}.html`);await p.pdf({path:`${D}/c${i}.chr.pdf`});}
 await b.close();})();
