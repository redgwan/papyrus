const {chromium}=require('/opt/node-tools/node_modules/playwright'); const fs=require('fs');
const W='/home/user/papyrus/.claude/worktrees/agent-a034970039868c976/resources/fonts/';
const D=__dirname+'/';
const face=(f,n)=>`@font-face{font-family:${n};src:url(data:font/ttf;base64,${fs.readFileSync(W+f).toString('base64')})}`;
const cases=[['3','1.5','','M'],['2','1.5','','M'],['4','1.5','','H'],['3','1.75','','T'],['3','normal','','M'],['3 1','1.5','','M'],['3 2','1.5','','M'],['2 3','1.5','','M'],['2.5','1.5','','E'],
 ['3','1.5','margin:5px 8px 0 2px','M'],['3','1.5','padding:6px;background:#ddd','M'],['3','1.5','border:2px solid #000','M'],['3','2','','A'],['5','1.2','','Z'],['3','1.5','SERIF','M'],['3','1.5','font-family:Se','M']];
(async()=>{const b=await chromium.launch();const p=await b.newPage({viewport:{width:500,height:400}});
 const meta=[];
 for(let i=0;i<cases.length;i++){const [il,lh,extra,l]=cases[i];
  const body=extra==='SERIF'?'Se':'Sa'; const e=extra==='SERIF'?'':extra;
  const css=`@page{size:500px 400px;margin:0} body{margin:0;font:16px/${lh} Sa} body{font-family:${body}} p{margin:40px 0 0} p::first-letter{-webkit-initial-letter:${il};initial-letter:${il};color:#f00;${e}}`;
  const text=`<p>${l}orning came slowly to the harbour town and the boats that had waited all night for the tide began to stir on their ropes while a baker opened her shutters and two gulls argued over something that neither of them wanted at all today.</p>`;
  const fonts=face('NotoSans-Regular.ttf','Sa')+face('NotoSerif-Regular.ttf','Se');
  await p.setContent(`<!DOCTYPE html><style>${fonts}${css}</style>${text}`);await p.evaluate(()=>document.fonts.ready);
  await p.screenshot({path:D+`c${i}.png`});
  fs.writeFileSync(D+`c${i}.html`,`<!DOCTYPE html><meta charset=utf-8><style>@font-face{font-family:Sa;src:url(NotoSans-Regular.ttf)}@font-face{font-family:Se;src:url(NotoSerif-Regular.ttf)}${css}</style>${text}`);meta.push(cases[i].join(' | '));}
 fs.writeFileSync(D+'meta.json',JSON.stringify(meta));await b.close();})();
