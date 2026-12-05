<?php
declare(strict_types=1);

use App\Support\Helpers;

$pdo->exec("CREATE TABLE IF NOT EXISTS `birthdays` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(190) NOT NULL,
    `unit_name` VARCHAR(190) NOT NULL,
    `birth_date` DATE NOT NULL,
    `mobile` VARCHAR(30) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

function calcDaysUntilBirthday(string $birthDate): int {
    $today = new DateTimeImmutable('today');
    $parts = explode('-', $birthDate);
    if (count($parts) !== 3) {
        return 9999;
    }
    $m = (int)$parts[1];
    $d = (int)$parts[2];
    $year = (int)$today->format('Y');
    if ($m === 2 && $d === 29 && !checkdate(2, 29, $year)) {
        $d = 28;
    }
    $next = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $m, $d));
    if ($next < $today) {
        $year++;
        $dNext = ($m === 2 && (int)$parts[2] === 29 && !checkdate(2, 29, $year)) ? 28 : (int)$parts[2];
        $next = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $m, $dNext));
    }
    return (int)$today->diff($next)->format('%r%a');
}

$iconEdit = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>';
$iconTrash = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';

if ($action === 'birthdays') {
    $rows = $pdo->query('SELECT * FROM birthdays ORDER BY id DESC')->fetchAll();
    foreach ($rows as &$row) {
        $row['days_left'] = calcDaysUntilBirthday((string)$row['birth_date']);
    }
    unset($row);
    usort($rows, static fn(array $a, array $b): int => $a['days_left'] <=> $b['days_left']);

    $canWrite = (($_SESSION['user_role'] ?? 'viewer') !== 'viewer');
    $html = '';
    if ($canWrite) {
        $html .= '<div class="card"><h1>ثبت تاریخ تولد جدید</h1>'
            . '<form method="post" action="?action=birthday_create">'
            . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
            . '<label>نام و نام خانوادگی <span class="required-mark">*</span><input name="full_name" required></label>'
            . '<label>نام واحد <span class="required-mark">*</span><input name="unit_name" required></label>'
            . '<label>تاریخ تولد <span class="required-mark">*</span><input name="birth_date" type="text" data-jalali-calendar placeholder="۱۳۷۰/۰۱/۰۱" required></label>'
            . '<label>شماره موبایل <span class="required-mark">*</span><input name="mobile" type="text" inputmode="tel" placeholder="۰۹xxxxxxxxx" required></label>'
            . '<div class="form-actions"><button class="btn" type="submit">ثبت تاریخ تولد</button></div>'
            . '</form></div>';
    }

    $html .= '<div class="card"><div class="section-head"><h1>لیست تاریخ تولدها</h1></div><div class="table-wrap"><table><thead><tr>'
        . '<th>نام و نام خانوادگی</th><th>نام واحد</th><th>تاریخ تولد</th><th>شماره موبایل</th><th>مانده تا تولد</th>';
    if ($canWrite) {
        $html .= '<th style="width:90px">عملیات</th>';
    }
    $html .= '</tr></thead><tbody>';

    if (empty($rows)) {
        $html .= '<tr><td colspan="' . ($canWrite ? 6 : 5) . '" style="text-align:center;color:var(--muted)">هنوز موردی ثبت نشده است.</td></tr>';
    } else {
        $idx = 0;
        foreach ($rows as $r) {
            $rClass = ($idx % 2 === 0) ? 'row-white' : 'row-striped';
            $idx++;
            $daysLeft = (int)$r['days_left'];
            if ($daysLeft === 0) {
                $daysBadge = '<span class="badge badge-success">امروز تولد است</span>';
            } elseif ($daysLeft <= 7) {
                $daysBadge = '<span class="badge badge-warning">' . e(Helpers::faDigits((string)$daysLeft)) . ' روز</span>';
            } else {
                $daysBadge = e(Helpers::faDigits((string)$daysLeft)) . ' روز';
            }
            $jalaliDate = Helpers::faDigits(Helpers::gregorianToJalali((string)$r['birth_date']));
            $html .= '<tr class="' . $rClass . '">'
                . '<td style="font-weight:700">' . e((string)$r['full_name']) . '</td>'
                . '<td>' . e((string)$r['unit_name']) . '</td>'
                . '<td>' . e($jalaliDate) . '</td>'
                . '<td>' . e(Helpers::faDigits((string)$r['mobile'])) . '</td>'
                . '<td>' . $daysBadge . '</td>';
            if ($canWrite) {
                $html .= '<td><div style="display:flex;gap:6px;align-items:center">'
                    . '<a class="btn btn-secondary icon-only" href="?action=birthday_edit&amp;id=' . (int)$r['id'] . '" title="ویرایش" aria-label="ویرایش">' . $iconEdit . '</a>'
                    . '<form method="post" action="?action=birthday_delete" style="margin:0" onsubmit="return confirm(\'آیا از حذف این مورد مطمئن هستید؟\')">'
                    . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
                    . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
                    . '<button class="btn btn-danger icon-only" type="submit" title="حذف" aria-label="حذف">' . $iconTrash . '</button>'
                    . '</form></div></td>';
            }
            $html .= '</tr>';
        }
    }
    $html .= '</tbody></table></div></div>';
    page('تاریخ تولد', $html);
}

if ($action === 'birthday_create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_SESSION['user_role'] ?? 'viewer') === 'viewer') {
        showErrorPage('دسترسی محدود', 'نقش مشاهده‌گر اجازهٔ تغییر اطلاعات ندارد.', '?action=birthdays', 403);
    }
    check_csrf();
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $unitName = trim((string)($_POST['unit_name'] ?? ''));
    $birthInput = trim((string)($_POST['birth_date'] ?? ''));
    $mobile = trim((string)($_POST['mobile'] ?? ''));
    if ($fullName === '' || $unitName === '' || $birthInput === '' || $mobile === '') {
        showErrorPage('خطای اعتبارسنجی', 'تمام فیلدها الزامی هستند.', '?action=birthdays', 422);
    }
    $birthDate = Helpers::jalaliToGregorian($birthInput);
    if (!$birthDate) {
        showErrorPage('تاریخ نامعتبر', 'فرمت تاریخ تولد معتبر نیست.', '?action=birthdays', 422);
    }
    $st = $pdo->prepare('INSERT INTO birthdays (full_name, unit_name, birth_date, mobile, created_at) VALUES (?, ?, ?, ?, NOW())');
    $st->execute([$fullName, $unitName, $birthDate, $mobile]);
    header('Location: ?action=birthdays');
    exit;
}

if ($action === 'birthday_edit') {
    if (($_SESSION['user_role'] ?? 'viewer') === 'viewer') {
        showErrorPage('دسترسی محدود', 'نقش مشاهده‌گر اجازهٔ تغییر اطلاعات ندارد.', '?action=birthdays', 403);
    }
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM birthdays WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) {
        showErrorPage('یافت نشد', 'رکورد مورد نظر یافت نشد.', '?action=birthdays', 404);
    }
    $jalaliDate = Helpers::faDigits(Helpers::gregorianToJalali((string)$r['birth_date']));
    $html = '<div class="card"><h1>ویرایش تاریخ تولد</h1>'
        . '<form method="post" action="?action=birthday_update">'
        . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<label>نام و نام خانوادگی <span class="required-mark">*</span><input name="full_name" value="' . e((string)$r['full_name']) . '" required></label>'
        . '<label>نام واحد <span class="required-mark">*</span><input name="unit_name" value="' . e((string)$r['unit_name']) . '" required></label>'
        . '<label>تاریخ تولد <span class="required-mark">*</span><input name="birth_date" type="text" data-jalali-calendar value="' . e($jalaliDate) . '" required></label>'
        . '<label>شماره موبایل <span class="required-mark">*</span><input name="mobile" type="text" inputmode="tel" value="' . e((string)$r['mobile']) . '" required></label>'
        . '<div class="form-actions"><button class="btn" type="submit">ذخیره تغییرات</button><a class="btn btn-secondary" href="?action=birthdays">انصراف</a></div>'
        . '</form></div>';
    page('ویرایش تاریخ تولد', $html);
}

if ($action === 'birthday_update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_SESSION['user_role'] ?? 'viewer') === 'viewer') {
        showErrorPage('دسترسی محدود', 'نقش مشاهده‌گر اجازهٔ تغییر اطلاعات ندارد.', '?action=birthdays', 403);
    }
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $unitName = trim((string)($_POST['unit_name'] ?? ''));
    $birthInput = trim((string)($_POST['birth_date'] ?? ''));
    $mobile = trim((string)($_POST['mobile'] ?? ''));
    if ($fullName === '' || $unitName === '' || $birthInput === '' || $mobile === '') {
        showErrorPage('خطای اعتبارسنجی', 'تمام فیلدها الزامی هستند.', '?action=birthday_edit&id=' . $id, 422);
    }
    $birthDate = Helpers::jalaliToGregorian($birthInput);
    if (!$birthDate) {
        showErrorPage('تاریخ نامعتبر', 'فرمت تاریخ تولد معتبر نیست.', '?action=birthday_edit&id=' . $id, 422);
    }
    $st = $pdo->prepare('UPDATE birthdays SET full_name = ?, unit_name = ?, birth_date = ?, mobile = ?, updated_at = NOW() WHERE id = ?');
    $st->execute([$fullName, $unitName, $birthDate, $mobile, $id]);
    header('Location: ?action=birthdays');
    exit;
}

if ($action === 'birthday_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_SESSION['user_role'] ?? 'viewer') === 'viewer') {
        showErrorPage('دسترسی محدود', 'نقش مشاهده‌گر اجازهٔ تغییر اطلاعات ندارد.', '?action=birthdays', 403);
    }
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare('DELETE FROM birthdays WHERE id = ?');
    $st->execute([$id]);
    header('Location: ?action=birthdays');
    exit;
}
