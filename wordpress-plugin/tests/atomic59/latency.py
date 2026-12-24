"""Only instrument an ephemeral copy in the Actions WordPress lab."""
import os,shutil
from pathlib import Path
assert os.environ['GITHUB_ACTIONS']=='true' and Path.cwd()==Path(os.environ['RUNNER_TEMP'])/'wordpress'
link=Path("wp-content/plugins/modulo-iscrizioni")
wp=Path('wp-includes/class-wpdb.php')
original=wp.read_text()
needle='private function _do_query( $query ) {'
assert original.count(needle)==1 and link.is_symlink()
path=Path('../timed').resolve()
shutil.copytree(link.resolve(),path)
tx=path/'includes/class-mi-transaction.php'
src=tx.read_text()
for obj in ['$db','$this->socket']:
 src=src.replace(obj+'->query( ','mi_db60( '+obj+', ')
tx.write_text(src)
rooms=path/'includes/class-mi-room-availability.php'
src=rooms.read_text()
n='public static function apply_inventory_change('
assert src.count(n)==1
rooms.write_text(src.replace(n,'''public static function apply_inventory_change( ...$args ) {
 if(!isset($_SERVER['HTTP_X_DELAY60']))return self::inventory60(...$args);
 $q=mi_count60();$start=hrtime(true);
 try{return self::inventory60(...$args);}
 finally{$GLOBALS['nested60']=[(hrtime(true)-$start)/1e6,...array_map(function($a,$b){return $a-$b;},mi_count60(),$q),memory_get_peak_usage(true)];}
}
private static function inventory60('''))
shutil.copyfile(wp,'../wpdb.orig')
helper="""<?php
function mi_wait60($k){
 if(!isset($_SERVER['HTTP_X_DELAY60']))return;
 $delay=(int)$_SERVER['HTTP_X_DELAY60'];
 if(!in_array($delay,[0,1,2,5],true))throw new Exception('delay');
 $GLOBALS[$k]=($GLOBALS[$k]??0)+1;
 if($delay)usleep($delay*1000);
}
function mi_count60(){return [($GLOBALS['normal60']??0)+($GLOBALS['direct60']??0),$GLOBALS['direct60']??0];}
function mi_db60($db,$sql){mi_wait60('direct60');return $db->query($sql);}
"""
wp.write_text(original.replace('<?php',helper,1).replace(needle,needle+" mi_wait60('normal60');"))
link.unlink()
link.symlink_to(path)
