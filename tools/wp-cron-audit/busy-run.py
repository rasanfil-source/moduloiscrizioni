import subprocess as s,os,pathlib,time
p=pathlib.Path('.tmp/wp-cron-audit')
db=['.tmp/mariadb-test/mariadb-11.4.8-winx64/bin/mariadb.exe','-h','127.0.0.1','-P33553','-uroot','mi_cron_test']
with (p/'fixture.sql').open('rb') as f:s.run(db,stdin=f,stdout=s.DEVNULL,stderr=s.PIPE,check=True)
def sql(q):
 r=s.run(db+['-N','-e',q],capture_output=True,check=True);return r.stdout.decode().strip()
sql("DELETE FROM wp_options WHERE option_name IN ('_transient_doing_cron','_transient_timeout_doing_cron')")
php=['.tmp/php-runtime/php.exe','-d','extension_dir=.tmp/php-runtime/ext','-d','extension=mysqli','-d','extension=mbstring','-d','extension=openssl','-d','extension=gd','-d','disable_functions=mail,exec,shell_exec,system,passthru,popen,proc_open,curl_exec,fsockopen,stream_socket_client']
env=dict(os.environ,MI_CRON_SANDBOX='solo-dati-sintetici')
s.run(php+[str(p/'busy-setup.php')],env=env,capture_output=True,check=True)
for f in ['held','release']:
 if (p/f).exists():(p/f).unlink()
hold=s.Popen(php+[str(p/'hold-event.php')],env=env,stdout=s.PIPE,stderr=s.PIPE)
try:
 for i in range(100):
  if (p/'held').exists():break
  time.sleep(.1)
 else:raise Exception('lock')
 for i in range(2):
  r=s.run(php+[str(p/'core-adapt.php'),str(p/'wp'),'scadenze'],env=env,capture_output=True,timeout=60)
  print('busy',i,r.returncode,sql("SELECT event_id,COUNT(*) FROM wp_mi_registrations WHERE event_id IN (91,92) AND status='EXPIRED' GROUP BY event_id"),repr(r.stderr.decode(errors='replace')[-100:]),flush=True)
finally:
 (p/'release').write_text('1');hold.communicate(timeout=10)
r=s.run(php+[str(p/'core-adapt.php'),str(p/'wp'),'scadenze'],env=env,capture_output=True,timeout=60)
print('released',r.returncode,sql("SELECT event_id,COUNT(*) FROM wp_mi_registrations WHERE event_id IN (91,92) AND status='EXPIRED' GROUP BY event_id"),flush=True)
