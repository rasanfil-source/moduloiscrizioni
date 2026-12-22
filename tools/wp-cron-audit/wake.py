import subprocess as s,os,pathlib,time,urllib.request
p=pathlib.Path('.tmp/wp-cron-audit')
php=['.tmp/php-runtime/php.exe','-d','extension_dir=.tmp/php-runtime/ext','-d','extension=mysqli','-d','extension=mbstring','-d','extension=openssl','-d','extension=gd','-d','disable_functions=mail,exec,shell_exec,system,passthru,popen,proc_open,curl_exec']
env=dict(os.environ,MI_TEST_HTTP_SIM='1')
marker=p/'wp/wake-observed'
opener=urllib.request.build_opener(urllib.request.ProxyHandler({}))
for enabled in [False,True]:
 e=dict(env,MI_CRON_HTTP_WAKE='1' if enabled else '0')
 s.run(php+[str(p/'wake-setup.php')],env=dict(e,MI_CRON_HTTP_WAKE='0'),capture_output=True,check=True)
 if marker.exists():marker.unlink()
 f=open(p/('wake-server-'+str(enabled)+'.log'),'w')
 server=s.Popen(php+['-S','127.0.0.1:39558','-t',str(p/'wp')],env=e,stdout=f,stderr=s.STDOUT,creationflags=s.CREATE_NO_WINDOW)
 try:
  time.sleep(2)
  with opener.open('http://127.0.0.1:39558/test-wake.php',timeout=30) as r:body=r.read()
  for i in range(30):
   if marker.exists():break
   time.sleep(.2)
  print('enabled',enabled,'http',body.decode(),'executed',marker.exists(),flush=True)
 finally:
  server.terminate()
  try:server.wait(timeout=10)
  except s.TimeoutExpired:server.kill()
