<?php
declare(strict_types=1);

if ($action === 'service_edit' || ($action === 'service_update' && $_SERVER['REQUEST_METHOD'] === 'POST')) {
    if ($action === 'service_update') check_csrf();
    $id = (int)App\Support\Helpers::cleanInt((string)($action === 'service_edit' ? ($_GET['id'] ?? 0) : ($_POST['id'] ?? 0)));
    $statement = $pdo->prepare('SELECT s.*,c.display_name FROM customer_services s JOIN customers c ON c.id=s.customer_id WHERE s.id=?');
    $statement->execute([$id]);
    $service = $statement->fetch();
    if (!$service) { showErrorPage('خدمت پیدا نشد', 'خدمت مورد نظر یافت نشد.', '?action=services', 404); }
    $fromCustomer = ($action === 'service_edit' ? ($_GET['from'] ?? '') : ($_POST['from'] ?? '')) === 'customer';
    $back = $fromCustomer ? '?action=customer_detail&id='.(int)$service['customer_id'] : '?action=services';

    if ($action === 'service_update') {
        $typeId = (int)App\Support\Helpers::cleanInt((string)($_POST['service_type_id'] ?? 0));
        $statement = $pdo->prepare('SELECT COUNT(*) FROM service_types WHERE id=?');
        $statement->execute([$typeId]);
        $date = trim((string)($_POST['start_date'] ?? ''));
        $normalDate = App\Support\Helpers::digits($date);
        $start = App\Support\Helpers::jalaliToGregorian($date);
        $daysText = App\Support\Helpers::cleanNumeric(trim((string)($_POST['duration_days'] ?? '')));
        if (!(int)$statement->fetchColumn() || !$start || App\Support\Helpers::gregorianToJalali($start) !== str_replace('-', '/', $normalDate) || !preg_match('/^[0-9]{1,5}$/D', $daysText) || (int)$daysText < 1) {
            showErrorPage('اطلاعات نامعتبر', 'نوع خدمت، تاریخ یا مدت واردشده معتبر نیست.', null, 422);
        }
        $days = (int)$daysText;
        $end = $start === $service['start_date'] && $days === (int)$service['duration_days'] ? $service['end_date'] : App\Support\Helpers::endDate($start, $days);
        $contactId = (int)App\Support\Helpers::cleanInt((string)($_POST['contact_id'] ?? 0));
        $enabled = !empty($_POST['reminder_enabled']);
        $adminEnabled = !empty($_POST['reminder_admin_enabled']);
        if ($contactId) {
            $check = $pdo->prepare('SELECT COUNT(*) FROM contacts WHERE id=? AND customer_id=? AND is_active=1 AND sms_allowed=1 AND mobile IS NOT NULL');
            $check->execute([$contactId, $service['customer_id']]);
            if (!(int)$check->fetchColumn()) { showErrorPage('مخاطب غیرمجاز', 'مخاطب انتخاب‌شده مجاز به دریافت پیامک نیست.', null, 422); }
        }
        if ($enabled && !$contactId) { showErrorPage('مخاطب انتخاب نشده', 'برای یادآوری پیامکی به مشتری، مخاطب مجاز را انتخاب کنید.', null, 422); }
        $statement = $pdo->prepare('UPDATE customer_services SET service_type_id=?,start_date=?,duration_days=?,end_date=?,agreed_price_toman=?,contact_id=?,reminder_enabled=?,reminder_admin_enabled=? WHERE id=?');
        $statement->execute([$typeId,$start,$days,$end,parseToman((string)($_POST['price'] ?? '')),$contactId ?: null,$enabled ? 1 : 0,$adminEnabled ? 1 : 0,$id]);
        header('Location: '.$back); exit;
    }

    $types = $pdo->query('SELECT id,title,category FROM service_types ORDER BY category,title')->fetchAll();
    $contactsQuery = $pdo->prepare('SELECT id,name,mobile FROM contacts WHERE customer_id=? AND is_active=1 AND sms_allowed=1 AND mobile IS NOT NULL ORDER BY is_primary DESC,id');
    $contactsQuery->execute([$service['customer_id']]);
    $contacts = $contactsQuery->fetchAll();
    $html = '<div class="card"><h1>ویرایش خدمت</h1><p>مشتری: '.e($service['display_name']).'</p><form method="post" action="?action=service_update"><input type="hidden" name="_csrf" value="'.e(csrf()).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="from" value="'.($fromCustomer?'customer':'services').'"><label>نوع خدمت<select name="service_type_id" required>';
    foreach ($types as $type) $html .= '<option value="'.(int)$type['id'].'"'.((int)$type['id']===(int)$service['service_type_id']?' selected':'').'>'.e($type['category'].' — '.$type['title']).'</option>';
    $html .= '</select></label><label>تاریخ شروع<input name="start_date" type="text" data-jalali-calendar required value="'.e(App\Support\Helpers::faDigits(App\Support\Helpers::gregorianToJalali($service['start_date']))).'"></label><label>مدت (روز)<input name="duration_days" type="text" inputmode="numeric" required value="'.e(App\Support\Helpers::faDigits((string)$service['duration_days'])).'"></label><label>مبلغ تومان<input name="price" type="text" inputmode="numeric" data-price-toman value="'.e(formatToman($service['agreed_price_toman'])).'"></label><label>مخاطب دریافت یادآوری<select name="contact_id"><option value="">انتخاب مخاطب</option>';
    foreach ($contacts as $contact) $html .= '<option value="'.(int)$contact['id'].'"'.((int)$service['contact_id']===(int)$contact['id']?' selected':'').'>'.e($contact['name'].' — '.$contact['mobile']).'</option>';
    $html .= '</select></label><p class="muted">فقط مخاطبان فعال و مجاز به دریافت پیامک نمایش داده می‌شوند؛ اجازه پیامک مشتری نیز باید در پرونده مشتری فعال باشد.</p><fieldset style="border:1px solid #ccd5e3;border-radius:10px;padding:12px;margin:14px 0"><legend style="padding:0 8px;font-weight:bold">تنظیمات یادآوری پیامکی انقضا</legend><label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;cursor:pointer"><input type="checkbox" name="reminder_enabled" value="1"'.((int)$service['reminder_enabled']?' checked':'').'> <span>ارسال پیامک یادآوری به مشتری (به مخاطب انتخاب‌شده)</span></label><label style="display:flex;align-items:center;gap:8px;cursor:pointer"><input type="checkbox" name="reminder_admin_enabled" value="1"'.((int)($service['reminder_admin_enabled']??0)?' checked':'').'> <span>ارسال پیامک یادآوری به کارشناس مسئول / مدیریت</span></label><p class="muted" style="margin-top:6px;font-size:0.85rem">اگر مناسب نیست به مشتری پیامکی برود و خودتان باید پیگیری کنید، فقط گزینه دوم را تیک بزنید.</p></fieldset><div class="form-actions"><button class="btn" type="submit">ذخیره تغییرات</button><a class="btn btn-secondary" href="'.e($back).'">انصراف</a></div></form></div>';
    page('ویرایش خدمت', $html);
}
