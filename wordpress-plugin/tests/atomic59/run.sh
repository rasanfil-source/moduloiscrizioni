set -euo pipefail
[[ "$PWD" == "$RUNNER_TEMP/wordpress" && "$GITHUB_ACTIONS" == true ]]
git -C "$GITHUB_WORKSPACE" grep -n -E "['\"]qty['\"]" -- wordpress-plugin/tests | cut -c1-125 | head -15 || true
cat > wp-content/mu-plugins/tx-observer.php <<'PHP'
<?php
// Independent observer, confined to this ephemeral runner. Never grant P_S to WordPress.
function lab_consistent59($id){
 global $wpdb;
 $id=(int)$id;
 if(!$id)return true;
 $p=$wpdb->get_row("SELECT post_title,post_status FROM wp_posts WHERE ID=$id");
 if(!$p||$p->post_title!==get_post_field('post_title',$id,'raw')||$p->post_status!==get_post_status($id))return false;
 foreach(['_mi_portal_edit_version','_mi_published_revision_id','_mi_accommodation_quantities'] as $key){
  $val=$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM wp_postmeta WHERE post_id=%d AND meta_key=%s ORDER BY meta_id LIMIT 1",$id,$key));
  if($wpdb->last_error||maybe_unserialize($val??'')!==get_post_meta($id,$key,true))return false;
  if($key==='_mi_published_revision_id'&&$val&&!$wpdb->get_var($wpdb->prepare("SELECT id FROM wp_mi_event_revisions WHERE event_id=%d AND id=%d",$id,$val)))return false;
 }
 return true;
}
function lab_transaction59(){
 global $wpdb;
 $db=$wpdb->dbh;
 if(stripos($db->server_info,'MariaDB')!==false){
  $v=$wpdb->get_var('SELECT @@in_transaction');
  if(!in_array((string)$v,['0','1'],true))throw new Exception('unknown tx');
  return (int)$v;
 }
 static $observer;
 if(!$observer)$observer=new mysqli('127.0.0.1','root','','mi_atomic59',33559);
 $id=(int)$db->thread_id;
 $r=$observer->query("SELECT IF(e.STATE='ACTIVE',1,0) FROM performance_schema.threads t LEFT JOIN performance_schema.events_transactions_current e USING(THREAD_ID) WHERE t.PROCESSLIST_ID=$id AND t.INSTRUMENTED='YES'");
 if(!$r||$r->num_rows!==1)throw new Exception('unknown thread');
 return (int)$r->fetch_row()[0];
}
function lab_notice59($args){
 $token=$args['mi_portal_notice']??'';
 if($token){
  $flash=get_transient('mi_portal_notice_'.get_current_user_id().'_'.$token);
  if(is_array($flash)){
   $args['mi_portal_error']=!empty($flash['error'])?'1':'0';
   $args['mi_portal_message']=(string)($flash['message']??'');
  }
 }
 return $args;
}
PHP
cat > "$RUNNER_TEMP/rooms.php" <<'PHP'
<?php
use MI_Room_Availability as Rooms;
global $wpdb;
function check59($ok,$label){
 if(is_wp_error($ok))throw new Exception($label.' '.$ok->get_error_message());
 if(!$ok)throw new Exception($label);
 echo "LAB OK $label\n";
}
check59(DB_HOST==='127.0.0.1:33559' && DB_NAME==='mi_atomic59' && home_url()==='http://127.0.0.1:8059' && DISABLE_WP_CRON && WP_HTTP_BLOCK_EXTERNAL,'isolated');
function seed59($table,$data,$n){
 global $wpdb;
 static $fields=[];
 $fields[$table]??=$wpdb->get_results("SHOW COLUMNS FROM $table");
 $row=[];
 foreach($fields[$table] as $f){
  $k=$f->Field;
  if(isset($data[$k]))$row[$k]=$data[$k];
  elseif($f->Null==='NO' && $f->Default===null && !$f->Extra){
   $row[$k]=preg_match('/date|time/',$f->Type)?'2025-01-01 10:00:00':(preg_match('/int|decimal/',$f->Type)?1:"L$n");
  }
 }
 if(!$wpdb->insert($table,$row))throw new Exception($wpdb->last_error);
 return $wpdb->insert_id;
}
function state59($id){
 global $wpdb;
 return [$wpdb->get_results("SELECT * FROM wp_mi_rooms WHERE event_id=$id ORDER BY BINARY code",ARRAY_A),
 $wpdb->get_results("SELECT p.* FROM wp_mi_participants p JOIN wp_mi_registrations r ON r.id=p.registration_id WHERE r.event_id=$id ORDER BY p.id",ARRAY_A)];
}
$privacy=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Privacy Lab','post_content'=>'Synthetic lab policy'],true);
check59($privacy,'privacy page');
update_option('wp_page_for_privacy_policy',$privacy);
check59(get_privacy_policy_url(),'privacy URL');
$group=wp_insert_post(['post_type'=>MI_Event_Post_Type::GROUP_TYPE,'post_status'=>'publish','post_title'=>'Lab Group','post_author'=>1],true);
check59($group,'group');
$ids=[];
$latids=[];
foreach(array_merge(['canonical','aggregate','fresh'],getenv('LATENCY60')==='yes'?[20,50,100]:[]) as $fixture){
 $size=is_int($fixture)?$fixture:300;
 $base=$size<300?'canonical':($fixture==='fresh'?'aggregate':$fixture);
 $id=wp_insert_post(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'publish','post_title'=>"Lab $base",'post_author'=>1],true);
 check59($id,"event $base");
 $opt=['code'=>'alloggio-singola','name'=>'Alloggio: Singola','quantity'=>1,'unit_price_cents'=>8000];
 foreach(['activity_id'=>$group,'economic_mode'=>'PRICE_ONLY','pricing_mode'=>'CALCULATED','deposit_fixed_cents'=>1700,'ticket_types'=>[['code'=>'standard','name'=>'Quota di partecipazione','price_cents'=>0,'max_per_order'=>10,'capacity'=>0]],'options'=>[['code'=>'alloggio-singola','name'=>'Alloggio: Singola','price_cents'=>8000,'max_quantity'=>1,'scope'=>'TICKET']],'capacity'=>310,'event_location'=>'Lab','event_starts_at'=>'2030-07-01T10:00','registration_closes_at'=>'2030-06-01T10:00','portal_edit_version'=>1] as $k=>$v)update_post_meta($id,'_mi_'.$k,$v);
 $apply=fn($n=300,$overnight='1',$management='PREBOOKED',$mode='KNOWN')=>Rooms::apply_inventory_change($id,$overnight,$management,$mode,Rooms::sanitize_quantities(['SINGOLA'=>$n]));
 if($base==='canonical')check59($apply($size),'plugin creates inventory');
 else{
  foreach(['overnight_enabled'=>'1','accommodation_management'=>'PREBOOKED','accommodation_inventory_mode'=>'KNOWN','accommodation_quantities'=>['SINGOLA'=>300]] as $k=>$v)update_post_meta($id,'_mi_'.$k,$v);
  update_post_meta($id,Rooms::META_QUANTITIES,['SINGOLA'=>300]);
  seed59('wp_mi_rooms',['event_id'=>$id,'code'=>'SINGOLA','name'=>'Singola','capacity'=>300],1);
 }
 for($i=1;$i<=$size;$i++){
  $n=$id*1000+$i;
  $rid=seed59('wp_mi_registrations',['event_id'=>$id,'order_code'=>"LAB$n",'status'=>$i===300?'PENDING_PAYMENT':'CONFIRMED','payment_deadline_at'=>'2025-01-01 10:00:00','payment_expires_at'=>'2025-01-01 10:00:00','expires_at'=>'2025-01-01 10:00:00','created_at'=>'2025-01-01 09:00:00'],$n);
  seed59('wp_mi_participants',['registration_id'=>$rid,'status'=>'ACTIVE','room_code'=>$i===300?'':sprintf($base==='canonical'?'S%d':'S%03d',$i),'options_json'=>wp_json_encode([$opt])],$n);
 }
 if($size<300){
  $wpdb->update($wpdb->posts,['post_status'=>'publish'],['ID'=>$id]);
  clean_post_cache($id);$latids[$size]=$id;continue;
 }
 $group59=Rooms::admin_summary($id)['groups']['SINGOLA'];
 check59($group59['committed']===300 && $group59['free_beds']===0 && $group59['unassigned']===1,'300 committed, one unassigned, zero free');
 check59($wpdb->get_var("SELECT COUNT(*) FROM wp_mi_registrations WHERE id=$rid AND status='PENDING_PAYMENT' AND payment_deadline_at<UTC_TIMESTAMP() AND capacity_released_at IS NULL"),'expired held');
 $s=Rooms::snapshot($id);
 $req=Rooms::required_by_group($s);
 [$rows,$people]=state59($id);
 $codes=array_filter(array_column($people,'room_code'));
 $sql=array_column($rows,'code');
 echo "LAB $base ".json_encode([count($rows),count($codes),count(array_unique($codes)),count(array_diff($codes,$sql)),count(preg_grep('/^S[1-9][0-9]*$/D',$codes)),count($s['physical_rooms']),$req['SINGOLA'],$s['committed_by_option'],Rooms::config($id)])."\n";
 check59(count(array_unique($codes))===299 && count($people)===300 && $req['SINGOLA']==300 && array_sum($s['committed_by_option'])===300,'preconditions');
 if($base==='canonical')check59(count($sql)===300 && !array_diff(array_map(fn($i)=>"S$i",range(1,300)),$sql) && array_sum(array_column($rows,'capacity'))===300,'S1-S300');
 if($fixture==='fresh'){$ids[]=$id;continue;}
 for($i=1;$i<=3;$i++){
  check59($apply(),"sync $base $i");
  [$after,$persons]=state59($id);
  echo "LAB rows=".count($after)." missing=".count(array_diff($codes,array_column($after,'code')))."\n";
  check59($people===$persons && $rows===$after,"identity $base $i");
 }
 if($base==='aggregate'){
  check59(count($s['missing_room_codes'])===299 && in_array('SINGOLA',$s['nonstandard_codes'],true),'aggregate diagnostics');
  check59(is_wp_error($apply(301)) && state59($id)===[$rows,$people],'aggregate refuses resize');
  continue;
 }
 $first=$people[0]['id'];
 foreach(['S001','LAB-A7','S777'] as $missing){
  $wpdb->update('wp_mi_participants',['room_code'=>$missing],['id'=>$first]);
  $old59=state59($id);
  check59(Rooms::snapshot($id)['missing_room_codes']===[$missing],"missing $missing");
  check59($apply(),"preserve $missing");
  check59(is_wp_error($apply(301)) && state59($id)===$old59,"protected $missing");
 }
 $wpdb->update('wp_mi_participants',['room_code'=>$people[0]['room_code']],['id'=>$first]);
 $wpdb->query("UPDATE wp_mi_registrations SET capacity_released_at=NOW() WHERE event_id=$id AND id<>$rid");
 check59(Rooms::required_by_group(Rooms::snapshot($id))['SINGOLA']==1,'only unassigned');
 $one=$apply(300,'0');
 check59(is_wp_error($one)&&strpos($one->get_error_message(),'impegn')!==false,'W05 only unassigned');
 $wpdb->query("UPDATE wp_mi_registrations SET capacity_released_at=NULL WHERE event_id=$id AND id<>$rid");
 $ids[]=$id;
 foreach(['W05'=>[300,'0'],'C01-demand'=>[300,'1','ON_DEMAND'],'C01-deferred'=>[300,'1','PREBOOKED','DEFERRED'],'C02'=>[299],'C05'=>[0]] as $case=>$args){
  $v=$apply(...$args);
  check59(is_wp_error($v) && strpos($v->get_error_message(),'impegn')!==false && state59($id)===[$rows,$people] && !lab_transaction59(),$case);
 }
 $wpdb->update('wp_mi_registrations',['capacity_released_at'=>'2026-01-01 10:00:00'],['id'=>$rid]);
 check59(Rooms::required_by_group(Rooms::snapshot($id))['SINGOLA']==299,'released');
 check59($apply(299),'C02 reduced');
 check59(count(state59($id)[0])===299,'299 rows');
 $wpdb->update('wp_mi_registrations',['capacity_released_at'=>null],['id'=>$rid]);
 check59($apply(),'restore 300');
}
file_put_contents(getenv('RUNNER_TEMP').'/latids.json',json_encode($latids));
foreach($ids as $event){
 $wpdb->update($wpdb->posts,['post_status'=>'publish'],['ID'=>$event]);
 clean_post_cache($event);
 check59(get_post_status($event)==='publish','published fixture');
}
file_put_contents(getenv('RUNNER_TEMP').'/ids.json',json_encode($ids));
PHP
wp eval-file "$RUNNER_TEMP/rooms.php" --user=lab
cd "$RUNNER_TEMP"
npm install --ignore-scripts --no-audit --no-fund playwright-core@1.55.0
cd wordpress
cat > wp-content/mu-plugins/observe.php <<'PHP'
<?php
if(PHP_SAPI!=='cli-server'||!isset($_POST['event_id']))return;
// Read the one-time notice before the redirected browser GET consumes it.
add_filter('wp_redirect',static function($url){
 parse_str((string)parse_url($url,PHP_URL_QUERY),$args);
 $token=$args['mi_portal_notice']??'';
 if(preg_match('/^[a-f0-9]{32}$/D',$token)){
  $flash=get_transient('mi_portal_notice_'.get_current_user_id().'_'.$token);
  if(is_array($flash)&&array_key_exists('error',$flash))header('X-Lab-Notice: '.$token.':'.(int)$flash['error']);
 }
 return $url;
},99);
$case=$_POST['lab_case']??'title';
$id=(int)$_POST['event_id'];
$hit=false;
$rolled=[];
add_filter('query',static function($q)use(&$rolled){if(strpos($q,'ROLLBACK')===0)$rolled[]=$q;return $q;});
if($case==='insert-error'||$case==='update-error')add_filter('wp_insert_post_empty_content',static function($empty,$data)use(&$hit){if(($data['post_type']??'')===MI_Event_Post_Type::EVENT_TYPE){$hit=true;return true;}return $empty;},10,2);
add_filter('update_post_metadata',static function($pre,$post,$key)use($case,$id,&$hit){
 if(in_array($case,['copy-reject','new-reject'],true)&&$key==='_mi_event_qr_enabled'){$hit=true;throw new RuntimeException('late draft');}
 if($post==$id && $key=== (['version'=>'_mi_portal_edit_version','meta'=>'_mi_event_location','rev'=>'_mi_published_revision_id','email'=>'_mi_email_template','maps'=>'_mi_maps_place_url','token'=>'_mi_workspace_event_pending'][$case]??'-')){
  $hit=true;return false;
 }
 return $pre;
},PHP_INT_MAX,3);
add_filter('query',static function($q)use($case,&$hit){
 if(!$hit && in_array($case,['lostcover','lostack'],true) && $q==='COMMIT' && DB_NAME==='mi_atomic59' && DB_HOST==='127.0.0.1:33559' && getenv('GITHUB_ACTIONS')==='true'){
  $observer=new mysqli('127.0.0.1','root', '',DB_NAME,33559);
  $cid=(int)$GLOBALS['wpdb']->dbh->thread_id;
  if($case==='lostack'&&!$GLOBALS['wpdb']->dbh->commit())throw new RuntimeException('fixture commit');
  $hit=$observer->query("KILL CONNECTION $cid");
  usleep(30000);
 }
 if(!$hit && (($case==='commit' && $q==='COMMIT')||($case==='room' && strpos($q,'UPDATE wp_mi_management_state SET revision = revision + 1')===0))){
  $hit=true;
  if($case==='room')return 'UPDATE wp_mi_management_state SET revision=revision WHERE 0';
  throw new RuntimeException('lab');
 }
 return $q;
});
$start59=0;$tx59=0;$lease59=0;$held59=0;
$lock59='mi_event_'.md5($GLOBALS['wpdb']->prefix.':'.$id);
add_filter('query',static function($q)use(&$start59,&$tx59,&$lease59,&$held59,$lock59){
 if(strpos($q,$lock59)!==false){
  if(strpos($q,'GET_LOCK(')!==false && !$lease59)$lease59=microtime(true);
  if(strpos($q,'RELEASE_LOCK(')!==false && $lease59){$held59+=1000*(microtime(true)-$lease59);$lease59=0;}
 }
 if($q==='START TRANSACTION')$start59=microtime(true);
 if($q==='COMMIT' && $start59){$tx59+=1000*(microtime(true)-$start59);$start59=0;}
 return $q;
});
add_filter('wp_redirect',static function($url)use(&$hit,$id,&$tx59,&$rolled,&$lease59,&$held59){
 if(isset($_SERVER['HTTP_X_DELAY60']))header('X-Meter60: '.json_encode([...mi_count60(),memory_get_peak_usage(true),$GLOBALS['nested60']??null]));
 header('X-Lease: '.($held59+($lease59?1000*(microtime(true)-$lease59):0)));
 global $wpdb;
 header('X-Rollbacks: '.implode(',',$rolled));
 header('X-Release: '.substr(MI_VERSION,-2));
 header('X-Queries: '.$wpdb->num_queries);
 header('X-Tx: '.$tx59);
 if(in_array($_POST['lab_case']??'',['lostcover','lostack'],true) && $hit)$wpdb->check_connection(false);
 $idle=lab_transaction59();
 $title=$wpdb->get_var($wpdb->prepare("SELECT post_title FROM wp_posts WHERE ID=%d",$id));
 $cache=lab_consistent59($id);
 header('X-Lab: '.(int)$hit.'-'.$idle.'-'.(int)$cache);
 return $url;
});
PHP
php -r 'imagepng(imagecreatetruecolor(640,320),"../lab.png");'
wp media import ../lab.png --post_id="$(php -r 'echo json_decode(file_get_contents("../ids.json"))[0];')" --featured_image --user=lab
wp db query "CREATE USER 'lab59'@'%'; GRANT SELECT, INSERT, UPDATE, DELETE ON mi_atomic59.* TO 'lab59'@'%'"
wp config set DB_USER lab59
wp db query 'SELECT CURRENT_USER()'
if [[ -f wp-content/plugins/modulo-iscrizioni/includes/class-mi-transaction.php ]]; then
 wp eval 'global $wpdb; $t=new MI_Transaction; foreach(["SELECT 1"=>0,"START TRANSACTION"=>1,"SAVEPOINT mi_inventory"=>1,"ROLLBACK TO SAVEPOINT mi_inventory"=>1,"ROLLBACK"=>0] as $q=>$expected){if(false===$wpdb->query($q)||lab_transaction59()!==$expected||(int)$t->active()!==$expected)throw new Exception($q);} echo "LAB limited transaction OK\n";'
fi
wp option update home https://127.0.0.1:8059
wp option update siteurl https://127.0.0.1:8059
echo '<?php if (PHP_SAPI==="cli-server") $_SERVER["HTTPS"]="on";' > wp-content/mu-plugins/tls.php
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=127.0.0.1' -keyout ../lab.key -out ../lab.crt 2>/dev/null
node - <<'JS' &
const fs=require('fs'),http=require('http');
require('https').createServer({key:fs.readFileSync('../lab.key'),cert:fs.readFileSync('../lab.crt')},(req,res)=>{
 let q=http.request({hostname:'127.0.0.1',port:req.headers['x-lab-version']==='58'?8057:8058,path:req.url,headers:req.headers,method:req.method},r=>{res.writeHead(r.statusCode,r.headers);r.pipe(res)});
 q.on('error',()=>res.end());req.pipe(q)
}).listen(8059,'127.0.0.1')
JS
proxy=$!
if [[ -d "$RUNNER_TEMP/comparison58" ]]; then
cp -a . ../wp58
ln -sfn "$RUNNER_TEMP/comparison58/wordpress-plugin/modulo-iscrizioni" ../wp58/wp-content/plugins/modulo-iscrizioni
(cd ../wp58; exec php -d opcache.enable_cli=0 -S 127.0.0.1:8057) > ../old.log 2>&1 &
oldserver=$!
fi
php -d realpath_cache_size=0 -d opcache.enable_cli=0 -S 127.0.0.1:8058 > "$RUNNER_TEMP/server.log" 2>&1 &
server=$!
trap 'kill "$server" "$proxy" ${oldserver:+"$oldserver"}' EXIT
umask 077
wp eval 'echo json_encode([LOGGED_IN_COOKIE,wp_generate_auth_cookie(1,time()+1800,"logged_in")]);' > ../auth.json
cat > ../browser.cjs <<'JS'
 const {chromium}=require('playwright-core'),fs=require('fs');
function noticeParams(d){
 const token=d.get('mi_portal_notice');
 if(!token)return d;
 const raw=require('child_process').execFileSync('mysql',['-h127.0.0.1','-P33559','-uroot','-BN','mi_atomic59','-e',"SELECT option_value FROM wp_options WHERE option_name='_transient_mi_portal_notice_1_"+token.replace(/[^a-f0-9]/g,'')+"'"],{encoding:'utf8'}).trim();
 if(!raw)return d;
 const flash=JSON.parse(require('child_process').execFileSync('php',['-r','echo json_encode(unserialize(stream_get_contents(STDIN)));'],{input:raw,encoding:'utf8'}));
 return {get(k){if(k==='mi_portal_error')return flash&&flash.error?'1':'0';if(k==='mi_portal_message')return flash&&flash.message||'';return d.get(k);}};
}
async function bench(page,url,id){
 const {execFileSync:run}=require('child_process');
 const args=['-h127.0.0.1','-P33559','-uroot'];
 const db='mi_atomic59';
 const sql=q=>run('mysql',[...args,'-BN',db,'-e',q],{encoding:'utf8'}).trim();
 const check=()=>{if(sql("SELECT DATABASE()")!==db||sql("SELECT option_value FROM wp_options WHERE option_name='home'")!==url)throw Error('wrong benchmark DB')};
 check();
 const dump=run('mysqldump',[...args,'--column-statistics=0','--no-tablespaces','--single-transaction',db],{maxBuffer:32*1024*1024});
 function restore(){check();run('mysql',[...args,db],{input:dump})}
 try{
 for(const mode of ['wizard','quick','photo']){
 const wizard=mode!=='quick';
 await page.goto(url+'/?mi_portal=1&mi_portal_view='+(wizard?'create&mi_portal_edit=':'manage&mi_portal_event=')+id);
 await page.waitForTimeout(500);
 const form=page.locator('form:has(input[name="mi_portal_action"][value="'+(wizard?'create_event':'update_event')+'"])').first();
 const data=await form.evaluate(f=>[...new FormData(f)].filter(([k,v])=>typeof v==='string'));
 let fields=new URLSearchParams(data);fields.set('title','Benchmark '+mode);fields.set('lab_case','bench');
 let samples={58:[],61:[]};
 for(let i=-2;i<20;i++)for(let v of (i%2?[61,58]:[58,61])){
 restore();
 let opts={data:fields.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded'},maxRedirects:0};
 if(mode==='photo'){
 const multi=new FormData();for(let [k,val] of fields)multi.append(k,val);
 multi.append('cover_image',new Blob([fs.readFileSync('../lab.png')],{type:'image/png'}),'bench.png');opts={multipart:multi,maxRedirects:0}
 }
 opts.headers={...opts.headers,'X-Lab-Version':String(v)};
 const start=performance.now();
 const r=await page.request.post(url+'/?mi_portal=1',opts),ms=performance.now()-start;
 const h=r.headers(),d=noticeParams(new URL(h.location||url,url).searchParams);
 if(h['x-release']!==String(v)||d.get('mi_portal_error')!=='0'||sql('SELECT post_title FROM wp_posts WHERE ID='+id)!==fields.get('title'))throw Error('benchmark '+mode+' '+v+' '+h['x-release']+' '+d.get('mi_portal_message'));
 if(i>=0)samples[v].push([ms,+h['x-queries'],+h['x-tx'],+h['x-lease']]);
 }
 for(let v of [58,61])console.log('LAB bench',mode,v,JSON.stringify([0,1,2,3].map(k=>{const a=samples[v].map(x=>x[k]).sort((a,b)=>a-b);return [a[9],a[18]].map(x=>+x.toFixed(2))})));
 restore();
 }
 }finally{restore()}
}
function snapshot(id){
 const sql="SELECT * FROM wp_mi_rooms WHERE event_id="+id+" ORDER BY BINARY code; SELECT p.id,p.room_code,p.options_json FROM wp_mi_participants p JOIN wp_mi_registrations r ON r.id=p.registration_id WHERE r.event_id="+id+" ORDER BY p.id; SELECT post_title FROM wp_posts WHERE ID="+id+"; SELECT meta_key,meta_value FROM wp_postmeta WHERE post_id="+id+" AND meta_key IN ('_mi_portal_edit_version','_mi_accommodation_quantities','_mi_published_revision_id','_mi_capacity','_mi_deposit_fixed_cents','_mi_options','_mi_event_location') ORDER BY meta_key";
 const out=require('child_process').execFileSync('mysql',['-h127.0.0.1','-P33559','-uroot','-B','mi_atomic59','-e',sql],{encoding:'utf8'});
 let [rows,rest]=out.split('id\troom_code\toptions_json\n'),[people,meta]=rest.split('post_title\n');
 console.log('LAB pointer',id,meta.match(/_mi_published_revision_id\s+([0-9]+)/)?.[1],meta.match(/_mi_portal_edit_version\s+([0-9]+)/)?.[1]);
 console.log('LAB sql',id,rows.trim().split('\n').length-1,meta.slice(0,350).replaceAll('\n',' '));
 return {rows,people,meta,all:require('child_process').execFileSync('mysql',['-h127.0.0.1','-P33559','-uroot','-B','mi_atomic59','-e',`SELECT * FROM wp_posts WHERE ID=${id};SELECT * FROM wp_postmeta WHERE post_id=${id} ORDER BY meta_id;SELECT * FROM wp_mi_management_state WHERE event_id=${id};SELECT ID,post_parent FROM wp_posts WHERE post_type='attachment' ORDER BY ID;SELECT option_name,option_value FROM wp_options WHERE option_name='mi_public_slug_laboratorio59';SELECT * FROM wp_mi_event_revisions WHERE event_id=${id} ORDER BY id`],{encoding:'utf8'})}
}
(async()=>{
 const browser=await chromium.launch({executablePath:'/usr/bin/google-chrome',args:['--disable-background-networking']});
 try{
 const page=await browser.newPage({ignoreHTTPSErrors:true,serviceWorkers:'block'}),url='https://127.0.0.1:8059';
 await page.route('**/*',route=>route.request().url().startsWith(url+'/')?route.continue():route.abort());
 let [name,value]=JSON.parse(fs.readFileSync('../auth.json'));
 await page.context().addCookies([{name,value:encodeURIComponent(value),url}]);
 const incompatible=process.env.MI_ORIGINAL_MYSQL==='1';
 let failed=0;
 for(let id of JSON.parse(fs.readFileSync('../ids.json'))){
 for(let i=1;i<=3;i++){
 let res=await page.goto(url+'/?mi_portal=1&mi_portal_view=create&mi_portal_edit='+id);
 let form=page.locator('form:has(input[name="mi_portal_action"][value="create_event"])').first();
 if(!await form.count()){console.log('LAB no form',res.status(),(await page.locator('body').innerText()).slice(0,200));failed++;break}
 await page.waitForTimeout(500);
 let data=await form.evaluate(f=>{let d=new FormData(f);return [...d].filter(([k,v])=>typeof v==='string')});
 let fields=new URLSearchParams(data);
 console.log('LAB wizard',id,i,fields.get('title'),fields.get('event_edit_version'),JSON.stringify(data.filter(([k])=>/qty|inventory|overnight|accommodation|pricing_mode|economic_mode|activity_id/.test(k))));
 fields.set('title','Titolo '+id+'-'+i);
 let before=snapshot(id);
 let waiting=page.waitForResponse(r=>r.request().method()==='POST');
 await form.evaluate((f,title)=>{f.querySelector('[name=title]').value=title;HTMLFormElement.prototype.submit.call(f)},fields.get('title'));
 let result=await waiting;
 const headers=await result.allHeaders();
 const redirectArgs=new URL(headers.location||url,url).searchParams;
 const token=redirectArgs.get('mi_portal_notice');
 if(!token||headers['x-lab-notice']!==token+':'+(incompatible?'1':'0'))throw Error('missing or unexpected one-time notice '+id);
 await page.waitForURL(/mi_portal_notice=/,{waitUntil:'domcontentloaded'});
  let after=snapshot(id);
 if(incompatible){
  const redirect=new URL(headers.location||url,url);
  if(headers['x-lab-notice']!==redirect.searchParams.get('mi_portal_notice')+':1'||JSON.stringify(after)!==JSON.stringify(before))throw Error('original title unexpected');
  console.log('ORIGINAL mysql title rejected and unchanged');
  break;
 }
 if(!after.meta.startsWith(fields.get('title')+'\n')||!after.meta.includes('_mi_portal_edit_version\t'+(1+Number(fields.get('event_edit_version')))+'\n')||!after.meta.includes('_mi_published_revision_id\t'))throw Error('version or revision');
 if(before.people!==after.people|| before.rows!==after.rows)throw Error('inventory changed');
 let dest=new URLSearchParams({mi_portal_error:headers['x-lab-notice'].split(':')[1]});
 console.log('LAB response',result.status(),dest.get('mi_portal_message'),dest.get('mi_portal_error'));
 if(dest.get('mi_portal_error')!=='0'){failed++;break;}
 }
 }
for (const mode of ['wizard','quick']){
 const id=JSON.parse(fs.readFileSync('../ids.json'))[0];
 const wizard=mode==='wizard';
 for(const key of ['stale','update-error','version','meta',...(wizard?['room','w05','demand','deferred','remove0','remove300','maps','increase','email','media','slug']:[]),'rev','token','commit',...(wizard&&process.env.MI_FAULT60?['lostcover','lostack']:[]),...(wizard?['cover']:[]),'ok','replay']){
 await page.goto(url+'/?mi_portal=1&mi_portal_view='+(wizard?'create&mi_portal_edit=':'manage&mi_portal_event=')+id);
 await page.waitForTimeout(300);
 let form=page.locator('form:has(input[name="mi_portal_action"][value="'+(wizard?'create_event':'update_event')+'"])').first();
 if(!await form.count()){console.log('LAB missing',mode);failed++;break}
 let data=await form.evaluate(f=>[...new FormData(f)].filter(([k,v])=>typeof v==='string'));
 let fields=new URLSearchParams(data);
 fields.set('title','Test '+mode+' '+key);fields.set('location','Place '+key+mode);fields.set('lab_case',key);
 if(key==='stale'||key==='replay')fields.set('event_edit_version',String(+fields.get('event_edit_version')-1));
 if(wizard&&(key==='maps'||key==='ok')){fields.set('mi_maps_place_alias','posto1');fields.set('mi_maps_place_url','https://www.google.com/maps/place/Lab')}
 if(key==='email'){fields.set('mi_confirmation_mode','custom');fields.set('confirmation_email_subject','Lab modifica');}
 if(key==='slug'){fields.set('public_slug','laboratorio59');fields.set('lab_case','rev')}
 if(key==='media')fields.set('lab_case','rev');
 if(key==='increase'){fields.set('lab_case','rev');fields.set('accommodation_qty[SINGOLA]','301')}
 if(['demand','deferred','remove0','remove300'].includes(key))fields.set('economic_change_confirmed','1');
 if(key==='demand')fields.set('accommodation_management','ON_DEMAND');
 if(key==='deferred')fields.set('accommodation_inventory_mode','DEFERRED');
 if(key.startsWith('remove')){
 fields.set('accommodations[]','TRIPLA');fields.set('accommodation_price[TRIPLA]','60,00');
 fields.set('accommodation_qty[TRIPLA]','1');fields.set('accommodation_qty[SINGOLA]',key.slice(6));
 }
 if(key==='w05'){fields.delete('overnight');fields.set('economic_change_confirmed','1')}
 let before=snapshot(id);
 if(wizard&&key==='update-error'){let f=new URLSearchParams(fields);f.delete('mi_portal_nonce');fs.writeFileSync('../update.form',f.toString(),{mode:0o600})}
 let opts={data:fields.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded'},maxRedirects:0};
 if(['media','cover','lostcover','lostack'].includes(key)){
  const multi=new FormData();
  for(let [k,v] of fields)multi.append(k,v);
  multi.append('cover_image',new Blob([fs.readFileSync('../lab.png')],{type:'image/png'} ),key==='lostack'?'retained.png':key==='lostcover'?'interrupted.png':key==='cover'?'confirmed.png':'lab-new.png');
  opts={multipart:multi,maxRedirects:0};
 }
 const images=()=>Object.fromEntries(fs.readdirSync('wp-content/uploads',{recursive:true}).filter(x=>/\.png$/i.test(x)).map(x=>[x,require('crypto').createHash('sha256').update(fs.readFileSync('wp-content/uploads/'+x)).digest('hex')]));
 const previous=images();
 let result=await page.request.post(url+'/?mi_portal=1',opts);
 let after=snapshot(id),h=result.headers(),d=noticeParams(new URL(h.location||url,url).searchParams);
 let ok=key==='ok'||key==='cover',hit=!['cover','stale','replay','w05','demand','deferred','remove0','remove300','ok'].includes(key);
 let pass=h['x-lab']===(hit?'1':'0')+'-0-1' && d.get('mi_portal_error')===(ok?'0':'1') && (ok?after.meta.startsWith(fields.get('title')+'\n'):JSON.stringify(before)===JSON.stringify(after));
 if(ok)pass=pass&&after.meta.includes('_mi_portal_edit_version\t'+(1+Number(fields.get('event_edit_version')))+'\n')&&after.meta.includes('_mi_published_revision_id\t');
 if(key==='room')pass=pass&&/^ROLLBACK TO SAVEPOINT mi_inventory(?:_[0-9a-f]{24})?,ROLLBACK$/.test(h['x-rollbacks']);
 if(key==='remove300')pass=pass&&/tipologia|impegn/.test(d.get('mi_portal_message'));
 if(['demand','deferred','remove0','w05'].includes(key))pass=pass&&/impegn/i.test(d.get('mi_portal_message'));
 if(['lostcover','lostack'].includes(key)){
  const current=images();
  const intact=Object.keys(previous).length>0&&Object.entries(previous).every(([k,v])=>v===current[k]);
  const additions=Object.keys(current).filter(x=>!previous[x]);
  const kept=additions.filter(x=>x.includes('retained'));
  const sql=q=>require('child_process').execFileSync('mysql',['-h127.0.0.1','-P33559','-uroot','-BN','mi_atomic59','-e',q],{encoding:'utf8'}).trim();
  const refs=sql("SELECT a.meta_value,b.meta_value FROM wp_postmeta t JOIN wp_postmeta a ON a.post_id=t.meta_value AND a.meta_key='_wp_attached_file' JOIN wp_postmeta b ON b.post_id=t.meta_value AND b.meta_key='_wp_attachment_metadata' WHERE t.post_id="+id+" AND t.meta_key='_thumbnail_id'");
  if(key==='lostack')pass=h['x-lab']==='1-0-1'&&d.get('mi_portal_error')==='1'&&after.meta.startsWith(fields.get('title')+'\n')&&kept.length>=2&&kept.every(x=>refs.includes(x.split('/').pop())&&fs.statSync('wp-content/uploads/'+x).size>0);
  else pass=pass&&!additions.length;
  pass=pass&&intact;
  const files=fs.readdirSync('wp-content/uploads',{recursive:true}).filter(x=>x.includes('interrupted'));
  const uncertain=/incerto.*ricarica.*verifica/i.test(d.get('mi_portal_message'));
  console.log('COVER60',key,intact,kept.length,result.status(),h['x-lab'],JSON.stringify(before)===JSON.stringify(after),uncertain,files.length);
  pass=pass&&uncertain&&!files.length;
 }
 if(key==='media'){
  const files=fs.readdirSync('wp-content/uploads',{recursive:true}).filter(x=>x.includes('lab-new'));
  console.log('LAB M01 files',JSON.stringify(files));
  if(files.length)pass=false
 }
 if(key==='cover')pass=pass&&after.all!==before.all&&fs.readdirSync('wp-content/uploads',{recursive:true}).some(x=>x.includes('confirmed'));
 if(wizard&&key==='ok')pass=pass&&after.all.includes('posto1')&&after.all.includes('https://www.google.com/maps/place/Lab');
 if(incompatible){
  if(h['x-lab']!=='0-0-1'||d.get('mi_portal_error')!=='1'||JSON.stringify(before)!==JSON.stringify(after))failed++;
  console.log('ORIGINAL mysql',mode,key,h['x-lab'],d.get('mi_portal_message'));
  continue;
 }
 console.log('LAB case',mode,key,pass?'PASS':'FAIL',h['x-lab'],d.get('mi_portal_message'));
 if(!pass)failed++;
 }
}
for(const key of ['plain-ok','insert-error','copy-reject','new-reject','new-ok','copy-ok']){
 let id=JSON.parse(fs.readFileSync('../ids.json'))[0];
 await page.goto(url+'/?mi_portal=1&mi_portal_view=create&mi_portal_edit='+id);
 await page.waitForTimeout(300);
 let form=page.locator('form:has(input[name="mi_portal_action"][value="create_event"])').first();
 let data=await form.evaluate(f=>[...new FormData(f)].filter(([k,v])=>typeof v==='string'));
 let fields=new URLSearchParams(data);
 fields.set('event_id','0');fields.delete('draft_event_id');fields.delete('public_slug');fields.delete('mi_maps_place_url');fields.delete('mi_maps_place_alias');
 fields.set('copy_event_id',key.startsWith('copy')?String(id):'0');
 if(key==='plain-ok'){
  fields.delete('overnight');
  for(const k of [...fields.keys()])if(k.startsWith('accommodation'))fields.delete(k);
 }
 fields.set('title','Draft '+key);fields.set('lab_case',key);
 const sql=q=>require('child_process').execFileSync('mysql',['-h127.0.0.1','-P33559','-uroot','-BN','mi_atomic59','-e',q],{encoding:'utf8'}).trim();
 if(key==='insert-error'){let f=new URLSearchParams(fields);f.delete('mi_portal_nonce');fs.writeFileSync('../insert.form',f.toString(),{mode:0o600})}
 let before=sql('SELECT COUNT(*) FROM wp_posts');
 let r=await page.request.post(url+'/?mi_portal=1',{data:fields.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded'},maxRedirects:0});
 let h=r.headers(),d=noticeParams(new URL(h.location||url,url).searchParams);
 let ok=key.endsWith('ok');
 let created=sql("SELECT ID FROM wp_posts WHERE post_title='Draft "+key+"' AND post_status='draft'");
 let pass=h['x-lab']?.endsWith('-0-1')&&d.get('mi_portal_error')===(ok?'0':'1') && (ok?!!created&&sql('SELECT COUNT(*) FROM wp_mi_rooms WHERE event_id='+Number(created))===(key==='plain-ok'?'0':'300'):before===sql('SELECT COUNT(*) FROM wp_posts')&&h['x-lab']==='1-0-1');
 if(incompatible){
  if(d.get('mi_portal_error')!=='1'||created||before!==sql('SELECT COUNT(*) FROM wp_posts'))failed++;
  console.log('ORIGINAL mysql draft',key,h['x-lab'],d.get('mi_portal_message'));
  continue;
 }
 console.log('LAB draft',key,pass?'PASS':'FAIL',h['x-lab'],d.get('mi_portal_message'));
 if(!pass)failed++;
}
if(!incompatible){
 const sql=q=>require('child_process').execFileSync('mysql',['-h127.0.0.1','-P33559','-uroot','-BN','mi_atomic59','-e',q],{encoding:'utf8'}).trim();
 const id=Number(sql("SELECT ID FROM wp_posts WHERE post_title='Draft new-ok' AND post_status='draft'"));
 if(!id)throw Error('legacy draft missing');
 sql("DELETE FROM wp_postmeta WHERE post_id="+id+" AND meta_key='_mi_accommodation_inventory_mode'");
 await page.goto(url+'/?mi_portal=1&mi_portal_view=create&mi_portal_edit='+id);
 await page.waitForTimeout(300);
 let form=page.locator('form:has(input[name="mi_portal_action"][value="create_event"])').first();
 let fields=new URLSearchParams(await form.evaluate(f=>[...new FormData(f)].filter(([k,v])=>typeof v==='string')));
 fields.delete('accommodation_inventory_mode');fields.delete('accommodation_qty[SINGOLA]');
 fields.set('accommodations[]','TRIPLA');fields.set('accommodation_price[TRIPLA]','60,00');
 fields.set('economic_change_confirmed','1');
 let r=await page.request.post(url+'/?mi_portal=1',{data:fields.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded'},maxRedirects:0});
 let d=noticeParams(new URL(r.headers().location||url,url).searchParams);
 let options=sql("SELECT meta_value FROM wp_postmeta WHERE post_id="+id+" AND meta_key='_mi_options'");
 let pass=d.get('mi_portal_error')==='0'&&!options.includes('alloggio-singola')&&options.includes('alloggio-tripla')&&!sql("SELECT meta_value FROM wp_postmeta WHERE post_id="+id+" AND meta_key='_mi_accommodation_inventory_mode'");
 console.log('LAB C06',pass,d.get('mi_portal_message'));
 if(!pass)failed++;
}
if(fs.existsSync('../wp58'))await bench(page,url,JSON.parse(fs.readFileSync('../ids.json'))[0]);
if(failed)throw Error('failed checks '+failed);
 }finally{await browser.close()}
})().catch(e=>{console.error(e.message);process.exitCode=1})
JS
status=0
cat > ../native.php <<'PHP'
<?php
require getcwd().'/wp-load.php';
wp_set_current_user(1);
if(DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||!DISABLE_WP_CRON||!WP_HTTP_BLOCK_EXTERNAL)exit(2);
$case=$argv[1];
if(strpos($case,'native')===0){
 $id=wp_insert_post(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'draft','post_title'=>'Before']);
 update_post_meta($id,'_mi_capacity',30);
 $_POST=['mi_event_nonce'=>wp_create_nonce('mi_save_event'),'mi_capacity'=>42,'mi_maps_place_alias'=>'posto9','mi_maps_place_url'=>'bad'];
 if(get_post_type_object(MI_Event_Post_Type::EVENT_TYPE)->show_in_rest)exit(6);
 if($case==='native-valid')unset($_POST['mi_maps_place_alias'],$_POST['mi_maps_place_url']);
 if($case==='native-autosave')define('DOING_AUTOSAVE',true);
 if($case==='native')add_filter('wp_insert_post_empty_content',static function($empty,$data)use($id){
  if($id!==($data['ID']??0))return $empty;
  $db=new mysqli('127.0.0.1','root','','mi_atomic59',33559);
  $db->query("UPDATE wp_posts SET post_title='Concurrent' WHERE ID=$id");
  $db->close();
  return $empty;
 },1,2);
 $result=wp_update_post(['ID'=>$id,'post_title'=>'Native'],true);
 clean_post_cache($id);
 echo 'LAB N01 '.json_encode([$case,get_post_field('post_title',$id,'raw'),get_post_meta($id,'_mi_capacity',true),get_transient('mi_publication_error_1')],JSON_UNESCAPED_UNICODE)."\n";
 $expected=['native'=>'Concurrent','native-alone'=>'Before','native-valid'=>'Native','native-autosave'=>'Native'];
 $good=in_array($case,['native-valid','native-autosave'],true);
 exit(get_post_field('post_title',$id,'raw')===$expected[$case] && (int)get_post_meta($id,'_mi_capacity',true)===($case==='native-valid'?42:30) && is_wp_error($result)!==$good ? 0:7);
}
if($case==='cancel'){
 $id=wp_insert_post(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_status'=>'draft','post_title'=>'Cancel']);
 $wpdb->update($wpdb->posts,['post_status'=>'publish'],['ID'=>$id]);clean_post_cache($id);
 file_put_contents('../cancel-id',$id);
}else $id=(int)file_get_contents('../cancel-id');
$archive=strpos($case,'archive')===0;
$hit=false;
if($case==='archive')add_filter('update_post_metadata',function($v,$post,$key)use(&$hit){if($key==='_mi_event_archived_at'){$hit=true;return false;}return $v;},20,3);
if($case==='cancel')add_filter('wp_insert_post_data',function($data,$raw)use(&$hit,$id){if(($raw['ID']??0)==$id && $data['post_status']==='draft'){$data['post_status']='publish';$hit=true;}return $data;},100,2);
add_filter('wp_redirect',function($url)use($id,$case,$archive,&$hit){
 parse_str(parse_url($url,PHP_URL_QUERY),$args);$args=lab_notice59($args);clean_post_cache($id);
 $done=$archive?(bool)get_post_meta($id,'_mi_event_archived_at',true):get_post_status($id)==='draft';
 echo 'LAB N02 '.json_encode([$case,$hit,$done,$args['mi_portal_error']??null,$args['mi_portal_message']??''],JSON_UNESCAPED_UNICODE)."\n";
 exit(!lab_transaction59()&&lab_consistent59($id)&&($hit!==$done)&&($args['mi_portal_error']??null)===($done?'0':'1')?0:1);
});
$_SERVER['REQUEST_METHOD']='POST';
$_POST=$_REQUEST=['mi_portal_action'=>$archive?'archive_event':'cancel_event','event_id'=>$id,'confirm_cancellation'=>1,'mi_portal_nonce'=>wp_create_nonce('mi_portal_manage_event_'.$id)];
MI_Portal::handle_actions();
exit(3);
PHP
lab_publication(){
# Publication uses a separate copy of the WordPress tree with a local transport double.
mkdir ../publication
cp -aL . ../publication/
(
cd ../publication || exit 1
python3 - <<'PY' || exit 1
from pathlib import Path
p=Path("wp-content/plugins/modulo-iscrizioni/includes/class-mi-event-workspace-sync.php")
s=p.read_text()
needle="MI_Workspace_Client::request( 'PROIETTA_EVENTO', $request['payload'] )"
assert needle in s
p.write_text(s.replace(needle,"lab_prepare59($event_id,$request['payload']['sheet_id'])"))
PY
cat > ../pub.php <<'PHP'
<?php
require getcwd().'/wp-load.php';
wp_set_current_user(1);
if(DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||!DISABLE_WP_CRON||!WP_HTTP_BLOCK_EXTERNAL)exit(2);
$case=$argv[1];
$id=(int)json_decode(file_get_contents('../ids.json'))[1];
$called=0;
function lab_prepare59($event,$prior){
 global $called,$case;
 ++$called;
 if($case==='P01')return new WP_Error('lab','LAB refusal');
 if($case==='P02')update_post_meta($event,'_mi_portal_edit_version',1+(int)get_post_meta($event,'_mi_portal_edit_version',true));
 $sheet='SyntheticLabSheet00000000001';
 $alloc='../sheet60-'.$event;
 if($prior===''){
  if(file_exists($alloc))throw new Exception('duplicate creation');
  file_put_contents($alloc,'one');
  echo "SHEET60 create $case\n";
 }else{
  if($prior!==$sheet||!file_exists($alloc))throw new Exception('sheet mismatch');
  echo "SHEET60 reuse $case\n";
 }
 return ['id_foglio'=>$sheet,'url_foglio'=>'https://docs.google.com/spreadsheets/d/'.$sheet.'/edit'];
}
if($case==='P01'){
 update_option('mi_email_segreteria_eventi','lab@example.invalid');
 $wpdb->update($wpdb->posts,['post_status'=>'draft'],['ID'=>$id]);
 clean_post_cache($id);
 foreach(['pricing_mode'=>'ZERO','economic_mode'=>'FULL_PAYMENT','payment_methods'=>['CASH'],'payment_deadline_at'=>'2030-06-15T10:00','full_payment_deadline_at'=>'2030-06-15T10:00'] as $k=>$v)update_post_meta($id,'_mi_'.$k,$v);
 delete_post_meta($id,'_mi_workspace_event_pending');
 delete_post_meta($id,'_mi_published_revision_id');
}
if($case==='P01'){
 foreach(['options'=>[],'ticket_types'=>[['code'=>'standard','name'=>'Iscrizione','price_cents'=>0,'max_per_order'=>10,'capacity'=>0]],'overnight_enabled'=>'0','accommodation_management'=>'ON_DEMAND'] as $k=>$v)update_post_meta($id,'_mi_'.$k,$v);
}
if($case==='duplicate'){
 $outbox=fn()=>$wpdb->get_results("SELECT recipient,status,payload_json FROM wp_mi_email_outbox WHERE template_type='EVENT_MANAGER_READY' AND JSON_EXTRACT(payload_json,'$.event_id')=$id",ARRAY_A);
 $first=$outbox();
 update_post_meta($id,'_mi_publication_notification_pending',1);
 MI_Spedizione_Email::riprova_pubblicazione($id);
 $after=$outbox();
 $payload=json_decode($first[0]['payload_json']??'{}',true);
 $text=html_entity_decode(json_encode($payload,JSON_UNESCAPED_SLASHES));
 $links=strpos($text,MI_Shortcode::url_iscrizione($id))!==false && strpos($text,MI_Portal_Management::url($id))!==false;
 $recipient=($first[0]['recipient']??'')==='lab@example.invalid';
 echo 'LAB outbox '.json_encode([count($first),count($after),$recipient,$links,$first[0]['status']??'missing'])."\n";
 if(count($first)!==1||$after!==$first||!$recipient||!$links||$first[0]['status']!=='PREVIEW')exit(4);
}
$hit=0;
if($case==='P03')add_filter('update_post_metadata',function($v,$post,$k)use(&$hit){if($k==='_mi_published_revision_id'){$hit++;return false;}return $v;},PHP_INT_MAX,3);
add_filter('wp_redirect',function($url)use($id,$case,&$called,&$hit){
 global $wpdb;
 parse_str(parse_url($url,PHP_URL_QUERY),$args);$args=lab_notice59($args);
 clean_post_cache($id);
 if(!lab_consistent59($id))exit(8);
 $meta=fn($k)=>get_post_meta($id,'_mi_'.$k,true);
 $state=[get_post_status($id),$meta('economic_mode'),(bool)$meta('operational_sheet_id'),(bool)$meta('workspace_event_pending'),(bool)$meta('published_revision_id')];
 echo 'LAB publication '.json_encode([$case,$called,$hit,$state,$args['mi_portal_message']??''],JSON_UNESCAPED_UNICODE)."\n";
 if(getenv('MI_ORIGINAL_MYSQL')==='1'&&$case==='P04'){
  exit($called===1&&!lab_transaction59()&&$state[0]==='draft'&&!$state[3]&&!$state[4]&&($args['mi_portal_error']??'')==='1'?0:1);
 }
 $published=in_array($case,['P04','duplicate'],true);
 $ok=$called===($case==='duplicate'?0:1)&&!lab_transaction59()&&($case!=='P03'||$hit>0)&&($published?$state===['publish','REGISTRATION_ONLY',true,true,true]:($state[0]==='draft'&&$state[1]==='FULL_PAYMENT'&&!$state[3]&&!$state[4]));
 exit($ok?0:1);
});
$_SERVER['REQUEST_METHOD']='POST';
$_POST=$_REQUEST=['mi_portal_action'=>'publish_event_portal','event_id'=>$id,'mi_portal_nonce'=>wp_create_nonce('mi_portal_publish_event_'.$id)];
MI_Portal::handle_actions();
exit(3);
PHP
cases=(P01 P02 P03 P04 duplicate)
if [[ ${MI_ORIGINAL_MYSQL:-0} == 1 ]]; then cases=(P01 P04); fi
for c in "${cases[@]}"; do php ../pub.php "$c" || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }; done
exit "$status"
) || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }

}
cat > ../functional.php <<'PHP'
<?php
require getcwd().'/wp-load.php';
if(DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||!DISABLE_WP_CRON||!WP_HTTP_BLOCK_EXTERNAL)exit(2);
wp_set_current_user(1);
$id=(int)json_decode(file_get_contents('../ids.json'))[0];
function verify_tx_case($r,$label,$check){
 $ok=!is_wp_error($r)&&$check&&!lab_transaction59()&&lab_consistent59($GLOBALS['id']);
 echo "TX $label ".($ok?'OK':(is_wp_error($r)?$r->get_error_code():($r['message']??'failed')))."\n";
 if(!$ok)$GLOBALS['bad']=1;
}
$probe=wp_insert_post(['post_type'=>MI_Event_Post_Type::EVENT_TYPE,'post_title'=>'TX inventory fixture'],true);
if(is_wp_error($probe)||!$probe)exit(2);
$count=fn()=>(int)$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_rooms WHERE event_id=$probe");
$resize=fn($n)=>MI_Room_Availability::apply_inventory_change($probe,'1','PREBOOKED','KNOWN',['SINGOLA'=>$n]);
$broken=getenv('MI_ORIGINAL_MYSQL')==='1';
foreach([2,3] as $qty){
 $result=$resize($qty);
 $ok=($broken?is_wp_error($result):true===$result)&&$count()===($broken?0:$qty)&&!lab_transaction59()&&lab_consistent59($probe);
 echo "TX inventory $qty persisted=".$count()." error=".(int)is_wp_error($result)."\n";
 if(!$ok)$GLOBALS['bad']=1;
}
if(class_exists('MI_Transaction')){
 $wpdb->query('START TRANSACTION');
 $wpdb->query('SAVEPOINT mi_inventory');
 $result=$resize(4);
 if(true!==$result||$count()!==4||!lab_transaction59())throw new Exception('outer transaction');
 if(false===$wpdb->query('ROLLBACK TO SAVEPOINT mi_inventory')||$count()!==3)throw new Exception('caller savepoint');
 $wpdb->query('ROLLBACK');
 $wpdb->query('SET autocommit=0');
 try{
  $t=new MI_Transaction;
  $t->active();
  throw new LogicException('unsafe state accepted');
 }catch(RuntimeException $e){
  if($e->getMessage()!=='session')throw $e;
 }finally{
  $wpdb->query('ROLLBACK');
  $wpdb->query('SET autocommit=1');
 }
 $original=$wpdb;
 $other=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
 $original->query('START TRANSACTION');
 $other->query('START TRANSACTION');
 $guard=new MI_Transaction();
 $guard->expect(true);
 try{
  $GLOBALS['wpdb']=$other;
  $guard->control('COMMIT',true,false);
  throw new LogicException('writer change accepted');
 }catch(RuntimeException $e){
  if($e->getMessage()!=='session'||!lab_transaction59())throw $e;
 }finally{
  $GLOBALS['wpdb']=$original;
  $other->query('ROLLBACK');
  $other->close();
 }
 $guard->expect(true);
 $wpdb->query('ROLLBACK');
 echo "TX writer change OK\n";
 echo "TX external and unknown OK\n";
}
// R02 may already have released a place. Establish exactly 298 commitments.
$need60=MI_Room_Availability::required_by_group(MI_Room_Availability::snapshot($id))['SINGOLA'];
$release60=$need60-298;
if($release60<0||$release60>2)throw new Exception('W08 unexpected initial occupancy');
echo "W08 initial=$need60 release=$release60\n";
if($release60)$wpdb->query("UPDATE wp_mi_registrations SET capacity_released_at=NOW() WHERE event_id=$id AND capacity_released_at IS NULL ORDER BY id DESC LIMIT $release60");
if(MI_Room_Availability::required_by_group(MI_Room_Availability::snapshot($id))['SINGOLA']!=298)throw new Exception('W08 precondition');
$wpdb->query("UPDATE wp_mi_participants SET room_code='' WHERE registration_id IN (SELECT id FROM wp_mi_registrations WHERE event_id=$id AND capacity_released_at IS NOT NULL)");
$max=(int)$wpdb->get_var("SELECT MAX(id) FROM wp_mi_registrations");
$i=999;

  $person=['first_name'=>'Labo','last_name'=>'Prova','phone'=>'+393331234567','email'=>"lab$i@example.invalid"];
  $person['fields']=['phone'=>$person['phone'],'email'=>$person['email']];
  $result=MI_Registration_Service::create($id,['buyer'=>$person,'tickets'=>['standard'=>1],'privacy_accepted'=>true,'confirm_duplicate'=>true,'participants'=>[$person+['ticket_type_code'=>'standard','ticket_index'=>1,'options'=>['alloggio-singola'=>1]]]],wp_generate_uuid4(),false,'PUBLIC_FORM',true);
$row=$wpdb->get_row("SELECT id,order_code FROM wp_mi_registrations WHERE id>$max AND event_id=$id");
verify_tx_case($result,'public',(bool)$row);
if(!$row)exit(1);
$rid=(int)$row->id;
$room=fn()=>(string)$wpdb->get_var("SELECT room_code FROM wp_mi_participants WHERE registration_id=$rid");
foreach(['','S299','S300'] as $dest){
 if($dest===$room())continue;
 $patch=['order_code'=>$row->order_code,'number'=>1,'key'=>'room','before'=>$room(),'after'=>$dest,'type'=>'alloggio-singola'];
 $r=MI_Management_Service::save_sheet($id,[$patch],'wp_1_'.wp_generate_uuid4(),'ROOM_ASSIGN');
 verify_tx_case($r,"assignment $dest",!is_wp_error($r)&&!empty($r['saved'])&&$room()===$dest);
}
$r=MI_Payment_Ledger::save($rid,['request_id'=>'wp_1_'.wp_generate_uuid4(),'participant_ids'=>json_encode([(int)$wpdb->get_var("SELECT id FROM wp_mi_participants WHERE registration_id=$rid")]),'rata'=>'FULL','importo'=>'10','tipo'=>'INCASSO','metodo'=>'BONIFICO','data'=>current_time('Y-m-d')]);
verify_tx_case($r,'payment',!is_wp_error($r)&&!empty($r['saved'])&&MI_Payment_Ledger::net_paid($rid)===1000);
if(class_exists('MI_Transaction')){
 $payment60=$r['payment_id'];
 $i=998;

  $person=['first_name'=>'Labo','last_name'=>'Prova','phone'=>'+393331234567','email'=>"lab$i@example.invalid"];
  $person['fields']=['phone'=>$person['phone'],'email'=>$person['email']];
  $result=MI_Registration_Service::create($id,['buyer'=>$person,'tickets'=>['standard'=>1],'privacy_accepted'=>true,'confirm_duplicate'=>true,'participants'=>[$person+['ticket_type_code'=>'standard','ticket_index'=>1,'options'=>['alloggio-singola'=>1]]]],wp_generate_uuid4(),false,'PUBLIC_FORM',true);

 $second=$wpdb->get_row("SELECT id,order_code FROM wp_mi_registrations WHERE id>$rid AND event_id=$id");
 verify_tx_case($result,'second',(bool)$second);
 if(!$second)exit(1);
 $otherRoom=fn()=>(string)$wpdb->get_var("SELECT room_code FROM wp_mi_participants WHERE registration_id=".(int)$second->id);
 $patch2=['order_code'=>$second->order_code,'number'=>1,'key'=>'room','before'=>$otherRoom(),'after'=>'S299','type'=>'alloggio-singola'];
 if($otherRoom()!=='S299'){
  $result=MI_Management_Service::save_sheet($id,[$patch2],'wp_1_'.wp_generate_uuid4(),'ROOM_ASSIGN');
  verify_tx_case($result,'second-room',$otherRoom()==='S299');
 }
 $patch['before']='S300';$patch['after']='S299';
 $patch2['before']='S299';$patch2['after']='S300';
 $r=MI_Management_Service::save_sheet($id,[$patch,$patch2],'wp_1_'.wp_generate_uuid4(),'ROOM_SWAP');
 verify_tx_case($r,'swap',!is_wp_error($r)&&!empty($r['saved'])&&$room()==='S299'&&$otherRoom()==='S300');
 $count60=fn()=>MI_Room_Availability::required_by_group(MI_Room_Availability::snapshot($id))['SINGOLA'];
 $start=$count60();
 $reverse=MI_Payment_Ledger::save($rid,['request_id'=>'wp_1_'.wp_generate_uuid4(),'participant_ids'=>json_encode([(int)$wpdb->get_var("SELECT id FROM wp_mi_participants WHERE registration_id=$rid")]),'reverses_payment_id'=>$payment60,'importo'=>'10','tipo'=>'STORNO','metodo'=>'BONIFICO','data'=>current_time('Y-m-d'),'nota'=>'Lab']);
 $mid=$count60();
 verify_tx_case($reverse,'W08 reversal',!is_wp_error($reverse)&&!empty($reverse['saved'])&&MI_Payment_Ledger::net_paid($rid)===0&&$mid===$start);
 $cancel=MI_Registration_Service::cancel_registration($rid,'ADMIN',false,false);
 $end=$count60();
 verify_tx_case($cancel,"W08 cancellation $start/$mid/$end",$start==300&&$end==299&&$wpdb->get_var("SELECT COUNT(*) FROM wp_mi_registrations WHERE id=$rid AND status='CANCELLED' AND capacity_released_at IS NOT NULL")==1);
}
exit($GLOBALS['bad']??0);
PHP
# Different runners for the reference and the candidate. No shared DB or cache.
if [[ -d "$RUNNER_TEMP/original59" ]]; then
 echo 'BEGIN original v3.29.59'
 ln -sfn "$RUNNER_TEMP/original59/wordpress-plugin/modulo-iscrizioni" wp-content/plugins/modulo-iscrizioni
 if [[ ${LAB_ENGINE:-} == mysql:8.0.46 ]]; then
  export MI_ORIGINAL_MYSQL=1
  node ../browser.cjs || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
 else
  node ../browser.cjs || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
 fi
 php ../functional.php || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
 lab_publication
 mv ../publication ../original-publication
 for c in cancel retry archive archive-retry; do timeout 30 php ../native.php "$c" || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }; done
 exit "$status"
fi
echo 'BEGIN candidate'
MI_FAULT60=yes node ../browser.cjs || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
if [[ "${LATENCY60:-}" == yes ]]; then
 t="$GITHUB_WORKSPACE/wordpress-plugin/tests/atomic59"
 cp "$t/latency.cjs" ../latency.cjs
 python3 "$t/latency.py"
 node ../latency.cjs || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
 ln -sfn "$GITHUB_WORKSPACE/wordpress-plugin/modulo-iscrizioni" wp-content/plugins/modulo-iscrizioni
 cp ../wpdb.orig wp-includes/class-wpdb.php
fi
cat > ../race.php <<'PHP'
<?php
require getcwd().'/wp-load.php';
if(DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||!DISABLE_WP_CRON||!WP_HTTP_BLOCK_EXTERNAL)exit(2);
$id=(int)json_decode(file_get_contents('../ids.json'))[0];
function demand59($v,$msg){if(!$v)throw new RuntimeException($msg);}
function wait59($cb){$end=microtime(true)+8;while(!$cb()){demand59(microtime(true)<$end,'barrier timeout');usleep(10000);clearstatcache();}}
$_POST=['mi_maps_place_alias'=>'posto29','mi_maps_place_url'=>'https://www.google.com/maps/place/Lab29'];
if(($argv[1]??'')==='alias'){
 $other=(int)json_decode(file_get_contents('../ids.json'))[1];
 file_put_contents('../alias-worker',$wpdb->get_var('SELECT CONNECTION_ID()'));
 $r=MI_Place_Links::save_from_request($other);
 exit(is_wp_error($r)&&$r->get_error_code()==='mi_maps_place_taken'?0:5);
}
if($argc>1){
 $version=(int)$argv[1];
 if(($argv[2]??'')==='B'){
  $save=new MI_Portal_Event_Save;
  $save->begin($id,$version,'publish');
  update_post_meta($id,'_mi_portal_edit_version',$version+1);
  update_post_meta($id,'_mi_event_location',"Race B $version");
  $obs=new mysqli('127.0.0.1','root','','mi_atomic59',33559);
  $cid=(int)$argv[3];
  touch('../held'.$version);
  wait59(fn()=>$obs->query("SELECT COUNT(*) FROM information_schema.processlist WHERE id=$cid AND info LIKE 'SELECT post_status,post_type%FOR UPDATE%'")->fetch_row()[0]>0);
  demand59((int)$obs->query("SELECT meta_value FROM wp_postmeta WHERE post_id=$id AND meta_key='_mi_portal_edit_version'")->fetch_row()[0]===$version,'dirty SQL B');
  $save->revision();$save->commit('publish');$save->after(false);exit;
 }
 $save=new MI_Portal_Event_Save;
 $cid=$wpdb->get_var('SELECT CONNECTION_ID()');
 file_put_contents('../waiting'.$version,$cid);
 try{$save->begin($id,$version,'publish');$save->abort();exit(3);}
 catch(MI_Event_Save_Rejected $e){$save->failure($e);exit(strpos($e->getMessage(),'Versione')===0?0:4);}
}
$observer=new mysqli('127.0.0.1','root','','mi_atomic59',33559);
$read=fn()=>$observer->query("SELECT meta_value FROM wp_postmeta WHERE post_id=$id AND meta_key='_mi_portal_edit_version'")->fetch_row()[0];
$save=new MI_Portal_Event_Save;
$wpdb->query('START TRANSACTION');
try{$save->begin($id,(int)$read(),'publish');throw new Exception('nested accepted');}
catch(RuntimeException $e){demand59($e->getMessage()==='nested' && lab_transaction59()==1,'nested');}
$wpdb->query('ROLLBACK');
echo "LAB R04 nested PASS\n";
foreach(['A','B'] as $winner){
 for($i=0;$i<20;$i++){
  $version=(int)$read();
  if($winner==='B'){
   $cid=$wpdb->get_var('SELECT CONNECTION_ID()');
   $p=proc_open([PHP_BINARY,__FILE__,(string)$version,'B',(string)$cid],[],$pipes);
   wait59(fn()=>file_exists('../held'.$version));
   $save=new MI_Portal_Event_Save;
   try{$save->begin($id,$version,'publish');throw new Exception('stale accepted');}
   catch(MI_Event_Save_Rejected $e){$save->failure($e);demand59(strpos($e->getMessage(),'Versione')===0,'stale B');}
   demand59(proc_close($p)===0&&(int)$read()===$version+1,'race B');
   clean_post_cache($id);continue;
  }
  $save=new MI_Portal_Event_Save;
  $save->begin($id,$version,'publish');
  update_post_meta($id,'_mi_portal_edit_version',$version+1);
  update_post_meta($id,'_mi_event_location',"Race $winner $version");
  $p=proc_open([PHP_BINARY,__FILE__,(string)$version],[], $pipes);
  wait59(fn()=>is_file('../waiting'.$version)&&filesize('../waiting'.$version)>0);
  $cid=(int)file_get_contents('../waiting'.$version);
  wait59(fn()=>$observer->query("SELECT COUNT(*) FROM information_schema.processlist WHERE id=$cid AND info LIKE 'SELECT post_status,post_type%FOR UPDATE%'")->fetch_row()[0]>0);
  demand59((int)$read()===$version,'dirty SQL');
  $save->revision();$save->commit('publish');$save->after(false);
  MI_Event_Deletion::release($id);
  demand59(proc_close($p)===0 && (int)$read()===$version+1,'race result');
 }
 echo "LAB R01 coordinator $winner 20/20\n";
}
$observer->query('ALTER TABLE wp_mi_rooms ENGINE=MyISAM');
try{
 $save=new MI_Portal_Event_Save;
 try{$save->begin($id,(int)$read(),'publish');throw new Exception('engine accepted');}
 catch(RuntimeException $e){demand59($e->getMessage()==='engine' && !lab_transaction59(),'engine');}
 echo "LAB R04 engine PASS\n";
}finally{$observer->query('ALTER TABLE wp_mi_rooms ENGINE=InnoDB');}
$name='mi_event_'.md5($wpdb->prefix.':'.$id);
demand59($observer->query("SELECT GET_LOCK('$name',0)")->fetch_row()[0]==1,'lock fixture');
$busy=MI_Event_Deletion::enter($id);
$observer->query("SELECT RELEASE_LOCK('$name')");
demand59(is_wp_error($busy)&&$busy->get_error_code()==='mi_event_busy'&&$busy->get_error_data()['status']===409,'occupied');
echo "LAB R04 busy 409 PASS\n";
$rev=fn()=>$observer->query("SELECT meta_value FROM wp_postmeta WHERE post_id=$id AND meta_key='_mi_published_revision_id'")->fetch_row()[0];
$old=$rev();
wp_clear_scheduled_hook('mi_sync_workspace_event',[$id]);
$called=false;
$block=function($pre,$event)use(&$called){if($event->hook==='mi_sync_workspace_event'){$called=true;return false;}return $pre;};
add_filter('pre_schedule_event',$block,99,2);
$save=new MI_Portal_Event_Save;
$save->begin($id,(int)$read(),'publish');$save->revision();$save->commit('publish');$warning60=$save->after(false);
remove_filter('pre_schedule_event',$block,99);
demand59(strpos($warning60,'coda')!==false&&!lab_transaction59(),'post-commit warning');
echo "W13 post-commit warning OK\n";
demand59($old && $old===$rev(),'hash reuse');
echo "LAB E06 same pointer PASS\n";
demand59($called && !wp_next_scheduled('mi_sync_workspace_event',[$id]) && get_post_meta($id,'_mi_workspace_event_pending',true),'schedule failure');
MI_Event_Workspace_Sync::recover_pending();
demand59(wp_next_scheduled('mi_sync_workspace_event',[$id]),'recover');
echo "LAB E07 recovery PASS\n";
$save=new MI_Portal_Event_Save;
$version=(int)$read();
$save->begin($id,$version,'publish');
update_post_meta($id,'_mi_portal_edit_version',$version+1);
$loss=function($sql)use($wpdb){
 if($sql==='COMMIT'){
  if(!mysqli_commit($wpdb->dbh))throw new Exception('commit failed');
  throw new RuntimeException('lost reply');
 }
 return $sql;
};
add_filter('query',$loss);
try{$save->commit('publish');throw new Exception('exception expected');}
catch(RuntimeException $e){remove_filter('query',$loss);$msg=$save->failure($e);}
demand59($e->getMessage()==='lost reply' && strpos($msg,'incerto')!==false&&(int)$read()===$version+1&&!lab_transaction59(),'lost reply');
echo "LAB E08 lost reply reconciled PASS\n";
wp_clear_scheduled_hook('mi_promote_available_places',[$id]);
$last=(int)$wpdb->get_var("SELECT MAX(id) FROM wp_mi_registrations WHERE event_id=$id");
$wpdb->update('wp_mi_registrations',['status'=>'WAITLISTED'],['id'=>$last]);
foreach([false,true] as $success){
 $save=new MI_Portal_Event_Save;
 $save->begin($id,(int)$read(),'publish');
 update_post_meta($id,'_mi_waitlist_enabled','1');
 update_post_meta($id,'_mi_capacity',311);
 $save->revision();
 demand59(!wp_next_scheduled('mi_promote_available_places',[$id]),'early promotion');
 if($success){$save->commit('publish');$save->after(false);}
 else $save->failure(new MI_Event_Save_Rejected('late'));
 $count=0;
 foreach(_get_cron_array() as $hooks)foreach(($hooks['mi_promote_available_places']??[]) as $item)if($item['args']==[$id])$count++;
 demand59($count===(int)$success && (int)get_post_meta($id,'_mi_capacity',true)===($success?311:310),'promotion');
}
echo "LAB P05 deferred promotion PASS\n";
$wpdb->update('wp_mi_registrations',['status'=>'PENDING_PAYMENT'],['id'=>$last]);
demand59(!is_wp_error(MI_Place_Links::validate_request($id,false)),'alias precheck');
demand59(!is_wp_error(MI_Place_Links::validate_request($id,true)),'alias lock');
$save=new MI_Portal_Event_Save;
$save->begin($id,(int)$read(),'publish');
demand59(true===MI_Place_Links::save_from_request($id,true),'save alias');
$p=proc_open([PHP_BINARY,__FILE__,'alias'],[],$pipes);
wait59(fn()=>file_exists('../alias-worker')&&filesize('../alias-worker')>0);
$cid=(int)file_get_contents('../alias-worker');
wait59(fn()=>$observer->query("SELECT COUNT(*) FROM information_schema.processlist WHERE id=$cid AND info LIKE 'SELECT GET_LOCK%'")->fetch_row()[0]>0);
$save->revision();$save->commit('publish');$save->after(false);
demand59(proc_close($p)===0 && (int)$wpdb->get_var("SELECT COUNT(*) FROM wp_postmeta WHERE meta_key='_mi_maps_place_alias' AND meta_value='posto29'")===1,'alias collision');
echo "LAB E03 single owner PASS\n";
$other=(int)json_decode(file_get_contents('../ids.json'))[1];
$save=new MI_Portal_Event_Save;
$save->begin($other,(int)get_post_meta($other,'_mi_portal_edit_version',true),'publish');
$save->slug('laboratorio59',false);
$save->revision();$save->commit('publish');$save->after(false);
demand59((int)get_option('mi_public_slug_laboratorio59')===$other,'slug reuse');
echo "LAB E04 slug reuse PASS\n";
PHP
timeout 180 php ../race.php || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
lab_publication
# Return zero only in the dedicated test copy and only at the two WP call sites.
(
cd ../publication || exit 1
python3 - <<'PY' || exit 1
from pathlib import Path
p=Path('wp-content/plugins/modulo-iscrizioni/includes/trait-mi-portal-request-handlers.php')
s=p.read_text()
for method in ('wp_update_post','wp_insert_post'):
    needle='$event_id = '+method+'('
    assert s.count(needle)==1
    s=s.replace(needle,'$event_id = lab_zero59(')
p.write_text(s)
PY
cat > ../zero.php <<'PHP'
<?php
require getcwd().'/wp-load.php';
wp_set_current_user(1);
if(DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||!DISABLE_WP_CRON||!WP_HTTP_BLOCK_EXTERNAL)exit(2);
function lab_zero59($data,$errors){global $hit;$hit=true;return 0;}
$hit=false;
$case=$argv[1];
parse_str(file_get_contents('../'.$case.'.form'),$_POST);
if($case==='update'){
 $target=(int)$_POST['event_id'];
 $_POST['event_edit_version']=get_post_meta($target,'_mi_portal_edit_version',true);
 $_POST['capacity']=get_post_meta($target,'_mi_capacity',true);
 $_POST['mi_maps_place_alias']=get_post_meta($target,'_mi_maps_place_alias',true);
 $_POST['mi_maps_place_url']=get_post_meta($target,'_mi_maps_place_url',true);
}
$_POST['mi_portal_nonce']=wp_create_nonce('mi_portal_create_event');
$_REQUEST=$_POST;
$_SERVER['REQUEST_METHOD']='POST';
$id=(int)json_decode(file_get_contents('../ids.json'))[0];
$state=fn()=>[$wpdb->get_results('SELECT * FROM wp_posts ORDER BY ID',ARRAY_A),$wpdb->get_results("SELECT * FROM wp_postmeta WHERE post_id=$id ORDER BY meta_id",ARRAY_A),$wpdb->get_results("SELECT * FROM wp_mi_rooms WHERE event_id=$id ORDER BY code",ARRAY_A)];
$before=$state();
add_filter('wp_redirect',function($url)use($state,$before,$case,&$hit){
 global $wpdb;
 parse_str(parse_url($url,PHP_URL_QUERY),$args);$args=lab_notice59($args);
 $ok=$hit&&$state()===$before&&($args['mi_portal_error']??'')==='1'&&!lab_transaction59();
 echo "LAB zero $case ".($ok?'PASS':'FAIL').' '.($args['mi_portal_message']??'')."\n";
 exit($ok?0:1);
});
MI_Portal::handle_actions();
exit(3);
PHP
for c in insert update; do php ../zero.php "$c" || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }; done
exit "$status"
) || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
for c in native-alone native native-valid native-autosave cancel retry archive archive-retry; do timeout 30 php ../native.php "$c" || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }; done
cat > ../r2.php <<'PHP'
<?php
require getcwd().'/wp-load.php';
if(DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||!DISABLE_WP_CRON||!WP_HTTP_BLOCK_EXTERNAL)exit(2);
wp_set_current_user(1);
$id=(int)json_decode(file_get_contents('../ids.json'))[0];
function wait2($test,$msg){$end=microtime(true)+12;while(!$test()){if(microtime(true)>$end)throw new Exception("LAB R02 timeout $msg");usleep(15000);clearstatcache();}}
if($argc>1){
 [,$action,$order,$i]=$argv;
 $file="../race-$order-$i";
 $cid=$wpdb->get_var('SELECT CONNECTION_ID()');
 file_put_contents("$file-$action",$cid);
 if($action===$order)add_filter('query',function($sql)use($file){
  static $first=true;
  if($first && $sql==='COMMIT'){
   $first=false;touch("$file-held");wait2(fn()=>file_exists("$file-go"),'release');
  }
  return $sql;
 });
 if($action==='reduce')$result=MI_Room_Availability::apply_inventory_change($id,'1','PREBOOKED','KNOWN',['SINGOLA'=>299]);
 else{
  $person=['first_name'=>'Labo','last_name'=>'Prova','phone'=>'+393331234567','email'=>"lab$i@example.invalid"];
  $person['fields']=['phone'=>$person['phone'],'email'=>$person['email']];
  $result=MI_Registration_Service::create($id,['buyer'=>$person,'tickets'=>['standard'=>1],'privacy_accepted'=>true,'confirm_duplicate'=>true,'participants'=>[$person+['ticket_type_code'=>'standard','ticket_index'=>1,'options'=>['alloggio-singola'=>1]]]],wp_generate_uuid4(),false,'PUBLIC_FORM',true);
 }
 if(is_wp_error($result)){
  echo "LAB R02 $action ".$result->get_error_code().' '.$result->get_error_message()."\n";
  exit($action!==$order&&preg_match('/camer|singol|impegn|allogg|disponib|occupat/i',$result->get_error_message())?0:4);
 }
 exit($action===$order?0:5);
}
$obs=new mysqli('127.0.0.1','root','','mi_atomic59',33559);
$max=(int)$wpdb->get_var("SELECT MAX(id) FROM wp_mi_registrations WHERE event_id=$id");
$wpdb->update('wp_mi_registrations',['capacity_released_at'=>'2026-01-01 00:00:00'],['id'=>$max]);
foreach(['register','reduce'] as $order){
 $other=$order==='register'?'reduce':'register';
 for($i=1;$i<=20;$i++){
  $file="../race-$order-$i";
  $wpdb->query("UPDATE wp_mi_registrations SET capacity_released_at=NOW() WHERE event_id=$id AND id>$max");
  if(is_wp_error(MI_Room_Availability::apply_inventory_change($id,'1','PREBOOKED','KNOWN',['SINGOLA'=>300])))throw new Exception('reset');
  if(MI_Room_Availability::required_by_group(MI_Room_Availability::snapshot($id))['SINGOLA']!=299)throw new Exception('299 precondition');
  $spawn=fn($which)=>proc_open([PHP_BINARY,__FILE__,$which,$order,$i],[],$pipes);
  $a=$spawn($order);
  wait2(fn()=>file_exists("$file-held"),'first');
  $b=$spawn($other);
  wait2(fn()=>file_exists("$file-$other")&&filesize("$file-$other")>0,'second');
  $cid=(int)file_get_contents("$file-$other");
  $waiting=function()use($obs,$cid){
   $r=$obs->query("SELECT info FROM information_schema.processlist WHERE id=$cid AND info IS NOT NULL");
   if(!$r)throw new Exception('processlist');
   return $r->fetch_row()[0]??null;
  };
  wait2(function()use($waiting){
   $statement=$waiting();
   if(!$statement)return false;
   usleep(40000);
   return $statement===$waiting();
  },'overlap');
  touch("$file-go");
  $ra=proc_close($a);$rb=proc_close($b);
  clean_post_cache($id);
  $need=MI_Room_Availability::required_by_group(MI_Room_Availability::snapshot($id))['SINGOLA'];
  $qty=MI_Room_Availability::config($id)['quantities']['SINGOLA'];
  if($ra||$rb||$need!=$qty||$qty!==($order==='register'?300:299))throw new Exception("LAB R02 $order $ra $rb $need $qty");
 }
 echo "LAB R02 $order 20/20\n";
}
PHP
timeout 240 php ../r2.php || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
wp eval 'global $wpdb; $id=json_decode(file_get_contents("../ids.json"))[0]; $r=MI_Room_Availability::apply_inventory_change($id,"1","PREBOOKED","KNOWN",["SINGOLA"=>300]);if(is_wp_error($r))throw new Exception($r->get_error_message());' --user=lab
for fault in first title meta inventory revision before-commit lost-reply replay; do
 timeout 25 php "$GITHUB_WORKSPACE/wordpress-plugin/tests/atomic59/disconnect.php" "$fault" || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
done
# Shared persistent cache, only in the isolated lab after all non-cache tests.
curl -fsSL --retry 2 https://downloads.wordpress.org/plugin/redis-cache.2.5.4.zip -o ../redis-cache.zip
unzip -q ../redis-cache.zip -d wp-content/plugins/
cp wp-content/plugins/redis-cache/includes/object-cache.php wp-content/
wp config set WP_REDIS_HOST 127.0.0.1
wp config set WP_REDIS_PORT 16379 --raw
wp config set WP_REDIS_CLIENT phpredis
cat > ../shared.php <<'PHP'
<?php
require getcwd().'/wp-load.php';
if(DB_NAME!=='mi_atomic59'||DB_HOST!=='127.0.0.1:33559'||!DISABLE_WP_CRON||!WP_HTTP_BLOCK_EXTERNAL||!wp_using_ext_object_cache())exit(2);
$id=(int)json_decode(file_get_contents('../ids.json'))[0];
function observed59($id){
 return [get_post_field('post_title',$id,'raw'),get_post_meta($id,'_mi_maps_place_alias',true),get_post_meta($id,'_mi_deposit_fixed_cents',true),MI_Room_Availability::config($id)['quantities'],count(MI_Room_Availability::snapshot($id)['physical_rooms'])];
}
if($argc>1){
 if(wp_cache_get('shared59','lab')!==$argv[1])exit(5);
 $actual=observed59($id);
 if($actual!==json_decode(file_get_contents('../expected59'),true)){
  echo 'LAB R03 dirty '.json_encode($actual)."\n";exit(6);
 }
 exit(0);
}
wp_set_current_user(1);
$expected=observed59($id);
file_put_contents('../expected59',json_encode($expected));
$shared60=$GLOBALS['wp_object_cache'];
for($i=0;$i<20;$i++){
 $marker=wp_generate_uuid4();
 wp_cache_set('shared59',$marker,'lab',60);
 $read=function()use($marker){$child=proc_open(['timeout','12',PHP_BINARY,__FILE__,$marker],[],$pipes);return proc_close($child);};
 $save=new MI_Portal_Event_Save;
 $save->begin($id,(int)get_post_meta($id,'_mi_portal_edit_version',true),'publish');
 try{
  $wpdb->update($wpdb->posts,['post_title'=>'TEMPORARY'],['ID'=>$id]);
  clean_post_cache($id);
  update_post_meta($id,'_mi_maps_place_alias','posto22');
  update_post_meta($id,'_mi_deposit_fixed_cents',9999);
  $r=MI_Room_Availability::apply_inventory_change($id,'1','PREBOOKED','KNOWN',['SINGOLA'=>301]);
  if(is_wp_error($r)||observed59($id)!==['TEMPORARY','posto22','9999',['SINGOLA'=>301],301])throw new Exception('cache writer preconditions');
  $during=$read();
 }finally{$save->abort();}
 if($shared60!==$GLOBALS['wp_object_cache'])throw new Exception('cache identity');
 $after=$read();
 if($during||$after)throw new Exception("LAB R03 observer codes $during $after");
}
$save=new MI_Portal_Event_Save;
$save->begin($id,(int)get_post_meta($id,'_mi_portal_edit_version',true),'publish');
$wpdb->update($wpdb->posts,['post_title'=>'TX60 committed'],['ID'=>$id]);
clean_post_cache($id);
if(get_post_field('post_title',$id,'raw')!=='TX60 committed'||$read())throw new Exception('cache before commit');
$save->commit('publish');
$save->after(false);
$expected[0]='TX60 committed';
file_put_contents('../expected59',json_encode($expected));
if($shared60!==$GLOBALS['wp_object_cache']||$read())throw new Exception('cache after commit');
echo "LAB R03 shared 20/20 during and after, commit visible\n";
PHP
timeout 240 php ../shared.php
timeout 35 php "$GITHUB_WORKSPACE/wordpress-plugin/tests/atomic59/locks60.php" || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
php ../functional.php || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
for fault in first title meta inventory revision before-commit lost-reply replay; do
 timeout 25 php "$GITHUB_WORKSPACE/wordpress-plugin/tests/atomic59/disconnect.php" "$fault" || { echo "LAB failure line=$LINENO rc=$? case=${c:-} fault=${fault:-}"; status=1; }
done
exit "$status"
