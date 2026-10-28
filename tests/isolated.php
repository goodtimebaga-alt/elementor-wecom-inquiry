<?php
// Isolated CLI: bootstrap the site's WordPress read-only, never call real WeCom.
define('DISABLE_WP_CRON', true);
$wp_load = getenv('EWCI_WP_LOAD');
if (!$wp_load || !is_file($wp_load)) { fwrite(STDERR, "请将 EWCI_WP_LOAD 设置为测试站 wp-load.php 的绝对路径。\n"); exit(2); }
require $wp_load;
if (class_exists('EWCI', false)) { fwrite(STDERR, "插件已经加载；请在禁用本插件的隔离测试站运行。\n"); exit(2); }
require dirname(__DIR__) . '/elementor-wecom-inquiry/elementor-wecom-inquiry.php';
$passed=0;$failed=0;
function check_ewci($condition,$label){global $passed,$failed; if($condition){$passed++;echo "PASS $label\n";} else {$failed++;echo "FAIL $label\n";}}
check_ewci(EWCI::valid_webhook('https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=test-123'), '合法 Webhook');
foreach(array('http://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=x','https://evil.example/cgi-bin/webhook/send?key=x','https://qyapi.weixin.qq.com.evil.example/cgi-bin/webhook/send?key=x','https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=x&evil=y','https://qyapi.weixin.qq.com:443/cgi-bin/webhook/send?key=x') as $u) check_ewci(!EWCI::valid_webhook($u),'非法 Webhook 拒绝');
check_ewci(!EWCI::field_allowed('x',array('type'=>'hidden'),array()),'隐藏字段排除');
check_ewci(!EWCI::field_allowed('captcha',array('type'=>'text'),array()),'验证码排除');
check_ewci(!EWCI::field_allowed('foo',array('title'=>'Secret'),array('secret')),'自定义排除');
check_ewci(EWCI::value(array('a','中文',array('b','c')))==='a, 中文, b, c','数组字段');
$original=str_repeat("中文😀 Español Привет\n段落\n\n",400);$parts=EWCI::split_message($original);$joined='';foreach($parts as $part){check_ewci(strlen($part)<=2048 && preg_match('//u',$part)===1,'分段 UTF-8 与大小');$joined.=preg_replace('/^【第 \d+\/\d+ 条】\n/u','',$part);}check_ewci($joined===$original,'分段内容完整');
check_ewci(EWCI::split_message("\xff")===false,'无效 UTF-8 拒绝');
add_filter('pre_http_request',function($pre,$args,$url){return array('headers'=>array(),'body'=>'{"errcode":40058,"errmsg":"bad"}','response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);},10,3);
check_ewci(EWCI::send('https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=test','hi')==='企业微信错误码 40058','HTTP 200 业务错误');
remove_all_filters('pre_http_request');
add_filter('pre_http_request',function(){return new WP_Error('timeout','contains secret');});
check_ewci(EWCI::send('https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=test','hi')==='网络错误或超时（结果可能不确定）','超时脱敏');
remove_all_filters('pre_http_request');
add_filter('pre_http_request',function(){return array('headers'=>array(),'body'=>'{"errcode":0}','response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);});
check_ewci(EWCI::send('https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=test','hi')==='','模拟成功');
remove_all_filters('pre_http_request');
class FakeEWCIRecord { function get_form_settings($key){return 'Contact';} function get($key){return array('name'=>array('title'=>'Name','type'=>'text','value'=>'客户'), 'message'=>array('title'=>'Message','type'=>'textarea','value'=>"第一行\n\n第二行"), 'file'=>array('title'=>'Upload','type'=>'upload','value'=>'https://private.example/file'), 'secret'=>array('title'=>'Hidden','type'=>'hidden','value'=>'private'), 'multi'=>array('title'=>'Options','type'=>'select','value'=>array('a','b')));}}
class FakeEWCIDB {
 public $prefix='test_'; public $inserted; public $inserts=array(); public $real;
 function __construct($real=null){$this->real=$real; if($real)$this->prefix=$real->prefix;}
 function insert($table,$values,$format=null){$this->inserted=$values; $this->inserts[]=$values; return 1;}
 function __call($name,$args){if(!$this->real)return null; return call_user_func_array(array($this->real,$name),$args);}
 function __get($name){return $this->real ? $this->real->$name : null;}
 function __set($name,$value){if($this->real)$this->real->$name=$value;}
 function __isset($name){return $this->real ? isset($this->real->$name) : false;}
}
function ewci_test_settings($extra=array()){remove_all_filters('pre_option_ewci_settings'); $base=array('enabled'=>1,'webhook'=>'https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=test','exclude_fields'=>"track\n"); add_filter('pre_option_ewci_settings',function() use ($base,$extra){return array_merge(EWCI::defaults(),$base,$extra);});}
class FakeCF7Tag { public $name; public $type; public $basetype; function __construct($name,$type,$basetype){$this->name=$name; $this->type=$type; $this->basetype=$basetype;} }
class FakeCF7Form {
 public $form_id; public $form_title; public $form; public $tags;
 function __construct($id,$title,$form,$tags){$this->form_id=$id; $this->form_title=$title; $this->form=$form; $this->tags=$tags;}
 function id(){return $this->form_id;} function title(){return $this->form_title;} function prop($key){return $key==='form'?$this->form:'';} function scan_form_tags(){return $this->tags;}
}
class FakeCF7Submission {
 public $status='init'; public $meta=array(); public $posted=array(); public $files=array();
 function get_status(){return $this->status;}
 function get_meta($name){return array_key_exists($name,$this->meta)?$this->meta[$name]:null;}
 function get_posted_data($name=''){if($name!=='')return array_key_exists($name,$this->posted)?$this->posted[$name]:null; return $this->posted;}
 function uploaded_files(){return $this->files;}
}
function ewci_cf7_form($title='Inquiry',$id=7){
 $form='<label> <b>Your Name</b>'."\n".'    [text* your-name autocomplete:name] </label>'."\n\n".'<label> Message'."\n".'    [textarea your-message] </label>'."\n\n".'Company'."\n".'[text company]'."\n\n".'<label> Source [hidden utm_source]</label>'."\n\n".'<label> Options'."\n".'    [checkbox options use_label_element "a" "b"] </label>'."\n\n".'<label> Resume'."\n".'    [file* resume limit:2mb] </label>'."\n\n".'[quiz quiz-1 "1+1=?" "2"]'."\n".'[text captcha-token]'."\n".'[text user-password]'."\n".'[text honeypot-field]'."\n".'[hidden track]'."\n".'[hidden _internal "x"]'."\n".'[submit "Send"]';
 $tags=array(new FakeCF7Tag('your-name','text*','text'),new FakeCF7Tag('your-message','textarea','textarea'),new FakeCF7Tag('company','text','text'),new FakeCF7Tag('utm_source','hidden','hidden'),new FakeCF7Tag('options','checkbox','checkbox'),new FakeCF7Tag('resume','file*','file'),new FakeCF7Tag('quiz-1','quiz','quiz'),new FakeCF7Tag('captcha-token','text','text'),new FakeCF7Tag('user-password','text','text'),new FakeCF7Tag('honeypot-field','text','text'),new FakeCF7Tag('track','hidden','hidden'),new FakeCF7Tag('_internal','hidden','hidden'),new FakeCF7Tag('','submit','submit'));
 return new FakeCF7Form($id,$title,$form,$tags);
}
function ewci_cf7_posted(){
 $hash='deadbeefdeadbeefdeadbeefdeadbeefdeadbeefdeadbeefdeadbeefdeadbeef';
 $file_url='https://private.example/secret-resume.pdf';
 return array($hash,$file_url,array('your-name'=>'客户','your-message'=>"第一行\n\n第二行",'company'=>'示例公司','utm_source'=>'google','options'=>array('a','b'),'resume'=>$hash.' '.$file_url,'quiz-1'=>'quiz-secret','captcha-token'=>'cap-secret','user-password'=>'pw-secret','honeypot-field'=>'hp-secret','track'=>'track-secret','_internal'=>'under-secret','_ewci_page_url'=>'must-not-appear'));
}
function ewci_cf7_submission($status='init',$meta=array(),$posted=null,$files=null){$sub=new FakeCF7Submission(); $sub->status=$status; $sub->meta=$meta; if($posted!==null)$sub->posted=$posted; if($files!==null)$sub->files=$files; return $sub;}
function ewci_test_strip_fragment($good,$original,$context){if(is_string($original) && strlen($original)>=12 && substr($original,-12)==='#inquiryUser'){$pos=strpos((string)$good,'#'); if($pos!==false)return substr($good,0,$pos);} return $good;}
function ewci_cf7_queue($form,$submission){global $fake; $before=count($fake->inserts); EWCI::queue_cf7($form,$submission); $added=count($fake->inserts)-$before; return array($added,$added?$fake->inserts[count($fake->inserts)-1]:null);}
ewci_test_settings();
add_filter('pre_get_scheduled_event',function($pre,$hook){return $hook===EWCI::HOOK?(object)array('hook'=>$hook,'timestamp'=>time()+60,'schedule'=>false,'args'=>array()):$pre;},10,2);
$old=$GLOBALS['wpdb'];$fake=new FakeEWCIDB($old);$GLOBALS['wpdb']=$fake;
EWCI::record(new FakeEWCIRecord(),null);
$payload=$fake->inserted['payload']??'';
check_ewci(strpos($payload,'Name: 客户')!==false && strpos($payload,"第一行\n\n第二行")!==false,'模拟记录动态字段与换行');
check_ewci(strpos($payload,'客户提交了附件')!==false && strpos($payload,'private.example')===false && strpos($payload,'Hidden:')===false,'附件与隐藏字段保护');
check_ewci(($fake->inserted['status']??'')==='pending','模拟记录持久化入队');
check_ewci(strpos($payload,'Powered by: Elementor')!==false && strpos($payload,'Contact Form 7')===false,'Elementor 来源行');
$ref=new ReflectionMethod('EWCI','record_cf7');
check_ewci($ref->getNumberOfParameters()===1,'CF7 回调只有一个参数');
check_ewci(!$ref->getParameters()[0]->isPassedByReference(),'CF7 回调参数不是引用');
$accepted=null;
if(isset($GLOBALS['wp_filter']['wpcf7_before_send_mail'])){foreach($GLOBALS['wp_filter']['wpcf7_before_send_mail']->callbacks as $cbs){foreach($cbs as $cb){$fn=$cb['function']; if(is_array($fn) && ($fn[1]??'')==='record_cf7')$accepted=(int)$cb['accepted_args'];}}}
check_ewci($accepted===1,'CF7 钩子只传入一个参数');
$hidden=EWCI::cf7_hidden_fields(array('_wpcf7'=>'1'));
check_ewci(isset($hidden['_ewci_page_url']) && $hidden['_ewci_page_url']==='' && ($hidden['_wpcf7']??'')==='1','CF7 隐藏字段');
EWCI::cf7_inline_script();
check_ewci(!wp_script_is('contact-form-7','enqueued'),'未加载 CF7 脚本时不附加');
wp_register_script('contact-form-7','',array(),null,true);
wp_enqueue_script('contact-form-7');
EWCI::cf7_inline_script();
$inline=wp_scripts()->get_data('contact-form-7','before');
$inline_js=is_array($inline)?implode("\n",$inline):(string)$inline;
check_ewci(strpos($inline_js,'addEventListener("submit"')!==false && strpos($inline_js,'_ewci_page_url')!==false && strpos($inline_js,'window.location.href')!==false && strpos($inline_js,',true);')!==false && strpos($inline_js,'wpcf7submit')===false,'提交捕获阶段写入页面 URL');
$page=home_url('/Contact-Us/').'#inquiryUser';
$ua='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36';
$ip='2605:8340:0:51::2';
$ts=1700000000;
list($hash,$file_url,$posted)=ewci_cf7_posted();
$path='C:\\private\\uploads\\secret-resume.pdf';
$_SERVER['HTTP_X_FORWARDED_FOR']='203.0.113.55';
$_SERVER['HTTP_CF_CONNECTING_IP']='198.51.100.8';
$_POST['_ewci_page_url']=$page;
$form=ewci_cf7_form('Inquiry',7);
$sub=ewci_cf7_submission('init',array('timestamp'=>$ts,'user_agent'=>$ua,'remote_ip'=>$ip,'url'=>home_url('/wp-json/contact-form-7/v1/contact-forms/7/feedback'),'do_not_store'=>false,'container_post_id'=>0),$posted,array('resume'=>array($path)));
list($added,$row)=ewci_cf7_queue($form,$sub);
$cf7=$row['payload']??'';
$expected=EWCI::settings()['title']."\n\nYour Name: 客户\n\nMessage: 第一行\n\n第二行\n\nCompany: 示例公司\n\nSource: google\n\nOptions: a, b\n\nResume: 客户提交了附件\n\n---\nDate: ".wp_date('Y-m-d',$ts)."\nTime: ".wp_date('H:i:s',$ts)."\nPage URL: ".$page."\nUser Agent: ".$ua."\nRemote IP: ".$ip."\nPowered by: Contact Form 7";
if($cf7!==$expected){echo "EXPECTED CF7:\n".$expected."\nACTUAL CF7:\n".$cf7."\n";}
check_ewci($added===1 && $cf7===$expected,'CF7 入队正文、换行与来源行');
check_ewci(($row['form_name']??'')==='Inquiry' && ($row['status']??'')==='pending','CF7 表单名入队');
foreach(array($hash,$file_url,$path,'quiz-secret','cap-secret','pw-secret','hp-secret','track-secret','under-secret','must-not-appear','203.0.113.55','198.51.100.8','wp-json','Powered by: Elementor') as $secret) check_ewci(strpos($cf7,$secret)===false,'CF7 不泄露 '.$secret);
check_ewci(strpos($cf7,'客户提交了附件')!==false,'CF7 附件提示');
list($added,$row)=ewci_cf7_queue($form,ewci_cf7_submission('spam',array('timestamp'=>$ts),array('your-name'=>'spam-secret')));
check_ewci($added===0,'垃圾状态不入队');
list($added,$row)=ewci_cf7_queue($form,ewci_cf7_submission('aborted',array('timestamp'=>$ts),array('your-name'=>'abort-secret')));
check_ewci($added===0,'中止状态不入队');
$abort=false; $before_hook=count($fake->inserts);
do_action_ref_array('wpcf7_before_send_mail',array($form,&$abort,$sub));
check_ewci($abort===false && count($fake->inserts)===$before_hook,'回调没有可写的 skip_mail 且不中止邮件');
list($added,$row)=ewci_cf7_queue($form,ewci_cf7_submission('init',array('timestamp'=>$ts,'do_not_store'=>true,'user_agent'=>$ua,'remote_ip'=>$ip),array('your-name'=>'do-not-store-secret')));
check_ewci($added===0,'do_not_store 不入队');
$blob=''; foreach($fake->inserts as $ins)$blob.=$ins['payload']."\n".$ins['form_name'];
check_ewci(strpos($blob,'do-not-store-secret')===false && strpos($blob,'spam-secret')===false && strpos($blob,'abort-secret')===false,'丢弃的询盘正文不入队');
$_POST['_ewci_page_url']='https://evil.example/Contact-Us/#inquiryUser';
$safe=home_url('/contact-fallback/');
list($added,$row)=ewci_cf7_queue(ewci_cf7_form(),ewci_cf7_submission('init',array('timestamp'=>$ts,'user_agent'=>$ua,'remote_ip'=>$ip,'url'=>$safe,'container_post_id'=>0),array('your-name'=>'外部回退')));
$cf7=$row['payload']??'';
check_ewci($added===1 && strpos($cf7,'Page URL: '.$safe)!==false && strpos($cf7,'evil.example')===false,'外站 URL 走同一站点回退');
$host=wp_parse_url(home_url(),PHP_URL_HOST);
$_POST['_ewci_page_url']='https://user:pass@'.$host.'/Contact-Us/#inquiryUser';
$safe2=home_url('/contact-userinfo-fallback/');
list($added,$row)=ewci_cf7_queue(ewci_cf7_form(),ewci_cf7_submission('init',array('timestamp'=>$ts,'user_agent'=>$ua,'remote_ip'=>$ip,'url'=>$safe2,'container_post_id'=>0),array('your-name'=>'用户信息回退')));
$cf7=$row['payload']??'';
check_ewci($added===1 && strpos($cf7,'Page URL: '.$safe2)!==false && strpos($cf7,'user:pass')===false,'带 userinfo 的 URL 被拒绝');
add_filter('clean_url','ewci_test_strip_fragment',10,3);
$_POST['_ewci_page_url']=$page;
list($added,$row)=ewci_cf7_queue(ewci_cf7_form(),ewci_cf7_submission('init',array('timestamp'=>$ts,'user_agent'=>$ua,'remote_ip'=>$ip,'url'=>'','container_post_id'=>0),array('your-name'=>'片段')));
remove_filter('clean_url','ewci_test_strip_fragment',10);
$cf7=$row['payload']??'';
check_ewci($added===1 && strpos($cf7,'Page URL: '.$page)!==false,'消毒丢掉的 #inquiryUser 被接回');
$_POST['_ewci_page_url']=home_url('/Contact-Us/').'#<script>alert(1)</script>';
list($added,$row)=ewci_cf7_queue(ewci_cf7_form(),ewci_cf7_submission('init',array('timestamp'=>$ts,'user_agent'=>'','remote_ip'=>'not-an-ip','url'=>'','container_post_id'=>0),array('your-name'=>'坏片段')));
$cf7=$row['payload']??'';
check_ewci($added===1 && strpos($cf7,'Page URL: 未获取到')!==false && strpos($cf7,'<script>')===false && strpos($cf7,'alert(1)')===false,'不安全片段被丢弃');
check_ewci(strpos($cf7,'User Agent: 未获取到')!==false && strpos($cf7,'Remote IP: 未获取到')!==false && strpos($cf7,'not-an-ip')===false,'缺失的 UA 与非法 IP');
$page_id=(int)$old->get_var("SELECT ID FROM {$old->posts} WHERE post_status='publish' AND post_type IN ('page','post') ORDER BY ID ASC LIMIT 1");
$link=$page_id?get_permalink($page_id):'';
$link_safe=is_string($link)?EWCI::cf7_same_site_url($link,false):'';
$_POST['_ewci_page_url']='https://evil.example/nope';
$rest=home_url('/wp-json/contact-form-7/v1/contact-forms/1/feedback');
list($added,$row)=ewci_cf7_queue(ewci_cf7_form(),ewci_cf7_submission('init',array('timestamp'=>$ts,'user_agent'=>$ua,'remote_ip'=>$ip,'url'=>$rest,'container_post_id'=>$page_id),array('your-name'=>'固定链接回退')));
$cf7=$row['payload']??'';
check_ewci($page_id>0 && $link_safe!=='' && $added===1 && strpos($cf7,'Page URL: '.$link_safe)!==false && strpos($cf7,'wp-json')===false && strpos($cf7,'evil.example')===false,'REST 地址回退到容器固定链接');
unset($_POST['_ewci_page_url']);
list($added,$row)=ewci_cf7_queue(ewci_cf7_form('   ',42),ewci_cf7_submission('init',array('timestamp'=>$ts,'user_agent'=>$ua,'remote_ip'=>$ip,'url'=>'','container_post_id'=>0),array('your-name'=>'空标题')));
check_ewci($added===1 && ($row['form_name']??'')==='Contact Form 7 #42' && strpos($row['payload']??'','Powered by: Contact Form 7')!==false,'空标题使用 Contact Form 7 编号');
ewci_test_settings(array('mode'=>'include','names'=>"Other\n"));
$_POST['_ewci_page_url']=$page;
list($added,$row)=ewci_cf7_queue(ewci_cf7_form('Inquiry',7),ewci_cf7_submission('init',array('timestamp'=>$ts),array('your-name'=>'不在名单')));
check_ewci($added===0,'名称不完全匹配时不入队');
ewci_test_settings(array('date'=>0,'ua'=>0,'ip'=>0));
$_POST['_ewci_page_url']=$page;
list($added,$row)=ewci_cf7_queue(ewci_cf7_form(),ewci_cf7_submission('init',array('timestamp'=>$ts,'user_agent'=>$ua,'remote_ip'=>$ip,'url'=>$safe,'container_post_id'=>0),array('your-name'=>'开关')));
$cf7=$row['payload']??'';
check_ewci($added===1 && strpos($cf7,'Date:')===false && strpos($cf7,'User Agent:')===false && strpos($cf7,'Remote IP:')===false && strpos($cf7,'Time: '.wp_date('H:i:s',$ts))!==false && strpos($cf7,'Page URL: '.$page)!==false && strpos($cf7,'Powered by: Contact Form 7')!==false,'附加信息开关仍然生效');
$_POST['_ewci_page_url']=array($page);
list($added,$row)=ewci_cf7_queue(ewci_cf7_form(),ewci_cf7_submission('init',array('timestamp'=>$ts,'user_agent'=>$ua,'remote_ip'=>$ip,'url'=>'','container_post_id'=>0),array('your-name'=>'数组地址')));
check_ewci($added===1 && strpos($row['payload']??'','Page URL: 未获取到')!==false,'非字符串页面地址被丢弃');
$GLOBALS['wpdb']=$old;
echo "RESULT $passed passed; $failed failed\n";exit($failed?1:0);
