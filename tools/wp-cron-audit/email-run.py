import subprocess as s,os,pathlib
p=pathlib.Path('.tmp/wp-cron-audit')
db=['.tmp/mariadb-test/mariadb-11.4.8-winx64/bin/mariadb.exe','-h','127.0.0.1','-P33553','-uroot','mi_cron_test']
with (p/'fixture.sql').open('rb') as f:s.run(db,stdin=f,stdout=s.DEVNULL,stderr=s.PIPE,check=True)
php=['.tmp/php-runtime/php.exe','-d','extension_dir=.tmp/php-runtime/ext','-d','extension=mysqli','-d','extension=mbstring','-d','extension=openssl','-d','extension=gd','-d','disable_functions=mail,exec,shell_exec,system,passthru,popen,proc_open,curl_exec,fsockopen,stream_socket_client']
env=dict(os.environ,MI_TEST_CHANNEL_SIM='1')
marker=p/'wp/sim-deliveries.jsonl'
if marker.exists():marker.unlink()
for mode in ['setup','scan','reconcile','send']:
 r=s.run(php+[str(p/'email-fixture.php'),mode],env=env,capture_output=True,timeout=180)
 print(mode,r.returncode,repr(r.stdout.decode(errors='replace')[-600:]),repr(r.stderr.decode(errors='replace')[-400:]),flush=True)
 if r.returncode:break
print('simulated',len(marker.read_text().splitlines()) if marker.exists() else 0,flush=True)
