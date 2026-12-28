<?php
/** Adminer - Compact database management
* @link https://www.adminer.org/
* @author Jakub Vrana, https://www.vrana.cz/
* @copyright 2007 Jakub Vrana
* @license https://www.apache.org/licenses/LICENSE-2.0 Apache License, Version 2.0
* @license https://www.gnu.org/licenses/gpl-2.0.html GNU General Public License, version 2 (one or other)
* @version 6.3.4
*/namespace
Adminer;if(isset($_GET["status"]))$_GET["variables"]=$_GET["status"];if(isset($_GET["import"]))$_GET["sql"]=$_GET["import"];const
VERSION="6.3.4";error_reporting(24575);set_error_handler(function($cd,$fd){return!!preg_match('~^Undefined (array key|offset|index)~',$fd);},E_WARNING|E_NOTICE);if(!preg_match('~^(unsafe_raw)?$~',ini_get("filter.default"))||ini_get("filter.default_flags")){foreach(['_GET','_POST','_COOKIE','_SERVER']as$X){$im=filter_input_array(constant("INPUT$X"),FILTER_UNSAFE_RAW);if($im)$$X=$im;}}$_COOKIE=array_filter($_COOKIE,'is_scalar');if(function_exists("mb_internal_encoding"))mb_internal_encoding("8bit");function
connection($Bb=null){return($Bb?:Db::$instance);}function
adminer(){return
Adminer::$instance;}function
driver(){return
Driver::$instance;}function
connect(){$Pb=adminer()->credentials();$I=Driver::connect($Pb[0],$Pb[1],$Pb[2]);return(is_object($I)?$I:null);}function
idf_unescape($s){if(!preg_match('~^[`\'"[]~',$s))return$s;$Lf=substr($s,-1);return
str_replace($Lf.$Lf,$Lf,substr($s,1,-1));}function
q($R){return
connection()->quote($R);}function
idx($za,$v,$h=null){return($za&&array_key_exists($v,$za)?$za[$v]:$h);}function
number($X){return
preg_replace('~[^0-9]+~','',$X);}function
int_type(){return'(tiny|small|medium|big)?int(eger|\d)?';}function
number_type(){return'(^('.int_type().'|decimal|numeric|number|real|(binary_|half_|scaled_)?float\d?|(binary_)?double( precision)?|(small)?money)$)';}function
text_type(){return'char|text'.(JUSH=="sql"?'|enum|set':'');}function
geometry_type(){return'^(geom|(multi)?(point|linestring|polygon))[a-z]*$';}function
is_user_type($V){return
in_array($V,idx(driver()->structuredTypes(),'User types',[]));}function
full_type_sql(array$j){$V=$j["type"];return(is_user_type($V)?idf_escape($V).substr($j["full_type"],strlen($V)):$j["full_type"]);}function
is_searchable(array$j,array$X){if(!isset($j["privileges"]["where"]))return
false;if(preg_match('~NULL$~',$X["op"]))return
true;$V=$j["type"];$Vj=$X["val"];$Pa='binary$|bytea|raw|image|bfile|^vector$'.(JUSH=="mssql"?'|^timestamp$':'|^bit').(JUSH=="oracle"?'|^blob|^long|rowid':'');if(preg_match("~$Pa~",$V))return
false;if(JUSH=="pgsql"&&!preg_match('~'.text_type().'~',$V)){$mh="CAST(NULL AS $V)";if(driver()->convertSearch($mh,$X,$j)==$mh){if($X["op"]=="SQL")return
false;static$Xj=[];$G="SELECT ".adminer()->selectSearchCondition($mh,$X["op"]?:"IN",$Vj);if(!isset($Xj[$G]))$Xj[$G]=!!connection()->query($G);return$Xj[$G];}}if(preg_match(number_type(),$V)){$oh='-?\d+(\.\d+)?';$Og='';if(preg_match('~IN$~',$X["op"])){$Vj=preg_replace('~^\s*\(\s*(.*?)\s*\)\s*$~s','\1',$Vj);$Og="( *, *$oh)*";}elseif($X["op"]=="BETWEEN")$Og="\\s+AND\\s+$oh";return
preg_match('~^'.$oh.$Og.'$~i',$Vj);}if(preg_match('~^(small)?date|^timestamp~',$V))return
preg_match('~^\d+-\d+-\d+~',$Vj);if(preg_match('~^time~',$V))return
preg_match('~^\d+:\d+~',$Vj);if(preg_match('~^bool~',$V)||(JUSH=="mssql"&&$V=="bit"))return
preg_match('~^(t|f|true|false|[01])$~i',$Vj);return
true;}function
bracket_escape($s,$Ia=false){static$Ql=[':'=>':1',']'=>':2','['=>':3','"'=>':4','='=>':5'];return
strtr($s,($Ia?array_flip($Ql):$Ql));}function
url_escape($R){static$Ql=[];if(!$Ql){$Ql=[' '=>'+'];foreach(str_split("\"'<>#%&+=?".ini_get("arg_separator.input"))as$cb)$Ql[$cb]=sprintf('%%%02X',ord($cb));for($q=0;$q<256;$q++){if($q<32||$q>126)$Ql[chr($q)]=sprintf('%%%02X',$q);}}return
strtr((string)$R,$Ql);}function
min_version($Im,$gg="",$Bb=null){$Bb=connection($Bb);$nk=$Bb->server_info;if($gg&&preg_match('~([\d.]+)-MariaDB~',$nk,$_)){$nk=$_[1];$Im=$gg;}return$Im&&version_compare($nk,$Im)>=0;}function
charset(Db$e){return(min_version("5.5.3",0,$e)?"utf8mb4":"utf8");}function
ini_set($Jh,$Y){return(function_exists('ini_set')?\ini_set($Jh,$Y):false);}function
ini_bool($cf){$X=ini_get($cf);return(preg_match('~^(on|true|yes)$~i',$X)||(int)$X);}function
ini_bytes($cf){$X=ini_get($cf);switch(strtolower(substr($X,-1))){case'g':$X=(int)$X*1024;case'm':$X=(int)$X*1024;case'k':$X=(int)$X*1024;}return$X;}function
max_input_vars($J,$Yh){$jg=(int)ini_get("max_input_vars");return($jg?(int)floor(($jg-$Yh)/$J):0);}function
max_input_vars_error(){$cf="max_input_vars";return
sprintf('Maximum number of allowed fields exceeded. Please increase %s.',"<b>$cf = ".ini_get($cf)."</b>");}function
sid(){static$I;if($I===null)$I=(SID&&!($_COOKIE&&ini_bool("session.use_cookies")));return$I;}function
set_password($Hm,$N,$_m,$E){if(is_string($E)&&!$_COOKIE["adminer_key"]){$gi=session_get_cookie_params();$_COOKIE["adminer_key"]=rand_string();cookie("adminer_key",$_COOKIE["adminer_key"],$gi["lifetime"]);}$_SESSION["pwds"][$Hm][$N][$_m]=(is_string($E)?[encrypt_string($E,$_COOKIE["adminer_key"])]:$E);}function
get_password(){$I=get_session("pwds");if(is_array($I))$I=($_COOKIE["adminer_key"]?decrypt_string($I[0],$_COOKIE["adminer_key"]):false);return$I;}function
get_val($G,$j=0,$Ab=null){$Ab=connection($Ab);$H=$Ab->query($G);if(!is_object($H))return
false;$J=$H->fetch_row();return($J?$J[$j]:false);}function
get_vals($G,$c=0){$I=[];$H=connection()->query($G);if(is_object($H)){while($J=$H->fetch_row())$I[]=$J[$c];}return$I;}function
get_key_vals($G,$Bb=null,$rk=true){$Bb=connection($Bb);$I=[];$H=$Bb->query($G);if(is_object($H)){while($J=$H->fetch_row()){if($rk)$I[$J[0]]=$J[1];else$I[]=$J[0];}}return$I;}function
get_rows($G,$Bb=null,$i="<p class='error'>"){$Ab=connection($Bb);$I=[];$H=$Ab->query($G);if(is_object($H)){while($J=$H->fetch_assoc())$I[]=$J;}elseif(!$H&&!$Bb&&$i&&(defined('Adminer\PAGE_HEADER')||$i=="-- "))echo$i.adminer()->error()."\n";return$I;}function
unique_array($J,array$u){foreach($u
as$t){if(preg_match("~^(PRIMARY|UNIQUE)$~",$t["type"])&&!$t["partial"]&&!$t["invalid"]){$I=[];foreach($t["columns"]as$v){if(!isset($J[$v]))continue
2;$I[$v]=$J[$v];}return$I;}}}function
where_function($ae,$c,array$j){if($ae=="md5")return
driver()->md5($c,$j)?:$c;return(in_array($ae,driver()->functions)||in_array($ae,driver()->grouping)?apply_sql_function($ae,$c):$c);}function
where(array$Z,array$k=[]){$I=[];foreach((array)$Z["where"]as$v=>$X){$v=bracket_escape($v,true);$c=idf_escape($v);$j=idx($k,$v,[]);$Cd=$j["type"];$pf=$j&&(is_blob($j)||preg_match('~binary~',$Cd));$I[]=$c.($pf&&!is_utf8($X)?" = ".driver()->quoteBinary($X):(JUSH=="sql"&&$Cd=="json"?" = CAST(".q($X)." AS JSON)":(JUSH=="pgsql"&&preg_match('~^jsonb?$~',$j["full_type"])?"::jsonb = ".q($X)."::jsonb":(JUSH=="pgsql"&&preg_match('~\.~',$Cd)?"::text = ".q($X):(JUSH=="sql"&&is_numeric($X)&&preg_match('~\.~',$X)?" LIKE ".q($X):(JUSH=="mssql"&&!preg_match('~datetime|^timestamp$~',$Cd)?" LIKE ".q(preg_replace('~[_%[]~','[\0]',$X)):" = ".unconvert_field($j,q($X))))))));if(JUSH=="sql"&&preg_match('~char|text~',$Cd)&&preg_match("~[^ -@]~",$X))$I[]="$c = ".q($X)." COLLATE ".charset(connection())."_bin";}foreach((array)$Z["null"]as$v)$I[]=idf_escape($v)." IS NULL";foreach((array)$Z["col"]as$q=>$pb){$X=idx($Z["val"],$q);$I[]=where_function(idx($Z["fun"],$q),idf_escape($pb),idx($k,$pb,[])).($X!==null?" = ".q($X):" IS NULL");}return
implode(" AND ",$I);}function
where_columns(array$k){$I=[];foreach((array)$_GET["null"]as$v)$I[$v]=true;foreach(array_keys((array)$_GET["where"])as$v)$I[bracket_escape($v,true)]=true;foreach((array)$_GET["col"]as$pb)$I[$pb]=true;return
array_intersect_key($I,$k);}function
where_check($X,array$k=[]){parse_str($X,$fb);return
where($fb,$k);}function
where_link($q,$c,$Y,$Gh="="){$Dh=($Y!==null?$Gh:"IS NULL");return"&where[$q][col]=".url_escape($c).($Dh!=first(adminer()->operators())?"&where[$q][op]=".url_escape($Dh):"")."&where[$q][val]=".url_escape($Y);}function
convert_fields(array$d,array$k,array$M=[]){$I="";foreach($d
as$v=>$X){if($M&&!in_array(idf_escape($v),$M))continue;$_a=convert_field($k[$v]);if($_a)$I
.=", $_a AS ".idf_escape($v);}return$I;}function
cookie_path(){return
strtr(preg_replace('~\?.*~','',$_SERVER["REQUEST_URI"]),[";"=>"%3B",","=>"%2C"]);}function
cookie($A,$Y,$Vf=2592000){header("Set-Cookie: $A=".rawurlencode($Y).($Vf?"; expires=".gmdate("D, d M Y H:i:s",time()+$Vf)." GMT":"")."; path=".cookie_path().(HTTPS?"; secure":"").($A=="adminer_import"?"":"; HttpOnly")."; SameSite=lax",false);}function
php_error_text($i){return(ini_bool("html_errors")?html_entity_decode(strip_tags($i)):$i);}function
php_errors($Xa){$ed=[];set_error_handler(function($cd,$i)use(&$ed){$ed[]=preg_replace('~^\w+\([^)]*\)( \[[^]]*])?:\s*~','',php_error_text($i));return
true;},E_WARNING|E_NOTICE);$Xa();restore_error_handler();return$ed;}function
get_url($rm,$Gb){$ed=php_errors(function()use($rm,$Gb,&$I,&$xe){$http_response_header=null;$I=file_get_contents($rm,false,$Gb);$xe=(function_exists('http_get_last_response_headers')?http_get_last_response_headers():$http_response_header);});return[$I,(preg_match('~^HTTP/[\d.]+ (\d+)~',idx($xe,0,''),$_)?$_[1]:''),(array)$xe,($I===false?implode("\n",$ed):''),];}function
json_decode_exact($xf){$xf=str_replace(['\\\\','\\"'],['\\u005c','\\u0022'],$xf);$xf=preg_replace('~"(\\\\u0001[^"]*+")|"[^"]*+"(*SKIP)(*FAIL)~','"\\\\u0001$1',$xf);return
json_decode(preg_replace('~"[^"]*+"(*SKIP)(*FAIL)|-?\d[-+.\deE]*+~','"\\\\u0001$0"',$xf));}function
json_scalar($X){return(is_string($X)&&substr($X,0,1)=="\1"?substr($X,1):$X);}function
json_encode_exact($X,$Ld=0){$xf=str_replace(['\\\\','\\"'],["\2","\3"],json_encode($X,$Ld));$xf=preg_replace('~"\\\\u0001(-?\d[^"\\\\]*)"|(")\\\\u0001(\\\\u0001[^"]*+")|"[^"]*+"(*SKIP)(*FAIL)~','$1$2$3',$xf);return
str_replace(["\2","\3"],['\\\\','\\"'],$xf);}function
get_settings($Jb){parse_str($_COOKIE[$Jb],$sk);return$sk;}function
get_setting($v,$Jb="adminer_settings",$h=null){return
idx(get_settings($Jb),$v,$h);}function
save_settings(array$sk,$Jb="adminer_settings"){$Y=http_build_query($sk+get_settings($Jb));cookie($Jb,$Y);$_COOKIE[$Jb]=$Y;}function
restart_session(){if(!ini_bool("session.use_cookies")&&session_status()==PHP_SESSION_NONE)session_start();}function
stop_session($Od=false){$um=ini_bool("session.use_cookies");if(!$um||$Od){session_write_close();if($um&&ini_set("session.use_cookies",'0')===false)session_start();}}function&get_session($v){return$_SESSION[$v][DRIVER][SERVER][$_GET["username"]];}function
set_session($v,$X){$_SESSION[$v][DRIVER][SERVER][$_GET["username"]]=$X;}function
auth_url($Hm,$N,$_m,$g=null){$qm=remove_from_uri(implode("|",array_keys(SqlDriver::$drivers))."|username|ext|".($g!==null?"db|":"").($Hm=='mssql'||$Hm=='pgsql'?"":"ns|").session_name());preg_match('~([^?]*)\??(.*)~',$qm,$_);return"$_[1]?".(sid()?SID."&":"").($_GET["ext"]?"ext=".url_escape($_GET["ext"])."&":"").($Hm!="server"||$N!=""?url_escape($Hm)."=".url_escape($N)."&":"")."username=".url_escape($_m).($g!=""?"&db=".url_escape($g):"").($_[2]?"&$_[2]":"");}function
is_ajax(){return($_SERVER["HTTP_X_REQUESTED_WITH"]=="XMLHttpRequest");}function
redirect($z,$zg=null,$Q=303){if($zg!==null){restart_session();$_SESSION["messages"][preg_replace('~^[^?]*~','',($z!==null?$z:$_SERVER["REQUEST_URI"]))][]=$zg;}if($z!==null){if($z=="")$z=".";header("Location: $z",true,$Q);exit;}}function
query_redirect($G,$z,$zg,$lj=true,$md=true,$xd=false,$Dl=""){if($md){$P=microtime(true);$xd=!connection()->query($G);$Dl=format_time($P);}$Ek=($G?adminer()->messageQuery($G,$Dl,$xd):"");if($xd){adminer()->error
.=adminer()->error().$Ek.script("messagesPrint();")."<br>";return
false;}if($lj)redirect($z,$zg.$Ek);return
true;}class
Queries{static$queries=[];static$start=0;}function
remember_query($G){if(!Queries::$start)Queries::$start=microtime(true);Queries::$queries[]=(driver()->delimiter!=';'?$G:(preg_match('~;$~',$G)?"DELIMITER ;;\n$G;\nDELIMITER ":$G).";");}function
queries($G){remember_query($G);return
connection()->query($G);}function
apply_queries($G,array$U,$gd='Adminer\table'){foreach($U
as$S){if(!queries("$G ".$gd($S)))return
false;}return
true;}function
queries_redirect($z,$zg,$lj){$aj=implode("\n",Queries::$queries);$Dl=format_time(Queries::$start);return
query_redirect($aj,$z,$zg,$lj,false,!$lj,$Dl);}function
format_time($P){return
sprintf('%.3f s',max(0,microtime(true)-$P));}function
relative_uri($qm=''){return
preg_replace_callback('~^[^?]*~',function($_){return
str_replace(":","%3A",$_[0]);},preg_replace('~^[^?]*/([^?]*)~','\1',($qm?:$_SERVER["REQUEST_URI"])));}function
remove_from_uri($ei=""){return
substr(preg_replace("~(?<=[?&])($ei".(SID?"":"|".session_name()).")=[^&]*&~",'',relative_uri()."&"),0,-1);}function
get_files($A,$ec=false){$Ed=$_FILES[$A];if(!$Ed)return
null;foreach($Ed
as$v=>$X)$Ed[$v]=(array)$X;$I=[];foreach($Ed["error"]as$v=>$i){if($i)return$i;$l=$Ed["name"][$v];$Ll=$Ed["tmp_name"][$v];$Eb=file_get_contents($ec&&preg_match('~\.gz$~',$l)?"compress.zlib://$Ll":$Ll);if($ec){$P=substr($Eb,0,3);if(function_exists("iconv")&&preg_match("~^\xFE\xFF|^\xFF\xFE~",$P))$Eb=iconv("utf-16","utf-8",$Eb);elseif($P=="\xEF\xBB\xBF")$Eb=substr($Eb,3);}$I[]=[$l,$Eb];}return$I;}function
get_file($v,$ec=false,$mc=""){$Hd=get_files($v,$ec);if(!is_array($Hd))return$Hd;$I='';foreach($Hd
as$Ed){$Eb=$Ed[1];$I
.=$Eb;if($mc)$I
.=(preg_match("($mc\\s*\$)",$Eb)?"":$mc)."\n\n";}return$I;}function
upload_error($i){$rg=($i==UPLOAD_ERR_INI_SIZE?ini_get("upload_max_filesize"):0);return($i?'Unable to upload a file.'.($rg?" ".sprintf('Maximum allowed file size is %sB.',$rg):""):'File does not exist.');}function
is_utf8($X){return(preg_match('~~u',$X)&&!preg_match('~[\0-\x8\xB\xC\xE-\x1F]~',$X));}function
utf8_length($X){return
strlen(preg_replace('~[\x80-\xBF]~','',$X));}function
format_number($X){preg_match('~^#+([^#0]+)(?:(#+)\1)?(#*0)$~u','#,##0',$_);$wk=strlen($_[3]);$I=number_format($X,0,".","");$I=preg_replace('~\B(?=(\d{'.(strlen($_[2])?:$wk).'})*\d{'.$wk.'}$)~',$_[1],$I);return
strtr($I,preg_split('~~u','0123456789',-1,PREG_SPLIT_NO_EMPTY));}function
format_status(array$T,$v){$X=idx($T,$v,'?');if(!is_numeric($X))return
h($X);if($X<0)return'?';$wa=($v=="Rows"&&(JUSH=="sqlite"||$T["Engine"]==(JUSH=="pgsql"?"table":"InnoDB")));$X=in_array($v,["Data_length","Index_length","Data_free"])?adminer()->formatSizeValue($X):format_number($X);return($wa?"~ ":"").$X;}function
friendly_url($X){return
preg_replace('~\W~i','-',$X);}function
table_status1($S,$yd=false){$I=table_status($S,$yd);return($I?reset($I):["Name"=>$S]);}function
column_foreign_keys($S){$I=[];foreach(adminer()->foreignKeys($S)as$m){foreach($m["source"]as$X)$I[$X][]=$m;}return$I;}function
fields_from_edit(){$I=[];foreach((array)$_POST["field_keys"]as$v=>$X){if($X!=""){$X=bracket_escape($X);$_POST["function"][$X]=$_POST["field_funs"][$v];$_POST["fields"][$X]=$_POST["field_vals"][$v];}}foreach((array)$_POST["fields"]as$v=>$X){$A=bracket_escape($v,true);$I[$A]=["field"=>$A,"full_type"=>"","type"=>"","privileges"=>["insert"=>1,"update"=>1,"where"=>1,"order"=>1],"null"=>true,"auto_increment"=>($A==driver()->primary),];}return$I;}function
dump_headers($Le,$Rg=false){$I=adminer()->dumpHeaders($Le,$Rg);$ai=$_POST["output"];if($ai!="text"||$I=="tar"){$zb=($ai!="text"&&$ai!="file"&&preg_match('~^[0-9a-z]+$~',$ai)?".$ai":"");header("Content-Disposition: attachment; filename=".adminer()->dumpFilename($Le).".$I$zb");}session_write_close();if(!ob_get_level())ob_start(null,4096);ob_flush();flush();return$I;}function
dump_csv(array$J){$Yl=$_POST["format"]=="tsv";foreach($J
as$v=>$X){if(preg_match('~["\n]|^0[^.]|\.\d*0$|'.($Yl?'\t':'[,;]|^$').'~',$X))$J[$v]='"'.str_replace('"','""',$X).'"';}echo
implode(($_POST["format"]=="csv"?",":($Yl?"\t":";")),$J)."\r\n";}function
parse_csv($Sb,$hk){$I=[];preg_match_all('~(?>"[^"]*"|[^"\r\n]+)+~',$Sb,$hg);foreach($hg[0]as$J){preg_match_all("~((?>\"[^\"]*\")+|[^$hk]*)$hk~",$J.$hk,$ig);$I[]=$ig[1];}return$I;}function
csv_value($X){return(preg_match('~^".*"$~s',$X)?idf_unescape($X):$X);}function
apply_sql_function($o,$c){return($o?($o=="unixepoch"?"DATETIME($c, '$o')":($o=="count distinct"?"COUNT(DISTINCT ":strtoupper("$o("))."$c)"):$c);}function
get_temp_dir(){return
ini_get("upload_tmp_dir")?:sys_get_temp_dir();}function
file_open_lock($l){if(is_link($l))return;$n=@fopen($l,"c+");if(!$n)return;@chmod($l,0660);if(!flock($n,LOCK_EX)){fclose($n);return;}return$n;}function
file_write_unlock($n,$Wb){rewind($n);fwrite($n,$Wb);ftruncate($n,strlen($Wb));file_unlock($n);}function
file_unlock($n){flock($n,LOCK_UN);fclose($n);}function
first(array$za){return
reset($za);}function
password_file($Mb){$l=get_temp_dir()."/adminer.key";if(!$Mb&&!file_exists($l))return'';$n=file_open_lock($l);if(!$n)return'';$I=stream_get_contents($n);if(!$I){$I=rand_string();file_write_unlock($n,$I);}else
file_unlock($n);return$I;}function
rand_string(){return(function_exists('random_bytes')?bin2hex(random_bytes(16)):md5(uniqid(strval(mt_rand()),true)));}function
select_value($X,$y,array$j,$Bl,array$xi=[]){if(is_array($X)){$I="";if(array_filter($X,'is_array')==array_values($X)){$Bf=[];foreach($X
as$W)$Bf+=array_fill_keys(array_keys($W),null);foreach(array_keys($Bf)as$_f)$I
.="<th>".h($_f);foreach($X
as$W){$I
.="<tr>";foreach(array_merge($Bf,$W)as$Bm)$I
.="<td>".select_value($Bm,$y,$j,$Bl,$xi);}}else{foreach($X
as$_f=>$W)$I
.="<tr>".($X!=array_values($X)?"<th>".h($_f):"")."<td>".select_value($W,$y,$j,$Bl,$xi);}return"<table>$I</table>";}if(!$y)$y=adminer()->selectLink($X,$j);if($y===null){if(is_mail($X))$y="mailto:$X";if(is_url($X))$y=$X;}$X=driver()->value($X,$j);$I=adminer()->editVal($X,$j);if($I!==null){if(!is_utf8($I))$I="\0";elseif($Bl!=""&&is_shortable($j))$I=shorten_utf8($I,max(0,+$Bl),"",$xi);else$I=highlight_matches($I,$xi);}return
adminer()->selectVal($I,$y,$j,$X);}function
is_blob(array$j){return
preg_match('~blob|bytea|raw|file'.(JUSH=="mssql"?'|binary|image':'').'~',$j["type"])&&!in_array($j["type"],idx(driver()->structuredTypes(),'User types',[]));}function
is_identity_always(array$j){return$j["auto_increment"]&&(JUSH=="mssql"||$j["default"]=="GENERATED ALWAYS AS IDENTITY");}function
is_mail($Rc){$Ba='[-a-z0-9!#$%&\'*+/=?^_`{|}~]';$Dc='[a-z0-9]([-a-z0-9]{0,61}[a-z0-9])';$wi="$Ba+(\\.$Ba+)*@($Dc?\\.)+$Dc";return
is_string($Rc)&&preg_match("(^$wi(,\\s*$wi)*\$)i",$Rc);}function
is_url($R){$Dc='[a-z0-9]([-a-z0-9]{0,61}[a-z0-9])';return
preg_match("~^((https?):)?//($Dc?\\.)+$Dc(:\\d+)?(/\\S*)?(\\?\\S*)?(#\\S*)?\$~iD",$R);}function
is_ipv6($ia){$p='[\da-f]{1,4}';$of='\d{1,3}(\.\d{1,3}){3}';return
preg_match("~^(($p:){7}$p|($p:){6}$of|(($p:)*$p)?::(($p:)*($p|$of))?)$~iD",$ia);}function
is_shortable(array$j){return!preg_match('~'.number_type().'|date|time|year~',$j["type"]);}function
url_host($Ge){return(strpos($Ge,":")!==false?"[$Ge]":$Ge);}function
server_parts(array$qi){return["scheme"=>(string)$qi["scheme"],"host"=>(string)$qi["host"],"port"=>(string)$qi["port"],"socket"=>(string)$qi["socket"],"path"=>(string)$qi["path"],];}function
parse_server($N){if($N=="")return
server_parts([]);if($N[0]==":"&&!is_ipv6($N)){$zj=substr($N,1);if(preg_match('~^\d+$~D',$zj))return
server_parts(["port"=>$zj]);return(preg_match('~^/[-\w.:/]*$~D',$zj)?server_parts(["socket"=>$zj]):null);}$Tj="";if(preg_match('~^([-+.\w]+)://~',$N,$_)){$Tj=strtolower($_[1]);$N=substr($N,strlen($_[0]));}if(preg_match('~^\[(.+)](:(\d+))?(/[-\w./]*)?$~D',$N,$_))return(is_ipv6($_[1])?server_parts(["scheme"=>$Tj,"host"=>$_[1],"port"=>$_[3],"path"=>$_[4]]):null);if(is_ipv6($N))return
server_parts(["scheme"=>$Tj,"host"=>$N]);if(preg_match('~^(/[-\w./]*)(:(\d+))?$~D',$N,$_))return
server_parts(["scheme"=>$Tj,"host"=>$_[1],"port"=>$_[3]]);return(preg_match('~^([-\w.]*)(:(\d+))?(/[-\w./]*)?$~D',$N,$_)?server_parts(["scheme"=>$Tj,"host"=>$_[1],"port"=>$_[3],"path"=>$_[4]]):null);}function
count_rows($S,array$Z,$qf,array$p){$G=" FROM ".table($S).($Z?" WHERE ".implode(" AND ",$Z):"");return($qf&&(JUSH=="sql"||count($p)==1)?"SELECT COUNT(DISTINCT ".implode(", ",$p).")$G":"SELECT COUNT(*)".($qf?" FROM (SELECT 1$G GROUP BY ".implode(", ",$p).") x":$G));}function
slow_query($G){$xk=driver()->slowQuery($G,adminer()->queryTimeout());ob_flush();flush();return@get_key_vals(($xk?:$G),null,false);}function
get_token(){$ij=rand_string();return
bin2hex($ij^"$_SESSION[token]").":$ij";}function
verify_token(){list($Ml,$ij)=explode(":",$_POST["token"]);$Yj=$_SESSION["token"];return
is_string($Yj)&&strlen($ij)==strlen($Yj)&&bin2hex($ij^$Yj)===$Ml&&in_array($_SERVER["HTTP_SEC_FETCH_SITE"],["","same-origin"]);}function
compress_alphabet(){return
strtr(implode(range('"','~')),"'\\","!\n");}function
decompress_string($R,$sc=""){$sa=array_flip(str_split(compress_alphabet()));$w=strlen($R);$Dm=($w?13*($w-1)/2-$sa[$R[0]]:0);$Pa="";$zj=0;$_j=0;for($q=1;$q<$w;$q+=2){$zj=($zj<<13)+$sa[$R[$q]]*93+$sa[$R[$q+1]];$_j+=13;while($_j>=8&&$Dm>=8){$_j-=8;$Dm-=8;$Pa
.=chr($zj>>$_j);$zj&=(1<<$_j)-1;}}if($Pa=="")return"";if($sc!=""&&function_exists('inflate_init'))return
inflate_add(inflate_init(ZLIB_ENCODING_RAW,['dictionary'=>$sc]),$Pa,ZLIB_FINISH);return($sc==""&&function_exists('gzinflate')?gzinflate($Pa):inflate($Pa,$sc));}function
inflate($Pa,$sc=""){$Sf=[3,4,5,6,7,8,9,10,11,13,15,17,19,23,27,31,35,43,51,59,67,83,99,115,131,163,195,227,258];$Tf=[0,0,0,0,0,0,0,0,1,1,1,1,2,2,2,2,3,3,3,3,4,4,4,4,5,5,5,5,0];$wc=[1,2,3,4,5,7,9,13,17,25,33,49,65,97,129,193,257,385,513,769,1025,1537,2049,3073,4097,6145,8193,12289,16385,24577];$yc=[0,0,0,0,1,1,2,2,3,3,4,4,5,5,6,6,7,7,8,8,9,9,10,10,11,11,12,12,13,13];$I=$sc;$F=0;do{$Jd=inflate_bits($Pa,$F,1);$V=inflate_bits($Pa,$F,2);if(!$V){$F=($F+7)&~7;$w=inflate_bits($Pa,$F,16);$F+=16;$I
.=substr($Pa,$F>>3,$w);$F+=$w<<3;}else{if($V==1){$bg=array_merge(array_fill(0,144,8),array_fill(0,112,9),array_fill(0,24,7),array_fill(0,8,8));$zc=array_fill(0,30,5);}else{$ag=inflate_bits($Pa,$F,5)+257;$xc=inflate_bits($Pa,$F,5)+1;$C=[16,17,18,0,8,7,9,6,10,5,11,4,12,3,13,2,14,1,15];$Fg=array_fill(0,19,0);$Eg=inflate_bits($Pa,$F,4)+4;for($q=0;$q<$Eg;$q++)$Fg[$C[$q]]=inflate_bits($Pa,$F,3);$Gg=inflate_table($Fg);$Uf=[];while(count($Uf)<$ag+$xc){$cl=inflate_symbol($Pa,$F,$Gg);if($cl==16)$Uf=array_merge($Uf,array_fill(0,inflate_bits($Pa,$F,2)+3,end($Uf)));elseif($cl==17)$Uf=array_merge($Uf,array_fill(0,inflate_bits($Pa,$F,3)+3,0));elseif($cl==18)$Uf=array_merge($Uf,array_fill(0,inflate_bits($Pa,$F,7)+11,0));else$Uf[]=$cl;}$bg=array_slice($Uf,0,$ag);$zc=array_slice($Uf,$ag);}$cg=inflate_table($bg);$Ac=inflate_table($zc);while(($cl=inflate_symbol($Pa,$F,$cg))!=256){if($cl<256)$I
.=chr($cl);else{$w=$Sf[$cl-257]+inflate_bits($Pa,$F,$Tf[$cl-257]);$_c=inflate_symbol($Pa,$F,$Ac);$vh=strlen($I)-$wc[$_c]-inflate_bits($Pa,$F,$yc[$_c]);for($q=0;$q<$w;$q++)$I
.=$I[$vh+$q];}}}}while(!$Jd);return($sc==""?$I:substr($I,strlen($sc)));}function
inflate_bits($Pa,&$F,$Lb){$I=0;for($q=0;$q<$Lb;$q++){$I+=((ord($Pa[$F>>3])>>($F&7))&1)<<$q;$F++;}return$I;}function
inflate_table(array$Uf){$S=[];$ob=0;for($Qa=1;$Qa<=max($Uf);$Qa++){foreach($Uf
as$cl=>$w){if($w==$Qa){$S[$Qa][$ob]=$cl;$ob++;}}$ob<<=1;}return$S;}function
inflate_symbol($Pa,&$F,array$S){$ob=0;$Qa=0;do{$ob=($ob<<1)+inflate_bits($Pa,$F,1);$Qa++;}while(!isset($S[$Qa][$ob]));return$S[$Qa][$ob];}function
script($Bk,$Pl="\n"){return"<script".nonce().">$Bk</script>$Pl";}function
script_src($rm,$ic=false){return"<script src='".h($rm)."'".nonce().($ic?" defer":"")."></script>\n";}function
nonce(){return' nonce="'.get_nonce().'"';}function
on($hd,$oe,$xa=null){$ya=[];foreach(array_slice(func_get_args(),2)as$X)$ya[]=json_encode($X,JSON_UNESCAPED_UNICODE);return" data-on$hd='".str_replace(['&','<',"'"],['&amp;','&lt;','&#039;'],"$oe(".implode(", ",$ya).")")."'";}function
input_hidden($A,$Y=""){return"<input type='hidden' name='".h($A)."' value='".h($Y)."'>\n";}function
input_token(){return
input_hidden("token",get_token());}function
target_blank(){return' target="_blank" rel="noreferrer noopener"';}function
h($R){return
str_replace(['&','<','"',"'","\0"],['&amp;','&lt;','&quot;','&#039;','&#0;'],$R);}function
nl_br($R){return
str_replace("\n","<br>",$R);}function
checkbox($A,$Y,$hb,$Df="",$b="",$nb="",$If=""){$I="<input type='checkbox' name='".h($A)."' value='".h($Y)."'".($hb?" checked":"").($Df==""&&$nb?" class='$nb'":"").($If?" aria-labelledby='$If'":"").$b.">";return($Df!=""?"<label".($nb?" class='$nb'":"").">$I".h($Df)."</label>":$I);}function
optionlist($B,$ek=null,$vm=false){$I="";foreach($B
as$_f=>$W){$Mh=[$_f=>$W];if(is_array($W)){$I
.='<optgroup label="'.h($_f).'">';$Mh=$W;}foreach($Mh
as$v=>$X)$I
.='<option'.($vm||is_string($v)?' value="'.h($v).'"':'').($ek!==null&&($vm||is_string($v)?(string)$v:$X)===$ek?' selected':'').'>'.h($X);if(is_array($W))$I
.='</optgroup>';}return$I;}function
group_system(array$ah,$Sj=false){$I=[];$dl=[];foreach($ah
as$A){if($Sj?driver()->isSystem(DB,$A):driver()->isSystem($A))$dl[]=$A;else$I[]=$A;}if($dl)$I[sprintf('System%s','')]=$dl;return$I;}function
html_select($A,array$B,$Y="",$b="",$If=""){static$Df=0;$Gf="";if(!$If&&substr($B[""],0,1)=="("){$Df++;$If="label-$Df";$Gf="<option value='' id='$If'>".h($B[""]);unset($B[""]);}return"<select name='".h($A)."'".($If?" aria-labelledby='$If'":"")."$b>".$Gf.optionlist($B,$Y)."</select>";}function
html_radios($A,array$B,$Y="",$hk=""){$I="";foreach($B
as$v=>$X)$I
.="<label><input type='radio' name='".h($A)."' value='".h($v)."'".($v==$Y?" checked":"").">".h($X)."</label>$hk";return$I;}function
confirm($zg=""){return
on('click','confirmClick',$zg?:'Are you sure?');}function
print_fieldset($r,$Rf,$Lm=false){echo"<fieldset><legend id='legend-$r'>","<a href='#fieldset-$r' class='toggle'>$Rf</a>","</legend>","<div id='fieldset-$r'".($Lm?"":" class='hidden'").">\n";}function
bold($Ra,$nb=""){return($Ra?" class='active $nb'":($nb?" class='$nb'":""));}function
js_escape($R){return
str_replace("<","\\x3C",addcslashes($R,"\r\n'\\"));}function
js_escape_re($R){return
addcslashes(preg_quote($R,"/"),"\r\n");}function
pagination_href($D){return
remove_from_uri("page|next").($D?"&page=$D".($_GET["next"]!=""?"&next=".url_escape($_GET["next"]):""):"");}function
pagination($D,$Tb){return" ".($D==$Tb?($D?"<b>".($D+1)."</b>":$D+1):'<a href="'.h(pagination_href($D)).'">'.($D+1)."</a>");}function
hidden_fields(array$Vi,array$Pe=[],$Mi=''){$I=false;foreach($Vi
as$v=>$X){if(!in_array($v,$Pe)){if(is_array($X))hidden_fields($X,[],$v);else{$I=true;echo
input_hidden(($Mi?$Mi."[$v]":$v),$X);}}}return$I;}function
hidden_fields_get(){echo(sid()?input_hidden(session_name(),session_id()):''),($_GET["ext"]?input_hidden("ext",$_GET["ext"]):""),(isset($_GET[DRIVER])?input_hidden(DRIVER,SERVER):""),input_hidden("username",$_GET["username"]);}function
on_upload_progress(&$pm){$pm=(ini_bool("session.upload_progress.enabled")&&ini_get("session.upload_progress.name")?rand_string():"");return($pm?on('submit','uploadProgress',ME."upload=$pm",SESSION_NAME."=$pm"):"");}function
file_input($b,$zj=""){$lg="max_file_uploads";$mg=ini_get($lg);$rg="upload_max_filesize";$sg=ini_bytes($rg);$Ii=ini_bytes("post_max_size");if($Ii&&$Ii<$sg){$rg="post_max_size";$sg=$Ii;}$tg=ini_get($rg);return(ini_bool("file_uploads")?"<input type='file'$b".on('change','fileChange',(int)$mg,sprintf('Increase %s.',"$lg = $mg"),$sg,sprintf('Increase %s.',"$rg = $tg")).">$zj":'File uploads are disabled.');}function
enum_input($V,$b,array$j,$Y,$Uc=""){preg_match_all("~".driver()->enumLength."~",$j["length"],$hg);$Mi=($j["type"]=="enum"?"val-":"");$hb=(is_array($Y)?in_array("null",$Y):$Y===null);$I=($j["null"]&&$Mi?"<label><input type='$V'$b value='null'".($hb?" checked":"")."><i>$Uc</i></label>":"");foreach($hg[0]as$X){$X=stripcslashes(idf_unescape($X));$hb=(is_array($Y)?in_array($Mi.$X,$Y):$Y===$X);$I
.=" <label><input type='$V'$b value='".h($Mi.$X)."'".($hb?' checked':'').'>'.h(adminer()->editVal($X,$j)).'</label>';}return$I;}function
input(array$j,$Y,$o,$Ga=false,$mm=false,$If=""){$A=h(bracket_escape($j["field"]));echo"<td class='function'>";$bd=driver()->enumLength($j);if($bd){$j["type"]="enum";$j["length"]=$bd;}$B=($j["type"]=="enum"||$j["type"]=="set");if(is_array($Y)&&!$o&&!$B)$o="json";$xf=($o=="json"||preg_match('~^jsonb?$~',$j["full_type"]));if($xf&&$Y!=''&&(JUSH!="pgsql"||$j["type"]!="json")&&(is_array($Y)||!$_POST["save"])){$Ld=JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE;$Y=(is_array($Y)?json_encode($Y,$Ld):json_encode_exact(json_decode_exact($Y),$Ld));}$yj=($mm&&is_identity_always($j));if($yj&&!$_POST["save"])$o=null;$be=(isset($_GET["select"])||$yj?["orig"=>'original']:[])+adminer()->editFunctions($j);$b=" name='fields[$A]".($B?"[]":"")."'".($Ga?" autofocus":"");$Hf=($If?" aria-labelledby='$If'":"");if(!$B)$b
.=$Hf;echo
driver()->unconvertFunction($j)." ";$S=$_GET["edit"]?:$_GET["select"];if($j["type"]=="enum")echo
h($be[""])."<td>".adminer()->editInput($S,$j,$b,$Y);else{$qe=(in_array($o,$be)||isset($be[$o]));$Kd=0;foreach($be
as$v=>$X){if($v===""||!$X)break;$Kd++;}echo(count($be)>1?"<select name='function[$A]'$Hf".on('change','functionChange').on_help_value('^SQL$').">".optionlist($be,$o===null||$qe?$o:"")."</select>":h(reset($be)))."<td".($Kd&&count($be)>1?on('input','skipOriginal',$Kd):"").">";$ef=adminer()->editInput($S,$j,$b,$Y);if($ef!="")echo$ef;elseif(preg_match('~bool~',$j["type"]))echo"<input type='hidden'$b value='0'>"."<input type='checkbox'".(preg_match('~^(1|t|true|y|yes|on)$~i',$Y)?" checked":"")."$b value='1'>";elseif($j["type"]=="set")echo
enum_input("checkbox",$b,$j,(is_string($Y)?explode(",",$Y):$Y));elseif(is_blob($j)&&ini_bool("file_uploads"))echo"<input type='file' name='fields-$A'$Hf>";elseif($xf)echo"<textarea$b cols='50' rows='12' class='jush-json'>\n".h($Y).'</textarea>';elseif(($_l=preg_match('~text|lob|memo~i',$j["type"]))||preg_match("~\n~",$Y)){if($_l&&JUSH!="sqlite")$b
.=" cols='50' rows='12'";else{$K=min(12,substr_count($Y,"\n")+1);$b
.=" cols='30' rows='$K'";}echo"<textarea$b>\n".h($Y).'</textarea>';}else{$cm=driver()->types();$am=$cm[$j["type"]];$za=preg_match('~\[]~',$j["full_type"]);if($za)$ug=0;elseif(preg_match('~date|time|year~',$j["type"])){$Li=($j["length"]==""&&JUSH=="pgsql"?6:$j["length"]);$Vd=(preg_match('~time~',$j["type"])&&preg_match('~^[1-9]\d*$~',$Li)?$Li+1:0);$ug=($am?$am+$Vd:0);}elseif(!preg_match('~int|vector~',$j["type"])&&preg_match('~^(\d+)(,(\d+))?$~',$j["length"],$_))$ug=(preg_match("~binary~",$j["type"])?2:1)*$_[1]+($_[3]?1:0)+($_[2]&&!$j["unsigned"]?1:0);else$ug=($am?$am+($j["unsigned"]?0:1):0);echo"<input".((!$qe||$o==="")&&preg_match('~^'.int_type().'$~',$j["type"])&&!$za?" type='number'":"")." value='".h($Y)."'".($ug?" data-maxlength='$ug'":"").(preg_match('~char|binary~',$j["type"])&&$ug>20?" size='".($ug>99?60:40)."'":"")."$b>";}echo
adminer()->editHint($S,$j,$Y),(count($be)>1?script("fire(qs('select', qsl('td').previousSibling), 'change');",""):"");}}function
process_input(array$j){$s=bracket_escape($j["field"]);$o=idx($_POST["function"],$s);if($o=="orig")return(preg_match('~^CURRENT_TIMESTAMP~i',$j["on_update"])?idf_escape($j["field"]):false);if($o=="NULL")return"NULL";if(is_blob($j)&&ini_bool("file_uploads")){$Ed=get_file("fields-$s");if(!is_string($Ed))return
false;return(JUSH=="sql"?"_binary".q($Ed):driver()->quoteBinary($Ed));}$Y=idx($_POST["fields"],$s);if($Y===null){if(!isset($_FILES["fields"]["name"][$s]))return
false;$Y="";}if($j["type"]=="enum"||driver()->enumLength($j)){$Y=idx($Y,0);if($Y=="orig"||!$Y)return
false;if($Y=="null")return"NULL";$Y=substr($Y,4);}if($j["auto_increment"]&&$Y=="")return
null;if($j["type"]=="set")$Y=implode(",",(array)$Y);if($o=="json"){$Y=json_decode($Y);if(!is_array($Y)&&!is_object($Y))return
false;return$Y;}return
adminer()->processInput($j,$Y,$o);}function
jump_input(){$Jf=['select'=>'select','insert'=>'insert','search'=>(support("table")?'Search data in tables':''),'schema'=>'Schema','database'=>'Database',];$I="<span id='jump'><input type='search' form='jump-form' name='filter' value='".h($_GET["filter"])."'"." placeholder='".'Search'."' aria-label='".'Search'."' autocomplete='off' autocapitalize='off'"." role='combobox' aria-expanded='false' aria-autocomplete='list' aria-controls='jump-list'".on('input','jumpInput').on('keydown','jumpKeydown');foreach($Jf
as$v=>$X)$I
.=($X!=""?" data-$v='".h($X)."'":"");return"$I><input type='submit' form='jump-form' value='".'Search'."' class='hidden'></span> ";}function
search_tables($G,$Dh=""){$_GET["where"]=[["op"=>$Dh,"val"=>$G]];$gk="<ul>\n";foreach(table_status('',true)as$S=>$T){$A=adminer()->tableName($T);if(isset($T["Engine"])&&$A!=""&&(!$_POST["tables"]||in_array($S,$_POST["tables"]))){$H=connection()->query("SELECT".limit("1 FROM ".table($S)," WHERE ".implode(" AND ",adminer()->selectSearchProcess(fields($S),[],$T)),1));if(!$H||$H->fetch_row()){$Ri="<a href='".h(ME."select=".url_escape($S)."&where[0][op]=".url_escape($_GET["where"][0]["op"])."&where[0][val]=".url_escape($_GET["where"][0]["val"]))."'>$A</a>";echo"$gk<li>".($H?$Ri:"<p class='error'>$Ri: ".adminer()->error())."\n";$gk="";}}}echo($gk?"<p class='message'>".'No tables.':"</ul>")."\n";}function
on_help($_l,$vk=0){return
on('mouseover','helpMouseover',$_l,$vk).on('mouseout','helpMouseout');}function
on_help_value($sj="",$xj=""){return
on('mouseover','helpValueMouseover',$sj,$xj).on('mouseout','helpMouseout');}function
edit_form($S,array$k,$J,$mm,$i='',$G='',$Dl=''){$jl=adminer()->tableName(table_status1($S,true));page_header(($mm?'Edit':'Insert'),$i,["select"=>[$S,$jl]],$jl);adminer()->editRowPrint($S,$k,$J,$mm,$G,$Dl);if($J===false){echo"<p class='error'>".'No rows.'."\n";return;}echo"<form method='post' enctype='multipart/form-data' id='form'>\n";$Pc=false;$Rm=($mm&&!isset($_GET["select"])?where_columns($k):[]);$Hb=(count($Rm)!=count($k));if(!$Hb)$Rm=[];if(!$k)echo"<p class='error'>".'You have no privileges to update this table.'."\n";else{echo"<table class='layout nowrap'".on('keydown','editingKeydown').">\n";$Ga=!$_POST;$q=0;foreach($k
as$A=>$j){$Df="label-field-".($q++);echo"<tr".($Rm[$A]?on('change','whereChange'):"")."><th id='$Df'>".adminer()->fieldName($j);$h=idx($_GET["set"],bracket_escape($A));if($h===null){$h=$j["default"];if($j["type"]=="bit"&&preg_match("~^b'([01]*)'\$~",$h,$uj))$h=$uj[1];if(JUSH=="sql"&&preg_match('~binary~',$j["type"]))$h=bin2hex($h);}$Y=($J!==null?($j["type"]=="set"&&is_array($J[$A])?implode(",",$J[$A]):(is_bool($J[$A])?+$J[$A]:$J[$A])):(!$mm&&$j["auto_increment"]?"":(isset($_GET["select"])?false:$h)));if(!$_POST["save"]&&is_string($Y))$Y=adminer()->editVal($Y,$j);if(($mm&&!isset($j["privileges"]["update"]))||$j["generated"])echo"<td class='function'><td>".($J===null&&$j["generated"]&&is_string($Y)?"<code class='sql jush-".JUSH."'>".h($Y)."</code>":select_value($Y,'',$j,null));else{$Pc=true;$o=($_POST["save"]?idx($_POST["function"],bracket_escape($A),""):($mm&&preg_match('~^CURRENT_TIMESTAMP~i',$j["on_update"])?"now":($Y===false?null:($Y!==null?'':'NULL'))));if(!$_POST&&!$mm&&$Y==$j["default"]&&($j["default_sql"]||preg_match('~^[\w.]+\(~',$Y)))$o="SQL";if(preg_match("~time~",$j["type"])&&preg_match('~^CURRENT_TIMESTAMP~i',$Y)){$Y="";$o=(in_array("now",adminer()->editFunctions($j))?"now":"current_timestamp");}if(preg_match("~date~",$j["type"])&&preg_match('~^CURRENT_DATE~i',$Y)){$Y="";$o=(in_array("now",adminer()->editFunctions($j))?"now":"current_date");}if($j["type"]=="uuid"&&$Y=="uuid()"){$Y="";$o="uuid";}if($Ga!==false)$Ga=($j["auto_increment"]||$o=="now"||$o=="uuid"?null:true);input($j,$Y,$o,$Ga,$mm,$Df);if($Ga)$Ga=false;}}if(driver()->primary!=""&&!fields($S))echo"<tr>"."<th><input name='field_keys[]'".on('input','fieldChange').">"."<td class='function'>".html_select("field_funs[]",adminer()->editFunctions(["null"=>isset($_GET["select"])]))."<td><input name='field_vals[]'>";echo"</table>\n";}echo"<p>\n";if($Pc){echo"<input type='submit' value='".'Save'."'>\n";if(!isset($_GET["select"])&&$Hb){$tc=($Rm&&($i!=""||adminer()->error!="")?" disabled":"");echo"<input type='submit' name='insert' value='".($mm?'Save and continue editing':'Save and insert next')."' title='Ctrl+Shift+Enter'$tc".($mm?on('click','ajaxForm','Saving…'):"").">\n";}}echo($mm?"<input type='submit' name='delete' value='".'Delete'."'".confirm().">\n":"");if(isset($_GET["select"]))hidden_fields(["check"=>(array)$_POST["check"],"clone"=>$_POST["clone"],"all"=>$_POST["all"]]);echo
input_hidden("referer",(isset($_POST["referer"])?$_POST["referer"]:$_SERVER["HTTP_REFERER"])),input_hidden("save",1),input_token(),"</form>\n";}function
repeat_pattern($wi,$w){return
str_repeat("$wi{0,65535}",$w/65535)."$wi{0,".($w%65535)."}";}function
shorten_utf8($R,$w=80,$Xk="",array$xi=[]){if(!preg_match("(^(".repeat_pattern("[\t\r\n -\x{10FFFF}]",$w).")($)?)u",$R,$_))preg_match("(^(".repeat_pattern("[\t\r\n -~]",$w).")($)?)",$R,$_);$w=strlen(isset($_[2])?$_[1]:preg_replace('~\n[^\n]*\z~',"\n",$_[1]));return
highlight_matches($R,$xi,$w).$Xk.(isset($_[2])?"":"<i>…</i>");}function
highlight_matches($R,array$xi,$w=null){if($w===null)$w=strlen($R);$I="";$F=0;if($xi&&@preg_match_all("((?|".implode("|",$xi)."))su",$R,$hg,PREG_OFFSET_CAPTURE)){foreach($hg[0]as$_){list($_l,$P)=$_;if($_l!=""&&$P<$w){$Wc=min($P+strlen($_l),$w);$I
.=h(substr($R,$F,$P-$F))."<mark>".h(substr($R,$P,$Wc-$P))."</mark>";$F=$Wc;}}}return$I.h(substr($R,$F,$w-$F));}function
icon($Je,$A,$Ie,$Gl,$b=""){return"<button ".($A?"type='submit' name='$A'":"draggable='true' tabindex='-1'")." title='".h($Gl)."' class='icon icon-$Je".($A?"":" jsonly")."'$b><span>$Ie</span></button>";}function
copy_icon(){$Kb='Copy';return"<a href='' class='jsonly icon-copy' title='$Kb'><span>$Kb</span></a>";}if(isset($_GET["file"])){if($_SERVER["HTTP_IF_MODIFIED_SINCE"]){header("HTTP/1.1 304 Not Modified");exit;}header("Expires: ".gmdate("D, d M Y H:i:s",time()+365*24*60*60)." GMT");header("Last-Modified: ".gmdate("D, d M Y H:i:s")." GMT");header("Cache-Control: immutable");ini_set("zlib.output_compression",'1');if($_GET["file"]=="default.css"){header("Content-Type: text/css; charset=utf-8");echo
decompress_string(')c,GViDp5/g%ep~AEOy$i:}]J]**rSogx(XrKKR@%:>!T"d:"RBCp5$7~ydI8dK/(w=5Q9eZ>v=cyi?,E<bn?JUn[VW9Q)ljh#JbanVQaGce
%W0rW!T%9S.2b0rVLW_:Swm8Q4kBHdMZ]%;}cz2zlGp*"V&Vg$KSV=loS)WTa*y/)A993@0`.jTvvoJC>^U+;6cPFd`5?"U~);ldC$*f_]t0I?lxT$Y[Gq!2Z9)`wR^sq
_mlz*Y*@`1#n:|Cxp])~-99)WKVe&ON7YNmF_3VbcpwR)bFw2
Ogo>NHoY5dN)
{"Gp*]t;>K>0L(n%^aAfN$/Kk]oJvVrv4j%g=L`Ak1ZJ4[f$XUREe>>hFOe3>ce%Q_>#mR3&sh:(bPpGS[zsk;."J;eBnc}J$fT.u0__^NT:rN+>^&(;}^qHfD9?vbF0^h,/OQ|gG[HjmF&qBEM:8POvU."0UA$rQuFE-hnJX=ka&j7>LI+^L]hL1q+bxgeDY#.J[M@_uomP&@qRS=}b$vxgMKZuZ[r-ki}"h7NQcxf2)J,4p4$
5#$aay"Qg3/Fsg?8!O.cXW"0RY#B!KvVB:y0B>SG))}S#vwlw6wLp<iF,+x/5-1p<DMs%I#
&>~r]#BJ)iPxX0Z%)f6*;_=NBEWhC`*h[.Tj)>#%_x"8w^1aNR2ti"
2j97bx8Klh1X)`NoFX6=O?LS_;cVaiVzo!pLnB<fcB"7aEIV7Q3Oi5g@OoPaQ]s,N3X|[5D[GZ2Z;O<~FtO`H=Wn.X/<[@fPNNAG_hP#%M6s/[/9s?@%NO8]AORbWuywULW-Qk.<]<Q44`efjLO2hY1"6F<m%7,m!U<=?:`dg70IhYm^+BL.yGh/7Pwql&V+5t*
nF)-G4$S!;({
xj-qB=FeU(GHpj0+uk(K-%"!?u{"zg5<VhU?y&f-8UihU6vZ.WRn|PmnBcdN.h9v,/-?IDPwCLH%ovxQV"7);3~<(^ca?VK,RrK=KWmewr#Y
d,(#BtoA
x^ynqX9oI[E/`<8a<.f"h%Qs8@I==uT0!B8GwZ_g3.fCSiuyDvrrvczIH*bki7Jn*hFn6B<fp6bdrZr&XhV4&j&FkF(s:fEXx9(QqP2N/jm[93knCfl6&pGTA`w2/.,;0#^>:Ac!sZYF2j1,l72YBf#P;M!u7dop>R&%E
d+u%!A}fedkW/#%H$&I/KZaI7S~-njMVI7}PrG&U2.U!Z-O#%6Z]b6u?h
L9*G=f;.+."rt!8[gI[D;-xq//rO-^wmqx~=/Jm&PT:lA$}9JO(`u
$e#*+wa
u0-X{:K0_;WO5fnR@I
6D@6JBA3K;6iby(|^ua]dMo@jK)h[NWYp^^e&/1y,njZ2:9nqK/[2k4TWS5Y>i&aP:;JBU8,,,hy7PoQ[EGk)*yv:)?w[Q70WI"-$CO[NU+mf6b2BR#(h^/0c72IZ3wgiC.V&5/--!jc7_BN&jb9Kd;{"m0e4XO1OO?$?Inv9f"oN"ARB[wVp`
Uk?%>a1VUap4U<M(WuB/6d_fNL(2_EVNp?@lR;+51q7gadeQ,r?XcmqZT<`,Nr.f[uz$YlR%~HB8OYc?-*YQc<:!9]P:o.5rU&:YN1SIw/A63`1=}hQWXgK?;%Drq]3*%XTs?*3>Mp{q;UqbF9?b
GvF;hi6/U=+f_xjh
1-?#Nm/$-E*TQh8C.NI.K=7@j#v:~XFNw,WyNfF(4kGsTNZ5LZaVu3Y+@Ofp`WIET8#/}CP$Sh6!B5s%8I;m|XqkZW]G6e1v:o|xiFlTwXeO8f1Pd<R9nwhEWs*gfZfc:Km#?*U1=H*VGTy(`)97leA=.#H=X&|oRaABCB34E]v#B/|kIY(5{ERo4Hgx(&V?d(6Hn8!lD!U@E
{[ZB&OlN^[mOA1ts0g)WSY;@tYH<8ICaY<HfaqtGzH"C]!HNI&w350b8:Emvv[RWY?5,NK$p|
{8m;AFKZxgAu36y$`5q$C4A.*M0lA"Np(%WRUD02IlAbH83*(fn&fpW-V@CO!)6[(Ixqz9GMkVF([5D>O3e>lPs_BC0QNo]%o.&i*5Vd}-Lox^gXc&@t<m$$jr5_(E9>(.d,CqY_^XQD9YF3.szutTUySPX;|%*&0D~y0k6igmX;#
5V~.CJ)K0?m!!.x&qt4,qetI$5#]
RbcDJR7?[zauG~=A<g-C6["*<wKn!IRxEuUNxE=q=9EZw3_W>y6Q;~Dn-lXNdXn)IW(YY8(O9Ob%@ytY6@T>uL"B
QW*XQL<A?[@T)":5YOeSH5JC"d=Sc22dcI3Nf+_!1Hn:|QPIjpfk#&60@o,8H)J9L5]4kQ5
r9oT5QRFqU&mLUyF]x(Bk/WS)P}W?O:70YB0cVN03<I5YmsTgE?>MU(Uw1"-k/$_IjGnZEA!U*HNgJ!mrr6,)U&C?XXAj!sN*n[_*xI/_BZn+nb3#W4r/lv1&ZkqA.5+xJAJmnd>ayfR$N{[kZ;,3XPsL`6SZ2vRqgRHw&(/~f-7`@Zq6#}!.gyZ1a%]&J9#b-)93Cd;f3pq
]<_Ij`r#,xlm2N*TYqdJ`5P~1$EP@%(AlTTrvD`M?Te=]KA1Pr?J5W2_kOL6._e7@n``f=Jhm]6E4{_GUN^v?wR%l,?4_Ac7,6kH9=e8-]/.&]grkpJ{E)hPm`qRsNaZK"mpFBV-4lS^)4W7x!8htQ#Q_-!Z=?KT:0X{X,m}=lHWdgSVR!Ly3b9EFZbI:PilQ~Q#mlFlZ4EU[(B/XG>iloFEL)s]k!;[6dB7D^6;]XT&?h_,%LD:Phu`mgPzY1JcYhArv*fb]Sr:VWd8[|a%&-0P4K2vK40+_/,wd+F3HEkosKyU"&P/^SqvIz%<6Uf*3
]tHqD[J!%sm}o"+-KdGXV?ukas2,
`*:6,(p)XuS&9@P(KPb`zT294`.m-H:U2K%cmLCO=,}k+;#PPZjxgGC7PtEeA>E%hXSS5fsbG>,_ue]&?5h)DjDh5X6C@bo3~)t+VXWQDz$rMIty+I4Kt
krnn]]&y(q,nkW;G@lsxI,jkL@6nC7_^Aq~R,vMlWxa`{B}W;c4%1S"w9]ntWW_x#+dc}q&9inrwVWLK4l%x_x
s$g$/FtW_pU~qKMBU@x=y1+Y4*g%,*
/r_>e.X[K73XGl?l&lkhCt9Jy9c78a6TiyFh1LZ].s]x@N%*3X|(",svVjLUfHDt:BjR:L#3CrO<Z(K4z.cjYH-<!d!@:nSLrN#qlM6iGw}uyz(xAMzX65xJVcf4v]:kT-{UJ(oTT@"DMC<$3cZm
t.5gWx_nM$r:$6c
f
0X>;u95J!2x_!?)Q]Np?7<qs7O?YTvnmR*JJc(m]$GpJvlBzH>;g@M7=6=<W
6I1W`6M[Hw"srb3X:iN?5epjyf_%+ESr-$l9Z4FUGnX
tCV9iR3p/;6ul;Priq^vgCC2,Qn6l6wA0Jk$]p!OHI<g]E
`+9*@.=./U_UBTu^Pv[1[~x?k}hY5}fBbZy)-O-QbWtNfvFSK{%g$ttOv>cawz)4LToduY=OrM[5rF.q.7V?,!H)<:L:5Z0x&u&DMfh^b)_a87YK.p
duqJt6f-^vXt<L6cpLjm"i.],[,,cpG^[^64`-"w}csG@Ds@1vmh%w>x[7fpg@:_"(~)mKL
uigF.v3;3K$JT9XKHXJ!7^^Tk&r
5Gy+L).1XNYO&?,d^#+5]4TN2[qq^ZkM41X=gH%Ou$D12m(VN/}Dy?SMt$:71TxRp->8LcfSxGY#8yPr%"d8/I8XWj~29Z(F8Lu%Nf46YB
y`B&?h&qeOMv`e>>h.K7cx(Tf_C?fck5Pt_5ARa`Lr?ZHyed
wQY$@UAfga.N?wjF22wd=jN)7iX`BuEHkw~P#H$Maml%u2ahZNEH-W|w;]atZ:4pm*Y7NW[D@YTZMwv0c=?FeXSOJ)Sd7&NuTq(F&(up80hRa+N@vz&TJq&
~L:+I$Z^IXmD4.E2IqKoZiCGm`*o]>Dfsr]"/W<N-^.U9N+68MBK0@fE4u[Oa_NZ|V5Q6CAS+u^UT9eWU
7[
%64T^BV$A%Ywjg8~_&,6t!VZTsTzN]a;TlVw>z5m&;aP)jY.ot6kN-H:?P!:w~!iP[B{Unarmjc
qfd3[jJbr4BUXEt5b>H@u`yN_0[
&CV[ITfBR.f."5R_qB30hW?)B3G`e0WWgGw/X
$4^42fIEG#)!>X9

/)c`VsG`0blT.?L19,`MM+^s,p*p#J0#sFt&:fW[{&
s0m7Vo-"eLc%^3c}Rg$!C~e+$&+URN%C`GvWePtT6wp<@nI"08:81c`4wo&9dLxhUW62q,
A;lZI+cA3g
74(XVHs+
>A-G!7ifVtM#E-hHl%z"<0LZ.ABB)l7%r`>E%2_S?^mL;]WxRKpP:(P^f-,evm_<qxngtTSY@)2tkm9rDiGMSmvb<3i"R1Q#l59,`H2P<7w44R!`WVD@]sHX8Ss@HJM6Rde*Q`S1?4}:&I|=:W-;pD9LO772T++Qwb"(Hkbv7
=+qTHoC+CNXaYNgPgATCCluP]NndkjA?<dy"7JY4x+~d:M;Oft&-[K)v5n8EAB&vye^ispUi.
f]3&8<Kl~&K4a@.*X28$=UTP$#RV,+*PRr%e*Th=$Mtd/>$:+C+Eqh@MeiLmv6uLg
G9/WXl40ArC2.7*MUb$rQX$9e>.A
%r-9a{A9#;O*]m:[4q*/b%%|Ew7?Hm(cr/%&/tZ?D[Rb/lTX[,$(<("(/Ul_[j@_A8Th#@4Df%UIBAq-CPx)W.,ONDqX&fq(s[;/R~8Ui<`rXzrpBOIVH1Xzm8SNaub_E!`q%-9N
7j
+Gy=J_MiAH9p"ySZ<+rs=uA0a
HBQ~+T?OW^`@Jj+.1l4M`LUNF0Aa6ZX.WQRMqzYEJn^j6>kp_m6Dnl
um9Mml^0})p(Z9e/zk"XK9rM-N*:)PVZkBT*b4b95bL->.&J~._4Mr
,see#Fn-s}3BN<FMBmvndTjw!YJ7:?![H&r|]NZA3QXd]tH{QXs_^:in;NAKCs3t,C%m!J1,h@yH=X%mUu%tL}nmxd');}elseif($_GET["file"]=="dark.css"){header("Content-Type: text/css; charset=utf-8");echo
decompress_string('#OsbOb3V?!K0U*,j#-4P2Bz+35Y(O]|GIGFDsyf"RV_CWG&(<hG7poe1|](vZ=6gKb*-e*bfu`XNvNZUFTxP<kqOjr%%43Ge]*BE&fsS#$XGQs=jy?$Jqw)[=$pZs!#`BwhTS`Hx]c/
gWB0SBBXi)^FyF(MQLF,

CntAU.ADCkT^/<4hx@Sg^
Q:{DP1JO0$3OTgwkiNq>)k;xr&Qh*bS(@Bze[?PjZu!*h&UmI7<lxWc9)SaQvxR#;%$<pQAd+6,HWq@]vu3^lY1Y-Ns9y3L5H!=QP`I(rW5Hmx2spr4^XPbOa]@XKH,y^@Lq?=.-z7}qzeIF=B7yM-[7f*y?wDLK<WkFEA"t,#vW6>r<#Kf"]LY,kcXWxcX43
Ass`W9ARbvKD)]-@s[:$!rwYav_$?oR*(xrD_R;EA_gOpnVg]m(S7@|g#&qK8`wv8>Ve+uJAe<BCTZ=x251_N$KrVP!Q@9e&?&z={f4CNVgErN_i?URd=Xht|Qr-%P%uCSWYu<D86`]A3;1;d$x"Gm))J17Q
ZpWmu{G[:S:^$855HJcKZKE;S1-dlyr~:<jt
vN|yIqN`"?)$N>~l|SM3|;g7*iHMqkDXK,u=-Hto:2;IM[pN!44bS5#B},0<$3}je*,c@B7eav8x71@N{#iT(Z;#k)kUdlPj<1JMoyDm5@QZU5N:f5nPG96r~P]]M=:)mv=gMBhrpK&S2geLF@mf&uke2lkXlf8RiG~[JJkKov&yU$W
^-NPh_0Dd/,;3Lh5Xqqi+oH&|*hdQ%wk_U3(QJAG!:|Lxc<M4!tXBPGbzHyeN$$4U![h!BOH|/uZL0S@0?`M=qbV;Bk,}@3+n@Eq"FY;GKX`tx."s9E7uY,[6Rh;.v
(<8kBLH"Ke-/4^wv
dI2k`b#;@i+L}<oMML3kc
T*|N]?c(A]J!zj7Z6v?+[v"xR^qVr&HXOk_>=2=n10?w,o5J{Y;tk.Fnt^[!s$xmrAHN.V+S6?wVou8,Nt:OJ3#T6');}elseif($_GET["file"]=="functions.js"){header("Content-Type: text/javascript; charset=utf-8");echo
decompress_string('-`KbGmTZ51pK,ikUFUK"H:3G}`UZT$]n0n$n:
;[?m]5]ag2W:z>"T,"/:NQ^_bgD2QY.u|a}GIo!>O4Nmc%L@37=MRHU5kUT9og*!t-m[X1*?D]LX~s^jR^?scugMjER0a)`q*23Jdr)QvBn`mm2QMB^Q;rp*550b-X=.iN$K!]j^BS7[8fQF+HbD"u3=>o}vJxJu@7{r6stT<j{"dMey&qhF=s*J(=!#8Xv]Ay^ZGo$69g!k61Eil9|=~c`r-v]=Q_V6%[>7|q;TW@(lgVKM/*Ke&q%nfguIWdn676qvQAKVfj2YDWcIJ1#UNiI=8e#CzF3pxhF,PDh>`g3l_1$8SuP?"%
ku5SK1Hn3K:T[1bIV}!Nh/0He;7f.quT<NX-WZX2_7*bJ^HwX#qg-N1@:E//EQ"Fl:#?K>pZS3InUFtRwXTjXD`weJBc8bm.@]<E[fhD%d?5vH,tVCHb!HIy
eXHmJ;Yb}`-hIKp[en/eJ@/Zd
&-(f*ckW!Avq7_gv[yfg7ew%_`T;WJ#M6kDS
U*?%)b;,X#i^q#X{W[&351bxWhkxhq3D5/m
_XMzXki$qEw_HC[Hqbq,4c[`x`KqM{5lZOFV/7M&]0PF2aq"&MBfREu>&lq.0=KM:fMcD81_q9c]w;#mZX=BeJ[u#(+#G75
6_Xn[fMVsSmx)W5G0k,1yJaG]k+o+
+(f$h[9cQu6BlJ6UkeI~bvqwBtYl#"7JX$Xd:T`QW&BBH-((bK+6i4F6aqOoBGSr8J/kc;_u=^
kw~oj
X.;x-:p:KoPiIUWd|Q3Z}aFrW7ZpD547jkGFS
wL6@e$If<q<Ko3hAps<X$FelCw7)<E!eHXfJdDaZy4cQ-4Y#r_YGWixM/!ecgJ}_eP`;")-CYobyi4|Bn.3r8-o93,%y5CEsP[z$y@HyP7BB_SAM#cXxYH)k!]4;7(6,Y>L74KmkUB8h"vRG8_H#rRCkq,BZt/pxuEKRUU2/7n6q"Kp+Nu~:#H]djC$`F]gjyjk03wILJRgU_RB*R4r>jK4_4;fJL%zHx?1_BB*^R+oy#/d(,xcp7#u;3Z7!zYQ2AMEBN)E?;^/dVCcx9?G@6
R3ubk@wBtjZGF%a4LmcLTit:P;JcO*yH)AR&%K<X6Nv;/>{2fp5g[Nnb[3REgu.8S(WU>Y9SG>t;z-4Y[*UWTK7>kh2?dNXO?2TRRenM+RF+@Z?@q6]?)0=z)av/xM>@&$ZCU9oCXQbm.EevY622:"#vZXaXUn7z"8k9H#Y,4$Qq"Xb!5:Ggj]~2__0mAVk`->8B><:3zrQhO`w[fz%xxwmy*t~3a4Q.Y^d4oSyr$Jc2OCucG]WR,%^<J--K+/XA
=Y6I6Qcfcp?.X@p)q::Nj}U"E?yS)~)4/eNmI[6/a$RlRO7qY<H#;aAwJSer@g
)0!BzZ"8f(,bbqf$&9t%&Wd,b84?D[7&DL/cz#`??49y3*0JJ3@L$K+#9_vMedgKzt8uJnUSIl0eWPd6|w9J
8
!8o$Px9
3tJMIl20`
YP8g3hN#+h%CRE2&wLiK#SBhKvEU<__rGOm8Y@lzwEp3)wsZa/+g#fWbjWGG$+&Z`e#1lK6Md-V&L_eDr,Nkr
=g:UX-TlSLUc>q5t[*iC"/iO[l(~F6Gl;!aRozZg1>"MIcRiCmZ1ba?^+g8-1t^rs;ngU{vGXjj/HU/NeD"Ps}+=6[YM<G
~_/+cKe*NxwDN=^<cx,FoWI>1qoj{,g3UVQ,qIfg#s0v?Q<44=_P2#]i7`8nRRlNDQ8q-$8qwp0;Rn&8}3FC09^1(q;?t$OT(7/nMp_1U=(sl$["i/$o4>>m67@$.haSZc%-{hd<?S;KFr_)+]t59G[c+9*1l?(i,yPqL.72XiWl+k3Wlo=%(&oAu
l[7
get]e#`+IAU;}Bn$+3t]OLGGM6%,>I]Txx&MIut/RN&w43T6+mYNcX#Ja@<&$-x6p7`?=gjg|1vs*WuL4@[v<hI--;x=~&U
aT3DoQl#Cy._A#)m#nbAo"zijx!dh*hZ7--<yi%_lJDteP8.i,![0jO*yxMEMe+pmGwm-V5J?upo/g,jWmmPp/hcQ/9=my?O%]6ZY.6Z:MM]iAF`W1&E`K>,"w}8X97_R?96(rk!WFCr&A|+-]pWK:evA;ZcdD|b~j^Y;Q!Ee"+5Mj>tBv<$(N2m!tOT&d7^998H.j@$]cV7qv&)|.69:ku/w9pJ,IH0~tOA]dylR(i(,SZj}T}gl[#EYM)h4tC,qU_VSwp,RXQqH)F!MC3bBA|Z/.Rvk7d8SQMmdTO9}Ah$h&C#48+"nU%<1V,J%"(BkRL^FvY4+vK3}?Va:67.*vb;phR:1P"VAsAMO!dZ+v1MdQ@[2Yf#-xMcG/7Xh/:S8t2inMm!=bA#vyf_Tu[@vf%e$Dx&;q8?CtN"F4uIX.L@X-HYzN<`{ugQXN+,V`%gx-](pRh#I$XEof&`4W`=zbAGAM`0&pr4qYFbu;6S7)YRODry[M|B:"jxUm44{Lz+Cdx<U;Oo+Tps?jN%lB2?*&B.XV?jvHEbhP]i83}$0]s[mO?U{wL+]5X,
8}bG!HjoHGF*Z<we1R<p4kE_2Fv:4x*wNr7B4cQ_5DjEWz-+V5<wS`Y@$xrPrSBzmiqS
OPm,T(.I1bIEl#J]6v-&x1/r^)C3:NmoIUb.F6Qsc/to2(m2/anXDDTmT=7!T4zR[q}"cmBl%`OeybN[0f"#PFF^~N(ZoA#ZLHb!CHMf&NB526uJ;tUp1t=F=XXsmmq:9%H]^QfL`iL.GU`n%"[k+].UwFX4eczX1OlQl()*y9"L8]!Q,g9Qb=7>t05^H@Q`dTA#)i1Yy>8h^PT)Yoq/O%I?lS)RFKK87;G"R-F5[9+gg;tyEY/C+=x3mr.VN.h40E-q?(pO>K;pI"S<-$;Rgk,lXpeKhn5&Q@G.S1W+@C,TxpIgS7}u9&0.T<TsgL}+{cU/I1Z,w@t?x!~vVA-&:#Z/P*gvVgZ<5:3uA<}-2_/f+L+JR^F)vE/<euC`ovP_!v"Ekt(d=Y?"3A?$kn?-`tJJmC&hgG#1Lg}Gs-!"!d=-}E
6j#wB(1B!e
eam[m5i7_O6VV`Ze}?cPt%"Q@:$
VW3j$qXO.9.26Xi=^x&<
)aE%BcnZ.m7k6rRv`nnJ0V6e/R<}Xc4Yu:PQ!KDsag2n_fq_Ks//
~]|;"CVpWq[J
EJ-tJtCI<fIXX!k(;5s=5)[R,*fUUwXpa8QZfltE7Y.Gi5
=m?.{-,qX_S>i]*&7<aIdT}WDvfsAGL3@!]>HP(h6fq94Le!s8?"*7{*sgKU5f;LY0v2BhomJo%]i(}89a)6F^b+vfrjGn6MbW>P&Ct:~n
"(SW9_xkE9S>(wp)(`hIynmGC6K]4B>GDMZRZlZ{!b8>uS;w?W!gIMsnU&oYNVOmIH8o(::5N+nq
iZJP.3&A48][Y[/wo^877^i^}wrt%>xY$^|PY?_,aD_F5R,$B`=Xp;W*QxwClE+rZ]{K>c5V<GoFhOAg]]}JIt|>z7~UwFr2(RbQ3#
>i^8%P=y:Bg&@Od2QEWM(pNgNznWi+"0U^!yN+00IcO4JKWDV<qDDo^Ob*i}rNUO$?1B63pjEUI;j`*5lY.n(;S&[Pvex<A-7|^Ry
Eb$G66hF!Lz#fMynU*z!b]H2D8*wrRQWWoF=E_G),Pl#KUMdekSK7lUZyXv@OHxxL_ye:iy^P*UsRZ*p[97pY|8UwzSk=pkwV?Dtltg~t;<4X_k!o;8huoVM!{O
$1-kT+ky@m(cM9UUbQ9r:x4^(Sa#32sdmCV1hK6aZC06ohBdR^9Z,$JC5%fm4cp($PxA/*eQ>(eU!j*O/RSsq$=R0e)~7SoT[$VV#5W{6ZxH`T(z,f>8n6HfQX/<YWo&O2,7F?bCUgQm`Q7a1mB-d]W;>uA$gnoSZT&_DPnhh0nlltbZc6ZZ4@?rHBCu;VFX5*M!/(2")_@jeM3hQJq$Ra3[!~cg*@*S3tpn>&hmP#2Ip6B4
v@%#t&=aq$q]84txyJ,x=K05)6xyzXAo>,*U>FPlz@Xhuv}q@?NE
YiDcOp7d(d7p<hmb97dBx<&V.4mH+V(,o[F@W^5NDg16xk#rJDo3taw#Y>!*B"p69&gWKl5x+A6&5&,QCOjg)$J(Q4k3iLOcV#38f<*c!%kPDi;JuPY9>ZSUip6;-_5AeRi}R-(YL}T)rF"mpn&sUxsrnqdCVE3QiBa$YOo5*1td1m%?ui*#J$`:P&dfsss7)3lzH>Q|NT>"]00w^-f)X.<l8V-:xHgBt!o0WcS7P3J,(_dYho=rnb2yOG5iF
)VW(F]Hj*K8Xm)kC<Oa<omOXt!&IroVt>SO^l)G+99j2kjUB]_6,Ar/x"{;@=ZP#JC
?;-!%fgLm<]c6gHd+sI5p*
7,K^I43)8^L=e+sIjXK?o@too
4}p}QtD/-yB*w4UV0l3!"0]J54FfSk[BXBK^87/(9$J2GM:b_/v2Rq-M?Yd?3"9p9+NHG:,q=&e"7LJK/qT@$aNndGgU7H!VEbRg4a2
ArP8l6ROBMaN,~.F3{=-cU5TMn*A_n^Dk;p@:kWf
3fZ=7P*VS=UgtNJ^o(L9b!js;%b=p4l?EY<5#rf!C&Nbgc;->pT/Oy/mA,
Z{+4FR"-h->AVhcXtaZCm/w5Pw"<v~Rr726;+#>p$U9IPrTr^g_v#J[nSwf*Tye
gL.oMOrA^AGOoA%H%V530Y.5BGaIR=Flg0-9b]9w`|V*7)5yh0,VyC5{/DZ.k"QqWr`,<.ak-zK"oCm4J"EYF^`YK_2=ur8t801x<*^khL>daEP2i|tdT-(W*7.gt{D>U},RLgyKm&I1mA9A)qoM7qRe#Co)Wyua1**tM/.Lq8Z)O4md@$V|M@<Ndb8_-ALv[py,tbi;uJkf`Btl(8rl2wgH9IL=@e,Wdim=!sP=UtkGSf,[F4?SQt;<-o=l&jf5u<h;8{V0)PYj:C;<st?c?pD#O-LC$ClZ0_*8v6yMDt,8R?;8L<A*6,9dgf^Mm5!aj"<4;:D{!t+kEIVSG1d-K5aVg*O&)]t;0NI[&ds.>5L&&=Nce{ex?fLSk:Tt!xE3e7/3hsxaazB4-93~Dly;@lc=XLD]D7a,:cE|7UmK?JLFTz&_0wP>@hN"<^H/EZtOtRvTJY3uJ/p)YdI(NCglRc*5OLb&4i8X.e!r,or-cks;9<O_0"@$.40|a7xRN03C4,Q6=0])/KMA?A*>=?o8@SuabaXO
W7vM|lLd4BN:(^%uxi:kYA-OgX8cDZry&Ut4/DXO2rtS2c+JSAM<#RFZ[7g4=eA3koC:Ui[G)`r
|77W~uJ?m3`"+xO44"|IG_.)e7OCsJ4H.pnjW$|%a#km=JR9^&Ibc@E*i&2y3J@2"Ag@e3$F|Z{EZhzQ9oDr.BeEW<c8{RyK_6<A.mAmCo!Ri@7)@b@*Wm[[s,~A41/:ly*C+)AFTtNmusf%.6FvD(@A{-K;Zp;ZpUZz(pv$Ti(ZqBS`6oFa%WB^Dud?fXBvqT
tGimmO`N!!pqpkb##Z@]n]2U?M-k
$L[jE&}wQC_5[C1`*r&W"`+a&^;uty2s/c45@10!3+?;[k#oNPg1(`Wn*nWNbTpt[,`rQ4bW@&b*;S>.nmLL(I?CIP}W7]~a<pQmjqlrgCEWUhM#np@aF+_K7tc_SSawFgu[Pw1(?
T=gu+EU1<deb)4~q0)vG9Y-4?Wv6SIh=ps-yZ]P%oTJ&rj)pG%+^$KB!GyVD
-O7@;;5l>5-q)]hY+:"x0;c-BnvNT>Zc-p+qqJ"d"EQuNeB{B>mx.6yZ%~=6T$uJl)+esYTQa+9=iGBcPO2,K{PGh@<me_N=wAAD2A9s0!]m4N<x)KZVb0/|pbU
d.s~BHURfJZ6W&8nux
,4BJao-WecCZ0R8nnq|Q?Wi=O-)b`m7gK37,&++uO
IDy_34Dp9/kAdQEZGp-Yc&993,71hinEoQCH)o@11?XGfE9e|RK,}Lshv$bhh.;>B34@^
gIM&z&upKY>Vz4)!gX5*:#=.|2BFc9JXkU1#[bWla30ETd&YL3X!xO?A~r/0@krlD
u]?]}?LT3nwU-@iAc>%GU&?BvNhtr,TAlZ_x:]L#?s>TTOs5q5e:Z%yr62fKxl~q?]zYWvd7hK5w
%AO_HeYfi3niYtkjsh1Dc.D8N$wu0RB>Sk.e8+^Mqh]Af,/-*yBB$$(4EsGj.=pMmk$HJBK%*`$"^@9OR.533$X_e$[gj9!4uG_PY>Ilerst?mbk6+B4a?N8]7*7WMc]tb?K$hyW74"QPHV!mLa:<{ujA:G<+/[oya]d!^fKxZ&z;)>
xap<dt9i^w1HbXa9@4&@3jc*yNDQ(X65;Xe8lC(3G6w@>!%bhthM#Vuwv:Xsr,4V@%w{j+#VrXqg=H8>b$v-Pu(2&xRYq8LFP?r2!ix2$(JHsX*#2I>Uh5DKO1AQu/rr!#&%a8m^#)f2o:uhwag1su/W0&Ju^0L0S{4"m+A#B!SPOdN7@}:G=y#EKeQP5#)uXJe`m=)ys`9]<_k7wjS*8Jt&6.#O<bVQ&2CK&!W<wJ7q72F5rPe<3`+VeHIqOPvu"gWnihQF?]:>1r7t@oP"),f~Bli5#`$+YiO9GEb0OQWycO!&PLD1%j23ZxX9,Ro!0BHA9|O8(m_:asW6^~Gtj&S:wkgSv1i!EGXUjM.ElC8@DS(n>H
2#"Fc^l)AuGlapS4odU$^&hy!FiHl`Q]U1qiM-c*XK&F4Oq/{=uqJqL->_
bffo"!`6$L"4c@-i9Ja7()#G3cOIBVOo^fsW=^,y!O4k]tS8.m$XwP=Dq~CRkR_]S->0`G2~)UcD"|e3d^4bTQ6LGmOgJ/NnHhLY2)2`y9+>D2@m9pR4mW=mE)xb8fu;E!1,
a(Cj{22N&7!ETZt_+N-$`kS%,)Lnx[z5IB&qFS1Ib3f6;4TXGb+>&IPSXF`NAj/bxo44&C;BNGaH&*},@p8lZhfZvX@GL9La&H
R;La4UMS.rRTHn$CyrZ0?{+3a6A2]F"DfNuiD;wmKHD_T{%cu[oO,G6?,sSQRVq/9WQp#3:)doO]shyM"n,<-Hr
Ji+LG]c**b^v$T3g&m3>+hRjOO&g/a.4_;D0Ih!pu#I8iQjaM4W>GIv,ce)<Y.w|m`1+C78TR<wUQ{=NvDg!Gd%
gVB8Z2kp%xR{O9pI!)c-mqA,A<7Y+q5J@Q+LT;MJ,8)%6)rf$4%X)<+7IaoxnG1SkivCGTY>Lrw<<ai`-kDAok`m!/U}0^gp"1`F2Q[&P7PU6q6HBj6@0eJeH!HH$A-zs)p
?t>55USYM|0^:V
?10,{v#^PQIu,Iykag]&u-DHnJM>]*@T!_<7EG)EH$Bv^C#T2WldE?^KaF1Zm^iU.Ao*d#<=/#QT`L^o41a%HMX0f0=#%tCNSyf&y3PxQ+jc`(qPZ5EiwiEaLUCO*4f_baKROx_(&;#E#J4nZ]Cm[_"0.:Xw>,)(!j8)y&0$Y[7KQG?6dCE:19TPiY&wB@`
kdtYzy7
&SRG8[ymhwdKNX$F|=9lMMmv$o_)}3`0}R%<N%J)(p&NimZG>tAG~OGpuRWW.o?<NNkE.$f%yg(y
ipgDhx=glV)ZG)K`1?13)g`R"o({;~(~^~BLJXddP]ATH"c1=QDjTZ/KrXyPb!&|VB-}Xsvv&^fl^idvyqRY>u>T1FetjMrt@S
4SPKSRq4&d8JSWC
3-~LV<6j<Cg%Gv
bv0(VM)OOrB@F%"*$JCha02Bo>SmKz-t"H;5/*_0OSj@SD@QU%)/YM6D-959vO2"L0)oR#W+G9(tMLG8:8b;ly<6^C6A0gn:4nsUKE)Atry5TV]Q$RQi]]=)n
;BaE+9%+24K@d/(N(wvy1
8vawM!Q:Ogyia-`kd9XyYX>L-lO?eir~)O!b6I"-smg*?c]nQwAQZ/"`-7h-t91_!_9M-;*;.p`^Z}V]YyE}u3<bG1v6=Hw-KM";0cV
g.7Y9vn7r/HR+}qbSq.1p(Xy)^5SX(36_iMqrg7aD(ZU"^+#"a?1Qf:vjQwq>r0MB]0vLu?i!L$LQ{PQ8BXYCaH1NDtGQmCbUcifBkLZ@im6$}.1.(kq%gae()10eAt!?H^*.t5o%@C!#"(c@|rWE`KrKCiWt-5?S)>r8Omn!;Bw4N1js%cfJdp[_uIG)j^Zit+lWO#"^RiC4q!oop`Ht{ID2GG
b-"Dx0q<*fDshXw@@@uYFNXRpq&_P2H<H|pa.)R[DXPT^#mU>y/{`]x]bH?*%M5m2<+GFme@Ef2NFa8$).5^H-8eOi,;9`LIk2u{:|@ABc;QL!<V"bjq/+=[Pq[Q@KGYl+`mH=38CC4_@E
]1.-
NHa-kINV9XEOCVgT)W-DXFynX}K)iAq/+xZ"XP3Y>;rB`:B;L./g3uZ`Bo(zFR[C>)Pb@~bkJD]I_H8Q"~`yO_i7
%46/_AMl%VcX00LuEX/(.g(bol/+YPQrk7X1N28fKF>*>4%aEG]H0MlwH.ZJK]O6d.<g45Q^&XV,%*O2VED<YJCe55U!=nx^7361!%s*VV&"5aZ3iGP-H-.s/Qdpxeme8+.qzrKLPoj=,]l!,0OZBWr2$jfh{X?H9f:V!wmIER0l:q4B;k-T8l
ot9KE5"K#54Rg6x2D~D1F0VFtz8Y5n0v]7QM$8gG+-p:9u/B2ky/7_p`WrXTB55/:|Yehq8MGIbZgXy<g"F9GHR85r1Za:w@u[a[MO1Ga=EkZnL/D*<0v8L[@/aHru+n5Zm-21u}<aa%xA[D`nAPjVx_J->ZN)ZCl{3rybC]dF
iKWP`Pmiumlr-C][p]%t-Lzsey=VzhtXS&?ZVk_FCmQ;nod9r4KpX:cdn,mHO]y_}`i(OVZn*22Zb7T0e]=x^a$6q)UBgZ,EzbCG
xjw!i!HgX.-5Z$j-?/xyysvf=%]<j/boYKAcE5G%*Q1p.[?G`R7;ZzWV?;A*2hl":1PQ/=kJJ0NPIFRCm_8lKS,;CD7`z!6EW[lsuxw;gnG4B~/](N!3bz
1oa#)IHWTM:
Vb&F^dON]+B"Cu@:O_zaP@B3$TYP8#)FA=Yq$^NLrs.C
I~wlw7N(Y,%I^<vog0lcB^hXJ}Iwm^%^]uVXZPcr6btolW^a"&c+#)o{A`_RLQoV"Pi0%i5:!ioMv.U&jjE7CsKKQ_#wD[1IU>P#={"W6)[:M@*t=ODJ3vkKX_uDB?6"Wb+(F<%k#-,gyV;r86Po:~,E+p:ISBZiGmnY:!KhOQ
y,&!"UTWT=+BRvYLosXqqrV
mtk=U84csh)SHm
X-XKKNjCYZb#R$egJ4T6
kj.9LcxP+=wFzAV
RTlfr6Xugp{*ro]>eIz$x]k4<kKxs_9Ziz!n-5C;Y!"3hb]r5#~!jHH.DQB(=PDI_;[1Y*{p@W(l!x7opezt-Y"3*>kK=^Gy11"LQ@,yh
2c+<4n&WcIqbV/jW>W~1_3_JxBd]u?Hp|5wN]m~3Yfs&LME@F3gkt`7@]Y.j:Z}-1Y0)Nce$qMCP/0o_]<>YKqC%?bJF2LP$fI&^t*XX%Ly!1quRR*2
%9e4u&?CJ%V+V3jb1Ylu&]yG
;Yv!ns4s3@a7i%EACd**2M1`<A6DA3m``q_M!hTw1a[xG91kb)6<FC&+.6;C`{DJt9MSe?GT*]*#j0yy_WPyY}cq8dX(DteE,cN>GHA+%vqSk)G~EV&v^8LEn$@?F~i%Z[Bh"9h:KIQwe1h?1AF}Vo2gJ|P3UR-5gaB.sQuWAk)M&*B]OJU|?I3_Dr*S$H[>J|)M<@q9KaSli{F89U"xe_mO6.b&k6e<`sk=b=(qMkZV$4Cc"El)k|OQ<h-C-C8|`XtD0xc"_2`@L[U7$h5G%2/d@QhV&?3`*DyN6I;#;B2]J}By:fFZRE-WU}?0_f@aR*?-J?)jI`cxBfyf;|o@x%UG*c#/vP/9YD>o&r(2*;aiM9qbZQ$,s?!nv:<aQ-q2Tvaeq7)(6l0a/*xZO{8yhRx5w!R!`xrn?@e?-goi0YV-"<99366l[V
+d<b}.
CM#Z0+,G8,F>P<m/fViT&$ptxe7&GUd`!-a^wY-=+N]wvLVlS<[D?*SU7mxGSv!2)*OGfS0>@^Nm.49}slxtqlsTn-r1=7nNVyCjT}>Un"Uv$C5KFIX=QnDcLCNd2r>z+r]xDO(#&)$K(LAR7yx+9Vq1G9:_y?Xl03kp@&8s;_OG-
-@_+R?86q"9UBGT6#5#P?N+D3/gm++bw,#=wLqWaH#stoplOc6wEO!f0$
0.u_/7`),Cm}ePy%Q7fr(hm{Ce@Uf3JIl{VR#=KB48bg61:Sgo$<`$F`OVA%-ovPSc3r<TT8Ao,.Dp)6hCGF=@)=+23YS|`0&VhuR&CP8_RbrN2EsNHp4Zh6ur&1YNh:74;qwTppe|?NMM%x`*Z8w%C.dz-8J^(|-&p*3c
N;|G6e6D;vd_U:ENr=p0eQkS9w7<:6:fR#=11Jn/:5J/oM9ZSIFOIKv:mPVKF3:6_p4%|0<%Ow.D7WSvgjko~`J-g-^K^Hy@*);SZ%M&"xaUtZnyjZ9y47>dfQ;F>l&_X+QQf#Wi=Y941i.>eW;cLeSC$j{QU1Y&=kk-/DdT36q7NO[R@7iXS3u<6<o_}<]!a2r._S4PBk@-_f&9/..V"l%%r%U*`5&Xgk*BT#8#9?)AK]`:VO.P;5hFT:m_ZqZ^[5:DIoRoxO_.lc>PF21?!h6);)kt.:[]~4T@i%f%d:rXm2}bG[tZY5+c.#.<sGdm1SUJ("V?#%&O$Uta26oP$o.Jjr!pS"D-ZEn*pE{5BJiAY3`4L?10lhqlhR//Dm~(PG-;aw^<M-6az0;&pm73_HmmO6e0;,!:vp]*/=C_1e][Sps:jqIY%lqdY+,0tju;ViAl6cqN2xH1qHBKty"nR2LYnAGDbH?*z-1fgWA!k*;cI/U-5n0[/N9ReFtwgDkb(Ikw](7bYHV+c^4gQy4V#Ks*DOsiP?JJqD`ly:qkWy)lML}bHICGEu6QkUJc/#+]L9#lB>`!44dmp4U2+<e_E4v^`_nYAi3^r=H!wHY^Xc,3DYs=hb38;:p@k<jJg4kaAH:qu+T/7no5v3uSNf9-vc1=ck]c-Z@.ORvl,2EJ=YyJ_sz;(u;A*qn<&p5`x*rM8;H:"c=g~X9u3X-.CaL
Ef>^3)3#2%*pU8nUFbp^zdu!`(@iX``l}CP.N+Tu=CF-+TD%4+g/3H^==!}C|qY23@zio/*q.bDCr5!sRv$8Sv)=[,M"oI[`!)I.idHw>d@)10mNJo:M2e//hH?:Wa~Pgho?
.+C|f7T7wm3UtUrVgQP&)-P3EWA1R{ZDL1-|XEsx0o?&esP`d&e^G_7S%"o[%>Ic4l=+Yi
qR"=1+TGc!SIcQX#VN{1$5xpqPF;ImcEjo5aFP
N6M[o05o_6U]MsB=PU9;o9rns&2]Fnirb6TB:4-zQNJ1Q?7$]YRzc*KViUq0@te[Xi^&oF5&
y1U04?sfeFMUP%92:YFCm>H&w[3@|t-k]*}+SxMW>JBNcuxVK9yZ]2!
]t2KosCJGMr>#gBd[/M>_rJFQ$-wJ
[2DohM:@
/pQx
,y1p{%]8Q6>?a;^s$PWWXHod1Yf)}f^L=N%wMJi54w>x]xQ.%b9;eDHO_e4W9-"hO&oa;NF+Ev|L-ZnJ^5s(`tf2u^,KL>k:xEcvUhq.Cn9p3b"<gx/b}PBm+C~9)jV=yxuBUPE8H`1.,rJn.yC*ldhsm
,_&&otL]@?6K!8M6<2<jd_jG)_i1"PoK!x/^DEEE`HY)KtQa2%J)2a7RyB:scq{WO0CfIb>-8MQbCh$8Swp!3SGAZ>Z&fXP"Yi%!i5)fGW8<h@m50t&:z!3?IIB?c`^vePO#3=c)|(6IoQ0e&j]]Q7|1$Uf9[iGqNjp(,g
&4el*oS&<q]16m*v7tb?lIszuI=gsK(H-=VKs6,a=`U8Qb`aH9ZAkHM
J4g~D@&a"ib-M=Ha]J>5OrLWm($bQ8_,We8"[O6`E%UcnG8vSZZ::upMoci%Q&2-`C%Z8K(XM$Aj[u[UYR8Q?/"z"toyJV%{-
Xe$}??l!d1uWUU1CG9dw+`c%#^*H]zi_2<^&oL4PwaVGD_aF"xvD&)8rcbUzRuSsaV$_a0tUu_sp;W[/SqOn0+j"itGTUo5#sU,bi$C%G_.k
3<cbZ/m7qws6W>tZw]
*7d4GOXfP@=4`EL8+A"5YOs=>l7`p31MFXqdUz%mdeh@5V[+Md&n<FedM`?Jjq[XP/`!BuEI]zgXOKwEd6!u[60^h>))lkp|I5bnym
bbOV]]0iPpIvhwWOR&k*GaefK,}F`y6l2"4w%#aZ-X`F=PL]2p@p[L:=Nu;yar%9bvujC-b]U0o]TxYwdopg?h:b0pV-6tp:!"YM
,IRB+.Q=hq_[")ryWnJ1js1thiUCr[!k2ps2+%BmWsm{g)@O9ig2GARLZQve0jxJbsiK2KUl<C@;3*>%@.^M/l"5XWoKAr@Qh36P7KvkENZs-ZCWK+2{eWXK=df*qfu_YE
.eshc:Zp?J4:^-0-4D}B~M4eskz^SUN4dd[P7e)oop58+PA.jG
pue8BACGwmJuyZ%72z[~K(_;J&<.-^B-;2w"AJRqPkF8Fi@W3g#B*<84nDV.`
=EZ_FoaH>DoJN[Y,>UX6yg-.BY4!.M$EXvj2n^RA".vF^H8Q.|jkZIX[LP2+=Zw2s4^1>mdWz&dVHz<6
-^85i2r([xeDz.i^lV!-IRIf^niB-VX;T4Ei,`$K+K(NrwLP-F
<rm15(ogX{c?;HJhjSwyyMQU"MFmB36&J8.jW)-h,d.OPMUuWHr#B=Oi+y8HJd>ic(G^)dwX6@&9I?=o2bd<J@3,W.eBZV>gQQa302Z[CwEU;D26X39cZlPW8C5)V?0^Y_6R7S9+hEJUa%TqT($Y?4*O
D/5#Vdm"_XvRMocfni<x_y2R%<|E!#Eie1mySQz/,#u[_3j-DY;uo1Pr5,w(t4pkO/gP-Ly-bJk7bS?w;y^*"cz.},nL>`SyeVeu+C)cns<VP8AIx
"z"=e2NEE@CB?qxKx]Trs/S=HSdV[20HsEm$S1JBdO?K]2l_
mKp`6a[F&MEU_3jrI
so7q(qLNb)$<:*%2blpzFN:K(t/KG-2r7O6)+n#l;D!5VdFUC9T%tWAfB6Ym%)
Jw#>+2,@!LZ>!0CGRxPO(K4s?"$DOu0h8h9bGa$v<1?)h4Lo*`&c93MAA^c3qgTL^Kp3KR*sWmxnU(b:"]`aAaS2"hbt:M-qa1]wGq-vBhr8}4V"D14qud]6
(Nga:hdHxS1uR8lal.W$ZBHI/a*hw}xSZ%YLXAL~Mbc]E),GnswGBher;T3/6jW[h5uZ/U(d1)2D-P.hXy[a<VA
gnC6:zQOo8BYy|0OS:An$T:
&m*?>y9g<2R09q6op$czO)3p2It/5oJAIghV&!MwsR9goqwg?X-rd*F$NX^AvLBrFCR,n!rfD]MuD"mJk,Bx4b]JkB2Y
pRQj3-@91dESrpktp!rYsY!s>)&<J[:)t>C.Rr*T2;W"g9m(^b,8:HwfC]F173wAFt8$.ntaW.h_#aV$QWhm!XmAM!Lv@6^+/3fpV&>kW;*n.i55VWp&+*3-R_LHK4$/Up.%{^|L/c2[ylWx^eQGFLe&sl3uZy"W@UpFJ[2Raw{bZ+{=dL%T"RC)JN4o5;>VhnfWM%p#;xPrTKlvA=ut(E+L^49nbG>s"Zb.^-l-k.->]7S=p/gH##?VJhRgSiD,=]6#m:D_BMN-B%
_9G0>l`V"5
th*v8!|8do4Jb]s#CJ)hR:k7uUxP<GbNLhyEjslZAJ6GDbZmCCLTtfz8!Xwiv<#DdH>&s_!w200Ujs:r+7}?$$6B,v^&NyAOuTE_/9@%MUKsY84<s16$0pxq2l=kl.B=BJH5
q[LUE/NIYJH@BdcW/tXw3`0Ype%
RIl4uy5X[jPpOIZp/F@u(j9,h{X)
MR&kmhZ,oL/,-e559Xet1-s*NgeF3:NpVDlG]:gb<46xpBl]vB`IzNs;?p<!}2Zy(&*j8^fBj:i3gl"2}Ye.*GPRG$ad"oPyA.z2zI>X8fRoeq6nV.0sTn(I}GKdXSdrL7cJJ"&D5sfyIRi!*Mvk9n1:RX8aDK]*,X7,$*a)srr[p!{)O8S`|6VIBZi&GlfD`flYb:#W9HjAAJOG~6
vrvN]^K9>g,8x,SQY*77T*YIx@De3h5>saQg*&,:f^3wcN""1s_D/Z4ZI%jZ?aN*([11I[W-yE9XX*Vv/Iv%QI,D&E]cNp2;G1q3hQh4$VckS)we_1_EbC%r=vP6B0f_&blbUM<MC>Mkn_!i4H3y9n/O7!S7QAV3D$RqO&OF;cSQdzC.:C[*@T>qJV40y4`&1+N#WuwAIdUS8mnH#YO8dkNxt?ggb@0_3.htj"oncu3x-+;(CUkdXa*{2}kf/+<p1-3QOH.%S8x-I*?Jxd?3w)!gZ[E/kHhN:)kL]PYOPQSfL^>S<$
I^]x3FxV~eS7oCLqIwfB)cg(KK4W^`Y-?BkXjvUByw+0Y^WxYsKDraAcgWI/ed*yPW?0G><n8"IA,M+e)<>0A9bd[ueW_twqM-9vm=Z+LCWEN];W(j5Cz,%sDnQ_<0QI^<%nKYvq>jY>
Idu9h$aU::21#c%)IP$XGq5u_Kc(7o.sMEWduA`/#JwpQ!(i.VGt=4CCWA
d5/glM7[Z]gv,,BLpQH)`1hdQNFR1
p<xS|<$Sc;kHW?%xk8JKPboBw9AI
GVYk1c5}iF${c,ejD0QQWqKrb~T@RX56[340r+P8U&JNI/;+gEFdo^6Ay/.8yoYMwic@,YB6i4]w>z9y>t)qVJLkXq0W(S]i`S_?2S9]R2"StLmn.?&}wu+Fg-_9#CJ<?sIWm?vN1ysRLn:Xy^e6C,y_L}4Sxu!>=}_hj,hel59+<?b1lfdRt}2xMZHBPH4]h5p|-xFNEX!MOq:6(M@egGG
q[`Q1_LWW]kW.bk[xbxu%<Pf(Gs@u5x"Aj-mR9s{Y~hYbQ4,kiE?cked2M?4@Pybgv7B5.IvvN(b<g027[mUFYd]XwFAfI+OxvF^#MggvRAmZB2",b1aV.l]E9FPy/K"!E?6Z8FWH.y6mqJ8&o!x6a[Mo<;&sq,cE!HMH>y9$A4:gZA?V//CxB;rRRPoi?/*:>^/mYCv
:hzX+Z@5`e~)/yBC(1y+*A6*[-C6yohelr4B#n3>DIzhA+<2zvRC2H96X,o#[LVlB/$.iQOitLJ+}mqs?aV&jg#ARV]Wc0z;,KjNDoN.&Y{/R9h/D#AQUW_e3E0Hia}GZI]bdt)+V_.g6!!Q?3#.6ZTc&C#!m<;:tp<YOak#XkL;gBNfQD;kW4lJ*KLf[Zy-:wowbcaeTI&=xjjE&/Ahx->oERByCnWn[$Nnl$@6E
>gCil[cded^5
dbXTe,]b4Sj!?ffP/"8iGWhMWk4UBa6V^<J@%Wz&UV*k(Y*2^I3zH@en^WghLX/$z&udpSe(c5)S;J7qZd%M;MOl1>dI/|_49us@I4q&xz)J_gjc?$.x*cLRA^fS+-qXmAohbC9=4M7~:
0wb~hhHFx)+Es_!-obViH0c@L8qVH`"`H+*KL}s@XF>uXYHYJPlIO(a?H7+i/WC*b$.x
$8adw,YmUG_H;OOv80axMV*+v
TEJ&_Jjs<fP`o]jN[R=c?f?N!05(*dzng9D5?;0@pI_v!_(tT#M^
.crmgMA)HEYSg:#i
fF%kEveB_-ix}P;hXRuO=4>w}a7UqgX`N@4lKhRM0:w*9>BY(L|dj$4sYM/WQRO/tO1!/@vnGL$hVn2:a<):%Cq"6cQugc}x1l;if-tOg<U4H0l+&ZmuVMwo
H"/QH{U"Il
/ubd;l:hn#Hd;3v6VCIpE"vf
@0[v#;:wO_epMSB3sQTBpi5R8V,w?qHZG{eb+g>$(h<XDL_&EyXFnrZ!(nJzJ6el
UM5_O4J`}R^yn_j?zXDVHg.<>qQ>8K#8c*BM`Rtw<eb.Sc==Bad2/8[)upKVkK1o<#iGqn&X-3/--EqD6RsDfI:FDXl#&1j%n5d3/Wey(>}R$MZx"k9g3w9v_Q,,=G~^JN0[n?{?lMULaj`ODQeRHb3O|saQ)<5.vp?,FLjC;Nzgd#pp>^;q>[")Sr5dN7
7wD$E|w=d{yLSS&(wELX%}y"`?(
F5Ax[NxFZKkg&fHCtf1TR/aUocPf.`!XM=W}k*Oncw%U5RSfJMe#9dth5#Zy(3-*3{O2O>b#aN+,L-]yEzZFq}*Gq[5R_KNU&<T(@yrB=a-}3[ipg>B>RB>>9";^$W$i13U-hL6lgu)"Eu(ktlh$yw(q1<*1nPO3CTyBgK?/h$(j5.Dqt{CXjX"/,
Fj%cbo*8rvxkj$eZJQ$hXr?E?lMz`=E^?<BJR:UC)eYct9V#S]U;uAf=ZxNwE1IF8f"hZ;8PC-@%DHI_Qmp$e8*ub8G1&=G:L!"JUZSOHTa~"qW8VoeLvAW-4|Lo<xjOwc>:K0Ra4;%]+]s=[{YETYOfCJ,<d1%vnseKb<i;-Gs=6k$H#LN&dbvygQ.A(8v-qF??3I)=o,p_K`CEK%#GuCCB)Gd#%dM.NtJ?!wv!F;+_OQBLn=E+<t-u+S,@%3R5VL.OT}d"H?<fXqvdjlk@jeaShWVqW!PzX2(&3J_:#Ehu>VlAV]4Dc
C75nWcg#`sUClq5<8e]K)FH|&o`2QiTruwp^?yu+F}B.D_^1_ANF.l?*9Ki2b6r7B<8T*&H*Wp-h5onb
rZp0YDOYKynDVrRT7+_S(@-$yhs!14W;.k&..(.@p&?X1*g;{L,P]4@IyQF1Ik{9k%*Q_x6pP$(ALrJW96A.B!)cBJmG+(g:Mn3/~uLfo3;9lAdXP%(B/m3/}mQQ?O~]]SNjw"3M<H(u0Dsx)D6F6R11ae*_4L9E8EQZhwy2=fQXd<ccN&r?{xx/CFv:O]]LAh
72%u@5j~u#/F+s9;
-`N)l]D@qa`(F&
),xznZtM=4R1qm5eVNDW*,jO-,sb<Ru~BIHf7^ut
c>kEDck_D0v#IK3<hk5]is!!0kcR0Ul^^CavDe9BYi:m^*=eRBsEz:fUqGZLhOtH8X])x6yq[sG+bTmB;Agwp!kPwZA/^q/4auou:n.;:$+!Rs.a%>>wid2!FQ#q(P/1ONVZv/ZEw&4t]t3
65PPV7?q_.GSTS!6h;pFQ-Bc}oC?X
Y_[O%E1t7CII:gn_/d,)^)x$_QE85n<)]W[0
FjbCVLxe!=fP7y#hu1!TiMu6<O&erYl9C,MT?`)R:
S`A].v2{hv_9D;tA$%w
#+?<*Y6sU^W_RFJUSjSB.xEiSoOS^jj28tB<?&EQeqJ>bJu_oX*)cltGbc5YRjLUfIWNa{I5#+kE(,gd_;BA/]J_gw33>4ow0>VeL)&a<{GO%t*AGnxsd(');}elseif($_GET["file"]=="jush.js"){header("Content-Type: text/javascript; charset=utf-8");echo
decompress_string('.hk^CG>pI.%v=iG1}uQ4(NfaX0w]uq"gBftf[IUAa<F5!&BS[VM)(9z.&G6o`>us_x+:9QX3>yuK`p94CtSb9?CroB,cey+neEF1FnA<8DJ7>aZ:
.qKt<
sArXp23
UpUMq,M^9B3MXuQfl6]v
@SS/+x3@.s/MZW^K{bEaYbULrZP_su"95WIW$x~1glCT)%plK=IB4tS<u55U-HEC@vTQSOdY4uUR-38JVahx0c
/Nq^wK6:sS2(dT0Z$I3m_HV8nmS2u"9Y8N%|p%sHUQ^N+~=z+^wL88R|jVy"d[i6ylOxdAEI=AE^rJ-("aq&]bjK$PvD.((y!v"!]^=Ryko&XaG00"/zI+HgX*bt$@FpQ0tvA#)y0@R1I?Z<Rv3"H;h1]5@Oo_9@+Mi;jV]NgYqDTnK,m0229v[h7*^o#qx*TF+074dZWIL3%<tL@kow,Uuv1ACHpf:]3Va~G"5L=^AUVGUduHq4/W/l5v+MT=wf(oH}%MhTeSH*W@e$;eJ}F~I21CD;:EBSKg>M(lydnQM]X<FODSczDau@wJH^iBm]I9R)_{I2&_I:C?RTJ8BO^j<DxiTR6oWl:3_L9tn<a
$e"}Rzqwp2l@`)lMo]R2JMG5lihiHgSGV/8.30fp
^Y
r>jR,4t<@oe)Xtgv</,)7JUj-7afI^)OO~feR@?v_bVWx//V=$>}*tuqJXaY@URfQO=aG4NjZx>AR{yVdwN|4:qnC5jd-FO;T#x^[h=nUNt93HLSewrARbG^8NrIrXg[F>2eV2X$%l_Oa]8I
m-cUgE/b.A:8@SkVv3Y+&mvPlS[T/oUq+2(wejO(}H0=&n{uWbP+2+F[5e1
+A,.Zb=e+)i%ks^mA?,F@w.rk5[E3t~eR2d:7wY:4bs"?qHW=:|
LSaShYQ/NKd/c,R]fZg[VxRQFg(-X](h%
oZ2Ve3!7UA:8vt%5WP}R8%4GAd1(I;>T)]72U?ZN5rH<DL/x1_3+}HJJ?2PQ}qBT=gk%lc+kc_E5nBRm*)I[TW+cO6%RK^J;RwebvkcyGKAH=$hxCw-FgJ7uXS]1R>%/@:O*;l5mFT2RZf<A/GLplsy!LP-L;(oEBUUZxVkMZt5mNLEJO$iGY5[h[;M%@&J1hn(l=X8G/6rJ">i!Mi%>HWAti@JjO!`oP=L!tO^Ph$$I8M+,9n.[8:Ujv2qu*y;LYyN9j0mHHv}HA,6Z*DprJ8Hr;MH/r]Vs-QeW9&]kUsvWiA7>tS"U:BWw6
yI!r`AOZ."W[X:f,WyClg*NFTi>>l?sy&)rj68N?oc0s&("J@,P)E;uDd;W:yAi=pr0]g9GFqnA_ZX4W^9_q(tgjvac=;99rA1hiudG
Yl^J&sBv/[%@o?2/8ID:5b_07$xfXAwiw2:g3P=vz:<k1m4g$ZD=y=rDwyqi2UobfvT/*6o<NGB`$7jFiYVaE@wk57<Rjjb*2@
)(4LXDGS_]*{c]eVqj[C5b.lW(j?q|@jE~B;D-@];S_/&^s:eGW4gPBM*!_tL[*x.jB>mm%`*2Pl?5mASHDK2#J;Ov^(ffc&WLM]FohQ-xh<Ibx$f.L%>>jW9YDKa@4%cgvB&b;J6]7tWWB?HI54D"9a_yiGiadr3Rv8M^7l!X(KE>x|S:5:QO/Tk7XXpvaQ?xYa>+B!w2]Vf{r0=0m*JT:>YFIAyCI=?m(HQ|HMp(XSFztyZ1!(7()2ka8{LFKh8~m7FTRT<bdQLV+?B:p>WRFD/&cm0TZpCC:}(P
kJb:Q7^0NDj2;jIUN:x)nJKTq<]K%wtod<Wynul+-jhF}2BcJumn>-{.5=`bN.j)h;7Z@vn`F45!O&Z=v._@&m[f+(![JY<_g:N4,.%k99k
Yv(hkmR+RZ8iB;0I2;6l+(E?#4kq)
;
OZhXpv0$Rgo%Pq}PV@SG?gi=3`NaS<*xZD:k(Pw4jdl09ni*H2ANM9%D(C`QF.S[=o"?wClo?ZHd[t71f:c[k=MJ]G3Lr,<"lfNp;;
PqSS_?UnjYRf`na8glevVqbe8Zk`9!;Z/6[:J@<bPy$DUi4.6K^b[Qu,]>E{M7%vW!*rYy;+&g<Y
aRb]nisDPKlb[Kt7c3uK&N~Qf^(G&t4t+e5kLq=2z`9ql+bRW[]=}R.gQm">CM"YOh]"@
Z){47Lok{a^
q
{6$W6>~EsEBngEyv;GTxV
PX4olk(&h$~M:*DADQ7l$5~,~GGK`+/!(r@Jkf;Q=#%;A)-(<``)T1sk?q-as#yQlN9:U;]j[i@,B8!Jw76WJ0[jpV/5451`vNY2jbN0:jP!GNr7f%
2(;9Q+y?dAJ|%!q=Aq.xC+COJZx_KiZv9:@XN+x~uuoNRR-$Q2$a<nC518>:rem&?uB%$6,i&~bOCq3B3`[[fKIyfZI8G&?9f!Ms_tgrNJwVb
LTab7THW"9ff*^QvyBsO.J8
8x7FV*5,v9@X
FQW`iZ/b5O`3*aR!vnJA,XqHmFqko-1pMZ"!/&F*z4$%z0!taHIjCjD)!@KjHL_4lv?0HTQZ%vhW5:BZv0Y#|]1ha7%Nbm`cvA?d9)^(`:gk9M~AoyVu|E?4hmnMgc59GPJ,^CBqqN:+U_I1W3s<-!9X7xQHW%tL_g<l5p<Njp=ua>-gj*{C`<Sjh1
@_Q"n[]oi.R/W#_e%[Xxj&XO
0uZ/)?L^.Y![JJvf;`5mxa"3pfst8?N.]p3$c;tB43)>[Z>HyT
[UaKZ1jo)egd4XcGJw(^^g@+>eB3<#tNqK
&2$7In+sP:
yW`%Aq>usnXE=$0rtAU5<BOs)Q`9(x9RfZA%sW>}A5V=4bbAlM:i9X
kB"jp7e+u+AHK@b.P9-U|/#6k_qx3&%iIqUc)MBb+8,tBX/HA(F:)cyW21(?RN@fu9b41TI5v7%_B3MJ*kQgLm=,:4zwB+x/
Tt8bJvs{h3En)u)J:?Fv1F1`vHUn=kxx=8+|JY@:00clXQlZ3m;WWD>@/Z?v^_OtQgsQ;Cd3L!s5>~GeGF`6eUhakL1Q:@I;FM#wF<?/w+<cN.]mTaU3:6j/0>#
f3iWv+LUJzQivRpe5vfxTYbe&HB7D^O,O1_fONbfJlM/Wf*(nv]Oe.
k#iwFL@X@7?E*n>HyIibOVz(y1x]}5Yz#;2LraR$~*C9]^zJh<XTIOx&n;XIuFU4KGt?TJJiU]w,z-h>F)-+TFTmmX+GfYh<GTyhA$Zg=S6W`!
Tasl`ShX@=)1Qx2%7;BX36;Un#rB%?V^
:%O]aF4q}f&UU0!]my&6nh8^h<N%&jP<$YnAH+[:X)jh<gd^+R:xsq4O-U{8-I/7
WZ24F4C3f0"8Ow3<$)j*i9UWC-HvOT^_Dwa|Gd"8E,eo`e/XbZoBm];BTl*S:&@by/./jad[N=3L+^v0CIT=1Ygy]Z/a
qdM;K+DZg8i84vymU11sCjg;x7/5S]m"oW|>U$7pvhtL*lM$AL>/n,AO,7+<&`HDC,)7qFr>=y..&eyd?)/[RD2D|2+j+X4,5s0jG(dp`M[=u4N;_,`g,(!0~
&epGUh1YLg4#}gTlDF%N/UgkoAel<Cgb/H?q$#(=F.c,qeN&Hx*Lvx>P25PT#uY4;l+KF<iQwjJX%QX>8(DG5hmqtJvSKQn(}$.OUdQQZo]U_YYh+-T8Hm/RLaD%@qItFS&@gx9UY

d}
>p,o[hDQ>P
1cNfmK/U86e<kka@%)0^,5Q2^iBqRz8SL:x0VHxy^zWGZ7)hFTq(8uCH]u8CFn+<.iG%t%i55IkKI[YUT+1%b")0u>vu&IP@-gJb#T
oC3.*44t8^N/s)Xcqj^Lr31,G4CFpq1,9HjBep3YzZu]c8s+>EV(M_:N/Qu8t
bR[QZqE,",m_IkmT)_S229p%-<U,,lMN3?>t+."dB0MmW4fZ+Rm46e)v&nA6Y^OZc//"uH*?Hs!RXb`;p>II{h]*;<7V>rD:{SOVyX(5k^4`On:7Q.63<5HB*<b.zBf`mwb,XM-K:"{kjrAq"h^ek,#>:(#9X<)sk];_%2@@a
drpPB])r#TNlVWu?[%u2*&BID?r8qbWY1^K-h-{^.N[)gs-srnWD&h*BZUA$P7%5#WV#^>#^?pGl,P#?^R.a}iyW]@Y8
"?Uq+KDHO^?RKRtJ
.;9U7m0O>u0K<$v-[g-BHI`(]#F!HB$hZWCZSuY^j;oD<[
E_mcpsZ%1WGNi^>SJoQ[V+gi2;mjF]0_iX>D[3)/P-n)#XpmAwpC4s9dX7[<`f96BC!#,MP#I?
>hb@wd=sLN3.3qh_QadshMRj"x!<Do}g{*a$MF?<`Mf5NqDp3[@ag2m26!S`YUIR5y<JN.v`7d&nCDlCTo{U^aTM[OMIZ1&s/%dm+.*mRvJ6)F3<A_rWPc^HL*{(~`Q"na@2MNxee<f@kZ8E?s|8.W.C
C/E44ap2Z4"|
H[i_Z@"0^*ulaJWI16Lha[yCJKcX0f$oL`o]dQ)X
^@w*:T)@KjRo*,iaA2Z8&7KF$/+_n/%mlLGS=V;L7SM&p_F#O9R,/h;LJu$`:S,?MERT
LK:g"OXj.q(T}Z%?bS<i37lM5i*KCUB/KB,9<.ZO>Oj)K:=SV&@8j5*k+-CuMRvZql5Xb09Y4^[YuXU+`=_"@1Q+<Vm
D9D=rn(`uO*F4.uY&gCrRL1UhEvw/TlDp]Sb!QoL&.8_DB#&BFUgYX0i)hq-<c0cv)nlj[RijPI4!/b#M[<FKd$ww*tK"t%-i<qBob-S-s[
J^<Rf=.L[+0S+GxW_M?WzA@T3!wYT2}@m1Y6Q.8cbDVp]p#sqvg^3UvlLjV
{dE%w4d6B((p}:sexd530_juxkrHFx?!F^KO)khjSBSlw.DpY`@ST:Tvd%s!
b3R-?B_1,;CEK*HAI2HRii<91^y^b3_HH1qO=1wvpUnG<-L+J`a>oy]"b#oxL~@nM8h^wgjhR]q8f2Xj]EB/grwW`E>o]R(3g6v9uhJGJehia-?pS>h7Uz2PTa?c`2g
G&mZWR(Hi5P2]QL124]Kog+*`gmZs_e~E!8$*opzMEr~gx2<gvc1*l3U7;h[d)M",U0Eq)nqu.FnvuW16r%54N)~tu@FI7wO1LI5?lG@?kG.xBH@y/ih4+0t!&.;:>mK(umx=GM~BG-sW;]2b:d&g,UWoDy
m,Nco&gBntGxMNRo2wq8&`[]&yxZh_rvm[u+FzR5rYU|d/?%[ymu6%Bb9W+xi+hXNSAe?hYP[bFMkj^pe|a?l4Ix,R;"y>(qb/KASdo>/E0e6Adw4<a@>BeSA[a<x5`Hx_mx%hy/e4mGXzSAU`FGLN2sp%:Cy-U9<:)]5~0mLkizJ*apc(C+!|<{/mLB8d[l3}`~LqgLh|z#c6)3qHUPOGH>u/UlUIcjJ14H`-QtAS^1,{+|(%Uz4je>W!4Tl_@K:6l-?jNvJ%lDL=AD^0=>T8v:yzJG<&3cpoBvAdTZ]T
Xb?l9dEYAU~W&9s5cibIeVbhhq&kLAi]eRnX*Tc0L[
kUlM$?B_`Z^_<)U<]JUv]_n`fCLOvyK[n{mbkL?fDvo~N[Xq)DmO9Vb-GhfcvM*IagEhg8F1&vkrp+(kX1&I`UA1@aQrJHngjb^+smH_1nbR
-7Wpxiq:er{H(&PQg;g>i"{>v[C=cgFF@Ex
M>xo7H-x71p;#;`#v_0AHD.1^siHhyb;r4JwvWvJUB;M4I!Sj7rrKx[:#Eq2vb9iRLjJQ<,yD
KV!U[r==^nJo>Uu`es.05ajXO;u`0A@r<;qT]Q$n71zp[.*MBj&={lRMzs_wh!!iu#s*/6a=?_T
j=5kvd{k+_P:2_Zl~VE[r;)cKThhtmNU~AeIO@H&r6[)-RUeLB@KSd7*%@tg/>`P$v~,3*xu#1/4>`d^q@9GefJq]:@t]b?"$qI^][#l=DkdVcxSRz#]r+Fk[+(pr0cpUHB4g(]N:1lJvo6<0tY^uS}dgP#,O$3-v$+rML?1~S!R1CC_bFbAteyW*LA`vlqqi6(>qgmm)]u946cq<:-Jl$uPyL.@6k9^+okq:duWP,S@9_NyH3@PV#9nHeC:mPC(%e?2BLVSS=xmjG`UD/Mpj4qx|?S!CG]1,Fpxt
qS:%b<bW1ojd<BIu=RJg|Cz3flwr,.}am*f8^/TaTD"M5b9F)WbHKnJT-U!9?eaT<+|kzrH:}lSm)6;c+]20_QZS-<@wslO^MjzN[Hb!u%mB6V>HXwS@DNuK1%+OR_cHH]j@a`QG8GtQ
eqBsGoya<t@SAo+<@tw|R+q~6-sfjy$e#s
PfW=*?#C,Qk:Q1R$8700c#_:j%>q&Y
C)tpU&#1>)_;^?T95$,TQ{i,8+6TtW!2tF+6MDDpIYyj^qFAQ;xm-6x=gj9j@!
RL}.RZ"UFtU`f3DqG?h#@3fn]]hu2?f^.QkJ+fZssPF6kJvHAbzL_#-CTM@YvYSI6G~Z=l4^~cJ,^e"Hcw/elj45VmQ>:H;uxm~+DKri2>-7v7;+?j|NHd=ld*^HZ]vvplow?m"quayNJ@LU7M*g}v<`c,oryRebqLPu+hb_zifI)H1vU^dcze~Ro9$xY7VZjWV*d;}ogXU
8m73*e;Nt4-;6a<uo=eliRlF/Gq9LyzcCv?cFWZ^l3VF}`"qn?dW_]z$cK,c*oKgy-EeU8[ywvd!;5
u8,)"Ee96WOkmSr1GnVb941Uc3s~qmj^j@eHaV<zZU.ggJZuKLv_w?a]7^=K^t/5Ffd#&XJj,C6YK<HtFpH28A38W`Mp=v=%*g@Y51tA2QFVk7QlGQl_yc5~@orOs,<uhY7EZl[+qS!oT#x@ktU27geW=B@r=,e5(1vSdNRDRE9kAY*QMrTc:3?vsw<=aEL{_5h4DPJi3}:@3yuxZQU?o|YebWZ{nJ&t-gH;IGx+K-Lhv`l}G10JPRp*[B
J,+%^eh4*g"JDSc1K=,l:h<o|uc!SHy2[s9vdPMlLLEA,X^X(qRJn7wZOav?LBWcWCa@>/^<sF_A*raC*G;?1-nk_Td_TV{_|Ip@sQ/<Oq1*#%?mn]g=uk(I[9,no.KK95Unzgf4syQ,)o4%gD947VgDI]">ho%x4q28N>w3</h7bL,FxmG>TVTa=7r!cBPar#s??sL3.Eu:OM7o/8kjgIP.Y/{=~6q
MxXpN5|$0Z:a")[Xm
xwdh:^N$Ok,]@;
aOUiiB?nLw(m!5+Vk0
~ANT*twkjU<>#uzce;:h$_~(Y3fBG`w_=?(v(9$0M;GHU"]#0p-cGk6[I!ula($Od@z88mAY5j"&P@KW9sCbD>
m6!mjdmEBMLq8Q(mw$Rw^<gMx?Dy7;+Hbx)DGAv4Qt8hljy)RfAE&Z_hr+H7GwefL;<?r2>@A0a~"{*w]COe;W$%!F%3w9m]AGa?2?@g
97[Q<XuB?EYF~a)mk?@)bUsB<%uB87Ei(2g]nH)EVQb>CZBY9;Dbz=w
_8hlMov?Vw_]jdDOZ.`XCW/
{KIWy4-Al%|.4G-PJ+<2x%W?0wUNTqiy[WXr=xA7hR#s$`7Tf8]1hFZ^mC7Y-L_n1N.E+D;93kN-e]tx7X
/:AgaUUp>Cakm#=Dnz;Tk6%3pBQ5b.$y;95+G3Ue@ExJx=8qoZnPIOIb$X(D^B#KOiTd[p_+U5?Il-4oIe,JHO.yF<*j2t_G<6rzUu,/3#o+Xb7!Xqo@k6_k&7plYm
@IUaSTMrOf^n>+.KSyr
,+Y&yH+(-g;2
kwY7g$vYhF
cD</y72XOMxI22<l:6`^nI#S%Ugnu
6`I
WXY4WL%w{`Ng4biLL5aw>;"YdZcks_j<)QY
?D_0#riiMpE[1r9`!MVsdFhbO>5&/Y$#
aK<zX9R{oG^o_s3jmB#@*D!,E+q}Ae^bf@xg@Qv`)3,x3<n>6~Q_E0A!.05UUUj4lJe"x@_,Q64cOFHyM1*z*v$T;>H2e[
;Ju"S
5`t,{y2H@kH+Zg~g`W8JO04`3-CnJ%eMW/0"h%tIu7voK@&3ajGO{
GHC.k!:T3!FqPtZe
>TO(f.`1MhkQa^hb]7ajihTXl]OjN5[+Cuh2eW44Ht+,4b!Y#os
.Z<`Tdp,DU&VFA)YKQ,ARAr!;w]Ir7j66ls)QK+72/^GkH>d%IyRBx0~c#+}n=q]Y|f`DGkswrohUJIR];Un;zRG7F"<WF[s>KkiP(Uem.Q}
r+|NG[euV[&>GZoAofr;jbPMjII36Zgc<x+fmhGG.hhHdmo4vZsi?ks]]*>2[*HO6W%Y!kDp&eRCdP3.v@v(B8&w`I<VHE}Y`KEU?SWdMJ54f1}O;WzRGPve
myCpG.Uij?k0Yk-pKf=erI`Uo~qyOWiJ@#@NUXJesuB^?xk@bYyLBiYcG</F@q4ABo_].J+(ys%z,fwz">h~9Pg+]Q!bU^&IrAj9vur_60UtTL@4P[<a,[w;`"Q}ky]^ILDyKeka4x7YgFbTDlU7i:GJ-h;LBW>S_@$-xBQzkDOE@"4ps|RSf!EV:g0G^!,o`Qx{/N-h
/<[6y0f2mfUw)nK`SK)"zCKd)8Y2JPh+-kg,Q1XFAlDf$=Hw~6lF7oL.HLx"pKcOAIBRB;33(x3rnWTciZM1@wC4e+ty-
[FyP3.bZs@_UXVyNLuk+U>^>9fxc#J0g:jk[ep=Oy/]T-_3Ir6KFG*El2/Ft+PEkH!666rF`yEQ<9YNeWqiTK)Ra;a!viZ/P0;5]RL_dq)bE>bvj2<UNiP5o%^ba;sFj/lR%6jm)qaX!AbL-;C+lyv{7-U{C"FY9sdz[`TSg,6$t&
:wn.nsF1
Z
:])|pm50[`ObgH.;b&%8Fl.Y5Qu_kURGF[Pv*`Rc%
_)1%"Q%Q1L(@Z^*V&R9r
"
.fRFy6L/gBLjC$UtmyquI1f(/u!t?3hs_l%Ld7Hway/.ki]^yiY?#6h<n,t&f^*-HAYxWIL*[pz(y/Kc[wa"nW{$Kuxe3uE&8D5M+PzG8"PYw0Xx`[`IYUa^taky^Fw$~o<@L[ojL-!p0YQuESQJXc.3+X[1]lGpZ;RZ*G&`lLR2S*R#KK[1]?YT?Uc1[Z93OyB<qmm+2$5h8K;J-`c+B_,f3ExMdQd1m7Noo?eCX?huOLlA1`wd:"P?:A%n7:~4s
~9y@mKu;[*sB5[v:3)-EVmPe@,2DsoWJv0aaeW"V5e@Lk.ZJ)2/nQd<sO>*ZoQg:[Fhfe.X-^+A.TXN7!@>.`[97
TU.xBqsa$v?7;!/7/+FS%H305yqyn+u#<{v|3Fe:_G"H[VLx]u*{UU<DKhhjJ@bH2<hbz#1=(8[7agQ
W51Rx+h}]"V/9v@R/-]b>X3PenFR?`#,Upe?Q|X$E
lgAGZ=D2H9FXGV]J<LDtBl;+rm2QWNuerglN[TnY<ZMvD$2,V<o^k4aJ-lb@v,T?K:ldv.GKy97&><d![zp*d]-qyCC,kP0r;{6]=Hx:m"[6ui6[!xRZby7Te}K0_vuV`Fs2
R]tSkPQK|U92>mhmGF0]D;UJ7py81RRiIk.(:bJnghL&2@Jh-w,ak_?(R#gp]9eb8b$53E^)#wbM?PfBa7q[J)!o0*l&}gZBFE+8OSS>[$RI*ZYnJQ[6D00uO=]_kBVoVC0U~D555:<q
=xD1]PoEoq2{^!3}i0>bPUChO}]nS;aj#xa|kEY:@^C?]eJSAGxLIv`e2Z0+9U^jx"*fI%Jbsj_V3N([n+idbwRM^{ZV
:k,ev&Z:F:kG?Nv4}1`sUAJC&4[NrE<g7t3d<2)]}ZuryqZX#V3dMc]NRXDlLcg#=6?sY[hx~%UMG89&R5uCq%.tM%)wnrnV"I``0i;/3[LXV)c;j.t[j:7T*T/2P$EG+jAT4EFkRfwjSN&rL=/G9S;eps:y-K2;25CXl-9Y]C"@qjXQZ8N404=08]0NT!1jZaSQHM,KQR@<=g_W9>GmFUp=,J=-{^d_WEkb#P>@6n6;b)/J//?QV.uS4kKN8n2eVOtAl%[eGkB;SxN4%/:w[aB1hj"Vk
ILaX5qS%8vTU-F)Jo[8Sbm>pTWTGT2y.JWgbcP2i98jC]1%h;:
[`
]BS2|J:Y|1,D.`RW|%Vkzd!B!I)ugJ
+-Y$rimTxY[::H#G00J<SiKM//MF=d$yHvNT^-X]#DE"8HBhN9>#<6n`TFLLmCwd,N:+bCXh]Kb(=}=XcB55_T>c7tOcd{)-c:$DF$)|$GbQ-YuZjF@fE/GlB
Bv?VgRUwf]!~d/,.LU-9tMYdYtJYhI6Lc4*2MBje>VgE4rA6pntz:dB027b9>^GFQ6a}GTOZ]586wSg:x%xJ1Z"kDa&J<WoKXQ]`lJtt?La{2wf(E!7.NVLl,4O-CKtK$p&U[A3%U}6y^,5IhNWgI@9bW_Hb?cx1[-a1/tHz+3r`W"]$2)T*l!tEYbM{W4:_ZT[~S<s??Er?@07@,U>lupV_TG
cMxD>F-ffJdFhX3U}lQIfE_%d,2a)i(`<VKcKm;t{2u_I!w4@1}R^xoZvE-"f6t,,(LQp0wqY,h7M"XWK&<4?+^yVHfT5!ki]7G[yT42aOMZm]YYdk%Ci%!>%,Zjd<S?(<NAQ5&HrtiAghaA9X}G|;-R2x__rLOd~e8m<>aBo?nk{N!Jca|0idmhQk>lHPr5*RAK!
M<|waWX
o*F$`tG:VI0w+Q`g[r^xn]2^KX>c0*x
qj?;8<wASq.6`+rZhxx_(RNc?*}4m,JGvVN(ZonV4I"/qsuDGc=;C(/0uZf9vG-$MDcmte
uV@Umx[!yO0p&]y@U,@!05jW?::`qChXOt!n(}h]/v=5r`r3qKFRDM]{;a
|."JobiS
[|(?Xav56{oz1vj[?##*?{QIe<ye:W6,uL&YM5J0alC:n{bNWum1tpv.b/ObRJo-:@9/d:Sp
.G,_3:T0Se+AzP6Pl9
I!I04w6Gx;j!&Wwt?Bv|ozr0lu^A!ugBHG*LkJ:D;[@(]GG<9NUL6:t=;>?J>3x=Wxi1B@_cWbEV
h4.h
ux[I?t?d
^1C5eb}2$KcicyqZG7+G<lB@/h<A8_{5hk5jtq*>:?]Exl+]:!m,
c[aQn;.-5M-0Cx9W.Q@&n>iQV)<pnRchwoAoH8BoH#N4YRg-ZYTN.#W`l0RA.svOokS#r0F`>_7Fs/GQ?CG*<58gMn)c?uGix062V9Q
:>,>%[X./P0[j[5x<:t?Y1TEQZJNGkI@m?)ojmx1mI.j3!R%<Qy]TYAiEQ
$?[O|dz0k"YS<@rvMA=h-w[!lkg.o@!r:X//>JGL%]!mi_"nhb<
~s^9Zuqp?V=LMuJZyAbbr^%BP%XE5G;y,7%iE%re_kj):kj.4j{p~B&N*r?#t-d
uB39h79QY11
DZ?w27-
0mK<oh
lz6ASZk-Dt-RZu13>z2&F1Jys~KK@%jYZsF$v;6N[-vElN->*n
n2:K$<w6gR!I~2:AW<[K,KdUabn*2PvP~q?F0<(R"ns5~m)
Rb+LI%Ou
H0+7?tFAB78;?~`El
1ws8MxUQVP[%TNqUL.712FSi0^,7:ybo-y1ShAWs+wRE^l<0OU7*bk0Bw3j{uH]}rvoP:~J"fA&6gXbsVO<Yp3b!$,_+jPT0*JP0Utd;N^+8P?)7;
VwUcGO0/Gz??&Y)u)odJuW:Zk&n3/MH1&N!
&ef}FV:U$v=.lweZgb7NZ3ZU7mb6
oK"?3EsCa)E[enVoxi#iCLr
}o6h&D(TvrXY@/(pz<n]#U;m0XrO8(`+RAj=9DzSs,(KT>Y,G;0BrJ)E=.33uQ/ZnL1lK3uW()i?.;Mpc[~S&/Z[-inP~pERsTyTI[R<!kri[h;JY)Q&F:8ckcF9VqxyS^yr4_xR$JY-Ko5Q1g*tgZRj)YP[:8w;-^0)VkQ%qoyvB`aR<viE{bwgMHU][)Vr~[xU^@=:`Wc1D5u,zC[FGgkt``Ct;TRHP7
P_8W$Pqq;Z4{0+9$Q3=.+9*%K%Na9q`IH,[,PTnQU=Xt`m^mwnyejI#|kYb1HFmKHYF7>|=EWOqiA~t1EZhbm<7$f)P9F_2OG&MM)qhpAKrUh&&&ad
f?@,Uq)cY]N77sR
PVzz",UIu7Xym[br[JH]n_r@D
K59bZ^+1$8Rb[@Q>&2OhV3`^m]NB?X%b*SkbJ28wEY|=KcqmKia+^pvq0[x7A
}anW>gHFZ
;1/J~![SZJen@<xdvjfUgP5OUlmyZ#a"]hm>q49wix![e,FLYV/nC*2clm]/X]zx36fu0D0cokOc*]YF][|*!p4ow9LMp=z5Nur`ziC+pdf28P]^d4~j7o+xCw"ddxpd%NkXjV/d#xIydlH2m!@Hr,mxkXq`rS6fIlG)!6c$`^PK{z(rxfYyE@%>l59gKB/A$3iLW`0_#2`rmMBtBqG`bq#fUWpR+w{x{mRr)M<W8SHtSnv:aHWM)"z_Cjj7NZ+w7voAV71?vc<a~)Ww77_f@5(`(Web~,8ntWC?2OnUKbCJEgdnsS%%:g;Z&1-,7rNuP>gx?:"i<s1hKmU8Cpb?MH!.A[>nyG/E$3:@m%|+xJxb~m8f+I~>{ps"P`W8]&&O.P!EdW;AjpJ)F;|Si=i]MFHdN=qBcDK-
WnEX2:h^"*1IalKu^ok{r]R+J*G)BN8x-h>v/4!~3PtSSXkp&
[O<|>xu0J@afN>x~RTQ:&]2|*^%v5m`=AiPsV-UJupme:@TfvzD,DD!&`Qq:n-Y"M=ynS_i;I;6+&i_a@^p8,^]x]jJR%m5m^T#H_>]"4[hUw8I}YNOZW#kum*+JqK5xfKC^S$M"k"qb3Mc]#7j!x]C}a:8)Jn@m]it9KyZMD}rL;aZj,P7Wr~s/sc]mwNB~`v.k,rWKW4xtW{?g9n(>r`pIDSfb=([$eqPR)S"5NmeP!h5T@9N9E
F|vYs
`!K6?|ioB7dvl;*_o@=).loU?SWxMrs_,8%:w>sx/VkE?#gqP&1g2|JiV<P@0cJB]j_WHGy7MA]8Ay8~+ivRt-Fq`jnLwlS$@(MUW&k7W[g@**o$!-5xhpJCh=w"x>Bl^|2Hn_yuz$PY[%JAstnEHpDc$&5oM3m}a54f[lx2=,LWHKMw6!s3j9o&a:H@tUw>,c6]IcF+cYKHg
D-kLYOdbt<l0Lx;RbiL[RxrdUf3~^qNZ<(Dd>owW$gEXn1qOvnnDl+gt("(WcBa>M<NmcL6UHDZ$T^?`RfM94&cTsn`k4iyg0bs[bau0="XdkuseCDs8SE0Jm$/e,CP}[6y*_aoHHKt9#:^b!9a5KfH8B7ithe_F/htwf);OGX[$-%P;X!20YCl3y!GlqR%)OKx*SVn=0G;zsq/q:}mqZ#8SDF6yL[I6K^-gDO=v1r9+K;dfKI;4D0Kp;=g1HPeSVp_C!v_UdPAt@H27>C5[6YbUGZsx
~V[21/3qdJ#bs<F4hhYA{$XB
m~w(KknA9yiuluA0F`f}EqRhvi1Mc`LIduUTxk%!L@$asP$!c=LjXs>r5hThxAx/Cz*gcziYw/P
q^GtZ<FdlZ<]iAPiMDZ;v+O5]>PzuR/bu:53%
cP5J7*^Tbp4Ya$80(Oi.2TafbU6q$bVf]5LTf#VeUp_F/tAhEjnV.wg~-l]O$<oVvme$$/`M.tCjsWAjR76VfckMMm!AuoM^h.yf6",]TO%i&b%-I%k(/%s.m^[O(T3AGLTr5>?oKtke_=B}+h!~2/m`J"S&(teXZ@8V$`d9[7.3GC6+!bm>7yxB%?ioo-Z*p0A<(z&|7Sw^D*BvMz=noGdcWOEqkP5ryf-HN_06`k>bsBO<kza6`M_OPmEWw]>B!UW=<l
rs()0<l^F-.0_GdfE6YBs9%3!0bKN@AEd?_!XK|)?;c>!.b233BQotwTxuun-wb`M)#AKOjp2:p^luFDCcttKj175K-bKpu?AW,oi%;PSblBo"]#mKG6(l{wEU?-iHa8@sRy7I6`gBZo[N|1@!k44db3Y4Cp(K
#Ur-Er7MNa,9Lr.dhh#/fBEn91
cVOfGo?6kSJ_$KHwC]+em(hz)f7p/J|W&:NC.gI,OB-iF3_w2K)MKXS*46hM99PZTK5JxuvXRAGi!+ZPccaf,,Q7A2@GPk;m>_04a7jA%h4L!qHugI(v}sb=5`|)cADOr;;]f_a!G_;RYSN)XnjtbMBK@vH!$4"0y5,l&n|t%hq^#lWBQu7"<!EsSMkes=jOM>7&]^eS&BatB4P6_Km:.wjv!cXIN#)[ZF:HlE-7RG5sO5_:hF8Stu]xpa2*65kS!MU0Gc|a.@Sb]HC)Y#/Y
qj,oHB*0?`]k,^]ThNQD.x3Ku8l_DTX$.6,jSrfL:vh=gp>zyC82i}pnR9BV;jBiZ+z&%K,Ddi#$srcK9Lhg7qqWQjQBB
^|&}r%Fy4vGH-RtU]qtrd}WoEBv!W"ck(G=nB2B>H}W9K*xi)|F>YD7|PT^j*2qIFA2/8Xp&2uMZ(YTCsN)_^-dX0x_8YUuH60Ls]6*m6Eod8U&:"NL&f,(<%q>E8wC$V`]m%1+K]TT+*
^>Ldk5PUSqbC1vv#jd2P%k)6AgX#BjG`2>huI}rP,mB#y+WE@o"yQ#
_npBL)RU,$48-Tp!z]qVZd%7}@3eVH+KB=UwZJhf`8o]cA|Nln2O09o_Y3VnQj=s_6{`x6F@#Am>~da,*F3[v>v4wf#buy}O<WIP;gDd;i{t~h@QhS}Z?ZG6<M}54u/Ag1i%<h|g)
L/h[8$["%"W@I"WbZ0?MM(x(RR3j3$tH=WAo{,2ssDYkw=2q?CU/LOV>A7%g9qv2`7#(_hI3pw}NpT1_EOEu"j>N,h%f<1Fj)5;A-GN]U+CO?,AR@%5=X/^t`Y>p45c4o.(5z)sGq=UgG0$wjOIXfxnKokcVr!{3lsxRcVd&{ak`B!laH&(^;NYQ"fTe#4@gY#WJ"g:HboxTNV[ot.Zd~DZ&BduUb$82Sv;CUSb3VQWr;=@D%4yO*xZ+^@D%>O`XdlJe_WK)AJ|&w^B9ue-`&1LoV`D!P!@cLwD1lN2j@x[]EqUfCBN
U>f?>SZA=W7hBQaO^F496h59P-KCk@A0]C6$d8C.G@g&:>8jpTv[*V`"rVxeGo+y1Dj+f]V-f"ypi&^g!BzDM*XPh!C,dp0l!eCACdo.(,BAO0?SYuKPjcVMF0@/~f=QcM1hJL"tp8S"dt}W8a`pie}pZb*Mik-*sq6;4OT!N[ohpEM1i#k6a&j9Ihwn8p}].ca<qg^,^2l&,qo57t@KR]{8p$|&ecP^Bi5h".E(XdaOHbp%q=9Hj@xazOPC2`y(%^!qDU[F+c8cakba9qB&QJ)"T&[g:xQtOlJXbZM(nGe
<wmBdQIK0]Ad*iXqsh=hoeL6!xAl;Ql,x-[H`jnsbBbZwikc/?hWmw;`Kp0-F6.7_S-xoGf&(5UEiS5x-6QsYI2EXg=nj.4^RmNM:w!jZ$VsLw@S}O%UY7|AWr,4+tD+`TFuB*:=bQy)<k=5]Uv(y]h5l:v^7TYW6>EjDNG<]t{DO<+$"<$u>B6gION+vf>3>4N>GR.ctcepE]OkK.nOvJ2LRPs#g`:lgTcQ[;.?/-TBowR72&}Hlagee=teGLV1W-`?Gy5iH2Hm6R1M{oryc@>H-FC^cf&oq)}$11-6UjRl5+JAe;a?Nk$<2*d@59k*7II$cR2VT`ESoJt3}b4dEU+lhnoduqmGOfjM7x,))^G,V3STPL_bjODm[tnH5vwlG?g&8b9BH[HjJ&K(x[]pZhA$m"^wN7n+aFUvQbLHDtw$lssb76.q;hGoNgJgiGb@ICSKOfIy>nCT8>1r5Z:K]LH4N]u)2=pH2b[`*K.nY8Xe_YD^S?n
AS+?bbDS8ZJ_i!5<&"UCrt~Ed*eS2S|;f@v!(YO[O5+ZkP@.o$v&I4b_/:r?m-L3Z5DqoEO9M4C<iGaz$Cy"FJ(+f0
M
2"w}<;K1Ff/f-S618eUR8cjCj.8DM9Mwk0l/.`$u>KFV@j%>YBriO}^^6,jN?<&r)H$]h.M.(}0VG6%*vgdHb;
qnDA*C#)jGb$$?bc,kmFRe@ikXa
<%+OG$Y2]&3eG-/04J1,9%38y#Fw,B/TL=Q_g_tGoUvwT)pD)7nMGwwE&(vr)Ze!L,#HE_Xlp=zyX^iW.A+Ydgo6Y=.=y/7n2XQs[yevLPvF{b;^mgA6m-Ktr`~r7iBBX%U-Ai0%$Z9:Mlet%-QcXRQ0!
=5?"Dx!qDeAJw[S)+dA_gBM0hWgB[9pw`L6b<@%.Y*15qeEU~2oj@41O[ZVCsIC%!SYGASzoz10SH/L2%*S
%AS!#y@<{St7s@_^bpC_?%-,KbD2@^sioZ>D1vM)#ACKMxT28ie_/*XQqtnQZfXW$_J<_#<"t8zx0s]_BO~
(*2<-O+D=[er1tVvaj@X2cc-9Nup6:>syOY+`6w1DYfSm7|iAw$P/_]tFoN4)?Odd7HnduYR8g&9>1.mJMmV)sgcrs[@vZkGRbEAL28QJ&@=WW.uUo?]x@agy7e&s*Fvkg%I@5@5g^v_CErfT.VKx@iSU`=3;&GRi
NZAaFxSiPV`WbaEifj#K~lzd4b4DZbvH
l4cDy:&=Tai{"^O(@7tbD.Wr`!g%[3iuXhQTjlQ#Aw_X7fKMjq`mj^SSk;MLpuV]u}S^vs<;Siuq
YZ~.M`"yw,K+tNY5+o+DXJ31vg1Z|SQ"6gUV+"AK<ags"!IV[*:&+89oK)boYweuFj5&L&Qr2e%yb7/Np,&$2CRoiD*Ly[Ve4iOh:rn*x@K$QPvuK&=Tz4y&x%}Ixb2/*jBTk,y!(E7@DsUi`vbW2/xvp((lPO&-,+Q6W2{<I(2`%-ojh#!/,;1!
ABf.?gEpV<)L.-(0bCg*up$g-BbU$zlVUGyv8vp.-Gp7(;qB`b>n@|%km_8pu5WeZdR~e#
8lE2Dlxs}?k*f"@=G$&Q_M/0l+UVd"A]QI78YopRRH_/f!k<4e!3VO=3y3xgVBzk#m1X+Lk/De4N,-@V>i<(`Dkl@1b?
5gF%_H<0PH-$pEar8K`U@m:c;`@C6v]-3jsFy<A`(Z/>DP59o/wsQ[h(9~v^=rkl"a&l(q?k)%*7(QWYtwSlRy>iVp(.I-a6[peOX5wWLn$mfa/#-?,m
8$dHT=GPdal9H3&HLEG]=x#hsMgLB5DEQ0K+uY.u+lxEgHui,hKHH;Bu[rYFGM>WayNG0*q5wmo3qBRbfB~NHCT$t%Z[L=iy[/7DeJr.]A|
!CZn4pr3[Wc)$ZkwOcUWQV|5H/L$xomPf2fBA.L5Pe*z#I)DZ0q&4RdCpk>7x5qxK8E:G)#k
cyagQcC5$L)Q58?0uFTK@raeyd+8g,uU.+t~gnPwm2T|J-!YSy373?C2fo8U,o_gD+Pse+.DkI(
yG;dMXSMEh-=RbSiQ*:GPDs[CZs.(Ze^GaC(LMGB&(V&9EI,!NASY%w2&Fs"yxTGNaWl[lJyy,&&xY3w`M5q65<}-a`BAiO_)[=~j~VX8wAKN,KL`z_5=,x!3?tq
}eF^eSB/]tzj!S0s1D~-DGc4io|n~qAl4z$,~u+7~_0>-Hr0V6bvRJ)%^8l[]b<])%"K2L8T/yiDq=GP_;HEc""@G[{er4{N.N|m6Jpkuxh#`TPP{ZsrOcS<*
d$pl_u:It`p,*O2Shx]`,v9c`$X
)tc5sa-K;fH-bh-V3O_ll_c.Upa^`vx&j3k:H2QMpT-)eRq2eXi6o,rS,tcqPMvfb7
)VHsa:!@_B,0uzFaN4,K,$")Q2uQteZ/(E>}SOc
`yxz1PVX!2(%Bzu
=QxGiHyhi.wSjxLWw@f57.u*gZ8L0{>y%vS4#LmlugxnX5_w3p7crbN(mW5#rjeg"^rt7oQzG5X7Q*$gS$-h!Dp?="j?fmR/chaBJ_5!HSQ(2AG~sla9!Se^ct<:Q/,;A^FMASmm@8F#9xB]EZrb<Pg$.E`2C:xaxdRasr%>,`yx2q(xJMR-O]*&LjG0g)Dg:!L~MRc&IV;2RCV/_=P[7l2>j;8]ug+lj:cK({xt"@Ag4|.Z8;*iO>R4;3,gC64r<K(Yu)3wnbqGFoEr!-fd?^INxgCTyB=3]O
,)4_Ve>f}xyNZ;K_(2Zen9Oqb5/=hL_Z=tTM:9HiPkunMQWF)E:N)8p02jYtwojz!7=LVnn;h!nSt=WI<&M7NZRb;!Es8F+!rPLT^)2IBl8S|B`5fM1+[t)!?;!^%yCYMOLqB4OyD;n-&CH;@BOV<!?EyKj#"RtBuEm9;[oObIwrfTO0?1,;/M2qd"p!YW;V
c5Kj<8!.pvwp8L`,_FTz3KVY_m8+%&l7&*ZGt6.>SSK>s]Fs6ud8U]XPfOq`Y41tU:${#;db5koh89?}F>mbY?
HRCa~:|p4tJAtwi:lpQi06$#-LGI*,<MddYJXq;r$=6(2Dz-v#]dD#KEuCg<E7Vu$OUD!d75AsyV@
@g1c@#1@9.t$;4
:SaElSCg#`(8^D!PU-yjrg<4G92)wJxQt%2X<$:AvpfAWd"|oZsG$%l}psa,
[JGe01mO1-vHA>@xRD(oT0i-1!)@cd1/Pin;X/rv"r8#.9.wb_)_j)zD)J?!FC`E0.6w;aY_(lUG18V2i*Vh8xE=~Z&4I6l&f_HVDYpHYKo.e]bjF,hpS)69q7qR`:{&d/N!~uGOt7zK@jh3<Ti1Jy|,J10o,^B;0;}!vCrA4a(Od/TGg2@hZxi[Esrc@RHK<&|#{3#q/i/m|6mid"O*4B?r?lsO*S6;U
H[j6T!LcWT&Sg4vK6//sIHL+w-G53_+_yPUuOgMAZ04KsT&`f>
d*bT5[lALCDz&%5be)[#[<-rR"!=S!.A(DRjH~Tu?s:c0Bm>-pjeD/vemHV&5`<YV[1_F/9KveYM6L3y9y%<?r/7#l:VkEJG*}>bH&-#7u;P6b)gDnDzLFC4BwVk2fY*Hr
z-gr<b$m3
#<HQb!=.^@aY|/1s2&:B*H6Pr0EO9Pnc,E2`,$?b{*d9O0?XEh(L*t+PU-hV.bf
!cQp_Q|DQ(-AQr:"P1#dp(|IMyG4F,M_%+p"xM#fD`;/R3w:FO"%0J%WX:okzT>Q4tQq>*"0#rfATGHGi]yG`L~b4O..0h~L,<0UT?3hh;Ty
ZXtIyE^roMz#Dcp{gc;Q(`2.%i*/hI.rwxTzw6YRo&[d=pZ7ss!!Q[ClT6J_MsVRy|dwCc";
w9ss3L26:hM=V`Z^adV1o4ph<C3/8P@0kkFtVF4L6Haou[IGR(@:KwMpZHK]&T{@Zix`nEX]o[(<q
v<>DS:G9
-8Shc4g-nWJ+Nf!4OJ),ad73,X?pZSPYdvkkI1QlbRMwiOmM">ab*xoEl|Od_Er8Swh!"O^>ESR00P8Gkby)GJBliWJW]4Jp
-hpGuQAa!w@3qacIULF#D0TZ?!}Z?P8,#/
_qrF;zm%WhWXRV25g=S2?}s:>WLOr[:V#&hB.v
Wc@VvPGBo?^&4mkD.5Ws6<l^iG*jxgDtycnHAh?/&pnLMTSTc+TE1jDD4Uq/ceVlh)|BgIXAKy_UDA4
y
9HQ5Sc^+qv6q-ts<4y*It=Z%qZ|Yn
u#ruPOo%Q50^)"#
J&+
;.9Lt[7q-Bex7fQO4R=gHMX/+t`!X,KE/@M&"va`@`h#C@N*SM7A^RD$VfP3?p~]OJg$!?g<Nr<_"/@(}*y!AG*1Bl~G%<eIE^_Sooo0y78D)eX>K5`f0x+
aZIL<s)^F@dW?no)v*2AunU[3hPK,1YfXaxhsDs6/r*7X$;B-</rJM/G/M{QYJm]bqA*Tpgn{+w<8dx0rf~K#cqQ5Qos>(1O=Du2=N&2E/JQ]g0!BSo
4Bq<JM$]=9C9@3w=QMr0@gYH9ga/OiK-Iyb4*OWU2cRm&PLBgu|m7>DL6<LVe)Zd1..-@GDv=PX"C?0P6h0;z]KFUm/.^&=O
01=D8On6oIR:n7b*RlcAF!J-1kh@N-f$%eOUH#pw-3[bJC<PgRMZ#b-Eosrx;6Zo,
PQBFE_.B6B7ttKFV=j4|%8dC#wEgM"cef_)&@]&aFDCjCv;5.,Ir/lsg71:DY4kF3IZuV<9|Lyar6Y;j:,l^+12Z:h5BA-5U?Kx+@f:mz%Ed,;I3Dohf](An&7";7XatvVh"GpxDAqHts{vLyy0?dgkxn8YI"_"Up}WJX;tIsk
fFiKp#d,}erHT#Xv`v+GfkN5ZB2NrE)7=!^@/>1i%8t^mmyURUYUoF(P6RYd^0q_Zbb9BGH6yF}<U)eJdlxuT&?goIeysPpAp;N.p(]8c%aKJH}@Uty7aZ_HcUrr.;8_ch0Gb#3j<0cPV154j
bj~,!X3fr)t:*87VT.H5[&Z-_W9[_v-%!UE-3:UVoDb&O4)/:WnN/-DnxoSj9(,UHolFkdo06-1j^y$8f
tI:F>2F;L`:Kk
xMZY|Aq6`QFdi.o*bdEI3<0I&9Nd=xqdNFc:s.kU|6z]/=(EC2:ft,30o,z2&:Ly4/:3j+FW00~BniiXxQGz#/#2$:Q+%P<#dgY?Rp7MIt9kF]XL+NtuH8=$8Ydi8Fb8>Gu?cD:8`_T3.;AS,ii?OI^1.[Od.cR6:qs>7bnpR3~2$D[%<[pL|bO1bv=#>hL!n.*?`ZsdsEP2)gqA62Muw@aBwRwZBr=M}PO[6=vx<w"2$;bV)`9/L6]SR7-T#$M7ZZwDUp/k!f1/3n:&|CNRlsG<4umVX
lrb<@mAP16)VVUqLz+r)aQH
vf@m
@9A8<.:-_b&Y>h;qXH9:_Ar@i{1wS1$
[uA(pVVB#Qk212hawNcq_(;Aa&kAfmLr/W-xVyh2YB@3kUPQD@&t/7L>MKN=#^9;K@-mplhFo5y7Uh/c&!][p2YF0CYQwW5&Bi$b;GeiO1YdG4A
R@8Y5{KOKy-1i%F2LXfis$:[.9rJTzkK)~t~I7QnDL&=HarMMC]SSa1rZw^KW-XrAFo@+Wf54Y9ve)1X]2fYcV=a%nR$ZN]<t0DnoQCxW|X]l&,4Mvo^+1^xcW=rGRdt[01R.M[lytUWnw2rR@+/F/8"`VeLHp[N8KyU+)Vx5:N$xn",a8HaB2touIxBOT=-v-&m_ZksC_Qa^FtMPmYi@&%GeZB,J?J[47&&A*x$RY1J4Z/y9^&QFbZCg+c4NrNusU"[cWjywk
x8lQSI/@s+W!?Hw^id}oS#0&18<V`FDp&(ex]eI0qKHYJG?Pf),QekI1Y"%m*N)e%"4*hx$7GCC/9C/V]?pVSaaqaVY(]TDI.vn`OulqC%m8:]bOtg;O#)d/eh@j$;6)yVDrTG]0+w&ShD_q/4}sGhX.vuEeBO7*ptNl`a5Dn`$C~C#5_)UDWBLI1I7t]kCah+?Y_T=<X_=5IIH&u1B6F5mBP8shtN{,v+]c:m6gLe5W5E-sH%&<3v^$4fKP@*18^O?xZ^#xlgDF0xZ0p@2^z?`hGAd2NNek.B;uwgR^KeoR%+o9
1:2?E@:Uu!Kx7Kr6bv/t;x08;p,C@hBa`)ddaJt%Dq%w^5PNXh*g,f$m`ouEC]+Yv)D&6)vXV:Azrk[YbR?TQvNQ-o<mYUYItVP_%;SC!E!~P"]/)YLr@C4EHIe]@MtYwXce-#J8.8]9+1LS/lp(hgV4mdwzi"%dT_J2L+RHrbWK[p6U0c-7RLPc/r;#<dS_#1Wjd,kkY11CJ6oc&0i,il1c>c,o3qe[!k$Hc-Ps,)!+DP/;eUk*`eA)Yof>lvK>U*<Dhh_T"&44lwQtrr[@C2@mu[Ay"FND,4
zA/ZV6I<TMY2=2NI*&&XY*xjLRu0N%dq_kepmh>VtX].vf2.N=)+U$G2Baj9Wa|xTlZsF"2>Wl@xJb/O]e^-</W:r-;l5.)c#?[x=fc*ZOafB,92=Q_O5.
ZTx3qW$hn9(_xv<7o#T(r9gaY]6$9NuU3E%_sjWBh-S/@%`MAdi!E#8vg;VJ,YO|8|3yO_<,D<&~Onwrb@&VX-`A=*ctBWS<z%D!Zw.%"h(N@p2FQTL|j_5rCv6gi@/l-pa3RqJ(*A2oAz(mlKM7Rs8mJ@%.<xIe#S,6n(WYt4dfh=7Dd|d@R#Q6q=-4-H2gUA]Y/Tus(,qS)oP2+4
-RSePZ<;S`mKK)sinP4[-23bOKci*4Y/J;@j3ky<2XEqTVWg>o=NK*KVHiaW5Z_O!y.:zbPFZsv"<["s*2;8.f.dZvIqR/i&x4RZ;t^c;z!ZO(,+{l(BVr}@BNchE,SE[(~+o@]kGn9>BClbxq!fhvaHs92Kz!fd5Xpd)qE;CDeP@Se9Er$O%K4k0&S8fif(WQ02/:S;?h~qU>|x[.[3t2do*I(F`?28h:YjeRvU%PjYfdA<N3C:BmHFQWKpP]t7G]VV{>d/JtsZH*lVK*J&}SME13!Q;]JYc6?>fVgRp[/wRC*7Ryu#[h2m~)lwgO#L.FkNvIs)M.h/5:]g6!{ZVl}v
N&$`7D11
Iuwp&1K$x#;/MYB_Mq#f_,KyAf`bzFPh]=(VPL[Nb^e"l=FG[;@6[j7X5:%0_3b54d0<KyK]#aDd0^cRA%cB&W*2HsjOE3)C_k3E>F?XzWkowX1Gqwj&%WCk40cD:tK!,BeoLU[b!aCmOZp;+IB"LGE=v@j1xOU&^f,m&-UvT4zG^oJudSErb<,SoHLht.AN/#TE-;FwP@PW!ee3g9x=dF=C
<DVF*0!%*3.2%!/#:yETCi
<g`h.y]WBGY<mJv%(5<qM%!c)`-.r+9*8sAry/0(tqUKJBHdI`"mwhIn>42/yq;X}HzbdwwK2]Z/;sIfBG{%>4wkFWeRWdxUcp`-P%LID;|]cMFqk66AsBOrKHvFrk7VZ0N&^wMEO4+Cys;I1
q[.[NQf08GO1`p=(Y70(};EA?UG!H#R`l3Teo1K<fA_uu>G02Oz$L75U_Ttg[);n+"0-1jrE6"qCvKm<U8W(R"yk/<UIwhX+}D,+ln/Sy:Zd0s!;#/+iK5a:,ky&oWL3}q"NpWjC5WnNc#_19GOkN[?
@*d0-ku052K/99./!30H#Y!v$QDI/Y80@sYj]:m]d*[d~^48YII2:/z*&#K6fRsJ;)[%pygtz:V!u$K@Gi!mX`(fjsQ<Sl?swT-E5Ta:jrkP/l,H&lC21;.^rN](<+vX2>wL-pg1PPGT/!
ki$zu4tOXBN7u/%=/0>4aUvfwwLgQQRXRu@o;,qK`l&
UEtjL4JO&7WO1P?Z9
,OIm(<N8ng_}ZP9yuJZ0RCmijLQC,Ewf8K+r%&6;#*x|94;@3AD3-)@qh8wgrm"YF6(U/F+<sa-<Ceux4,W;wqYm"Z6LowU3:Y4X)7nJ5a[<FjCiWj*Y1[&6j)5L$*lN#:&IIQ.k=V0Ef05KybwlQ0n<9bTaA0*:.u`&40;[0gt^1rE:KL2&4qhDp^<-Ce04Qqd}v$2zy,
p"bTESK31/GFRlK)H/,cUgQP%vnfZW,<F+Pj4"h+aVi6BWCI+E.u4pLkHc,CIVHAWH}Ts)Fyt:6!PTSZVMSS#A1Yy6*?`EHN-4!u#U.p6ks--cm9+K$CKjd<(w{Vd;!o/+)<FgU]Bion<.?;qq&.&9/o{tATAT|0C$ie_uY<AQ@GcvV5@buCjEsVdCbO2]VQ(RnV^o6;pE_Qv-6:$EkLa(B$>Qs/d*`+o_m6gbUZTOlb#;Zr2SG-QVV!Hu~M20c$xLYRfZkFd;~QTU$eB!W%j>xak9wCf1VA"+),]o=q$hl(t
)%FMl7S[^cbgRI{l-[ZW;r.W5WE[5Di@V"us[[URVZKmA/l^=1xxzC]y~VhIT;LpdrDcNMr;2&{qACH<?TI5K6`+NVogZg+%@y)E`S{Dx)</KP
pWd/NvrF2m#Aqg6n_mYR!}5*]
QKd8<;D=;6Z^4X>[uehjh:;uoCBd&:^tgoCu%&y?q$`6TV8"[W@
$r#*]m[_1[4ol%bkI{g"wi>[]bnXt@X&vMJx4IRjT*=8NCoBPK?p
hn(WFC1b$uUkNY@0Z,qe=>=X3^|Ve"Eak0b1|Cy%,&)F#i#1W
C+bK]nKP|xg[>BqH(5G!*F-5]6R4;1E
y$V<<rHX,,iR{@D2StH5^QYC9<6V0jN9THz:T,+19/ZLM>
x*:&aMU1q?lS=Mx82L;YlQI]=c<pMifW6cGG!}E_],h&;gk9id>9L2I8dKfPi:E:9=3%1Q(6CY;zuEC!/j>L
ivkb{s/^wi^m):?:mA"G?&|4bJ,P{]xN.1**l+|.&8ZPeE^t)(G"OX#@#$0>lx?OkiLwQKkGw8Mpln|8Bm{scsqIhk3#"k:y9K#iRM$UnG]SG`G7zhKlk,2+"!*/J*!KOOx5l(x9Wl%i=6|6vN91x(t8Zvi_i.@OeG
`mK^tebE
p[ALD,;*(yVIEKO80%4S|=4lePHEp,#?c2KS;^!bV^o9-LaW?g01X):Db
}9EJK4@.Tpho|;Cu&8{a@4lTxlnKC*3_+^W"iUt9&+eue!Tgaq0]0
};AP2FtiH>YUVd>/3$uZKu)^o&:H7nqgmn/N)*X5a=TDLBi1YQ=/zg;[@;TqXO.F|q<RjVa-J8ZD610,P*j+}e#:
8)[Oh`IEl1;SFEUpL:%Y`%;7B:)`a.yv^wZ0miwH7(*y4Lp/]ePffr`?Ns$cqxFiY]V#?RWF*~xL.4/x0o*eH608GwV%-QLiUc2{.6jZ`c.i7[?M:C.rZbEBnkY8rU-iI:#y?")X!LCGtgjS
,1G[?KEq?(oNQ5fP6%n
l5]`.LFR"+9n">R/[Z],Z6lD@?I9E0ZaT?v$rd9>xNW!OORoK,P$F8xC$,N1adV2Wu.-.3O+A"~N.)+sAh>M
v`t|KkIC7{TO6OUQe.>X-~gM!DBpCqlEiC
/AMrBg
m<,VeyfdoVGVQy4{Ow5L$#I!68yCo9dqA0$t"luT=}Aa:q5wxuPW8UJ)"ui(2gU<gU%*jtNmC1mZF[Wq>5&UJ72w+?CcI+EL<"r_
soasdoO/"fUVxl*JB5N$)XG-j#6:Y2bh|T}Jn.qMG]/iSti]wB~nZemIyf.OV9P<`1lJZWPuh%)*dY@5m#4&R8
9b$M/UtBt^@4,_irD4gd"r_`33gm$8`%px>oIJe,wy+CBTnMU-B5-7oAi^12fS;?=s^-*`C/k[C!SxKZuf#Qr(=jA"rMR#YcZ6DS,xP$ZdK<GEUv2ZNN1"t=(!s6qQs+3^-SwGlF.()Zm=_k=+Xlwl_qbW)}Q!q]X|fiEKj2Fl9dIZW}0b6]sw1q*p
5u<jZUq%T^`cIF]2}
B^h!cBF7/j6NapRtBbm!n,,FsvMsfYvV^0H.`<0(*KN]3LUFU6zUI0#<Gbja`t#Z>2**-xA0
?2><LGN%RyS*-+f2o7/US1Ssbp]k`mdE4ccne>EVkA7Im,d0b5IV*fU6.?wqa&"qX^yP.Vjgqw8U#S@9=hd#;.ON/n)2pWNm[TkfGPj<Dl)n_[o$Sm=ZD*U6rbQiI)%fWe
z6=n8[#JC]GBXF&#-Kx,04>:AUa7]Sk#}WbV|ir$@d>070.lzjy?FeD^([ogHwK/pQ;pi*CO)gtlT?(*ANViCh:wYd`4fFsO)KV5gTL(Z*X+";xw-5%>[[(Bad@VU_7.+_=qMR[Z4KD.3pAJBudeI/a6EV4Ij)o6|T0<%dpn
Y&N5ge,p@&iVc#L
/!h.SS[P-qZEVyruw_=Z>rZUqhbyc_"`E/Z+U`[-e"([Xt;z.aDW
++t;ORS]&qK7%::Kh$Jb%.dKy+7S-`FX@bTm&_0`k/b8hc[N`U~FyhX4rbjrs/Gb9!{llj1d~8c
YXvdEySmh$[pEf_<~5P.f9Q)0!l#zBs+*Js80"!lnJ@^5q,#z;FPv"sI{4"xsdc+0x"jRk^TDcUTEgI_4t6aCh=%wDBgp1L[Ng3jM2CB$lI*Q>kZ/:_Qq&=2/r:=EE_<3h6uX+JMdD4QI:@ML!ConXxY{4[oHSd/NI)u8rwUe$z[O#.H9xG*N?l=@#>xq;sLuf9__H>tfmbN@TQceD6G9PumJOu=k]&/%p}[~1}mhK6;nz$I}iZ!]S21&t+"d^8WRO-t8RTe{_ZRG67%kNSR>&+X5_>j)!1!3KD_?Ci`^rGo6?06.9@O<>)^0N<jXZakSjsy;
W$]c%,>S~q;i"Y3b~#3
H:f.cTc<Y<i81JLdH=qvaX[b83,sy68UyCmBFawqA%pgeDwwAF.
BWuG+6^
2;)93B(sRD-.o_N
;)TB^77tm<w4D9lS^qc.7*h-VT<Kp*6&ou#,8^?T&^[6oAP+_hV@lm`y*,<W&w5_]8)X@b/Dw#wdbNHo?!6TK%g?8W_o9_F=r5,^t_fooh`%*>nL+UWW]/8#r5fb5CVahW]tpg;i[>"9(SGR4lEO{Qs>s`NfSgT5"&FK_#+[)/bs|^~U~4Eh?i#;rJ?ar6,Kz/3w6$p9U=Oe]SmnR%~aF+^Xsuu<u.$=t(6[=r[?@aDn0mv;?a#<jC7xM=
!B/AyScSXaLH>|1LKvWH8`h7x"7,8<q&Tgg)f2q[85z(im$bM/$gHv?clclcOWFqgl?OZ*Mg"X2KF$cmqb(l?zJUK*[tC$$qER46v,jS[*B#h[!r)Tn1jph%oAlovRS;g5DQEphSc~Qu:gVA)w+xwv3wjY*@Q+F&3PiGp7$dHl;^5GS?O4
ieSLtU__:ZYU?m-vL1UxGJ],t"I*:*+C8Wz@3r"Rd.`*3U{"%lDg5L6(s6.p#mT<fClna^A
7Jwf(PRUt;CR9[eXk1}G8r7&D2UwiT#X>MROk//hY7vIlTO8cVj)$l.#U4&Pd>bBudAM`2]x~:C;aX(gpoYj"YF3u=G>n8er>I>*[+BR6`qNnwDS,uR^nq)-/wt)xZ#`#IlnZ^,(yW|K1.X-uxbQ|4/1h>Ded
<E,`#giseo+@ddK08]^cq73PR;Z^Kai6PMt1&<Y`3"oP~Ww"]Qv7oE.A3o4Z3o91Wdov=wFpLW3Z`u>8hk@Xb?r,*,4=zy9y+kI`6d+PLtov*cWl~"P
%K%Cf"pM{Z-$3(}o1D~)?mRD`ZyKE8jSKFlfQA&79Q~iIq:kSNMj!)hc#Yq8Mw`.ea3)GG*ROH!$8&xF,Z]hZ1gv_]^e9Bwoy7uc4O2*zqG)7!Qq.EkE`uq)6*cmhT6N29@K4e[%f&mmr/u4%p#XS..Yr-N:5&pfj/%-g$U3p34pguZQZSEa5BhHM57C&K7;begsSr*RWLm%YeG)Z4h"HN8II-2h+@|:0Hdse$}H6fK6s8:USoW*|bw"J79Hlsv-9mf[3<FBDJ&V]^YYsZ]>yvw?Vo.g53-3zvy?
:>B6>m1E^&^8X3#*JH#fD<=10@F1mUUI8~Q%[YWD%)y[q4U45hB`Y7knOwJ[e1)`
!E4vSWL$@<2Pf#zV!*I4X(6f;9&<@Nk>J3Lxz&4=?@%Cs^<Q`Jmdo3+1a%
$38=*T)rhirY(RCxvFj</FhO
}s*Qc^_1ij?/kGq;Cs:I#PZD0uXKr$3`%U6#;y{qs5O%nUKK`U+bo.A1"7~kJVir>+Tp{]QX|>6neAR]>c8PI7TAE#?f<Sl2C<
woYR"4`$[P;Yi!b3#W81+&-3248FT9-C`U)!%`KSLzZxa_QR400Y?"O..T0|Y++[[A;/>}ZBC.^oS$2,WR
YHtKw;!QJ5;Dkg/<r%8hDgSM.qG(m6tMoBK>X5<7{(qF~Dt<W0-3C,{;Ynq%c3
B0J0ZDp9v]ykh=<
`"O~:ow+iWG-y);S:Y*dORWxBc=Ts-^{:5,ZLH&G8{5g=d4Jc3ZFq.vB^Zen@B8a5ycrZ
ex_Ph=pe_aX*r{u|AC^ng|
Z!z.-Eh>}kjId;R+-YodT
]F%EM/1mHV[xzvIi{fu@,PtJ
oIRcK@JIt(DOsuRrV!rTYu1+9N16A.S)#`5s`MM9bhGvH42_
~Zo;a+<#^%>7qun8X*t/{</[9VAd#kdlT)6hr8yno(,mjjjg`_Jx3a/^<ADRyJeD;olFW$#gR?Qyhad_=9*PN1z`G-g#AOEe">=96PDOw?[dosy(#N0su+,DO</1p%8YNVw>q4dEZib)WVjVYYqF;p.5s(#ux=kCKhMQL^:pBW;&|p`YcBNa4q*jE-FRz;q/]2fA?P=/PEZ7(.W2]P
-Sb4:![)(u@E3p!0f.<sAVr~r4g1E8MY/3
9Lz>/r;;l"L/2JX^yd5:exsVjh=C=sl0oLzUg:HO)7KQIprcPbn@37X?ob.&[2|fC=BOSWd
:r=Z6==9
SiFKYU0<*,g:JDVJwmj4fiVUQ%t}E*MmyjdIv40):a6qIu5Cm=p"j9C{@Wl[kF60@JuSq2!sg:(-punp<JnzpQCCp-jNF&!/8R0q#])T!WN`55#`T*r{LZ^M<,u2Q}3{u
i@aTn;L`aa<4E;EFBB

4"-tH+xa*GR+5V4=#A1HYO2EsFf9pcHK.*`K9I:R[sVB0&&c
Z1.&|h
yi>&1IySk#mt4|Tk)QKo[bmj#tQ}+4p?0U>&*~Q2#dWz<EAS&-:t;{<.*x[l/Cw~<JoZ!AlFNuPXAOun^7&~*EGl8N)ZMmO
P~ouq$uKj5Q/gv9d>MGYGoT/gT+]>d4|E<@#t(sz7t!Wqb%a%0+Y>~U"%AQT.@dOMbXO)obB2A0r[-]97c]n8%HTHX0QBXojRb*~khP59j$:d{@9Bqt;gpwJ=nce?,RK]z,GqMsOrto8.}.{m_Z>et%~%r1>"wQzQ7j{x"IhnBqmie^]qicQ]Er}a^r]e&5^9,kFu{GdtLtUT[eoOCW/U?-
#5FZ;]HZI"aK3}NE2*/}k#gnWgMJ0N=KJ=t(G2R<o
Ga6d>bu9>Wm"E3,E(cbd^%IzoRf`s@&*scD>+"N<
ZWtrT-esvE^]%"5eb[YMic&B#<lKVw`mgKl.[<eTc#<A(>gZk_*3vx,kd<gDzIgmk[@w"G",8F&Z4y-D-WSG,.779;]A5adR3*Rg_S:hdA@v!T$UsG"[HDnA0oH:
FAZsrT2
cqlC0c1mUl7
+}<&4wNIcM9[<D05Y|UN0GqV<KvzY^;,MmIp?;2ef{[wZutI[MmVgg[-6!&yfsdN^~7RD6XZQ.0P9T;=bGLLRSWWYCz(1_%>."7Wj(6uPcR-aRdSPoaZ2L`GkN]Jj@y%v?1|Dj0g5m1In.2>qHPGjq>A8HMlKNX"tz6d*7Fe3HDK2MHnK]k2&!!74j.ra7$OiI6c]~`~nxWZ8OE_*rJsOob@s":o5k/h#S5>9&&c^q=bfCwQq}x)
efth8Boq[h.FxeIbz/rqq(l_!>,8
_7L[YTmq1DP,TAs,U{dTj)2S<0b/]pI$reR.!6.Ke1y4]s;l2Z+:g{3J&3ue9#[fPV!<
Hn]Cd(ghGA
_nBe]FRVv$sfmUdJcOhfa_$f+[c![^U8tO#YY27ey]v0m
b*K<&5F!0nyr4]x&7Z`BPhf{E"4"T|m+Q<80hW0l<_w!9xYwbNa@m)j^8;81IlPD;HPq>a*CV{D$%ex~[@I&<D61=j/I[]f;bYasbt(hi8dY4>eX#4[0y
<
RICT%"rso0F:k]R$/YKHOmqY+6(xj{b?O%UAK0<GSlaN,pP}P?,^hNY~rz;}`(Adcz;xJK8g=W%0rd-.(-Tqp`F!s=ZO^#*ZW>t#,b
H>nB{a{@5R4_fG)pv7;Wy80pfFI=")3^hlaVJ/,!EuW*!:%%v;]^@;]>d@=/Aij<3Qxg`Gp^ZKkL3h&BMVxnK0[C8w`Y>U%YRP[YzvaTaJ"9P*T35shSqT25LU|hUhCCgM*IP%o%@PC:yWI-db]NDt:tc
H6URaM0TMD~BnHu3N;]&#j,J^Q8/bb6+2%!=:bj49cYBH=<G.8(q`e>%}O.?~G4@K=0wVC*I%,a4b5U;FpV8]gMS9-Q-p?wQt0~^Vdy)GT)gqwlYt!HKT.Q7r>K*ILXrnaHmX
!-F6U
n!NA[^C-KS5D#we7&5",).&AXF51!HbK/u4]Mk4V[?FEw@xi,@GoB:,EH+X<88x5$vJ*!1mha#!qT3WLLE/V0KPb~6T]H(3_ClEi$EH?lcRQz:fVBwkubYD-TD#D~@z]{=~OKfSlimmJ/7=8`%~6NNf%cPj-C]^TZY2A{gQb3Lp5LLIk%Reo0EyKqAkodQi@J9g9Oo4]+@^m+]TB4x0S7[B:]A<N~j`7B2$AkTP/5@5-$@ApQZPh%<)F*
tFC_nOo1mon,$b=wbhPUK4A&7(-#*R=[<UlQ.^HU^JnN*ctJrQ7^T;asJYoZm=*&z!0Uy-#$LMcJ^muU0F"xspVE#pMsEq4h.][YLE}rHAHqSbnwR@]o9WKty+J/PfYB+?~ml(wuiU8!M<o
^Vfxgjj${(Tvi.n`b@Zbh=Na3NvE+@#%>0e6/eXi:fJ3L&3qp>F&4DZ"{0xGS?giV3cYyKd+_X~c%sfApj+PYIR]7YANhgG"%%GlRsJ=f@Hb4EQyp!s&6Q4@fHfmv>KHjZdQ|@i:FrPVN?4d/=!DgCTZ3/f3h-z!l(+jeo?dMZ/*|Iz:R[=B*bk@Op^_+1^:rx}Q"?+fu+3C}x:o20eofi>o2bP3Py32`57R8uti&b{lzdiy=TUY#H%XodK+NC<>c.w$PsYl1Q>HFv6Tc$DEOgrG<i8i:*m/M/fH%0EGo1U.`6|)I%=76A&6hijZXmU[V*d_VpK.gu^u@,kx/)lNe1TycJcEeXkAU.aT#c,X+WCL;tC*~?cb++?>5jzZkiEAL]N[@xbfk1,TKHHw5[/3fn`Xl#ojE*Tpc&Tu59r6~p1/7//t=F]^oEvgHp9VR-|t.dt*.@%PRoTD>MM%^,^;:({>
?

ERawcC"GVB%e#vfnf@.d2lMpWAm3:/U!$Wrr*$7l(9|E{u|jKNsddd|N]B{q|lCeKj(R;+hxiN&');}elseif($_GET["file"]=="worker.js"){header("Content-Type: text/javascript; charset=utf-8");echo
decompress_string('*M-:_crV?&ivhwW00>hyk#FBR?T(|Sq>"B#,I>Nj^Q9KK8sEgw4g2EC
*I+;DKzn}t3(WO
3,-/_QlV:bF7*|qzgm+LZ[r0Rw-*G|/k8aHau2AyC`:qx{ccH86s045bH1P2/0n"6}y5QFR(29Zrjf6=JKoR[ZX<!#*8i<5q.ivymb:Z(rIZ2YQ]+o]
c1e3bLAMBM5A[j
R*)suNEkJ2_b9Q,N3<P4hvh@#g`Ubd4t>Zd23+L[Bt0v)Q2^fwaQdWGaoL=2fFau-k[pO*)3>(^
L3C_q.O7n@ic/h_PH^?3P(D2iqS^rMAuO_swO`)*TiGN,)~(n+#u:.`d2HKi,UCsH@.]A%*j08LgKJ|@kX+bbB8Zu(St;xKfJ=}=9(nou8]":5u&EO~jfR@9f.[9)!m!m>c&!6F6vOL1`]MawSXj)67Xp@ygy7)9*q,X#[h/L6mfb@W@"#ngdi7B#e$3RlPyr[q*H-nfIGG."G="QLE1bbI!fYOm7erh[>m4s7/_nwA');}elseif($_GET["file"]=="logo.svg"){header("Content-Type: image/svg+xml");echo
decompress_string('+s_V,6KY!i0q4Hy33F
w(7q6"=W$}v~
~?$RQC~?m;/*ps>Iv,j>Qa-"^N4;--|R{q(TBi4H%y6oh0+HJ[(976K[a>X*:e?/fG|
r`Vo:=h+p=>q]XmJ/$)[,eqtEm=d]G
JD7Vrf]6y36;y^2QxZi}]*y^5&U@o!Eaxu!>xz)~Wd_hUK06aOH^)[cpi{&>eZ2+j1*D87"p-6ND_Yv2(3A/b{b_3iTu>nV6DVJ.(z%kd(
@C[.,/CCc;`,M!%v1RY0P=g+vIwig2%=",PqCr1Wy,>$y3
@>/XdA01-W=!9:-,3#NJg.*E2ZOuYI3+;qr;hgVRCHQu$8RCCV>9F,:`ec0C,$o=p7_3^01K9-Q;d-$(@zNoNb.gMh*au@jd={],C[=yl9J&sV&8:Af0j>/PdN!bl03<XlUQ2V9Ki*R@``7_+N
3[.2EKy![)ZimBD)40cf//)m^e$1:3-.XUFf~2~Ry73HdOUXG(x^Z68hlH,Y}syJ8l,*V*3*dipUYp#chq~j,7,)$Dw7^Xnd!oSGyxF8{[70.tey7tD@6v{AUskhbs0&o=C2G
|m[`Z:G)%%YYs;?*H%bJWl^1<cj5u&]y|@wk;G)^5ZaW37Pw,aIW9X4
Ah@62ejtRf)GfxCebyiTt$!s#eHtX');}exit;}if(preg_match('~^/[-\w.]~',$_SERVER["HTTP_X_FORWARDED_PREFIX"]))$_SERVER["REQUEST_URI"]=$_SERVER["HTTP_X_FORWARDED_PREFIX"].$_SERVER["REQUEST_URI"];define('Adminer\HTTPS',($_SERVER["HTTPS"]&&strcasecmp($_SERVER["HTTPS"],"off"))||ini_bool("session.cookie_secure"));ini_set("session.use_trans_sid",'0');ini_set("arg_separator.output","&");define('Adminer\SESSION_NAME',session_name());if(isset($_GET["upload"])){$Xi=null;if(!defined("SID")&&$_COOKIE[SESSION_NAME]!=""){session_start();$Xi=$_SESSION[ini_get("session.upload_progress.prefix").$_GET["upload"]];}header("Content-Type: application/json; charset=utf-8");echo
json_encode(isset($Xi["bytes_processed"])?[$Xi["bytes_processed"],$Xi["content_length"]]:[]);exit;}if(session_status()==PHP_SESSION_NONE){session_cache_limiter("");session_name("adminer_sid");if(PHP_VERSION_ID>=70300)session_set_cookie_params(['lifetime'=>0,'path'=>cookie_path(),'domain'=>'','secure'=>HTTPS,'httponly'=>true,'samesite'=>'lax']);else
session_set_cookie_params(0,cookie_path()."; SameSite=lax","",HTTPS,true);session_start();}if(function_exists('set_time_limit'))set_time_limit(0);ini_set("precision",PHP_VERSION_ID>=70100?-1:16);function
lang($s,$oh=null){$ya=func_get_args();$ya[0]=$s;return
call_user_func_array('Adminer\lang_format',$ya);}function
lang_format($Rl,$oh=null){if(is_array($Rl)){$F=($oh==1?0:1);$Rl=$Rl[$F];}$Rl=str_replace("'",'’',$Rl);$ya=func_get_args();array_shift($ya);$Sd=str_replace("%d","%s",$Rl);if($Sd!=$Rl)$ya[0]=format_number($oh);return
vsprintf($Sd,$ya);}define('Adminer\LANG','en');abstract
class
SqlDb{static$instance;static$untrusted=false;var$extension;var$flavor='';var$server_info;var$affected_rows=0;var$info='';var$errno=0;var$error='';protected$multi;abstract
function
attach(array$N,$_m,#[\SensitiveParameter]
$E);abstract
function
quote($R);abstract
function
select_db($Zb);abstract
function
query($G,$dm=false);function
multi_query($G){return$this->multi=$this->query($G);}function
store_result(){return$this->multi;}function
next_result(){return
false;}function
inTransaction(){return
false;}function
begin(){return!!$this->query("BEGIN");}function
commit(){return!!$this->query("COMMIT");}function
rollback(){return!!$this->query("ROLLBACK");}}if(extension_loaded('pdo')){abstract
class
PdoDb
extends
SqlDb{protected$pdo;function
dsn($Jc,$_m,$E,array$B=[],$nb='PDO'){if(strpos($Jc,"\0")!==false)return'Invalid credentials.';$B[\PDO::ATTR_ERRMODE]=\PDO::ERRMODE_SILENT;$B[\PDO::ATTR_STATEMENT_CLASS]=['Adminer\PdoResult'];try{$this->pdo=new$nb($Jc,$_m,$E,$B);}catch(\Exception$kd){return$kd->getMessage();}$this->server_info=@$this->pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);return'';}function
quote($R){return$this->pdo->quote($R);}function
query($G,$dm=false){$H=adminer()->executeQuery($G,function()use($G){return$this->pdo->query($G);});$this->error="";if(!$H)return$this->store_error(false);$this->store_result($H);return$H;}private
function
store_error($I){if(!$I){list(,$this->errno,$this->error)=$this->pdo->errorInfo();if(!$this->error)$this->error='Unknown error.';}return$I;}function
store_result($H=null){if(!$H){$H=$this->multi;if(!$H)return
false;}if($H->columnCount()){$H->num_rows=$H->rowCount();return$H;}$this->affected_rows=$H->rowCount();return
true;}function
next_result(){$H=$this->multi;if(!is_object($H))return
false;$H->_offset=0;$I=@$H->nextRowset();list(,$cd,$i)=$H->errorInfo();if(!$I&&$i!=""){$this->errno=$cd;$this->error=$i;$this->multi=false;return
true;}return$I;}function
inTransaction(){return$this->pdo->inTransaction();}function
begin(){return$this->store_error(adminer()->executeQuery("BEGIN",function(){return$this->pdo->beginTransaction();}));}function
commit(){return!$this->pdo->inTransaction()||$this->store_error(adminer()->executeQuery("COMMIT",function(){return$this->pdo->commit();}));}function
rollback(){return!$this->pdo->inTransaction()||$this->store_error(adminer()->executeQuery("ROLLBACK",function(){return$this->pdo->rollBack();}));}}class
PdoResult
extends
\PDOStatement{var$_offset=0,$num_rows;function
fetch_assoc(){return$this->fetch_array(\PDO::FETCH_ASSOC);}function
fetch_row(){return$this->fetch_array(\PDO::FETCH_NUM);}private
function
fetch_array($Lg){$I=$this->fetch($Lg);return($I?array_map([$this,'normalize'],$I):$I);}private
function
normalize($X){if(is_bool($X))return(JUSH=='pgsql'?($X?"t":"f"):+$X);if(PHP_VERSION_ID<70100&&is_float($X)&&is_finite($X)){for($Li=15;$Li<17;$Li++){$I=sprintf("%.$Li"."G",$X);if((float)$I===$X)return$I;}return
sprintf("%.17G",$X);}return(is_resource($X)?stream_get_contents($X):$X);}function
fetch_field(){return(object)$this->getColumnMeta($this->_offset++);}}}function
add_driver($r,$A){SqlDriver::$drivers[$r]=$A;}function
get_driver($r){return
SqlDriver::$drivers[$r];}abstract
class
SqlDriver{static$instance;static$drivers=[];static$extensions=[];static$jush;static$passwords=true;static$serverSchemes=[];static$serverPorts=[];static$serverSocket=false;static$serverPath=false;static$serverFile=false;protected$conn;protected$types=[];var$delimiter=";";var$insertFunctions=[];var$editFunctions=[];var$unsigned=[];var$fulltextOperator="AGAINST";var$functions=[];var$grouping=[];var$onActions="RESTRICT|NO ACTION|CASCADE|SET NULL|SET DEFAULT";var$partitionBy=[];var$inout="IN|OUT|INOUT";var$enumLength="'(?:''|[^'\\\\]|\\\\.)*'";var$generated=[];var$primary="";var$query="";static
function
jushModule(){return"";}static
function
jushAutocomplete(array$U,$Qk){$ql=[];foreach($U
as$S=>$Q){if(!$Q["dependent"])$ql[$S]=[];}foreach(driver()->allFields()as$S=>$k){foreach($k
as$j)$ql[$S][]=$j["field"];}return"jush.autocompleteSql('".idf_escape("")."', ".json_encode($ql).", ".json_encode($Qk).")";}static
function
connect($N,$_m,#[\SensitiveParameter]
$E){if(static::$serverFile)$qi=server_parts(["path"=>$N]);else{$qi=parse_server($N);if(!$qi||($qi["scheme"]&&!in_array($qi["scheme"],static::$serverSchemes))||($qi["socket"]&&!static::$serverSocket)||($qi["path"]&&!static::$serverPath)||(substr($qi["host"],0,1)=="/"&&!static::$serverSocket))return'Invalid server.';if($qi["port"]!=""&&($qi["port"]>65535||($qi["port"]<1024&&!in_array($qi["port"],static::$serverPorts))))return'Connecting to privileged ports is not allowed.';}$e=new
Db;return($e->attach($qi,$_m,$E)?:$e);}static
function
disconnect(){}function
__construct(Db$e){$this->conn=$e;}function
types(){return
call_user_func_array('array_merge',array_values($this->types));}function
structuredTypes(){return
array_map('array_keys',$this->types);}function
enumLength(array$j){}function
unconvertFunction(array$j){}function
select($S,array$M,array$Z,array$p,array$C=[],$x=1,$D=0,$Ri=false){$qf=(count($p)<count($M));$G=adminer()->selectQueryBuild($M,$Z,$p,$C,$x,$D);if(!$G)$G="SELECT".limit(($_GET["page"]!="last"&&$x&&$p&&$qf&&JUSH=="sql"?"SQL_CALC_FOUND_ROWS ":"").implode(", ",$M)."\nFROM ".table($S),($Z?"\nWHERE ".implode(" AND ",$Z):"").($p&&$qf?"\nGROUP BY ".implode(", ",$p):"").($C?"\nORDER BY ".implode(", ",$C):""),$x,($D?$x*$D:0),"\n");$this->query=$G;$P=microtime(true);$I=$this->conn->query($G,(!$x&&!$Ri?1:0));if($Ri)echo
adminer()->selectQuery($G,$P,!$I);return$I;}function
delete($S,$bj,$x=0){$G="FROM ".table($S);return
queries("DELETE".($x?limit1($S,$G,$bj):" $G$bj"));}function
update($S,array$O,$bj,$x=0,$hk="\n"){$Fm=[];foreach($O
as$v=>$X)$Fm[]="$v = $X";$G=table($S)." SET$hk".implode(",$hk",$Fm);return
queries("UPDATE".($x?limit1($S,$G,$bj,$hk):" $G$bj"));}function
insert($S,array$O){return
queries("INSERT INTO ".table($S).($O?" (".implode(", ",array_keys($O)).")\nVALUES (".implode(", ",$O).")":" DEFAULT VALUES").$this->insertReturning($S));}function
insertReturning($S){return"";}function
insertUpdate($S,array$K,array$Qi){foreach($K
as$O){$Z=[];foreach($O
as$v=>$X){if(isset($Qi[idf_unescape($v)]))$Z[]="$v = $X";}if(!($Z&&$this->update($S,$O," WHERE ".implode(" AND ",$Z))&&$this->conn->affected_rows)&&!$this->insert($S,$O))return
false;}return
true;}function
begin(){remember_query("BEGIN");return$this->conn->begin();}function
commit(){remember_query("COMMIT");return$this->conn->commit();}function
rollback(){remember_query("ROLLBACK");return$this->conn->rollback();}function
slowQuery($G,$El){}function
operators($fl){return[];}function
convertSearch($s,array$X,array$j){return$s;}function
value($X,array$j){return(method_exists($this->conn,'value')?$this->conn->value($X,$j):$X);}function
quoteBinary($Pj){return
q($Pj);}function
md5($c,array$j){}function
typeName(\stdClass$j){return(isset($j->native_type)?$j->native_type:"");}function
warnings(){}function
errorLine($G){return
0;}function
tableHelp($A,$uf=false){}function
inheritsFrom($S){return[];}function
inheritedTables($S){return[];}function
partitionsInfo($S){return[];}function
hasCStyleEscapes(){return
false;}function
hasEstimatedRows(){return
false;}function
isSystem($g,$L=""){return
information_schema($g,$L);}function
lineComment(){return"--";}function
blockComment(){return'/\*';}function
quoteStart(){return"['\"]|".$this->blockComment()."|".$this->lineComment();}function
quoteEnd($P){return($P=='/*'?'\*/':(preg_match("(^".$this->lineComment().")",$P)?"\n":preg_quote($P).($this->hasCStyleEscapes()?'|(\\\\.)':'')));}function
engines(){return[];}function
supportsIndex(array$T){return!is_view($T);}function
supportsAlterIndex(array$T){return
true;}function
supportsAlterTable(array$fl){return
true;}function
indexAlgorithms(array$fl){return[];}function
indexOpclasses(){return[];}function
shadowTables($S){return[];}function
routineTriggers($A){return[];}function
fulltextSql($A,array$t,$G,$Sa){return"MATCH (".implode(", ",array_map('Adminer\idf_escape',$t["columns"])).") AGAINST (".q($G).($Sa?" IN BOOLEAN MODE":"").")";}function
checkConstraints($S){return
get_key_vals("SELECT c.CONSTRAINT_NAME, CHECK_CLAUSE
FROM INFORMATION_SCHEMA.CHECK_CONSTRAINTS c
JOIN INFORMATION_SCHEMA.TABLE_CONSTRAINTS t
	ON c.CONSTRAINT_SCHEMA = t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME = t.CONSTRAINT_NAME".($this->conn->flavor=='maria'?" AND c.TABLE_NAME = ".q($S):"")."
WHERE c.CONSTRAINT_SCHEMA = ".q($_GET["ns"]!=""?$_GET["ns"]:DB)."
AND t.TABLE_NAME = ".q($S).(JUSH=="pgsql"?"
AND CHECK_CLAUSE NOT LIKE '% IS NOT NULL'":""),$this->conn);}function
allFields(){$I=[];if(JUSH!='sql'&&JUSH!='mssql'){foreach(tables_list()as$S=>$V)$I[$S]=array_values(fields($S));}elseif(DB!=""){foreach(get_rows("SELECT c.TABLE_NAME AS tab, c.COLUMN_NAME AS field, c.IS_NULLABLE AS nullable,
	c.DATA_TYPE AS type, c.CHARACTER_MAXIMUM_LENGTH AS length,
	".(JUSH=='sql'?"c.COLUMN_KEY = 'PRI'":"k.COLUMN_NAME")." AS ".idf_escape("primary")."
FROM INFORMATION_SCHEMA.COLUMNS c".(JUSH=='sql'?"":"
LEFT JOIN INFORMATION_SCHEMA.TABLE_CONSTRAINTS t ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME AND t.CONSTRAINT_TYPE = 'PRIMARY KEY'
LEFT JOIN INFORMATION_SCHEMA.KEY_COLUMN_USAGE k
	ON t.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND t.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND c.TABLE_SCHEMA = k.TABLE_SCHEMA AND c.TABLE_NAME = k.TABLE_NAME AND c.COLUMN_NAME = k.COLUMN_NAME")."
WHERE c.TABLE_SCHEMA = ".q($_GET["ns"]!=""?$_GET["ns"]:DB)."
ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION",$this->conn)as$J){$J["null"]=($J["nullable"]=="YES");$I[$J["tab"]][]=$J;}}return$I;}}class
Adminer{static$instance;var$error='';function
name(){return"<a href='https://www.adminer.org/'".target_blank()." id='h1'><img src='".h(preg_replace("~\\?.*~","",ME)."?file=logo.svg&version=6.3.4+1752a6c")."' width='24' height='24' alt='' id='logo'>Adminer</a>";}function
credentials(){return[SERVER,$_GET["username"],get_password()];}function
connectSsl(){}function
permanentLogin($Mb=false){return
password_file($Mb);}function
bruteForceKey(){return$_SERVER["REMOTE_ADDR"];}function
verifyLoginToken(){return
true;}function
serverName($N){return
h($N);}function
database(){return
DB;}function
databases($Nd=true){return
get_databases($Nd);}function
pluginsLinks(){}function
operators($fl=null){return
driver()->operators($fl);}function
schemas(){$I=schemas();if($_GET["ns"]!=""&&!in_array($_GET["ns"],$I))array_unshift($I,$_GET["ns"]);return$I;}function
queryTimeout(){return
2;}function
afterConnect(){}function
headers(){}function
csp(array$Qb){return$Qb;}function
verifyVersion(){return
true;}function
donation(){return"<a href='https://www.adminer.org/donation/'".target_blank()." id='donation' title='".'Donate'."'>❤️</a>";}function
serviceWorker(){service_worker();}function
manifest(){$Ge=$_SERVER["HTTP_HOST"]?:$_SERVER["SERVER_NAME"];$fk=preg_replace('~\?.*~','',ME)?:'.';return['name'=>"Adminer".($Ge!=""?" - $Ge":""),'short_name'=>'Adminer','description'=>'Database management in a single PHP file','start_url'=>$fk,'scope'=>$fk,'display'=>'minimal-ui','icons'=>[['src'=>preg_replace("~\\?.*~","",ME)."?file=logo.svg&version=6.3.4+1752a6c",'sizes'=>'any','type'=>'image/svg+xml']],];}function
head($Vb=null){return
true;}function
bodyClass(){echo" adminer";}function
css(){$I=[];foreach(["","-dark"]as$Lg){$l="adminer$Lg.css";if(file_exists($l)){$Ed=file_get_contents($l);$I["$l?v=".crc32($Ed)]=($Lg?"dark":(preg_match('~prefers-color-scheme:\s*dark~',$Ed)?'':'light'));}}return$I;}function
loginForm(){echo"<table class='layout'>\n",adminer()->loginFormField('driver','<tr><th id="label-driver">'.'System'.'<td>',input_hidden("auth[driver]","server")."MySQL / MariaDB"),adminer()->loginFormField('server','<tr><th id="label-server">'.'Server'.'<td>',"<input name='auth[server]' aria-labelledby='label-server' value='".h(SERVER)."' title='".'hostname[:port] or :socket'."' placeholder='localhost' autocapitalize='off'>"),adminer()->loginFormField('username','<tr><th id="label-username">'.'Username'.'<td>','<input name="auth[username]" id="username" aria-labelledby="label-username" autofocus value="'.h($_GET["username"]).'" autocomplete="username" autocapitalize="off">'),adminer()->loginFormField('password','<tr><th id="label-password">'.'Password'.'<td>','<input type="password" name="auth[password]" aria-labelledby="label-password" autocomplete="current-password">'),adminer()->loginFormField('db','<tr><th id="label-db">'.'Database'.'<td>','<input name="auth[db]" aria-labelledby="label-db" value="'.h($_GET["db"]).'" autocapitalize="off">'),"</table>\n","<p><input type='submit' value='".'Login'."'>\n",checkbox("auth[permanent]",1,$_COOKIE["adminer_permanent"],'Permanent login')."\n";}function
loginFormField($A,$ye,$Y){return$ye.$Y."\n";}function
login($dg,#[\SensitiveParameter]
$E){if($E=="")return'Adminer does not support accessing a database without a password.'.require_password_link(null);if(!Driver::$passwords)return'The database does not support passwords.'.require_password_link($E);if(!password_required())return'The server accepts any password, so filling it in protects nothing.'.require_password_link($E);return
true;}function
tableName(array$fl){return
h($fl["Name"]);}function
fieldName(array$j,$C=0){$V=$j["full_type"].($j["null"]?" NULL":"");$wb=$j["comment"];return'<span title="'.h($V.($wb!=""?($V?": ":"").$wb:'')).'">'.h($j["field"]).'</span>';}function
commentValue($V,$wb){if($wb==""||$V=='SCHEMA'||$V=='TABLE'||$V=='COLUMN')return
h($wb);$Ki=function($Pj,$Za='td'){return
preg_replace('~^~m','<tr>',preg_replace('~\|~',"<$Za>",preg_replace('~\|$~m',"",rtrim($Pj))));};$S='(\+--[-+]+\+\n)';$J='(\| .* \|\n)';return"<pre>\n".preg_replace_callback("~^$S?$J$S?($J*)$S?~m",function($_)use($Ki){return"<table>\n".($_[1]?"<thead>".$Ki($_[2],'th')."<tbody>\n":$Ki($_[2])).$Ki($_[4])."\n</table>";},preg_replace('~(\n(    -|mysql)&gt; )(.+)~',"\\1<code class='jush-sql'>\\3</code>",preg_replace('~(.+)\n---+\n~',"<b>\\1</b>\n",h($wb))))."</pre>\n";}function
commentInput($V,$b,$wb){$Y=h($wb);return(preg_match('~\n~',$Y)?"<textarea$b rows='2' cols='".($V=='TABLE'?20:30)."' style='vertical-align: bottom;'>\n$Y</textarea>":"<input$b value='$Y'>");}function
selectLinks(array$fl,$O=""){$A=$fl["Name"];echo'<p class="links">';$Zf=[];if($A!="")$Zf["select"]='Select data';if(support("table")||support("indexes"))$Zf["table"]='Show structure';if(support("table")){if(is_view($fl)){if(support("view"))$Zf["view"]='Alter view';}elseif(function_exists('Adminer\alter_table')&&$A!="")$Zf["create"]='Alter table';}if($O!==null)$Zf["edit"]='New item';foreach($Zf
as$v=>$X)echo" <a href='".h(ME)."$v=".url_escape($A).($v=="edit"?$O:"")."'".bold(isset($_GET[$v])).">$X</a>";echo"\n";}function
foreignKeys($S){return
foreign_keys($S);}function
backwardKeys($S,$el){return[];}function
backwardKeysPrint(array$Ja,array$J){}function
selectQuery($G,$P,$xd=false){$I="\n";if(!$xd&&($Nm=driver()->warnings())){$r="warnings";$I=", <a href='#$r' class='toggle'>".'Warnings'."</a>"."$I<div id='$r' class='hidden'>\n$Nm</div>\n";}return"<p><code class='sql jush-".JUSH."'>".h(str_replace("\n"," ",$G))."</code> <span class='time'>(".format_time($P).")</span>".(support("sql")?" <a href='".h(ME)."sql=".url_escape($G)."' class='hover'>".'Edit'."</a>":"").$I;}function
sqlCommandQuery($G){return
shorten_utf8(trim($G),1000);}function
sqlPrintAfter(){}function
sqlUrlLength(){return
2000;}function
explain(Db$e,$G,array$Rh){$H=explain($e,$G);if(!$H)return"";ob_start();print_select_result($H,$e,$Rh);return
ob_get_clean();}function
rowDescription($S){return"";}function
rowDescriptions(array$K,array$Qd){return$K;}function
selectLink($X,array$j){}function
selectVal($X,$y,array$j,$Xh){$I=($X===null?"<i>NULL</i>":(preg_match("~char|binary|boolean~",$j["type"])&&!preg_match("~var~",$j["type"])?"<code>$X</code>":(preg_match('~^jsonb?$~',$j["full_type"])?"<code class='jush-json'>$X</code>":$X)));if(is_blob($j)&&!is_utf8($X))$I="<i>".lang_format(['%d byte','%d bytes'],strlen($Xh))."</i>";return($y?"<a href='".h($y)."'".(is_url($y)?target_blank():"").">$I</a>":$I);}function
editVal($X,array$j){return$X;}function
config(){return[];}function
tableStructurePrint(array$k,$fl=null){echo"<div class='scrollable'>\n","<table class='nowrap odds'>\n","<thead><tr><th>".'Column'."<th>".'Type'.(support("comment")?"<th>".'Comment':"")."<tbody>\n";$zm=(support("type")?types():[]);foreach($k
as$j){echo"<tr><th>".h($j["field"]).doc_link([JUSH=>$j["doc"]]);$V=h($j["full_type"]);$rb=h($j["collation"]);echo"<td><span title='$rb'>".(in_array($V,$zm)?"<a href='".h(ME.'type='.url_escape($V))."'>$V</a>":$V.($rb&&isset($fl["Collation"])&&$rb!=$fl["Collation"]?" $rb":""))."</span>",($j["null"]?" <i>NULL</i>":""),($j["auto_increment"]?" <i>".'Auto Increment'."</i>":""),(isset($j["default"])?" <span title='".'Default value'."'>[<b>".($j["generated"]||$j["default_sql"]?"<code class='sql jush-".JUSH."'>".shorten_utf8(preg_replace('~\s+~',' ',ltrim($j["default"])),80,"</code>"):h($j["default"]))."</b>]</span>":""),(support("comment")?"<td>".adminer()->commentValue('COLUMN',$j["comment"]):""),"\n";}echo"</table>\n","</div>\n";}function
tableIndexesPrint(array$u,array$fl){$ii=false;foreach($u
as$A=>$t)$ii|=!!$t["partial"];echo"<table>\n";$fc=first(driver()->indexAlgorithms($fl));foreach($u
as$A=>$t){ksort($t["columns"]);$Ri=[];foreach($t["columns"]as$v=>$X)$Ri[]="<i>".h($X)."</i>".($t["lengths"][$v]?"(".h($t["lengths"][$v]).")":"").($t["descs"][$v]?" DESC":"");echo"<tr title='".h($A)."'>","<th>".h($t["type"]).($fc&&$t['algorithm']!=$fc?" (".h($t['algorithm']).")":""),"<td>".implode(", ",$Ri).($t["invalid"]?" <span class='error'>INVALID</span>":"");if($ii)echo"<td>".($t['partial']?"<code class='sql jush-".JUSH."'>WHERE ".h($t['partial']):"");echo"\n";}echo"</table>\n";}function
namePattern($V){if($V=="FOREIGN"||$V=="CHECK")return"";if($V=="TRIGGER")return"{table}_{timing}{event}";return(JUSH=="sql"?"":"{table}_")."{columns}";}function
selectColumnInput($b,array$d,$Y="",$_i=""){return
select_input($b,$d,$Y,$_i);}function
selectColumnsPrint(array$M,array$d){print_fieldset("select",'Select',$M);$q=0;$M[""]=[];foreach($M
as$v=>$X){$X=idx($_GET["columns"],$v,[]);$c=adminer()->selectColumnInput(" name='columns[$q][col]' aria-labelledby='legend-select' data-default=''".on('change',($v!==""?'selectFieldChange':'selectAddRow')),$d,$X["col"]);echo"<div>".(driver()->functions||driver()->grouping?html_select("columns[$q][fun]",[-1=>""]+array_filter(['Functions'=>driver()->functions,'Aggregation'=>driver()->grouping]),$X["fun"]," data-default=''".on('change',($v!==""?'helpClose':'selectFunAddRow')).on_help_value(' (.*)|$','($1)'),'legend-select')."($c)":$c)."</div>\n";$q++;}echo"</div></fieldset>\n";}function
selectSearchPrint(array$Z,array$d,array$u,$fl=null){print_fieldset("search",'Search',$Z);foreach($u
as$q=>$t){if($t["type"]=="FULLTEXT")echo"<div>(<i>".implode("</i>, <i>",array_map('Adminer\h',$t["columns"]))."</i>) ".h(driver()->fulltextOperator)," <input type='search' name='fulltext[".h($q)."]' aria-labelledby='legend-search'"." value='".h(idx($_GET["fulltext"],$q))."' data-default=''".on('input','selectFieldChange').">",(JUSH=='sql'?checkbox("boolean[$q]",1,isset($_GET["boolean"][$q]),"BOOL"):''),"</div>\n";}$Hh=adminer()->operators($fl);foreach(array_merge((array)$_GET["where"],[[]])as$q=>$X){$q=number($q);if(!$X||(("$X[col]$X[val]"!=""||preg_match('~NULL$~',$X["op"]))&&in_array($X["op"],$Hh)))echo"<div>".adminer()->selectColumnInput(" name='where[$q][col]' aria-labelledby='legend-search' data-default=''".on('change',($X?'selectFieldChange':'selectAddRow')),$d,$X["col"],"(".'anywhere'.")"),html_select("where[$q][op]",$Hh,$X["op"]," data-default='".h(first($Hh))."'".on('change','selectFirstChange'),'legend-search'),"<input type='search' name='where[$q][val]' aria-labelledby='legend-search' value='".h($X["val"])."' data-default=''".on('input','selectFirstChange').on('keydown','selectSearchKeydown').on('search','selectSearchSearch').">","</div>\n";}echo"</div></fieldset>\n";}function
selectOrderPrint(array$C,array$d,array$u){print_fieldset("sort",'Sort',$C);$q=0;foreach((array)$_GET["order"]as$v=>$X){if($X!=""){echo"<div>".adminer()->selectColumnInput(" name='order[$q]' aria-labelledby='legend-sort' data-default=''".on('change','selectFieldChange'),$d,$X),checkbox("desc[$q]",1,isset($_GET["desc"][$v]),'descending')."</div>\n";$q++;}}echo"<div>".adminer()->selectColumnInput(" name='order[$q]' aria-labelledby='legend-sort' data-default=''".on('change','selectAddRow'),$d),checkbox("desc[$q]",1,false,'descending')."</div>\n","</div></fieldset>\n";}function
selectLimitPrint($x){echo"<fieldset><legend id='legend-limit'>".'Limit'."</legend><div>","<input type='number' name='limit' class='size' aria-labelledby='legend-limit' value='".h($x?:"")."' data-default='50'".on('input','selectFieldChange').">","</div></fieldset>\n";}function
selectLengthPrint($Bl){echo"<fieldset><legend id='legend-length'>".'Text length'."</legend><div>","<input type='number' name='text_length' class='size' aria-labelledby='legend-length' value='".h($Bl)."' data-default='100'>","</div></fieldset>\n";}function
selectActionPrint(array$u){echo"<fieldset><legend>".'Action'."</legend><div>","<input type='submit' value='".'Select'."'>"," <span id='noindex' title='".'Full table scan'."'></span>","<script".nonce().">\n","const indexColumns = ";$d=[];foreach($u
as$t){$Ub=reset($t["columns"]);if($t["type"]!="FULLTEXT"&&$Ub)$d[$Ub]=1;}$d[""]=1;foreach($d
as$v=>$X)json_row($v);echo";\n","selectFieldChange.call(qs('#form')['select']);\n","</script>\n","</div></fieldset>\n";}function
selectCommandPrint(){return!information_schema(DB);}function
selectImportPrint(){return!information_schema(DB);}function
selectEmailPrint(array$Sc,array$d){}function
selectColumnsProcess(array$d,array$u){$M=[];$p=[];foreach((array)$_GET["columns"]as$v=>$X){if($X["fun"]=="count"||($X["col"]!=""&&(!$X["fun"]||in_array($X["fun"],driver()->functions)||in_array($X["fun"],driver()->grouping)))){$M[$v]=apply_sql_function($X["fun"],($X["col"]!=""?idf_escape($X["col"]):"*"));if(!in_array($X["fun"],driver()->grouping))$p[]=$M[$v];}}return[$M,$p];}function
selectSearchProcess(array$k,array$u,$fl=null){$I=[];foreach($u
as$q=>$t){if($t["type"]=="FULLTEXT"&&idx($_GET["fulltext"],$q)!="")$I[]=driver()->fulltextSql($q,$t,$_GET["fulltext"][$q],isset($_GET["boolean"][$q]));}$Hh=adminer()->operators($fl);foreach((array)$_GET["where"]as$v=>$X){$X+=["col"=>"","op"=>first($Hh),"val"=>""];$_GET["where"][$v]=$X;$pb=$X["col"];if(("$pb$X[val]"!=""||preg_match('~NULL$~',$X["op"]))&&in_array($X["op"],$Hh)){if($X["op"]=="SQL"&&(!$_POST||!verify_token()))SqlDb::$untrusted=true;$_b=[];foreach(($pb!=""?[$pb=>idx($k,$pb,[])]:$k)as$A=>$j){if($pb!=""||is_searchable($j,$X))$_b[]=adminer()->selectSearchCondition(driver()->convertSearch(idf_escape($A),$X,$j),$X["op"],$X["val"]);}$I[]=(count($_b)==1?$_b[0]:($_b?"(".implode(" OR ",$_b).")":"1 = 0"));}}return$I;}function
selectSearchCondition($c,$Dh,$X){if(preg_match('~IN$~',$Dh))return"$c $Dh ".($X!=""?process_in($X):"(NULL)");if($Dh=="BETWEEN")return"$c $Dh ".process_between($X);if($Dh=="SQL")return"$c $X";if(preg_match('~^(I?LIKE) %%$~',$Dh,$_))return"$c $_[1] ".q("%$X%");if($Dh=="FIND_IN_SET")return"$Dh(".q($X).", $c)";return"$c $Dh".(!preg_match('~NULL$~',$Dh)?" ".q($X):"");}function
selectOrderProcess(array$k,array$u){$I=[];foreach((array)$_GET["order"]as$v=>$X){if($X!=""){$o=preg_match('~^((COUNT\(DISTINCT |([A-Z0-9_]+)\()(`(?:[^`\\\\]|``)+`|"(?:[^"\\\\]|"")+")\)|COUNT\(\*\))$~',$X,$_)&&($_[3]==""||in_array(strtolower($_[3]),array_merge(driver()->functions,driver()->grouping)));$I[]=($o?$X:idf_escape($X)).(isset($_GET["desc"][$v])?" DESC".(JUSH=='pgsql'&&(!isset($k[$X])||$k[$X]["null"])?" NULLS LAST":""):"");}}return$I;}function
selectLimitProcess(){return(isset($_GET["limit"])?intval($_GET["limit"]):50);}function
selectLengthProcess(){return(isset($_GET["text_length"])?"$_GET[text_length]":"100");}function
selectEmailProcess(array$Z,array$Qd){return
false;}function
selectQueryBuild(array$M,array$Z,array$p,array$C,$x,$D){return"";}function
executeQuery($G,$Xa){return$Xa();}function
messageQuery($G,$Dl,$xd=false){restart_session();$De=&get_session("queries");if(!idx($De,$_GET["db"]))$De[$_GET["db"]]=[];if(strlen($G)>1e6)$G=preg_replace('~[\x80-\xFF]+$~','',substr($G,0,1e6))."\n…";$De[$_GET["db"]][]=[$G,time(),$Dl];$Hk="sql-".count($De[$_GET["db"]]);$I="<a href='#$Hk' class='toggle'>".'SQL command'."</a> ".copy_icon()."\n";if(!$xd&&($Nm=driver()->warnings())){$r="warnings-".count($De[$_GET["db"]]);$I="<a href='#$r' class='toggle'>".'Warnings'."</a>, $I<div id='$r' class='hidden'>\n$Nm</div>\n";}return" <span class='time'>".@date("H:i:s")."</span>"." $I<div id='$Hk' class='hidden'><pre><code class='jush-".JUSH."'".(utf8_length($G)>1e4?" data-full='".h($G)."'":"").">".shorten_utf8($G,1e4)."</code></pre>".($Dl?" <span class='time'>($Dl)</span>":'').(support("sql")?'<p><a href="'.h(str_replace("db=".url_escape(DB),"db=".url_escape($_GET["db"]),ME).'sql=&history='.(count($De[$_GET["db"]])-1)).'">'.'Edit'.'</a>':'').'</div>';}function
error(){return
error();}function
editRowPrint($S,array$k,$J,$mm,$G='',$Dl=''){echo($G!=""?"<p><code class='sql jush-".JUSH."'>".h(str_replace("\n"," ",$G))."</code> <span class='time'>($Dl)</span>\n":"");}function
editFunctions(array$j){$I=($j["null"]?"NULL/":"");$ue=isset($_GET["select"])||where($_GET);foreach([driver()->insertFunctions,driver()->editFunctions]as$v=>$be){if(!$v||(!isset($_GET["call"])&&$ue)){foreach($be
as$wi=>$X){if(!$wi||preg_match("~$wi~",$j["type"]))$I
.="/$X";}}if($v&&$be&&!preg_match('~set|bool~',$j["type"])&&!is_blob($j))$I
.="/SQL";}if($j["auto_increment"]&&!$ue)$I='Auto Increment';return
explode("/",$I);}function
editInput($S,array$j,$b,$Y){if($j["type"]=="enum")return(isset($_GET["select"])?"<label><input type='radio'$b value='orig' checked><i>".'original'."</i></label> ":"").enum_input("radio",$b,$j,$Y,"NULL");return"";}function
editHint($S,array$j,$Y){return"";}function
processInput(array$j,$Y,$o=""){if($o=="SQL")return$Y;$A=$j["field"];$I=q($Y);if(preg_match('~^(now|getdate|uuid)$~',$o))$I="$o()";elseif(preg_match('~^current_(date|timestamp)$~',$o))$I=$o;elseif(preg_match('~^([+-]|\|\|)$~',$o))$I=idf_escape($A)." $o $I";elseif(preg_match('~^[+-] interval$~',$o))$I=idf_escape($A)." $o ".(preg_match("~^(\\d+|'[0-9.: -]') [A-Z_]+\$~i",$Y)&&JUSH!="pgsql"?$Y:$I);elseif(preg_match('~^(addtime|subtime|concat)$~',$o))$I="$o(".idf_escape($A).", $I)";elseif(preg_match('~^(md5|sha1|password|encrypt)$~',$o))$I="$o($I)";return
unconvert_field($j,$I);}function
dumpOutput(){$I=['text'=>'open','file'=>'save'];if(function_exists('gzencode'))$I['gz']='gzip';return$I;}function
dumpFormat(){return(support("dump")?['sql'=>'SQL']:[])+['csv'=>'CSV,','csv;'=>'CSV;','tsv'=>'TSV'];}function
dumpPrint(){}function
dumpDatabase($g){}function
dumpTable($S,$Vk,$uf=0){if($_POST["format"]!="sql"){echo"\xef\xbb\xbf";if($Vk)dump_csv(array_keys(fields($S)));}else{if($uf==2){$k=[];foreach(fields($S)as$A=>$j)$k[]=idf_escape($A)." ".full_type_sql($j);$Mb="CREATE TABLE ".table($S)." (".implode(", ",$k).")";}else$Mb=create_sql($S,$_POST["auto_increment"],$Vk);set_utf8mb4($Mb);if($Vk&&$Mb){if(($Vk=="DROP+CREATE"&&!function_exists('Adminer\drop_sql'))||$uf==1)echo"DROP ".($uf==2?"VIEW":"TABLE")." IF EXISTS ".table($S).";\n";if($uf==1)$Mb=remove_definer($Mb);echo"$Mb;\n\n";}}}function
dumpData($S,$Vk,$G,array$M=[],array$Z=[],array$p=[],array$C=[]){if($Vk){$ng=(JUSH=="sqlite"?0:1048576);$k=[];$Me=false;if($_POST["format"]=="sql"){if($Vk=="TRUNCATE+INSERT"&&!function_exists('Adminer\truncate_all_sql'))echo
truncate_sql($S).";\n";$k=fields($S);if(JUSH=="mssql"){foreach($k
as$j){if($j["auto_increment"]){echo"SET IDENTITY_INSERT ".table($S)." ON;\n";$Me=true;break;}}}}$H=($G!=""?connection()->query($G,1):driver()->select($S,($M?:["*"]),$Z,$p,$C,0));if($H){$ff="";$Ua="";$Bf=[];$ce=[];$bi="";$Xk="";$Ad=($S!=''?'fetch_assoc':'fetch_row');$Lb=0;while($J=$H->$Ad()){if(!$Bf){$Fm=[];foreach($J
as$X){$j=$H->fetch_field();if(idx($k[$j->name],'generated')||(JUSH=="mssql"&&isset($k[$j->name])&&!isset($k[$j->name]["privileges"]["insert"]))){$ce[$j->name]=true;continue;}$Bf[]=$j->name;if(JUSH=="pgsql"&&isset($k[$j->name])&&is_identity_always($k[$j->name]))$bi=" OVERRIDING SYSTEM VALUE";$v=idf_escape($j->name);$Fm[]="$v = VALUES($v)";}$Xk=($Vk=="INSERT+UPDATE"?"\nON DUPLICATE KEY UPDATE ".implode(", ",$Fm):"").";\n";}foreach($J
as$v=>$X){if(is_array($X))$J[$v]=json_encode($X,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}if($_POST["format"]!="sql"){if($Vk=="table"){dump_csv($Bf);$Vk="INSERT";}dump_csv($J);}else{if(!$ff)$ff="INSERT INTO ".table($S)." (".implode(", ",array_map('Adminer\idf_escape',$Bf)).")$bi VALUES";foreach($J
as$v=>$X){if($ce[$v]){unset($J[$v]);continue;}$j=$k[$v];$J[$v]=($X===null?"NULL":($X===false?0:unconvert_field($j,preg_match(number_type(),$j["type"])&&!preg_match('~\[~',$j["full_type"])&&is_numeric($X)?$X:(!is_blob($j)||is_utf8($X)?q($X):driver()->quoteBinary($X)))));}$Pj=($ng?"\n":" ")."(".implode(",\t",$J).")";if(!$Ua)$Ua=$ff.$Pj;elseif(JUSH=='mssql'?$Lb%1000!=0:strlen($Ua)+4+strlen($Pj)+strlen($Xk)<$ng)$Ua
.=",$Pj";else{echo$Ua.$Xk;$Ua=$ff.$Pj;}}$Lb++;}if($Ua)echo$Ua.$Xk;}elseif($_POST["format"]=="sql")echo"-- ".str_replace("\n"," ",connection()->error)."\n";else
dump_csv([connection()->error]);if($Me)echo"SET IDENTITY_INSERT ".table($S)." OFF;\n";}}function
dumpFilename($Le){return
friendly_url($Le!=""?$Le:(SERVER?:"localhost"));}function
dumpHeaders($Le,$Rg=false){$ai=$_POST["output"];$sd=(preg_match('~sql~',$_POST["format"])?"sql":($Rg?"tar":"csv"));header("Content-Type: ".($ai=="gz"?"application/x-gzip":($sd=="tar"?"application/x-tar":($sd=="sql"||$ai!="file"?"text/plain":"text/csv")."; charset=utf-8")));if($ai=="gz"){ob_start(function($R){return
gzencode($R);},1e6);}return$sd;}function
dumpFooter(){if($_POST["format"]=="sql")echo"-- ".gmdate("Y-m-d H:i:s e")."\n";}function
importServerPath(){return"adminer.sql";}function
importPrint(){}function
importProcess(){return
false;}function
homepage(){echo'<p class="links">'.($_GET["ns"]==""&&support("database")?'<a href="'.h(ME).'database=">'.'Alter database'."</a>\n":""),(support("scheme")?"<a href='".h(ME)."scheme='>".($_GET["ns"]!=""?'Alter schema':'Create schema')."</a>\n":""),($_GET["ns"]!==""?'<a href="'.h(ME).'schema=">'.'Database schema'."</a>\n":""),(support("privileges")?"<a href='".h(ME)."privileges='>".'Privileges'."</a>\n":"");if($_GET["ns"]!=="")echo(support("routine")?"<a href='#routines'>".'Routines'."</a>\n":""),(support("sequence")?"<a href='#sequences'>".'Sequences'."</a>\n":""),(support("type")?"<a href='#user-types'>".'User types'."</a>\n":""),(support("event")?"<a href='#events'>".'Events'."</a>\n":"");return
true;}function
tablesColumns(array$d){return$d;}function
navigation($Kg){echo"<h1>".adminer()->name()." <span class='version'>".VERSION;$hh=$_COOKIE["adminer_version"];$Im=(version_compare(VERSION,$hh)<0?h($hh):"").version_iframe();echo" <a href='https://www.adminer.org/#download'".target_blank()." id='version'".($Im?"":" hidden").">$Im</a>","</span></h1>\n";if($Kg=="auth"){$ai="";foreach((array)$_SESSION["pwds"]as$Hm=>$pk){foreach($pk
as$N=>$Am){$A=h(get_setting("vendor-$Hm-$N")?:get_driver($Hm));foreach($Am
as$_m=>$E){if($A&&$E!==null){$dc=$_SESSION["db"][$Hm][$N][$_m];foreach(($dc?array_keys($dc):[""])as$g)$ai
.="<li><a href='".h(auth_url($Hm,$N,$_m,$g))."'>($A) ".h("$_m@").($N!=""?adminer()->serverName($N):"").h($g!=""?" - $g":"")."</a>\n";}}}}if($ai)echo"<ul id='logins'".on('mouseover','menuOver').on('mouseout','menuOut').">\n$ai</ul>\n";}else{$U=[];if($_POST&&!$Kg&&DB!="")connection()->select_db(DB);if($_GET["ns"]!==""&&!$Kg&&DB!="")$U=table_status('',true);adminer()->syntaxHighlighting($U);adminer()->databasesPrint($Kg);$ga=[];if(DB==""||!$Kg){if(support("sql")){$ga['sql']="<a href='".h(ME)."sql='".bold(isset($_GET["sql"])&&!isset($_GET["import"])).">".'SQL command'."</a>";$ga['import']="<a href='".h(ME)."import='".bold(isset($_GET["import"])).">".'Import'."</a>";}$ga['dump']="<a href='".h(ME)."dump=".url_escape(isset($_GET["table"])?$_GET["table"]:$_GET["select"])."' id='dump'".bold(isset($_GET["dump"])).">".'Export'."</a>";}$Se=$_GET["ns"]!==""&&!$Kg&&DB!="";if($Se&&function_exists('Adminer\alter_table'))$ga['create']='<a href="'.h(ME).'create="'.bold($_GET["create"]==="").">".'Create table'."</a>";$ga=adminer()->menuActions($ga,$Kg);echo($ga?"<p class='links'>\n".implode("\n",$ga)."\n":"");$ak=[];if($Se){if(function_exists('Adminer\alter_table'))$ak[]=['Create table',ME."create="];if(support("view"))$ak[]=['Create view',ME."view="];$ak[]=['Database schema',ME."schema="];$_d=['routine'=>['routines','Routines'],'sequence'=>['sequences','Sequences'],'type'=>['user-types','User types'],'event'=>['events','Events'],];foreach($_d
as$zd=>$Zj){if(support($zd))$ak[]=[$Zj[1],substr(ME,0,-1)."#$Zj[0]"];}}if(DB!=""&&!$Kg&&support("extension"))$ak[]=['Extensions',preg_replace('~&ns=[^&]*~','',ME)."ns=#extensions"];$ok=['privileges'=>'Privileges','processlist'=>'Process list','variables'=>'Variables','status'=>'Status',];foreach($ok
as$v=>$X){if(support($v))$ak[]=[$X,preg_replace('~&(db|ns)=[^&]*~','',ME)."$v="];}echo($ak?script("jumpSections.unshift(...".json_encode($ak,JSON_UNESCAPED_UNICODE).");"):"");if($Se){if($U)adminer()->tablesPrint($U);else
echo"<p class='message'>".'No tables.'."</p>\n";}}}function
syntaxHighlighting(array$U){echo
script_src(preg_replace("~\\?.*~","",ME)."?file=jush.js&version=6.3.4+1752a6c",true);$Ng=preg_replace('~<(?=/script)~i','<\\',Driver::jushModule());echo($Ng?script("addEventListener('DOMContentLoaded', () => {\n$Ng\n});"):"");if(support("sql")){echo"<script".nonce().">\n";if($U){$Zf=[];foreach($U
as$S=>$V)$Zf[]=js_escape_re($S);echo"var jushLinks = { ".JUSH.":";json_row(js_escape(ME).(support("table")?"table":"select").'=$&','/\b(?<!\$)('.implode('|',$Zf).')(?!\$)\b/g',false);$Jk=["sql","check","event","procedure","trigger","view","type","table","processlist"];if(support("routine")&&array_intersect_key($_GET,array_flip($Jk))){foreach(routines()as$J)json_row(js_escape(ME).'function='.url_escape($J["SPECIFIC_NAME"]).'&name=$&','/\b'.js_escape_re($J["ROUTINE_NAME"]).'(?=["`\]]?\()/g',false);}json_row('');echo"};\n";foreach(["bac","bra","sqlite_quo","mssql_bra"]as$X)echo"jushLinks.$X = jushLinks.".JUSH.";\n";if(array_intersect_key($_GET,array_flip(["sql","check","event","procedure","trigger","view"]))){$Qk=(isset($_GET["trigger"])?['INSERT INTO','UPDATE','DELETE FROM']:(isset($_GET["check"])?[]:(isset($_GET["view"])?['SELECT']:null)));$Fa=Driver::jushAutocomplete($U,$Qk);echo($Fa?"addEventListener('DOMContentLoaded', () => { autocompleter = $Fa; });\n":"");}}echo"</script>\n";}echo
script("syntaxHighlighting('".doc_version()."', '".connection()->flavor."');");}function
databasesPrint($Kg){if(support("single_db"))return;$f=adminer()->databases();if(DB&&$f&&!in_array(DB,$f))array_unshift($f,DB);echo"<form>\n<p id='dbs'>\n";hidden_fields_get();$ac=on('mousedown','dbMouseDown').on('change','dbChange');echo"<label title='".'Database'."'>".'DB'.": ".($f?html_select("db",[""=>""]+group_system($f),DB,$ac):"<input name='db' value='".h(DB)."' autocapitalize='off' size='19'>\n")."</label>","<input type='submit' value='".'Use'."'".($f?" class='hidden'":"").">\n";foreach(["import","sql","schema","dump","privileges"]as$X){if(isset($_GET[$X])){echo
input_hidden($X);break;}}echo"</p></form>\n";}function
menuActions(array$ga,$Kg){return$ga;}function
tablesPrint(array$U){echo"<ul id='tables'".on('mouseover','menuOver').on('mouseout','menuOut').">";foreach($U
as$S=>$Q){$S="$S";$A=adminer()->tableName($Q);if($A!=""&&!$Q["dependent"])echo'<li><a href="'.h(ME).'select='.url_escape($S).'"'.bold($_GET["select"]==$S||$_GET["edit"]==$S,"select hover")." title='".'Select data'."'>".'select'."</a> ",(support("table")||support("indexes")?'<a href="'.h(ME).'table='.url_escape($S).'"'.bold(in_array($S,[$_GET["table"],$_GET["create"],$_GET["indexes"],$_GET["foreign"],$_GET["trigger"],$_GET["check"],$_GET["view"]]),(is_view($Q)?"view":"structure"))." title='".'Show structure'."'>$A</a>":"<span>$A</span>")."\n";}echo"</ul>\n";}function
showVariables(){return
show_variables();}function
showStatus(){return
show_status();}function
processList(){return
process_list();}function
killProcess($r){return
kill_process($r);}function
formatSizeValue($X){return
format_number($X);}}class
Plugins{private
static$append=['backwardKeys'=>true,'config'=>true,'dumpFormat'=>true,'dumpOutput'=>true,'editFunctions'=>true,'editRowPrint'=>true,];var$plugins;var$disabled=[];var$drivers=[];var$driverFiles=[];var$error='';private$hooks=[];function
__construct($Di){$Fc=SqlDriver::$drivers;$_e=" href='https://www.adminer.org/plugins/#use'".target_blank();if($Di===null){$Di=[];$Na="adminer-plugins";if(is_dir($Na)){foreach(glob("$Na/*.php")as$l){$Fd=SqlDriver::$drivers;$this->includeOnce($l);foreach(array_diff_key(SqlDriver::$drivers,$Fd)as$r=>$A)$this->driverFiles[$r]=$l;}}if(file_exists("$Na.php")){$Ue=$this->includeOnce("$Na.php");if(is_array($Ue)){foreach($Ue
as$v=>$Ai)$Di[is_object($Ai)?get_class($Ai):$v]=$Ai;}else$this->error
.=sprintf('%s must <a%s>return an array</a>.',"<b>$Na.php</b>",$_e)."<br>";}foreach(get_declared_classes()as$nb){if(!$Di[$nb]&&(preg_match('~^Adminer\w~i',$nb)||is_subclass_of($nb,'Adminer\Plugin'))){$qj=new
\ReflectionClass($nb);$Db=$qj->getConstructor();if($Db&&$Db->getNumberOfRequiredParameters())$this->error
.=sprintf('<a%s>Configure</a> %s in %s.',$_e,"<b>$nb</b>","<b>$Na.php</b>")."<br>";else$Di[$nb]=new$nb;}}}$kf=array_filter($Di,function($Ai){return!is_object($Ai);});if($kf){$this->error
.=sprintf('Every plugin must <a%s>be an object</a>.',$_e)."<br>";$Di=array_diff_key($Di,$kf);}$bl=get_setting("plugins","adminer_config");foreach($Di
as$v=>$Ai){if($Ai
instanceof
Plugin&&$Ai::$optional){$Ok=idx($bl,get_class($Ai));if($Ok!==null?!$Ok:!$Ai->enabled){$this->disabled[]=$Ai;unset($Di[$v]);}}}$this->drivers=array_diff_key(SqlDriver::$drivers,$Fc);$this->plugins=$Di;$ja=new
Adminer;$Di[]=$ja;$qj=new
\ReflectionObject($ja);foreach($qj->getMethods()as$Hg){foreach($Di
as$Ai){$A=$Hg->getName();if(method_exists($Ai,$A))$this->hooks[$A][]=$Ai;}}}function
includeOnce($l){return
include_once"./$l";}static
function
pluginName($Ai){return
preg_replace('~^ Adminer\\\\? ~','',preg_replace('~[A-Z]~',' $0',get_class($Ai)));}static
function
describe($Ai){$oc=(method_exists($Ai,'description')?$Ai->description():"");if(!$oc){$qj=new
\ReflectionObject($Ai);if(preg_match('~^/[\s*]+(.+?)(?:\s*\*/)?$~m',$qj->getDocComment(),$_))$oc=$_[1];}$Uj=(method_exists($Ai,'screenshot')?$Ai->screenshot():"");return
h($oc).($Uj?($oc?" ":"")."(<a href='".h($Uj)."'".target_blank().">".'screenshot'."</a>)":"");}static
function
checksum($l){$Ed=str_replace("\r","",file_get_contents($l));$Ed=preg_replace('~\n\tprotected \$translations = array\(.*?\n\t\);~s','',$Ed);return
dechex(crc32($Ed));}function
checksums(){$Gd=array_values($this->driverFiles);foreach($this->plugins
as$Ai){$qj=new
\ReflectionObject($Ai);$Gd[]=$qj->getFileName();}$I=[];foreach($Gd
as$l)$I[basename($l,'.php')]=self::checksum($l);return$I;}static
function
officialChecksums(){return['adminer.js'=>'a0599090','backward-keys'=>'1c017d59','before-unload'=>'9674d220','config'=>'bd5d79e5','dark-switcher'=>'8c201319','database-hide'=>'e304a899','designs'=>'c0a56b18','donation'=>'365aa745','dump-alter'=>'896b579e','dump-bz2'=>'c0d6de78','dump-date'=>'512aad63','dump-json'=>'f8aa6b99','dump-xml'=>'aedd2d3a','dump-zip'=>'96882e78','edit-foreign'=>'d04a0ac8','edit-textarea'=>'a178d7d9','editor-setup'=>'a7dc3a37','editor-views'=>'5c12b185','enum-option'=>'e9005cb0','file-upload'=>'c73ea1dd','foreign-system'=>'634ce119','frames'=>'b0e1d11a','highlight-codemirror'=>'ada4b569','highlight-monaco'=>'95cf93b3','highlight-prism'=>'19933b19','import-csv'=>'ecdf0092','login-ip'=>'57ce81f5','login-otp'=>'d8ae9ea2','login-passkey'=>'c14ec766','login-password-less'=>'e150daac','login-reverse-proxy'=>'24558ea2','login-servers'=>'3bf04d85','login-ssl'=>'c49b04dc','login-table'=>'f3b6e8e','menu-links'=>'55b9b15c','name-patterns'=>'84c10d09','remote-color'=>'c5e74631','row-numbers'=>'aed57871','select-email'=>'c33a2661','select-expression'=>'d743138e','select-foreign'=>'2c6bb6c3','select-image'=>'19dd2499','slugify'=>'7b422f0e','sql-gemini'=>'d65d01df','sql-log'=>'b9aa4ea6','sql-url-length'=>'cd70f1a0','table-indexes-structure'=>'e0b1433','table-structure'=>'f71ec61b','tables-filter'=>'2729bf7','timeout'=>'9e9bce60','version-github'=>'627cadf9','version-noverify'=>'966937e9','clickhouse'=>'86349dfc','elastic'=>'bd58c6f1','firebird'=>'43b76aae','igdb'=>'f5829009','imap'=>'bf453795','mongo'=>'5ba1893c','redis'=>'5ffa6741','simpledb'=>'b32161b0',];}function
__call($A,array$gi){$ya=[];foreach($gi
as$v=>$X)$ya[]=&$gi[$v];$I=null;foreach($this->hooks[$A]as$Ai){$Y=call_user_func_array([$Ai,$A],$ya);if($Y!==null){if(!self::$append[$A])return$Y;$I=$Y+(array)$I;}}return$I;}}abstract
class
Plugin{static$optional=false;var$enabled=true;protected$translations=[];function
disable(){$this->enabled=false;return$this;}function
description(){return$this->lang('');}function
screenshot(){return"";}protected
function
lang($s,$oh=null){$ya=func_get_args();$ya[0]=idx($this->translations[LANG],$s)?:$s;return
call_user_func_array('Adminer\lang_format',$ya);}}class
Password{private$password_hash;private$password_matches=null;function
__construct($si){$this->password_hash=$si;}function
description(){return'Require a password verified by Adminer';}function
credentials(){$E=get_password();return[SERVER,$_GET["username"],($this->passwordMatches($E)&&!password_required()?"":$E)];}function
login($dg,#[\SensitiveParameter]
$E){if($this->passwordMatches($E))return
true;if(!Driver::$passwords||!password_required())return
false;}protected
function
passwordMatches($E){if($this->password_matches===null)$this->password_matches=(function_exists('password_verify')&&password_verify(strval($E),$this->password_hash));return$this->password_matches;}}Adminer::$instance=(function_exists('adminer_object')?adminer_object():(is_dir("adminer-plugins")||file_exists("adminer-plugins.php")?new
Plugins(null):new
Adminer));SqlDriver::$drivers=["server"=>"MySQL / MariaDB"]+SqlDriver::$drivers;if(!defined('Adminer\DRIVER')){define('Adminer\DRIVER',"server");if(extension_loaded("mysqli")&&$_GET["ext"]!="pdo"){class
Db
extends
\mysqli{static$instance;var$extension="MySQLi",$flavor='';function
__construct(){parent::init();}function
attach(array$N,$_m,#[\SensitiveParameter]
$E){mysqli_report(MYSQLI_REPORT_OFF);$Ei=$N["port"];$Uc=("$N[host]$Ei$N[socket]"=="");$Nk=adminer()->connectSsl();$wm=($Nk&&($Nk['key']||$Nk['cert']||$Nk['ca']||isset($Nk['verify'])));if($wm)$this->ssl_set($Nk['key'],$Nk['cert'],$Nk['ca'],'','');$I=@$this->real_connect((!$Uc?$N["host"]:ini_get("mysqli.default_host")),(!$Uc||$_m!=""?$_m:ini_get("mysqli.default_user")),(!$Uc||$_m.$E!=""?$E:ini_get("mysqli.default_pw")),null,($Ei!=""?intval($Ei):ini_get("mysqli.default_port")),($Ei!=""?null:$N["socket"]),($wm?($Nk['verify']!==false?MYSQLI_CLIENT_SSL:64):0));$this->options(MYSQLI_OPT_LOCAL_INFILE,0);return($I?'':$this->error);}function
set_charset($db){if($this->send_charset($db))return
true;$this->send_charset('utf8');return$this->query("SET NAMES $db");}private
function
send_charset($db){return
adminer()->executeQuery("SET NAMES $db",function()use($db){return
parent::set_charset($db);});}function
select_db($Zb){return
adminer()->executeQuery("USE ".idf_escape($Zb),function()use($Zb){return
parent::select_db($Zb);});}function
query($G,$Cj=MYSQLI_STORE_RESULT){return
adminer()->executeQuery($G,function()use($G,$Cj){return
parent::query($G,$Cj);});}function
multi_query($G){return
adminer()->executeQuery($G,function()use($G){return
parent::multi_query($G);});}function
next_result(){return
self::more_results()&&(parent::next_result()||$this->errno);}function
quote($R){return"'".$this->escape_string($R)."'";}function
inTransaction(){return
false;}function
begin(){return(method_exists($this,'begin_transaction')?adminer()->executeQuery("BEGIN",function(){return$this->begin_transaction();}):!!$this->query("BEGIN"));}function
commit($Ld=0,$A=null){return
adminer()->executeQuery("COMMIT",function(){return
parent::commit();});}function
rollback($Ld=0,$A=null){return
adminer()->executeQuery("ROLLBACK",function(){return
parent::rollback();});}}}elseif(extension_loaded("mysql")&&!((ini_bool("sql.safe_mode")||ini_bool("mysql.allow_local_infile"))&&extension_loaded("pdo_mysql"))){class
Db
extends
SqlDb{private$link;function
attach(array$N,$_m,#[\SensitiveParameter]
$E){if(ini_bool("mysql.allow_local_infile"))return
sprintf('Disable %s or enable the %s or %s extension.',"'mysql.allow_local_infile'","MySQLi","PDO_MySQL");$Ei="$N[port]$N[socket]";$A=$N["host"].($Ei!=""?":$Ei":"");$this->link=@mysql_connect(($A!=""?$A:ini_get("mysql.default_host")),($A.$_m!=""?$_m:ini_get("mysql.default_user")),($A.$_m.$E!=""?$E:ini_get("mysql.default_password")),true,131072);if(!$this->link)return
mysql_error();$this->server_info=mysql_get_server_info($this->link);return'';}function
set_charset($db){return$this->send_charset($db)||$this->send_charset('utf8');}private
function
send_charset($db){return
adminer()->executeQuery("SET NAMES $db",function()use($db){return
mysql_set_charset($db,$this->link);});}function
quote($R){return"'".mysql_real_escape_string($R,$this->link)."'";}function
select_db($Zb){return
adminer()->executeQuery("USE ".idf_escape($Zb),function()use($Zb){return
mysql_select_db($Zb,$this->link);});}function
query($G,$dm=false){$H=adminer()->executeQuery($G,function()use($G,$dm){return@($dm?mysql_unbuffered_query($G,$this->link):mysql_query($G,$this->link));});$this->error="";if(!$H){$this->errno=mysql_errno($this->link);$this->error=mysql_error($this->link);return
false;}if($H===true){$this->affected_rows=mysql_affected_rows($this->link);$this->info=mysql_info($this->link);return
true;}return
new
Result($H);}}class
Result{var$num_rows;private$result;private$offset=0;function
__construct($H){$this->result=$H;$this->num_rows=mysql_num_rows($H);}function
fetch_assoc(){return
mysql_fetch_assoc($this->result);}function
fetch_row(){return
mysql_fetch_row($this->result);}function
fetch_field(){$I=mysql_fetch_field($this->result,$this->offset++);$I->orgtable=$I->table;$I->native_type=idx(["string"=>"varchar","real"=>"double"],$I->type,$I->type);return$I;}}}elseif(extension_loaded("pdo_mysql")){class
Db
extends
PdoDb{var$extension="PDO_MySQL";function
attach(array$N,$_m,#[\SensitiveParameter]
$E){$B=[\PDO::MYSQL_ATTR_LOCAL_INFILE=>false];if(isset($_GET["select"]))$B[1012]=false;$Nk=adminer()->connectSsl();if($Nk){if($Nk['key'])$B[\PDO::MYSQL_ATTR_SSL_KEY]=$Nk['key'];if($Nk['cert'])$B[\PDO::MYSQL_ATTR_SSL_CERT]=$Nk['cert'];if($Nk['ca'])$B[\PDO::MYSQL_ATTR_SSL_CA]=$Nk['ca'];if(isset($Nk['verify']))$B[\PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]=$Nk['verify'];}$Ge=$N["host"];$Ei=$N["port"];$yk=$N["socket"];return$this->dsn("mysql:charset=utf8".($Ge!=""?";host=$Ge":'').($Ei!=""?";port=$Ei":($yk!=""?";unix_socket=$yk":"")),$_m,$E,$B);}function
set_charset($db){return$this->query("SET NAMES $db");}function
select_db($Zb){return$this->query("USE ".idf_escape($Zb));}function
query($G,$dm=false){$this->pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,!$dm);return
parent::query($G,$dm);}}}class
Driver
extends
SqlDriver{static$extensions=["MySQLi","MySQL","PDO_MySQL"];static$jush="sql";static$serverSocket=true;var$unsigned=["unsigned","zerofill","unsigned zerofill"];var$functions=["char_length","date","from_unixtime","lower","round","floor","ceil","sec_to_time","time_to_sec","upper"];var$grouping=["avg","count","count distinct","group_concat","max","min","sum"];var$partitionBy=["HASH","LINEAR HASH","KEY","LINEAR KEY","RANGE","LIST"];function
operators($fl){return["=","<",">","<=",">=","!=","&","LIKE","LIKE %%","REGEXP","IN","BETWEEN","FIND_IN_SET","IS NULL","NOT LIKE","NOT REGEXP","NOT IN","IS NOT NULL","SQL"];}static
function
connect($N,$_m,#[\SensitiveParameter]
$E){$e=parent::connect($N,$_m,$E);if(is_string($e)){if(function_exists('iconv')&&!is_utf8($e)&&strlen($Pj=iconv("windows-1252","utf-8//IGNORE",$e))>strlen($e))$e=$Pj;return$e;}$e->set_charset(charset($e));$e->query("SET sql_quote_show_create = 1, autocommit = 1");$e->flavor=(preg_match('~MariaDB~',$e->server_info)?'maria':'mysql');add_driver(DRIVER,($e->flavor=='maria'?"MariaDB":"MySQL"));return$e;}function
__construct(Db$e){parent::__construct($e);$this->types=['Numbers'=>["tinyint"=>3,"smallint"=>5,"mediumint"=>8,"int"=>10,"bigint"=>20,"decimal"=>66,"float"=>12,"double"=>21],'Date and time'=>["date"=>10,"datetime"=>19,"timestamp"=>19,"time"=>10,"year"=>4],'Strings'=>["char"=>255,"varchar"=>65535,"tinytext"=>255,"text"=>65535,"mediumtext"=>16777215,"longtext"=>4294967295],'Lists'=>["enum"=>65535,"set"=>64],'Binary'=>["bit"=>20,"binary"=>255,"varbinary"=>65535,"tinyblob"=>255,"blob"=>65535,"mediumblob"=>16777215,"longblob"=>4294967295],'Geometry'=>["geometry"=>0,"point"=>0,"linestring"=>0,"polygon"=>0,"multipoint"=>0,"multilinestring"=>0,"multipolygon"=>0,"geometrycollection"=>0],];$this->insertFunctions=["char"=>"md5/sha1/password/encrypt/uuid","binary"=>"md5/sha1","date|time"=>"now",];$this->editFunctions=[number_type()=>"+/-","date"=>"+ interval/- interval","time"=>"addtime/subtime","char|text"=>"concat",];if(min_version('5.7.8',10.2,$e))$this->types['Strings']["json"]=4294967295;if(min_version('',10.7,$e)){$this->types['Strings']["uuid"]=128;$this->insertFunctions['uuid']='uuid';}if(min_version('',10.5,$e)){$this->types['Network']["inet6"]=39;if(min_version('','10.10',$e))$this->types['Network']["inet4"]=15;}if(min_version(9,11.7,$e))$this->types['Numbers']["vector"]=16383;if(min_version(5.7,10.2,$e))$this->generated=["STORED","VIRTUAL"];}function
unconvertFunction(array$j){return(preg_match("~binary~",$j["type"])?"<code class='jush-sql'>UNHEX</code>":($j["type"]=="bit"?doc_link(['sql'=>'bit-value-literals.html'],"<code>b''</code>"):($j["type"]=="vector"?"<code class='jush-sql'>".($this->conn->flavor=='maria'?"VEC_FromText":"STRING_TO_VECTOR")."</code>":(preg_match("~geom|point|linestring|polygon~",$j["type"])?"<code class='jush-sql' title='SRID=4326;POINT(1 2)'>".(min_version(8)?"ST_":"")."GeomFromText</code>":""))));}function
insert($S,array$O){return($O?parent::insert($S,$O):queries("INSERT INTO ".table($S)." ()\nVALUES ()"));}function
insertUpdate($S,array$K,array$Qi){$d=array_keys(reset($K));$Mi="INSERT INTO ".table($S)." (".implode(", ",$d).") VALUES\n";$Fm=[];foreach($d
as$v)$Fm[$v]="$v = VALUES($v)";$Xk="\nON DUPLICATE KEY UPDATE ".implode(", ",$Fm);$Fm=[];$w=0;foreach($K
as$O){$Y="(".implode(", ",$O).")";if($Fm&&(strlen($Mi)+$w+strlen($Y)+strlen($Xk)>1e6)){if(!queries($Mi.implode(",\n",$Fm).$Xk))return
false;$Fm=[];$w=0;}$Fm[]=$Y;$w+=strlen($Y)+2;}return
queries($Mi.implode(",\n",$Fm).$Xk);}function
slowQuery($G,$El){if(min_version('5.7.8','10.1.2')){if($this->conn->flavor=='maria')return"SET STATEMENT max_statement_time=$El FOR $G";elseif(preg_match('~^(SELECT\b)(.+)~is',$G,$_))return"$_[1] /*+ MAX_EXECUTION_TIME(".($El*1000).") */ $_[2]";}}function
convertColumn($s,array$j){if(preg_match("~binary~",$j["type"]))return"HEX($s)";if($j["type"]=="bit")return"BIN($s + 0)";if($j["type"]=="vector")return($this->conn->flavor=='maria'?"VEC_ToText":"VECTOR_TO_STRING")."($s)";if(preg_match("~geom|point|linestring|polygon~",$j["type"])){$Mi=(min_version(8)?"ST_":"");$Mk=$Mi."SRID($s)";return"CONCAT(IF($Mk, CONCAT('SRID=', $Mk, ';'), ''), $Mi"."AsWKT($s))";}return"";}function
convertSearch($s,array$X,array$j){return($this->convertColumn($s,$j)?:(preg_match('~'.text_type().'~',$j["type"])&&!preg_match("~^utf8~",$j["collation"])&&preg_match('~[\x80-\xFF]~',$X['val'])?"CONVERT($s USING ".charset($this->conn).")":$s));}function
typeName(\stdClass$j){$A=parent::typeName($j);if($A!=""){$cm=["TINY"=>"tinyint","SHORT"=>"smallint","LONG"=>"int","INT24"=>"mediumint","LONGLONG"=>"bigint","NEWDECIMAL"=>"decimal","VAR_STRING"=>"varchar","STRING"=>"char",];return
idx($cm,$A,strtolower($A));}$cm=["decimal","tinyint","smallint","int","float","double",7=>"timestamp","bigint","mediumint","date","time","datetime","year",15=>"varchar","bit",242=>"vector",245=>"json","decimal","enum","set","tinytext","mediumtext","longtext","text","varchar","char","geometry",];$I=idx($cm,$j->type,"");return($j->charsetnr==63?str_replace(["text","varchar","char"],["blob","varbinary","binary"],$I):$I);}function
quoteBinary($Pj){return"X".q(bin2hex($Pj));}function
md5($c,array$j){if(is_blob($j)||preg_match('~'.text_type().'~',$j["type"]))return"MD5(".(is_blob($j)||preg_match("~^utf8~",$j["collation"])?$c:"CONVERT($c USING ".charset($this->conn).")").")";}function
warnings(){$H=$this->conn->query("SHOW WARNINGS");if($H&&$H->num_rows){ob_start();print_select_result($H);return
ob_get_clean();}}function
errorLine($G){return(preg_match('~ at line (\d+)$~',$this->conn->error,$_)?(int)$_[1]:0);}function
tableHelp($A,$uf=false){$fg=($this->conn->flavor=='maria');if(information_schema(DB))return
strtolower(str_replace("_","-",DB)."-".($fg?"$A-table/":str_replace("_","-",$A)."-table.html"));if(DB=="sys")return($fg?"sys-schema/":strtolower("sys-".str_replace("_","-",preg_replace('~^x\$~','',$A)).".html"));if(DB=="mysql")return($fg?"mysql$A-table/":"system-schema.html");}function
partitionsInfo($S){$Wd="FROM information_schema.PARTITIONS WHERE TABLE_SCHEMA = ".q(DB)." AND TABLE_NAME = ".q($S);$H=$this->conn->query("SELECT PARTITION_METHOD, PARTITION_EXPRESSION, PARTITION_ORDINAL_POSITION $Wd ORDER BY PARTITION_ORDINAL_POSITION DESC LIMIT 1");$J=($H?$H->fetch_row():null);if(!$J)return[];$I=[];list($I["partition_by"],$I["partition"],$I["partitions"])=$J;$oi=get_key_vals("SELECT PARTITION_NAME, PARTITION_DESCRIPTION $Wd AND PARTITION_NAME != '' ORDER BY PARTITION_ORDINAL_POSITION");$I["partition_names"]=array_keys($oi);$I["partition_values"]=array_values($oi);return$I;}function
checkConstraints($S){$I=parent::checkConstraints($S);return($this->conn->flavor=='maria'?$I:array_map('stripslashes',$I));}function
hasCStyleEscapes(){static$Va;if($Va===null){$Ik=get_val("SHOW VARIABLES LIKE 'sql_mode'",1,$this->conn);$Va=(strpos($Ik,'NO_BACKSLASH_ESCAPES')===false);}return$Va;}function
hasEstimatedRows(){return
true;}function
isSystem($g,$L=""){return
information_schema($g,$L)||in_array($g,["mysql","sys"]);}function
lineComment(){return"#|-- ";}function
blockComment(){return'/\*(?!'.($this->conn->flavor=='maria'?'M?':'').'(?:!|\z))';}function
quoteStart(){return"`|".parent::quoteStart();}function
quoteEnd($P){return($P=='`'?'`':parent::quoteEnd($P));}function
engines(){$I=[];foreach(get_rows("SHOW ENGINES")as$J){if(preg_match("~YES|DEFAULT~",$J["Support"]))$I[]=$J["Engine"];}return$I;}function
indexAlgorithms(array$fl){return(preg_match('~^(MEMORY|NDB)$~',$fl["Engine"])?["HASH","BTREE"]:[]);}}function
idf_escape($s){return"`".str_replace("`","``",$s)."`";}function
table($s){return
idf_escape($s);}function
get_databases($Nd){$I=get_session("dbs");if($I===null){$G="SELECT SCHEMA_NAME FROM information_schema.SCHEMATA ORDER BY SCHEMA_NAME";$P=microtime(true);$I=($Nd?slow_query($G):get_vals($G));if(microtime(true)-$P>0.1){restart_session();set_session("dbs",$I);stop_session();}}return$I;}function
limit($G,$Z,$x,$vh=0,$hk=" "){return" $G$Z".($x?$hk."LIMIT $x".($vh?" OFFSET $vh":""):"");}function
limit1($S,$G,$Z,$hk="\n"){return
limit($G,$Z,1,0,$hk);}function
db_collation($g,array$sb){static$I;if($I===null)$I=get_key_vals("SELECT SCHEMA_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA");return$I[$g];}function
logged_user(){return
get_val("SELECT CURRENT_USER()");}function
tables_list(){return
get_key_vals("SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME");}function
count_tables(array$f){$I=[];foreach($f
as$g)$I[$g]=count(get_vals("SHOW TABLES IN ".idf_escape($g)));return$I;}function
table_status($A="",$yd=false){$I=[];$G="SELECT ENGINE AS Engine, TABLE_NAME AS Name, TABLE_COMMENT AS Comment FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ".($A!=""?"AND TABLE_NAME = ".q($A):"ORDER BY Name");$L=[];foreach(($yd?[]:get_rows($G))as$J)$L[$J["Name"]]=$J;$Pi=null;foreach(get_rows($yd?$G:"SHOW TABLE STATUS".($A!=""?" LIKE ".q(addcslashes($A,"%_\\")):""))as$J){$Xh=idx($L,$J["Name"]);if($Xh){if($J["Comment"]!==$Xh["Comment"]&&$J["Comment"]!==$Pi)$J["Error"]=$J["Comment"];$Pi=$J["Comment"];$J["Comment"]=$Xh["Comment"];$J["Engine"]=$Xh["Engine"];}if($J["Engine"]=="InnoDB")$J["Comment"]=preg_replace('~(?:(.+); )?InnoDB free: .*~','\1',$J["Comment"]);if(!isset($J["Engine"]))$J["Comment"]="";if($A!="")$J["Name"]=$A;$I[$J["Name"]]=$J;}return$I;}function
is_view(array$T){return$T["Engine"]===null;}function
fk_support(array$T){return
preg_match('~InnoDB|IBMDB2I'.(min_version(5.6)?'|NDB':'').'~i',$T["Engine"]);}function
parse_type($Yd){preg_match('~^([^( ]+)(?:\((.+)\))?( unsigned)?( zerofill)?$~',$Yd,$_);return[$_[1],$_[2],ltrim($_[3].$_[4])];}function
fields($S){$fg=(connection()->flavor=='maria');$I=[];foreach(get_rows("SELECT * FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ".q($S)." ORDER BY ORDINAL_POSITION")as$J){$j=$J["COLUMN_NAME"];$V=$J["COLUMN_TYPE"];$de=$J["GENERATION_EXPRESSION"];$vd=$J["EXTRA"];preg_match('~^(VIRTUAL|PERSISTENT|STORED)~',$vd,$ce);list($bm,$w,$km)=parse_type($V);$h=$J["COLUMN_DEFAULT"];$hc=false;if($h!=""){$hj=$fg;if($fg)$hc=!preg_match("~^('(?:[^'\\\\]|\\\\.|'')*'|NULL|[-+]?[\\d.]+)$~s",$h);elseif(preg_match('~text|json~',$bm)||preg_match('~\bDEFAULT_GENERATED\b~',$vd)){$h=stripslashes($h);$hj=preg_match("~^(_\\w+)?('(?:[^'\\\\]|\\\\.|'')*')$~s",$h,$_);if($hj)$h=$_[2];else$hc=true;}elseif(preg_match("~^[bx]'[\\da-f]*'$~i",$h))$hc=true;if($hj)$h=($h=="NULL"?null:(preg_match("~^'.*'$~s",$h)?stripslashes(idf_unescape($h)):$h));if(preg_match('~binary~',$bm)&&preg_match("~^(?:0x(\\w*)|x'(\\w*)')$~",$h,$_)){$h=pack("H*",$_[1].idx($_,2));$hc=false;}}$I[$j]=["field"=>$j,"full_type"=>$V,"type"=>$bm,"length"=>$w,"unsigned"=>$km,"default"=>($ce?($fg?$de:stripslashes($de)):$h),"default_sql"=>(!$ce&&$hc),"null"=>($J["IS_NULLABLE"]=="YES"),"auto_increment"=>($vd=="auto_increment"),"on_update"=>(preg_match('~\bon update current_timestamp\b~i',$vd)?"CURRENT_TIMESTAMP":""),"collation"=>$J["COLLATION_NAME"],"privileges"=>array_flip(explode(",","$J[PRIVILEGES],where,order")),"comment"=>$J["COLUMN_COMMENT"],"primary"=>($J["COLUMN_KEY"]=="PRI"),"generated"=>($ce[1]=="PERSISTENT"?"STORED":$ce[1]),"srid"=>$J["SRS_ID"],];}return$I;}function
indexes($S,$Bb=null){$I=[];foreach(get_rows("SHOW INDEX FROM ".table($S),$Bb)as$J){$A=$J["Key_name"];$I[$A]["type"]=($A=="PRIMARY"?"PRIMARY":($J["Index_type"]=="FULLTEXT"?"FULLTEXT":($J["Non_unique"]?(preg_match('~^(SPATIAL|VECTOR)$~',$J["Index_type"])?$J["Index_type"]:"INDEX"):"UNIQUE")));$I[$A]["columns"][]=$J["Column_name"];$I[$A]["lengths"][]=($J["Index_type"]=="SPATIAL"?null:$J["Sub_part"]);$I[$A]["descs"][]=null;$I[$A]["algorithm"]=$J["Index_type"];}return$I;}function
foreign_keys($S){static$wi='(?:`(?:[^`]|``)+`|"(?:[^"]|"")+")';$I=[];$Nb=get_val("SHOW CREATE TABLE ".table($S),1);if($Nb){preg_match_all("~CONSTRAINT ($wi) FOREIGN KEY ?\\(((?:$wi,? ?)+)\\) REFERENCES ($wi)(?:\\.($wi))? \\(((?:$wi,? ?)+)\\)(?: ON DELETE (".driver()->onActions."))?(?: ON UPDATE (".driver()->onActions."))?~",$Nb,$hg,PREG_SET_ORDER);foreach($hg
as$_){preg_match_all("~$wi~",$_[2],$Bk);preg_match_all("~$wi~",$_[5],$ul);$I[idf_unescape($_[1])]=["db"=>idf_unescape($_[4]!=""?$_[3]:$_[4]),"table"=>idf_unescape($_[4]!=""?$_[4]:$_[3]),"source"=>array_map('Adminer\idf_unescape',$Bk[0]),"target"=>array_map('Adminer\idf_unescape',$ul[0]),"on_delete"=>($_[6]?:"RESTRICT"),"on_update"=>($_[7]?:"RESTRICT"),];}}return$I;}function
view($A){return["select"=>preg_replace('~^(?:[^`]|`[^`]*`)*\s+AS\s+~isU','',get_val("SHOW CREATE VIEW ".table($A),1))];}function
collations(){$I=[];foreach(get_rows("SHOW COLLATION")as$J)$I[$J["Charset"]][]=$J["Collation"];ksort($I);foreach($I
as$v=>$X)sort($I[$v]);return$I;}function
information_schema($g,$L=""){return($g=="information_schema")||(min_version(5.5)&&$g=="performance_schema");}function
error(){return
h(preg_replace('~^You have an error.*syntax to use~U',"Syntax error",connection()->error));}function
create_database($g,$rb){return
queries("CREATE DATABASE ".idf_escape($g).($rb?" COLLATE ".q($rb):""));}function
drop_databases(array$f){$I=apply_queries("DROP DATABASE",$f,'Adminer\idf_escape');restart_session();set_session("dbs",null);return$I;}function
rename_database($A,$rb){$I=false;if(create_database($A,$rb)){$U=[];$Km=[];foreach(tables_list()as$S=>$V){if($V=='VIEW')$Km[]=$S;else$U[]=$S;}$I=(!$U&&!$Km)||move_tables($U,$Km,$A);drop_databases($I?[DB]:[]);}return$I;}function
auto_increment(){$Ea=" PRIMARY KEY";if($_GET["create"]!=""&&$_POST["auto_increment_col"]){foreach(indexes($_GET["create"])as$t){if(in_array($_POST["fields"][$_POST["auto_increment_col"]]["orig"],$t["columns"],true)){$Ea="";break;}if($t["type"]=="PRIMARY")$Ea=" UNIQUE";}}return" AUTO_INCREMENT$Ea";}function
alter_table($S,$A,array$k,array$Pd,$wb,$Xc,$rb,$Da,$ni){$ta=[];foreach($k
as$j){if($j[1]){$h=$j[1][3];if(preg_match('~ GENERATED~',$h)){$j[1][3]=(connection()->flavor=='maria'?"":$j[1][2]);$j[1][2]=$h;}$ta[]=($S!=""?($j[0]!=""?"CHANGE ".idf_escape($j[0]):"ADD"):" ")." ".implode($j[1]).($S!=""?$j[2]:"");}else$ta[]="DROP ".idf_escape($j[0]);}$ta=array_merge($ta,$Pd);$Q=($wb!==null?" COMMENT=".q($wb):"").($Xc?" ENGINE=".q($Xc):"").($rb?" COLLATE ".q($rb):"").($Da!=""?" AUTO_INCREMENT=$Da":"");if($ni){$oi=[];if($ni["partition_by"]=='RANGE'||$ni["partition_by"]=='LIST'){foreach($ni["partition_names"]as$v=>$X){$Y=$ni["partition_values"][$v];$oi[]="\n  PARTITION ".idf_escape($X)." VALUES ".($ni["partition_by"]=='RANGE'?"LESS THAN":"IN").($Y!=""?" ($Y)":" MAXVALUE");}}$Q
.="\nPARTITION BY $ni[partition_by]($ni[partition])";if($oi)$Q
.=" (".implode(",",$oi)."\n)";elseif($ni["partitions"])$Q
.=" PARTITIONS ".(+$ni["partitions"]);}elseif($ni===null)$Q
.="\nREMOVE PARTITIONING";if($S=="")return
queries("CREATE TABLE ".table($A)." (\n".implode(",\n",$ta)."\n)$Q");if($S!=$A)$ta[]="RENAME TO ".table($A);if($Q)$ta[]=ltrim($Q);return($ta?queries("ALTER TABLE ".table($S)."\n".implode(",\n",$ta)):true);}function
alter_indexes($S,$ta){$bb=[];foreach($ta
as$X)$bb[]=($X[2]=="DROP"?"\nDROP INDEX ".idf_escape($X[1]):"\nADD $X[0] ".($X[0]=="PRIMARY"?"KEY ":"").($X[1]!=""?idf_escape($X[1])." ":"")."(".implode(", ",$X[2]).")");return
queries("ALTER TABLE ".table($S).implode(",",$bb));}function
truncate_tables(array$U){return
apply_queries("TRUNCATE TABLE",$U);}function
drop_views(array$Km){return
queries("DROP VIEW ".implode(", ",array_map('Adminer\table',$Km)));}function
drop_tables(array$U){return
queries("DROP TABLE ".implode(", ",array_map('Adminer\table',$U)));}function
move_tables(array$U,array$Km,$ul){$wj=[];foreach($U
as$S)$wj[]=table($S)." TO ".idf_escape($ul).".".table($S);if(!$wj||queries("RENAME TABLE ".implode(", ",$wj))){$lc=[];foreach($Km
as$S)$lc[table($S)]=view($S);connection()->select_db($ul);$g=idf_escape(DB);foreach($lc
as$A=>$Jm){if(!queries("CREATE VIEW $A AS ".str_replace(" $g."," ",$Jm["select"]))||!queries("DROP VIEW $g.$A"))return
false;}return
true;}return
false;}function
copy_tables(array$U,array$Km,$ul){queries("SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");foreach($U
as$S){$A=($ul==DB?table("copy_$S"):idf_escape($ul).".".table($S));if(($_POST["overwrite"]&&!queries("\nDROP TABLE IF EXISTS $A"))||!queries("CREATE TABLE $A LIKE ".table($S))||!queries("INSERT INTO $A SELECT * FROM ".table($S)))return
false;foreach(get_rows("SHOW TRIGGERS LIKE ".q(addcslashes($S,"%_\\")))as$J){$Tl=$J["Trigger"];list($hd,$qh)=trigger_event($J);if(!queries("CREATE TRIGGER ".($ul==DB?idf_escape("copy_$Tl"):idf_escape($ul).".".idf_escape($Tl))." $J[Timing] $hd".($qh!=""?" $qh":"")." ON $A FOR EACH ROW\n$J[Statement];"))return
false;}}foreach($Km
as$S){$A=($ul==DB?table("copy_$S"):idf_escape($ul).".".table($S));$Jm=view($S);if(($_POST["overwrite"]&&!queries("DROP VIEW IF EXISTS $A"))||!queries("CREATE VIEW $A AS $Jm[select]"))return
false;}return
true;}function
trigger_event(array$J){$jd=explode(",",$J["Event"]);$I=[];foreach(["DELETE","INSERT","UPDATE"]as$hd){if(in_array($hd,$jd))$I[]=$hd;}$I=implode(" OR ",$I);if(in_array("UPDATE",$jd)&&min_version('','12.0.1')&&preg_match('~\s(?:BEFORE|AFTER)\s+(.+?)\s+ON\s~is',get_val("SHOW CREATE TRIGGER ".idf_escape($J["Trigger"]),2),$_)&&preg_match('~\bOF\s+(.+)~is',$_[1],$qh))return["$I OF",$qh[1]];return[$I,""];}function
trigger($A,$S){if($A=="")return[];$K=get_rows("SHOW TRIGGERS WHERE `Trigger` = ".q($A));$I=reset($K);if($I)list($I["Event"],$I["Of"])=trigger_event($I);return($I?:[]);}function
triggers($S){$I=[];foreach(get_rows("SHOW TRIGGERS LIKE ".q(addcslashes($S,"%_\\")))as$J){list($hd)=trigger_event($J);$I[$J["Trigger"]]=[$J["Timing"],$hd];}return$I;}function
trigger_options(){return["Timing"=>["BEFORE","AFTER"],"Event"=>(min_version('','12.0.1')?["INSERT","UPDATE","UPDATE OF","DELETE","INSERT OR UPDATE","INSERT OR UPDATE OF","DELETE OR INSERT","DELETE OR UPDATE","DELETE OR UPDATE OF","DELETE OR INSERT OR UPDATE","DELETE OR INSERT OR UPDATE OF",]:["INSERT","UPDATE","DELETE"]),"Type"=>["FOR EACH ROW"],];}function
routine($A,$V){$K=get_rows("SELECT PARAMETER_NAME, DTD_IDENTIFIER, PARAMETER_MODE, COLLATION_NAME".(support("routine_default")?", PARAMETER_DEFAULT":"")."
FROM information_schema.PARAMETERS
WHERE SPECIFIC_SCHEMA = DATABASE() AND ROUTINE_TYPE = '$V' AND SPECIFIC_NAME = ".q($A)."
ORDER BY ORDINAL_POSITION");$k=[];foreach($K
as$J){$Yd=$J["DTD_IDENTIFIER"];list($bm,$w,$km)=parse_type($Yd);$k[]=["field"=>$J["PARAMETER_NAME"],"type"=>$bm,"length"=>$w,"unsigned"=>$km,"null"=>true,"full_type"=>$Yd,"inout"=>($V=="FUNCTION"?"":$J["PARAMETER_MODE"]),"collation"=>$J["COLLATION_NAME"],"default"=>$J["PARAMETER_DEFAULT"],];}$I=connection()->query("SELECT
	ROUTINE_COMMENT comment,
	ROUTINE_DEFINITION definition,
	LOWER(EXTERNAL_LANGUAGE) language,
	IF(DEFINER = CURRENT_USER(), '', DEFINER) definer,
	IF(IS_DETERMINISTIC = 'YES', 'DETERMINISTIC', 'NOT DETERMINISTIC') is_deterministic,
	SQL_DATA_ACCESS data_access,
	CONCAT('SQL SECURITY ', SECURITY_TYPE) security
FROM information_schema.ROUTINES
WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_TYPE = '$V' AND ROUTINE_NAME = ".q($A))->fetch_assoc();if(!$I)return[];if($I['language']!='javascript'&&preg_match('~^[^\'"]+(?=[\'"])~',$I['definition'],$_)){$Mb=get_val("SHOW CREATE $V ".idf_escape($A),2);$F=strpos($Mb,"\n$_[0]");if($F)$I['definition']=substr($Mb,$F+1);}$I['options']=["DEFINER"=>$I['definer'],"DETERMINISTIC"=>$I['is_deterministic'],"SQL_DATA_ACCESS"=>$I['data_access'],"SQL_SECURITY"=>$I['security'],"COMMENT"=>$I['comment'],];if($k&&$k[0]['field']=='')$I['returns']=array_shift($k);$I['fields']=$k;return$I;}function
routines(){return
get_rows("SELECT SPECIFIC_NAME, ROUTINE_NAME, ROUTINE_TYPE, DTD_IDENTIFIER FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()");}function
routine_languages(){return(min_version(9,99)?["sql"=>"sql","javascript"=>"js"]:[]);}function
routine_options($Hj){return["DEFINER"=>[],"DETERMINISTIC"=>["NOT DETERMINISTIC","DETERMINISTIC"],"SQL_DATA_ACCESS"=>["CONTAINS SQL","NO SQL","READS SQL DATA","MODIFIES SQL DATA"],"SQL_SECURITY"=>["SQL SECURITY DEFINER","SQL SECURITY INVOKER"],"COMMENT"=>[],];}function
routine_id($A,array$J){return
idf_escape($A);}function
last_id($H){return
get_val("SELECT LAST_INSERT_ID()");}function
explain(Db$e,$G){return$e->query("EXPLAIN ".(min_version(5.7)?"":"PARTITIONS ").$G);}function
found_rows(array$T,array$Z){return($Z||$T["Engine"]!="InnoDB"?null:$T["Rows"]);}function
create_sql($S,$Da,$Vk){$I=get_val("SHOW CREATE TABLE ".table($S),1);$I=preg_replace('~(?<=^CREATE TABLE )`(?:[^`]|``)+`~',addcslashes(table($S),'\\$'),$I);if(!$Da)$I=preg_replace('~(\n\)[^\n]*?) AUTO_INCREMENT=\d+~','\1',$I);return$I;}function
truncate_sql($S){return"TRUNCATE ".table($S);}function
use_sql($Zb,$Vk=""){$A=idf_escape($Zb);$I="";if(preg_match('~CREATE~',$Vk)&&($Mb=get_val("SHOW CREATE DATABASE $A",1))){set_utf8mb4($Mb);if($Vk=="DROP+CREATE")$I="DROP DATABASE IF EXISTS $A;\n";$I
.="$Mb;\n";}return$I."USE $A";}function
trigger_sql($S){$I="";foreach(get_rows("SHOW TRIGGERS LIKE ".q(addcslashes($S,"%_\\")),null,"-- ")as$J){list($J["Event"],$J["Of"])=trigger_event($J);$I
.="\n".create_trigger(" ON ".table($J["Table"]),$J+["Type"=>"FOR EACH ROW"]).";\n";}return$I;}function
show_variables(){return
get_rows("SHOW VARIABLES");}function
show_status(){return
get_rows("SHOW STATUS");}function
process_list(){return
get_rows("SHOW FULL PROCESSLIST");}function
convert_field(array$j){return
driver()->convertColumn(idf_escape($j["field"]),$j);}function
unconvert_field(array$j,$I){if(preg_match("~binary~",$j["type"]))$I="UNHEX($I)";if($j["type"]=="bit")$I="CONVERT(b$I, UNSIGNED)";if($j["type"]=="vector")$I=(connection()->flavor=='maria'?"VEC_FromText":"STRING_TO_VECTOR")."($I)";if(preg_match("~geom|point|linestring|polygon~",$j["type"])){$Mk=+$j["srid"];if(preg_match("~^'SRID=(\\d+);(.*)~is",$I,$_)){$Mk=$_[1];$I="'$_[2]";}$I=(min_version(8)?"ST_":"")."GeomFromText($I, $Mk)";}return$I;}function
support($zd){return
preg_match('~^(comment|columns|copy|database|drop_col|dump|event|indexes|kill|privileges|move_col|procedure|processlist|routine|sql|status|table|trigger|variables|view'.(min_version(8)?'|descidx':'').(min_version('8.0.16','10.2.1')?'|check':'').(min_version(8,99)?'|fast_status':'').(min_version(99,'11.8')?'|routine_default':'').')$~',$zd);}function
kill_process($r){return
queries("KILL ".number($r));}function
max_connections(){return
get_val("SELECT @@max_connections");}function
types($ud=false){return[];}function
type_values($r){return"";}function
type_definition($r){return["kind"=>"","definition"=>""];}function
schemas(){return[];}function
get_schema(){return"";}function
set_schema($L,$Bb=null){return
true;}function
schema_comment($L){return"";}function
set_schema_comment($L,$wb){return
true;}}define('Adminer\JUSH',Driver::$jush);define('Adminer\SERVER',"".$_GET[DRIVER]);define('Adminer\DB',"$_GET[db]");define('Adminer\ME',preg_replace('~\?.*~','',relative_uri()).'?'.(sid()?SID.'&':'').($_GET["ext"]?"ext=".url_escape($_GET["ext"]).'&':'').(isset($_GET[DRIVER])?DRIVER."=".url_escape(SERVER).'&':'').(isset($_GET["username"])?"username=".url_escape($_GET["username"]).'&':'').(isset($_GET["db"])?'db='.url_escape(DB).'&'.(isset($_GET["ns"])?"ns=".url_escape($_GET["ns"])."&":""):''));if(isset($_GET["manifest"])){header("Content-Type: application/manifest+json; charset=utf-8");header("Cache-Control: no-cache");echo
json_encode(adminer()->manifest(),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);exit;}function
page_header($Gl,$i="",$Ta=[],$Hl="",$kh=false,$Bc=""){if($kh){header("HTTP/1.1 404 Not Found");$i=($i?:'Not found.');}page_headers();if(is_ajax()&&$i){page_messages($i);exit;}if(!ob_get_level())ob_start('ob_gzhandler',4096);$Il=$Gl.($Hl!=""?": $Hl":"");$Jl=strip_tags($Il.(SERVER!=""&&SERVER!="localhost"?h(" - ".SERVER):"")." - ".adminer()->name());echo'<!DOCTYPE html>
<html lang=\'en\' dir=\'ltr\' class=\'ltr nojs\'>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta name="robots" content="noindex">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>',$Jl,'</title>
<link rel="stylesheet" href="',h(preg_replace("~\\?.*~","",ME)."?file=default.css&version=6.3.4+1752a6c"),'">
';$Rb=adminer()->css();if(is_int(key($Rb)))$Rb=array_fill_keys($Rb,'light');$se=in_array('light',$Rb)||in_array('',$Rb);$pe=in_array('dark',$Rb)||in_array('',$Rb);$Vb=($se?($pe?null:false):($pe?:null));$wg=" media='(prefers-color-scheme: dark)'";if($Vb!==false)echo"<link rel='stylesheet'".($Vb?"":$wg)." href='".h(preg_replace("~\\?.*~","",ME)."?file=dark.css&version=6.3.4+1752a6c")."'>\n";echo"<meta name='color-scheme' content='".($Vb===null?"light dark":($Vb?"dark":"light"))."'>\n",script_src(preg_replace("~\\?.*~","",ME)."?file=functions.js&version=6.3.4+1752a6c");if(adminer()->head($Vb))echo"<link rel='icon' href='data:image/gif;base64,"."R0lGODlhEAAQAJEAAAQCBPz+/PwCBAROZCH5BAEAAAAALAAAAAAQABAAAAI2hI+pGO1rmghihiUdvUBnZ3XBQA7f05mOak1RWXrNq5nQWHMKvuoJ37BhVEEfYxQzHjWQ5qIAADs='>\n","<link rel='apple-touch-icon' href='".h(preg_replace("~\\?.*~","",ME)."?file=logo.svg&version=6.3.4+1752a6c")."'>\n";if(adminer()->manifest())echo"<link rel='manifest' href='".h(preg_replace('~\?.*~','',ME)."?manifest=")."' crossorigin='use-credentials'>\n";foreach($Rb
as$rm=>$Lg){$b=($Lg=='dark'&&!$Vb?$wg:($Lg=='light'&&$pe?" media='(prefers-color-scheme: light)'":""));echo"<link rel='stylesheet'$b href='".h($rm)."'>\n";}echo"\n<body class='";adminer()->bodyClass();echo"'>\n",script((isset($_COOKIE["adminer_version"])||!adminer()->verifyVersion()?"":"onload = partial(verifyVersion, '".VERSION."');\n")."
const offlineMessage = '".js_escape('You are offline.')."';
const numberFormat = '".js_escape('#,##0')."';
const numberDigits = '".js_escape('0123456789')."';
const urlSeparators = '".js_escape(ini_get("arg_separator.input"))."';"),"<div id='help' class='jush-".JUSH." jsonly hidden'".on('mouseover','helpKeep').on('mouseout','helpMouseout')."></div>\n",($Ta!==null?"<div aria-owns='breadcrumb jump-form'></div>\n":""),"<div id='content' role='main'>\n","<span id='menuopen' class='jsonly'".on('click','menuToggle')."><button title='".'Menu'."' class='icon icon-move' aria-expanded='false'></button></span>\n";if($Ta!==null){$yf=(class_exists('Adminer\Db')&&connection());$y=substr(preg_replace('~\b(username|db|ns)=[^&]*&~','',ME),0,-1);echo'<p id="breadcrumb" role="navigation">'.($yf?jump_input():'').'<a href="'.h($y?:".").'">'.get_driver(DRIVER).'</a> » ';$y=substr(preg_replace('~&(db|ns)=[^&]*~','',ME),0,-1);$N=adminer()->serverName(SERVER);$N=($N!=""?$N:'Server');if($Ta===false)echo"$N\n";else{echo"<a href='".h($y.(DB!=""&&support("single_db")?"&db=":""))."' accesskey='1' title='Alt+Shift+1'>$N</a> » ";$Zj="";if(is_string($Ta)){$Zj=$Ta;$Ta=[];}if($_GET["ns"]!=""||(DB!=""&&is_array($Ta))){$bc="$y&db=".url_escape(DB).(support("scheme")?"&ns=":"").(support("single_table")?"&select=":"");echo'<a href="'.h($bc.($_GET["ns"]==""?$Zj:"")).'">'.h(DB).'</a> » ';}if(is_array($Ta)){if($_GET["ns"]!="")echo'<a href="'.h(substr(ME,0,-1).$Zj).'">'.h($_GET["ns"]).'</a> » ';foreach($Ta
as$v=>$X){$nc=(is_array($X)?$X[1]:h($X));if($nc!="")echo"<a href='".h(ME."$v=").url_escape(is_array($X)?$X[0]:$X)."'>$nc</a> » ";}}echo"$Gl\n";}if($yf){echo"<form id='jump-form'>\n";hidden_fields_get();echo(DB!=""?input_hidden("db",DB):""),(isset($_GET["ns"])?input_hidden("ns",$_GET["ns"]):""),"</form>\n",script("jumpSetup();");}}echo"<h2 id='title'>$Il$Bc</h2>\n","<div id='ajaxstatus' role='status' class='jsonly'></div>\n";restart_session();page_messages($i);adminer()->serviceWorker();$f=&get_session("dbs");if(DB!=""&&$f&&!in_array(DB,$f,true))$f=null;stop_session();define('Adminer\PAGE_HEADER',1);ob_flush();flush();if($kh){page_footer($kh===true?"":$kh);exit;}}function
service_worker(){$tj=has_passwords();$ob=($tj?"navigator.serviceWorker.register('".js_escape(preg_replace('~\?.*~','',ME)."?file=worker.js&version=6.3.4+1752a6c")."', {scope: location.pathname}).catch(() => {});":"navigator.serviceWorker.getRegistration().then(registration => registration && registration.unregister());
	caches.keys().then(keys => keys.forEach(key => key.startsWith('adminer-') && caches.delete(key)));");echo
script("if (navigator.serviceWorker) {\n\t$ob\n}");}function
has_passwords(){foreach((array)$_SESSION["pwds"]as$pk){foreach($pk
as$Am){foreach($Am
as$E){if($E!==null)return
true;}}}return
false;}function
page_headers(){header("Content-Type: text/html; charset=utf-8");header("Cache-Control: no-cache");header("X-Frame-Options: deny");header("X-XSS-Protection: 0");header("X-Content-Type-Options: nosniff");header("Referrer-Policy: origin-when-cross-origin");foreach(adminer()->csp(csp())as$Qb){$we=[];foreach($Qb
as$v=>$X)$we[]="$v $X";header("Content-Security-Policy: ".implode("; ",$we));}adminer()->headers();}function
csp(){return[["script-src"=>"'self' 'unsafe-inline' 'nonce-".get_nonce()."' 'strict-dynamic'","connect-src"=>"'self' https://www.adminer.org","frame-src"=>"https://www.adminer.org","object-src"=>"'none'","base-uri"=>"'none'","form-action"=>"'self'",],];}function
design_checksums(){$xm=[];foreach(array_keys(adminer()->css())as$rm)$xm[preg_replace('~\?.*~','',$rm)]=true;$I=[];foreach(["adminer.css","adminer-dark.css"]as$l){if($xm[$l]&&file_exists($l)){preg_match('~^/\* Adminer design ([-\w]+) \*/~',file_get_contents($l),$_);$I[$l]=[(string)$_[1],Plugins::checksum($l)];}}return$I;}function
official_design_checksums(){return['adminer-dark/adminer-dark.css'=>'a26bcd7b','brade/adminer.css'=>'be4161f0','bueltge/adminer.css'=>'1a8f00b4','cpanel/adminer.css'=>'59ce604e','dracula/adminer-dark.css'=>'cfaf61dd','esterka/adminer.css'=>'1f805f36','flat/adminer.css'=>'49a61af9','galkaev/adminer-dark.css'=>'16c46f94','haeckel/adminer.css'=>'147a3565','hever/adminer.css'=>'c9d1d11c','konya/adminer.css'=>'2b409696','lavender-light/adminer.css'=>'bf03f5d7','lucas-sandery/adminer.css'=>'6596353','mancave/adminer-dark.css'=>'d9169f12','mvt/adminer.css'=>'ebd3afdc','nette/adminer.css'=>'a8babfc5','ng9/adminer.css'=>'488583cf','nicu/adminer.css'=>'bded6cdf','pappu687/adminer.css'=>'b58d128c','paranoiq/adminer.css'=>'64d27e5','pepa-linha/adminer.css'=>'baf25f0','pokorny/adminer.css'=>'ee9eea6d','price/adminer.css'=>'81be9a85','rmsoft/adminer.css'=>'6cd4a237','rmsoft_blue-dark/adminer.css'=>'32102a8','rmsoft_blue/adminer.css'=>'7d8d5b18','win98/adminer.css'=>'d20077a7',];}function
version_iframe(){return(isset($_COOKIE["adminer_version"])||!adminer()->verifyVersion()?"":"<noscript><iframe sandbox src='https://www.adminer.org/version/?current=".VERSION."&amp;noscript=1'></iframe></noscript>");}function
get_nonce(){static$jh;if(!$jh)$jh=base64_encode(rand_string());return$jh;}function
page_messages($i){$qm=preg_replace('~^[^?]*~','',$_SERVER["REQUEST_URI"]);$Cg=idx($_SESSION["messages"],$qm);if($Cg){echo"<div class='message'>".implode("</div>\n<div class='message'>",$Cg)."</div>".script("messagesPrint();");unset($_SESSION["messages"][$qm]);}if($i)echo"<div class='error'>$i</div>\n";if(adminer()->error)echo"<div class='error'>".adminer()->error."</div>\n";}function
page_footer($Kg=""){echo"</div>\n\n<div id='foot' class='foot'>\n<div id='menu' role='navigation' aria-label='".'Menu'."'>\n";adminer()->navigation($Kg);echo"</div>\n";if($Kg!="auth")echo'<form method="post">
<p class="logout">
<span title="Username">',h($_GET["username"])."\n",'</span>
<input type=\'submit\' name=\'logout\' value=\'Logout\' id=\'logout\'>
',adminer()->donation()."\n",input_token(),'</form>
';echo"</div>\n\n",script("setupSubmitHighlight(document);");}function
int32($Tg){while($Tg>=2147483648)$Tg-=4294967296;while($Tg<=-2147483649)$Tg+=4294967296;return(int)$Tg;}function
long2str(array$W,$Mm){$Pj='';foreach($W
as$X)$Pj
.=pack('V',$X);if($Mm)return
substr($Pj,0,end($W));return$Pj;}function
str2long($Pj,$Mm){$W=array_values(unpack('V*',str_pad($Pj,4*ceil(strlen($Pj)/4),"\0")));if($Mm)$W[]=strlen($Pj);return$W;}function
xxtea_mx($Wm,$Vm,$Yk,$_f){return
int32((($Wm>>5&0x7FFFFFF)^$Vm<<2)+(($Vm>>3&0x1FFFFFFF)^$Wm<<4))^int32(($Yk^$Vm)+($_f^$Wm));}function
encrypt_string($Sk,$v){if($Sk=="")return"";$v=array_values(unpack("V*",pack("H*",md5($v))));$W=str2long($Sk,true);$Tg=count($W)-1;$Wm=$W[$Tg];$Vm=$W[0];$Yi=floor(6+52/($Tg+1));$Yk=0;while($Yi-->0){$Yk=int32($Yk+0x9E3779B9);$Kc=$Yk>>2&3;for($ci=0;$ci<$Tg;$ci++){$Vm=$W[$ci+1];$Sg=xxtea_mx($Wm,$Vm,$Yk,$v[$ci&3^$Kc]);$Wm=int32($W[$ci]+$Sg);$W[$ci]=$Wm;}$Vm=$W[0];$Sg=xxtea_mx($Wm,$Vm,$Yk,$v[$ci&3^$Kc]);$Wm=int32($W[$Tg]+$Sg);$W[$Tg]=$Wm;}return
long2str($W,false);}function
decrypt_string($Sk,$v){if($Sk=="")return"";if(!$v)return
false;$v=array_values(unpack("V*",pack("H*",md5($v))));$W=str2long($Sk,false);$Tg=count($W)-1;$Wm=$W[$Tg];$Vm=$W[0];$Yi=floor(6+52/($Tg+1));$Yk=int32($Yi*0x9E3779B9);while($Yk){$Kc=$Yk>>2&3;for($ci=$Tg;$ci>0;$ci--){$Wm=$W[$ci-1];$Sg=xxtea_mx($Wm,$Vm,$Yk,$v[$ci&3^$Kc]);$Vm=int32($W[$ci]-$Sg);$W[$ci]=$Vm;}$Wm=$W[$Tg];$Sg=xxtea_mx($Wm,$Vm,$Yk,$v[$ci&3^$Kc]);$Vm=int32($W[0]-$Sg);$W[0]=$Vm;$Yk=int32($Yk-0x9E3779B9);}return
long2str($W,true);}$zi=[];if($_COOKIE["adminer_permanent"]){foreach(explode(" ",$_COOKIE["adminer_permanent"])as$X){list($v)=explode(":",$X);$zi[$v]=$X;}}function
add_invalid_login(){$La=get_temp_dir()."/adminer-invalid";foreach(glob("$La*")?:[$La]as$l){$n=file_open_lock($l);if($n)break;}if(!$n)$n=file_open_lock("$La-".rand_string());if(!$n)return;$mf=json_decode(stream_get_contents($n),true);$Dl=time();if($mf){foreach($mf
as$nf=>$X){if($X[0]<$Dl)unset($mf[$nf]);}}$kf=&$mf[adminer()->bruteForceKey()];if(!$kf)$kf=[$Dl+30*60,0];$kf[1]++;file_write_unlock($n,json_encode($mf));}function
check_invalid_login(array&$zi){$mf=[];foreach(glob(get_temp_dir()."/adminer-invalid*")as$l){$n=file_open_lock($l);if($n){$mf=json_decode(stream_get_contents($n),true);file_unlock($n);break;}}$v=adminer()->bruteForceKey();$kf=idx($mf,$v,[]);$ih=($kf[1]>29?$kf[0]-time():0);if($ih>0){$i=lang_format(['Too many unsuccessful logins, try again in %d minute.','Too many unsuccessful logins, try again in %d minutes.'],ceil($ih/60));if($_SERVER["HTTP_X_FORWARDED_FOR"]!=""&&$v==$_SERVER["REMOTE_ADDR"])$i
.='<br>'.sprintf('Use the %s <a%s>plugin</a> if Adminer runs behind a reverse proxy.','<b>login-reverse-proxy</b>'," href='https://www.adminer.org/plugins/?version=".VERSION."'".target_blank());auth_error($i,$zi,false);}}function
password_required(){static$I;if($I===null){$I=(bool)get_session("password_required");if(!$I){$Pb=adminer()->credentials();$I=!is_object(Driver::connect($Pb[0],$Pb[1],""));if($I)set_session("password_required",true);}}return$I;}function
require_password_link($E){$Pg="<a href='https://www.adminer.org/password/'".target_blank().">".'More options'."</a>";if(!function_exists('password_hash'))return" $Pg";$Bi=($E!==null?$E:base64_encode(substr(hex2bin(rand_string()),0,12)));$ve=password_hash($Bi,PASSWORD_DEFAULT);$l="adminer-plugins.php";$od=file_exists("adminer-plugins.php");if($od)$if=($E!==null?sprintf('Add this line to %s to require the entered password:',"<b>$l</b>"):sprintf('Add this line to %s to require the password %s:',"<b>$l</b>","<b>$Bi</b>"));else{$l="<button name='password_less' value='".h($ve)."' class='link'>$l</button>";$if=($E!==null?sprintf('Save %s next to Adminer to require the entered password:',$l):sprintf('Save %s next to Adminer to require the password %s:',$l,"<b>$Bi</b>"));}$Xf="\t<a>new</a> Adminer\\Password(<span class='jush-apo'>'".h($ve)."'</span>),";$I="<p>$if
<pre><code class='jush'>".($od?$Xf:"&lt;?php\n<a>return</a> <a>array</a>(\n$Xf\n);")."</code></pre>
<p>$Pg
";return" <a href='#password-less' class='toggle'>".'Require a password.'."</a>
<div id='password-less' class='hidden'>".($od?$I:"<form method='post'>\n".$I.input_token()."</form>")."</div>";}if(preg_match('~^[-\w$./]+$~',$_POST["password_less"])&&verify_token()){header("Content-Type: application/octet-stream");header("Content-Disposition: attachment; filename=adminer-plugins.php");echo"<?php\nreturn array(\n\tnew Adminer\\Password('$_POST[password_less]'),\n);\n";exit;}$Ca=$_POST["auth"];if($Ca&&(!adminer()->verifyLoginToken()||verify_token())){session_regenerate_id();$Hm=$Ca["driver"];$N=$Ca["server"];$_m=$Ca["username"];$E=(string)$Ca["password"];$g=$Ca["db"];set_password($Hm,$N,$_m,$E);$_SESSION["db"][$Hm][$N][$_m][$g]=true;if($Ca["permanent"]){$v=implode("-",array_map('base64_encode',[$Hm,$N,$_m,$g]));$Si=adminer()->permanentLogin(true);$zi[$v]="$v:".base64_encode($Si?encrypt_string($E,$Si):"");cookie("adminer_permanent",implode(" ",$zi));}if(!array_diff(array_keys($_POST),["auth","token"])||$Hm!=DRIVER||$N!=SERVER||$_m!==$_GET["username"]||$g!=DB)redirect(auth_url($Hm,$N,$_m,$g));}elseif($_POST["logout"]&&(!$_SESSION["token"]||verify_token())){Driver::disconnect();foreach(["pwds","db","dbs","queries"]as$v)set_session($v,null);unset_permanent($zi);redirect(substr(preg_replace('~\b(username|db|ns)=[^&]*&~','',ME),0,-1),'Logout successful.'.' '.sprintf('Thanks for using Adminer. Consider <a%s>donating</a>.'," href='https://www.adminer.org/donation/'".target_blank()));}elseif($zi&&!$_SESSION["pwds"]){session_regenerate_id();$Si=adminer()->permanentLogin();foreach($zi
as$v=>$X){list(,$mb)=explode(":",$X);list($Hm,$N,$_m,$g)=array_map('base64_decode',explode("-",$v));set_password($Hm,$N,$_m,decrypt_string(base64_decode($mb),$Si));$_SESSION["db"][$Hm][$N][$_m][$g]=true;}}function
unset_permanent(array&$zi){foreach($zi
as$v=>$X){list($Hm,$N,$_m,$g)=array_map('base64_decode',explode("-",$v));if($Hm==DRIVER&&$N==SERVER&&$_m==$_GET["username"]&&$g==DB)unset($zi[$v]);}cookie("adminer_permanent",implode(" ",$zi));}function
auth_error($i,array&$zi,$lf=true){$qk=session_name();if(isset($_GET["username"])){header("HTTP/1.1 403 Forbidden");if(($_COOKIE[$qk]||$_GET[$qk])&&!$_SESSION["token"])$i='Session expired. Please log in again.';elseif($lf&&($E=get_password())!==null){restart_session();add_invalid_login();if($E===false)$i
.=($i?'<br>':'').sprintf('Master password expired. <a href="https://www.adminer.org/en/extension/"%s>Implement</a> the %s method to make it permanent.',target_blank(),'<code>permanentLogin()</code>');set_password(DRIVER,SERVER,$_GET["username"],null);unset_permanent($zi);}}if(!$_COOKIE[$qk]&&$_GET[$qk]&&ini_bool("session.use_only_cookies"))$i='Session support must be enabled.';$gi=session_get_cookie_params();cookie("adminer_key",($_COOKIE["adminer_key"]?:rand_string()),$gi["lifetime"]);if(!is_string($_SESSION["token"]))$_SESSION["token"]=rand_string();page_header('Login',$i,null);echo"<form method='post'>\n","<div>";if($_SERVER["HTTP_SEC_FETCH_SITE"]=="same-origin"&&hidden_fields($_POST,["auth","token"]))echo"<p class='message'>".'The action will be performed after successful login with the same credentials.'."\n";echo
input_token(),"</div>\n";adminer()->loginForm();echo"</form>\n";page_footer("auth");exit;}if(isset($_GET["username"])&&!class_exists('Adminer\Db')){unset($_SESSION["pwds"][DRIVER]);unset_permanent($zi);page_header('No extension',sprintf('None of the supported PHP extensions (%s) are available.',implode(", ",Driver::$extensions)),false);page_footer("auth");exit;}$e='';if(isset($_GET["username"])&&is_string(get_password())){check_invalid_login($zi);$Pb=adminer()->credentials();$e=Driver::connect($Pb[0],$Pb[1],$Pb[2]);if(is_object($e)){Db::$instance=$e;Driver::$instance=new
Driver($e);if($e->flavor)save_settings(["vendor-".DRIVER."-".SERVER=>get_driver(DRIVER)]);}}$dg=null;if(!is_object($e)||($dg=adminer()->login($_GET["username"],get_password()))!==true){$i=(is_string($e)?nl_br(h($e)):(is_string($dg)?$dg:'Invalid credentials.')).(preg_match('~^ | $~',get_password())?'<br>'.'There is a space in the entered password, which might be the cause.':'');auth_error($i,$zi);}if($_POST["logout"]&&$_SESSION["token"]&&!verify_token()){page_header('Logout','Invalid CSRF token. Submit the form again.');page_footer("db");exit;}if(!is_string($_SESSION["token"]))$_SESSION["token"]=rand_string();stop_session(true);$i='';if($_POST){if(!verify_token()){header("HTTP/1.1 403 Forbidden");$i='Invalid CSRF token. Submit the form again.'.' '.'If you did not send this request from Adminer, close this page.';}}elseif($_SERVER["REQUEST_METHOD"]=="POST"){header("HTTP/1.1 413 Content Too Large");$i=sprintf('The POST data is too large. Reduce the data or increase the %s configuration directive.',"<b>post_max_size</b>");if(isset($_GET["sql"]))$i
.=' '.'You can upload a large SQL file via FTP and import it from the server.';}function
print_select_result($H,$Bb=null,array$Rh=[],&$x=0,&$Lc=false){$Zf=[];$u=[];$d=[];$U=[];$Qi=[];$Pc=[];$cm=[];$I=[];$Mg=$Lc;$Lc=false;for($q=0;(!$x||$q<$x)&&is_array($J=$H->fetch_row());$q++){if(!$q){echo"<div class='scrollable'>\n","<table class='nowrap odds'".($Mg?on('click','tableClick').on('dblclick','tableClick').on('keydown','editingKeydown'):"").">\n","<thead><tr>";for($wf=0;$wf<count($J);$wf++){$j=$H->fetch_field();$A=$j->name;$S=(isset($j->table)?$j->table:"");$Qh=(isset($j->orgtable)?$j->orgtable:"");$Ph=(isset($j->orgname)?$j->orgname:$A);$bm=driver()->typeName($j);if($Rh&&JUSH=="sql")$Zf[$wf]=($A=="table"?"table=":($A=="possible_keys"?"indexes=":null));elseif($Qh!=""){$pa=($S!=""?$S:$Qh);if($S!="")$I[$S]=$Qh;if(!isset($u[$pa])){if(!isset($Qi[$Qh])){$Qi[$Qh]=[];foreach(indexes($Qh,$Bb)as$t){if($t["type"]=="PRIMARY"){$Qi[$Qh]=array_flip($t["columns"]);break;}}}$U[$pa]=$Qh;$u[$pa]=$Qi[$Qh];$d[$pa]=$Qi[$Qh];}if(isset($d[$pa][$Ph])){unset($d[$pa][$Ph]);$u[$pa][$Ph]=$wf;$Zf[$wf]=$pa;}elseif($Mg&&isset($j->orgname)&&$j->db==DB&&!is_blob(["type"=>$bm]))$Pc[$wf]=[$pa,$Ph,preg_match('~text|json|lob~',$bm)];}$cm[$wf]=$bm;echo"<th title='".h(trim(($Qh!=""?"$Qh.$Ph":($j->name!=$Ph?$Ph:""))." ".$bm))."'>".h($A).($Rh?doc_link(['sql'=>"explain-output.html#explain_".strtolower($A),'mariadb'=>"explain/#the-columns-in-explain-select",]):"");}foreach($Pc
as$wf=>$Za){if($d[$Za[0]])unset($Pc[$wf]);}echo"<tbody>\n";}$Ne=[];foreach($u
as$pa=>$t){if($t&&!$d[$pa]){$s="";foreach($t
as$pb=>$wf){if($J[$wf]===null){$s=null;break;}$s
.="&where[".url_escape(bracket_escape($pb))."]=".url_escape($J[$wf]);}$Ne[$pa]=$s;}}echo"<tr>";foreach($J
as$v=>$X){$y="";if(isset($Zf[$v])){if($Rh&&JUSH=="sql"){$S=$J[array_search("table=",$Zf)];$y=ME.$Zf[$v].url_escape($Rh[$S]!=""?$Rh[$S]:$S);}elseif(idx($Ne,$Zf[$v])!==null)$y=ME."edit=".url_escape($U[$Zf[$v]]).$Ne[$Zf[$v]];}$Ie=select_value($X,$y,['type'=>(preg_match('~binary~',$cm[$v])?'blob':$cm[$v])],null);$b="";$Za=idx($Pc,$v);if($Za&&idx($Ne,$Za[0])!==null&&is_utf8($X)){$Lc=true;$b=" data-name='".h("val[".bracket_escape($U[$Za[0]])."][".bracket_escape(substr($Ne[$Za[0]],1))."][".bracket_escape($Za[1])."]")."' data-text='".($Za[2]?1:0)."'".(html_entity_decode(strip_tags($Ie),ENT_QUOTES,"UTF-8")!==$X?" data-value='".h($X)."'":"");}echo"<td".(preg_match(number_type(),$cm[$v])?" class='number'":"")."$b>$Ie";}}$x=$q;echo($q?"</table>\n</div>":"<p class='message'>".'No rows.')."\n";return$I;}function
textarea($A,$Y,$K=10,$tb=80,$zf=JUSH,$dd=0,$If=""){echo"<textarea name='".h($A)."' rows='$K' cols='$tb' class='sqlarea jush-".h($zf)."' spellcheck='false' wrap='off'".($dd?" data-error-line='$dd'":"").($If?" aria-labelledby='$If'":"").">\n";if(is_array($Y)){foreach($Y
as$X)echo
h($X[0])."\n\n\n";}else
echo
h($Y);echo"</textarea>";}function
select_input($b,array$B,$Y="",$_i=""){if($B&&$Y!=""&&!isset($B[$Y]))$B=[$Y=>$Y]+$B;$tl=($B?"select":"input");return"<$tl$b".($B?"><option value=''>$_i".optionlist($B,$Y,true)."</select>":" size='10' value='".h($Y)."' placeholder='$_i'>");}function
json_row($v,$X=null,$gd=true){static$Kd=true;if($Kd)echo"{";if($v!=""){echo($Kd?"":",")."\n\t\"".addcslashes($v,"\r\n\t\"\\/").'": '.($X!==null?($gd?'"'.addcslashes($X,"\r\n\"\\/").'"':$X):'null');$Kd=false;}else{echo"\n}\n";$Kd=true;}}function
flat_collations(){$sb=collations();return(is_array(reset($sb))?call_user_func_array('array_merge',array_values($sb)):$sb);}function
edit_type($v,array$j,array$sb,array$Rd=[],array$wd=[]){$V=(string)$j["type"];echo"<td><select name='".h($v)."[type]' class='type' aria-labelledby='label-type'".on_help_value().">";if($V&&!array_key_exists($V,driver()->types())&&!isset($Rd[$V])&&!in_array($V,$wd))$wd[]=$V;$Tk=driver()->structuredTypes();if($Rd)$Tk['Foreign keys']=$Rd;echo
optionlist(array_merge($wd,$Tk),$V),"</select><td>","<input name='".h($v)."[length]' value='".h($j["length"])."' size='3'".(!$j["length"]&&preg_match('~var(char|binary)$~',$V)?" class='required'":"")." aria-labelledby='label-length'>","<td class='options'>",($sb?"<input list='collations' name='".h($v)."[collation]'".option_types($V,'('.text_type().')$')." value='".h($j["collation"])."' placeholder='(".'collation'.")'>":''),(driver()->unsigned?"<select name='".h($v)."[unsigned]'".option_types($V,'^$|'.number_type()).'><option>'.optionlist(driver()->unsigned,$j["unsigned"]).'</select>':''),(isset($j['on_update'])?"<select name='".h($v)."[on_update]'".option_types($V,'timestamp|datetime').'>'.optionlist([""=>"(".'ON UPDATE'.")","CURRENT_TIMESTAMP"],(preg_match('~^CURRENT_TIMESTAMP~i',$j["on_update"])?"CURRENT_TIMESTAMP":$j["on_update"])).'</select>':''),($Rd?"<select name='".h($v)."[on_delete]'".option_types($V,'`')."><option value=''>(".'ON DELETE'.")".optionlist(explode("|",driver()->onActions),$j["on_delete"])."</select>":"");}function
option_types($V,$cm){return" data-types='".h($cm)."'".(preg_match("~$cm~",$V)?"":" class='hidden'");}function
process_length($w){if(JUSH=="mssql"&&preg_match('~^\s*\(?\s*max\s*\)?\s*$~i',$w))return"(max)";if(JUSH=="oracle"&&preg_match('~^\s*\(?\s*(\d+)\s+(CHAR|BYTE)\s*\)?\s*$~i',$w,$_))return"($_[1] ".strtoupper($_[2]).")";if(JUSH=="oracle"&&preg_match('~^\s*\(?\s*\*\s*,\s*(-?\d+)\s*\)?\s*$~',$w,$_))return"(*,$_[1])";$ad=driver()->enumLength;return(preg_match("~^\\s*\\(?\\s*$ad(?:\\s*,\\s*$ad)*+\\s*\\)?\\s*\$~",$w)&&preg_match_all("~$ad~",$w,$hg)?"(".implode(",",$hg[0]).")":preg_replace('~^[0-9].*~','(\0)',preg_replace('~[^-0-9,+()[\]]~','',$w)));}function
process_in($X){$X=preg_replace('~^\s*\(\s*(.*?)\s*\)\s*$~s','\1',$X);$hj="'(?:[^']|'')*+'";$vf=(preg_match("~^\\s*$hj(?:\\s*,\\s*$hj)*+\\s*\$~",$X)&&preg_match_all("~$hj~",$X,$hg)?array_map('Adminer\idf_unescape',$hg[0]):array_map('trim',explode(",",$X)));return"(".implode(", ",array_map('Adminer\q',$vf)).")";}function
process_between($X){$hj="('(?:[^']|'')*+')";$jj=(preg_match("~^\\s*$hj\\s+AND\\s+$hj\\s*\$~i",$X,$_)?[idf_unescape($_[1]),idf_unescape($_[2])]:preg_split('~\s+AND\s+~i',trim($X)));return(count($jj)==2?q($jj[0])." AND ".q($jj[1]):"NULL AND NULL");}function
process_type(array$j,$qb="COLLATE"){return" ".(is_user_type($j["type"])?idf_escape($j["type"]):$j["type"]).process_length($j["length"]).(preg_match(number_type(),$j["type"])&&in_array($j["unsigned"],driver()->unsigned)?" $j[unsigned]":"").(preg_match('~'.text_type().'~',$j["type"])&&$j["collation"]?" $qb ".(JUSH=="mssql"&&preg_match('~^\w+$~',$j["collation"])?$j["collation"]:q($j["collation"])):"");}function
process_field(array$j,array$Zl){return[idf_escape(trim($j["field"])),process_type($Zl),($j["null"]?" NULL":" NOT NULL"),default_value($j),(preg_match('~timestamp|datetime~',$j["type"])&&$j["on_update"]?" ON UPDATE $j[on_update]".process_length($j["length"]):(preg_match('~'.geometry_type().'~',$j["type"])&&$j["srid"]!=""?" SRID ".number($j["srid"]):"")),(support("comment")&&$j["comment"]!=""?" COMMENT ".q($j["comment"]):""),($j["auto_increment"]?auto_increment():null),];}function
default_value(array$j){if($j["default"]===null)return"";$h=str_replace("\r","",$j["default"]);$ce=$j["generated"];$R=!preg_match('~]$~',$j["length"])&&(preg_match('~char|binary|text|clob|json|enum|set|String~',$j["type"])||driver()->enumLength($j));$hi=(JUSH=="sqlite"||(JUSH=="sql"&&$j["default_sql"]&&!preg_match("~^(current_timestamp(\\(\\d*\\))?|[bx]'[\\da-f]*')$~i",$h)));return(in_array($ce,driver()->generated)?(JUSH=="mssql"?" AS ($h)".($ce=="VIRTUAL"?"":" $ce"):" GENERATED ALWAYS AS ($h) $ce"):(preg_match('~^GENERATED ~i',$h)?" $h":" DEFAULT ".(!$j["default_sql"]&&($R||preg_match('~^(?![a-z])~i',$h))?(JUSH=="sql"&&preg_match('~text|json~',$j["type"])?"(".q($h).")":q($h)):($hi?"($h)":$h))));}function
edit_fields(array$k,array$sb,$V="TABLE",array$Rd=[]){$k=array_values($k);$gc=(($_POST?$_POST["defaults"]:get_setting("defaults"))?"":" class='hidden'");$xb=(($_POST?$_POST["comments"]:get_setting("comments"))?"":" class='hidden'");echo"<thead><tr>\n",($V=="PROCEDURE"?"<td>":""),"<th id='label-name'>".($V=="TABLE"?'Column name':'Parameter name'),"<th id='label-type'>".'Type'."<textarea id='enum-edit' rows='4' cols='12' wrap='off' hidden></textarea>".script("qs('#enum-edit').onblur = editingLengthBlur;"),"<th id='label-length'>".'Length',"<th>".'Options';if($V!="TABLE"&&support("routine_default"))echo"<th id='label-default'>".'Default value';if($V=="TABLE")echo"<th id='label-null'>NULL\n","<th><input type='radio' name='auto_increment_col' value=''><abbr id='label-ai' title='".'Auto Increment'."'>A_I</abbr>",doc_link(['sql'=>"example-auto-increment.html",'mariadb'=>"auto_increment/",]),"<th id='label-default'$gc>".'Default value',(support("comment")?"<th id='label-comment'$xb>".'Comment':"");$Mf=!support("move_col");echo"<td>".icon("plus","add[".($Mf?count($k):0)."]","+",'Add next',($Mf?on('click','editingAddLastRow'):"")),"<tbody".on('click','editingClick').on('input','editingInput').on('keydown','editingKeydown').">\n";foreach($k
as$q=>$j){$q++;$Sh=$j[($_POST?"orig":"field")];$uc=(isset($_POST["add"][$q-1])||(isset($j["field"])&&!idx($_POST["drop_col"],$q)))&&(support("drop_col")||$Sh=="");echo"<tr".($uc?"":" hidden").">\n",($V=="PROCEDURE"?"<td>".html_select("fields[$q][inout]",explode("|",driver()->inout),$j["inout"]):"")."<th>",(support("move_col")?icon("move","","↕",'Move')." ":"");if($uc)echo"<input name='fields[$q][field]' value='".h($j["field"])."' data-maxlength='64' autocapitalize='off' aria-labelledby='label-name'".(isset($_POST["add"][$q-1])?" autofocus":"").">";echo
input_hidden("fields[$q][orig]",$Sh);edit_type("fields[$q]",$j,$sb,$Rd);if($V!="TABLE"&&support("routine_default"))echo"<td><input name='fields[$q][default]' value='".h($j["default"])."' aria-labelledby='label-default'>";if($V=="TABLE"){echo(JUSH=="sql"&&min_version(8,99)?"<input type='number' name='fields[$q][srid]'".option_types((string)$j["type"],geometry_type())." value='".h($j["srid"])."' min='0' placeholder='(SRID)' title='SRID'>":""),"<td><label class='block'>".checkbox("fields[$q][null]",1,$j["null"],"","","","label-null")."</label>","<td><label class='block'><input type='radio' name='auto_increment_col' value='$q'".($j["auto_increment"]?" checked":"")." aria-labelledby='label-ai'></label>","<td$gc>".html_select("fields[$q][generated]",array_merge(["","DEFAULT","DEFAULT SQL"],driver()->generated),$j["generated"],"","label-default")." ";$b=" name='fields[$q][default]' aria-labelledby='label-default'";$Y=h($j["default"]);echo(preg_match('~\n~',$j["default"])?"<textarea$b rows='2' cols='30' style='vertical-align: bottom;'>\n$Y</textarea>":"<input$b value='$Y'>");if(support("comment")){$b=" name='fields[$q][comment]' data-maxlength='".(min_version(5.5)?1024:255)."' aria-labelledby='label-comment'";echo"<td$xb>".adminer()->commentInput('COLUMN',$b,$j["comment"]);}}echo"<td>",(support("move_col")?icon("plus","add[$q]","+",'Add next')." ":""),($Sh==""||support("drop_col")?icon("cross","drop_col[$q]","x",'Remove'):"");}}function
process_fields(array&$k){if($_POST["add"]){$k=array_values($k);array_splice($k,key($_POST["add"]),0,[[]]);}return$_POST["add"]||$_POST["drop_col"];}function
drop_create($Gc,$Mb,$Hc,$zl,$Ic,$z,$Bg,$_g,$Ag,$zh,$eh){if($_POST["drop"])query_redirect($Gc,$z,$Bg);elseif($zh=="")query_redirect($Mb,$z,$Ag);elseif(support("transaction_ddl")){driver()->begin();queries_redirect($z,$_g,queries($Gc)&&queries($Mb)&&driver()->commit());driver()->rollback();}elseif($zh!=$eh){$Ob=queries($Mb);queries_redirect($z,$_g,$Ob&&queries($Gc));if($Ob&&$Hc)queries($Hc);}else
queries_redirect($z,$_g,queries($zl)&&queries($Ic)&&queries($Gc)&&queries($Mb));}function
create_trigger($Bh,array$J){$Fl=" $J[Timing] $J[Event]".(preg_match('~ OF~',$J["Event"])?" $J[Of]":"");return"CREATE TRIGGER ".idf_escape($J["Trigger"]).(JUSH=="mssql"?$Bh.$Fl:$Fl.$Bh).preg_replace('~[\s;]+$~',''," $J[Type]\n$J[Statement]").";";}function
q_dollar($R){$mc='$$';while(strpos($R.$mc,$mc)!=strlen($R))$mc='$_'.substr($mc,1);return$mc.$R.$mc;}function
routine_collate($rb){static$eb=[];if($rb&&!$eb){foreach(collations()as$db=>$Em){foreach((array)$Em
as$X)$eb[$X]=$db;}}return($eb[$rb]?"CHARACTER SET ".q($eb[$rb])." ":"")."COLLATE";}function
create_routine($Hj,array$J){$O=[];$k=$J["fields"];ksort($k);foreach($k
as$j){if($j["field"]!=""){$df=(preg_match("~^(".driver()->inout.")\$~",$j["inout"])?$j["inout"]:"");$h=(support("routine_default")&&$j["default"]!=""?(JUSH=="mssql"?" = ":" DEFAULT ").$j["default"]:"");$O[]="\n  ".(JUSH=="mssql"?"@$j[field]".process_type($j).$h.($df?" $df":""):($df?"$df ":"").idf_escape($j["field"]).process_type($j,routine_collate($j["collation"])).$h);}}$jc="";$B=[];foreach(routine_options($Hj)as$v=>$Fm){$Y=idx($J["options"],$v,"");if($v=="DEFINER")$jc=($Y?" $v=".implode("@",array_map('Adminer\q',explode("@",$Y,2))):"");elseif(!$Fm){if($Y!="")$B[]="$v ".q($Y);}elseif($Y!=reset($Fm)&&in_array($Y,$Fm))$B[]=$Y;}$Kf=$J["language"];$kc=preg_replace('~[\s;]+$~','',$J["definition"]);$Cc=(JUSH=="pgsql"||($Kf&&$Kf!="sql"));$fi=($O?implode(",",$O)."\n":"");return"CREATE$jc $Hj ".table(trim($J["name"])).(JUSH=="mssql"&&$Hj=="PROCEDURE"?rtrim($fi):" ($fi)").($Hj=="FUNCTION"?"\nRETURNS".process_type($J["returns"],routine_collate($J["returns"]["collation"])):"").($Kf?" LANGUAGE $Kf":"").($B?"\n".implode(" ",$B):"").($Cc?" AS ".q_dollar("\n".trim($kc)."\n"):(JUSH=="mssql"?"\nAS":"")."\n$kc;");}function
remove_definer($G){$jc=implode("@",array_map('Adminer\idf_escape',explode("@",logged_user(),2)));return
preg_replace('(^([A-Z =]+) DEFINER='.preg_quote($jc).')','\1',$G);}function
object_name($V,$S,array$d){return
str_replace(["{table}","{columns}"],[$S,implode("_",$d)],adminer()->namePattern($V));}function
format_foreign_key(array$m,$A=""){$g=$m["db"];$lh=$m["ns"];return($A!=""?" CONSTRAINT ".idf_escape($A):"")." FOREIGN KEY (".implode(", ",array_map('Adminer\idf_escape',$m["source"])).") REFERENCES ".($g!=""&&$g!=$_GET["db"]?idf_escape($g).".":"").($lh!=""&&$lh!=$_GET["ns"]?idf_escape($lh).".":"").idf_escape($m["table"])." (".implode(", ",array_map('Adminer\idf_escape',$m["target"])).")".(preg_match("~^(".driver()->onActions.")\$~",$m["on_delete"])?" ON DELETE $m[on_delete]":"").(preg_match("~^(".driver()->onActions.")\$~",$m["on_update"])?" ON UPDATE $m[on_update]":"").($m["deferrable"]?" $m[deferrable]":"");}function
tar_file($l,$Kl){$I=pack("a100a8a8a8a12a12",$l,644,0,0,decoct($Kl->size),decoct(time()));$jb=8*32;for($q=0;$q<strlen($I);$q++)$jb+=ord($I[$q]);$I
.=sprintf("%06o\0 ",$jb);echo$I,str_repeat("\0",512-strlen($I));$Kl->send();echo
str_repeat("\0",511-($Kl->size+511)%512);}function
doc_version(){$nk=connection()->server_info;if(JUSH=='oracle'){preg_match('~(?:.* |^)(\d+)\.\d+\.\d+\.\d+\.\d+~s',$nk,$_);return($_[1]>=18?$_[1]:"19");}$sj=(JUSH=='sql'||connection()->flavor=='cockroach'?'~^\d+\.\d+~':'~^\d\.?\d~');$Im=(preg_match($sj,$nk,$_)?$_[0]:"");if(JUSH=='mssql')return($Im>=15?"sql-server-ver$Im":($Im==12?"azuresqldb-current":"sql-server-2017"));return$Im;}function
doc_link(array$vi,$_l="📖"){$Im=doc_version();$sm=['sql'=>"https://dev.mysql.com/doc/refman/$Im/en/",'sqlite'=>"https://www.sqlite.org/",'pgsql'=>"https://www.postgresql.org/docs/".(connection()->flavor=='cockroach'?"current":$Im)."/",'mssql'=>"https://learn.microsoft.com/en-us/sql/",'oracle'=>"https://docs.oracle.com/en/database/oracle/oracle-database/$Im/",];if(connection()->flavor=='maria'){$sm['sql']="https://mariadb.com/kb/en/";$vi['sql']=($vi['mariadb']?:str_replace(".html","/",$vi['sql']));}if(connection()->flavor=='cockroach'&&$vi['cockroach']){$sm['pgsql']="https://docs.cockroachlabs.com/docs/v$Im/";$vi['pgsql']=$vi['cockroach'];}return($vi[JUSH]?" <a href='".h($sm[JUSH].$vi[JUSH].(JUSH=='mssql'?"?view=$Im":""))."'".target_blank()." class='doc' title='".'Documentation'."'>$_l</a>":"");}function
db_size($g){if(!connection()->select_db($g))return"?";$I=0;foreach(table_status()as$T)$I+=$T["Data_length"]+$T["Index_length"];return
adminer()->formatSizeValue($I);}function
set_utf8mb4($Mb){static$O=false;if(!$O&&preg_match('~\butf8mb4~i',$Mb)){$O=true;echo"SET NAMES ".charset(connection()).";\n\n";}}if(DB==""&&isset($_GET["ns"]))redirect(remove_from_uri('ns'),null,301);if(!(DB!=""?connection()->select_db(DB):isset($_GET["sql"])||isset($_GET["dump"])||isset($_GET["database"])||isset($_GET["processlist"])||isset($_GET["privileges"])||isset($_GET["user"])||isset($_GET["variables"])||$_GET["script"]=="connect")){if(DB!=""||$_GET["refresh"]){restart_session();set_session("dbs",null);}if(DB!="")page_header('Database'.": ".h(DB),adminer()->error(),true,"","db");else{if(!isset($_GET["db"])&&support("single_db")){$f=adminer()->databases();if($f)redirect(ME."db=".url_escape($f[0]));}if($_POST["db"]&&!$i)queries_redirect(substr(ME,0,-1),'Databases have been dropped.',drop_databases($_POST["db"]));page_header('Select database',$i,false);echo"<p class='links'>\n";foreach(['database'=>'Create database','privileges'=>'Privileges','processlist'=>'Process list','variables'=>'Variables','status'=>'Status',]as$v=>$X){if(support($v))echo"<a href='".h(ME)."$v='>$X</a>\n";}echo"<p>".sprintf('%s version: %s through PHP extension %s',get_driver(DRIVER),"<b>".h(connection()->server_info)."</b>","<b>".connection()->extension."</b>")."\n","<p>".sprintf('Logged in as: %s',"<b>".h(logged_user())."</b>")."\n";$f=adminer()->databases();$Id=$_GET["filter"];if($Id!=""){foreach($f
as$v=>$g){if(stripos($g,$Id)===false)unset($f[$v]);}}if($f){$Tj=support("scheme");echo"<form method='post'>\n","<table class='checkable odds'".on('click','tableClick').on('dblclick','tableClick').">\n","<thead><tr>".(support("database")?"<td class='hover'>":"")."<th".(JUSH!='mssql'?" aria-sort='ascending'":"").">".'Database'.(get_session("dbs")!==null?" - <a href='".h(ME)."refresh=1'>".'Refresh'."</a>":"")."<th>".'Collation'."<th>".'Tables'."<th>".'Size'." - <a href='".h(ME)."dbsize=1'".on('click','ajaxSetHtml',ME."script=connect").">".'Compute'."</a>"."<tbody>\n";$f=($_GET["dbsize"]?count_tables($f):array_flip($f));$q=0;foreach($f
as$g=>$U){$Gj=h(preg_replace('~&db=[^&]*~','',ME))."db=".url_escape($g);$r="db-".($q++);echo"<tr>".(support("database")?"<td class='hover'>".checkbox("db[]",$g,in_array($g,(array)$_POST["db"]),"","","",$r):""),"<th><a href='$Gj' id='$r'>".h($g)."</a>";$rb=h(db_collation($g,[]));echo"<td>".(support("database")?"<a href='$Gj".($Tj?"&amp;ns=":"")."&amp;database=' title='".'Alter database'."'>$rb</a>":$rb),"<td align='right'><a href='$Gj&amp;schema=' id='tables-".h($g)."' title='".'Database schema'."'>".($_GET["dbsize"]?format_number($U):"?")."</a>","<td align='right' id='size-".h($g)."'>".($_GET["dbsize"]?db_size($g):"?"),"\n";}echo"</table>\n",(support("database")?"<div class='footer'><div>\n"."<fieldset><legend>".'Selected'." <span id='selected'></span></legend><div>\n"."<input type='hidden' name='all' value=''".on('click','countDbs').">\n"."<input type='submit' name='drop' value='".'Drop'."'".confirm().">\n"."</div></fieldset>\n"."</div></div>\n":""),input_token(),"</form>\n",script("tableCheck();");}$ja=adminer();$Di=($ja
instanceof
Plugins?$ja->plugins:[]);$Fc=($ja
instanceof
Plugins?$ja->drivers:[]);$rc=design_checksums();if($Di||$Fc||$rc){$kb=($ja
instanceof
Plugins?$ja->checksums():[]);$sh=Plugins::officialChecksums();$nm=function($rm){return" (<a href='$rm'".target_blank()." class='update'>".VERSION."</a>)";};$Ci=function($Ed)use($kb,$sh,$nm){return($kb[$Ed]&&$sh[$Ed]&&$kb[$Ed]!==$sh[$Ed]?$nm("https://www.adminer.org/plugins/?version=".VERSION):"");};echo"<div class='plugins'>\n","<h3>".'Loaded plugins'."</h3>\n<ul>\n";foreach($Di
as$Ai){$qj=new
\ReflectionObject($Ai);$oc=Plugins::describe($Ai);echo"<li><b>".h(Plugins::pluginName($Ai))."</b>".($oc!=""?": $oc":"").$Ci(basename((string)$qj->getFileName(),'.php'))."\n";}foreach($Fc
as$r=>$A)echo"<li><b>".h($r)."</b>: ".h($A).$Ci(basename((string)$ja->driverFiles[$r],'.php'))."\n";if($rc){$uh=official_design_checksums();foreach($rc
as$l=>$qc){list($A,$jb)=$qc;$th=$uh["$A/$l"];echo"<li><b>".h($l)."</b>".h($A?": $A":"").($th&&$th!==$jb?$nm("https://www.adminer.org/?version=".VERSION."#extras"):"")."\n";}}echo"</ul>\n";adminer()->pluginsLinks();echo"</div>\n";}}page_footer("db");exit;}adminer()->afterConnect();class
TmpFile{private$handler;var$size=0;function
__construct(){$this->handler=tmpfile();}function
write($Fb){$this->size+=strlen($Fb);fwrite($this->handler,$Fb);}function
send(){fseek($this->handler,0);fpassthru($this->handler);fclose($this->handler);}}if($_GET["select"]!=""&&($_POST["edit"]||$_POST["clone"])&&!$_POST["save"])$_GET["edit"]=$_GET["select"];if(isset($_GET["callf"]))$_GET["call"]=$_GET["callf"];if(isset($_GET["function"]))$_GET["procedure"]=$_GET["function"];if(isset($_GET["download"])){$a=$_GET["download"];$k=fields($a);header("Content-Type: application/octet-stream");$Fm=array_merge((array)$_GET["where"],(array)$_GET["val"]);header("Content-Disposition: attachment; filename=".friendly_url("$a-".implode("_",$Fm)).".".friendly_url($_GET["field"]));$M=[idf_escape($_GET["field"])];$H=driver()->select($a,$M,[where($_GET,$k)],$M);$J=($H?$H->fetch_row():[]);echo
driver()->value($J[0],$k[$_GET["field"]]);exit;}elseif(isset($_GET["table"])){$a=$_GET["table"];$k=fields($a);if(!$k)$i=adminer()->error();$T=table_status1($a);$A=adminer()->tableName($T);$i=$i?:h($T["Error"]);page_header(($k&&is_view($T)?$T['Engine']=='materialized view'?'Materialized view':'View':'Table').": ".($A!=""?$A:h($a)),$i,[],"",(!$k&&driver()->primary==""),($k?doc_link([JUSH=>driver()->tableHelp($a,is_view($T))]):""));$Fj=[];foreach($k
as$v=>$j)$Fj+=$j["privileges"];adminer()->selectLinks($T,(isset($Fj["insert"])||!support("table")?"":null));$wb=$T["Comment"];if($wb!="")echo"<p class='nowrap'>".'Comment'.": ".adminer()->commentValue('TABLE',$wb)."\n";if($k)adminer()->tableStructurePrint($k,$T);function
tables_links(array$U){echo"<ul>\n";foreach($U
as$J){$y=preg_replace('~&ns=[^&]*~',"&ns=".url_escape($J["ns"]),ME);echo"<li><a href='".h($y."table=".url_escape($J["table"]))."'>".($J["ns"]!=$_GET["ns"]?"<b>".h($J["ns"])."</b>.":"").h($J["table"])."</a>";}echo"</ul>\n";}$bf=driver()->inheritsFrom($a);if($bf){echo"<h3>".'Inherits from'."</h3>\n";tables_links($bf);}if(support("indexes")&&driver()->supportsIndex($T)){echo"<div>\n","<h3 id='indexes'>".'Indexes'."</h3>\n";$u=indexes($a);if($u)adminer()->tableIndexesPrint($u,$T);if(driver()->supportsAlterIndex($T))echo'<p class="links hover"><a href="'.h(ME).'indexes='.url_escape($a).'">'.'Alter indexes'."</a>\n";echo"</div>\n";}if(!is_view($T)&&driver()->supportsAlterTable($T)){if(fk_support($T)){echo"<div>\n","<h3 id='foreign-keys'>".'Foreign keys'."</h3>\n";$Rd=foreign_keys($a);$ua=function_exists('Adminer\alter_table');if($Rd){echo"<table>\n","<thead><tr><th>".'Source'."<th>".'Target'."<th>".'ON DELETE'."<th>".'ON UPDATE'.($ua?"<td class='hover'>":"")."<tbody>\n";$q=0;foreach($Rd
as$A=>$m){$r="fk-".($q++);echo"<tr".(!is_int($A)?" title='".h($A)."'":"").">","<th id='$r'><i>".implode("</i>, <i>",array_map('Adminer\h',$m["source"]))."</i>";$y=($m["db"]!=""?preg_replace('~&db=[^&]*~',"&db=".url_escape($m["db"]),ME):($m["ns"]!=""?preg_replace('~&ns=[^&]*~',"&ns=".url_escape($m["ns"]),ME):ME));echo"<td><a href='".h($y."table=".url_escape($m["table"]))."'>".($m["db"]!=""&&$m["db"]!=DB?"<b>".h($m["db"])."</b>.":"").($m["ns"]!=""&&$m["ns"]!=$_GET["ns"]?"<b>".h($m["ns"])."</b>.":"").h($m["table"])."</a>","(<i>".implode("</i>, <i>",array_map('Adminer\h',$m["target"]))."</i>)","<td>".h($m["on_delete"]),"<td>".h($m["on_update"]),($ua?'<td class="hover"><a href="'.h(ME.'foreign='.url_escape($a).'&name='.url_escape($A)).'"'." id='$r-alter' aria-labelledby='$r-alter $r'>".'Alter'.'</a>':''),"\n";}echo"</table>\n";}echo($ua?'<p class="links hover"><a href="'.h(ME).'foreign='.url_escape($a).'">'.'Create foreign key'."</a>\n":''),"</div>\n";}if(support("check")){echo"<div>\n","<h3 id='checks'>".'Checks'."</h3>\n";$gb=driver()->checkConstraints($a);if($gb){echo"<table>\n";$q=0;foreach($gb
as$v=>$X){$r="check-".($q++);echo"<tr".($v!=$X?" title='".h($v)."'":"").">","<td id='$r'><code class='sql jush-".JUSH."'>".shorten_utf8(preg_replace('~\s+~',' ',ltrim($X)),80,"</code>"),"<td class='hover'><a href='".h(ME.'check='.url_escape($a).'&name='.url_escape($v))."' id='$r-alter' aria-labelledby='$r-alter $r'>".'Alter'."</a>","\n";}echo"</table>\n";}echo'<p class="links hover"><a href="'.h(ME).'check='.url_escape($a).'">'.'Create check'."</a>\n","</div>\n";}}if(support(is_view($T)?"view_trigger":"trigger")&&driver()->supportsAlterTable($T)){echo"<div>\n","<h3 id='triggers'>".'Triggers'."</h3>\n";$Wl=triggers($a);if($Wl){echo"<table>\n";$q=0;foreach($Wl
as$v=>$X){$r="trigger-".($q++);echo"<tr valign='top'><td>".h($X[0])."<td>".h($X[1])."<th id='$r'>".h($v)."<td class='hover'><a href='".h(ME.'trigger='.url_escape($a).'&name='.url_escape($v))."' id='$r-alter' aria-labelledby='$r-alter $r'>".'Alter'."</a>";$Hj=$X[2];if($Hj){$Jj=preg_replace('~&ns=[^&]*~',"&ns=".url_escape($Hj["ns"]),ME).'function='.url_escape($Hj["function"]).'&name='.url_escape($Hj["name"]);echo", <a href='".h($Jj)."' title='".h($Hj["name"])."' id='$r-function' aria-labelledby='$r-function $r'>".'Alter function'."</a>";}echo"\n";}echo"</table>\n";}echo'<p class="links hover"><a href="'.h(ME).'trigger='.url_escape($a).'">'.'Create trigger'."</a>\n","</div>\n";}$tk=driver()->shadowTables($a);if($tk){echo"<h3 id='shadow-tables'>".'Shadow tables'."</h3>\n";tables_links($tk);}$af=driver()->inheritedTables($a);if($af){echo"<h3 id='partitions'>".'Inherited by'."</h3>\n";$ji=driver()->partitionsInfo($a);if($ji)echo"<p><code class='sql jush-".JUSH."'>BY ".h("$ji[partition_by]($ji[partition])")."</code>\n";tables_links($af);}}elseif(isset($_GET["schema"])){page_header('Database schema',"",[],h(DB.($_GET["ns"]?".$_GET[ns]":"")));function
schema_column($S,array$pj,array&$d){if(!isset($d[$S])){$d[$S]=0;foreach((array)idx($pj,$S)as$A=>$rj){if($A!=$S)$d[$S]=max($d[$S],schema_column($A,$pj,$d)+1);}}return$d[$S];}function
type_class($V){foreach(['char'=>'text','date'=>'time|year','binary'=>'blob','enum'=>'set',]as$v=>$X){if(preg_match("~$v|$X~",$V))return" class='$v'";}}$kl=[];$ml=[];$ll=[];$Bd=[];$ca=($_GET["schema"]?:$_COOKIE["adminer_schema-".str_replace(".","_",DB)]);preg_match_all('~([^:]+):([-0-9.]+)x([-0-9.]+)(_|$)~',$ca,$hg,PREG_SET_ORDER);foreach($hg
as$q=>$_){$kl[$_[1]]=[(float)$_[2],(float)$_[3]];$ml[]="\n\t'".js_escape($_[1])."': [ $_[2], $_[3] ]";}$L=[];$pj=[];$Rd=[];$ra=driver()->allFields();$Ae=[];$nl=[];foreach(table_status('',true)as$S=>$T){if(!is_view($T)){if(adminer()->tableName($T)!=""&&!$T["dependent"])$nl[$S]=$T;else$Ae[$S]=true;}}foreach($nl
as$S=>$T){$F=0;$L[$S]["fields"]=[];foreach($ra[$S]as$j){$F+=1.25;$Bd[$S][$j["field"]]=$F;$L[$S]["fields"][$j["field"]]=$j;}foreach(adminer()->foreignKeys($S)as$X){if($X["db"]==""&&$X["ns"]==""&&!$Ae[$X["table"]]){$Rd[$S][]=$X;$pj[$X["table"]][$S]=[];}}}$d=[];$ge=[];$Um=[];$le=[];foreach(array_keys($L)as$A)schema_column($A,$pj,$d);arsort($d);foreach($d
as$A=>$c){$Ig=null;foreach((array)idx($Rd,$A)as$X){if($X["table"]!=$A&&$L[$X["table"]])$Ig=($Ig===null?$d[$X["table"]]:min($Ig,$d[$X["table"]]));}$d[$A]=max($c,(int)$Ig-1);}$pl=[];foreach($L
as$A=>$S){$c=$d[$A];$ge[$c][]=$A;$Cl=.75*strlen($A);foreach($S["fields"]as$j)$Cl=max($Cl,.65*strlen($j["field"]));$pl[$A]=ceil($Cl)+1;$Um[$c]=max(idx($Um,$c,0),$pl[$A]);}foreach($Rd
as$A=>$Em){foreach($Em
as$X){$ke=$d[$A]+(idx($d,$X["table"],$d[$A])>$d[$A]?1:0);$le[$ke]=idx($le,$ke,0)+1;}}ksort($ge);$ze=0;$Tm=0;$ub=0;$Oi=null;$il=[];foreach($ge
as$c=>$U){if($Oi!==null){$ub=round($ub+$Um[$Oi]+1.7+idx($le,$c,0)*.1,1);$C=[];foreach($U
as$A){$Yk=0;$Lb=0;$bh=array_keys((array)idx($pj,$A));foreach((array)idx($Rd,$A)as$X)$bh[]=$X["table"];foreach($bh
as$Ug){if($L[$Ug]&&$d[$Ug]<$c){$Yk+=$L[$Ug]["pos"][0];$Lb++;}}$C[$A]=($Lb?$Yk/$Lb:$ze);}asort($C);$U=array_keys($C);}$Nl=0;foreach($U
as$A){$F=1.25*count($L[$A]["fields"]);$L[$A]["pos"]=($kl[$A]?:[$Nl,$ub]);$il[$A]=$L[$A]["pos"][1];$Nl+=2.5+$F;$ze=max($ze,$L[$A]["pos"][0]+2.5+$F);$Tm=max($Tm,round($L[$A]["pos"][1]+$Um[$c],1));if(!$kl[$A])$ll[]="\n\t'".js_escape($A)."': [ ".$L[$A]["pos"][0].", ".$L[$A]["pos"][1]." ]";}$Oi=$c;}$Qf=[];$Ma=[];foreach($Rd
as$A=>$Em){foreach($Em
as$X){$vl=idx($il,$X["table"],$il[$A]);$Ck=$il[$A]+$Um[$d[$A]];$Ej=($vl-1>$Ck);$Of=($Ej?$Ck+1:min($il[$A],$vl)-1);$La=idx($Ma,(string)$Of,0);$Ma[(string)$Of]=$La+1;$Of=round($Ej?min($Of+$La*.1,$vl-1):$Of-$La*.1,1);while($Qf[(string)$Of])$Of-=.0001;$L[$A]["references"][$X["table"]][(string)$Of]=[$X["source"],$X["target"]];$pj[$X["table"]][$A][(string)$Of]=$X["target"];$Qf[(string)$Of]=true;}}echo'<div id="schema" style="height: ',$ze,'em; width: ',$Tm,'em;">
<script',nonce(),'>
const tablePos = {',implode(",",$ml)."\n",'};
const tablePosDefault = {',implode(",",$ll)."\n",'};
const em = qs(\'#schema\').offsetHeight / ',$ze,';
document.onmousemove = schemaMousemove;
document.onmouseup = event => schemaMouseup(event, \'',js_escape(DB),'\');
</script>
';foreach($L
as$A=>$S){echo"<div class='table'".on('mousedown','schemaMousedown')." style='top: ".$S["pos"][0]."em; left: ".$S["pos"][1]."em; width: ".$pl[$A]."em;'>",'<a href="'.h(ME).'table='.url_escape($A).'"><b>'.h($A)."</b></a>";foreach($S["fields"]as$j){$X='<span'.type_class($j["type"]).' title="'.h($j["type"].($j["length"]?"($j[length])":"").($j["null"]?" NULL":'')).'">'.h($j["field"]).'</span>';echo"<br>".($j["primary"]?"<i>$X</i>":$X);}foreach((array)$S["references"]as$wl=>$rj){foreach($rj
as$Of=>$mj){$Pf=$Of-$S["pos"][1];$Vk=($Pf>0?"left: 100%; width: calc($Pf"."em - 100%)":"left: $Pf"."em");$Tm=($Pf>0?"100%":(-$Pf)."em");$q=0;foreach($mj[0]as$Bk)echo"\n<div class='references' title='".h($wl)."' id='refs$Of-".($q++)."' style='$Vk"."; top: ".$Bd[$A][$Bk]."em; padding-top: .5em;'>"."<div style='border-top: 1px solid gray; width: $Tm;'></div></div>";}}foreach((array)$pj[$A]as$wl=>$rj){foreach($rj
as$Of=>$xl){$Pf=$Of-$S["pos"][1];$q=0;foreach($xl
as$ul)echo"\n<div class='references arrow' title='".h($wl)."' id='refd$Of-".($q++)."' style='left: $Pf"."em; top: ".$Bd[$A][$ul]."em;'>"."<div style='height: .5em; border-bottom: 1px solid gray; width: ".(-$Pf)."em;'></div>"."</div>";}}echo"\n</div>\n";}foreach($L
as$A=>$S){foreach((array)$S["references"]as$wl=>$rj){if($L[$wl]){foreach($rj
as$Of=>$mj){$Jg=$ze;$pg=-10;foreach($mj[0]as$v=>$Bk){$Fi=$S["pos"][0]+$Bd[$A][$Bk];$Gi=$L[$wl]["pos"][0]+$Bd[$wl][$mj[1][$v]];$Jg=min($Jg,$Fi,$Gi);$pg=max($pg,$Fi,$Gi);}echo"<div class='references' id='refl$Of' style='left: $Of"."em; top: $Jg"."em; padding: .5em 0;'><div style='border-right: 1px solid gray; margin-top: 1px; height: ".($pg-$Jg)."em;'></div></div>\n";}}}}echo'</div>
<p class="links"><a href="',h(ME."schema=".url_escape($ca)),'" id="schema-link">Permanent link</a>
';}elseif(isset($_GET["dump"])){$a=$_GET["dump"];if($_POST&&!$i){$h=["auto_increment"=>''];foreach(["type","routine","event","trigger"]as$al){if(support($al))$h[$al."s"]='';}save_settings(array_intersect_key($_POST+$h,array_flip(["output","format","db_style","schema_style","table_style","data_style"])+$h),"adminer_export");$qa=(DB==""||$_GET["ns"]==="");$U=array_flip((array)$_POST["tables"])+array_flip((array)$_POST["data"]);$sd=dump_headers((count($U)==1?key($U):DB),($qa||count($U)>1));$sf=preg_match('~sql~',$_POST["format"]);if($sf){echo"-- Adminer ".VERSION." ".get_driver(DRIVER)." ".str_replace("\n"," ",connection()->server_info)." dump\n\n";if(JUSH=="sql"){echo"SET NAMES utf8;
SET time_zone = '+00:00';
SET foreign_key_checks = 0;
".($_POST["data_style"]?"SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';
":"")."
";connection()->query("SET time_zone = '+00:00'");connection()->query("SET sql_mode = ''");}}$Vk=$_POST["db_style"];$f=[DB];if(DB==""){$f=$_POST["databases"];if(is_string($f))$f=explode("\n",rtrim(str_replace("\r","",$f),"\n"));}foreach((array)$f
as$g){adminer()->dumpDatabase($g);if(connection()->select_db($g)){if($sf&&$Vk)echo
use_sql($g,$Vk).";\n\n";foreach(($_GET["ns"]===""?(array)$_POST["schemas"]:(DB!=""||!support("scheme")?[""]:adminer()->schemas()))as$L){if($L!=""){if(DB==""&&information_schema(DB,$L))continue;set_schema($L);}if($sf&&$_POST["schema_style"]&&function_exists('Adminer\use_schema_sql'))echo
use_schema_sql($_GET["ns"],$_POST["schema_style"]).";\n\n";$Rk=($_POST["table_style"]||$_POST["data_style"]?table_status('',true):[]);$rd=[];$Yb=[];foreach($Rk
as$A=>$T){if($qa||in_array($A,(array)$_POST["tables"]))$rd[$A]=$T;if($qa||in_array($A,(array)$_POST["data"]))$Yb[$A]=$T;}if($sf){if($_POST["table_style"]=="DROP+CREATE"&&function_exists('Adminer\drop_sql'))echo
drop_sql($rd);if($_POST["data_style"]=="TRUNCATE+INSERT"&&function_exists('Adminer\truncate_all_sql')){$Xl=[];foreach($Yb
as$A=>$T){if(!is_view($T)&&!($_POST["table_style"]=="DROP+CREATE"&&isset($rd[$A])))$Xl[]=$A;}echo
truncate_all_sql($Xl);}$Zh="";if($_POST["types"]){foreach(types()as$r=>$V){$kc=type_definition($r);$ph=($kc["kind"]=='d'?"DOMAIN":"TYPE");if($kc["definition"])$Zh
.=($Vk!='DROP+CREATE'?"DROP $ph IF EXISTS ".table($V).";;\n":"")."CREATE $ph ".table($V)." $kc[definition];\n\n";else$Zh
.="-- Could not export type ".preg_replace('~[\r\n]+~',' ',$V)."\n\n";}}if($_POST["routines"]){foreach(routines()as$J){$A=$J["ROUTINE_NAME"];$Hj=$J["ROUTINE_TYPE"];$Ze=routine($J["SPECIFIC_NAME"],$Hj);if($Ze["definition"]!=""){$Mb=create_routine($Hj,["name"=>$A]+$Ze);set_utf8mb4($Mb);$Zh
.=($Vk!='DROP+CREATE'?"DROP $Hj IF EXISTS ".table($A).";;\n":"")."$Mb;\n\n";}else$Zh
.="-- Could not export ".strtolower($Hj)." ".preg_replace('~[\r\n]+~',' ',$A)."\n\n";}}if($_POST["events"]){foreach(get_rows("SHOW EVENTS",null,"-- ")as$J){$Mb=remove_definer(get_val("SHOW CREATE EVENT ".idf_escape($J["Name"]),3));set_utf8mb4($Mb);$Zh
.=($Vk!='DROP+CREATE'?"DROP EVENT IF EXISTS ".idf_escape($J["Name"]).";;\n":"")."$Mb;;\n\n";}}echo($Zh&&JUSH=='sql'?"DELIMITER ;;\n\n$Zh"."DELIMITER ;\n\n":$Zh);}if($_POST["table_style"]||$_POST["data_style"]){$Km=[];$oi=[];$ej=[];foreach($Rk
as$A=>$T){if(isset($Rk[$T["partition_of"]]))$oi[$T["partition_of"]][]=$A;else$ej[]=$A;}$Oh=[];while($ej){$A=array_shift($ej);$Oh[$A]=$Rk[$A];$ej=array_merge((array)$oi[$A],$ej);}foreach($Oh
as$A=>$T){$S=array_key_exists($A,$rd);$Wb=(array_key_exists($A,$Yb)&&!array_intersect((array)$oi[$A],array_keys($Yb)));if($S||$Wb){$Kl=null;if($sd=="tar"){$Kl=new
TmpFile;ob_start([$Kl,'write'],1e5);}adminer()->dumpTable($A,($S?$_POST["table_style"]:""),(is_view($T)?2:0));if(is_view($T))$Km[]=$A;elseif($Wb){$k=fields($A);$M=["*"];$Ib=convert_fields($k,$k);if($Ib)$M[]=substr($Ib,2);adminer()->dumpData($A,$_POST["data_style"],"",$M);}if($sf&&$_POST["triggers"]&&$S&&($Wl=trigger_sql($A)))echo"\nDELIMITER ;;\n$Wl\nDELIMITER ;\n";if($sd=="tar"){ob_end_flush();tar_file((DB!=""?"":"$g/")."$A.csv",$Kl);}elseif($sf)echo"\n";}}if($sf&&$_POST["table_style"]&&function_exists('Adminer\foreign_keys_sql')){foreach($rd
as$A=>$T){if(!is_view($T))echo
foreign_keys_sql($A);}}if($sf){foreach($Km
as$Jm)adminer()->dumpTable($Jm,$_POST["table_style"],1);}if($sd=="tar")echo
pack("x1024");}}}}adminer()->dumpFooter();exit;}page_header('Export',$i,($_GET["export"]!=""?["table"=>$_GET["export"]]:[]),h(DB));echo'
<form method="post">
<table class="layout">
';$cc=['','USE','DROP+CREATE','CREATE'];$Rj=(JUSH=="mssql"?['','DROP+CREATE','CREATE']:$cc);$ol=['','DROP+CREATE','CREATE'];$Xb=['','TRUNCATE+INSERT','INSERT'];if(JUSH=="sql")$Xb[]='INSERT+UPDATE';$J=get_settings("adminer_export");if(!$J)$J=["output"=>"text","format"=>"sql","db_style"=>(DB!=""?"":"CREATE"),"schema_style"=>"","table_style"=>"DROP+CREATE","data_style"=>"INSERT"];echo"<tr><th>".'Output'."<td>".html_radios("output",adminer()->dumpOutput(),$J["output"])."\n","<tr><th>".'Format'."<td>".html_radios("format",adminer()->dumpFormat(),$J["format"])."\n",(JUSH=="sqlite"?"":"<tr><th>".'Database'."<td>".html_select('db_style',$cc,$J["db_style"]).(support("type")?checkbox("types",1,$J["types"],'User types'):"").(support("routine")?checkbox("routines",1,$J["routines"],'Routines'):"").(support("event")?checkbox("events",1,$J["events"],'Events'):"")),(function_exists('Adminer\use_schema_sql')?"<tr><th>".'Schema'."<td>".html_select('schema_style',$Rj,$J["schema_style"]):""),"<tr><th>".'Tables'."<td>".html_select('table_style',$ol,$J["table_style"]).checkbox("auto_increment",1,$J["auto_increment"],'Auto Increment').(support("trigger")?checkbox("triggers",1,$J["triggers"],'Triggers'):""),"<tr><th>".'Data'."<td>".html_select('data_style',$Xb,$J["data_style"]),'</table>
';adminer()->dumpPrint();echo'<p><input type=\'submit\' value=\'Export\'>
',input_token(),'
<table',on('click','dumpClick'),'>
';$Ni=[];if($_GET["ns"]===""&&support("scheme")){echo"<thead><tr><th style='text-align: left;'>","<label class='block'><input type='checkbox' id='check-schemas' checked class='jsonly' title='".'All'."'".on('click','formCheck','^schemas\[').">".'Schema'."</label>","<tbody>\n";foreach(adminer()->schemas()as$L){if(!information_schema(DB,$L))echo"<tr><td>".checkbox("schemas[]",$L,true,$L,"","block")."\n";}}elseif(DB!=""){$hb=($a!=""?"":" checked");echo"<thead><tr>","<th style='text-align: left;'><label class='block'><input type='checkbox' id='check-tables'$hb class='jsonly' title='".'All'."'".on('click','formCheck','^tables\[').">".'Table'."</label>","<th style='text-align: right;'><label class='block'>".'Data'."<input type='checkbox' id='check-data'$hb class='jsonly' title='".'All'."'".on('click','formCheck','^data\[')."></label>","<tbody>\n";$Km="";$rl=tables_list();foreach($rl
as$A=>$V){$Mi=preg_replace('~_.*~','',$A);$hb=($a==""||$a==(substr($a,-1)=="%"?"$Mi%":$A));$Ri="<tr><td>".checkbox("tables[]",$A,$hb,$A,"","block");if($V!==null&&!preg_match('~table~i',$V))$Km
.="$Ri\n";else
echo"$Ri<td align='right'><label class='block'><span id='Rows-".h($A)."'></span>".checkbox("data[]",$A,$hb)."</label>\n";$Ni[$Mi]++;}echo$Km;if($rl)echo
script("ajaxSetHtml('".js_escape(ME)."script=db');");}else{$f=adminer()->databases();echo"<thead><tr><th style='text-align: left;'>","<label class='block'>".($f?"<input type='checkbox' id='check-databases'".($a==""?" checked":"")." class='jsonly' title='".'All'."'".on('click','formCheck','^databases\[').">":"").'Database'."</label>","<tbody>\n";if($f){foreach($f
as$g){if(!information_schema($g)){$Mi=preg_replace('~_.*~','',$g);echo"<tr><td>".checkbox("databases[]",$g,$a==""||$a=="$Mi%",$g,"","block")."\n";$Ni[$Mi]++;}}}else
echo"<tr><td><textarea name='databases' rows='10' cols='20'></textarea>";}echo'</table>
</form>
';$Kd=true;foreach($Ni
as$v=>$X){if($v!=""&&$X>1){echo($Kd?"<p>":" ")."<a href='".h(ME)."dump=".url_escape("$v%")."'>".h($v)."</a>";$Kd=false;}}}elseif(isset($_GET["privileges"])){page_header('Privileges');echo'<p class="links"><a href="'.h(ME).'user=">'.'Create user'."</a>";$H=connection()->query("SELECT User, Host FROM mysql.".(DB==""?"user":"db WHERE ".q(DB)." LIKE Db")." ORDER BY Host, User");$ee=$H;if(!$H)$H=connection()->query("SELECT SUBSTRING_INDEX(CURRENT_USER, '@', 1) AS User, SUBSTRING_INDEX(CURRENT_USER, '@', -1) AS Host");echo"<form><p>\n";hidden_fields_get();echo
input_hidden("db",DB),($ee?"":input_hidden("grant")),"<table class='odds'>\n","<thead><tr><th>".'Username'."<th>".'Server'."<td class='hover'><tbody>\n";$q=0;while($J=$H->fetch_assoc()){$r="user-".($q++);echo"<tr><td id='$r'>".h($J["User"]),"<td id='$r-host'>".h($J["Host"]),'<td class="hover"><a href="'.h(ME.'user='.url_escape($J["User"]).'&host='.url_escape($J["Host"])).'"'." id='$r-edit' aria-labelledby='$r-edit $r $r-host'>".'Edit'."</a>\n";}if(!$ee||DB!="")echo"<tr><td><input name='user' autocapitalize='off'>","<td><input name='host' value='localhost' autocapitalize='off'>","<td class='hover'><input type='submit' value='".'Edit'."'>\n";echo"</table>\n","</form>\n";}elseif(isset($_GET["sql"])){$Yf=driver()->lineComment();$Dk="(?:\\s|\xEF\xBB\xBF|".driver()->blockComment()."[\s\S]*?\\*/|(?:$Yf)[^\n]*\n?|--\r?\n)";$Lk="~^(?:$Dk|;)*+(ATTACH|VACUUM\\b.*\\bINTO)\\b~is";if(!$i&&$_POST["export"]&&JUSH=="sqlite"&&preg_match($Lk,$_POST["query"],$_)!==0)$i=sprintf('%s queries are not supported.',preg_match('~ATTACH~i',$_[1])?'ATTACH':'VACUUM INTO');if(!$i&&$_POST["export"]){save_settings(["output"=>$_POST["output"],"format"=>$_POST["format"]],"adminer_import");dump_headers("sql");if($_POST["format"]=="sql")echo"$_POST[query]\n";else{adminer()->dumpTable("","");adminer()->dumpData("","table",$_POST["query"]);adminer()->dumpFooter();}exit;}if(!$i&&$_POST["val"]){$ma=0;$Wk=true;$ab=[];$Oj=0;foreach($_POST["val"]as$K)$Oj+=count($K);$Oa=$Oj>1&&driver()->begin();foreach($_POST["val"]as$gl=>$K){$S=bracket_escape($gl,true);$k=fields($S);$hl=indexes($S);foreach($K
as$s=>$J){parse_str(bracket_escape($s,true),$Z);$fm=[];foreach($Z["where"]as$v=>$X)$fm[bracket_escape($v,true)]=$X;if(!$k||$Z["null"]||array_diff_key($fm,$k)||!unique_array($fm,$hl)){$Wk=false;break
2;}$O=[];$M=[];foreach($J
as$Af=>$X){$v=bracket_escape($Af,true);$j=idx($k,$v);if(!$j){$Wk=false;break
3;}$O[idf_escape($v)]=(preg_match('~char|text~',$j["type"])||$X!=""?adminer()->processInput($j,$X):"NULL");$M[$Af]=$v;}$dj=where($Z,$k);if(!driver()->update($S,$O," WHERE $dj",0," ")){$Wk=false;break
2;}$ma+=connection()->affected_rows;$d=[];foreach($M
as$v)$d[]=idf_escape($v);$om=driver()->select($S,$d,[$dj],$d);$fh=($om?$om->fetch_row():[]);$wf=0;foreach($M
as$Af=>$v){$j=$k[$v];$Uk=['type'=>(preg_match('~binary~',$j["type"])?'blob':$j["type"])];$ab["val[$gl][$s][$Af]"]=select_value(idx($fh,$wf++),"",$Uk,null);}}}if($Oa&&$Wk)$Wk=driver()->commit();queries_redirect(null,lang_format(['%d item has been affected.','%d items have been affected.'],$ma),$Wk);if($Oa&&!$Wk)driver()->rollback();page_headers();page_messages($i);foreach($ab
as$A=>$X)echo"<div data-name='".h($A)."' hidden>$X</div>\n";exit;}restart_session();$Ee=&get_session("queries");$De=&$Ee[DB];if(!$i&&$_POST["clear"]){$De=[];redirect(remove_from_uri("history"));}stop_session();$ka=get_settings("adminer_import");if($_POST&&$ka)save_settings($ka,"adminer_import");page_header((isset($_GET["import"])?'Import':'SQL command'),$i);$dd=0;function
query_error_line($_l,$vh,$G,$Xf){return
substr_count(substr($_l,0,$vh),"\n")+($Xf?:substr_count(substr($G,0,strspn($G," \t\r\n")),"\n")+1);}if(!$i&&$_POST&&!(isset($_GET["import"])&&adminer()->importProcess())){$mc=driver()->delimiter;$n=false;$l="";if(!isset($_GET["import"]))$G=$_POST["query"];elseif($_POST["webfile"]){$Gk=adminer()->importServerPath();$Gk=(file_exists($Gk)?$Gk:"compress.zlib://$Gk.gz");$l=basename($Gk);$n=@fopen($Gk,"rb");$G=($n?fread($n,1e6):false);}else{$G=get_file("sql_file",true,$mc);$l=implode(", ",(array)$_FILES["sql_file"]["name"]);}if(is_string($G)){if(($xg=ini_bytes("memory_limit"))!="-1")ini_set("memory_limit",max($xg,strval(2*strlen($G)+memory_get_usage()+8e6)));if($G!=""&&strlen($G)<1e6){$Yi=$G.(preg_match("~$mc\\s*\$~",$G)?"":$mc);if(!$De||first(end($De))!=$Yi){restart_session();$De[]=[$Yi,time()];set_session("queries",$Ee);stop_session();}}$vh=0;$cj=0;$Uc=true;$Kb=false;$Dg=false;$Bb=connect();if($Bb&&DB!=""){$Bb->select_db(DB);if($_GET["ns"]!="")set_schema($_GET["ns"],$Bb);}$vb=0;$ed=[];$gj=driver()->quoteStart();$Ol=microtime(true);while($G!=""){if(!$vh&&preg_match("~^$Dk*+DELIMITER\\s+(\\S+)~i",$G,$_)){$mc=preg_quote($_[1]);$G=substr($G,strlen($_[0]));$cj+=strlen($_[0]);}elseif(!$vh&&JUSH=='pgsql'&&preg_match("~^($Dk*+COPY\\s+)[^;]+\\s+FROM\\s+stdin;~i",$G,$_)){$mc="\n\\\\\\.\r?\n";$Kb=true;$vh=strlen($_[0]);}elseif(!$vh&&JUSH=='pgsql'&&preg_match("~^$Dk*+\\\\connect[ \t][^\n]*~",$G,$_)){$mc="\n";$Dg=true;$vh=strlen($_[0]);}else{preg_match("($mc\\s*|$gj|\$)",$G,$_,PREG_OFFSET_CAPTURE,$vh);list($Td,$F)=$_[0];if(!$Td&&$n&&!feof($n))$G
.=fread($n,1e5);else{if(!$Td&&rtrim($G)=="")break;$vh=$F+strlen($Td);if($Td&&!preg_match("(^$mc)",$Td)){$fj=driver()->quoteEnd($Td);while(preg_match("($fj|\$)s",$G,$_,PREG_OFFSET_CAPTURE,$vh)){$Pj=$_[0][0];if(!$Pj&&$n&&!feof($n))$G
.=fread($n,1e5);else{$vh=$_[0][1]+strlen($Pj);if(!$_[1])break;}}}else{$Yi=substr($G,0,$F+($Kb?3:0));$G=substr($G,$vh);$Zi=$cj;$cj+=$vh;$vh=0;if($Kb||$Dg){$mc=driver()->delimiter;$Kb=false;$Dg=false;}$ob="<code class='jush-".JUSH."'>".adminer()->sqlCommandQuery($Yi)."</code>";if(preg_match("~^$Dk*+\$~",$Yi)){echo($_POST["only_errors"]?"":"<pre>$ob</pre>\n");continue;}$Uc=false;$vb++;$Ri="<pre id='sql-$vb'>$ob</pre>\n";if(JUSH=="sqlite"&&preg_match($Lk,$Yi,$_)!==0){echo$Ri,"<p class='error'>".sprintf('%s queries are not supported.',preg_match('~ATTACH~i',$_[1])?'ATTACH':'VACUUM INTO')."\n";$ed[]=" <a href='#sql-$vb'>$vb</a>";if(!$dd&&!isset($_GET["import"]))$dd=query_error_line($_POST["query"],$Zi,$Yi,0);if($_POST["error_stops"])break;}else{if(!$_POST["only_errors"]){echo$Ri;ob_flush();flush();}$P=microtime(true);if(JUSH=="pgsql"&&preg_match("~^$Dk*+\\\\connect\\s+(\"(?:[^\"]|\"\")+\"|[^\\s\";]+)\\s*;*\\s*\$~",$Yi,$_)){$g=idf_unescape($_[1]);if(connection()->select_db($g)){if($Bb)$Bb->select_db($g);echo($_POST["only_errors"]?"":"<p class='message'>".'Database'.": ".h($g)." <span class='time'>(".format_time($P).")</span>\n");continue;}}elseif(connection()->multi_query($Yi)&&$Bb&&preg_match("~^$Dk*+USE\\b~i",$Yi))$Bb->query($Yi);do{$H=connection()->store_result();if(connection()->error){echo($_POST["only_errors"]?$Ri:""),"<p class='error'>".'Error in query'.(connection()->errno?" (".connection()->errno.")":"").": ".adminer()->error()."\n";$ed[]=" <a href='#sql-$vb'>$vb</a>";if(!$dd&&!isset($_GET["import"]))$dd=query_error_line($_POST["query"],$Zi,$Yi,driver()->errorLine($Yi));if($_POST["error_stops"])break
2;}else{$y=ME."sql=".url_escape(trim($Yi));$Dl=" <span class='time'>(".format_time($P).")</span>".(strlen($y)<adminer()->sqlUrlLength()-100?" <a href='".h($y)."'>".'Edit'."</a>":"");$ma=connection()->affected_rows;$Nm=($_POST["only_errors"]?"":driver()->warnings());$Om="warnings-$vb";if($Nm)$Dl
.=", <a href='#$Om' class='toggle'>".'Warnings'."</a>";$pd="";$qd="explain-$vb";if(is_object($H)){$x=$_POST["limit"];$nh=$x;$Lc=!$_POST["only_errors"];if($Lc)echo"<form method='post'>\n";$Rh=print_select_result($H,$Bb,[],$nh,$Lc);if(!$_POST["only_errors"]){$nh=max($H->num_rows,$nh);echo"<p class='sql-footer'>".($nh?($x&&$nh>$x?sprintf('%d / ',$x):"").lang_format(['%d row','%d rows'],$nh):""),$Dl;if($Bb&&preg_match("~^($Dk|\\()*+SELECT\\b~i",$Yi)&&($pd=adminer()->explain($Bb,$Yi,$Rh))!="")echo", <a href='#$qd' class='toggle'>Explain</a>";if($Lc)echo", <input type='submit' name='save' value='".'Save'."' class='jsonly' disabled"." title='".'Ctrl+click on a value to modify it.'."'".on('click','sqlSave','Saving…').">";$r="export-$vb";echo", <a href='#$r' class='toggle'>".'Export'."</a><span id='$r' class='hidden'>: ".html_select("output",adminer()->dumpOutput(),$ka["output"])." ".html_select("format",adminer()->dumpFormat(),$ka["format"]).input_hidden("query",$Yi)."<input type='submit' name='export' value='".'Export'."'".($x?"":on('click','sqlExport')).">".input_token()."</span>\n"."</form>\n";}}else{if(preg_match("~^$Dk*+(CREATE|DROP|ALTER)$Dk++(DATABASE|SCHEMA)\\b~i",$Yi)){restart_session();set_session("dbs",null);stop_session();}if(!$_POST["only_errors"])echo"<p class='message' title='".h(connection()->info)."'>".lang_format(['Query executed OK, %d row affected.','Query executed OK, %d rows affected.'],$ma)."$Dl\n";}echo($Nm?"<div id='$Om' class='hidden'>\n$Nm</div>\n":""),($pd!=""?"<div id='$qd' class='hidden explain'>\n$pd</div>\n":"");}$P=microtime(true);}while(connection()->next_result());}}}}}if($Uc)echo"<p class='message'>".'No commands to execute.'."\n";else{$Te=connection()->inTransaction();driver()->rollback();if($Te)echo"<pre><code class='jush-".JUSH."'>ROLLBACK".(JUSH=="mssql"?" TRANSACTION":"")." -- Adminer</code></pre>\n";if($_POST["only_errors"])echo"<p class='message'>".($l!=""?"<b>".h($l).":</b> ":"").lang_format(['%d query executed OK.','%d queries executed OK.'],$vb-count($ed))," <span class='time'>(".format_time($Ol).")</span>\n";elseif($ed&&$vb>1)echo"<p class='error'>".'Error in query'.": ".implode("",$ed)."\n";}}else
echo"<p class='error'>".upload_error($G)."\n";}echo'
<form method="post" enctype="multipart/form-data" id="form"';$pm="";if(!isset($_GET["import"]))echo
on('submit','sqlSubmit',remove_from_uri("sql|limit|error_stops|only_errors|history"),adminer()->sqlUrlLength());else
echo
on_upload_progress($pm);echo'>
';$md="<input type='submit' value='".'Execute'."' title='Ctrl+Enter'>";if(!isset($_GET["import"])){$Yi=$_GET["sql"];if($_POST)$Yi=$_POST["query"];elseif($_GET["history"]=="all")$Yi=$De;elseif($_GET["history"]!="")$Yi=idx($De[$_GET["history"]],0);echo"<p>";textarea("query",$Yi,20,80,JUSH,$dd,"title");echo($_POST?"":script("qs('textarea').focus();")),"<p>";adminer()->sqlPrintAfter();echo"$md\n","<label>".'Limit rows'.": <input type='number' name='limit' class='size' value='".h($_POST?$_POST["limit"]:$_GET["limit"])."'></label>\n";}else{$me=(extension_loaded("zlib")?"[.gz]":"");echo"<fieldset><legend>".'File upload'."</legend><div>",($pm?input_hidden(ini_get("session.upload_progress.name"),$pm):""),"<label for='sql-file'>SQL$me</label>: ".file_input(" name='sql_file[]' id='sql-file' multiple","\n$md"),($pm?" <progress class='jsonly hidden' max='1' value='0'></progress>":""),"</div></fieldset>\n";$Qe=adminer()->importServerPath();if($Qe)echo"<fieldset><legend>".'From server'."</legend><div>",sprintf('Webserver file %s',"<code>".h($Qe)."$me</code>")," <input type='submit' name='webfile' value='".'Run file'."'>","</div></fieldset>\n";adminer()->importPrint();echo"<p>";}echo
checkbox("error_stops",1,($_POST?$_POST["error_stops"]:isset($_GET["import"])||$_GET["error_stops"]),'Stop on error')."\n",checkbox("only_errors",1,($_POST?$_POST["only_errors"]:isset($_GET["import"])||$_GET["only_errors"]),'Show only errors')."\n",input_token();if(!isset($_GET["import"])&&$De){print_fieldset("history",'History',$_GET["history"]!="");for($X=end($De);$X;$X=prev($De)){$v=key($De);list($Yi,$Dl,$Qc)=$X;$r="history-$v";echo'<div><a href="'.h(ME."sql=&history=$v")."\" class='hover' id='$r' aria-labelledby='$r $r-query'>".'Edit'."</a>"." <span class='time' title='".@date('Y-m-d',$Dl)."'>".@date("H:i:s",$Dl)."</span>"." <code class='sql jush-".JUSH."' id='$r-query'>".shorten_utf8(preg_replace('~\s+~',' ',ltrim(preg_replace("~^(?:$Yf).*~m",'',$Yi))),80,"</code>").($Qc?" <span class='time'>($Qc)</span>":"")."</div>\n";}echo"<input type='submit' name='clear' value='".'Clear'."'>\n","<a href='".h(ME."sql=&history=all")."'>".'Edit all'."</a>\n","</div></fieldset>\n";}echo'</form>
';}elseif(isset($_GET["edit"])){$a=$_GET["edit"];$k=fields($a);$Z=(isset($_GET["select"])?($_POST["check"]&&count($_POST["check"])==1?where_check($_POST["check"][0],$k):""):where($_GET,$k));$mm=(isset($_GET["select"])?$_POST["edit"]:$Z);foreach($k
as$A=>$j){if((!$mm&&!isset($j["privileges"]["insert"]))||adminer()->fieldName($j)=="")unset($k[$A]);}if($_POST&&!$i&&!isset($_GET["select"])){$z=relative_uri((string)$_POST["referer"]);if($_POST["insert"])$z=($mm?null:relative_uri());elseif(!preg_match('~^.+&select=.+$~',$z))$z=ME."select=".url_escape($a);$u=indexes($a);$gm=unique_array($_GET["where"],$u);$dj="\nWHERE $Z";if(isset($_POST["delete"]))queries_redirect($z,'Item has been deleted.',driver()->delete($a,$dj,$gm?0:1));else{$O=[];foreach($k
as$A=>$j){$X=process_input($j);if($X!==false&&$X!==null)$O[idf_escape($A)]=$X;}if($mm){if(!$O)redirect($z);queries_redirect($z,'Item has been updated.',driver()->update($a,$O,$dj,$gm?0:1));if(is_ajax()){page_headers();page_messages($i);exit;}}else{$H=driver()->insert($a,$O);$Nf=($H?last_id($H):0);queries_redirect($z,sprintf('Item%s has been inserted.',($Nf?" $Nf":"")),$H);}}}$J=null;$G="";$Dl="";if($Z){$M=[];$dk=["*"];foreach($k
as$A=>$j){if(isset($j["privileges"]["select"])){$_a=($_POST["clone"]&&$j["auto_increment"]?"''":convert_field($j));$c=($_a?"$_a AS ":"").idf_escape($A);$M[]=$c;if($_a)$dk[]=$c;}}$J=[];if(!support("table")){$M=["*"];$dk=$M;}if($M){$P=microtime(true);$H=driver()->select($a,$M,[$Z],$M,[],(isset($_GET["select"])?2:1));$G=str_replace("SELECT ".implode(", ",$M),"SELECT ".implode(", ",$dk),driver()->query);$Dl=format_time($P);if(!$H)$i=adminer()->error();else{$J=$H->fetch_assoc();if(!$J)$J=false;}if(isset($_GET["select"])&&(!$J||$H->fetch_assoc()))$J=null;}}if(!$k&&driver()->primary!=""){if(!$Z){$H=driver()->select($a,["*"],[],["*"]);$J=($H?$H->fetch_assoc():false);if(!$J)$J=[driver()->primary=>""];}if($J){foreach($J
as$v=>$X){if(!$Z)$J[$v]=null;$k[$v]=["field"=>$v,"null"=>($v!=driver()->primary),"auto_increment"=>($v==driver()->primary)];}}}if($_POST["save"]){$Hi=[];foreach((array)$_POST["fields"]as$v=>$X)$Hi[bracket_escape($v,true)]=$X;$J=$Hi+($J?$J:[]);}edit_form($a,$k,$J,$mm,$i,$G,$Dl);}elseif(isset($_GET["create"])){function
referencable_primary($fk){$I=[];foreach(table_status('',true)as$jl=>$S){if($jl!=$fk&&!$S["dependent"]&&fk_support($S)){foreach(fields($jl)as$j){if($j["primary"]){if($I[$jl]){unset($I[$jl]);break;}$I[$jl]=$j;}}}}return$I;}$a=$_GET["create"];$li=driver()->partitionBy;$pi=($li&&$a!=""?driver()->partitionsInfo($a):[]);$oj=referencable_primary($a);$Rd=[];foreach($oj
as$jl=>$j)$Rd[str_replace("`","``",$jl)."`".str_replace("`","``",$j["field"])]=$jl;$Uh=[];$T=[];$kh=false;if($a!=""){$Uh=fields($a);$T=table_status1($a);$kh=(count($T)<2);}$ua=($a==""||driver()->supportsAlterTable($T));$J=$_POST;$J["fields"]=(array)$J["fields"];if($J["auto_increment_col"])$J["fields"][$J["auto_increment_col"]]["auto_increment"]=true;if($_POST&&!$i)save_settings(["comments"=>$_POST["comments"],"defaults"=>$_POST["defaults"]]);if($_POST&&!process_fields($J["fields"])&&!$i){if($_POST["drop"])queries_redirect(substr(ME,0,-1),'Table has been dropped.',drop_tables([$a]));else{$k=[];$ra=[];$tm=false;$Pd=[];$Th=reset($Uh);$oa=" FIRST";foreach($J["fields"]as$j){$m=$Rd[$j["type"]];$Zl=($m!==null?$oj[$m]:$j);if($j["field"]!=""){if(!$j["generated"])$j["default"]=null;$j["default_sql"]=($j["generated"]=="DEFAULT SQL");$Wi=process_field($j,$Zl);$ra[]=[$j["orig"],$Wi,$oa];if(!$Th||$Wi!==process_field($Th,$Th)){$k[]=[$j["orig"],$Wi,$oa];if($j["orig"]!=""||$oa||(JUSH=="sqlite"&&$j["comment"]!=""))$tm=true;}if($m!==null)$Pd[idf_escape($j["field"])]=($a!=""&&JUSH!="sqlite"?"ADD":" ").format_foreign_key(['table'=>$Rd[$j["type"]],'source'=>[$j["field"]],'target'=>[$Zl["field"]],'on_delete'=>$j["on_delete"],],object_name("FOREIGN",trim($J["name"]),[$j["field"]]));$oa=" AFTER ".idf_escape($j["field"]);}elseif($j["orig"]!=""){$tm=true;$k[]=[$j["orig"]];}if($j["orig"]!=""){$Th=next($Uh);if(!$Th)$oa="";}}$ni=[];if(in_array($J["partition_by"],$li)){foreach($J
as$v=>$X){if(preg_match('~^partition~',$v))$ni[$v]=$X;}foreach($ni["partition_names"]as$v=>$A){if($A==""){unset($ni["partition_names"][$v]);unset($ni["partition_values"][$v]);}}$ni["partition_names"]=array_values($ni["partition_names"]);$ni["partition_values"]=array_values($ni["partition_values"]);if($ni==$pi)$ni=[];}elseif(preg_match("~partitioned~",$T["Create_options"]))$ni=null;$zg='Table has been altered.';if($a==""){cookie("adminer_engine",$J["Engine"]);$zg='Table has been created.';}$A=trim($J["name"]);$z=ME.(support("table")?"table=":"select=").url_escape($A);$wb=($J["Comment"]!=$T["Comment"]?$J["Comment"]:null);$Xc=($J["Engine"]&&$J["Engine"]!=$T["Engine"]?$J["Engine"]:"");$H=alter_table($a,$A,(JUSH=="sqlite"&&($tm||$Pd||$wb!==null||$Xc)?$ra:$k),$Pd,$wb,$Xc,($J["Collation"]&&$J["Collation"]!=$T["Collation"]?$J["Collation"]:""),($J["Auto_increment"]!=""?number($J["Auto_increment"]):""),$ni);if($H&&!Queries::$queries&&$a!=""&&!$k&&!$Pd)redirect($z);queries_redirect($z,$zg,$H);}}$Pk=($a!=""?"alter":"create");page_header(($a!=""?'Alter table':'Create table'),$i,["table"=>$a],h($a),$kh,doc_link(['sql'=>"$Pk-table.html",'mariadb'=>($a!=""?"$Pk-table":""),]));if(!$_POST){$cm=driver()->types();$J=["Engine"=>$_COOKIE["adminer_engine"],"fields"=>[["field"=>"","type"=>(isset($cm["int"])?"int":(isset($cm["integer"])?"integer":"")),"on_update"=>""]],"partition_names"=>[""],];if($a!=""){$J=$T;$J["name"]=$a;$J["fields"]=[];if(!$_GET["auto_increment"])$J["Auto_increment"]="";foreach($Uh
as$j){if($j["generated"])$j["default"]=ltrim($j["default"]);$j["generated"]=$j["generated"]?:(isset($j["default"])?($j["default_sql"]?"DEFAULT SQL":"DEFAULT"):"");$J["fields"][]=$j;}if($li){$J+=$pi;$J["partition_names"][]="";$J["partition_values"][]="";}}}$sb=flat_collations();$Yc=driver()->engines();foreach($Yc
as$Xc){if(!strcasecmp($Xc,$J["Engine"])){$J["Engine"]=$Xc;break;}}$kg=max_input_vars(13,20);if($kg){$Ae=(count($J["fields"])>$kg?"":" hidden");echo"<p".($Ae?" id='max-fields' data-columns='$kg'":"")." class='error$Ae'>".max_input_vars_error()."\n";}echo'
<form method="post" id="form">
<p>
';if(support("columns")||$a==""){echo'Table name'.": <input name='name'".($a==""&&!$_POST?" autofocus":"")." data-maxlength='64' value='".h($J["name"])."' autocapitalize='off'>\n",(!$ua?h($T["Engine"])."\n":($Yc?html_select("Engine",[""=>"(".'engine'.")"]+$Yc,$J["Engine"],on('change','helpClose').on_help_value())."\n":""));if($sb)echo"<datalist id='collations'>".optionlist($sb)."</datalist>\n",(preg_match("~sqlite|mssql~",JUSH)?"":"<input list='collations' name='Collation' value='".h($J["Collation"])."' placeholder='(".'collation'.")'>\n");echo"<input type='submit' value='".'Save'."'>\n";}if(support("columns")&&$ua){echo"<div class='scrollable'>\n","<table id='edit-fields' class='nowrap'>\n";edit_fields($J["fields"],$sb,"TABLE",$Rd);echo"</table>\n",script("editFields();"),"</div>\n<p>\n",'Auto Increment'.": <input type='number' name='Auto_increment' class='size' value='".h($J["Auto_increment"])."'>\n",checkbox("defaults",1,($_POST?$_POST["defaults"]:get_setting("defaults")),'Default values',on('click','columnShowClick',6),"jsonly");$yb=($_POST?$_POST["comments"]:get_setting("comments"));if(support("comment")){echo
checkbox("comments",1,$yb,'Comment',on('click','editingCommentsClick',true),"jsonly").' ';$b=" name='Comment' data-maxlength='".(min_version(5.5)?2048:60)."'".($yb?"":" class='hidden'");echo
adminer()->commentInput('TABLE',$b,$J["Comment"]);}echo'<p>
<input type=\'submit\' value=\'Save\'>
';}echo'
';if($a!="")echo'<input type=\'submit\' name=\'drop\' value=\'Drop\'',confirm(sprintf('Drop %s?',$a)),'>
';if($li&&(JUSH=='sql'||$a=="")){$mi=preg_match('~RANGE|LIST~',$J["partition_by"]);print_fieldset("partition",'Partition by',$J["partition_by"]);echo"<p>".html_select("partition_by",array_merge([""],$li),$J["partition_by"],on('change','partitionByChange').on_help_value('.','PARTITION BY $&'))."\n","(<input name='partition' value='".h($J["partition"])."'>)\n",'Partitions'.": <input type='number' name='partitions' class='size".($mi||!$J["partition_by"]?" hidden":"")."' value='".h($J["partitions"])."'>\n","<table id='partition-table'".($mi?"":" class='hidden'").">\n","<thead><tr><th>".'Partition name'."<th>".'Values'."<tbody>\n";foreach($J["partition_names"]as$v=>$X)echo'<tr>','<td><input name="partition_names[]" value="'.h($X).'" autocapitalize="off"'.($v==count($J["partition_names"])-1?on('input','partitionNameChange'):'').'>','<td><input name="partition_values[]" value="'.h(idx($J["partition_values"],$v)).'">';echo"</table>\n</div></fieldset>\n";}echo
input_token(),'</form>
';}elseif(isset($_GET["indexes"])){$a=$_GET["indexes"];$Ye=["PRIMARY","UNIQUE","INDEX"];$T=table_status1($a,true);$We=driver()->indexAlgorithms($T);if(preg_match('~MyISAM|M?aria'.(min_version(5.6,'10.0.5')?'|InnoDB':'').'~i',$T["Engine"]))$Ye[]="FULLTEXT";if(preg_match('~MyISAM|M?aria'.(min_version(5.7,'10.2.2')?'|InnoDB':'').'~i',$T["Engine"]))$Ye[]="SPATIAL";if(min_version('',11.7)&&preg_match('~MyISAM|InnoDB~i',$T["Engine"]))$Ye[]="VECTOR";$u=indexes($a);$k=fields($a);$Qi=[];if(JUSH=="mongo"){$Qi=$u["_id_"];unset($Ye[0]);unset($u["_id_"]);}$J=$_POST;if($J)save_settings(["index_options"=>$J["options"]]);if($_POST&&!$i&&!$_POST["add"]&&!$_POST["drop_col"]){$ta=[];foreach($J["indexes"]as$t){$A=$t["name"];if(in_array($t["type"],$Ye)){$d=[];$Uf=[];$pc=[];$Fh=[];$Xe=(support("partial_indexes")?$t["partial"]:"");$Ve=(in_array($t["algorithm"],$We)?$t["algorithm"]:"");$O=[];ksort($t["columns"]);foreach($t["columns"]as$v=>$c){if($c!=""){$w=idx($t["lengths"],$v);$nc=idx($t["descs"],$v);$Eh=idx($t["opclasses"],$v);$O[]=($k[$c]?idf_escape($c):$c).($w?"(".(+$w).")":"").($Eh!=""?" ".idf_escape($Eh):"").($nc?" DESC":"");$d[]=$c;$Uf[]=($w?:null);$pc[]=$nc;$Fh[]="$Eh";}}$nd=$u[$A];if($nd){ksort($nd["columns"]);ksort($nd["lengths"]);ksort($nd["descs"]);if($t["type"]==$nd["type"]&&array_values($nd["columns"])===$d&&(!$nd["lengths"]||array_values($nd["lengths"])===$Uf)&&array_values($nd["descs"])===$pc&&(!$nd["opclasses"]||array_values($nd["opclasses"])===$Fh)&&$nd["partial"]==$Xe&&(!$We||$nd["algorithm"]==$Ve)&&!$nd["invalid"]){unset($u[$A]);continue;}}if($d)$ta[]=[$t["type"],$A,$O,$Ve,$Xe];}}foreach($u
as$A=>$nd)$ta[]=[$nd["type"],$A,"DROP"];if(!$ta)redirect(ME."table=".url_escape($a));queries_redirect(ME."table=".url_escape($a),'Indexes have been altered.',alter_indexes($a,$ta));}page_header('Indexes',$i,["table"=>$a],h($a),false,doc_link(['sql'=>"create-index.html",]));$Dd=array_keys($k);if($_POST["add"]){foreach($J["indexes"]as$v=>$t){if($t["columns"][count($t["columns"])]!="")$J["indexes"][$v]["columns"][]="";}$t=end($J["indexes"]);if($t["type"]||array_filter($t["columns"],'strlen'))$J["indexes"][]=["columns"=>[1=>""]];}if(!$J){foreach($u
as$v=>$t){$u[$v]["name"]=$v;$u[$v]["columns"][]="";}$u[]=["columns"=>[1=>""]];$J["indexes"]=$u;}$Uf=(JUSH=="sql"||JUSH=="mssql");$Fh=driver()->indexOpclasses();$uk=($_POST?$_POST["options"]:get_setting("index_options"));$Xg=[];foreach($Ye
as$V)$Xg[$V]=str_replace("{table}",$a,adminer()->namePattern($V));echo'
<form method="post">
<div class="scrollable">
<table class="nowrap odds">
<thead><tr>
<th id="label-type">Index Type
';$Oe=" class='idxopts".($uk?"":" hidden")."'";if($We)echo"<th id='label-algorithm'$Oe>".'Algorithm'.doc_link(['sql'=>'create-index.html#create-index-storage-engine-index-types','mariadb'=>'storage-engine-index-types/',]);echo'<th><input type="submit" hidden>','Columns'.($Uf?"<span$Oe> (".'length'.")</span>":"");if($Uf||support("descidx"))echo
checkbox("options",1,$uk,'Options',on('click','indexOptionsShow'),"jsonly")."\n";echo'<th id="label-name">Name
';if(support("partial_indexes"))echo"<th id='label-condition'$Oe>".'Condition';echo'<td><noscript>',icon("plus","add[0]","+",'Add next'),'</noscript>
<tbody>
';if($Qi){echo"<tr><td>PRIMARY<td>";foreach($Qi["columns"]as$v=>$c)echo
select_input(" disabled",array_combine($Dd,$Dd),$c),"<label><input disabled type='checkbox'>".'descending'."</label> ";echo"<td><td>\n";}$wf=1;foreach($J["indexes"]as$t){if(!$_POST["drop_col"]||$wf!=key($_POST["drop_col"])){echo"<tr><td>".html_select("indexes[$wf][type]",[-1=>""]+$Ye,$t["type"],on('change','indexesChangeType',$Xg),"label-type");if($We)echo"<td$Oe>".html_select("indexes[$wf][algorithm]",array_merge([""],$We),$t['algorithm'],"","label-algorithm");echo"<td>";ksort($t["columns"]);$q=1;foreach($t["columns"]as$v=>$c){echo"<span>".select_input(" name='indexes[$wf][columns][$q]' title='".'Column'."'".on('change','indexesChangeColumn',$Xg),($k&&($c==""||$k[$c])?array_combine($Dd,$Dd):[]),$c)," <span$Oe>",($Uf?"<input type='number' name='indexes[$wf][lengths][$q]' class='size' value='".h(idx($t["lengths"],$v))."' title='".'Length'."'>":"");if($Fh){$Eh=idx($t["opclasses"],$v);echo
html_select("indexes[$wf][opclasses][$q]",[""=>"(".'operator class'.")"]+array_combine($Fh,$Fh)+($Eh!=""?[$Eh=>$Eh]:[]),$Eh),'';}echo(support("descidx")?checkbox("indexes[$wf][descs][$q]",1,idx($t["descs"],$v),'descending'):""),"<br>","</span></span>";$q++;}echo"<td><input name='indexes[$wf][name]' value='".h($t["name"])."' autocapitalize='off' aria-labelledby='label-name'>\n";if(support("partial_indexes"))echo"<td$Oe><input name='indexes[$wf][partial]' value='".h($t["partial"])."' autocapitalize='off' aria-labelledby='label-condition'>\n";echo"<td>".icon("cross","drop_col[$wf]","x",'Remove',on('click','editingRemoveRow','indexes$1[type]')),(idx($u[$t["name"]],"invalid")?" <span class='error'>INVALID</span>":""),"\n";}$wf++;}echo'</table>
</div>
<p>
<input type=\'submit\' value=\'Save\'>
';if(support("concurrent_indexes"))echo
checkbox("concurrently",1,$_POST["concurrently"],"concurrently").''."\n";echo
input_token(),'</form>
';}elseif(isset($_GET["database"])){$J=$_POST;if($_POST&&!$i&&!$_POST["add"]){$A=trim($J["name"]);if($_POST["drop"]){$_GET["db"]="";queries_redirect(remove_from_uri("db|database"),'Database has been dropped.',drop_databases([DB]));}elseif($A!==DB){if(DB!=""){$_GET["db"]=$A;queries_redirect(preg_replace('~&db=[^&]*~','',ME)."db=".url_escape($A),'Database has been renamed.',rename_database($A,(string)$J["collation"]));}else{$f=explode("\n",str_replace("\r","",$A));$Wk=true;$Lf="";foreach($f
as$g){if(count($f)==1||$g!=""){if(!create_database($g,(string)$J["collation"]))$Wk=false;$Lf=$g;}}restart_session();set_session("dbs",null);queries_redirect(preg_replace('~&db=[^&]*~','',ME)."db=".url_escape($Lf),'Database has been created.',$Wk);}}else{if(!$J["collation"])redirect(substr(ME,0,-1));query_redirect("ALTER DATABASE ".idf_escape($A).(preg_match('~^[a-z0-9_]+$~i',$J["collation"])?" COLLATE $J[collation]":""),substr(ME,0,-1),'Database has been altered.');}}$Pk=(DB!=""?"alter":"create");page_header(DB!=""?'Alter database':'Create database',$i,[],h(DB),false,doc_link(['sql'=>"$Pk-database.html",'mariadb'=>(DB!=""?"":"$Pk-database"),]));$sb=collations();$A=DB;if($_POST)$A=$J["name"];elseif(DB!="")$J["collation"]=db_collation(DB,$sb);elseif(JUSH=="sql"){foreach(get_vals("SHOW GRANTS")as$ee){if(preg_match('~ ON (`(([^\\\\`]|``|\\\\.)*)%`\.\*)?~',$ee,$_)&&$_[1]){$A=stripcslashes(idf_unescape("`$_[2]`"));break;}}}echo'
<form method="post">
<p>
',($_POST["add"]||strpos($A,"\n")?"<textarea autofocus name='name' rows='10' cols='40'>\n".h($A).'</textarea><br>':'<input name="name" autofocus value="'.h($A).'" data-maxlength="64" autocapitalize="off">')."\n",($sb?"<datalist id='collations'>".optionlist(flat_collations())."</datalist>"."<input list='collations' name='collation' value='".h($J["collation"])."' placeholder='(".'collation'.")'>".doc_link(['sql'=>"charset-charsets.html",'mariadb'=>"supported-character-sets-and-collations/",]):"")."\n",'<input type=\'submit\' value=\'Save\'>
';if(DB!="")echo"<input type='submit' name='drop' value='".'Drop'."'".confirm(sprintf('Drop %s?',DB)).">\n";elseif(!$_POST["add"]&&$_GET["db"]=="")echo
icon("plus","add[0]","+",'Add next')."\n";echo
input_token(),'</form>
';}elseif(isset($_GET["call"])){$ba=($_GET["name"]?:$_GET["call"]);$Mj=(isset($_GET["callf"])?"FUNCTION":"PROCEDURE");$Hj=routine($_GET["call"],$Mj);$tf=(idx($Hj["returns"],"type")=="trigger");page_header(($tf?'Triggers':'Call').": ".h($ba),$i,"#routines","",!$Hj,(isset($_GET["callf"])?"":doc_link(['sql'=>"call.html",])));$Re=[];$Zh=[];foreach($Hj["fields"]as$q=>$j){if(substr($j["inout"],-3)=="OUT"&&JUSH=='sql')$Zh[$q]="@".idf_escape($j["field"])." AS ".idf_escape($j["field"]);if(!$j["inout"]||preg_match('~^(IN|OUTPUT)~',$j["inout"]))$Re[]=$q;}if(!$i&&$_POST){$Wa=[];foreach($Hj["fields"]as$v=>$j){$X="";if(in_array($v,$Re)){$X=process_input($j);if($X===false)$X="''";if(isset($Zh[$v]))connection()->query("SET @".idf_escape($j["field"])." = $X");}if(isset($Zh[$v]))$Wa[]="@".idf_escape($j["field"]);elseif(in_array($v,$Re))$Wa[]=$X;}$ya=implode(", ",$Wa);$G=(isset($_GET["callf"])||JUSH!="mssql"?(isset($_GET["callf"])?"SELECT ":"CALL ").(idx($Hj["returns"],"type")=="record"?"* FROM ":"").table($ba)."($ya)":"EXEC ".table($ba).($ya!=""?" $ya":""));$P=microtime(true);$H=connection()->multi_query($G);$ma=connection()->affected_rows;echo
adminer()->selectQuery($G,$P,!$H);if(!$H)echo"<p class='error'>".adminer()->error()."\n";else{$Bb=connect();if($Bb)$Bb->select_db(DB);do{$H=connection()->store_result();if(is_object($H))print_select_result($H,$Bb);elseif(connection()->error)echo"<p class='error'>".adminer()->error()."\n";else
echo"<p class='message'>".lang_format(['Routine has been called, %d row affected.','Routine has been called, %d rows affected.'],$ma)." <span class='time'>".@date("H:i:s")."</span>\n";}while(connection()->next_result());if($Zh)print_select_result(connection()->query("SELECT ".implode(", ",$Zh)));}}if($tf){$Wl=driver()->routineTriggers($_GET["call"]);if($Wl){echo"<table>\n";foreach($Wl
as$q=>$J){$r="trigger-$q";$y=preg_replace('~&ns=[^&]*~',"&ns=".url_escape($J["ns"]),ME);echo"<tr><th id='$r'>".h($J["trigger"])."<td><a href='".h($y."table=".url_escape($J["table"])."#triggers")."'>".($J["ns"]!=$_GET["ns"]?"<b>".h($J["ns"])."</b>.":"").h($J["table"])."</a>"."<td class='hover'><a href='".h($y."trigger=".url_escape($J["table"])."&name=".url_escape($J["trigger"]))."'"." id='$r-alter' aria-labelledby='$r-alter $r'>".'Alter'."</a>\n";}echo"</table>\n";}}else{echo'<form method="post">
';if($Re){echo"<table class='layout'>\n";foreach($Re
as$v){$j=$Hj["fields"][$v];$A=$j["field"];echo"<tr><th id='label-field-$v'>".adminer()->fieldName($j);$Y=idx($_POST["fields"],$A);$o=idx($_POST["function"],$A,"");if($Y!=""){if($j["type"]=="set")$Y=implode(",",$Y);}$h=$j["default"];if(!$_POST&&$h!=""){$Ya='(:::?[\w ]+)?';if(preg_match("~^N?('(?:[^'\\\\]|'')*')$Ya\$~",$h,$_))$Y=idf_unescape($_[1]);elseif(preg_match("~^([-+]?[\\d.]+)$Ya\$~",$h,$_))$Y=$_[1];elseif(preg_match("~^NULL$Ya\$~i",$h))$o="NULL";else{$Y=$h;$o="SQL";}}input($j,$Y,$o,false,false,"label-field-$v");echo"\n";}echo"</table>\n";}echo'<p>
<input type=\'submit\' value=\'Call\'>
',input_token(),'</form>
';}echo'
',adminer()->commentValue($Mj,$Hj['comment']);}elseif(isset($_GET["foreign"])){$a=$_GET["foreign"];$A=$_GET["name"];$J=$_POST;if($_POST&&!$i&&!$_POST["add"]&&!$_POST["change"]&&!$_POST["change-js"]){if(!$_POST["drop"]){$J["source"]=array_filter($J["source"],'strlen');ksort($J["source"]);$ul=[];foreach($J["source"]as$v=>$X)$ul[$v]=$J["target"][$v];$J["target"]=$ul;}$Oa=false;if(JUSH=="sqlite")$H=recreate_table($a,$a,[],[],[" $A"=>($J["drop"]?"":" ".format_foreign_key($J))]);else{$Cb=$J["constraint"];$ta="ALTER TABLE ".table($a);$Gc="$ta DROP ".(JUSH=="sql"?"FOREIGN KEY ":"CONSTRAINT ").idf_escape($A?:'');if($J["drop"])$H=queries($Gc);else{$ha=" ADD".format_foreign_key($J,$Cb);if($A=="")$H=queries($ta.$ha);elseif(JUSH=="pgsql"||(JUSH=="sql"&&$Cb!=$A))$H=queries("$Gc,$ha");else{$Oa=support("transaction_ddl")&&driver()->begin();$H=($Oa||idx(foreign_keys($a),$A)?queries($Gc):true)&&queries($ta.$ha)&&(!$Oa||driver()->commit());}}}queries_redirect(ME."table=".url_escape($a),($J["drop"]?'Foreign key has been dropped.':($A!=""?'Foreign key has been altered.':'Foreign key has been created.')),$H);if($Oa)driver()->rollback();if(!$J["drop"])$i='Source and target columns must have the same data type, there must be an index on the target columns and the referenced data must exist.';}$kh=false;if(!$_POST&&$A!=""){$Rd=foreign_keys($a);$J=idx($Rd,$A,[]);$kh=!$J;}$Wg=str_replace("{table}",$a,adminer()->namePattern("FOREIGN"));$Zg="^".str_replace('\{columns\}','.*',preg_quote($Wg))."$";page_header(($A!=""?'Alter foreign key':'Create foreign key'),$i,["table"=>$a],h($A!=""?$A:$a),$kh,doc_link(['sql'=>"innodb-foreign-key-constraints.html",'mariadb'=>"foreign-keys/",]));if($_POST){ksort($J["source"]);if($_POST["change"]||$_POST["change-js"])$J["target"]=[];else$J["source"][]="";}elseif($A!=""){$J["source"][]="";$J["constraint"]=$A;}else{$J["table"]=$a;$J["source"]=[""];$J["constraint"]=str_replace("{columns}","",$Wg);}echo'
<form method="post">
';$Bk=array_keys(fields($a));if($J["db"]!="")connection()->select_db($J["db"]);$Vh=null;if($J["ns"]!=""){$Vh=get_schema();set_schema($J["ns"]);}$nj=array_keys(array_filter(table_status('',true),function(array$T){return!$T["dependent"]&&fk_support($T);}));$ul=array_keys(fields(in_array($J["table"],$nj)?$J["table"]:reset($nj)));$b=on('change','foreignChange');echo"<p><label>".'Target table'.": ".html_select("table",$nj,$J["table"],$b)."</label>\n";if(JUSH!="sqlite"){$ek=($J["db"]!=""?$J["db"]:DB);$dc=[];foreach(adminer()->databases()as$g){if(!driver()->isSystem($g)||$g==$ek||$g==DB)$dc[]=$g;}echo"<label>".'DB'.": ".html_select("db",$dc,$ek,$b)."</label>";}if($J["db"]!="")connection()->select_db(DB);echo
input_hidden("change-js"),'<noscript><p><input type=\'submit\' name=\'change\' value=\'Change\'></noscript>
<table',on('change','foreignName',$Zg,$Wg),'>
<thead><tr><th id="label-source">Source<th id="label-target">Target<tbody>
';$wf=0;foreach($J["source"]as$v=>$X){echo"<tr>","<td>".html_select("source[".(+$v)."]",[-1=>""]+$Bk,$X,($wf==count($J["source"])-1?on('change','foreignAddRow'):""),"label-source"),"<td>".html_select("target[".(+$v)."]",$ul,idx($J["target"],$v),"","label-target");$wf++;}echo'</table>
<p>
<label>ON DELETE: ',html_select("on_delete",[-1=>""]+explode("|",driver()->onActions),$J["on_delete"]),'</label>
<label>ON UPDATE: ',html_select("on_update",[-1=>""]+explode("|",driver()->onActions),$J["on_update"]),'</label>
',(support("deferrable")?html_select("deferrable",['NOT DEFERRABLE','DEFERRABLE','DEFERRABLE INITIALLY DEFERRED'],$J["deferrable"]):''),'<p>
<input type=\'submit\' value=\'Save\'>
<noscript><p><input type=\'submit\' name=\'add\' value=\'Add column\'></noscript>
';if($A!="")echo'<input type=\'submit\' name=\'drop\' value=\'Drop\'',confirm(sprintf('Drop %s?',$A)),'>
';if(JUSH!="sqlite"){print_fieldset("options",'Options',$J["constraint"]!=$A&&!preg_match("($Zg)",$J["constraint"]));echo"<label>".'Name'.": <input name='constraint' value='".h($J["constraint"])."' autocapitalize='off'></label>\n","</div></fieldset>\n";}echo
input_token(),'</form>
';}elseif(isset($_GET["view"])){$a=$_GET["view"];$J=$_POST;$Wh="VIEW";if(JUSH=="pgsql"&&$a!=""){$Q=table_status1($a);$Wh=strtoupper($Q["Engine"]);}if($_POST&&!$i){$A=trim($J["name"]);$_a=" AS\n$J[select]";$z=ME."table=".url_escape($A);$zg='View has been altered.';$V=($_POST["materialized"]?"MATERIALIZED VIEW":"VIEW");if(!$_POST["drop"]&&$a==$A&&JUSH!="sqlite"&&$V=="VIEW"&&$Wh=="VIEW")query_redirect((JUSH=="mssql"?"ALTER":"CREATE OR REPLACE")." VIEW ".table($A).$_a,$z,$zg);else{$yl="adminer_".uniqid();drop_create("DROP $Wh ".table($a),"CREATE $V ".table($A).$_a,"DROP $V ".table($A),"CREATE $V ".table($yl).$_a,"DROP $V ".table($yl),($_POST["drop"]?substr(ME,0,-1):$z),'View has been dropped.',$zg,'View has been created.',$a,$A);}}$kh=false;if(!$_POST&&$a!=""){$J=view($a);$kh=!$J["select"];$J["name"]=$a;$J["materialized"]=($Wh!="VIEW");if(!$i)$i=adminer()->error();}page_header(($a!=""?'Alter view':'Create view'),$i,["table"=>$a],h($a),$kh,doc_link(['sql'=>"create-view.html",]));echo'
<form method="post">
<p>Name: <input name="name" value="',h($J["name"]),'" data-maxlength="64" autocapitalize="off">
',(support("materializedview")?" ".checkbox("materialized",1,$J["materialized"],'Materialized view'):""),'<p>';textarea("select",$J["select"]);echo'<p>
<input type=\'submit\' value=\'Save\'>
';if($a!="")echo'<input type=\'submit\' name=\'drop\' value=\'Drop\'',confirm(sprintf('Drop %s?',$a)),'>
';echo
input_token(),'</form>
';}elseif(isset($_GET["event"])){$aa=$_GET["event"];$jf=["YEAR","QUARTER","MONTH","DAY","HOUR","MINUTE","WEEK","SECOND","YEAR_MONTH","DAY_HOUR","DAY_MINUTE","DAY_SECOND","HOUR_MINUTE","HOUR_SECOND","MINUTE_SECOND"];$Rk=["ENABLED"=>"ENABLE","DISABLED"=>"DISABLE","SLAVESIDE_DISABLED"=>"DISABLE ON SLAVE"];$J=$_POST;if($_POST&&!$i){if($_POST["drop"])query_redirect("DROP EVENT ".idf_escape($aa),substr(ME,0,-1),'Event has been dropped.');elseif(in_array($J["INTERVAL_FIELD"],$jf)&&isset($Rk[$J["STATUS"]])){$Qj="\nON SCHEDULE ".($J["INTERVAL_VALUE"]?"EVERY ".q($J["INTERVAL_VALUE"])." $J[INTERVAL_FIELD]".($J["STARTS"]?" STARTS ".q($J["STARTS"]):"").($J["ENDS"]?" ENDS ".q($J["ENDS"]):""):"AT ".q($J["STARTS"]))." ON COMPLETION".($J["ON_COMPLETION"]?"":" NOT")." PRESERVE";queries_redirect(substr(ME,0,-1),($aa!=""?'Event has been altered.':'Event has been created.'),queries(($aa!=""?"ALTER EVENT ".idf_escape($aa).$Qj.($aa!=$J["EVENT_NAME"]?"\nRENAME TO ".idf_escape($J["EVENT_NAME"]):""):"CREATE EVENT ".idf_escape($J["EVENT_NAME"]).$Qj)."\n".$Rk[$J["STATUS"]]." COMMENT ".q($J["EVENT_COMMENT"]).rtrim(" DO\n$J[EVENT_DEFINITION]",";").";"));}}$kh=false;if(!$J&&$aa!=""){$K=get_rows("SELECT * FROM information_schema.EVENTS WHERE EVENT_SCHEMA = ".q(DB)." AND EVENT_NAME = ".q($aa));$kh=!$K;$J=reset($K);}page_header(($aa!=""?'Alter event'.": ".h($aa):'Create event'),$i,"#events","",$kh,doc_link(['sql'=>"create-event.html"]));echo'
<form method="post">
<table class="layout">
<tr><th>Name<td><input name="EVENT_NAME" value="',h($J["EVENT_NAME"]),'" data-maxlength="64" autocapitalize="off">
<tr><th title="datetime">Start<td><input name="STARTS" value="',h("$J[EXECUTE_AT]$J[STARTS]"),'">
<tr><th title="datetime">End<td><input name="ENDS" value="',h($J["ENDS"]),'">
<tr><th>Every
<td><input type="number" name="INTERVAL_VALUE" value="',h($J["INTERVAL_VALUE"]),'" class="size"> ',html_select("INTERVAL_FIELD",$jf,$J["INTERVAL_FIELD"]),'<tr><th>Status<td>',html_select("STATUS",$Rk,$J["STATUS"]),'<tr><th>Comment<td><input name="EVENT_COMMENT" value="',h($J["EVENT_COMMENT"]),'" data-maxlength="64">
<tr><th><td>',checkbox("ON_COMPLETION","PRESERVE",$J["ON_COMPLETION"]=="PRESERVE",'On completion preserve'),'</table>
<p>';textarea("EVENT_DEFINITION",$J["EVENT_DEFINITION"]);echo'<p>
<input type=\'submit\' value=\'Save\'>
';if($aa!="")echo'<input type=\'submit\' name=\'drop\' value=\'Drop\'',confirm(sprintf('Drop %s?',$aa)),'>
';echo
input_token(),'</form>
';}elseif(isset($_GET["procedure"])){$ba=($_GET["name"]?:$_GET["procedure"]);$Hj=(isset($_GET["function"])?"FUNCTION":"PROCEDURE");$J=$_POST;$J["fields"]=(array)$J["fields"];if($_POST&&!process_fields($J["fields"])&&!$i){foreach($J["fields"]as$v=>$j){if($j["field"]=="")unset($J["fields"][$v]);}$_h=routine($_GET["procedure"],$Hj);$yh=($_h?routine_id($ba,$_h):"");$dh=routine_id($J["name"],$J);$Mb=create_routine($Hj,$J);$z=substr(ME,0,-1);$zg='Routine has been altered.';$k=$J["fields"];ksort($k);$k=array_values($k);$vj=false;if(JUSH=="pgsql"&&$_h){foreach($_h["fields"]as$q=>$j){if($j["default"]!=""&&$k[$q]["default"]==""){$vj=true;break;}}}if(!$_POST["drop"]&&$yh==$dh&&!$vj&&connection()->flavor!="mysql")queries_redirect($z,$zg,queries(substr_replace($Mb,(JUSH=="mssql"?' OR ALTER':' OR REPLACE'),6,0)));else{$yl="adminer_".uniqid();drop_create("DROP $Hj $yh",$Mb,"DROP $Hj $dh",create_routine($Hj,["name"=>$yl]+$J),"DROP $Hj ".routine_id($yl,$J),$z,'Routine has been dropped.',$zg,'Routine has been created.',$ba,$J["name"]);}}$kh=false;if(!$_POST&&$ba!=""){$J=routine($_GET["procedure"],$Hj);$kh=!$J;$J["name"]=$ba;}$Kj=strtolower($Hj);page_header(($ba!=""?(isset($_GET["function"])?'Alter function':'Alter procedure').": ".h($ba):(isset($_GET["function"])?'Create function':'Create procedure')),$i,"#routines","",$kh,doc_link(['sql'=>"create-procedure.html",'mariadb'=>"create-$Kj/",]));if(!$_POST&&$ba=="")$J["language"]="sql";$sb=(JUSH=="sql"?flat_collations():[]);$Ij=routine_languages();echo($sb?"<datalist id='collations'>".optionlist($sb)."</datalist>":""),'
<form method="post" id="form">
<p>Name: <input name="name" value="',h($J["name"]),'" data-maxlength="64" autocapitalize="off">
',($Ij?"<label>".'Language'.": ".html_select("language",array_keys($Ij),$J["language"],on('change','routineLanguage',$Ij))."</label>\n":""),'<input type=\'submit\' value=\'Save\'>
<div class="scrollable">
<table id="edit-fields" class="nowrap">
';edit_fields($J["fields"],$sb,$Hj);if(isset($_GET["function"])){echo"<tr><td>".'Return type';edit_type("returns",(array)$J["returns"],$sb,[],(JUSH=="pgsql"?["void","trigger"]:[]));}echo'</table>
',script("editFields();"),'</div>
<p>';textarea("definition",$J["definition"],20,80,($Ij[$J["language"]]?:JUSH));echo'<p>
<input type=\'submit\' value=\'Save\'>
';if($ba!="")echo'<input type=\'submit\' name=\'drop\' value=\'Drop\'',confirm(sprintf('Drop %s?',$ba)),'>
';$Lj=routine_options($Hj);if($Lj){$Lh=false;foreach($Lj
as$v=>$Fm){$h=($Fm?reset($Fm):"");$J["options"][$v]=idx($J["options"],$v,$h);if($J["options"][$v]!=$h)$Lh=true;}print_fieldset("options",'Options',$Lh);echo"<table class='layout'>\n";foreach($Lj
as$v=>$Fm){$Df="label-option-$v";$Gl=str_replace("_"," ",$v);$M=[];foreach($Fm
as$Y)$M[$Y]=(strpos($Y,"$Gl ")===0?substr($Y,strlen($Gl)+1):$Y);echo"<tr><th id='$Df'>$Gl<td>".($M?html_select("options[$v]",$M,$J["options"][$v],"",$Df):"<input name='options[$v]' value='".h($J["options"][$v])."' aria-labelledby='$Df' autocapitalize='off'>")."\n";}echo"</table>\n</div></fieldset>\n";}echo
input_token(),'</form>
';}elseif(isset($_GET["check"])){$a=$_GET["check"];$A="$_GET[name]";$J=$_POST;if($J&&!$i){$z=ME."table=".url_escape($a);$Bg='Check has been dropped.';$_g='Check has been altered.';$Ag='Check has been created.';if(JUSH=="sqlite"&&!(min_version(3.53)&&($A==""||idx(driver()->checkConstraints($a),$A)!=$A))){$ha=($J["drop"]?"":($J["name"]!=""?"CONSTRAINT ".idf_escape($J["name"])." ":"")."CHECK ($J[clause])");queries_redirect($z,($J["drop"]?$Bg:($A!=""?$_g:$Ag)),recreate_table($a,$a,[],[],[],"",[],"$A",$ha));}else{$ta="ALTER TABLE ".table($a);$fb=" CHECK ($J[clause])";$yl="adminer_".uniqid();drop_create("$ta DROP CONSTRAINT ".idf_escape($A),"$ta ADD".($J["name"]!=""?" CONSTRAINT ".idf_escape($J["name"]):"").$fb,"$ta DROP CONSTRAINT ".idf_escape($J["name"]),"$ta ADD CONSTRAINT ".idf_escape($yl).$fb,"$ta DROP CONSTRAINT ".idf_escape($yl),$z,$Bg,$_g,$Ag,$A,$J["name"]);}}$kh=false;if(!$J){$ib=driver()->checkConstraints($a);$kh=($A!=""&&!$ib[$A]);$J=["name"=>($A==""?object_name("CHECK",$a,[]):($ib[$A]!=$A?$A:"")),"clause"=>$ib[$A]];}page_header(($A!=""?'Alter check':'Create check'),$i,["table"=>$a],h($A!=""?$A:$a),$kh,doc_link(['sql'=>"create-table-check-constraints.html",'mariadb'=>"constraint/",]));echo'
<form method="post">
<p><label>Name: <input name="name" value="',h($J["name"]),'" data-maxlength="64" autocapitalize="off"></label>
<p>';textarea("clause",$J["clause"]);echo'<p><input type=\'submit\' value=\'Save\'>
';if($A!="")echo'<input type=\'submit\' name=\'drop\' value=\'Drop\'',confirm(sprintf('Drop %s?',$A)),'>
';echo
input_token(),'</form>
';}elseif(isset($_GET["trigger"])){$a=$_GET["trigger"];$A="$_GET[name]";$Vl=trigger_options();$J=trigger($A,$a);$kh=($A!=""&&!$J);$Wg=str_replace("{table}",$a,adminer()->namePattern("TRIGGER"));$J+=["Trigger"=>strtr($Wg,["{timing}"=>"b","{event}"=>"i","{columns}"=>"","{type}"=>"row"])];if($_POST){if(!$i&&in_array($_POST["Timing"],$Vl["Timing"])&&in_array($_POST["Event"],$Vl["Event"])&&in_array($_POST["Type"],$Vl["Type"])){$Bh=" ON ".table($a);$Gc="DROP TRIGGER ".idf_escape($A).(JUSH=="pgsql"?$Bh:"");$z=ME."table=".url_escape($a);if($_POST["drop"])query_redirect($Gc,$z,'Trigger has been dropped.');else{if($A!="")queries($Gc);queries_redirect($z,($A!=""?'Trigger has been altered.':'Trigger has been created.'),queries(create_trigger($Bh,$_POST)));if($A!="")queries(create_trigger($Bh,$J+["Type"=>reset($Vl["Type"])]));}}$J=$_POST;}page_header(($A!=""?'Alter trigger':'Create trigger'),$i,["table"=>$a],h($A!=""?$A:$a),$kh,doc_link(['sql'=>"create-trigger.html",]));$Zg=strtr(preg_quote($Wg),['\{timing\}'=>'[abi]','\{event\}'=>'[iud]*','\{columns\}'=>'.*','\{type\}'=>'(row|statement)']);$Ul=on('change','triggerChange',"^$Zg$",$Wg);$rh=on('input','triggerChange',"^$Zg$",$Wg);echo'
<form method="post" id="form">
<table class="layout">
<tr><th>Time
<td>',html_select("Timing",$Vl["Timing"],$J["Timing"],$Ul),'<tr><th>Event<td>',html_select("Event",$Vl["Event"],$J["Event"],$Ul),(in_array("UPDATE OF",$Vl["Event"])?" <input name='Of' value='".h($J["Of"])."' class='hidden'$rh>":""),'<tr><th>Type<td>',html_select("Type",$Vl["Type"],$J["Type"],$Ul),'<tr><th>Name<td><input name="Trigger" value="',h($J["Trigger"]),'" data-maxlength="64" autocapitalize="off">
</table>
',script("fire(qs('#form')['Timing'], 'change');"),'<p>';textarea("Statement",$J["Statement"]);echo'<p>
<input type=\'submit\' value=\'Save\'>
';if($A!="")echo'<input type=\'submit\' name=\'drop\' value=\'Drop\'',confirm(sprintf('Drop %s?',$A)),'>
';echo
input_token(),'</form>
';}elseif(isset($_GET["user"])){function
grant($ee,array$Ui,$d,$Bh){if(!$Ui)return
true;if($Ui==["ALL PRIVILEGES","GRANT OPTION"])return($ee=="GRANT"?queries("$ee ALL PRIVILEGES$Bh WITH GRANT OPTION"):queries("$ee ALL PRIVILEGES$Bh")&&queries("$ee GRANT OPTION$Bh"));return
queries("$ee ".preg_replace('~(GRANT OPTION)\([^)]*\)~','\1',implode("$d, ",$Ui).$d).$Bh);}function
queries_password($Sd,$ym,$ri){remember_query(sprintf($Sd,$ym,"<password>"));return
connection()->query(sprintf($Sd,$ym,q($ri)));}$da=$_GET["user"];$Ui=[""=>["All privileges"=>""]];foreach(get_rows("SHOW PRIVILEGES")as$J){foreach(explode(",",($J["Privilege"]=="Grant option"?"":$J["Context"]))as$Gb)$Ui[$Gb=="File access on server"?"Server Admin":$Gb][$J["Privilege"]]=$J["Comment"];}unset($Ui["Server Admin"]["Usage"]);foreach($Ui["Tables"]as$v=>$X)unset($Ui["Databases"][$v]);$ch=[];if($_POST){foreach($_POST["objects"]as$v=>$X)$ch[$X]=(array)$ch[$X]+idx($_POST["grants"],$v,[]);}$fe=[];$H=(isset($_GET["host"])?connection()->query("SHOW GRANTS FOR ".q($da)."@".q($_GET["host"])):null);$kh=(isset($_GET["host"])&&!$H);if($H){while($J=$H->fetch_row()){if(preg_match('~GRANT (.*) ON (.*) TO ~',$J[0],$_)&&preg_match_all('~ *([^(,]*[^ ,(])( *\([^)]+\))?~',$_[1],$hg,PREG_SET_ORDER)){foreach($hg
as$X){if($X[1]!="USAGE")$fe["$_[2]$X[2]"][$X[1]]=true;if(preg_match('~ WITH GRANT OPTION~',$J[0]))$fe["$_[2]$X[2]"]["GRANT OPTION"]=true;}}}}if($_POST&&!$i){$Ah=(isset($_GET["host"])?q($da)."@".q($_GET["host"]):"''");if($_POST["drop"])query_redirect("DROP USER $Ah",ME."privileges=",'User has been dropped.');else{$gh=q($_POST["user"])."@".q($_POST["host"]);$ri=$_POST["pass"];$Ob=false;$H=true;if($Ah!=$gh){$Ob=queries_password("CREATE USER %s IDENTIFIED BY ".($_POST["hashed"]?"PASSWORD %s":"%s"),$gh,$ri);$H=$Ob;}elseif($ri!="")$H=queries_password("SET PASSWORD FOR %s = ".(min_version(8,99)||$_POST["hashed"]?"%s":"PASSWORD(%s)"),$gh,$ri);if($H){$Dj=[];foreach($ch
as$ph=>$ee){if(isset($_GET["grant"]))$ee=array_filter($ee);$ee=array_keys($ee);if(isset($_GET["grant"]))$Dj=array_diff(array_keys(array_filter($ch[$ph],'strlen')),$ee);elseif($Ah==$gh){$xh=array_keys((array)$fe[$ph]);$Dj=array_diff($xh,$ee);$ee=array_diff($ee,$xh);unset($fe[$ph]);}if(preg_match('~^(.+)\s*(\(.*\))?$~U',$ph,$_)&&(!grant("REVOKE",$Dj,$_[2]," ON $_[1] FROM $gh")||!grant("GRANT",$ee,$_[2]," ON $_[1] TO $gh"))){$H=false;break;}}}if($H&&isset($_GET["host"])){if($Ah!=$gh)queries("DROP USER $Ah");elseif(!isset($_GET["grant"])){foreach($fe
as$ph=>$Dj){if(preg_match('~^(.+)(\(.*\))?$~U',$ph,$_))grant("REVOKE",array_keys($Dj),$_[2]," ON $_[1] FROM $gh");}}}if($H&&!Queries::$queries)redirect(ME."privileges=");queries_redirect(ME."privileges=",(isset($_GET["host"])?'User has been altered.':'User has been created.'),$H);if($Ob)connection()->query("DROP USER $gh");}}page_header((isset($_GET["host"])?'Username'.": ".h("$da@$_GET[host]"):'Create user'),$i,["privileges"=>['','Privileges']],"",$kh,doc_link(['sql'=>"grant.html",'mariadb'=>"grant"]));$J=$_POST;if($J)$fe=$ch;else{$J=$_GET+["host"=>get_val("SELECT SUBSTRING_INDEX(CURRENT_USER, '@', -1)")];$fe[(DB==""||$fe?"":idf_escape(addcslashes(DB,"%_\\"))).".*"]=[];}echo'<form method="post">
<table class="layout">
<tr><th>Server<td><input name="host" data-maxlength="60" value="',h($J["host"]),'" autocapitalize="off">
<tr><th>Username<td><input name="user" data-maxlength="80" value="',h($J["user"]),'" autocapitalize="off">
<tr><th>Password<td><input name="pass" id="pass" value="',h($J["pass"]),'" autocomplete="new-password">
',($J["hashed"]?"":script("typePassword(qs('#pass'));")),(min_version(8,99)?"":checkbox("hashed",1,$J["hashed"],'Hashed',on('click','hashedClick'))),'</table>

',"<table class='odds'>\n","<thead><tr><th colspan='2'>".'Privileges';$q=0;foreach($fe
as$ph=>$ee){echo'<th>'.($ph!="*.*"?"<input name='objects[$q]' value='".h($ph)."' size='10' autocapitalize='off'>":input_hidden("objects[$q]","*.*")."*.*");$q++;}echo"<tbody>\n";foreach([""=>"","Server Admin"=>'Server',"Databases"=>'Database',"Tables"=>'Table',"Procedures"=>'Routine',]as$Gb=>$nc){foreach((array)$Ui[$Gb]as$Ti=>$wb){echo"<tr><td".($nc?">$nc<td":" colspan='2'").' lang="en" title="'.h($wb).'">'.h($Ti);$q=0;foreach($fe
as$ph=>$ee){$A="'grants[$q][".h(strtoupper($Ti))."]'";$Y=$ee[strtoupper($Ti)];if($Gb=="Server Admin"&&$ph!=(isset($fe["*.*"])?"*.*":".*"))echo"<td>";elseif(isset($_GET["grant"]))echo"<td><select name=$A><option><option value='1'".($Y?" selected":"").">".'Grant'."<option value='0'".($Y=="0"?" selected":"").">".'Revoke'."</select>";else
echo"<td align='center'><label class='block'>","<input type='checkbox' name=$A value='1'".($Y?" checked":"").($Ti=="All privileges"?" id='grants-$q-all'":($Ti=="Grant option"?"":on('click','grantsClick',"grants-$q-all"))).">","</label>";$q++;}}}echo"</table>\n",'<p>
<input type=\'submit\' value=\'Save\'>
';if(isset($_GET["host"]))echo'<input type=\'submit\' name=\'drop\' value=\'Drop\'',confirm(sprintf('Drop %s?',"$da@$_GET[host]")),'>
';echo
input_token(),'</form>
';}elseif(isset($_GET["processlist"])){if(support("kill")){if($_POST&&!$i){$Cf=0;foreach((array)$_POST["kill"]as$X){if(adminer()->killProcess($X))$Cf++;}queries_redirect(ME."processlist=",lang_format(['%d process has been killed.','%d processes have been killed.'],$Cf),$Cf||!$_POST["kill"]);}}page_header('Process list',$i);echo'
<form method="post">
<div class="scrollable">
<table class="nowrap checkable odds"',on('click','tableClick').on('dblclick','tableClick'),'>
';$q=-1;foreach(adminer()->processList()as$q=>$J){if(!$q){echo"<thead><tr lang='en'>".(support("kill")?"<td class='hover'>":"");foreach($J
as$v=>$X)echo"<th>$v".doc_link(['sql'=>"show-processlist.html#processlist_".strtolower($v),]);echo"<tbody>\n";}$Ke=(JUSH=="sql"?"Id":"pid");echo"<tr>".(support("kill")?"<td class='hover'>".checkbox("kill[]",$J[$Ke],0,"","","","process-$q"):"");foreach($J
as$v=>$X)echo"<td".($v==$Ke?" id='process-$q'":"").">".($X!=""&&((JUSH=="sql"&&$v=="Info"&&preg_match("~Query|Killed~",$J["Command"]))||(JUSH=="pgsql"&&$v=="query")||(JUSH=="oracle"&&$v=="sql_text"))?"<code class='sql jush-".JUSH."' data-full='".h($X)."'>".shorten_utf8($X,100,"</code>").' <a href="'.h(($J["db"]!=""?preg_replace('~&db=[^&]*~','',ME)."db=".url_escape($J["db"])."&":ME)."sql=".url_escape($X)).'">'.'Clone'.'</a>'.' '.copy_icon():h($X));echo"\n";}echo'</table>
</div>
<p>
',script("copyCode(qsl('table'));");if(support("kill"))echo
format_number($q+1)."/".sprintf('%d in total',max_connections()),"<p><input type='submit' value='".'Kill'."'>\n";echo
input_token(),'</form>
',script("tableCheck();");}elseif($_GET["select"]!=""){$a=$_GET["select"];$T=table_status1($a);$u=indexes($a);$k=fields($a);$Rd=column_foreign_keys($a);$wh=$T["Oid"];$Fj=[];$d=[];$Wj=[];$Nh=[];$Bl=null;foreach($k
as$v=>$j){$A=adminer()->fieldName($j);$Yg=html_entity_decode(strip_tags($A),ENT_QUOTES);if(isset($j["privileges"]["select"])&&$A!=""){$d[$v]=$Yg;if(is_shortable($j))$Bl=adminer()->selectLengthProcess();}if(isset($j["privileges"]["where"])&&$A!="")$Wj[$v]=$Yg;if(isset($j["privileges"]["order"])&&$A!="")$Nh[$v]=$Yg;$Fj+=$j["privileges"];}list($M,$p)=adminer()->selectColumnsProcess($d,$u);$M=array_unique($M);$p=array_unique($p);$qf=count($p)<count($M);$Z=adminer()->selectSearchProcess($k,$u,$T);$C=adminer()->selectOrderProcess($k,$u);if($qf){$C=array_values(array_filter($C,function($X)use($M){return
in_array(preg_replace('~ DESC( NULLS LAST)?$~','',$X),$M);}));}$x=adminer()->selectLimitProcess();if($_GET["val"]&&is_ajax()){header("Content-Type: text/plain; charset=utf-8");foreach($_GET["val"]as$hm=>$J){$pb=bracket_escape(key($J),true);$_a=convert_field($k[$pb]);$M=[$_a?:idf_escape($pb)];$Z[]=where_check(bracket_escape($hm,true),$k);$I=driver()->select($a,$M,$Z,$M);if($I)echo
first($I->fetch_row());}exit;}$Qi=$jm=[];foreach($u
as$t){if($t["type"]=="PRIMARY"){$Qi=array_flip($t["columns"]);$jm=($M?$Qi:[]);foreach($jm
as$v=>$X){if(in_array(idf_escape($v),$M))unset($jm[$v]);}break;}}if($wh&&!$Qi){$Qi=$jm=[$wh=>0];$u[]=["type"=>"PRIMARY","columns"=>[$wh]];}if($_POST&&!$i){$Qm=$Z;if(!$_POST["all"]&&is_array($_POST["check"])){$ib=[];foreach($_POST["check"]as$fb)$ib[]=where_check($fb,$k);$Qm[]="((".implode(") OR (",$ib)."))";}$Sm=$Qm;$Qm=($Qm?"\nWHERE ".implode(" AND ",$Qm):"");if($_POST["export"]){save_settings(["output"=>$_POST["output"],"format"=>$_POST["format"]],"adminer_import");dump_headers($a);adminer()->dumpTable($a,"");$ck=($M?:["*"]);$Ib=convert_fields($d,$k,$M);if($Ib)$ck[]=substr($Ib,2);$G="";if(is_array($_POST["check"])&&!$Qi){$Wd=implode(", ",$ck)."\nFROM ".table($a);$ie=($p&&$qf?"\nGROUP BY ".implode(", ",$p):"").($C?"\nORDER BY ".implode(", ",$C):"");$em=[];foreach($_POST["check"]as$X)$em[]="(SELECT".limit($Wd,"\nWHERE ".($Z?implode(" AND ",$Z)." AND ":"").where_check($X,$k).$ie,1).")";$G=implode(" UNION ALL ",$em);}adminer()->dumpData($a,"table",$G,$ck,$Sm,($qf?$p:[]),$C);adminer()->dumpFooter();exit;}if(!adminer()->selectEmailProcess($Z,$Rd)){if($_POST["save"]||$_POST["delete"]){$H=true;$ma=0;$Oa=false;$O=[];if(!$_POST["delete"]){foreach($k
as$A=>$X){$s=bracket_escape($A);if(isset($_POST["fields"][$s])||$_FILES["fields-$s"]){$X=process_input($k[$A]);if($X!==null&&($_POST["clone"]||$X!==false))$O[idf_escape($A)]=($X!==false?$X:idf_escape($A));}}}if($_POST["delete"]||$O){$G=($_POST["clone"]?"INTO ".table($a)." (".implode(", ",array_keys($O)).")\nSELECT ".implode(", ",$O)."\nFROM ".table($a):"");if($_POST["all"]||($Qi&&is_array($_POST["check"]))||$qf){$H=($_POST["delete"]?driver()->delete($a,$Qm):($_POST["clone"]?queries("INSERT $G$Qm".driver()->insertReturning($a)):driver()->update($a,$O,$Qm)));$ma=connection()->affected_rows;if(is_object($H))$ma+=$H->num_rows;}else{$Oa=count((array)$_POST["check"])>1&&driver()->begin();foreach((array)$_POST["check"]as$X){$Pm="\nWHERE ".($Z?implode(" AND ",$Z)." AND ":"").where_check($X,$k);$H=($_POST["delete"]?driver()->delete($a,$Pm,1):($_POST["clone"]?queries("INSERT".limit1($a,$G,$Pm)):driver()->update($a,$O,$Pm,1)));if(!$H)break;$ma+=connection()->affected_rows;}if($Oa&&$H&&!driver()->commit())$H=false;}}$zg=lang_format(['%d item has been affected.','%d items have been affected.'],$ma);if($_POST["clone"]&&$H&&$ma==1){$Nf=last_id($H);if($Nf)$zg=sprintf('Item%s has been inserted.'," $Nf");}queries_redirect(remove_from_uri($_POST["all"]&&$_POST["delete"]?"page|next":""),$zg,$H);if($Oa)driver()->rollback();if(!$_POST["delete"]){$Hi=(array)$_POST["fields"];edit_form($a,array_intersect_key($k,$Hi),$Hi,!$_POST["clone"],$i);page_footer();exit;}}elseif(!$_POST["import"]){$H=true;$ma=0;$Oa=count((array)$_POST["val"])>1&&driver()->begin();foreach((array)$_POST["val"]as$hm=>$J){$O=[];foreach($J
as$v=>$X){$v=bracket_escape($v,true);$O[idf_escape($v)]=(preg_match('~char|text|string~',$k[$v]["type"])||$X!=""?adminer()->processInput($k[$v],$X):"NULL");}$H=driver()->update($a,$O," WHERE ".($Z?implode(" AND ",$Z)." AND ":"").where_check(bracket_escape($hm,true),$k),($qf||$Qi?0:1)," ");if(!$H)break;$ma+=connection()->affected_rows;}if($Oa)$H=$H&&driver()->commit();queries_redirect(remove_from_uri(),lang_format(['%d item has been affected.','%d items have been affected.'],$ma),$H);if($Oa)driver()->rollback();}else{save_settings(["format"=>$_POST["separator"]],"adminer_import");$Ed=get_file("csv_file",true);if(!is_string($Ed))$i=upload_error($Ed);elseif(!preg_match('~~u',$Ed))$i='File must be in UTF-8 encoding.';else{$tb=array_keys($k);$hk=($_POST["separator"]=="csv"?",":($_POST["separator"]=="tsv"?"\t":";"));$Sb=parse_csv($Ed,$hk);$ma=count($Sb);driver()->begin();$K=[];foreach($Sb
as$v=>$Fm){if(!$v&&(driver()->primary!=""||!array_diff($Fm,$tb))){$tb=$Fm;$ma--;}else{$O=[];foreach($Fm
as$q=>$pb){$j=idx($k,$tb[$q],["null"=>true]);$O[idf_escape($tb[$q])]=($pb==""&&$j["null"]?"NULL":q(csv_value($pb)));}$K[]=$O;}}$H=(!$K||driver()->insertUpdate($a,$K,$Qi));if($H)driver()->commit();queries_redirect(remove_from_uri("page|next"),lang_format(['%d row has been imported.','%d rows have been imported.'],$ma),$H);driver()->rollback();}}}}$jl=adminer()->tableName($T);if(is_ajax()){page_headers();ob_start();}else
page_header('Select'.": $jl",$i,[],"",(!$k&&support("table")),($k?doc_link([JUSH=>driver()->tableHelp($a,is_view($T))]):""));$O=null;if(isset($Fj["insert"])||!support("table")){$O="";foreach((array)$_GET["where"]as$X){$Y=$X["val"];if(is_array($Y))$Y=(count($Y)==1&&preg_match('~^val-(.*)~s',reset($Y),$_)?$_[1]:"");if($X["col"]!=""&&$Y!=""&&($X["op"]=="="||(!$X["op"]&&(is_array($X["val"])||!preg_match('~[_%]~',$Y)))))$O
.="&set[".url_escape(bracket_escape($X["col"]))."]=".url_escape($Y);}}adminer()->selectLinks($T,$O);if(!$d&&support("table"))echo"<p class='error'>".'Unable to select the table.'."\n";else{echo"<form id='form'>\n","<div hidden>";hidden_fields_get();echo(DB!=""?input_hidden("db",DB).(isset($_GET["ns"])?input_hidden("ns",$_GET["ns"]):""):""),input_hidden("select",$a),"</div>\n";adminer()->selectColumnsPrint($M,$d);adminer()->selectSearchPrint($Z,$Wj,$u,$T);adminer()->selectOrderPrint($C,$Nh,$u);adminer()->selectLimitPrint($x);if($Bl!==null)adminer()->selectLengthPrint($Bl);adminer()->selectActionPrint($u);$Fk=[];foreach((array)$_GET["where"]as$X){if($X["op"]=="SQL")$Fk[]=$X["val"];}$Kk=($Fk&&$_SERVER["HTTP_SEC_FETCH_SITE"]!="same-origin"?hash_hmac('sha256',json_encode([$a,$Fk]),$_SESSION["token"]):"");echo($Kk?input_hidden("sql_sig",$Kk):""),"</form>\n";if($Kk&&$_GET["sql_sig"]!==$Kk){echo"<p class='error'>".'Invalid CSRF token. Submit the form again.'.' '.'If you did not send this request from Adminer, close this page.'."\n";page_footer();exit;}$D=$_GET["page"];$Ud=null;if($D=="last"){$Ud=get_val(count_rows($a,$Z,$qf,$p));$D=floor(max(0,intval($Ud)-1)/$x);}$bk=$M;$he=$p;if(!$bk){$bk[]="*";$Ib=convert_fields($d,$k,$M);if($Ib)$bk[]=substr($Ib,2);}foreach($M
as$v=>$X){$j=$k[idf_unescape($X)];if($j&&($_a=convert_field($j)))$bk[$v]="$_a AS $X";}if(JUSH=="pgsql"||JUSH=="mssql"){foreach((array)$_GET["columns"]as$v=>$X){if(isset($bk[$v])&&$X["fun"])$bk[$v].=" AS ".idf_escape(apply_sql_function($X["fun"],($X["col"]!=""?$X["col"]:"*")));}}if(!$qf&&$jm){foreach($jm
as$v=>$X){$bk[]=idf_escape($v);if($he)$he[]=idf_escape($v);}}$H=driver()->select($a,$bk,$Z,$he,$C,$x,$D,true);if(!is_object($H))echo"<p class='error'>".(adminer()->error()?:'Unknown error.')."\n";else{$Tc=[];$K=[];while($J=$H->fetch_assoc()){if($D&&JUSH=="oracle")unset($J["RNUM"]);$K[]=$J;}$te=($x&&(support("cursor")?$_GET["next"]!="":count($K)>=$x));if(is_ajax()&&$te)header("X-Next-Page: ".pagination_href($D+1));if($_GET["modify"]&&$K){$qg=max_input_vars(count($K[0])+1,20);echo($qg&&count($K)>$qg?"<p class='error'>".max_input_vars_error()."\n":"");}echo"<form method='post' enctype='multipart/form-data'".on_upload_progress($pm).">\n";if($_GET["page"]!="last"&&$x&&$p&&$qf&&JUSH=="sql")$Ud=get_val(" SELECT FOUND_ROWS()");if(!$K)echo"<p class='message'>".'No rows.'."\n";else{$Ka=adminer()->backwardKeys($a,$jl);$Bj=[];reset($M);foreach($K[0]as$v=>$X){if(!isset($jm[$v])){$X=idx($_GET["columns"],key($M))?:[];$Bj[$v]=["fun"=>$X["fun"],"col"=>($M?$X["col"]:$v)];next($M);}}echo"<div class='scrollable'>","<table id='table' class='nowrap checkable odds'".on('click','tableClick').on('dblclick','tableClick').on('keydown','editingKeydown').">\n","<thead><tr>".(!$p&&$M?"":"<td class='hover check sticky'><input type='checkbox' id='all-page' class='jsonly' title='".'All rows on this page'."'".on('click','formCheck','^check').">");$ah=[];$kj=1;foreach($Bj
as$v=>$X){$j=$k[$X["col"]];$A=($j?adminer()->fieldName($j,$kj):($X["fun"]?($X["col"]!=""?h($X["col"]):"*"):h($v)));if($A!=""){$kj++;$ah[$v]=$A;$c=idf_escape($v);$He=remove_from_uri('(order|desc)[^=]*|page|next').'&order[0]='.url_escape($v);$nc="&desc[0]=1";$zk=preg_replace('~ DESC( NULLS LAST)?$~','',$C[0]);$Ak=($zk==$c||$zk==$v);echo"<th id='th[".h(bracket_escape($v))."]'".($Ak?" aria-sort='".($zk==$C[0]?"ascending":"descending")."'":"").">";$ae=apply_sql_function(h($X["fun"]),$A);$_k=isset($j["privileges"]["order"])||$X["fun"];echo($_k?"<a href='".h($He.($Ak&&$zk==$C[0]?$nc:''))."'>$ae</a>":$ae),doc_link([JUSH=>idx($j,"doc")]);$yg=($_k?"<a href='".h($He.$nc)."' title='".'descending'."' class='text'> ↓</a>":'');if(!$X["fun"]&&isset($j["privileges"]["where"]))$yg
.="<a href='#fieldset-search' title='".'Search'."' class='text jsonly'".on('click','selectSearch',$v)."> =</a>";echo($yg?"<span class='column'>$yg</span>":"");}}$Uf=[];if($_GET["modify"]){foreach($K
as$J){foreach($J
as$v=>$X)$Uf[$v]=max($Uf[$v],min(40,utf8_length((string)$X)));}}$Ce=[];$Be=[];foreach((array)$_GET["where"]as$X){$X+=["col"=>"","op"=>"","val"=>""];$pb=$X["col"];$Vj=$X["val"];if(!is_array($Vj)&&($Vj!=""||preg_match('~NULL$~',$X["op"]))&&(!$X["op"]||in_array($X["op"],adminer()->operators($T)))){$Wf=strtr(preg_quote($Vj),["%"=>".*?","_"=>"."]);$xi=["LIKE %%"=>$Wf,"ILIKE %%"=>$Wf,"REGEXP"=>$Vj]+(JUSH=="pgsql"?["~"=>$Vj,"~*"=>$Vj]:[])+($pb!=""?[]:["="=>'^'.preg_quote($Vj).'\z',"IN"=>'^(?:'.implode("|",array_map('preg_quote',array_map('trim',explode(",",$Vj)))).')\z',"LIKE"=>"^$Wf\\z","ILIKE"=>"^$Wf\\z","FIND_IN_SET"=>'(?<=^|,)'.preg_quote($Vj).'(?=,|\z)',]);foreach(($pb!=""?[$pb=>$k[$pb]]:$k)as$A=>$j){if($pb!=""||is_searchable($j,$X)){$Dh=$X["op"]?:(!preg_match('~'.text_type().'~',$j["type"])?"IN":(preg_match('~%~',$Vj)?"LIKE":"LIKE %%"));if(isset($xi[$Dh])){$lb=preg_match('~^ILIKE|\*$~',$Dh)||($Dh!="~"&&preg_match('~^(sql|mssql|sqlite)$~',JUSH));$Ce[$A][]="(?".($lb?"i":"").":$xi[$Dh])";}elseif($Dh=="IS NULL"&&$pb=="")$Be[$A]=true;}}}}echo($Ka?"<th>".'Relations':"")."<tbody>\n";$Al=h(remove_from_uri("text_length")."&text_length=");if(is_ajax())ob_end_clean();foreach(adminer()->rowDescriptions($K,$Rd)as$Tg=>$J){$gm=unique_array($K[$Tg],$u);$re=($gm||$qf);if(!$gm){$gm=[];foreach($K[$Tg]as$v=>$X){if(!in_array(idx(idx($Bj,$v,[]),"fun"),driver()->grouping))$gm[$v]=$X;}}$hm="";$q=0;foreach($gm
as$v=>$X){$Aj=idx($Bj,$v,[]);if($M&&$Aj&&!isset($k[$Aj["col"]]))continue;$ae=idx($Aj,"fun","");$pb=($ae?$Aj["col"]:$v);$j=(array)$k[$pb];$pf=is_blob($j);if(!$ae&&strlen($X)>64&&driver()->md5(idf_escape($pb),$j)){$ae="md5";$X=md5($pf?(string)driver()->value($X,$j):$X);}if($ae){$hm
.="&fun[$q]=".url_escape($ae)."&col[$q]=".url_escape($pb).($X!==null?"&val[$q]=".url_escape($X===false?"f":$X):"");$q++;}else$hm
.="&".($X!==null?"where[".url_escape(bracket_escape($pb))."]=".url_escape($X===false?"f":$X):"null[]=".url_escape($pb));}$s=bracket_escape($hm);$Ef=function($v)use($s){$r="val[$s][".bracket_escape($v)."]";return(preg_match('~\s~',$r)?"":h($r));};$Ff=array_filter(array_map($Ef,($re?array_keys(array_intersect_key($gm,$ah)):[])));if(!$Ff&&$ah)$Ff=array_filter([$Ef(key($ah))]);$Ff=implode(" ",$Ff);echo"<tr>".(!$p&&$M?"":"<td class='hover check sticky'>".($qf||information_schema(DB)?"":"<a href='".h(ME."edit=".url_escape($a).$hm)."' class='edit'".($Ff?" id='edit-$Tg' aria-labelledby='edit-$Tg $Ff'":"").">".'edit'."</a> ").checkbox("check[]",substr($hm,1),in_array(substr($hm,1),(array)$_POST["check"]),"","","",$Ff));foreach($J
as$v=>$X){if(isset($ah[$v])){$ae=$Bj[$v]["fun"];$pb=$Bj[$v]["col"];$j=(array)$k[$v];if($X!=""&&(!isset($Tc[$v])||$Tc[$v]!=""))$Tc[$v]=(is_mail($X)?$ah[$v]:"");$y="";if(is_blob($j)&&$X!="")$y=ME.'download='.url_escape($a).'&field='.url_escape($v).$hm;if(!$y&&$X!==null){foreach((array)$Rd[$v]as$m){if(count($Rd[$v])==1||end($m["source"])==$v){$y="";foreach($m["source"]as$q=>$Bk)$y
.=where_link($q,$m["target"][$q],$K[$Tg][$Bk]);$y=($m["db"]!=""?preg_replace('~&db=[^&]*~',"&db=".url_escape($m["db"]),ME):ME).'select='.url_escape($m["table"]).$y;if($m["ns"]!="")$y=preg_replace('~&ns=[^&]*~',"&ns=".url_escape($m["ns"]),$y);if(count($m["source"])==1)break;}}}if($ae=="count"&&$pb==""){$y=ME."select=".url_escape($a);$q=0;foreach((array)$_GET["where"]as$W){if(!array_key_exists($W["col"],$gm))$y
.=where_link($q++,$W["col"],$W["val"],$W["op"]);}foreach($gm
as$_f=>$W){if(idx(idx($Bj,$_f,[]),"fun")){$y="";break;}$y
.=where_link($q++,$_f,$W);}}$Ie=select_value($X,$y,$j,$Bl,($ae?[]:idx($Ce,$v,[])));if($X===null&&!$ae&&isset($Be[$v]))$Ie="<mark>$Ie</mark>";$s=bracket_escape($hm);$r=h("val[$s][".bracket_escape($v)."]");$Ji=idx(idx($_POST["val"],$s),bracket_escape($v));$mm=idx($j["privileges"],"update")&&!is_identity_always($j);$Oc=$K[$Tg][$v];$Pc=!is_array($J[$v])&&!is_blob($j)&&is_utf8($Oc)&&!$ae&&!$j["generated"]&&$mm;$V=($ae=="min"||$ae=="max"?$k[$pb]["type"]:$j["type"]);$_l=preg_match('~text|json|lob~',$V);$rf=preg_match(number_type(),$V)||preg_match('~^(avg|ceil|char_length|count|count distinct|floor|len|length|round|sum|time_to_sec)$~',$ae);echo"<td id='$r'".($rf&&($X===null||is_numeric(strip_tags($Ie))||$V=="money")?" class='number'":"");if(($_GET["modify"]&&$Pc&&$Oc!==null)||$Ji!==null){$ne=h($Ji!==null?$Ji:$Oc);echo">".($_l?"<textarea name='$r' cols='30' rows='".(substr_count($Oc,"\n")+1)."'>\n$ne</textarea>":"<input name='$r' value='$ne' size='$Uf[$v]'>");}else{$eg=(strpos($Ie,"<i>…</i>")!==false);if($eg&&!$ae&&$j&&$X===$Oc)$Ie=preg_replace('~<i>…</i>((</\w+>)*)$~',"\\1<a href='".addcslashes($Al,'\\$')."'".on('click','selectLoadText').">…</a>",$Ie);$Nc=adminer()->editVal($Oc,$j);echo($mm?" data-text='".($eg?2:($_l?1:0))."'".($Pc?"":" data-warning='".'Use the edit link to modify this value.'."'").($Pc&&!$eg&&html_entity_decode(strip_tags($Ie),ENT_QUOTES,"UTF-8")!==$Nc?" data-value='".h($Nc)."'":""):"").">$Ie";}}}if($Ka)echo"<td>";adminer()->backwardKeysPrint($Ka,$K[$Tg]);echo"</tr>\n";}if(is_ajax())exit;echo"</table>\n","</div>\n";}if(!is_ajax()){$la=get_settings("adminer_import");if($K||$D||$te){$ld=true;if($_GET["page"]!="last"){if(!$x||(count($K)<$x&&($K||!$D)))$Ud=($D?$D*$x:0)+count($K);elseif(JUSH!="sql"||!$qf){$Ud=($qf?null:found_rows($T,$Z));$ld=!driver()->hasEstimatedRows();if($Ud===null||(!$ld&&$Ud<max(1e4,2*($D+1)*$x))){$Ud=first(slow_query(count_rows($a,$Z,$qf,$p)));$ld=true;}}}if(!support("cursor"))$te=(($Ud===false?count($K)+1:$Ud-$D*$x)>$x);$di=($x&&($te||$D));if($di)echo($te?'<p><a href="'.h(pagination_href($D+1)).'" class="loadmore"'.on('click','selectLoadMore','Loading…').'>'.'Load more data'.'</a>':''),"\n";echo"<div class='footer'><div>\n";if($di){$og=($Ud===false?$D+($K?(count($K)>=$x?2:1):0):floor(($Ud-1)/$x));echo"<fieldset><legend>".'Page'."</legend>";if(!support("cursor")){echo
pagination(0,$D).($D>5?" …":"");for($q=max(1,$D-4);$q<min($og,$D+5);$q++)echo
pagination($q,$D);if($og>0)echo($D+5<$og?" …":""),($ld&&$Ud!==false?pagination($og,$D):" <a href='".h(remove_from_uri("page")."&page=last")."' title='~$og'>".'last'."</a>");}else
echo
pagination(0,$D).($D>1?" …":""),($D?pagination($D,$D):""),($te?pagination($D+1,$D)." …":"");echo"</fieldset>\n";}echo"<fieldset>","<legend>".'Whole result'."</legend>";$vc=($ld?"":"~ ").$Ud;$Df=($Ud!==false?($ld?"":"~ ").lang_format(['%d row','%d rows'],$Ud):"");echo
checkbox("all",1,0,$Df,on('click','countRows',$vc))."\n","</fieldset>\n";if(adminer()->selectCommandPrint())echo'<fieldset',($_GET["modify"]?'':" title='".'Ctrl+click on a value to modify it.'."'"),'>
<legend><a href=\'',h($_GET["modify"]?remove_from_uri("modify"):relative_uri()."&modify=1"),'\'>Modify</a></legend><div>
<input type=\'submit\' id=\'save\' value=\'Save\'',($_GET["modify"]||$_POST["val"]?'':" class='jsonly' disabled"),'>
</div></fieldset>

<fieldset><legend>Selected <span id="selected"></span></legend><div>
<input type=\'submit\' name=\'edit\' value=\'Edit\'>
',(support("sql")?"<input type='submit' name='clone' value='".'Clone'."'>\n":""),'<input type=\'submit\' name=\'delete\' value=\'Delete\'',confirm(),'>
</div></fieldset>
';$Sd=adminer()->dumpFormat();foreach((array)$_GET["columns"]as$c){if($c["fun"]||($c["col"]!=""&&!isset($k[$c["col"]]))){unset($Sd['sql']);break;}}if($Sd){print_fieldset("export",'Export'." <span id='selected2'></span>");$ai=adminer()->dumpOutput();echo($ai?html_select("output",$ai,$la["output"])." ":""),html_select("format",$Sd,$la["format"])," <input type='submit' name='export' value='".'Export'."'>\n","</div></fieldset>\n";}adminer()->selectEmailPrint(array_filter($Tc,'strlen'),$d);echo"</div></div>\n";}if(adminer()->selectImportPrint())echo"<p>","<a href='#import' class='toggle'>".'Import'."</a>","<span id='import'".($_POST["import"]?"":" class='hidden'").">: ",($pm?input_hidden(ini_get("session.upload_progress.name"),$pm):""),file_input(" name='csv_file'"," ".html_select("separator",["csv"=>"CSV,","csv;"=>"CSV;","tsv"=>"TSV"],$la["format"])." <input type='submit' name='import' value='".'Import'."'>".($pm?" <progress class='jsonly hidden' max='1' value='0'></progress>":"")),"</span>";echo
input_token(),"</form>\n",(!$p&&$M?"":script("tableCheck();"));}}}if(is_ajax()){ob_end_clean();exit;}}elseif(isset($_GET["variables"])){$Q=isset($_GET["status"]);page_header($Q?'Status':'Variables');$Gm=($Q?adminer()->showStatus():adminer()->showVariables());if(!$Gm)echo"<p class='message'>".'No rows.'."\n";else{echo"<table>\n";foreach($Gm
as$J){echo"<tr>";$v=array_shift($J);echo"<th><code class='jush-".JUSH.($Q?"status":"set")."'>".h($v)."</code>";foreach($J
as$X)echo"<td>".nl_br(h($X));}echo"</table>\n";}}elseif(isset($_GET["script"])){header("Content-Type: application/json; charset=utf-8");if($_GET["script"]=="db"){$Zk=["Data_length"=>0,"Index_length"=>0,"Data_free"=>0];foreach(table_status()as$A=>$T){json_row("Comment-$A",h($T["Comment"]).($T["Error"]?" <span class='error'>".h($T["Error"])."</span>":""));if(!is_view($T)||preg_match('~materialized~i',$T["Engine"])){foreach(["Engine","Collation"]as$v)json_row("$v-$A",h($T[$v]));foreach(array_keys($Zk+["Auto_increment"=>0,"Rows"=>0])as$v){if(array_key_exists($v,$T))json_row("$v-$A",format_status($T,$v));if($T[$v]!=""&&isset($Zk[$v]))$Zk[$v]+=($T["Engine"]!="InnoDB"||$v!="Data_free"?$T[$v]:0);}}}if(function_exists('Adminer\db_status'))$Zk=db_status();foreach($Zk
as$v=>$X)json_row("sum-$v",adminer()->formatSizeValue($X));json_row("");}else{foreach(count_tables(adminer()->databases(false))as$g=>$X){json_row("tables-$g",format_number($X));json_row("size-$g",db_size($g));}json_row("");}exit;}else{if(!isset($_GET["select"])&&support("single_table")){$U=tables_list();if($U)redirect(ME.(support("table")?"table=":"select=").url_escape(key($U)));}$vg=ME.(isset($_GET["select"])?"select=&":"");$sl=array_merge((array)$_POST["tables"],(array)$_POST["views"]);if($sl&&!$i&&!$_POST["search"]){$H=true;$zg="";if(JUSH=="sql"&&$_POST["tables"]&&count($_POST["tables"])>1&&($_POST["drop"]||$_POST["truncate"]||$_POST["copy"]))queries("SET foreign_key_checks = 0");if($_POST["truncate"]){if($_POST["tables"])$H=truncate_tables($_POST["tables"]);$zg='Tables have been truncated.';}elseif($_POST["move"]){$H=move_tables((array)$_POST["tables"],(array)$_POST["views"],$_POST["target"]);$zg='Tables have been moved.';}elseif($_POST["copy"]){$H=copy_tables((array)$_POST["tables"],(array)$_POST["views"],$_POST["target"]);$zg='Tables have been copied.';}elseif($_POST["drop"]){if($_POST["views"])$H=drop_views($_POST["views"]);if($H&&$_POST["tables"])$H=drop_tables($_POST["tables"]);$zg='Tables have been dropped.';}elseif(JUSH=="sqlite"&&$_POST["check"]){foreach((array)$_POST["tables"]as$S){foreach(get_rows("PRAGMA integrity_check(".q($S).")")as$J)$zg
.="<b>".h($S)."</b>: ".h($J["integrity_check"])."<br>";}}elseif(JUSH=="mssql"&&$_POST["check"]){foreach((array)$_POST["tables"]as$S){foreach(get_rows("DBCC CHECKTABLE (".q(table($S)).") WITH TABLERESULTS")as$J)$zg
.="<b>".h($S)."</b>: ".h($J["MessageText"])."<br>";}}elseif(JUSH!="sql"){$H=(JUSH=="sqlite"?queries("VACUUM"):apply_queries("VACUUM".($_POST["optimize"]?" ANALYZE":""),(array)$_POST["tables"]));$zg='Tables have been optimized.';}elseif(!$_POST["tables"])$zg='No tables.';elseif($H=queries(($_POST["optimize"]?"OPTIMIZE":($_POST["check"]?"CHECK":($_POST["repair"]?"REPAIR":"ANALYZE")))." TABLE ".implode(", ",array_map('Adminer\idf_escape',$_POST["tables"])))){while($J=$H->fetch_assoc())$zg
.="<b>".h($J["Table"])."</b>: ".h($J["Msg_text"])."<br>";}queries_redirect(relative_uri(),$zg,$H);}page_header(($_GET["ns"]==""?'Database'.": ".h(DB):'Schema'.": ".h($_GET["ns"])),$i,true);if(adminer()->homepage()){if($_GET["ns"]!==""){$C=$_GET["order"];$Xd=($C||support("fast_status"));echo"<div>\n","<h3 id='tables-views'>".'Tables and views'."</h3>\n";$rl=($Xd?table_status():tables_list());$Id=$_GET["filter"];if($Id!=""){foreach($rl
as$S=>$Q){if(stripos("$S",$Id)===false)unset($rl[$S]);}}if(!$rl)echo"<p class='message'>".'No tables.'."\n";else{echo"<form method='post'>\n";if(support("table")){echo"<fieldset><legend>".'Search data in tables'." <span id='selected2'></span></legend><div>";$Dh=idx($_POST,"op",JUSH=="elastic"?"should":"LIKE %%");echo
html_select("op",adminer()->operators(),$Dh);$G=($_POST?$_POST["query"]:$_GET["query"]);echo" <input type='search' name='query' value='".h($G!=""?$G:$Id)."'".on('keydown','submitKeydown','search').">"," <input type='submit' name='search' value='".'Search'."'>\n","</div></fieldset>\n";if(!$i&&(!$_POST||$_POST["search"])&&$G!="")search_tables($G,$Dh);}echo"<div class='scrollable'>\n","<table class='nowrap checkable odds'".on('click','tableClick').on('dblclick','tableClick').">\n",'<thead><tr>','<td class="hover"><input id="check-all" type="checkbox" class="jsonly" title="'.'All'.'"'.on('click','formCheck','^(tables|views)\[').'>';$d=["Name"=>(support("table")||support("indexes")?['Table',"table",'Show structure']:['Table']),"Engine"=>['Engine'.doc_link(['sql'=>'storage-engines.html'])],];$sb=collations();if($sb)$d["Collation"]=['Collation'.doc_link(['sql'=>'charset-charsets.html','mariadb'=>'supported-character-sets-and-collations/'])];if(function_exists('Adminer\alter_table'))$d["Data_length"]=['Data Length'.doc_link(['sql'=>'show-table-status.html',]),"create",'Alter table',];if(support("indexes"))$d["Index_length"]=['Index Length'.doc_link(['sql'=>'show-table-status.html',]),"indexes",'Alter indexes',];$d["Data_free"]=['Data Free'.doc_link(['sql'=>'show-table-status.html']),"edit",'New item'];if(function_exists('Adminer\alter_table'))$d["Auto_increment"]=['Auto Increment'.doc_link(['sql'=>'example-auto-increment.html','mariadb'=>'auto_increment/']),"auto_increment=1&create",'Alter table',];$d["Rows"]=['Rows'.doc_link(['sql'=>'show-table-status.html',]),"select",'Select data',];if(support("comment"))$d["Comment"]=['Comment'.doc_link(['sql'=>'show-table-status.html',]),];$d=adminer()->tablesColumns($d);$Vg=$d["Name"];unset($d["Name"]);echo'<th class="sticky"'.(!$C&&!preg_match('~^(sqlite|mongo)$~',JUSH)?" aria-sort='ascending'":'').'><a href="'.h(substr($vg,0,-1))."\">$Vg[0]</a>";$Aa=['Engine','Collation','Comment'];foreach($d
as$v=>$c)echo"<th".($C==$v?" aria-sort='".(in_array($v,$Aa)?"ascending":"descending")."'":"")."><a href='".h($vg)."order=$v'>$c[0]</a>";echo"<tbody>\n";if($C){uasort($rl,function($fa,$Ha)use($C,$Aa){$I=($fa[$C]<$Ha[$C]?-1:($fa[$C]>$Ha[$C]?1:0));return(in_array($C,$Aa)?$I:-$I);});}$U=0;$Zk=["Data_length"=>0,"Index_length"=>0,"Data_free"=>0];$q=0;foreach($rl
as$A=>$Q){$Jm=($Xd?is_view($Q):$Q!==null&&!preg_match('~table|sequence~i',$Q));$Q=($Xd?$Q:['Engine'=>$Q]);$r="table-".($q++);echo'<tr><td class="hover">'.checkbox(($Jm?"views[]":"tables[]"),$A,in_array("$A",$sl,true),"","","",$r),'<th class="sticky">'.($Vg[1]?"<a href='".h(ME."$Vg[1]=").url_escape($A)."' title='$Vg[2]' id='$r'>".h($A).'</a>':h($A));if($Jm&&!preg_match('~materialized~i',$Q['Engine'])){$Gl='View';echo'<td colspan="'.(count($d)-($d["Rows"]?1:0)-($d["Comment"]?1:0)).'">'.(support("view")?"<a href='".h(ME)."view=".url_escape($A)."' title='".'Alter view'."'>$Gl</a>":$Gl);if($d["Rows"])echo"<td align='right'><a href='".h(ME)."select=".url_escape($A)."' title='".'Select data'."'>?</a>";if($d["Comment"])echo'<td>'.h($Q['Comment']);}else{if($Xd){foreach(array_keys($Zk)as$v)$Zk[$v]+=($Q["Engine"]!="InnoDB"||$v!="Data_free"?idx($Q,$v):0);}foreach($d
as$v=>$c){$r=" id='$v-".h($A)."'";echo($c[1]?"<td align='right'>".($v=="Index_length"&&$Q["invalid_index"]?"<span class='error'>INVALID</span> ":"")."<a href='".h(ME."$c[1]=").url_escape($A)."'$r title='$c[2]'>".format_status($Q,$v)."</a>":"<td$r>".h(idx($Q,$v,'?')).($v=="Comment"&&$Q["Error"]?" <span class='error'>".h($Q["Error"])."</span>":""));}$U++;}echo"\n";}echo"<tr><td class='hover'><th class='sticky'>".sprintf('%d in total',count($rl)),($d["Engine"]?"<td>".h(JUSH=="sql"?get_val("SELECT @@default_storage_engine"):""):""),($d["Collation"]?"<td>".h(db_collation(DB,$sb)):'');if($Xd&&function_exists('Adminer\db_status'))$Zk=db_status();foreach($Zk
as$v=>$Yk)echo($d[$v]?"<td align='right' id='sum-$v'>".($Xd?adminer()->formatSizeValue($Yk):""):"");echo"\n","</table>\n",($Xd?'':script("ajaxSetHtml('".js_escape(ME)."script=db');")),"</div>\n";if(!information_schema(DB)){$Cm="<input type='submit' value='".'Vacuum'."'".on_help("VACUUM")."> ";$Ih="<input type='submit' name='optimize' value='".'Optimize'."'".on_help(JUSH=="sql"?"OPTIMIZE TABLE":"VACUUM ANALYZE")."> ";$Ri=(JUSH=="sqlite"?$Cm."<input type='submit' name='check' value='".'Check'."'".on_help("PRAGMA integrity_check")."> ":(JUSH=="pgsql"?$Cm.$Ih:(JUSH=="mssql"?"<input type='submit' name='check' value='".'Check'."'".on_help("DBCC CHECKTABLE")."> ":(JUSH=="sql"?"<input type='submit' value='".'Analyze'."'".on_help("ANALYZE TABLE")."> ".$Ih."<input type='submit' name='check' value='".'Check'."'".on_help("CHECK TABLE")."> "."<input type='submit' name='repair' value='".'Repair'."'".on_help("REPAIR TABLE")."> ":"")))).(function_exists('Adminer\truncate_tables')?"<input type='submit' name='truncate' value='".'Truncate'."'".confirm().on_help(JUSH=="sqlite"?"DELETE":"TRUNCATE".(JUSH=="pgsql"?"":" TABLE"))."> ":"").(function_exists('Adminer\drop_tables')?"<input type='submit' name='drop' value='".'Drop'."'".confirm().on_help("DROP TABLE").">":"");echo($Ri?"<div class='footer'><div>\n<fieldset><legend>".'Selected'." <span id='selected'></span></legend><div>$Ri\n</div></fieldset>\n":"");$f=(support("scheme")?adminer()->schemas():adminer()->databases());if(count($f)!=1&&function_exists('Adminer\move_tables')){echo"<fieldset><legend>".'Move to another database'." <span id='selected3'></span></legend><div>";$g=(isset($_POST["target"])?$_POST["target"]:(support("scheme")?$_GET["ns"]:DB));echo($f?html_select("target",$f,$g):'<input name="target" value="'.h($g).'" autocapitalize="off">'),"</label> <input type='submit' name='move' value='".'Move'."'>",(support("copy")?" <input type='submit' name='copy' value='".'Copy'."'> ".checkbox("overwrite",1,$_POST["overwrite"],'overwrite'):""),"</div></fieldset>\n";}echo"<input type='hidden' name='all' value=''".on('click','countTables',$U).">\n",input_token(),"</div></div>\n";}echo"</form>\n",script("tableCheck();");}echo(function_exists('Adminer\alter_table')?"<p class='links hover'><a href='".h(ME)."create='>".'Create table'."</a>\n":''),(support("view")?"<a href='".h(ME)."view='>".'Create view'."</a>\n":""),"</div>\n";if(support("routine")){echo"<div>\n","<h3 id='routines'>".'Routines'."</h3>\n";$Nj=routines();if($Nj){echo"<table class='odds'>\n",'<thead><tr><th>'.'Name'.'<th>'.'Type'.'<th>'.'Return type'."<td class='hover'><tbody>\n";foreach($Nj
as$q=>$J){$r="routine-$q";$A=($J["SPECIFIC_NAME"]==$J["ROUTINE_NAME"]?"":"&name=".url_escape($J["ROUTINE_NAME"]));echo'<tr>',"<th id='$r'><a href=\"".h(ME.($J["ROUTINE_TYPE"]!="PROCEDURE"?'callf=':'call=').url_escape($J["SPECIFIC_NAME"]).$A).'"'.' title="'.($J["DTD_IDENTIFIER"]=="trigger"?'Triggers':'Call').'">'.h($J["ROUTINE_NAME"]).'</a>','<td>'.h($J["ROUTINE_TYPE"]),'<td>'.h($J["DTD_IDENTIFIER"]),'<td class="hover"><a href="'.h(ME.($J["ROUTINE_TYPE"]!="PROCEDURE"?'function=':'procedure=').url_escape($J["SPECIFIC_NAME"]).$A).'"'." id='$r-alter' aria-labelledby='$r-alter $r'>".'Alter'."</a>";}echo"</table>\n";}echo'<p class="links hover">'.(support("procedure")?'<a href="'.h(ME).'procedure=">'.'Create procedure'.'</a>':'').'<a href="'.h(ME).'function=">'.'Create function'."</a>\n","</div>\n";}if(support("event")){echo"<div>\n","<h3 id='events'>".'Events'."</h3>\n";$K=get_rows("SHOW EVENTS");if($K){echo"<table>\n","<thead><tr><th>".'Name'."<th>".'Schedule'."<th>".'Start'."<th>".'End'."<td class='hover'><tbody>\n";foreach($K
as$q=>$J){$r="event-$q";echo"<tr>","<th id='$r'>".h($J["Name"]),"<td>".($J["Execute at"]?'At given time'."<td>".h($J["Execute at"]):'Every'." ".h($J["Interval value"])." ".h($J["Interval field"])."<td>".h($J["Starts"])),"<td>".h($J["Ends"]),'<td class="hover"><a href="'.h(ME).'event='.url_escape($J["Name"])."\" id='$r-alter' aria-labelledby='$r-alter $r'>".'Alter'.'</a>';}echo"</table>\n";$id=get_val("SELECT @@event_scheduler");if($id&&$id!="ON")echo"<p class='error'><code class='jush-sqlset'>event_scheduler</code>: ".h($id)."\n";}echo'<p class="links hover"><a href="'.h(ME).'event=">'.'Create event'."</a>\n","</div>\n";}}}}page_footer();