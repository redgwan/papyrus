import * as p from 'pdfjs-dist/legacy/build/pdf.mjs'; import fs from 'fs';
for(const f of process.argv.slice(2)){const d=await p.getDocument({data:new Uint8Array(fs.readFileSync(f)),verbosity:0}).promise;let o=[];for(let i=1;i<=d.numPages;i++){const c=await(await d.getPage(i)).getTextContent();o.push(c.items.map(x=>x.str+(x.hasEOL?'\n':'')).join(''))}console.log(o.join("\f")+"@@@@")}
