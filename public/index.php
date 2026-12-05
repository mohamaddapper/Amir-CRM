<?php
declare(strict_types=1);
ini_set('display_errors','0'); ini_set('log_errors','1'); ini_set('error_log',dirname(__DIR__).'/storage/logs/php-errors.log');
require dirname(__DIR__).'/vendor/autoload.php';
use App\Support\Env; use App\Support\Database; use App\Support\Helpers;
$config=require dirname(__DIR__).'/config/app.php'; date_default_timezone_set($config['timezone']);
$env=Env::load(dirname(__DIR__).'/.env');
$sessionDir=dirname(__DIR__).'/storage/sessions';
if(!is_dir($sessionDir)){@mkdir($sessionDir,0755,true);}
if(is_dir($sessionDir)&&is_writable($sessionDir)){session_save_path($sessionDir);}
session_start(['cookie_httponly'=>true,'cookie_secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','cookie_samesite'=>'Lax']);
function e(?string $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function durationLabel(int $days):string{if($days>=29&&$days<=31)return '۱ ماهه';if($days>=90&&$days<=93)return '۳ ماهه';if($days>=180&&$days<=185)return '۶ ماهه';if($days===365)return '۱ ساله';return Helpers::faDigits((string)$days).' روز';}
function remainingLabel(string $endDate,string $status):string{if($status==='cancelled')return '';$today=new DateTimeImmutable('today');$end=new DateTimeImmutable($endDate);$days=(int)$today->diff($end)->format('%r%a');return $days<0?'':Helpers::faDigits((string)$days).' روز';}
function csrf():string{if(empty($_SESSION['_csrf']))$_SESSION['_csrf']=bin2hex(random_bytes(32));return $_SESSION['_csrf'];}
function showErrorPage(string $title, string $message, ?string $backUrl = null, int $httpCode = 400): never {
    http_response_code($httpCode);
    $backBtn = $backUrl 
        ? '<a class="btn" href="'.htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8').'">بازگشت</a>'
        : '<button class="btn" type="button" onclick="history.back()">بازگشت</button>';
    $content = '<div class="card" style="max-width:540px;margin:40px auto;text-align:center;padding:32px 24px">'
        .'<div style="margin-bottom:12px;color:var(--danger);display:flex;justify-content:center"><svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>'
        .'<h1 style="font-size:1.3rem;margin-bottom:12px;color:var(--danger)">'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'</h1>'
        .'<p style="color:var(--muted);margin-bottom:24px;line-height:1.8">'.htmlspecialchars($message, ENT_QUOTES, 'UTF-8').'</p>'
        .'<div class="form-actions" style="justify-content:center;margin:0">'.$backBtn.'</div>'
        .'</div>';
    if (function_exists('page')) {
        page($title, $content);
    } else {
        echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/assets/app.css?v=20261122-fin3"><title>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'</title></head><body><main class="wrap">'.$content.'</main></body></html>';
        exit;
    }
}
function check_csrf():void{if(!hash_equals($_SESSION['_csrf']??'',(string)($_POST['_csrf']??''))){showErrorPage('درخواست نامعتبر است', 'کد امنیتی نشست شما منقضی شده است. لطفاً صفحه را رفرش کرده و مجدداً تلاش کنید.', null, 419);}}
function db(array $env):PDO{return Database::connect(['host'=>$env['DB_HOST']??'localhost','database'=>$env['DB_DATABASE']??'','username'=>$env['DB_USERNAME']??'','password'=>$env['DB_PASSWORD']??'']);}
function ensureDatabaseSchema(PDO $pdo): void {
    $lockFile = dirname(__DIR__).'/storage/private/schema_v20261122_finance.lock';
    if (file_exists($lockFile)) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings(
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) NOT NULL UNIQUE,
            setting_value TEXT NULL,
            is_secret TINYINT(1) NOT NULL DEFAULT 0,
            updated_by BIGINT UNSIGNED NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {}

    $migrations = [
        "ALTER TABLE users ADD COLUMN role VARCHAR(30) NOT NULL DEFAULT 'owner'",
        "ALTER TABLE users ADD COLUMN username VARCHAR(100) NULL",
        "ALTER TABLE users ADD COLUMN mobile VARCHAR(30) NULL",
        "ALTER TABLE followups ADD COLUMN assigned_user_id BIGINT UNSIGNED NULL",
        "ALTER TABLE sms_outbox ADD COLUMN message_text TEXT NULL",
        "ALTER TABLE sms_outbox ADD COLUMN target_type VARCHAR(30) NOT NULL DEFAULT 'customer'",
        "ALTER TABLE customer_services ADD COLUMN reminder_admin_enabled TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE sms_outbox MODIFY COLUMN status ENUM('preview','queued','processing','accepted','delivered','failed','unknown','cancelled') NOT NULL DEFAULT 'preview'",
        "CREATE TABLE IF NOT EXISTS followups(
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_id BIGINT UNSIGNED NOT NULL,
            service_id BIGINT UNSIGNED NULL,
            result_type VARCHAR(100) NOT NULL,
            text TEXT NULL,
            next_followup_date DATE NULL,
            status ENUM('open','done') NOT NULL DEFAULT 'open',
            created_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY(service_id) REFERENCES customer_services(id) ON DELETE SET NULL,
            FOREIGN KEY(created_by) REFERENCES users(id),
            INDEX(next_followup_date,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE INDEX idx_users_username ON users(username)",
        "CREATE INDEX idx_users_mobile ON users(mobile)",
        "CREATE INDEX idx_customers_company ON customers(company_name)",
        "CREATE INDEX idx_customers_person ON customers(person_name)",
        "CREATE INDEX idx_services_status_end ON customer_services(status, end_date)",
        "CREATE INDEX idx_services_cust_status ON customer_services(customer_id, status)",
        "CREATE INDEX idx_sms_status_sched ON sms_outbox(status, scheduled_at)",
        "CREATE INDEX idx_sms_provider ON sms_outbox(provider_id)",
        "CREATE INDEX idx_followups_assigned_status ON followups(assigned_user_id, status, next_followup_date)",
        "ALTER TABLE customer_services ADD COLUMN invoice_id BIGINT UNSIGNED NULL",
        "CREATE INDEX idx_services_invoice ON customer_services(invoice_id)",
        "CREATE TABLE IF NOT EXISTS invoices(
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            invoice_number VARCHAR(50) NOT NULL UNIQUE,
            customer_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(190) NULL,
            type ENUM('invoice','proforma') NOT NULL DEFAULT 'invoice',
            status ENUM('unpaid','partial','paid','cancelled') NOT NULL DEFAULT 'unpaid',
            issue_date DATE NOT NULL,
            due_date DATE NULL,
            total_toman BIGINT UNSIGNED NOT NULL DEFAULT 0,
            discount_toman BIGINT UNSIGNED NOT NULL DEFAULT 0,
            final_toman BIGINT UNSIGNED NOT NULL DEFAULT 0,
            paid_toman BIGINT UNSIGNED NOT NULL DEFAULT 0,
            notes TEXT NULL,
            created_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY(created_by) REFERENCES users(id),
            INDEX(issue_date),
            INDEX(due_date),
            INDEX(status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS invoice_items(
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            invoice_id BIGINT UNSIGNED NOT NULL,
            service_id BIGINT UNSIGNED NULL,
            description VARCHAR(255) NOT NULL,
            quantity INT UNSIGNED NOT NULL DEFAULT 1,
            unit_price_toman BIGINT UNSIGNED NOT NULL DEFAULT 0,
            total_price_toman BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
            FOREIGN KEY(service_id) REFERENCES customer_services(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS invoice_milestones(
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            invoice_id BIGINT UNSIGNED NOT NULL,
            step_number INT UNSIGNED NOT NULL DEFAULT 1,
            title VARCHAR(190) NOT NULL,
            amount_toman BIGINT UNSIGNED NOT NULL DEFAULT 0,
            due_date DATE NOT NULL,
            status ENUM('pending','paid') NOT NULL DEFAULT 'pending',
            paid_at DATETIME NULL,
            followup_id BIGINT UNSIGNED NULL,
            reminder_sent TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
            FOREIGN KEY(followup_id) REFERENCES followups(id) ON DELETE SET NULL,
            INDEX(due_date,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS payments(
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_id BIGINT UNSIGNED NOT NULL,
            invoice_id BIGINT UNSIGNED NULL,
            milestone_id BIGINT UNSIGNED NULL,
            amount_toman BIGINT UNSIGNED NOT NULL DEFAULT 0,
            payment_date DATE NOT NULL,
            payment_method VARCHAR(50) NOT NULL DEFAULT 'card',
            tracking_code VARCHAR(100) NULL,
            bank_name VARCHAR(100) NULL,
            notes TEXT NULL,
            created_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE SET NULL,
            FOREIGN KEY(milestone_id) REFERENCES invoice_milestones(id) ON DELETE SET NULL,
            FOREIGN KEY(created_by) REFERENCES users(id),
            INDEX(payment_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];
    foreach ($migrations as $sql) {
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {}
    }
    @mkdir(dirname($lockFile), 0750, true);
    @file_put_contents($lockFile, date('c')." - Schema up to date\n");
}
if(!$env){showErrorPage('نصب انجام نشده است', 'ابتدا فایل install.php را در مرورگر اجرا کنید.', null, 503);}
$pdo=db($env);
ensureDatabaseSchema($pdo);
$action=$_GET['action']??'dashboard';
if($action==='logout'){session_destroy();header('Location: ?action=login');exit;}
if($action==='login'){ if($_SERVER['REQUEST_METHOD']==='POST'){check_csrf();$identity=trim(Helpers::digits((string)($_POST['email']??'')));$st=$pdo->prepare('SELECT * FROM users WHERE (email=? OR name=? OR username=? OR mobile=?) AND is_active=1 LIMIT 1');$st->execute([$identity,$identity,$identity,$identity]);$u=$st->fetch();if($u&&password_verify((string)($_POST['password']??''),$u['password_hash'])){session_regenerate_id(true);$_SESSION['user_id']=$u['id'];$_SESSION['user_name']=$u['name'];$_SESSION['user_role']=$u['role']??'owner';header('Location: ?');exit;}$error='ایمیل، نام کاربری، موبایل یا رمز عبور نادرست است.';}?><!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><link rel="stylesheet" href="/assets/app.css?v=20261114-login2"><title>ورود</title><div class="card login-card"><h1>ورود به سامانه</h1><?php if(isset($error)):?><p><?=e($error)?></p><?php endif?><form method="post"><input type="hidden" name="_csrf" value="<?=e(csrf())?>"><label>ایمیل، نام کاربری یا موبایل</label><input name="email" type="text" autocomplete="username" required><label>رمز عبور</label><input name="password" type="password" required><button>ورود</button></form></div></html><?php exit;}
if(empty($_SESSION['user_id'])){header('Location: ?action=login');exit;}
$me=$pdo->prepare('SELECT id,name,role,is_active FROM users WHERE id=? LIMIT 1');$me->execute([(int)$_SESSION['user_id']]);$currentUser=$me->fetch();if(!$currentUser||(int)$currentUser['is_active']!==1){session_destroy();header('Location: ?action=login');exit;}$_SESSION['user_name']=$currentUser['name'];$_SESSION['user_role']=$currentUser['role']??'viewer';
function canAction(string $action): bool {
    $role=(string)($_SESSION['user_role']??'viewer');
    if($role==='owner') return true;
    if($role==='viewer') return in_array($action,['dashboard','customers','customer_detail','services','followups','service_types','sms_log','finances','invoices','invoice_view','invoice_print'],true);
    if($role==='manager') return !in_array($action,['users','user_create','sms_settings_save','sms_connection_test','sms_test_send'],true);
    if($role==='staff') return in_array($action,['dashboard','customers','customer_detail','customer_form','customer_create','services','service_form','service_create','service_edit','service_update','renew_form','renew_create','followups','followup_create','followup_edit','followup_update','followup_done','followup_delete','service_types','sms_log','sms_check_delivery','sms_delivery_sync','finances','invoices','invoice_form','invoice_create','invoice_view','invoice_print','invoice_edit','invoice_update','payment_create'],true);
    return false;
}
function renderNavHtml(string $currentAction = ''): string {
    $canSettings = canAction('settings');
    $canCustomerForm = canAction('customer_form');
    $canServices = canAction('services');
    $canServiceTypes = canAction('service_types');
    $canFinances = canAction('finances');
    $canFollowups = canAction('followups');
    $canSmsLog = canAction('sms_log');

    $html = '<div class="nav-frame">';
    $html .= '<header class="topbar">';
    $html .= '<div class="brand">امیر حسینی <span class="muted">/ مدیریت مشتریان</span></div>';
    $html .= '<nav class="nav" data-grouped="1">';
    $html .= '<span class="nav-top">';
    $html .= '<a class="btn btn-secondary icon-only logout-icon" href="?action=logout" aria-label="خروج" title="خروج"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg></a>';
    if ($canSettings) {
        $html .= '<a class="btn icon-only" href="?action=settings" aria-label="تنظیمات" title="تنظیمات"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg></a>';
    }
    $html .= '<button type="button" class="theme-toggle" title="تغییر حالت روز و شب" aria-label="تغییر حالت روز و شب"></button>';
    $html .= '</span>';
    $html .= '</nav>';
    $html .= '</header>';
    $html .= '<div class="nav-lower">';
    $html .= '<span class="nav-bottom">';
    $html .= '<a class="btn'.($currentAction==='dashboard'?' active':'').'" href="?">داشبورد</a>';
    $html .= '<a class="btn'.($currentAction==='customers'?' active':'').'" href="?action=customers">مشتریان</a>';
    if ($canCustomerForm) {
        $html .= '<a class="btn'.($currentAction==='customer_form'?' active':'').'" href="?action=customer_form">مشتری جدید</a>';
    }
    if ($canServices) {
        $html .= '<a class="btn'.($currentAction==='services'?' active':'').'" href="?action=services">خدمات</a>';
    }
    if ($canServiceTypes) {
        $html .= '<a class="btn'.($currentAction==='service_types'?' active':'').'" href="?action=service_types">انواع خدمت</a>';
    }
    if ($canFinances) {
        $html .= '<a class="btn'.(in_array($currentAction,['finances','invoices','invoice_form','invoice_view','invoice_edit'],true)?' active':'').'" href="?action=finances">مالی و فاکتورها</a>';
    }
    if ($canFollowups) {
        $html .= '<a class="btn'.($currentAction==='followups'?' active':'').'" href="?action=followups">پیگیری‌ها</a>';
    }
    if ($canSmsLog) {
        $html .= '<a class="btn'.($currentAction==='sms_log'?' active':'').'" href="?action=sms_log">گزارش پیامک‌ها</a>';
    }
    $html .= '<a class="btn'.(in_array($currentAction,['birthdays','birthday_edit'],true)?' active':'').'" href="?action=birthdays">تاریخ تولد</a>';
    $html .= '<a class="btn'.(in_array($currentAction,['sites','site_edit'],true)?' active':'').'" href="?action=sites">سایت</a>';
    $html .= '</span>';
    $html .= '</div>';
    $html .= '</div>';
    return $html;
}
if(($_SESSION['user_role']??'viewer')==='viewer'){ob_start(function(string $html):string{$html=preg_replace('~<a\b[^>]*href=["\']\?action=(?:customer_form|service_form|import_source|settings|sms_settings|users|service_types|service_type_edit|renew_form|invoice_form|invoice_edit)(?:[^"\']*)["\'][^>]*>.*?</a>~is','',$html);$html=preg_replace('~<form\b[^>]*action=["\']\?action=(?:service_create|followup_create|service_type_create|contact_create|service_type_delete|followup_done|invoice_create|invoice_update|invoice_delete|payment_create|payment_delete)(?:[^"\']*)["\'][^>]*>.*?</form>~is','',$html);return $html;});}

$publicActions=['login','logout','dashboard','birthdays','birthday_create','birthday_edit','birthday_update','birthday_delete','sites','site_create','site_edit','site_update','site_delete'];
if(!in_array($action,$publicActions,true) && !canAction($action)){showErrorPage('دسترسی غیرمجاز', 'دسترسی شما برای این بخش کافی نیست.', '?', 403);}
require dirname(__DIR__).'/app/ExtraRoutes.php';
require dirname(__DIR__).'/app/BirthdayRoutes.php';
require dirname(__DIR__).'/app/SiteRoutes.php';
$writeActions=['customer_create','service_create','renew_create','followup_create','contact_create','customer_archive','user_create','service_type_create','invoice_create','invoice_update','invoice_delete','payment_create','payment_delete']; if($_SERVER['REQUEST_METHOD']==='POST' && in_array($action,$writeActions,true) && (($_SESSION['user_role']??'owner')==='viewer')){showErrorPage('دسترسی محدود', 'نقش مشاهده‌گر اجازهٔ تغییر اطلاعات ندارد.', '?', 403);}
if($action==='customer_create'&&$_SERVER['REQUEST_METHOD']==='POST'){check_csrf();$display=trim((string)($_POST['display_name']??''));$company=trim((string)($_POST['company_name']??''));$person=trim((string)($_POST['person_name']??''));if($display==='')showErrorPage('خطای اعتبارسنجی', 'نام نمایشی الزامی است.', '?action=customer_form', 422);$normDisplay=Helpers::normalize($display);$normCompany=Helpers::normalize($company);$normPerson=Helpers::normalize($person);$norms=array_values(array_filter([$normDisplay,$normCompany,$normPerson]));$placeholders=implode(',',array_fill(0,count($norms),'?'));$st=$pdo->prepare("SELECT id,display_name,company_name,person_name FROM customers WHERE display_name IN ($placeholders) OR company_name IN ($placeholders) OR person_name IN ($placeholders) LIMIT 20");$st->execute(array_merge($norms,$norms,$norms));foreach($st->fetchAll() as $dupe){$existing=array_values(array_filter([Helpers::normalize((string)$dupe['display_name']),Helpers::normalize((string)$dupe['company_name']),Helpers::normalize((string)$dupe['person_name'])]));if(array_intersect($norms,$existing))showErrorPage('مشتری تکراری', 'یکی از نام‌های واردشده با مشتری «'.$dupe['display_name'].'» مشابه یا تکراری است.', '?action=customer_form', 409);}$st=$pdo->prepare('INSERT INTO customers(kind,display_name,company_name,person_name,notes,is_active,sms_allowed,created_at) VALUES(?,?,?,?,?,1,?,NOW())');$st->execute([$_POST['kind']??'company',$display,$company?:null,$person?:null,trim($_POST['notes']??'')?:null,!empty($_POST['sms_allowed'])?1:0]);header('Location: ?action=customers');exit;}
if($action==='customer_duplicate_check'){header('Content-Type: application/json; charset=utf-8');$id=(int)($_GET['id']??0);$q=trim((string)($_GET['q']??''));$n=Helpers::normalize($q);$found=[];if($n!==''){$st=$pdo->prepare('SELECT id,display_name,company_name,person_name FROM customers WHERE id<>? AND (display_name LIKE ? OR company_name LIKE ? OR person_name LIKE ?) LIMIT 30');$like='%'.$n.'%';$st->execute([$id,$like,$like,$like]);foreach($st->fetchAll() as $c){foreach([$c['display_name'],$c['company_name'],$c['person_name']] as $f){if($f!==null&&Helpers::normalize((string)$f)===$n){$found[]=['id'=>(int)$c['id'],'name'=>(string)$c['display_name']];break;}}if(!empty($found))break;}}echo json_encode(['duplicate'=>!empty($found),'matches'=>$found],JSON_UNESCAPED_UNICODE);exit;}
if($action==='customer_edit'){ $id=(int)($_GET['id']??0);$st=$pdo->prepare('SELECT * FROM customers WHERE id=?');$st->execute([$id]);$c=$st->fetch();if(!$c)showErrorPage('مشتری پیدا نشد', 'مشتری مورد نظر یافت نشد.', '?action=customers', 404);?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><link rel="stylesheet" href="/assets/app.css?v=20261122-fin3"><meta name="viewport" content="width=device-width,initial-scale=1"><script src="/assets/app.js?v=20261122-fin3" defer></script><title>ویرایش مشتری</title></head><body><main class="wrap"><?=renderNavHtml('customers')?><div class="card"><h1>ویرایش مشتری</h1><form method="post" action="?action=customer_update"><input type="hidden" name="_csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=$id?>"><label>نوع<select name="kind"><option value="company"<?=$c['kind']==='company'?' selected':''?>>شرکت</option><option value="person"<?=$c['kind']==='person'?' selected':''?>>شخص حقیقی</option></select></label><label>نام نمایشی <span class="required-mark">*</span><input name="display_name" class="dup-check" data-duplicate-label="نام نمایشی" value="<?=e($c['display_name'])?>" required><small class="duplicate-hint" aria-live="polite"></small></label><label>نام شرکت <span class="required-mark">*</span><input name="company_name" required class="dup-check" data-duplicate-label="نام شرکت" value="<?=e($c['company_name'])?>"><small class="duplicate-hint" aria-live="polite"></small></label><label>نام شخص/مسئول<input name="person_name" class="dup-check" data-duplicate-label="نام شخص/مسئول" value="<?=e($c['person_name'])?>"><small class="duplicate-hint" aria-live="polite"></small></label><label>توضیحات<textarea name="notes"><?=e($c['notes'])?></textarea></label><label><input type="checkbox" name="sms_allowed" value="1"<?=$c['sms_allowed']?' checked':''?>> اجازهٔ پیامک</label><div class="form-actions"><button class="btn">ذخیره تغییرات</button><a class="btn btn-secondary" href="?action=customers">انصراف</a></div><script>(function(){var form=document.currentScript.closest("form"),id=new URLSearchParams(location.search).get("id")||0;if(!form)return;form.querySelectorAll(".dup-check").forEach(function(input){var timer;input.addEventListener("input",function(){clearTimeout(timer);var q=input.value.trim(),hint=input.parentElement.querySelector(".duplicate-hint");if(!q){hint.textContent="";return}timer=setTimeout(function(){fetch("?action=customer_duplicate_check&q="+encodeURIComponent(q)+"&id="+id).then(function(r){return r.json()}).then(function(x){if(x.duplicate){hint.textContent="این نام قبلاً برای مشتری «"+x.matches[0].name+"» ثبت شده است.";hint.className="duplicate-hint duplicate-error"}else{hint.textContent="نام قابل استفاده است.";hint.className="duplicate-hint duplicate-ok"}}).catch(function(){})},250)})})})()</script><script>(function(){var form=document.currentScript.closest("form"),company=form.querySelector("[name=company_name]"),display=form.querySelector("[name=display_name]"),save=form.querySelector("button[type=submit]"),hint=display&&display.parentElement.querySelector(".duplicate-hint"),touched=false,duplicate=false,timer;if(!form||!company||!display||!save)return;var dl=company.closest("label"),dd=display.closest("label");if(dl&&dd)dd.parentNode.insertBefore(dl,dd);if(!display.value.trim())display.value=company.value;function check(){save.disabled=!(company.value.trim()&&display.value.trim()&&!duplicate)}function checkDup(){clearTimeout(timer);var q=display.value.trim();if(!q){duplicate=false;if(hint)hint.textContent="";check();return}timer=setTimeout(function(){fetch("?action=customer_duplicate_check&q="+encodeURIComponent(q)+"&id="+(new URLSearchParams(location.search).get("id")||0)).then(function(r){return r.json()}).then(function(x){duplicate=!!x.duplicate;if(hint){hint.textContent=duplicate?"این نام قبلاً برای مشتری «"+x.matches[0].name+"» ثبت شده است.":"نام قابل استفاده است.";hint.className="duplicate-hint "+(duplicate?"duplicate-error":"duplicate-ok")}check()}).catch(function(){check()})},250)}company.addEventListener("input",function(){if(!touched)display.value=company.value;checkDup()});display.addEventListener("input",function(){touched=true;checkDup()});form.addEventListener("submit",function(e){check();if(save.disabled)e.preventDefault()});check();checkDup()})()</script></form></div></main></body></html><?php exit;}
if($action==='customer_update'&&$_SERVER['REQUEST_METHOD']==='POST'){if(($_SESSION['user_role']??'')==='viewer')showErrorPage('دسترسی محدود', 'نقش مشاهده‌گر اجازهٔ تغییر اطلاعات ندارد.', '?', 403);check_csrf();$id=(int)($_POST['id']??0);$display=trim((string)($_POST['display_name']??''));$company=trim((string)($_POST['company_name']??''));$person=trim((string)($_POST['person_name']??''));if($display==='')showErrorPage('خطای اعتبارسنجی', 'نام نمایشی الزامی است.', '?action=customer_edit&id='.$id, 422);$normDisplay=Helpers::normalize($display);$normCompany=Helpers::normalize($company);$normPerson=Helpers::normalize($person);$norms=array_values(array_filter([$normDisplay,$normCompany,$normPerson]));$placeholders=implode(',',array_fill(0,count($norms),'?'));$st=$pdo->prepare("SELECT id,display_name,company_name,person_name FROM customers WHERE id<>? AND (display_name IN ($placeholders) OR company_name IN ($placeholders) OR person_name IN ($placeholders)) LIMIT 20");$st->execute(array_merge([$id],$norms,$norms,$norms));foreach($st->fetchAll() as $dupe){$existing=array_values(array_filter([Helpers::normalize((string)$dupe['display_name']),Helpers::normalize((string)$dupe['company_name']),Helpers::normalize((string)$dupe['person_name'])]));if(array_intersect($norms,$existing))showErrorPage('مشتری تکراری', 'یکی از نام‌های واردشده با مشتری دیگری مشابه است.', '?action=customer_edit&id='.$id, 409);}$st=$pdo->prepare('UPDATE customers SET kind=?,display_name=?,company_name=?,person_name=?,notes=?,sms_allowed=?,updated_at=NOW() WHERE id=?');$st->execute([$_POST['kind']??'company',$display,$company?:null,$person?:null,trim($_POST['notes']??'')?:null,!empty($_POST['sms_allowed'])?1:0,$id]);header('Location: ?action=customers');exit;}
if($action==='customer_delete_confirm'){if(($_SESSION['user_role']??'')!=='owner')showErrorPage('دسترسی غیرمجاز', 'فقط مالک سیستم اجازهٔ حذف کامل دارد.', '?action=customers', 403);$id=(int)($_GET['id']??0);$st=$pdo->prepare('SELECT id,display_name FROM customers WHERE id=?');$st->execute([$id]);$c=$st->fetch();if(!$c)showErrorPage('مشتری پیدا نشد', 'مشتری مورد نظر یافت نشد.', '?action=customers', 404);page('تأیید حذف کامل','<div class="card"><h1>حذف کامل مشتری</h1><p>مشتری «'.e($c['display_name']).'» و خدمات، مخاطبان، پیگیری‌ها و صف پیامک مرتبط حذف می‌شوند.</p><form method="post" action="?action=customer_delete"><input type="hidden" name="_csrf" value="'.e(csrf()).'"><input type="hidden" name="id" value="'.$id.'"><button class="btn btn-danger" type="submit">حذف کامل و غیرقابل‌بازگشت</button><a class="btn btn-secondary" href="?action=customers">انصراف</a></form></div>');}
if($action==='customer_delete'&&$_SERVER['REQUEST_METHOD']==='POST'){if(($_SESSION['user_role']??'')!=='owner')showErrorPage('دسترسی غیرمجاز', 'فقط مالک سیستم اجازهٔ حذف کامل دارد.', '?action=customers', 403);check_csrf();$id=(int)($_POST['id']??0);$pdo->beginTransaction();try{$sSt=$pdo->prepare('SELECT id FROM customer_services WHERE customer_id=?');$sSt->execute([$id]);$sIds=$sSt->fetchAll(PDO::FETCH_COLUMN);if(!empty($sIds)){$cleanSIds=array_filter(array_map('intval',$sIds));if(!empty($cleanSIds)){$in=implode(',',$cleanSIds);$pdo->exec("DELETE FROM sms_outbox WHERE service_id IN ($in)");}}$st=$pdo->prepare('DELETE FROM followups WHERE customer_id=?');$st->execute([$id]);$st=$pdo->prepare('DELETE FROM contacts WHERE customer_id=?');$st->execute([$id]);$st=$pdo->prepare('DELETE FROM customer_services WHERE customer_id=?');$st->execute([$id]);$st=$pdo->prepare('DELETE FROM customers WHERE id=?');$st->execute([$id]);$pdo->commit();header('Location: ?action=customers');exit;}catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}showErrorPage('خطای پایگاه داده', 'حذف کامل انجام نشد: '.$e->getMessage(), '?action=customers', 500);}}
if($action==='customer_form'){?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><link rel="stylesheet" href="/assets/app.css?v=20261122-fin3"><meta name="viewport" content="width=device-width,initial-scale=1"><script src="/assets/app.js?v=20261122-fin3" defer></script><title>مشتری جدید</title></head><body><main class="wrap"><?=renderNavHtml('customer_form')?><div class="card"><h1>مشتری جدید</h1><form method="post" action="?action=customer_create"><input type="hidden" name="_csrf" value="<?=e(csrf())?>"><label>نوع<select name="kind"><option value="company">شرکت</option><option value="person">شخص حقیقی</option></select></label><label>نام نمایشی <span class="required-mark">*</span><input name="display_name" class="dup-check" data-duplicate-label="نام نمایشی" required><small class="duplicate-hint" aria-live="polite"></small></label><label>نام شرکت <span class="required-mark">*</span><input name="company_name" class="dup-check" required data-duplicate-label="نام شرکت"><small class="duplicate-hint" aria-live="polite"></small></label><label>نام شخص/مسئول<input name="person_name" class="dup-check" data-duplicate-label="نام شخص/مسئول"><small class="duplicate-hint" aria-live="polite"></small></label><label>توضیحات<textarea name="notes"></textarea></label><label><input type="checkbox" name="sms_allowed" value="1"> اجازهٔ پیامک</label><div class="form-actions"><button class="btn" type="submit">ذخیره مشتری</button><a class="btn btn-secondary" href="?action=customers">انصراف و بازگشت</a></div><script>(function(){var form=document.currentScript.closest("form"),id=0;if(!form)return;form.querySelectorAll(".dup-check").forEach(function(input){var timer;input.addEventListener("input",function(){clearTimeout(timer);var q=input.value.trim(),hint=input.parentElement.querySelector(".duplicate-hint");if(!q){hint.textContent="";return}timer=setTimeout(function(){fetch("?action=customer_duplicate_check&q="+encodeURIComponent(q)+"&id="+id).then(function(r){return r.json()}).then(function(x){if(x.duplicate){hint.textContent="این نام قبلاً برای مشتری «"+x.matches[0].name+"» ثبت شده است.";hint.className="duplicate-hint duplicate-error"}else{hint.textContent="نام قابل استفاده است.";hint.className="duplicate-hint duplicate-ok"}}).catch(function(){})},250)})})})()</script><script>(function(){var form=document.currentScript.closest("form"),company=form.querySelector("[name=company_name]"),display=form.querySelector("[name=display_name]"),save=form.querySelector("button[type=submit]"),hint=display&&display.parentElement.querySelector(".duplicate-hint"),touched=false,duplicate=false,timer;if(!form||!company||!display||!save)return;var dl=company.closest("label"),dd=display.closest("label");if(dl&&dd)dd.parentNode.insertBefore(dl,dd);if(!display.value.trim())display.value=company.value;function check(){save.disabled=!(company.value.trim()&&display.value.trim()&&!duplicate)}function checkDup(){clearTimeout(timer);var q=display.value.trim();if(!q){duplicate=false;if(hint)hint.textContent="";check();return}timer=setTimeout(function(){fetch("?action=customer_duplicate_check&q="+encodeURIComponent(q)+"&id="+(new URLSearchParams(location.search).get("id")||0)).then(function(r){return r.json()}).then(function(x){duplicate=!!x.duplicate;if(hint){hint.textContent=duplicate?"این نام قبلاً برای مشتری «"+x.matches[0].name+"» ثبت شده است.":"نام قابل استفاده است.";hint.className="duplicate-hint "+(duplicate?"duplicate-error":"duplicate-ok")}check()}).catch(function(){check()})},250)}company.addEventListener("input",function(){if(!touched)display.value=company.value;checkDup()});display.addEventListener("input",function(){touched=true;checkDup()});form.addEventListener("submit",function(e){check();if(save.disabled)e.preventDefault()});check();checkDup()})()</script></form></div></main></body></html><?php exit;}
if($action==='customers'){$rows=$pdo->query('SELECT c.*,u.name AS assigned_name FROM customers c LEFT JOIN users u ON u.id=c.assigned_user_id ORDER BY c.id DESC')->fetchAll();$canWrite=(($_SESSION['user_role']??'viewer')!=='viewer');?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><link rel="stylesheet" href="/assets/app.css?v=20261122-fin3"><script src="/assets/app.js?v=20261122-fin3" defer></script><meta name="viewport" content="width=device-width,initial-scale=1"><title>مشتریان</title></head><body><main class="wrap"><?=renderNavHtml('customers')?><div class="card"><div class="section-head"><h1>مشتریان</h1><?php if($canWrite):?><a class="btn" href="?action=customer_form">مشتری جدید</a><?php endif;?></div><div class="table-wrap"><table><thead><tr><th>نام مشتری</th><th>نوع</th><th>پیامک</th><th style="width:80px">عملیات</th></tr></thead><tbody><?php $cIdx=0; foreach($rows as $r): $rClass=($cIdx%2===0)?'row-white':'row-striped'; $cIdx++; ?><tr class="<?=$rClass?>"><td><a class="customer-table-link" style="font-weight:700" href="?action=customer_detail&id=<?=$r['id']?>"><?=e($r['display_name'])?></a></td><td><?=e($r['kind']==='company'?'شرکت':'شخص حقیقی')?></td><td><?=((int)$r['sms_allowed'])?'<span class="badge badge-success">مجاز</span>':'<span class="badge" style="background:#f1f5f9;color:var(--muted)">خاموش</span>'?></td><td><?php if($canWrite):?><details class="action-dropdown"><summary class="btn-action-trigger" title="عملیات"><span>عملیات</span><span class="action-arrow">▾</span></summary><div class="action-dropdown-menu"><a class="action-menu-item item-edit" href="?action=customer_edit&amp;id=<?=$r['id']?>"><span class="action-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg></span><span class="action-label">ویرایش</span></a><a class="action-menu-item item-delete" href="?action=customer_delete_confirm&amp;id=<?=$r['id']?>"><span class="action-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg></span><span class="action-label">حذف</span></a></div></details><?php else:?>-<?php endif;?></td></tr><?php endforeach?></tbody></table></div></div></main></body></html><?php exit;}
$smsCredit='نامشخص';$smsCreditAt='';try{$su=smsDecrypt(smsSetting($pdo,'sms_username'),$env);$sp=smsDecrypt(smsSetting($pdo,'sms_password'),$env);$checked=smsSetting($pdo,'sms_credit_checked_at','');$cached=smsSetting($pdo,'sms_credit_value','');if($su!==''&&$sp!==''){if($cached!==''&&$checked!==''&&(time()-strtotime($checked)<600)){$smsCredit=$cached;$smsCreditAt=$checked;}else{$cr=(new \App\Sms\MelipayamakClient($su,$sp))->getCredit();if($cr['ok']){$smsCredit=(string)($cr['value']??'دریافت شد');smsSave($pdo,'sms_credit_value',$smsCredit,false,$env);smsSave($pdo,'sms_credit_checked_at',date('Y-m-d H:i:s'),false,$env);$smsCreditAt=date('Y-m-d H:i:s');}}}}catch(Throwable $e){} if(is_numeric($smsCredit))$smsCredit=strtr(number_format((float)$smsCredit,2,'.',','),['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']); $stats=['customers'=>(int)$pdo->query("SELECT COUNT(*) FROM customers WHERE is_active=1")->fetchColumn(),'services'=>(int)$pdo->query("SELECT COUNT(*) FROM customer_services WHERE status NOT IN ('cancelled','archived') AND start_date<=CURDATE() AND end_date>=CURDATE()")->fetchColumn(),'expired'=>(int)$pdo->query("SELECT COUNT(*) FROM customer_services WHERE end_date<CURDATE() AND status NOT IN ('cancelled','archived')")->fetchColumn(),'pending'=>(int)$pdo->query("SELECT COUNT(*) FROM customer_services WHERE status NOT IN ('cancelled','archived') AND start_date>CURDATE()")->fetchColumn(),'near'=>(int)$pdo->query("SELECT COUNT(*) FROM customer_services WHERE status NOT IN ('cancelled','archived') AND start_date<=CURDATE() AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 5 DAY)")->fetchColumn(),'partial'=>(int)$pdo->query("SELECT COUNT(*) FROM customer_services WHERE payment_status='partial' AND status<>'archived'")->fetchColumn(),'follow_today'=>(int)$pdo->query("SELECT COUNT(*) FROM followups WHERE status='open' AND next_followup_date=CURDATE()")->fetchColumn(),'follow_late'=>(int)$pdo->query("SELECT COUNT(*) FROM followups WHERE status='open' AND next_followup_date<CURDATE()")->fetchColumn(),'sms_failed'=>(int)$pdo->query("SELECT COUNT(*) FROM sms_outbox WHERE status IN ('failed','unknown')")->fetchColumn()]; $rst=$pdo->query("SELECT c.id AS customer_id,c.display_name,t.title,t.category,s.end_date,DATEDIFF(s.end_date,CURDATE()) AS days_left FROM customer_services s JOIN customers c ON c.id=s.customer_id JOIN service_types t ON t.id=s.service_type_id WHERE s.status NOT IN ('cancelled','archived') AND s.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 1 MONTH) ORDER BY s.end_date LIMIT 100");$remaining=$rst->fetchAll();
$finStats=['month_paid'=>0,'unpaid'=>0,'milestones_due'=>0];
try{
    $finStats['month_paid']=(int)$pdo->query("SELECT COALESCE(SUM(amount_toman),0) FROM payments WHERE payment_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn();
    $finStats['unpaid']=(int)$pdo->query("SELECT COALESCE(SUM(final_toman - paid_toman),0) FROM invoices WHERE status IN ('unpaid','partial')")->fetchColumn();
    $finStats['milestones_due']=(int)$pdo->query("SELECT COUNT(*) FROM invoice_milestones WHERE status='pending' AND due_date <= CURDATE()")->fetchColumn();
}catch(\Throwable $e){}
$isPrivilegedUser=in_array(($_SESSION['user_role']??''),['owner','manager'],true);
$activeUsers=$isPrivilegedUser?$pdo->query('SELECT id,name FROM users WHERE is_active=1 ORDER BY name')->fetchAll():[];
$requestedUser=isset($_GET['followup_user'])?trim((string)$_GET['followup_user']):null;
if($isPrivilegedUser && $requestedUser!==null){
    $selectedFollowupUser=($requestedUser==='all')?0:(int)$requestedUser;
} else {
    $selectedFollowupUser=(int)$_SESSION['user_id'];
}
$followupWhere=["f.status='open'"];
$followupParams=[];
if($selectedFollowupUser>0){
    $followupWhere[]="f.assigned_user_id=?";
    $followupParams[]=$selectedFollowupUser;
} elseif($selectedFollowupUser===0 && $isPrivilegedUser){
    // All open followups
} else {
    $followupWhere[]="f.assigned_user_id=?";
    $followupParams[]=(int)$_SESSION['user_id'];
}
$followupSql="SELECT f.*, 
    c.id AS customer_id, c.display_name, c.company_name, 
    t.title AS service_title, 
    u.name AS assigned_name,
    ct.name AS contact_name, ct.mobile AS contact_mobile
    FROM followups f
    JOIN customers c ON c.id=f.customer_id
    LEFT JOIN customer_services s ON s.id=f.service_id
    LEFT JOIN service_types t ON t.id=s.service_type_id
    LEFT JOIN users u ON u.id=f.assigned_user_id
    LEFT JOIN contacts ct ON ct.id = (
        SELECT csub.id FROM contacts csub 
        WHERE csub.customer_id = c.id AND csub.is_active = 1 
        ORDER BY csub.is_primary DESC, csub.id ASC LIMIT 1
    )
    WHERE ".implode(' AND ',$followupWhere)."
    ORDER BY 
        CASE 
            WHEN f.next_followup_date IS NOT NULL AND f.next_followup_date < CURDATE() THEN 1
            WHEN f.next_followup_date = CURDATE() THEN 2
            WHEN f.next_followup_date > CURDATE() THEN 3
            ELSE 4
        END ASC,
        f.next_followup_date ASC,
        f.id DESC";
$fSt=$pdo->prepare($followupSql);
$fSt->execute($followupParams);
$userFollowups=$fSt->fetchAll();

$followupSectionTitle='پیگیری‌های شما (نیازمند اقدام)';
if($selectedFollowupUser===0){
    $followupSectionTitle='همه پیگیری‌های باز در سامانه';
}elseif($selectedFollowupUser!==(int)$_SESSION['user_id']){
    $uName='کاربر';
    foreach($activeUsers as $au){if((int)$au['id']===$selectedFollowupUser){$uName=$au['name'];break;}}
    $followupSectionTitle='پیگیری‌های اختصاص‌یافته به «'.$uName.'»';
}
$followupNotice='';
if(isset($_GET['followup_done'])){
    $followupNotice='<div style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;border-radius:10px;padding:10px 16px;margin-bottom:18px;font-weight:600">✓ پیگیری موردنظر با موفقیت به وضعیت «انجام‌شده» تغییر یافت.</div>';
}elseif(isset($_GET['followup_updated'])){
    $followupNotice='<div style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;border-radius:10px;padding:10px 16px;margin-bottom:18px;font-weight:600">✓ تغییرات پیگیری با موفقیت ذخیره شد.</div>';
}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><link rel="stylesheet" href="/assets/app.css?v=20261122-fin3"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($config['name'])?></title><script src="/assets/app.js?v=20261122-fin3" defer></script></head><body><main class="wrap"><?=renderNavHtml('dashboard')?><div class="welcome">سلام <?=e($_SESSION['user_name']??'')?></div><?=$followupNotice?><h1>داشبورد</h1><div class="grid"><div class="card today-card"><strong>تاریخ امروز</strong><div class="sms-credit-value"><?=e(Helpers::faDigits(Helpers::gregorianToJalali(date('Y-m-d'))))?></div><small><?=e(Helpers::faDigits(date('Y/m/d')))?></small></div><div class="card sms-credit-card"><strong>اعتبار پنل پیامکی</strong><div class="sms-credit-value"><?=e($smsCredit)?></div><small>آخرین بررسی: <?=e($smsCreditAt?:'هنوز بررسی نشده')?></small></div><div class="card">مشتریان فعال<div class="num"><?=$stats['customers']?></div></div><div class="card">خدمات جاری<div class="num"><?=$stats['services']?></div></div><div class="card">در انتظار شروع<div class="num"><?=$stats['pending']?></div></div><div class="card">نزدیک انقضا<div class="num"><?=$stats['near']?></div></div><div class="card">خدمات منقضی<div class="num"><?=$stats['expired']?></div></div><div class="card">پرداخت ناقص<div class="num"><?=$stats['partial']?></div></div><div class="card">پیگیری امروز<div class="num"><?=$stats['follow_today']?></div></div><div class="card">پیگیری عقب‌افتاده<div class="num"><?=$stats['follow_late']?></div></div><div class="card">پیامک ناموفق/نامشخص<div class="num"><a href="?action=sms_log&amp;status=failed" style="color:inherit;text-decoration:none"><?=$stats['sms_failed']?></a></div></div><?php if(canAction('finances')):?><div class="card"><a href="?action=finances" style="color:inherit;text-decoration:none"><strong>دریافتی ماه جاری</strong><div class="num" style="font-size:1.15rem;margin-top:6px"><?=Helpers::faDigits(formatToman($finStats['month_paid']))?> <small style="font-size:0.75rem;font-weight:normal">تومان</small></div></a></div><div class="card"><a href="?action=finances" style="color:inherit;text-decoration:none"><strong>مطالبات معوق فاکتورها</strong><div class="num" style="font-size:1.15rem;margin-top:6px;color:var(--danger)"><?=Helpers::faDigits(formatToman($finStats['unpaid']))?> <small style="font-size:0.75rem;font-weight:normal">تومان</small></div></a></div><div class="card"><a href="?action=finances" style="color:inherit;text-decoration:none"><strong>اقساط سررسید شده</strong><div class="num" style="margin-top:6px;color:var(--danger)"><?=Helpers::faDigits((string)$finStats['milestones_due'])?></div></a></div><?php endif;?></div><div class="card dashboard-followups-card" id="dashboard-followups" style="margin-top:22px"><div class="section-head" style="margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px"><div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap"><h2 style="margin:0;font-size:1.2rem"><?=e($followupSectionTitle)?></h2><span class="badge badge-warning" style="font-size:0.82rem;font-weight:700"><?=Helpers::faDigits((string)count($userFollowups))?> پیگیری باز</span></div><div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap"><?php if($isPrivilegedUser):?><label style="display:inline-flex;align-items:center;gap:6px;margin:0;font-size:0.86rem;color:var(--muted)">نمایش پیگیری‌های:<select class="dashboard-followup-user-select" style="padding:4px 10px;font-size:0.86rem;width:auto;margin:0"><option value="<?=(int)$_SESSION['user_id']?>"<?=$selectedFollowupUser===(int)$_SESSION['user_id']?' selected':''?>>پیگیری‌های من (<?=e($_SESSION['user_name'])?>)</option><option value="all"<?=$selectedFollowupUser===0?' selected':''?>>همه کاربران (کل سامانه)</option><?php foreach($activeUsers as $au): if((int)$au['id']===(int)$_SESSION['user_id']) continue;?><option value="<?=$au['id']?>"<?=$selectedFollowupUser===(int)$au['id']?' selected':''?>><?=e($au['name'])?></option><?php endforeach;?></select></label><?php endif;?><?php if(canAction('followups')):?><a class="btn btn-secondary" style="font-size:0.84rem;padding:6px 12px" href="?action=followups">صفحه پیگیری‌ها</a><?php endif;?></div></div><?php if(empty($userFollowups)):?><div style="text-align:center;padding:26px 16px;color:var(--muted);background:rgba(128,128,128,0.05);border-radius:12px;border:1px dashed var(--border)"><div style="font-size:1.05rem;font-weight:600;color:var(--primary);margin-bottom:6px">✓ در حال حاضر هیچ پیگیری باز و اقدام‌نشده‌ای برای نمایش وجود ندارد.</div><p style="margin:0;font-size:0.86rem">برای ثبت پیگیری جدید برای هر مشتری می‌توانید از صفحه پیگیری‌ها یا پرونده مشتری اقدام کنید.</p></div><?php else:?><div class="table-wrap no-table-search"><table class="dashboard-table" data-no-search="1" style="font-size:0.9rem"><thead><tr><th style="width:210px">مشتری و اطلاعات تماس</th><th style="width:160px">خدمت مرتبط</th><th>نتیجه پیگیری</th><th style="width:140px">موعد پیگیری</th><?php if($selectedFollowupUser===0):?><th style="width:120px">مسئول</th><?php endif;?><th style="width:80px">عملیات</th></tr></thead><tbody><?php $todayDate=date('Y-m-d'); $ufIdx=0; foreach($userFollowups as $uf): $rClass=($ufIdx%2===0)?'row-white':'row-striped'; $ufIdx++; $isOverdue=(!empty($uf['next_followup_date']) && $uf['next_followup_date']<$todayDate); if($isOverdue){$rClass.=' followup-overdue';} $custLink='<a class="customer-table-link" style="font-weight:700" href="?action=customer_detail&amp;id='.(int)$uf['customer_id'].'">'.e($uf['display_name']).'</a>'; if(!empty($uf['contact_name'])||!empty($uf['contact_mobile'])){$custLink.='<div style="font-size:0.8rem;color:var(--muted);margin-top:3px">'.e($uf['contact_name']?:''); if(!empty($uf['contact_mobile'])){$custLink.=' <span dir="ltr" style="font-weight:600">'.Helpers::faDigits((string)$uf['contact_mobile']).'</span>';} $custLink.='</div>';} $dateBadge='<span class="muted" style="font-size:0.82rem">بدون تاریخ</span>'; if(!empty($uf['next_followup_date'])){$jalaliDate=Helpers::faDigits(Helpers::gregorianToJalali($uf['next_followup_date'])); if($uf['next_followup_date']<$todayDate){$dateBadge='<span class="badge badge-danger" style="font-weight:700;font-size:0.8rem" title="موعد پیگیری گذشته است">⚠️ عقب‌افتاده: '.$jalaliDate.'</span>';} elseif($uf['next_followup_date']===$todayDate){$dateBadge='<span class="badge badge-warning" style="background:#fef3c7;color:#92400e;font-weight:700;font-size:0.8rem" title="امروز باید پیگیری شود">⚡ امروز: '.$jalaliDate.'</span>';} else {$dateBadge='<span class="badge badge-success" style="font-size:0.8rem">موعد: '.$jalaliDate.'</span>';}} $hasText=!empty($uf['text']); $fupDetailId='dash-fup-'.(int)$uf['id']; ?><tr class="expandable-row <?=$rClass?>" data-expand-target="#<?=$fupDetailId?>" title="برای مشاهده متن توضیحات پیگیری کلیک کنید"><td><?=$custLink?></td><td><?=e($uf['service_title']?:'—')?></td><td><span class="badge" style="font-size:0.78rem;font-weight:600"><?=e($uf['result_type'])?></span><?php if($hasText):?> <span style="font-size:0.75rem;color:var(--primary);margin-right:5px;font-weight:600">▾ متن</span><?php endif;?></td><td><?=$dateBadge?></td><?php if($selectedFollowupUser===0):?><td><span class="badge" style="background:var(--border);color:var(--text);font-size:0.8rem"><?=e($uf['assigned_name']?:'بدون مسئول')?></span></td><?php endif;?><td><details class="action-dropdown"><summary class="btn-action-trigger" title="عملیات"><span>عملیات</span><span class="action-arrow">▾</span></summary><div class="action-dropdown-menu"><?php if(canAction('followup_done')):?><form method="post" action="?action=followup_done" class="action-menu-form" onsubmit="return confirm('این پیگیری به عنوان «انجام‌شده» ثبت شود؟')"><input type="hidden" name="_csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=(int)$uf['id']?>"><input type="hidden" name="from_dashboard" value="1"><button class="action-menu-item item-done" type="submit"><span class="action-icon">✓</span><span class="action-label">انجام شد</span></button></form><?php endif;?><?php if(canAction('followup_edit')):?><a class="action-menu-item item-edit" href="?action=followup_edit&amp;id=<?=(int)$uf['id']?>&amp;from_dashboard=1"><span class="action-icon">✏</span><span class="action-label">ویرایش</span></a><?php endif;?></div></details></td></tr><tr id="<?=$fupDetailId?>" class="row-expanded-details" hidden><td colspan="<?=$selectedFollowupUser===0?'6':'5'?>"><div class="expanded-detail-box"><strong>توضیحات و متن پیگیری:</strong><div style="margin-top:6px;background:var(--surface);padding:10px 14px;border:1px solid var(--border);border-radius:8px;line-height:1.8"><?=$hasText?nl2br(e($uf['text'])):'<span class="muted">بدون متن توضیحات</span>'?></div></div></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></div><div class="card dashboard-remaining-card"><h2>مانده تا پایان اشتراک‌ها</h2><div class="table-wrap"><table class="dashboard-table"><thead><tr><th>مشتری</th><th>خدمت</th><th>پایان</th><th>مانده</th></tr></thead><tbody><?php $idx=0; foreach($remaining as $r):if(stripos((string)$r['category'],'اشتراک')===false)continue; $rClass=($idx%2===0)?'row-white':'row-striped'; $idx++;?><tr class="<?=$rClass?>"><td><a class="customer-table-link" href="?action=customer_detail&amp;id=<?=(int)$r['customer_id']?>"><?=e($r['display_name'])?></a></td><td><?=e($r['title'])?></td><td><?=e($r['end_date'])?></td><td><?=((int)$r['days_left']<0)?'منقضی شده':(((int)$r['days_left']==0)?'امروز پایان اعتبار':e((string)$r['days_left']).' روز')?></td></tr><?php endforeach?></tbody></table></div></div><div class="card dashboard-remaining-card"><h2>مانده تا پایان تبلیغات</h2><div class="table-wrap"><table class="dashboard-table"><thead><tr><th>مشتری</th><th>خدمت</th><th>پایان</th><th>مانده</th></tr></thead><tbody><?php $idx=0; foreach($remaining as $r):if(stripos((string)$r['category'],'تبلیغ')===false)continue; $rClass=($idx%2===0)?'row-white':'row-striped'; $idx++;?><tr class="<?=$rClass?>"><td><a class="customer-table-link" href="?action=customer_detail&amp;id=<?=(int)$r['customer_id']?>"><?=e($r['display_name'])?></a></td><td><?=e($r['title'])?></td><td><?=e($r['end_date'])?></td><td><?=((int)$r['days_left']<0)?'منقضی شده':(((int)$r['days_left']==0)?'امروز پایان اعتبار':e((string)$r['days_left']).' روز')?></td></tr><?php endforeach?></tbody></table></div></div><div class="card dashboard-remaining-card"><h2>مانده تا پایان خدمات</h2><div class="table-wrap"><table class="dashboard-table"><thead><tr><th>مشتری</th><th>نوع خدمت</th><th>دسته</th><th>تاریخ پایان</th><th>مانده</th></tr></thead><tbody><?php $idx=0; foreach($remaining as $r): $rClass=($idx%2===0)?'row-white':'row-striped'; $idx++;?><tr class="<?=$rClass?>"><td><a class="customer-table-link" href="?action=customer_detail&amp;id=<?=(int)$r['customer_id']?>"><?=e($r['display_name'])?></a></td><td><?=e($r['title'])?></td><td><?=e($r['category'])?></td><td><?=e($r['end_date'])?></td><td><?=((int)$r['days_left']<0)?'منقضی شده':(((int)$r['days_left']==0)?'امروز پایان اعتبار':e((string)$r['days_left']).' روز')?></td></tr><?php endforeach?></tbody></table></div></div></main></body></html>
