// Saca los cuadros del video: node render.js <slug> <segundos>  (30 fps, JPEG)
const {chromium}=require('playwright');const fs=require('fs');
const V=process.argv[2],N=Math.round(parseFloat(process.argv[3])*30),D='f_'+V;
(async()=>{const b=await chromium.launch();fs.rmSync(D,{recursive:true,force:true});fs.mkdirSync(D,{recursive:true});
const p=await b.newPage({viewport:{width:1080,height:1920}});
await p.goto('file://'+process.cwd()+'/p_'+V+'.html');await p.waitForFunction("document.title==='ok'",{timeout:30000});
for(let i=0;i<N;i++){await p.evaluate("draw("+(i/30)+")");await p.screenshot({path:D+'/'+String(i).padStart(4,'0')+'.jpg',type:'jpeg',quality:90})}
await b.close();console.log('cuadros',N)})().catch(e=>{console.error(e);process.exit(1)});
