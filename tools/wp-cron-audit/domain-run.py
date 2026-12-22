import subprocess as s,os,pathlib
p=pathlib.Path('.tmp/wp-cron-audit')
db=['.tmp/mariadb-test/mariadb-11.4.8-winx64/bin/mariadb.exe','-h','127.0.0.1','-P33553','-uroot','mi_cron_test']
php=['.tmp/php-runtime/php.exe','-d','extension_dir=.tmp/php-runtime/ext','-d','extension=mysqli','-d','extension=mbstring','-d','extension=openssl','-d','extension=gd','-d','disable_functions=mail,exec,shell_exec,system,passthru,popen,proc_open,curl_exec,fsockopen,stream_socket_client']
env=dict(os.environ,MI_CRON_SANDBOX='solo-dati-sintetici')
for case in ['room','uncertain']:
 with (p/'fixture.sql').open('rb') as f:s.run(db,stdin=f,stdout=s.DEVNULL,stderr=s.PIPE,check=True)
 s.run(db+['-e',"DELETE FROM wp_options WHERE option_name IN ('_transient_doing_cron','_transient_timeout_doing_cron')"],capture_output=True,check=True)
 for args in [[str(p/'expiry-domain.php'),case],[str(p/'core-adapt.php'),str(p/'wp'),'scadenze'],[str(p/'expiry-domain.php'),'inspect'],[str(p/'core-adapt.php'),str(p/'wp'),'scadenze'],[str(p/'expiry-domain.php'),'inspect']]:
  r=s.run(php+args,env=env,capture_output=True,timeout=100)
  print(case,args[-1],r.returncode,repr(r.stdout.decode(errors='replace')[-350:]),repr(r.stderr.decode(errors='replace')[-150:]),flush=True)
  if r.returncode:break
