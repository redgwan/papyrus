const {chromium}=require('/opt/node-tools/node_modules/playwright');
const fs=require('fs');
const D='/tmp/claude-0/s/258799677505/scratchpad/dropcaps';
const F='/home/user/papyrus/.claude/worktrees/agent-a034970039868c976/resources/fonts/';
const face=(n,f)=>`@font-face{font-family:"${n}";src:url(file://${F}${f}-Regular.ttf)}`;
const base=face('Noto Sans','NotoSans')+face('Noto Sans Bengali','NotoSansBengali')+face('Noto Sans Devanagari','NotoSansDevanagari')+face('Noto Naskh Arabic','NotoNaskhArabic')
+'@page{size:600px 800px;margin:0}body{margin:0;font-family:"Noto Sans","Noto Sans Bengali","Noto Sans Devanagari","Noto Naskh Arabic"}p{margin:0 0 10px;width:400px;font-size:16px;line-height:24px}';
const en='The quick brown fox jumps over the lazy dog and runs on through the meadow while the sun sets slowly behind the hills and the evening comes down upon the quiet village where nobody is awake to see it happen at all, and so it goes on and on.';
const bn='ছোট নদীর ধারে একটি পুরনো গাছ ছিল, তার ডালে অনেক পাখি থাকত আর রোজ সকালে গান গাইত সবাই মিলে, আর বিকেলে ফিরে আসত নিজের বাসায় খুব আনন্দে।';
const hi='सूरज के निकलते ही गाँव के लोग अपने खेतों की ओर चल पड़ते हैं और शाम तक काम करते रहते हैं, फिर लौटकर सब साथ बैठकर खाना खाते हैं और बातें करते हैं।';
const css=[
 'float:left;font-size:60px;line-height:48px','float:left;font-size:60px;line-height:1','float:left;font-size:60px','float:left;font-size:72px;line-height:72px;margin-right:8px',
 'float:left;font-size:48px;line-height:48px;padding:4px 8px;background:#eee','float:left;font-size:48px;line-height:48px;border:3px solid;margin:0 6px 0 0',
 'float:left;font-size:4em;line-height:.8;margin-top:4px','float:left;font-size:300%;line-height:1.2;font-weight:bold','float:left;font-size:60px;line-height:48px;margin-left:20px',
 'float:left;font-size:60px;line-height:48px;text-transform:lowercase','float:left;font-size:30px;line-height:96px','float:right;font-size:60px;line-height:48px',
 'float:left;font-size:60px;line-height:48px;letter-spacing:6px','float:inline-start;font-size:50px;line-height:50px','float:left;font:bold 56px/56px "Noto Sans"',
 'float:left;font-size:44px;line-height:44px;padding-right:10px;color:red','float:left;font-size:64px;line-height:64px;margin:0 -4px 0 -2px'];
const cases=[];
css.forEach((c,i)=>cases.push([c,en]));
[0,1,3,5].forEach(i=>{cases.push([css[i],bn]);cases.push([css[i],hi]);});
(async()=>{const b=await chromium.launch();const p=await b.newPage();
 for(let i=0;i<cases.length;i++){const html=`<!DOCTYPE html><meta charset=utf-8><style>${base}p::first-letter{${cases[i][0]}}</style><p>${cases[i][1]}</p><p>${en}</p>`;
 fs.writeFileSync(`${D}/g${i}.html`,html);await p.goto(`file://${D}/g${i}.html`);await p.evaluate(()=>document.fonts.ready);await p.pdf({path:`${D}/g${i}.chr.pdf`,width:'600px',height:'800px'});}
 fs.writeFileSync(D+'/geo.json',JSON.stringify(cases));await b.close();})();
