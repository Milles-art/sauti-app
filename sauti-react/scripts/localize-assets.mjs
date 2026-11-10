import {readFile,writeFile,mkdir} from 'node:fs/promises';
import {createHash} from 'node:crypto';
const file=new URL('../src/data.json',import.meta.url);
let json=await readFile(file,'utf8');
const urls=[...new Set(json.match(/https:\/\/images\.unsplash\.com\/[^"\s]+/g)||[])];
await mkdir(new URL('../public/images/',import.meta.url),{recursive:true});
const results=await Promise.allSettled(urls.map(async url=>{
 const filename=`${createHash('sha256').update(url).digest('hex').slice(0,12)}.jpg`;
 const response=await fetch(url,{signal:AbortSignal.timeout(45000)});
 if(!response.ok)throw new Error(`Image response ${response.status}`);
 const bytes=Buffer.from(await response.arrayBuffer());
 if(!response.headers.get('content-type')?.startsWith('image/'))throw new Error('Unexpected image format');
 await writeFile(new URL(`../public/images/${filename}`,import.meta.url),bytes);
 return {url,path:`/images/${filename}`,bytes:bytes.length};
}));
for(const r of results)if(r.status==='fulfilled')json=json.replaceAll(r.value.url,r.value.path);
await writeFile(file,json);
console.log(JSON.stringify({images:urls.length,downloaded:results.filter(r=>r.status==='fulfilled').length,failed:results.filter(r=>r.status==='rejected').map(r=>r.reason.message)}));
if(results.some(r=>r.status==='rejected'))process.exitCode=1;
