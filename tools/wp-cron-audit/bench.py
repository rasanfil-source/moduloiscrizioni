import os,subprocess as sp,pathlib,json,time,sys
D=pathlib.Path('.tmp/wp-cron-audit')
PHP=['.tmp/php-runtime/php.exe','-d','extension_dir=.tmp/php-runtime/ext','-d','extension=mysqli','-d','extension=mbstring','-d','extension=openssl','-d','extension=gd','-d','disable_functions=mail,exec,shell_exec,system,passthru,popen,proc_open,curl_exec,fsockopen,stream_socket_client']
DB=['.tmp/mariadb-test/mariadb-11.4.8-winx64/bin/mariadb.exe','-h','127.0.0.1','-P33553','-uroot','mi_cron_test']
def sql(q):
 p=sp.run(DB+['-N','-e',q],capture_output=True,check=True)
 return p.stdout.decode().strip()
def restore():
 with (D/'fixture.sql').open('rb') as f:sp.run(DB,stdin=f,stdout=sp.DEVNULL,stderr=sp.PIPE,check=True)
 sql("DELETE FROM wp_options WHERE option_name IN ('_transient_doing_cron','_transient_timeout_doing_cron')")
for variant in sys.argv[1:] or ['baseline','candidate']:
 restore()
 env=dict(os.environ,MI_CRON_SANDBOX='solo-dati-sintetici')
 if variant=='baseline':env['MI_TEST_PLUGIN_DIR']=str((D/'baseline/wordpress-plugin').resolve())
 else:env.pop('MI_TEST_PLUGIN_DIR',None)
 results=[]
 for i in range(12):
  start=time.monotonic()
  p=sp.run(PHP+[str(D/'core-adapt.php'),str(D/'wp'),'scadenze'],env=env,capture_output=True,timeout=90)
  if p.returncode:raise Exception((p.returncode,p.stderr.decode(errors='replace')[-600:],p.stdout.decode(errors='replace')[-600:]))
  obj=json.loads(p.stdout.decode().splitlines()[-1])
  obj['wall_ms']=(time.monotonic()-start)*1000
  obj['remaining']=int(sql("SELECT COUNT(*) FROM wp_mi_registrations WHERE event_id=91 AND status='PENDING_PAYMENT' AND expires_at<=UTC_TIMESTAMP()"))
  results.append(obj);print(variant,i+1,json.dumps(obj),flush=True)
  if not obj['remaining']:break
 (D/(variant+'-bench.json')).write_text(json.dumps(results,indent=2))
