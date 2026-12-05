<?php
declare(strict_types=1);

if (in_array($action, ['contact_edit','contact_update','contact_delete_confirm','contact_delete'], true)) {
    $isPost = in_array($action, ['contact_update','contact_delete'], true);
    if ($isPost && $_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('روش درخواست معتبر نیست.'); }
    if ($isPost) check_csrf();
    $id = (int)App\Support\Helpers::cleanInt((string)($isPost ? ($_POST['id'] ?? 0) : ($_GET['id'] ?? 0)));
    $statement = $pdo->prepare('SELECT c.*,u.display_name AS customer_name FROM contacts c JOIN customers u ON u.id=c.customer_id WHERE c.id=?');
    $statement->execute([$id]);
    $contact = $statement->fetch();
    if (!$contact) { showErrorPage('مخاطب پیدا نشد', 'مخاطب مورد نظر یافت نشد.', '?action=customers', 404); }
    $back = '?action=customer_detail&id='.(int)$contact['customer_id'];

    if ($action === 'contact_update') {
        $name = trim((string)($_POST['name'] ?? ''));
        $title = trim((string)($_POST['title'] ?? ''));
        $rawMobile = trim((string)($_POST['mobile'] ?? ''));
        $mobile = App\Support\Helpers::normalizeMobile($rawMobile);
        if ($name === '' || ($rawMobile !== '' && $mobile === null)) { showErrorPage('اطلاعات نامعتبر', 'نام و شماره موبایل ۱۱ رقمی معتبر وارد کنید.', null, 422); }
        $statement = $pdo->prepare('UPDATE contacts SET name=?,title=?,mobile=?,is_primary=?,sms_allowed=? WHERE id=?');
        $statement->execute([$name,$title !== '' ? $title : null,$mobile,!empty($_POST['is_primary'])?1:0,!empty($_POST['sms_allowed'])?1:0,$id]);
        header('Location: '.$back); exit;
    }
    if ($action === 'contact_delete') {
        $pdo->prepare('DELETE FROM contacts WHERE id=?')->execute([$id]);
        header('Location: '.$back); exit;
    }
    if ($action === 'contact_delete_confirm') {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM customer_services WHERE contact_id=?');
        $statement->execute([$id]);
        $linked = (int)$statement->fetchColumn();
        $warning = $linked ? '<p>این مخاطب به '.e(App\Support\Helpers::faDigits((string)$linked)).' خدمت مرتبط است. با حذف مخاطب، ارتباط او با این خدمات حذف می‌شود.</p>' : '';
        page('حذف مخاطب','<div class="card"><h1>حذف مخاطب</h1><p>آیا از حذف «'.e($contact['name']).'» از پرونده «'.e($contact['customer_name']).'» مطمئن هستید؟</p>'.$warning.'<form method="post" action="?action=contact_delete"><input type="hidden" name="_csrf" value="'.e(csrf()).'"><input type="hidden" name="id" value="'.$id.'"><div class="form-actions"><button class="btn btn-danger" type="submit">حذف مخاطب</button><a class="btn btn-secondary" href="'.e($back).'">انصراف</a></div></form></div>');
    }
    $html = '<div class="card"><h1>ویرایش مخاطب</h1><p>مشتری: '.e($contact['customer_name']).'</p><form method="post" action="?action=contact_update"><input type="hidden" name="_csrf" value="'.e(csrf()).'"><input type="hidden" name="id" value="'.$id.'"><label>نام<input name="name" required value="'.e($contact['name']).'"></label><label>سمت/توضیح<input name="title" value="'.e((string)$contact['title']).'"></label><label>موبایل<input name="mobile" inputmode="tel" placeholder="۰۹xxxxxxxxx" value="'.e((string)$contact['mobile']).'"></label><label><input type="checkbox" name="is_primary" value="1"'.((int)$contact['is_primary']?' checked':'').'> مخاطب اصلی</label><label><input type="checkbox" name="sms_allowed" value="1"'.((int)$contact['sms_allowed']?' checked':'').'> دریافت پیامک</label><div class="form-actions"><button class="btn" type="submit">ذخیره تغییرات</button><a class="btn btn-secondary" href="'.e($back).'">انصراف</a></div></form></div>';
    page('ویرایش مخاطب',$html);
}
