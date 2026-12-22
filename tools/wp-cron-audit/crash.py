import subprocess as s,os,pathlib,json,collections
p=pathlib.Path('.tmp/wp-cron-audit')
db=['.tmp/mariadb-test/mariadb-11.4.8-winx64/bin/mariadb.exe','-h','127.0.0.1','-P33553','-uroot','mi_cron_test']
php=['.tmp/php-runtime/php.exe','-d','extension_dir=.tmp/php-runtime/ext','-d','extension=mysqli','-d','extension=mbstring','-d','extension=openssl','-d','extension=gd','-d','disable_functions=mail,exec,shell_exec,system,passthru,popen,proc_open,curl_exec,fsockopen,stream_socket_client']
env=dict(os.environ,MI_TEST_CHANNEL_SIM='1')
def sql(q):
 r=s.run(db+['-N','-e',q],capture_output=True,check=True);return r.stdout.decode().strip()
marker=p/'wp/sim-deliveries.jsonl'
before=len(marker.read_text().splitlines())
r=s.run(php+[str(p/'email-fixture.php'),'send'],env=dict(env,MI_TEST_CRASH_AFTER_ACCEPT='1'),capture_output=True,timeout=90)
print('crash',r.returncode,'new_accepts',len(marker.read_text().splitlines())-before,'sending',sql("SELECT COUNT(*) FROM wp_mi_email_outbox WHERE status='TEST_SENDING'"),flush=True)
sql("UPDATE wp_mi_email_outbox SET processing_started_at=UTC_TIMESTAMP()-INTERVAL 16 MINUTE WHERE status='TEST_SENDING'")
r=s.run(php+[str(p/'email-fixture.php'),'send'],env=env,capture_output=True,timeout=180)
keys=[json.loads(x)['key'] for x in marker.read_text().splitlines()]
print('recovery',r.returncode,'counts',r.stdout.decode()[-400:],'accepts',len(keys),'unique',len(set(keys)),'duplicate_attempts',sum(v-1 for v in collections.Counter(keys).values()),flush=True)
