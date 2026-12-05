<?php
declare(strict_types=1);
require __DIR__.'/vendor/autoload.php';
use App\Support\Env; use App\Support\Database; use App\Sms\MelipayamakClient;
$env=Env::load(__DIR__.'/.env'); if(!$env) exit("not installed\n"); date_default_timezone_set('Asia/Tehran');
$pdo=Database::connect(['host'=>$env['DB_HOST']??'localhost','database'=>$env['DB_DATABASE']??'','username'=>$env['DB_USERNAME']??'','password'=>$env['DB_PASSWORD']??'']);
$lockPath=__DIR__.'/storage/private/sms-cron.lock'; if(!is_dir(dirname($lockPath)))mkdir(dirname($lockPath),0700,true); $fh=fopen($lockPath,'c'); if(!$fh||!flock($fh,LOCK_EX|LOCK_NB))exit("locked\n");
$mode=(string)($pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='sms_mode'")->fetchColumn()?:'off');
if($mode==='off'){flock($fh,LOCK_UN);exit("off\n");}
$get=function(string $k,string $d='')use($pdo){$s=$pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key=?');$s->execute([$k]);$v=$s->fetchColumn();return $v===false?$d:(string)$v;};
$key=hash('sha256',(string)($env['APP_KEY']??'2kilopaper-local-key'),true); $dec=function(string $v)use($key){$r=base64_decode($v,true);return $r&&strlen($r)>16?(string)openssl_decrypt(substr($r,16),'AES-256-CBC',$key,OPENSSL_RAW_DATA,substr($r,0,16)):'';};
$u=$dec($get('sms_username'));$p=$dec($get('sms_password'));$from=$dec($get('sms_sender'));$footer=$get('sms_footer','لغو۱۱');$footerSecret=(int)($pdo->query("SELECT is_secret FROM app_settings WHERE setting_key='sms_footer'")->fetchColumn()?:0);if($footerSecret&&$footer!==''){for($i=0;$i<50;$i++){$next=$dec($footer);if($next===''||!preg_match('//u',$next)){$footer='';break;}$footer=$next;$raw=base64_decode($footer,true);if($raw===false||strlen($raw)<32||strlen($raw)%16!==0)break;}}$admin=$dec($get('sms_admin_mobile'));$method=$get('sms_method','normal');
$config=json_decode($get('sms_reminder_config',''),true);
$rules=is_array($config['rules']??null)?$config['rules']:[];
if(empty($rules)){
    $rules=[
        ['days'=>5, 'notify_customer'=>1, 'notify_staff'=>1],
        ['days'=>0, 'notify_customer'=>1, 'notify_staff'=>1]
    ];
}
$templates=is_array($config['templates']??null)?$config['templates']:[];
$client=($u!==''&&$p!=='')?new MelipayamakClient($u,$p):null;
$count=0;
if($method==='normal'&&$rules){
    $count=App\Sms\ReminderWorker::run($pdo,$rules,$mode,$footer,$client,$from,$admin,$templates);
    $count+=App\Sms\ReminderWorker::runMilestones($pdo,$mode,$footer,$client,$from,$admin);
}
if($client){try{$pendingMsgs=$pdo->query("SELECT id,provider_id FROM sms_outbox WHERE provider_id IS NOT NULL AND status='accepted' AND scheduled_at>=DATE_SUB(NOW(),INTERVAL 2 DAY) ORDER BY id DESC LIMIT 20")->fetchAll();if($pendingMsgs){$updSt=$pdo->prepare('UPDATE sms_outbox SET status=?,error_message=?,updated_at=NOW() WHERE id=?');$deliveryLabels=['0'=>'ارسال شده به مخابرات (در انتظار تحویل)','1'=>'رسیده به گوشی مخاطب','2'=>'نرسیده به گوشی','3'=>'خطای مخابراتی','8'=>'خطای اپراتور','16'=>'نرسیده به گوشی (لیست سیاه تبلیغاتی)'];foreach($pendingMsgs as $pm){$delRes=$client->getDelivery((string)$pm['provider_id']);if($delRes['ok']&&$delRes['value']!==null){$c=trim((string)$delRes['value']);$stVal=match($c){'1'=>'delivered','2','3','8','16'=>'failed',default=>null};if($stVal!==null){$updSt->execute([$stVal,$deliveryLabels[$c]??('کد تحویل: '.$c),(int)$pm['id']]);}}}}}catch(\Throwable $e){}}
$pdo->prepare("INSERT INTO app_settings(setting_key,setting_value,is_secret,updated_at) VALUES('sms_cron_last_run',NOW(),0,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()")->execute();
flock($fh,LOCK_UN); echo "reminders={$count}\n";
