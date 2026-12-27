const {chromium}=require('playwright');
const UA='Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';
let okc=0,fails=[];
exports.ok=(c,t,m)=>{if(c){okc++;console.log('  ok  ',t)}else{fails.push(t);console.log('  FAIL',t,m===undefined?'':(typeof m==='string'?m:JSON.stringify(m)).slice(0,700))}};
exports.end=()=>{console.log(okc+' ok, '+fails.length+' failed');fails.forEach(f=>console.log('   - '+f))};
exports.launch=()=>chromium.launch({ignoreDefaultArgs:['--disable-back-forward-cache']});
exports.visitor=async(b,o={})=>{const c=await b.newContext(Object.assign({userAgent:UA,viewport:{width:1280,height:900}},o));
 c.calls=[];c.posts=[];
 await c.route('**/*',async r=>{const u=r.request().url();if(!u.startsWith('http://127.0.0.1:')&&!u.startsWith('http://localhost:'))return r.abort();
  if(u.includes('form_values.php')){c.calls.push(Date.now());if(c.fill)return c.fill(r);}
  if(r.request().method()==='POST'&&/(catalog_detail|custom_form|stock_notify|update_currency)\.php/.test(u))c.posts.push({t:Date.now(),d:r.request().postData()});
  return r.continue()});
 c.setDefaultTimeout(9000);return c};
exports.page=async c=>{const p=await c.newPage();p.errs=[];p.on('pageerror',e=>p.errs.push(String(e)));return p};
exports.text=async p=>(await p.evaluate(()=>document.querySelector('main')?document.querySelector('main').innerText:document.body.innerText)).replace(/\s+/g,' ');
exports.run=async(list,n=4)=>{const b=await exports.launch();const q=[...list];await Promise.all(Array.from({length:n},async()=>{while(q.length){const [name,f]=q.shift();if(process.argv[2]&&!name.includes(process.argv[2]))continue;try{await f(b,name)}catch(e){exports.ok(false,name+' (threw)',String(e).slice(0,600))}}}));await b.close();exports.end()};
