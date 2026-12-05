<?php
declare(strict_types=1);

use App\Sms\ReminderConfig;
use App\Support\Helpers;

if (in_array($action, ['sms_reminders', 'sms_reminders_save'], true)) {
    if (($_SESSION['user_role'] ?? '') !== 'owner') { http_response_code(403); exit('دسترسی غیرمجاز'); }
    if ($action === 'sms_reminders_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        try {
            $tplSubBefore = ReminderConfig::validateTemplate((string)($_POST['template_sub_before'] ?? ''));
            $tplSubAfter = ReminderConfig::validateTemplate((string)($_POST['template_sub_after'] ?? ''));
            $tplAdBefore = ReminderConfig::validateTemplate((string)($_POST['template_ad_before'] ?? ''));
            $tplAdAfter = ReminderConfig::validateTemplate((string)($_POST['template_ad_after'] ?? ''));
            $tplStaffBefore = ReminderConfig::validateTemplate((string)($_POST['template_staff_before'] ?? ''));
            $tplStaffAfter = ReminderConfig::validateTemplate((string)($_POST['template_staff_after'] ?? ''));

            $days = $_POST['days'] ?? [];
            $notifyCustomer = $_POST['notify_customer'] ?? [];
            $notifyStaff = $_POST['notify_staff'] ?? [];
            if (!is_array($days) || count($days) > 12) throw new InvalidArgumentException('حداکثر ۱۲ زمان یادآوری می‌توانید ثبت کنید.');
            $rules = [];
            foreach ($days as $i => $day) {
                $parsed = ReminderConfig::parseDays((string)$day);
                if (count($parsed) !== 1) throw new InvalidArgumentException('برای هر پیام فقط یک زمان وارد کنید.');
                $offset = $parsed[0];
                if (isset($rules[$offset])) throw new InvalidArgumentException('برای هر تعداد روز فقط یک قانون یادآوری ثبت کنید.');
                $cust = !empty($notifyCustomer[$i]) ? 1 : 0;
                $stf = !empty($notifyStaff[$i]) ? 1 : 0;
                if (!$cust && !$stf) throw new InvalidArgumentException('حداقل یکی از گزینه‌های ارسال به مشتری یا کارشناس باید برای هر زمان فعال باشد.');
                $rules[$offset] = [
                    'days' => $offset,
                    'notify_customer' => $cust,
                    'notify_staff' => $stf
                ];
            }
            $config = json_encode([
                'templates' => [
                    'sub_before' => $tplSubBefore,
                    'sub_after' => $tplSubAfter,
                    'ad_before' => $tplAdBefore,
                    'ad_after' => $tplAdAfter,
                    'staff_before' => $tplStaffBefore,
                    'staff_after' => $tplStaffAfter,
                    'sub' => $tplSubBefore,
                    'ad' => $tplAdBefore,
                    'staff' => $tplStaffBefore,
                ],
                'rules' => array_values($rules)
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            smsSave($pdo, 'sms_reminder_config', $config, false, $env);
            header('Location: ?action=sms_reminders&saved=1'); exit;
        } catch (InvalidArgumentException $error) {
            http_response_code(422);
            page('خطای تنظیمات یادآوری', '<div class="card"><p>'.e($error->getMessage()).'</p><a class="btn" href="?action=sms_reminders">بازگشت</a></div>');
        }
    }

    $rawConfig = smsSetting($pdo, 'sms_reminder_config', '');
    $config = json_decode((string)$rawConfig, true);
    if (!is_array($config)) $config = [];
    $tpls = $config['templates'] ?? [];

    $tplSubBefore = $tpls['sub_before'] ?? $tpls['sub'] ?? 'مشتری عزیز، {روز_مانده} روز تا پایان اشتراک شما در ۲ کیلو کاغذ باقی مانده است. برای حفظ امکانات صفحه شرکتتان، اشتراکتان را تمدید کنید.';
    $tplSubAfter = $tpls['sub_after'] ?? 'مشتری عزیز، اشتراک شما در ۲ کیلو کاغذ به پایان رسید و صفحه شرکتتان به حالت پایه برگشت. برای فعالسازی دوباره امکانات، اشتراکتان را تمدید کنید.';
    $tplAdBefore = $tpls['ad_before'] ?? $tpls['ad'] ?? 'مشتری عزیز، {روز_مانده} روز تا پایان نمایش تبلیغ شما در ۲ کیلو کاغذ باقی مانده است. برای ادامه نمایش بدون وقفه، تبلیغتان را تمدید کنید.';
    $tplAdAfter = $tpls['ad_after'] ?? 'مشتری عزیز، دوره نمایش تبلیغ شما در ۲ کیلو کاغذ به پایان رسید. برای نمایش دوباره، تبلیغتان را تمدید کنید.';
    $tplStaffBefore = $tpls['staff_before'] ?? $tpls['staff'] ?? 'همکار گرامی، {روز_مانده} روز دیگر خدمت {خدمت} مربوط به مشتری «{مشتری}» منقضی می‌شود. لطفاً جهت پیگیری تمدید اقدام فرمایید.';
    $tplStaffAfter = $tpls['staff_after'] ?? 'همکار گرامی، خدمت {خدمت} مربوط به مشتری «{مشتری}» به پایان رسید و منقضی شد. لطفاً وضعیت تمدید را پیگیری نمایید.';

    $rules = $config['rules'] ?? [
        ['days'=>5, 'notify_customer'=>1, 'notify_staff'=>1],
        ['days'=>0, 'notify_customer'=>1, 'notify_staff'=>1]
    ];

    $row = static function (string $days, bool $cust, bool $stf): string {
        return '<fieldset class="reminder-rule" style="border:1px solid #ccd5e3;border-radius:10px;padding:14px;margin-bottom:14px;background:#fff"><legend style="padding:0 8px;font-weight:bold;color:#334155">زمان‌بندی یادآوری</legend><label style="margin-top:0">چند روز مانده به پایان؟<input name="days[]" type="text" inputmode="numeric" value="'.e($days).'" required style="max-width:180px;margin-top:4px"><small style="display:block;color:#64748b;margin-top:4px">عدد ۰ به معنی روز انقضای خدمت (پس از پایان) است. عددهای مثبت (مثلاً ۵) یعنی چند روز قبل از پایان.</small></label><div style="display:flex;gap:20px;margin:12px 0 6px;flex-wrap:wrap"><label style="display:flex;align-items:center;gap:6px;cursor:pointer"><input type="checkbox" name="notify_customer[]" value="1"'.($cust ? ' checked' : '').'> <span>ارسال پیامک به مخاطب مشتری</span></label><label style="display:flex;align-items:center;gap:6px;cursor:pointer"><input type="checkbox" name="notify_staff[]" value="1"'.($stf ? ' checked' : '').'> <span>ارسال پیامک به کارشناس مسئول / مدیریت</span></label></div><button type="button" class="btn btn-danger reminder-remove" style="font-size:0.82rem;padding:4px 10px;margin-top:6px">حذف این زمان</button></fieldset>';
    };

    $html = '<div class="card"><div class="section-head" style="margin-bottom:20px;padding-bottom:14px;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px"><h1 style="margin:0">متن و زمان‌بندی یادآوری‌های پیامکی</h1><a class="btn btn-secondary" href="?action=sms_log">مشاهده گزارش پیامک‌ها</a></div>'.(isset($_GET['saved']) ? '<div style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;border-radius:8px;padding:10px 16px;margin-bottom:18px;font-weight:600">✓ تنظیمات متن و زمان‌بندی با موفقیت ذخیره شد.</div>' : '').'<p class="muted" style="line-height:1.9">در این بخش متن پیامک‌های ارسالی را بر اساس <strong>نوع خدمت (اشتراک یا تبلیغ)</strong> و <strong>مرحله زمانی (قبل از پایان یا پس از پایان)</strong> تعیین کنید. سیستم به صورت خودکار در روزهای قبل از انقضا قالب «قبل از پایان» و در روز پایان (۰ روز مانده) قالب «پس از پایان» را ارسال می‌کند.</p><div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:12px 16px;margin-bottom:22px;font-size:0.88rem;color:#1e40af;line-height:1.8"><strong>نکته مهم مخابراتی:</strong> عبارت <code>لغو۱۱</code> (یا عبارتی که در تنظیمات ملی‌پیامک وارد کرده‌اید) به صورت خودکار و الزامی به انتهای کلیه پیامک‌های مشتریان اضافه می‌شود. در صورتی که در انتهای متن خودتان هم <code>لغو۱۱</code> را تایپ کنید، سیستم از تکرار آن جلوگیری می‌کند.<br>متغیرهای مجاز پویا: <code>{مشتری}</code>، <code>{مخاطب}</code>، <code>{خدمت}</code>، <code>{دسته}</code>، <code>{مسئول}</code>، <code>{تاریخ_پایان}</code>، <code>{روز_مانده}</code></div><form method="post" action="?action=sms_reminders_save" id="reminder-form"><input type="hidden" name="_csrf" value="'.e(csrf()).'"><div class="card" style="background:#f8fafc;border:1px solid #cbd5e1;margin-bottom:22px"><h2 style="margin-top:0;color:#1e293b;font-size:1.15rem;border-bottom:1px solid #e2e8f0;padding-bottom:8px">۱. پیامک‌های خدمات اشتراک (سایت و پیامک)</h2><div style="margin-bottom:16px"><label style="color:#0f172a;font-weight:bold">اشتراک | قبل از پایان (مثلاً ۵ روز مانده به پایان):</label><small class="muted" style="display:block;margin-bottom:6px">متغیر <code>{روز_مانده}</code> به صورت خودکار با تعداد روز مانده جایگزین می‌شود.</small><textarea name="template_sub_before" maxlength="500" rows="3" required style="line-height:1.6">'.e($tplSubBefore).'</textarea></div><div><label style="color:#0f172a;font-weight:bold">اشتراک | پس از پایان (روز انقضا / ۰ روز مانده):</label><small class="muted" style="display:block;margin-bottom:6px">این پیام دقیقاً در تاریخ انقضای اشتراک ارسال می‌شود.</small><textarea name="template_sub_after" maxlength="500" rows="3" required style="line-height:1.6">'.e($tplSubAfter).'</textarea></div></div><div class="card" style="background:#f8fafc;border:1px solid #cbd5e1;margin-bottom:22px"><h2 style="margin-top:0;color:#1e293b;font-size:1.15rem;border-bottom:1px solid #e2e8f0;padding-bottom:8px">۲. پیامک‌های خدمات تبلیغات</h2><div style="margin-bottom:16px"><label style="color:#0f172a;font-weight:bold">تبلیغ | قبل از پایان (مثلاً ۵ روز مانده به پایان):</label><small class="muted" style="display:block;margin-bottom:6px">متغیر <code>{روز_مانده}</code> با تعداد روز جایگزین می‌شود.</small><textarea name="template_ad_before" maxlength="500" rows="3" required style="line-height:1.6">'.e($tplAdBefore).'</textarea></div><div><label style="color:#0f172a;font-weight:bold">تبلیغ | پس از پایان (روز انقضا / ۰ روز مانده):</label><small class="muted" style="display:block;margin-bottom:6px">این پیام دقیقاً در تاریخ پایان نمایش تبلیغ ارسال می‌شود.</small><textarea name="template_ad_after" maxlength="500" rows="3" required style="line-height:1.6">'.e($tplAdAfter).'</textarea></div></div><div class="card" style="background:#f8fafc;border:1px solid #cbd5e1;margin-bottom:22px"><h2 style="margin-top:0;color:#1e293b;font-size:1.15rem;border-bottom:1px solid #e2e8f0;padding-bottom:8px">۳. پیامک هشدار به کارشناس مسئول یا مدیریت (پیگیری داخلی)</h2><p class="muted" style="margin-top:0;font-size:0.86rem">برای مواردی که مناسب نیست به مشتری پیامک برود و همکاران باید شخصاً تلفنی یا حضوری پیگیری کنند.</p><div style="margin-bottom:16px"><label style="color:#0f172a;font-weight:bold">کارشناس/مدیر | قبل از پایان خدمت:</label><textarea name="template_staff_before" maxlength="500" rows="2" required style="line-height:1.6">'.e($tplStaffBefore).'</textarea></div><div><label style="color:#0f172a;font-weight:bold">کارشناس/مدیر | پس از پایان خدمت (منقضی‌شده):</label><textarea name="template_staff_after" maxlength="500" rows="2" required style="line-height:1.6">'.e($tplStaffAfter).'</textarea></div></div><div class="card" style="border:1px solid #e2e8f0;margin-bottom:22px"><h2 style="margin-top:0;font-size:1.15rem">۴. زمان‌های ارسال یادآوری و گیرندگان</h2><p class="muted" style="font-size:0.86rem">تعیین کنید یادآوری‌ها در چه روزهایی و به چه کسانی ارسال شوند:</p><div id="reminder-rules">';

    foreach ($rules as $rule) {
        $c = !isset($rule['notify_customer']) || !empty($rule['notify_customer']);
        $s = !empty($rule['notify_staff']);
        $html .= $row(Helpers::faDigits((string)($rule['days'] ?? '')), $c, $s);
    }

    $html .= '</div><template id="reminder-rule-template">'.$row('', true, true).'</template><button type="button" class="btn btn-secondary" id="reminder-add" style="margin-top:4px">افزودن زمان یادآوری</button></div><div class="form-actions"><button class="btn" type="submit">ذخیره تنظیمات یادآوری</button><a class="btn btn-secondary" href="?action=sms_settings">بازگشت به تنظیمات پیامک</a></div></form></div><script>(function(){var list=document.getElementById("reminder-rules"),add=document.getElementById("reminder-add"),tpl=document.getElementById("reminder-rule-template");add.addEventListener("click",function(){if(list.children.length<12)list.appendChild(tpl.content.cloneNode(true))});list.addEventListener("click",function(e){if(e.target.classList.contains("reminder-remove")){var items=list.querySelectorAll(".reminder-rule");if(items.length>1){e.target.closest("fieldset").remove()}else{alert("حداقل یک زمان یادآوری باید ثبت باشد.")}}})})()</script>';

    page('تنظیمات یادآوری پیامکی', $html);
}
