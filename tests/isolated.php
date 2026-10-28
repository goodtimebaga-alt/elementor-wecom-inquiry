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
class FakeEWCIDB {public $prefix='test_';public $inserted;function insert($table,$values,$format){$this->inserted=$values;return 1;}}
add_filter('pre_option_ewci_settings',function(){return array_merge(EWCI::defaults(),array('enabled'=>1,'webhook'=>'https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=test'));});
add_filter('pre_get_scheduled_event',function($pre,$hook){return $hook===EWCI::HOOK?(object)array('hook'=>$hook,'timestamp'=>time()+60,'schedule'=>false,'args'=>array()):$pre;},10,2);
$old=$GLOBALS['wpdb'];$fake=new FakeEWCIDB();$GLOBALS['wpdb']=$fake;
EWCI::record(new FakeEWCIRecord(),null);$GLOBALS['wpdb']=$old;
$payload=$fake->inserted['payload']??'';
check_ewci(strpos($payload,'Name: 客户')!==false && strpos($payload,"第一行\n\n第二行")!==false,'模拟记录动态字段与换行');
check_ewci(strpos($payload,'客户提交了附件')!==false && strpos($payload,'private.example')===false && strpos($payload,'Hidden:')===false,'附件与隐藏字段保护');
check_ewci(($fake->inserted['status']??'')==='pending','模拟记录持久化入队');
echo "RESULT $passed passed; $failed failed\n";exit($failed?1:0);
