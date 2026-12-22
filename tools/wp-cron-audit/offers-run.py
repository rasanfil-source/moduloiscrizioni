import subprocess as s,os,pathlib
p=pathlib.Path('.tmp/wp-cron-audit')
db=['.tmp/mariadb-test/mariadb-11.4.8-winx64/bin/mariadb.exe','-h127.0.0.1','-P33553','-uroot','mi_cron_test']
php=['.tmp/php-runtime/php.exe','-d','extension_dir=.tmp/php-runtime/ext','-d','extension=mysqli','-d','extension=mbstring','-d','extension=openssl','-d','extension=gd','-d','disable_functions=mail,exec,shell_exec,system,passthru,popen,proc_open,curl_exec,fsockopen,stream_socket_client']
e=dict(os.environ,MI_CRON_SANDBOX='solo-dati-sintetici')
with (p/'fixture.sql').open('rb') as f:s.run(db,stdin=f,stdout=s.DEVNULL,stderr=s.PIPE,check=True)
for args in [[str(p/'offers-test.php'),'setup'],[str(p/'core-adapt.php'),str(p/'wp'),'scadenze'],[str(p/'offers-test.php')],[str(p/'core-adapt.php'),str(p/'wp'),'scadenze'],[str(p/'offers-test.php')]]:
 if "core-adapt.php" in args[0]:s.run(db+["-e","DELETE FROM wp_options WHERE option_name IN (' _transient_doing_cron','_transient_timeout_doing_cron')".replace("' _","'_")],capture_output=True,check=True)
 r=s.run(php+args,env=e,capture_output=True,timeout=180);print(r.returncode,r.stdout.decode('utf8','replace')[-600:],r.stderr.decode('utf8','replace')[-500:],flush=True)
 if r.returncode:break
