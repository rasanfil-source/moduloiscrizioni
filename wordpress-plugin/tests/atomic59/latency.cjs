const {chromium}=require('playwright-core'),fs=require('fs');
const sql=q=>require('child_process').execFileSync('mysql',['-h127.0.0.1','-P33559','-uroot','-BN','mi_atomic59','-e',q],{encoding:'utf8'}).trim();
function noticeParams(d){
 const token=d.get('mi_portal_notice');
 if(!token)return d;
 const raw=sql("SELECT option_value FROM wp_options WHERE option_name='_transient_mi_portal_notice_1_"+token.replace(/[^a-f0-9]/g,'')+"'");
 if(!raw)return d;
 const flash=JSON.parse(require('child_process').execFileSync('php',['-r','echo json_encode(unserialize(stream_get_contents(STDIN)));'],{input:raw,encoding:'utf8'}));
 return {get(k){if(k==='mi_portal_error')return flash&&flash.error?'1':'0';if(k==='mi_portal_message')return flash&&flash.message||'';return d.get(k);}};
}
const quant=(a,p)=>a.sort((a,b)=>a-b)[Math.ceil(a.length*p)-1];
(async()=>{
 const browser=await chromium.launch({executablePath:'/usr/bin/google-chrome',args:['--disable-background-networking']});
 try{
 const page=await browser.newPage({ignoreHTTPSErrors:true,serviceWorkers:'block'}),url='https://127.0.0.1:8059';
 await page.route('**/*',route=>route.request().url().startsWith(url+'/')?route.continue():route.abort());
 let [name,value]=JSON.parse(fs.readFileSync('../auth.json'));
 await page.context().addCookies([{name,value:encodeURIComponent(value),url}]);
 for(const [size,id] of Object.entries(JSON.parse(fs.readFileSync('../latids.json')))){
 for(const mode of ['wizard','quick']){
 const wizard=mode==='wizard';
 await page.goto(url+'/?mi_portal=1&mi_portal_view='+(wizard?'create&mi_portal_edit=':'manage&mi_portal_event=')+id);
 await page.waitForTimeout(500);
 const form=page.locator('form:has(input[name="mi_portal_action"][value="'+(wizard?'create_event':'update_event')+'"])').first();
 let fields=new URLSearchParams(await form.evaluate(f=>[...new FormData(f)].filter(([k,v])=>typeof v==='string')));
 const results={};
 for(let i=-1;i<20;i++)for(let delay of [0,1,2,5]){
 const title='Latency '+mode+' '+size+' '+i+' '+delay;
 fields.set('title',title);
 fields.set('event_edit_version',sql("SELECT meta_value FROM wp_postmeta WHERE post_id="+id+" AND meta_key='_mi_portal_edit_version'"));
 const start=performance.now();
 const r=await page.request.post(url+'/?mi_portal=1',{data:fields.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded','X-Delay60':String(delay)},maxRedirects:0});
 const ms=performance.now()-start,h=r.headers(),d=noticeParams(new URL(h.location||url,url).searchParams);
 if(d.get('mi_portal_error')!=='0'||sql('SELECT post_title FROM wp_posts WHERE ID='+id)!==title)throw Error('latency '+mode+' '+size+' '+d.get('mi_portal_message'));
 const [total,direct,mem,inner]=JSON.parse(h['x-meter60']);
 if(!direct||!total||wizard&&!inner)throw Error('meter');
 if(i>=0){
 (results[mode+' '+delay]??=[]).push([ms,total,direct,mem]);
 if(wizard)(results['nested '+delay]??=[]).push(inner);
 }
 }
 for(const [key,rows] of Object.entries(results))console.log('LAT60',size,key,rows.length,JSON.stringify([0,1,2,3].map(k=>[.5,.95].map(p=>+quant(rows.map(r=>r[k]),p).toFixed(3)))));
 }
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e.message);process.exitCode=1});
