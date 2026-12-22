import subprocess as s,os,pathlib,time
p=pathlib.Path('.tmp/wp-cron-audit')
db=['.tmp/mariadb-test/mariadb-11.4.8-winx64/bin/mariadb.exe','-h','127.0.0.1','-P33553','-uroot','mi_cron_test']
with (p/'fixture.sql').open('rb') as f:s.run(db,stdin=f,stdout=s.DEVNULL,stderr=s.PIPE,check=True)
def sql(q):
 r=s.run(db+['-N','-e',q],capture_output=True,check=True);return r.stdout.decode().strip()
sql("DELETE FROM wp_options WHERE option_name IN ('_transient_doing_cron','_transient_timeout_doing_cron')")
php=['.tmp/php-runtime/php.exe','-d','extension_dir=.tmp/php-runtime/ext','-d','extension=mysqli','-d','extension=mbstring','-d','extension=openssl','-d','extension=gd','-d','disable_functions=mail,exec,shell_exec,system,passthru,popen,proc_open,curl_exec,fsockopen,stream_socket_client']
env=dict(os.environ,MI_CRON_SANDBOX='solo-dati-sintetici')
s.run(php+[str(p/'overlap-setup.php')],env=env,capture_output=True,check=True)
marker=p/'wp/overlap-ready'
if marker.exists():marker.unlink()
first=s.Popen(php+[str(p/'direct-cron.php')],env=dict(env,MI_TEST_CRON_OVERLAP='hold'),stdout=s.PIPE,stderr=s.PIPE)
deadline=time.monotonic()+25
while not marker.exists() and time.monotonic()<deadline and first.poll() is None:time.sleep(.1)
if not marker.exists():
 print('no marker',first.communicate(timeout=20),flush=True);raise Exception('barriera')
time.sleep(2)
s.run(php+[str(p/'overlap-setup.php')],env=env,capture_output=True,check=True)
t=time.monotonic()
second=s.run(php+[str(p/'direct-cron.php')],env=dict(env,MI_TEST_CRON_OVERLAP='pass'),capture_output=True,timeout=45)
second_ms=(time.monotonic()-t)*1000
out=first.communicate(timeout=60)
print('overlap',first.returncode,second.returncode,'second_ms',round(second_ms),'expired',sql("SELECT COUNT(*) FROM wp_mi_registrations WHERE event_id=91 AND status='EXPIRED'"),repr((out[1]+second.stderr).decode(errors='replace')[-350:]),flush=True)
