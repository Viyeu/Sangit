<?php
declare(strict_types=1);
use SangIT\Combo\P4P5\NativeQA\{Scope,WooPort};
use SangIT\Combo\P4P5\{AreaShipping,PaymentContract};
use SangIT\Combo\P1D\OrderIntent;
use SangIT\Combo\P1DC\{Reservation,MySqlOptions};
use Automattic\WooCommerce\Utilities\OrderUtil;
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('GITHUB_REF')!=='refs/heads/qa/combo-wp-preview-native-20261204')exit(77);
$root=realpath((string)getenv('QA_WP_ROOT'));$tmp=realpath((string)getenv('RUNNER_TEMP'));if(!$root||!$tmp||!str_starts_with($root,$tmp.'/'))exit(77);
require $root.'/wp-load.php';
require __DIR__.'/../lib/business-policy.php';require __DIR__.'/../lib/checkout-flow.php';require __DIR__.'/../lib/mysql-options.php';require __DIR__.'/woo-port.php';
Scope::check();
$count=0;
function ck(string $label,bool $pass):void {global $count;if(!$pass)throw new RuntimeException($label);++$count;echo "PASS $label\n";}
function digest(string $s):string{return hash('sha256',$s);}
function db():mysqli{return new mysqli('localhost',DB_USER,DB_PASSWORD,DB_NAME,0,'/var/run/mysqld/mysqld.sock');}
function ledger(mysqli $db):Reservation{
    if($GLOBALS['wpdb']->options!=='qa_combo_options'||$db->query('SELECT DATABASE()')->fetch_row()[0]!==DB_NAME||wp_using_ext_object_cache()===true)throw new RuntimeException('storage gate');
    $e=$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qa_combo_options'")->fetch_assoc();
    $i=$db->query("SHOW INDEX FROM qa_combo_options WHERE Key_name='option_name'")->fetch_all(MYSQLI_ASSOC);
    if(($e['ENGINE']??null)!=='InnoDB'||count($i)!==1||(int)$i[0]['Non_unique']!==0||$i[0]['Column_name']!=='option_name'||$i[0]['Sub_part']!==null)throw new RuntimeException('schema gate');
    return new Reservation(new MySqlOptions($db,'qa_combo_options',false,true));
}
function operation(array $intent):string{return digest($intent['owner'].'|'.$intent['request_id'].'|'.$intent['token_hash'].'|'.$intent['binding']);}
function gateway():SangIT_VietQR_Gateway{
    $g=WC()->payment_gateways()->payment_gateways()['sangit_vietqr']??null;
    if(!$g instanceof SangIT_VietQR_Gateway||!$g->is_available())throw new RuntimeException('fixture gateway unavailable');
    return $g;
}
function render(SangIT_VietQR_Gateway $g,WC_Order $o,string $type):string{
    ob_start();try{if($type==='page')$g->thankyou_page($o->get_id());else $g->email_instructions($o,false,$type==='plain',null);return (string)ob_get_contents();}finally{ob_end_clean();}
}
function verify_qr(SangIT_VietQR_Gateway $g,WC_Order $o,int $amount):void{
    $html=render($g,$o,'page');
    $ok=preg_match('/class="sangit-vietqr-qr" src="([^"]+)"/',$html,$m)===1;
    ck('gateway native QR markup',$ok);
    $url=parse_url(html_entity_decode($m[1],ENT_QUOTES|ENT_HTML5,'UTF-8'));parse_str($url['query']??'',$q);
    ck('gateway fixed synthetic recipient and HTTPS',($url['scheme']??null)==='https'&&($url['host']??null)==='img.vietqr.io'&&($url['path']??null)==='/image/QATEST-QAFIXTURE-compact2.svg');
    ck('gateway exact amount and order number',($q['amount']??null)===(string)$amount&&($q['addInfo']??null)==='QA'.$o->get_order_number());
    ck('gateway copy fields exact',str_contains($html,'data-copy="'.(string)$amount.'"')&&str_contains($html,'data-copy="QA'.$o->get_order_number().'"'));
    $email=render($g,$o,'email');$plain=render($g,$o,'plain');
    ck('gateway captured email only same amount and reference',str_contains($email,'amount='.$amount)&&str_contains($email,'QA'.$o->get_order_number())&&str_contains($plain,'QA'.$o->get_order_number()));
    ck('gateway render does not mark paid',!wc_get_order($o->get_id())->is_paid()&&wc_get_order($o->get_id())->get_date_paid()===null);
}
function empty_qr(SangIT_VietQR_Gateway $g,WC_Order $o,string $label):void{
    ck($label,render($g,$o,'page')===''&&render($g,$o,'email')===''&&render($g,$o,'plain')==='');
}
function cleanup(WC_Order $o):void{
    if(!in_array($o->get_created_via(),['sangit-combo-native-qa','sangit-combo-extra-qa'],true))throw new RuntimeException('cleanup scope');
    if(!$o->has_status('cancelled'))$o->update_status('cancelled','QA cleanup');
    $o->delete(true);
}
function blank_order(int $amount,string $currency='VND',string $method='sangit_vietqr'):WC_Order{
    $o=new WC_Order();$o->set_created_via('sangit-combo-extra-qa');$o->set_currency($currency);$o->set_payment_method($method);
    if($amount>0){$f=new WC_Order_Item_Fee();$f->set_name('Synthetic fee');$f->set_amount($amount);$f->set_total($amount);$f->set_tax_status('none');$o->add_item($f);}
    $o->calculate_totals(false);$o->save();return $o;
}
// A child uses its own PHP process and connection; it has no automatic retry.
if(($argv[1]??'')==='worker'){
    $dir=realpath((string)($argv[2]??''));$n=$argv[3]??'';
    if(!$dir||!str_starts_with($dir,$tmp.'/combo-extra-')||!preg_match('/^[0-3]$/D',$n)||!is_file($dir.'/fixture.json'))exit(77);
    $f=json_decode(file_get_contents($dir.'/fixture.json'),true,32,JSON_THROW_ON_ERROR);
    $db=db();$ledger=ledger($db);$port=new WooPort($f['customer'],$f['owner'],$f['address']);
    file_put_contents($dir.'/ready-'.$n,'1',LOCK_EX);
    $deadline=microtime(true)+20;while(!is_file($dir.'/go')){if(microtime(true)>$deadline)exit(78);usleep(20000);}
    // Preserve the actual MySQL numeric collision/deadlock diagnostic only in this disposable process.
    mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
    try{$r=$ledger->reserve($f['intent']);}
    catch(mysqli_sql_exception $e){
        mysqli_report(MYSQLI_REPORT_OFF);
        if(!in_array((int)$e->getCode(),[1062,1205,1213],true))throw $e;
        echo json_encode(['state'=>'DB_RACE_DENIED','creates'=>0,'errno'=>(int)$e->getCode()]).PHP_EOL;exit(0);
    }finally{mysqli_report(MYSQLI_REPORT_OFF);}
    if($r['decision']!=='RESERVED_NEW'){
        if(!in_array($r['decision'],['RECONCILE_ONLY','REPLAY_EXISTING'],true))throw new RuntimeException('unexpected decision');
        echo json_encode(['state'=>$r['decision'],'creates'=>0,'id'=>$r['order_id']]).PHP_EOL;exit(0);
    }
    $id=$port->create($f['snapshot'],$f['op']);
    $done=$ledger->outcome($f['intent'],$r['claim'],'verified_order_saved',$id,static function($identity,$event,$oid)use($port,$f){
        $x=$port->read($oid);return $x!==null&&PaymentContract::verified($f['snapshot'],$x,$oid,$f['op']);
    });
    if($done['state']!=='COMPLETED'||$done['order_id']!==$id||$port->creates!==1)throw new RuntimeException('completion uncertain');
    echo json_encode(['state'=>'CREATED','creates'=>1,'id'=>$id]).PHP_EOL;exit(0);
}
$mode=$argv[1]??'';
if(count(wc_get_orders(['limit'=>1,'return'=>'ids']))!==0||wc_tax_enabled()||get_woocommerce_currency()!=='VND')exit(77);
$g=gateway();
if($mode==='original'){
    // Reproduce an existing defect; PASS is evidence of the defect, not security acceptance.
    $o=blank_order(50000);$o->update_status('on-hold','QA original');
    ck('original valid on-hold QR renders',str_contains(render($g,$o,'page'),'sangit-vietqr-qr'));
    $o->update_status('cancelled','QA original cancelled');$o=wc_get_order($o->get_id());
    ck('OBSERVED ORIGINAL cancelled order still renders payment instructions',str_contains(render($g,$o,'page'),'sangit-vietqr-qr')&&str_contains(render($g,$o,'plain'),'VIETQR'));
    cleanup($o);
    $o=blank_order(0);
    $html=render($g,$o,'page');ck('OBSERVED ORIGINAL zero amount creates minimum 1 VND QR',str_contains($html,'amount=1'));
    cleanup($o);
    echo "GATEWAY ORIGINAL DEFECT REPRODUCTION $count PASS / NOT ACCEPTANCE\n";exit(0);
}
if(!in_array($mode,['legacy','hpos'],true)||OrderUtil::custom_orders_table_usage_is_enabled()!==($mode==='hpos'))exit(77);
$user=get_user_by('login','qa_combo_subscriber');if(!$user||user_can($user,'manage_options'))exit(77);
$address=['first_name'=>'Fixture','last_name'=>'Only','address_1'=>'QA address','city'=>'QA city','state'=>'DLK','country'=>'VN','postcode'=>'00000'];
$owner=digest('synthetic race '.$user->ID);$dest=digest(json_encode($address,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
$p=wc_get_product(70538);if(!$p||$p->get_stock_quantity()!==5)exit(77);$price=(int)$p->get_price();
$gates=array_fill_keys(['enabled','price_authority_confirmed','units_confirmed','model_profile_verified','service_area_confirmed','tax_policy_confirmed','shipping_confirmed','stock_policy_confirmed','payment_policy_confirmed'],true);
$catalog=[];foreach([20=>['Lắp máy lạnh',400000],103=>['Ống đồng 6/10',200000],16=>['Dây điện máy lạnh',12000],18=>['E-ke dàn nóng',120000],99=>['Vật tư phụ',50000]] as $id=>$x)$catalog[]=['id'=>$id,'name'=>$x[0],'price'=>$x[1]];
$sel=['product_id'=>70538,'qty'=>1,'install'=>true,'pipe_id'=>103,'pipe_m'=>3,'wire_m'=>15,'bracket'=>true,'extra'=>true];$prod=['id'=>70538,'qty'=>1,'eligible'=>true,'stock_ok'=>true,'subtotal'=>$price,'install_allowed'=>true,'pipe_ids'=>[103]];
$now=time();$policy=$gates+['revision'=>digest('qa shipping'),'areas'=>['QA_AREA'=>['install_allowed'=>true,'rate_ids'=>['flat_rate:qa'],'free_shipping_confirmed'=>false]]];
$rate=['id'=>'flat_rate:qa','area'=>'QA_AREA','destination'=>$dest,'product_id'=>70538,'qty'=>1,'currency'=>'VND','available'=>true,'observed_at'=>$now,'net'=>50000,'tax'=>0,'gross'=>50000];
$sh=AreaShipping::quote($policy,'QA_AREA',$dest,70538,1,$rate,$now);
$tax=['context'=>digest('qa zero tax'),'product'=>['net'=>$price,'tax'=>0],'services'=>[],'shipping'=>$sh['tax']];foreach([20=>400000,103=>600000,16=>180000,18=>120000,99=>50000] as $id=>$v)$tax['services'][$id]=['net'=>$v,'tax'=>0];
$s=OrderIntent::snapshot($sel,$prod,$catalog,$sh['shipping'],$tax,$gates,$owner,$dest,'vietqr',['cash'=>true,'vietqr'=>true]);
$token=bin2hex(random_bytes(32));$stored=OrderIntent::issue($s,$token,$now);$raw=['request_id'=>bin2hex(random_bytes(16)),'confirmation_token'=>$token,'confirmed'=>true];$intent=OrderIntent::confirm($raw,$stored,$s,$now);$op=operation($intent);
$dir=$tmp.'/combo-extra-'.bin2hex(random_bytes(12));if(!mkdir($dir,0700))throw new RuntimeException('fixture dir');
file_put_contents($dir.'/fixture.json',json_encode(['customer'=>$user->ID,'owner'=>$owner,'address'=>$address,'intent'=>$intent,'snapshot'=>$s,'op'=>$op],JSON_THROW_ON_ERROR),LOCK_EX);
$procs=[];$exits=[];$results=[];
try{
    for($i=0;$i<4;$i++){
        $proc=proc_open([PHP_BINARY,__FILE__,'worker',$dir,(string)$i],[0=>['file','/dev/null','r'],1=>['file',$dir.'/out-'.$i,'w'],2=>['file',$dir.'/err-'.$i,'w']],$pipes);
        if(!is_resource($proc))throw new RuntimeException('worker spawn');$procs[$i]=$proc;
    }
    $deadline=microtime(true)+20;
    while(count(glob($dir.'/ready-*'))!==4){if(microtime(true)>$deadline)throw new RuntimeException('worker ready timeout');usleep(20000);}
    ck('four independent PHP workers ready',count($procs)===4);
    file_put_contents($dir.'/go','1',LOCK_EX);
    $deadline=microtime(true)+30;
    while(count($exits)<4){foreach($procs as $i=>$proc){if(isset($exits[$i]))continue;$status=proc_get_status($proc);if(!$status['running'])$exits[$i]=$status['exitcode'];}if(microtime(true)>$deadline)throw new RuntimeException('worker timeout');usleep(20000);}
    foreach($exits as $i=>$code){if($code!==0){echo 'worker exit '.$i.' '.$code.PHP_EOL;throw new RuntimeException('worker failed');}$r=json_decode(trim(file_get_contents($dir.'/out-'.$i)),true,8,JSON_THROW_ON_ERROR);if(!is_array($r))throw new RuntimeException('worker result');$results[]=$r;}
    ck('race exactly one create and three denied/replay',array_sum(array_column($results,'creates'))===1&&count(array_filter($results,static fn($r)=>$r['state']==='CREATED'))===1&&count(array_filter($results,static fn($r)=>in_array($r['state'],['DB_RACE_DENIED','RECONCILE_ONLY','REPLAY_EXISTING'],true)))===3);
    $id=array_values(array_filter($results,static fn($r)=>$r['state']==='CREATED'))[0]['id'];
    // Parent loaded the product before independent child processes mutated stock. Flush ONLY
    // this disposable request's nonpersistent object cache before readback; never production cache.
    $cachedStock=wc_get_product(70538)->get_stock_quantity();
    if(wp_using_ext_object_cache()===true||!wp_cache_flush_runtime())throw new RuntimeException('fixture cache gate');
    $freshStock=wc_get_product(70538)->get_stock_quantity();
    echo 'QA stock parent preflush='.(int)$cachedStock.' postflush='.(int)$freshStock.PHP_EOL;
    $orders=wc_get_orders(['limit'=>5,'return'=>'ids']);ck('race database exactly one order',count($orders)===1&&(int)$orders[0]===$id);
    $db=db();$ledger=ledger($db);$port=new WooPort($user->ID,$owner,$address);$r=$port->read($id);
    ck('race exact saved order',is_array($r)&&PaymentContract::verified($s,$r,$id,$op));
    ck('race durable replay same order',$ledger->lookup($intent)['order_id']===$id&&$ledger->reserve($intent)['decision']==='REPLAY_EXISTING');
    $handoff=$port->handoff($s,$id,$op,$ledger,$intent);
    echo 'QA race handoff '.($handoff!==null?'verified':'denied').' stock='.(int)wc_get_product(70538)->get_stock_quantity().PHP_EOL;
    ck('race handoff and stock once',$handoff!==null&&$freshStock===4&&wc_get_product(70538)->get_stock_quantity()===4);
    $o=wc_get_order($id);verify_qr($g,$o,$s['gross_total']);
    $o->update_status('cancelled','QA race cleanup');$o=wc_get_order($id);
    ck('race cancellation restores stock',wc_get_product(70538)->get_stock_quantity()===5);
    empty_qr($g,$o,'cancelled QR and email suppressed');
    ck('cancelled replay handoff denied',$port->handoff($s,$id,$op,$ledger,$intent)===null);
    cleanup($o);
    // Call the real gateway exactly once on a separate synthetic pending native order.
    $o=new WC_Order();$o->set_created_via('sangit-combo-extra-qa');$o->set_customer_id($user->ID);$o->set_address($address,'billing');$o->set_currency('VND');$o->set_payment_method('sangit_vietqr');$o->add_product(wc_get_product(70538),1);$o->calculate_totals(false);$o->save();
    $id=$o->get_id();$reply=$g->process_payment($id);$o=wc_get_order($id);
    ck('actual gateway process success unpaid on-hold',($reply['result']??null)==='success'&&$o->has_status('on-hold')&&!$o->is_paid()&&$o->get_date_paid()===null);
    ck('actual gateway return URL exact order',($reply['redirect']??null)===$g->get_return_url($o)&&str_starts_with($reply['redirect'],WP_HOME.'/')&&str_contains($reply['redirect'],'key='));
    ck('actual gateway stock once',wc_get_product(70538)->get_stock_quantity()===4);
    cleanup($o);ck('gateway cancellation stock restored',wc_get_product(70538)->get_stock_quantity()===5);
    foreach([[0,'VND','sangit_vietqr','zero'],[50000,'USD','sangit_vietqr','non-VND'],[50000,'VND','cod','COD']] as [$amount,$cur,$method,$label]){
        $o=blank_order($amount,$cur,$method);empty_qr($g,$o,$label.' QR and email suppressed');cleanup($o);
    }
    $o=blank_order(50000);$o->set_date_paid(time());$o->save();empty_qr($g,$o,'paid-date QR and email suppressed');cleanup($o);
    ck('zero remaining orders and stock restored',count(wc_get_orders(['limit'=>1,'return'=>'ids']))===0&&wc_get_product(70538)->get_stock_quantity()===5&&wc_get_product(70540)->get_stock_quantity()===5);
    echo "NATIVE EXTRA $mode $count PASS / 0 FAIL (concurrent real WC CRUD, synthetic gateway, no external QR or money)\n";
}finally{
    foreach($procs as $proc){if(is_resource($proc)){if(proc_get_status($proc)['running'])proc_terminate($proc);proc_close($proc);}}
    foreach(glob($dir.'/*')?:[] as $file){if(is_file($file))unlink($file);}rmdir($dir);
}
