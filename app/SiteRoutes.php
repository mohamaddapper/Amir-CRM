<?php
declare(strict_types=1);

use App\Support\Helpers;

$pdo->exec("CREATE TABLE IF NOT EXISTS `sites` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `owner_name` VARCHAR(190) NOT NULL,
    `expiry_date` DATE NOT NULL,
    `mobile` VARCHAR(30) NOT NULL,
    `service_kind` ENUM('domain','host','ssl') NOT NULL,
    `service_detail` VARCHAR(255) NOT NULL,
    `description` TEXT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

function siteKindLabel(string $kind): string {
    return match ($kind) {
        'domain' => 'دامنه',
        'host' => 'هاست',
        'ssl' => 'SSL',
        default => $kind,
    };
}

$iconEdit = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>';
$iconTrash = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';

$siteFormJs = '<script>(function(){
    var form = document.currentScript.closest("form");
    if (!form) return;
    var kindSelect = form.querySelector("[name=service_kind]");
    var detailWrap = form.querySelector(".site-detail-wrap");
    var detailLabel = form.querySelector(".site-detail-label");
    var detailInput = form.querySelector("[name=service_detail]");
    var labels = {domain: "دامنه", host: "هاست", ssl: "SSL"};
    function sync() {
        var val = kindSelect ? kindSelect.value : "";
        if (val && labels[val]) {
            detailWrap.style.display = "";
            detailLabel.textContent = labels[val];
            detailInput.required = true;
        } else {
            detailWrap.style.display = "none";
            detailInput.required = false;
        }
    }
    if (kindSelect) {
        kindSelect.addEventListener("change", sync);
        sync();
    }
})();</script>';

if ($action === 'sites') {
    $rows = $pdo->query('SELECT * FROM sites ORDER BY expiry_date ASC, id DESC')->fetchAll();
    $canWrite = (($_SESSION['user_role'] ?? 'viewer') !== 'viewer');
    $html = '';
    if ($canWrite) {
        $html .= '<div class="card"><h1>ثبت اطلاعات سایت</h1>'
            . '<form method="post" action="?action=site_create">'
            . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
            . '<label>نوع سرویس <span class="required-mark">*</span>'
            . '<select name="service_kind" required>'
            . '<option value="">انتخاب کنید...</option>'
            . '<option value="domain">دامنه</option>'
            . '<option value="host">هاست</option>'
            . '<option value="ssl">SSL</option>'
            . '</select></label>'
            . '<label class="site-detail-wrap" style="display:none"><span class="site-detail-label">دامنه</span> <span class="required-mark">*</span><input name="service_detail" type="text"></label>'
            . '<label>مالک <span class="required-mark">*</span><input name="owner_name" required></label>'
            . '<label>تاریخ انقضا <span class="required-mark">*</span><input name="expiry_date" type="text" data-jalali-calendar placeholder="۱۴۰۵/۰۱/۰۱" required></label>'
            . '<label>شماره موبایل <span class="required-mark">*</span><input name="mobile" type="text" inputmode="tel" placeholder="۰۹xxxxxxxxx" required></label>'
            . '<label>توضیحات<textarea name="description"></textarea></label>'
            . '<div class="form-actions"><button class="btn" type="submit">ثبت اطلاعات</button></div>'
            . $siteFormJs
            . '</form></div>';
    }

    $html .= '<style>
        tr.site-row-expired, tr.site-row-expired td { background: rgba(239, 68, 68, 0.16) !important; }
        tr.site-row-near, tr.site-row-near td { background: rgba(245, 158, 11, 0.16) !important; }
    </style>';
    $html .= '<div class="card"><div class="section-head"><h1>لیست سایت‌ها</h1></div><div class="table-wrap"><table><thead><tr>'
        . '<th>مالک</th><th>نوع</th><th>جزئیات</th><th>تاریخ انقضا</th><th>مانده تا انقضا</th><th>شماره موبایل</th><th>توضیحات</th>';
    if ($canWrite) {
        $html .= '<th style="width:90px">عملیات</th>';
    }
    $html .= '</tr></thead><tbody>';

    if (empty($rows)) {
        $html .= '<tr><td colspan="' . ($canWrite ? 8 : 7) . '" style="text-align:center;color:var(--muted)">هنوز موردی ثبت نشده است.</td></tr>';
    } else {
        $today = new DateTimeImmutable('today');
        $idx = 0;
        foreach ($rows as $r) {
            $rClass = ($idx % 2 === 0) ? 'row-white' : 'row-striped';
            $idx++;
            $jalaliExpiry = Helpers::faDigits(Helpers::gregorianToJalali((string)$r['expiry_date']));
            $daysLeft = (int)$today->diff(new DateTimeImmutable((string)$r['expiry_date']))->format('%r%a');
            if ($daysLeft < 0) {
                $rClass = 'site-row-expired';
                $daysBadge = '<span class="badge badge-danger">' . e(Helpers::faDigits((string)abs($daysLeft))) . ' روز گذشته</span>';
            } elseif ($daysLeft === 0) {
                $rClass = 'site-row-near';
                $daysBadge = '<span class="badge badge-warning">امروز انقضا</span>';
            } elseif ($daysLeft <= 15) {
                $rClass = 'site-row-near';
                $daysBadge = '<span class="badge badge-warning">' . e(Helpers::faDigits((string)$daysLeft)) . ' روز</span>';
            } else {
                $daysBadge = e(Helpers::faDigits((string)$daysLeft)) . ' روز';
            }
            $html .= '<tr class="' . $rClass . '">'
                . '<td style="font-weight:700">' . e((string)$r['owner_name']) . '</td>'
                . '<td><span class="badge">' . e(siteKindLabel((string)$r['service_kind'])) . '</span></td>'
                . '<td>' . e((string)$r['service_detail']) . '</td>'
                . '<td>' . e($jalaliExpiry) . '</td>'
                . '<td>' . $daysBadge . '</td>'
                . '<td>' . e(Helpers::faDigits((string)$r['mobile'])) . '</td>'
                . '<td>' . e((string)($r['description'] ?? '—')) . '</td>';
            if ($canWrite) {
                $html .= '<td><div style="display:flex;gap:6px;align-items:center">'
                    . '<a class="btn btn-secondary icon-only" href="?action=site_edit&amp;id=' . (int)$r['id'] . '" title="ویرایش" aria-label="ویرایش">' . $iconEdit . '</a>'
                    . '<form method="post" action="?action=site_delete" style="margin:0" onsubmit="return confirm(\'آیا از حذف این مورد مطمئن هستید؟\')">'
                    . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
                    . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
                    . '<button class="btn btn-danger icon-only" type="submit" title="حذف" aria-label="حذف">' . $iconTrash . '</button>'
                    . '</form></div></td>';
            }
            $html .= '</tr>';
        }
    }
    $html .= '</tbody></table></div></div>';
    page('سایت', $html);
}

if ($action === 'site_create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_SESSION['user_role'] ?? 'viewer') === 'viewer') {
        showErrorPage('دسترسی محدود', 'نقش مشاهده‌گر اجازهٔ تغییر اطلاعات ندارد.', '?action=sites', 403);
    }
    check_csrf();
    $owner = trim((string)($_POST['owner_name'] ?? ''));
    $expiryInput = trim((string)($_POST['expiry_date'] ?? ''));
    $mobile = trim((string)($_POST['mobile'] ?? ''));
    $kind = trim((string)($_POST['service_kind'] ?? ''));
    $detail = trim((string)($_POST['service_detail'] ?? ''));
    $desc = trim((string)($_POST['description'] ?? ''));
    if ($owner === '' || $expiryInput === '' || $mobile === '' || !in_array($kind, ['domain', 'host', 'ssl'], true) || $detail === '') {
        showErrorPage('خطای اعتبارسنجی', 'لطفاً تمام فیلدهای الزامی را تکمیل کنید.', '?action=sites', 422);
    }
    $expiryDate = Helpers::jalaliToGregorian($expiryInput);
    if (!$expiryDate) {
        showErrorPage('تاریخ نامعتبر', 'فرمت تاریخ انقضا معتبر نیست.', '?action=sites', 422);
    }
    $st = $pdo->prepare('INSERT INTO sites (owner_name, expiry_date, mobile, service_kind, service_detail, description, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
    $st->execute([$owner, $expiryDate, $mobile, $kind, $detail, $desc !== '' ? $desc : null]);
    header('Location: ?action=sites');
    exit;
}

if ($action === 'site_edit') {
    if (($_SESSION['user_role'] ?? 'viewer') === 'viewer') {
        showErrorPage('دسترسی محدود', 'نقش مشاهده‌گر اجازهٔ تغییر اطلاعات ندارد.', '?action=sites', 403);
    }
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM sites WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) {
        showErrorPage('یافت نشد', 'رکورد مورد نظر یافت نشد.', '?action=sites', 404);
    }
    $jalaliExpiry = Helpers::faDigits(Helpers::gregorianToJalali((string)$r['expiry_date']));
    $kind = (string)$r['service_kind'];
    $html = '<div class="card"><h1>ویرایش اطلاعات سایت</h1>'
        . '<form method="post" action="?action=site_update">'
        . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<label>نوع سرویس <span class="required-mark">*</span>'
        . '<select name="service_kind" required>'
        . '<option value="domain"' . ($kind === 'domain' ? ' selected' : '') . '>دامنه</option>'
        . '<option value="host"' . ($kind === 'host' ? ' selected' : '') . '>هاست</option>'
        . '<option value="ssl"' . ($kind === 'ssl' ? ' selected' : '') . '>SSL</option>'
        . '</select></label>'
        . '<label class="site-detail-wrap"><span class="site-detail-label">' . e(siteKindLabel($kind)) . '</span> <span class="required-mark">*</span><input name="service_detail" type="text" value="' . e((string)$r['service_detail']) . '" required></label>'
        . '<label>مالک <span class="required-mark">*</span><input name="owner_name" value="' . e((string)$r['owner_name']) . '" required></label>'
        . '<label>تاریخ انقضا <span class="required-mark">*</span><input name="expiry_date" type="text" data-jalali-calendar value="' . e($jalaliExpiry) . '" required></label>'
        . '<label>شماره موبایل <span class="required-mark">*</span><input name="mobile" type="text" inputmode="tel" value="' . e((string)$r['mobile']) . '" required></label>'
        . '<label>توضیحات<textarea name="description">' . e((string)($r['description'] ?? '')) . '</textarea></label>'
        . '<div class="form-actions"><button class="btn" type="submit">ذخیره تغییرات</button><a class="btn btn-secondary" href="?action=sites">انصراف</a></div>'
        . $siteFormJs
        . '</form></div>';
    page('ویرایش سایت', $html);
}

if ($action === 'site_update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_SESSION['user_role'] ?? 'viewer') === 'viewer') {
        showErrorPage('دسترسی محدود', 'نقش مشاهده‌گر اجازهٔ تغییر اطلاعات ندارد.', '?action=sites', 403);
    }
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $owner = trim((string)($_POST['owner_name'] ?? ''));
    $expiryInput = trim((string)($_POST['expiry_date'] ?? ''));
    $mobile = trim((string)($_POST['mobile'] ?? ''));
    $kind = trim((string)($_POST['service_kind'] ?? ''));
    $detail = trim((string)($_POST['service_detail'] ?? ''));
    $desc = trim((string)($_POST['description'] ?? ''));
    if ($owner === '' || $expiryInput === '' || $mobile === '' || !in_array($kind, ['domain', 'host', 'ssl'], true) || $detail === '') {
        showErrorPage('خطای اعتبارسنجی', 'لطفاً تمام فیلدهای الزامی را تکمیل کنید.', '?action=site_edit&id=' . $id, 422);
    }
    $expiryDate = Helpers::jalaliToGregorian($expiryInput);
    if (!$expiryDate) {
        showErrorPage('تاریخ نامعتبر', 'فرمت تاریخ انقضا معتبر نیست.', '?action=site_edit&id=' . $id, 422);
    }
    $st = $pdo->prepare('UPDATE sites SET owner_name = ?, expiry_date = ?, mobile = ?, service_kind = ?, service_detail = ?, description = ?, updated_at = NOW() WHERE id = ?');
    $st->execute([$owner, $expiryDate, $mobile, $kind, $detail, $desc !== '' ? $desc : null, $id]);
    header('Location: ?action=sites');
    exit;
}

if ($action === 'site_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_SESSION['user_role'] ?? 'viewer') === 'viewer') {
        showErrorPage('دسترسی محدود', 'نقش مشاهده‌گر اجازهٔ تغییر اطلاعات ندارد.', '?action=sites', 403);
    }
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare('DELETE FROM sites WHERE id = ?');
    $st->execute([$id]);
    header('Location: ?action=sites');
    exit;
}
