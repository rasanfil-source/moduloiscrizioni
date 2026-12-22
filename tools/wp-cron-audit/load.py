import subprocess as s,os,pathlib,json,time,re
p=pathlib.Path('.tmp/wp-cron-audit')
db=['.tmp/mariadb-test/mariadb-11.4.8-winx64/bin/mariadb.exe','-h','127.0.0.1','-P33553','-uroot','mi_cron_test']
with (p/'fixture.sql').open('rb') as f:s.run(db,stdin=f,stdout=s.DEVNULL,stderr=s.PIPE,check=True)
def sql(q):
 r=s.run(db+['-N','-e',q],capture_output=True,check=True);return r.stdout.decode().strip()
sql("DELETE FROM wp_options WHERE option_name IN ('_transient_doing_cron','_transient_timeout_doing_cron')")
php=['.tmp/php-runtime/php.exe','-d','extension_dir=.tmp/php-runtime/ext','-d','extension=mysqli','-d','extension=mbstring','-d','extension=openssl','-d','extension=gd','-d','disable_functions=mail,exec,shell_exec,system,passthru,popen,proc_open,curl_exec,fsockopen,stream_socket_client']
env=dict(os.environ,MI_CRON_SANDBOX='solo-dati-sintetici')
rows=[]
for i in range(14):
 sql("DELETE FROM wp_options WHERE option_name IN ('_transient_doing_cron','_transient_timeout_doing_cron')")
 t=time.monotonic()
 r=s.run(php+[str(p/'core-adapt.php'),str(p/'wp'),'scadenze'],env=env,capture_output=True,timeout=100)
 if r.returncode:raise Exception((r.returncode,r.stderr[-500:]))
 obj=json.loads(r.stdout.decode().splitlines()[-1])
 obj['wall_ms']=(time.monotonic()-t)*1000
 obj['scan']=sql("SELECT option_value FROM wp_options WHERE option_name='mi_payment_expiry_scan'")
 obj['remaining']=int(sql("SELECT COUNT(*) FROM wp_mi_registrations WHERE event_id=91 AND status='PENDING_PAYMENT' AND expires_at<=UTC_TIMESTAMP()"))
 obj['oldest_seconds']=int(sql("SELECT COALESCE(MAX(TIMESTAMPDIFF(SECOND,expires_at,UTC_TIMESTAMP())),0) FROM wp_mi_registrations WHERE event_id=91 AND status='PENDING_PAYMENT' AND expires_at<=UTC_TIMESTAMP()"))
 rows.append(obj)
 (p/'load-results.json').write_text(json.dumps(rows,indent=2))
 r=s.run(php+[str(p/'new-order.php')],env=env,capture_output=True,timeout=60)
 if r.returncode:raise Exception((r.returncode,r.stdout[-500:],r.stderr[-500:]))
 print(i+1,round(obj['metric']['ms']),obj['remaining'],obj['scan'],flush=True)
