<?php
declare(strict_types=1);

use App\Support\Helpers;

/**
 * Finance and Invoicing Module for 2KiloPaper CRM
 * Handles invoices, multi-service bundling, installments/milestones, payments, and printable invoices.
 */

function generateInvoiceNumber(PDO $pdo): string {
    $gy = (int)date('Y');
    $jalaliYear = (int)explode('/', Helpers::gregorianToJalali(date('Y-m-d')))[0];
    $prefix = 'INV-' . $jalaliYear . '-';
    $st = $pdo->prepare('SELECT invoice_number FROM invoices WHERE invoice_number LIKE ? ORDER BY id DESC LIMIT 1');
    $st->execute([$prefix . '%']);
    $last = $st->fetchColumn();
    if ($last) {
        $lastNum = (int)substr((string)$last, strlen($prefix));
        $nextNum = $lastNum + 1;
    } else {
        $nextNum = 1;
    }
    return sprintf('%s%03d', $prefix, $nextNum);
}

function recalculateInvoice(PDO $pdo, int $invoiceId): array {
    $st = $pdo->prepare('SELECT COALESCE(SUM(total_price_toman),0) FROM invoice_items WHERE invoice_id=?');
    $st->execute([$invoiceId]);
    $total = (int)$st->fetchColumn();

    $invSt = $pdo->prepare('SELECT discount_toman FROM invoices WHERE id=?');
    $invSt->execute([$invoiceId]);
    $discount = (int)$invSt->fetchColumn();

    $final = max(0, $total - $discount);

    $paySt = $pdo->prepare('SELECT COALESCE(SUM(amount_toman),0) FROM payments WHERE invoice_id=?');
    $paySt->execute([$invoiceId]);
    $paid = (int)$paySt->fetchColumn();

    $status = 'unpaid';
    if ($paid >= $final && $final > 0) {
        $status = 'paid';
    } elseif ($paid > 0) {
        $status = 'partial';
    }

    $upd = $pdo->prepare('UPDATE invoices SET total_toman=?, final_toman=?, paid_toman=?, status=?, updated_at=NOW() WHERE id=?');
    $upd->execute([$total, $final, $paid, $status, $invoiceId]);

    // Update customer_services attached to this invoice
    $servicesSt = $pdo->prepare('SELECT id FROM customer_services WHERE invoice_id=?');
    $servicesSt->execute([$invoiceId]);
    $serviceIds = $servicesSt->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($serviceIds)) {
        $servStatus = ($status === 'paid') ? 'paid' : (($status === 'partial') ? 'partial' : 'unpaid');
        $placeholders = implode(',', array_fill(0, count($serviceIds), '?'));
        $updServ = $pdo->prepare("UPDATE customer_services SET payment_status=?, paid_toman=agreed_price_toman WHERE id IN ($placeholders)");
        $updServ->execute(array_merge([$servStatus], $serviceIds));
    }

    return ['total' => $total, 'discount' => $discount, 'final' => $final, 'paid' => $paid, 'status' => $status];
}

$financeActions = [
    'finances', 'invoices', 'invoice_form', 'invoice_create', 'invoice_view',
    'invoice_print', 'invoice_edit', 'invoice_update', 'invoice_delete',
    'payment_create', 'payment_delete'
];

if (in_array($action, $financeActions, true)) {
    $canManageFinance = canAction('finances') && (($_SESSION['user_role'] ?? 'viewer') !== 'viewer');

    // ----------------------------------------------------
    // Action: finances / invoices (Finance Dashboard & Lists)
    // ----------------------------------------------------
    if ($action === 'finances' || $action === 'invoices') {
        $tab = trim((string)($_GET['tab'] ?? 'invoices'));
        if (!in_array($tab, ['invoices', 'milestones', 'payments'], true)) {
            $tab = 'invoices';
        }

        // Financial stats
        $totalCollected = (int)$pdo->query('SELECT COALESCE(SUM(amount_toman),0) FROM payments')->fetchColumn();
        
        // Month stats (Current Jalali month start)
        $todayJ = Helpers::gregorianToJalali(date('Y-m-d'));
        [$jY, $jM] = explode('/', $todayJ);
        $monthStartG = Helpers::jalaliToGregorian($jY . '/' . $jM . '/01');
        $monthCollected = (int)$pdo->prepare('SELECT COALESCE(SUM(amount_toman),0) FROM payments WHERE payment_date >= ?')
            ->execute([$monthStartG]) ? (int)$pdo->query("SELECT COALESCE(SUM(amount_toman),0) FROM payments WHERE payment_date >= '{$monthStartG}'")->fetchColumn() : 0;

        $totalPendingDebt = (int)$pdo->query("SELECT COALESCE(SUM(final_toman - paid_toman),0) FROM invoices WHERE status IN ('unpaid','partial')")->fetchColumn();
        $overdueMilestonesCount = (int)$pdo->query("SELECT COUNT(*) FROM invoice_milestones WHERE status='pending' AND due_date < CURDATE()")->fetchColumn();
        $overdueMilestonesAmount = (int)$pdo->query("SELECT COALESCE(SUM(amount_toman),0) FROM invoice_milestones WHERE status='pending' AND due_date < CURDATE()")->fetchColumn();

        $html = '<div class="card finance-card"><div class="section-head"><h1 style="margin:0">مدیریت مالی و فاکتورها</h1>';
        if ($canManageFinance) {
            $html .= '<div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn" href="?action=invoice_form">+ صدور فاکتور جدید</a></div>';
        }
        $html .= '</div>';

        // Stats Cards
        $html .= '<div class="grid" style="margin-top:16px">'
            . '<div class="card">کل درآمد وصول‌شده<div class="num" style="font-size:1.35rem;color:var(--success)">' . e(formatToman($totalCollected)) . ' <small style="font-size:0.75rem">تومان</small></div></div>'
            . '<div class="card">درآمد ماه جاری (' . e(Helpers::faDigits($jM)) . ')<div class="num" style="font-size:1.35rem;color:var(--primary)">' . e(formatToman($monthCollected)) . ' <small style="font-size:0.75rem">تومان</small></div></div>'
            . '<div class="card">مطالبات معوق فاکتورها<div class="num" style="font-size:1.35rem;color:var(--danger)">' . e(formatToman($totalPendingDebt)) . ' <small style="font-size:0.75rem">تومان</small></div></div>'
            . '<div class="card">اقساط سررسید شده معوق<div class="num" style="font-size:1.35rem;color:#b91c1c">' . e(Helpers::faDigits((string)$overdueMilestonesCount)) . ' قسط <small style="font-size:0.75rem">(' . e(formatToman($overdueMilestonesAmount)) . ' ت)</small></div></div>'
            . '</div></div>';

        // Nav tabs
        $html .= '<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">'
            . '<a class="btn ' . ($tab === 'invoices' ? 'btn-primary' : 'btn-secondary') . '" href="?action=finances&amp;tab=invoices">فهرست فاکتورها</a>'
            . '<a class="btn ' . ($tab === 'milestones' ? 'btn-primary' : 'btn-secondary') . '" href="?action=finances&amp;tab=milestones">اقساط و سررسیدهای پرداخت ' . ($overdueMilestonesCount > 0 ? '<span class="badge badge-danger" style="margin-right:6px;font-size:0.75rem">' . Helpers::faDigits((string)$overdueMilestonesCount) . ' معوق</span>' : '') . '</a>'
            . '<a class="btn ' . ($tab === 'payments' ? 'btn-primary' : 'btn-secondary') . '" href="?action=finances&amp;tab=payments">سوابق تراکنش‌ها و واریزی‌ها</a>'
            . '</div>';

        if ($tab === 'invoices') {
            $statusFilter = trim((string)($_GET['status'] ?? ''));
            $where = [];
            $params = [];
            if ($statusFilter !== '') {
                $where[] = 'i.status = ?';
                $params[] = $statusFilter;
            }
            $sql = 'SELECT i.*, c.display_name AS customer_name FROM invoices i JOIN customers c ON c.id=i.customer_id '
                . ($where ? 'WHERE ' . implode(' AND ', $where) : '')
                . ' ORDER BY i.id DESC';
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $invoices = $st->fetchAll();

            $html .= '<div class="card"><div class="section-head"><h2>فهرست فاکتورها</h2>'
                . '<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">'
                . '<label style="margin:0;font-size:0.85rem">فیلتر وضعیت: '
                . '<select onchange="location.href=\'?action=finances&tab=invoices&status=\'+this.value" style="width:auto;display:inline-block;padding:4px 10px;margin:0 4px">'
                . '<option value="">همه وضعیت‌ها</option>'
                . '<option value="unpaid"' . ($statusFilter === 'unpaid' ? ' selected' : '') . '>پرداخت‌نشده</option>'
                . '<option value="partial"' . ($statusFilter === 'partial' ? ' selected' : '') . '>پرداخت ناقص</option>'
                . '<option value="paid"' . ($statusFilter === 'paid' ? ' selected' : '') . '>تسویه‌شده</option>'
                . '</select></label>'
                . '</div></div>';

            if (empty($invoices)) {
                $html .= '<p class="muted" style="text-align:center;padding:24px 0">هیچ فاکتوری یافت نشد.</p>';
            } else {
                $html .= '<div class="table-wrap"><table><thead><tr>'
                    . '<th style="width:110px">شماره فاکتور</th>'
                    . '<th>مشتری</th>'
                    . '<th>عنوان</th>'
                    . '<th style="width:95px">نوع</th>'
                    . '<th style="width:95px">تاریخ صدور</th>'
                    . '<th style="width:105px">مبلغ نهایی</th>'
                    . '<th style="width:105px">دریافتی</th>'
                    . '<th style="width:105px">مانده بدهی</th>'
                    . '<th style="width:95px">وضعیت</th>'
                    . '<th style="width:80px">عملیات</th>'
                    . '</tr></thead><tbody>';

                $idx = 0;
                foreach ($invoices as $inv) {
                    $rClass = ($idx % 2 === 0) ? 'row-white' : 'row-striped';
                    $idx++;
                    $remain = max(0, (int)$inv['final_toman'] - (int)$inv['paid_toman']);
                    $stBadge = match ($inv['status']) {
                        'paid' => '<span class="badge badge-success">تسویه‌شده</span>',
                        'partial' => '<span class="badge badge-warning">پرداخت ناقص</span>',
                        default => '<span class="badge badge-danger">پرداخت‌نشده</span>',
                    };
                    $typeBadge = ($inv['type'] === 'proforma')
                        ? '<span class="badge" style="background:#f1f5f9;color:#475569">پیش‌فاکتور</span>'
                        : '<span class="badge" style="background:#e0f2fe;color:#0369a1">فاکتور</span>';

                    $ops = '<details class="action-dropdown">'
                        . '<summary class="btn-action-trigger" title="عملیات"><span>عملیات</span><span class="action-arrow">▾</span></summary>'
                        . '<div class="action-dropdown-menu">'
                        . '<a class="action-menu-item" href="?action=invoice_view&amp;id=' . (int)$inv['id'] . '"><span class="action-icon">👁</span><span class="action-label">مشاهده و پرداخت</span></a>'
                        . '<a class="action-menu-item" target="_blank" href="?action=invoice_print&amp;id=' . (int)$inv['id'] . '"><span class="action-icon">🖨</span><span class="action-label">نسخه چاپی</span></a>'
                        . ($canManageFinance ? '<a class="action-menu-item item-edit" href="?action=invoice_edit&amp;id=' . (int)$inv['id'] . '"><span class="action-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg></span><span class="action-label">ویرایش</span></a>' : '')
                        . ($canManageFinance ? '<form method="post" action="?action=invoice_delete" class="action-menu-form" onsubmit="return confirm(\'آیا از حذف این فاکتور مطمئن هستید؟ اقلام و اقساط آن حذف خواهند شد.\')"><input type="hidden" name="_csrf" value="' . e(csrf()) . '"><input type="hidden" name="id" value="' . (int)$inv['id'] . '"><button class="action-menu-item item-delete" type="submit"><span class="action-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg></span><span class="action-label">حذف فاکتور</span></button></form>' : '')
                        . '</div></details>';

                    $html .= '<tr class="' . $rClass . '">'
                        . '<td><a class="customer-table-link" style="font-weight:700" href="?action=invoice_view&amp;id=' . (int)$inv['id'] . '">' . e($inv['invoice_number']) . '</a></td>'
                        . '<td><a class="customer-table-link" href="?action=customer_detail&amp;id=' . (int)$inv['customer_id'] . '">' . e($inv['customer_name']) . '</a></td>'
                        . '<td>' . e($inv['title'] ?: '—') . '</td>'
                        . '<td>' . $typeBadge . '</td>'
                        . '<td>' . e(Helpers::faDigits(Helpers::gregorianToJalali($inv['issue_date']))) . '</td>'
                        . '<td><strong>' . e(formatToman($inv['final_toman'])) . '</strong></td>'
                        . '<td style="color:var(--success)">' . e(formatToman($inv['paid_toman'])) . '</td>'
                        . '<td style="color:' . ($remain > 0 ? 'var(--danger)' : 'var(--muted)') . ';font-weight:700">' . e(formatToman($remain)) . '</td>'
                        . '<td>' . $stBadge . '</td>'
                        . '<td>' . $ops . '</td>'
                        . '</tr>';
                }
                $html .= '</tbody></table></div>';
            }
            $html .= '</div>';
        } elseif ($tab === 'milestones') {
            // Milestones list
            $sql = 'SELECT m.*, i.invoice_number, i.customer_id, c.display_name AS customer_name '
                . 'FROM invoice_milestones m '
                . 'JOIN invoices i ON i.id=m.invoice_id '
                . 'JOIN customers c ON c.id=i.customer_id '
                . 'ORDER BY m.status ASC, m.due_date ASC';
            $milestones = $pdo->query($sql)->fetchAll();

            $html .= '<div class="card"><div class="section-head"><h2>اقساط و سررسیدهای پرداخت</h2>'
                . '<p class="muted" style="margin:0;font-size:0.86rem">ردیف‌های قرمز نشان‌دهنده اقساطی هستند که موعد پرداخت آن‌ها گذشته و هنوز تسویه نشده‌اند.</p>'
                . '</div>';

            if (empty($milestones)) {
                $html .= '<p class="muted" style="text-align:center;padding:24px 0">هیچ قسط یا سررسید پرداختی ثبت نشده است.</p>';
            } else {
                $html .= '<div class="table-wrap"><table><thead><tr>'
                    . '<th>عنوان مرحله/قسط</th>'
                    . '<th style="width:110px">فاکتور</th>'
                    . '<th>مشتری</th>'
                    . '<th style="width:110px">مبلغ قسط</th>'
                    . '<th style="width:105px">موعد پرداخت</th>'
                    . '<th style="width:95px">وضعیت</th>'
                    . '<th style="width:100px">اقدام سریع</th>'
                    . '</tr></thead><tbody>';

                $today = date('Y-m-d');
                $mIdx = 0;
                foreach ($milestones as $m) {
                    $isOverdue = ($m['status'] === 'pending' && $m['due_date'] < $today);
                    $rClass = ($mIdx % 2 === 0) ? 'row-white' : 'row-striped';
                    $mIdx++;
                    if ($isOverdue) {
                        $rClass .= ' followup-overdue';
                    }
                    $dueFa = Helpers::faDigits(Helpers::gregorianToJalali($m['due_date']));
                    $badge = ($m['status'] === 'paid')
                        ? '<span class="badge badge-success">پرداخت‌شده</span>'
                        : ($isOverdue ? '<span class="badge badge-danger"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg> معوق: ' . $dueFa . '</span>' : '<span class="badge badge-warning">در انتظار: ' . $dueFa . '</span>');

                    $actionBtn = '';
                    if ($m['status'] === 'pending' && $canManageFinance) {
                        $actionBtn = '<a class="btn" style="padding:3px 10px;font-size:0.82rem;min-height:28px" href="?action=invoice_view&amp;id=' . (int)$m['invoice_id'] . '&amp;pay_milestone=' . (int)$m['id'] . '">ثبت واریز</a>';
                    } else {
                        $actionBtn = '<span class="muted" style="font-size:0.82rem">تسویه شده ✓</span>';
                    }

                    $html .= '<tr class="' . $rClass . '">'
                        . '<td><strong>' . e($m['title']) . '</strong></td>'
                        . '<td><a class="customer-table-link" href="?action=invoice_view&amp;id=' . (int)$m['invoice_id'] . '">' . e($m['invoice_number']) . '</a></td>'
                        . '<td><a class="customer-table-link" href="?action=customer_detail&amp;id=' . (int)$m['customer_id'] . '">' . e($m['customer_name']) . '</a></td>'
                        . '<td><strong>' . e(formatToman($m['amount_toman'])) . ' تومان</strong></td>'
                        . '<td>' . e($dueFa) . '</td>'
                        . '<td>' . $badge . '</td>'
                        . '<td>' . $actionBtn . '</td>'
                        . '</tr>';
                }
                $html .= '</tbody></table></div>';
            }
            $html .= '</div>';
        } else {
            // Payments list
            $sql = 'SELECT p.*, i.invoice_number, c.display_name AS customer_name '
                . 'FROM payments p '
                . 'JOIN customers c ON c.id=p.customer_id '
                . 'LEFT JOIN invoices i ON i.id=p.invoice_id '
                . 'ORDER BY p.id DESC';
            $payments = $pdo->query($sql)->fetchAll();

            $html .= '<div class="card"><div class="section-head"><h2>سوابق تراکنش‌ها و واریزی‌ها</h2></div>';
            if (empty($payments)) {
                $html .= '<p class="muted" style="text-align:center;padding:24px 0">هنوز پرداختی ثبت نشده است.</p>';
            } else {
                $html .= '<div class="table-wrap"><table><thead><tr>'
                    . '<th style="width:70px">شناسه</th>'
                    . '<th style="width:95px">تاریخ پرداخت</th>'
                    . '<th>مشتری</th>'
                    . '<th style="width:110px">فاکتور مرتبط</th>'
                    . '<th style="width:110px">مبلغ واریز</th>'
                    . '<th style="width:95px">روش پرداخت</th>'
                    . '<th>کد پیگیری / ارجاع</th>'
                    . '<th>بانک / حساب</th>'
                    . '<th>توضیحات</th>'
                    . ($canManageFinance ? '<th style="width:70px">عملیات</th>' : '')
                    . '</tr></thead><tbody>';

                $pIdx = 0;
                foreach ($payments as $p) {
                    $rClass = ($pIdx % 2 === 0) ? 'row-white' : 'row-striped';
                    $pIdx++;
                    $delForm = '';
                    if ($canManageFinance) {
                        $delForm = '<td><form method="post" action="?action=payment_delete" class="inline-form" onsubmit="return confirm(\'این پرداخت حذف شود؟ مانده فاکتور اصلاح خواهد شد.\')">'
                            . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
                            . '<input type="hidden" name="id" value="' . (int)$p['id'] . '">'
                            . '<button class="btn btn-danger" style="padding:2px 8px;font-size:0.8rem;min-height:26px" type="submit">حذف</button>'
                            . '</form></td>';
                    }

                    $html .= '<tr class="' . $rClass . '">'
                        . '<td style="color:var(--muted);font-weight:700">#' . e(Helpers::faDigits((string)$p['id'])) . '</td>'
                        . '<td>' . e(Helpers::faDigits(Helpers::gregorianToJalali($p['payment_date']))) . '</td>'
                        . '<td><a class="customer-table-link" href="?action=customer_detail&amp;id=' . (int)$p['customer_id'] . '">' . e($p['customer_name']) . '</a></td>'
                        . '<td>' . ($p['invoice_number'] ? '<a class="customer-table-link" href="?action=invoice_view&amp;id=' . (int)$p['invoice_id'] . '">' . e($p['invoice_number']) . '</a>' : '—') . '</td>'
                        . '<td style="color:var(--success);font-weight:700">' . e(formatToman($p['amount_toman'])) . ' تومان</td>'
                        . '<td><span class="badge">' . e(Helpers::statusFa($p['payment_method'])) . '</span></td>'
                        . '<td style="direction:ltr;text-align:right;font-family:monospace">' . e($p['tracking_code'] ? Helpers::faDigits($p['tracking_code']) : '—') . '</td>'
                        . '<td>' . e($p['bank_name'] ?: '—') . '</td>'
                        . '<td>' . e($p['notes'] ?: '—') . '</td>'
                        . $delForm
                        . '</tr>';
                }
                $html .= '</tbody></table></div>';
            }
            $html .= '</div>';
        }

        page('مدیریت مالی', $html);
    }

    // ----------------------------------------------------
    // Action: invoice_form (Create Invoice)
    // ----------------------------------------------------
    if ($action === 'invoice_form') {
        if (!$canManageFinance) {
            showErrorPage('دسترسی محدود', 'شما مجوز صدور فاکتور را ندارید.', '?action=finances', 403);
        }

        $selectedCustomerId = (int)Helpers::cleanInt((string)($_GET['customer_id'] ?? 0));
        $customers = $pdo->query('SELECT id, display_name FROM customers WHERE is_active=1 ORDER BY display_name')->fetchAll();

        // If customer is selected, get their active un-invoiced services
        $unlinkedServices = [];
        if ($selectedCustomerId > 0) {
            $st = $pdo->prepare('SELECT s.*, t.title AS service_title, t.category AS service_category '
                . 'FROM customer_services s '
                . 'JOIN service_types t ON t.id=s.service_type_id '
                . 'WHERE s.customer_id=? AND s.status NOT IN (\'cancelled\',\'archived\') AND s.invoice_id IS NULL '
                . 'ORDER BY s.start_date DESC');
            $st->execute([$selectedCustomerId]);
            $unlinkedServices = $st->fetchAll();
        }

        $nextNumber = generateInvoiceNumber($pdo);
        $todayJ = Helpers::faDigits(Helpers::gregorianToJalali(date('Y-m-d')));

        $html = '<div class="card finance-card"><h1>صدور فاکتور جدید</h1>'
            . '<form method="post" action="?action=invoice_create" id="invoice-create-form" style="max-width:100%;width:100%">'
            . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:14px">'
            . '<label>مشتری <span class="required-mark">*</span><select name="customer_id" id="invoice-customer-select" required onchange="location.href=\'?action=invoice_form&customer_id=\'+this.value">'
            . '<option value="">-- انتخاب مشتری --</option>';

        foreach ($customers as $c) {
            $html .= '<option value="' . (int)$c['id'] . '"' . ($selectedCustomerId === (int)$c['id'] ? ' selected' : '') . '>' . e($c['display_name']) . '</option>';
        }

        $html .= '</select></label>'
            . '<label>شماره فاکتور (خودکار)<input name="invoice_number" value="' . e($nextNumber) . '" required readonly style="background:var(--bg)"></label>'
            . '<label>نوع سند<select name="type"><option value="invoice">فاکتور رسمی/فروش</option><option value="proforma">پیش‌فاکتور</option></select></label>'
            . '<label>عنوان فاکتور (اختیاری)<input name="title" placeholder="مثال: قرارداد پکیج تبلیغات و اشتراک سالانه"></label>'
            . '<label>تاریخ صدور<input name="issue_date" type="text" data-jalali-calendar value="' . e($todayJ) . '" required></label>'
            . '<label>تاریخ سررسید تسویه<input name="due_date" type="text" data-jalali-calendar placeholder="اختیاری"></label>'
            . '</div>';

        // Multi-service attach box
        if ($selectedCustomerId > 0) {
            $html .= '<div style="margin:20px 0;padding:16px;background:rgba(37,99,235,0.04);border:1px solid #bfdbfe;border-radius:12px">'
                . '<strong style="color:var(--primary);display:block;margin-bottom:8px">خدمات ثبت‌شده مشتری (انتخاب جهت تجمیع در این فاکتور):</strong>';

            if (empty($unlinkedServices)) {
                $html .= '<p class="muted" style="margin:0;font-size:0.86rem">این مشتری در حال حاضر خدمت فعالی بدون فاکتور ندارد. می‌توانید اقلام فاکتور را در جدول زیر به صورت دستی وارد کنید.</p>';
            } else {
                $html .= '<p style="margin:0 0 10px;font-size:0.86rem;color:#475569">با تیک‌زدن هر خدمت، سطر آن به صورت خودکار به اقلام فاکتور زیر اضافه می‌شود:</p>'
                    . '<div style="display:flex;flex-direction:column;gap:8px">';

                foreach ($unlinkedServices as $s) {
                    $sTitle = $s['service_title'] . ' (' . durationLabel((int)$s['duration_days']) . ')';
                    $sPrice = (int)($s['agreed_price_toman'] ?: 0);
                    $html .= '<label style="display:flex;align-items:center;gap:10px;margin:0;cursor:pointer;background:var(--surface);padding:8px 12px;border:1px solid var(--border);border-radius:8px">'
                        . '<input type="checkbox" class="service-bundle-check" data-service-id="' . (int)$s['id'] . '" data-title="' . e($sTitle) . '" data-price="' . $sPrice . '"> '
                        . '<span><strong>' . e($sTitle) . '</strong> — دسته: ' . e($s['service_category']) . ' — مبلغ: <span style="color:var(--primary);font-weight:700">' . e(formatToman($sPrice)) . ' تومان</span></span>'
                        . '</label>';
                }
                $html .= '</div>';
            }
            $html .= '</div>';
        }

        // Invoice Items Table
        $html .= '<div style="margin:24px 0">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">'
            . '<h3 style="margin:0">اقلام و خدمات فاکتور</h3>'
            . '<button type="button" class="btn btn-secondary" id="add-item-row-btn" style="font-size:0.84rem;padding:4px 12px">+ افزودن سطر دستی</button>'
            . '</div>'
            . '<div class="table-wrap no-table-search"><table id="invoice-items-table"><thead><tr>'
            . '<th>شرح خدمت / کالا</th>'
            . '<th style="width:80px">تعداد</th>'
            . '<th style="width:170px">مبلغ واحد (تومان)</th>'
            . '<th style="width:170px">جمع سطر (تومان)</th>'
            . '<th style="width:60px">حذف</th>'
            . '</tr></thead><tbody id="invoice-items-body">'
            . '<tr class="item-row">'
            . '<td><input name="item_desc[]" required placeholder="شرح خدمت یا تبلیغات..." style="margin:0"></td>'
            . '<td><input name="item_qty[]" type="text" inputmode="numeric" value="۱" class="item-qty-input" required style="margin:0;text-align:center"></td>'
            . '<td><input name="item_price[]" type="text" inputmode="numeric" data-price-toman class="item-price-input" placeholder="۰" required style="margin:0"></td>'
            . '<td><input name="item_total[]" readonly class="item-total-display" style="margin:0;background:var(--bg);font-weight:700" value="۰"></td>'
            . '<td style="text-align:center"><button type="button" class="btn btn-danger remove-item-btn" style="min-height:28px;padding:2px 8px">✕</button><input type="hidden" name="item_service_id[]" value=""></td>'
            . '</tr>'
            . '</tbody></table></div></div>';

        // Discount & Calculations Box
        $html .= '<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(260px, 1fr));gap:16px;background:var(--bg);padding:18px;border-radius:12px;border:1px solid var(--border)">'
            . '<div><label style="margin-top:0">تخفیف کلی (تومان)<input name="discount_toman" id="invoice-discount" type="text" inputmode="numeric" data-price-toman placeholder="۰" value="0"></label></div>'
            . '<div style="display:flex;flex-direction:column;justify-content:center;gap:6px">'
            . '<div style="display:flex;justify-content:space-between;font-size:0.9rem"><span>جمع کل اقلام:</span><strong id="calc-subtotal">۰ تومان</strong></div>'
            . '<div style="display:flex;justify-content:space-between;font-size:0.9rem"><span>مبلغ تخفیف:</span><span id="calc-discount" style="color:var(--danger)">۰ تومان</span></div>'
            . '<div style="display:flex;justify-content:space-between;font-size:1.1rem;border-top:1px dashed var(--border);padding-top:8px"><span>مبلغ نهایی قابل پرداخت:</span><strong id="calc-final" style="color:var(--primary)">۰ تومان</strong></div>'
            . '<small id="calc-final-words" style="color:var(--muted);font-weight:600"></small>'
            . '</div></div>';

        // Installments / Staged payment section
        $html .= '<div style="margin:26px 0;padding:18px;background:var(--surface);border:1px solid var(--border);border-radius:12px">'
            . '<label style="display:flex;align-items:center;gap:8px;font-size:1rem;cursor:pointer;margin:0 0 12px">'
            . '<input type="checkbox" name="has_milestones" id="has-milestones-toggle" value="1"> '
            . '<span><strong>پرداخت به صورت مرحله‌ای / اقساطی است (تعریف زمان‌بندی سررسیدها)</strong></span>'
            . '</label>'
            . '<div id="milestones-container" style="display:none;margin-top:14px">'
            . '<p class="muted" style="font-size:0.86rem;margin-bottom:12px">با تعریف اقساط، سیستم به صورت خودکار برای هر مرحله سررسید یک پیگیری مالی باز در کارتابل پیگیری‌ها ایجاد می‌کند و هنگام تسویه قسط، پیگیری آن خودکار انجام‌شده خواهد شد.</p>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px">'
            . '<button type="button" class="btn btn-secondary split-milestones-btn" data-steps="2" style="font-size:0.82rem;padding:4px 10px">تقسیم ۲ مرحله‌ای (۵۰٪ شروع / ۵۰٪ بعد از ۳ ماه)</button>'
            . '<button type="button" class="btn btn-secondary split-milestones-btn" data-steps="3" style="font-size:0.82rem;padding:4px 10px">تقسیم ۳ مرحله‌ای (هر ۳ ماه یک‌بار)</button>'
            . '<button type="button" class="btn btn-secondary split-milestones-btn" data-steps="4" style="font-size:0.82rem;padding:4px 10px">تقسیم ۴ مرحله‌ای</button>'
            . '<button type="button" class="btn btn-secondary" id="add-milestone-row-btn" style="font-size:0.82rem;padding:4px 10px">+ افزودن مرحله دلخواه</button>'
            . '</div>'
            . '<div class="table-wrap no-table-search"><table><thead><tr>'
            . '<th>عنوان مرحله</th>'
            . '<th style="width:200px">مبلغ قسط (تومان)</th>'
            . '<th style="width:170px">موعد سررسید قسط</th>'
            . '<th style="width:60px">حذف</th>'
            . '</tr></thead><tbody id="milestones-body">'
            . '</tbody></table></div>'
            . '<div id="milestones-sum-warning" style="margin-top:8px;font-size:0.85rem;color:var(--danger)"></div>'
            . '</div></div>';

        // Notes & Terms
        $html .= '<label>توضیحات و شرایط پرداخت فاکتور'
            . '<textarea name="notes" placeholder="توضیحات تکمیلی، شرایط تسویه، شماره حساب یا شبا جهت درج در فاکتور چاپی..."></textarea></label>'
            . '<div class="form-actions"><button class="btn" type="submit">صدور و ذخیره فاکتور</button><a class="btn btn-secondary" href="?action=finances">انصراف</a></div>'
            . '</form></div>';

        // Inject dynamic scripts for invoice form
        $html .= '<script>
        (function(){
            var itemsBody = document.getElementById("invoice-items-body");
            var discountInput = document.getElementById("invoice-discount");
            var addRowBtn = document.getElementById("add-item-row-btn");
            var milestonesToggle = document.getElementById("has-milestones-toggle");
            var milestonesContainer = document.getElementById("milestones-container");
            var milestonesBody = document.getElementById("milestones-body");
            var addMilestoneBtn = document.getElementById("add-milestone-row-btn");

            function cleanVal(v){
                if(!v) return 0;
                var s = String(v).replace(/[۰-۹]/g, function(d){return "۰۱۲۳۴۵۶۷۸۹".indexOf(d);}).replace(/[^0-9]/g,"");
                return parseInt(s, 10) || 0;
            }

            function fmt(num){
                return String(num).replace(/\\B(?=(\\d{3})+(?!\\d))/g, ",");
            }

            function toFa(num){
                return (window.toFaDigits ? window.toFaDigits(num) : String(num).replace(/[0-9]/g, function(d){return "۰۱۲۳۴۵۶۷۸۹"[d];}));
            }

            function updateCalculations(){
                var subtotal = 0;
                itemsBody.querySelectorAll("tr.item-row").forEach(function(row){
                    var q = cleanVal(row.querySelector(".item-qty-input").value) || 1;
                    var p = cleanVal(row.querySelector(".item-price-input").value);
                    var t = q * p;
                    subtotal += t;
                    row.querySelector(".item-total-display").value = toFa(fmt(t));
                });
                var disc = cleanVal(discountInput.value);
                var finalAmt = Math.max(0, subtotal - disc);

                document.getElementById("calc-subtotal").textContent = toFa(fmt(subtotal)) + " تومان";
                document.getElementById("calc-discount").textContent = toFa(fmt(disc)) + " تومان";
                document.getElementById("calc-final").textContent = toFa(fmt(finalAmt)) + " تومان";
            }

            itemsBody.addEventListener("input", updateCalculations);
            discountInput.addEventListener("input", updateCalculations);

            addRowBtn.addEventListener("click", function(){
                var tr = document.createElement("tr");
                tr.className = "item-row";
                tr.innerHTML = \'<td><input name="item_desc[]" required placeholder="شرح خدمت..." style="margin:0"></td>\'
                    + \'<td><input name="item_qty[]" type="text" inputmode="numeric" value="۱" class="item-qty-input" required style="margin:0;text-align:center"></td>\'
                    + \'<td><input name="item_price[]" type="text" inputmode="numeric" data-price-toman class="item-price-input" placeholder="۰" required style="margin:0"></td>\'
                    + \'<td><input name="item_total[]" readonly class="item-total-display" style="margin:0;background:var(--bg);font-weight:700" value="۰"></td>\'
                    + \'<td style="text-align:center"><button type="button" class="btn btn-danger remove-item-btn" style="min-height:28px;padding:2px 8px">✕</button><input type="hidden" name="item_service_id[]" value=""></td>\';
                itemsBody.appendChild(tr);
            });

            itemsBody.addEventListener("click", function(e){
                if(e.target.classList.contains("remove-item-btn")){
                    var rows = itemsBody.querySelectorAll("tr.item-row");
                    if(rows.length > 1){
                        e.target.closest("tr").remove();
                        updateCalculations();
                    }
                }
            });

            // Bundling checked services
            document.querySelectorAll(".service-bundle-check").forEach(function(chk){
                chk.addEventListener("change", function(){
                    var sId = chk.getAttribute("data-service-id");
                    var sTitle = chk.getAttribute("data-title");
                    var sPrice = chk.getAttribute("data-price");
                    if(chk.checked){
                        // Check if first row is blank
                        var firstRow = itemsBody.querySelector("tr.item-row");
                        var descInp = firstRow ? firstRow.querySelector("[name=\'item_desc[]\']") : null;
                        var rowToUse = (firstRow && !descInp.value.trim() && !firstRow.querySelector("[name=\'item_service_id[]\']").value) ? firstRow : null;
                        if(!rowToUse){
                            rowToUse = document.createElement("tr");
                            rowToUse.className = "item-row";
                            rowToUse.innerHTML = \'<td><input name="item_desc[]" required style="margin:0"></td>\'
                                + \'<td><input name="item_qty[]" type="text" inputmode="numeric" value="۱" class="item-qty-input" required style="margin:0;text-align:center"></td>\'
                                + \'<td><input name="item_price[]" type="text" inputmode="numeric" data-price-toman class="item-price-input" required style="margin:0"></td>\'
                                + \'<td><input name="item_total[]" readonly class="item-total-display" style="margin:0;background:var(--bg);font-weight:700" value="۰"></td>\'
                                + \'<td style="text-align:center"><button type="button" class="btn btn-danger remove-item-btn" style="min-height:28px;padding:2px 8px">✕</button><input type="hidden" name="item_service_id[]" value=""></td>\';
                            itemsBody.appendChild(rowToUse);
                        }
                        rowToUse.querySelector("[name=\'item_desc[]\']").value = sTitle;
                        rowToUse.querySelector(".item-price-input").value = toFa(fmt(sPrice));
                        rowToUse.querySelector("[name=\'item_service_id[]\']").value = sId;
                        rowToUse.setAttribute("data-bound-service", sId);
                    } else {
                        var existing = itemsBody.querySelector(\'tr.item-row[data-bound-service="\' + sId + \'"]\');
                        if(existing){
                            existing.remove();
                        }
                    }
                    updateCalculations();
                });
            });

            // Milestones toggle
            milestonesToggle.addEventListener("change", function(){
                milestonesContainer.style.display = milestonesToggle.checked ? "block" : "none";
                if(milestonesToggle.checked && milestonesBody.children.length === 0){
                    splitIntoSteps(2);
                }
            });

            function addMilestoneRow(title, amt, dateVal){
                var tr = document.createElement("tr");
                tr.className = "milestone-row";
                var faAmt = amt ? toFa(fmt(cleanVal(amt))) : "";
                var faDate = dateVal ? toFa(dateVal) : "";
                tr.innerHTML = \'<td><input name="milestone_title[]" value="\' + (title || "") + \'" required style="margin:0"></td>\'
                    + \'<td><input name="milestone_amount[]" type="text" inputmode="numeric" data-price-toman value="\' + faAmt + \'" required style="margin:0"></td>\'
                    + \'<td><input name="milestone_date[]" type="text" data-jalali-calendar value="\' + faDate + \'" required style="margin:0"></td>\'
                    + \'<td style="text-align:center"><button type="button" class="btn btn-danger remove-milestone-btn" style="min-height:28px;padding:2px 8px">✕</button></td>\';
                milestonesBody.appendChild(tr);
                var dateInp = tr.querySelector("[data-jalali-calendar]");
                if(dateInp && window.initModernJalaliDatePicker){
                    window.initModernJalaliDatePicker(dateInp);
                }
            }

            addMilestoneBtn.addEventListener("click", function(){
                addMilestoneRow("مرحله جدید", "", "");
            });

            milestonesBody.addEventListener("click", function(e){
                if(e.target.classList.contains("remove-milestone-btn")){
                    e.target.closest("tr").remove();
                }
            });

            function splitIntoSteps(steps){
                milestonesBody.innerHTML = "";
                var total = cleanVal(document.getElementById("calc-final").textContent);
                if(total <= 0) total = 0;
                var part = Math.floor(total / steps);
                var rem = total - (part * steps);

                var issueInput = document.querySelector(\'input[name="issue_date"]\');
                var parsedIssue = issueInput ? (window.parseJalali ? window.parseJalali(issueInput.value) : null) : null;
                var baseYear = parsedIssue ? parsedIssue.year : 1405;
                var baseMonth = parsedIssue ? parsedIssue.month : 1;
                var baseDay = parsedIssue ? parsedIssue.day : 1;

                var labels = ["مرحله اول (پیش‌پرداخت/شروع)", "مرحله دوم (سررسید ۳ ماهه)", "مرحله سوم (سررسید ۶ ماهه)", "مرحله چهارم (سررسید ۹ ماهه)"];
                for(var i = 0; i < steps; i++){
                    var a = (i === steps - 1) ? (part + rem) : part;
                    var mOffset = i * 3;
                    var curM = baseMonth + mOffset;
                    var curY = baseYear + Math.floor((curM - 1) / 12);
                    curM = ((curM - 1) % 12) + 1;
                    var dateStr = window.formatJalali ? window.formatJalali(curY, curM, baseDay) : (curY + "/" + String(curM).padStart(2,"0") + "/" + String(baseDay).padStart(2,"0"));
                    addMilestoneRow(labels[i] || ("مرحله " + (i + 1)), a ? a : "", dateStr);
                }
            }

            document.querySelectorAll(".split-milestones-btn").forEach(function(btn){
                btn.addEventListener("click", function(){
                    var steps = parseInt(btn.getAttribute("data-steps"), 10) || 2;
                    splitIntoSteps(steps);
                });
            });

            updateCalculations();
        })();
        </script>';

        page('صدور فاکتور جدید', $html);
    }

    // ----------------------------------------------------
    // Action: invoice_create (POST handler)
    // ----------------------------------------------------
    if ($action === 'invoice_create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$canManageFinance) {
            showErrorPage('دسترسی محدود', 'شما مجوز صدور فاکتور را ندارید.', '?action=finances', 403);
        }
        check_csrf();

        $customerId = (int)Helpers::cleanInt((string)($_POST['customer_id'] ?? 0));
        if ($customerId <= 0) {
            showErrorPage('مشتری الزامی است', 'لطفاً مشتری مورد نظر را انتخاب فرمایید.', '?action=invoice_form', 422);
        }

        $title = trim((string)($_POST['title'] ?? ''));
        $type = ($_POST['type'] ?? 'invoice') === 'proforma' ? 'proforma' : 'invoice';
        $issueDate = Helpers::jalaliToGregorian((string)($_POST['issue_date'] ?? '')) ?: date('Y-m-d');
        $dueDate = Helpers::jalaliToGregorian((string)($_POST['due_date'] ?? ''));
        $discount = parseToman((string)($_POST['discount_toman'] ?? '')) ?: 0;
        $notes = trim((string)($_POST['notes'] ?? ''));
        $invoiceNumber = generateInvoiceNumber($pdo);

        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('INSERT INTO invoices(invoice_number, customer_id, title, type, status, issue_date, due_date, total_toman, discount_toman, final_toman, paid_toman, notes, created_by, created_at) '
                . 'VALUES(?, ?, ?, ?, \'unpaid\', ?, ?, 0, ?, 0, 0, ?, ?, NOW())');
            $st->execute([
                $invoiceNumber,
                $customerId,
                $title !== '' ? $title : null,
                $type,
                $issueDate,
                $dueDate,
                $discount,
                $notes !== '' ? $notes : null,
                (int)$_SESSION['user_id']
            ]);
            $invoiceId = (int)$pdo->lastInsertId();

            // Insert Items
            $descs = (array)($_POST['item_desc'] ?? []);
            $qtys = (array)($_POST['item_qty'] ?? []);
            $prices = (array)($_POST['item_price'] ?? []);
            $serviceIds = (array)($_POST['item_service_id'] ?? []);

            $itemInsert = $pdo->prepare('INSERT INTO invoice_items(invoice_id, service_id, description, quantity, unit_price_toman, total_price_toman, created_at) VALUES(?, ?, ?, ?, ?, ?, NOW())');
            $servUpdate = $pdo->prepare('UPDATE customer_services SET invoice_id=? WHERE id=? AND customer_id=?');

            foreach ($descs as $idx => $d) {
                $d = trim((string)$d);
                if ($d === '') continue;
                $q = max(1, Helpers::cleanInt((string)($qtys[$idx] ?? 1), 1));
                $uPrice = parseToman((string)($prices[$idx] ?? '')) ?: 0;
                $tPrice = $q * $uPrice;
                $sId = Helpers::cleanInt((string)($serviceIds[$idx] ?? 0));
                $sId = $sId > 0 ? $sId : null;

                $itemInsert->execute([$invoiceId, $sId, $d, $q, $uPrice, $tPrice]);
                if ($sId) {
                    $servUpdate->execute([$invoiceId, $sId, $customerId]);
                }
            }

            // Staged Milestones / Installments
            if (!empty($_POST['has_milestones'])) {
                $mTitles = (array)($_POST['milestone_title'] ?? []);
                $mAmounts = (array)($_POST['milestone_amount'] ?? []);
                $mDates = (array)($_POST['milestone_date'] ?? []);

                $mInsert = $pdo->prepare('INSERT INTO invoice_milestones(invoice_id, step_number, title, amount_toman, due_date, status, followup_id, created_at) VALUES(?, ?, ?, ?, ?, \'pending\', ?, NOW())');
                $fupInsert = $pdo->prepare('INSERT INTO followups(customer_id, service_id, assigned_user_id, result_type, text, next_followup_date, status, created_by, created_at) VALUES(?, NULL, ?, \'پیگیری مالی\', ?, ?, \'open\', ?, NOW())');

                $step = 1;
                foreach ($mTitles as $mIdx => $mTitle) {
                    $mTitle = trim((string)$mTitle);
                    $mAmount = parseToman((string)($mAmounts[$mIdx] ?? '')) ?: 0;
                    $mDate = Helpers::jalaliToGregorian((string)($mDates[$mIdx] ?? ''));

                    if ($mTitle !== '' && $mAmount > 0 && $mDate) {
                        // Create automated followup in CRM
                        $fText = 'پیگیری موعد پرداخت ' . $mTitle . ' برای فاکتور ' . $invoiceNumber . ' به مبلغ ' . number_format($mAmount) . ' تومان.';
                        $fupInsert->execute([$customerId, (int)$_SESSION['user_id'], $fText, $mDate, (int)$_SESSION['user_id']]);
                        $followupId = (int)$pdo->lastInsertId();

                        $mInsert->execute([$invoiceId, $step, $mTitle, $mAmount, $mDate, $followupId]);
                        $step++;
                    }
                }
            }

            recalculateInvoice($pdo, $invoiceId);
            $pdo->commit();
            header('Location: ?action=invoice_view&id=' . $invoiceId . '&created=1');
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            showErrorPage('خطا در صدور فاکتور', 'ثبت فاکتور با خطا مواجه شد: ' . $e->getMessage(), '?action=invoice_form', 500);
        }
    }

    // ----------------------------------------------------
    // Action: invoice_view (View Invoice Details & Payments)
    // ----------------------------------------------------
    if ($action === 'invoice_view') {
        $id = (int)Helpers::cleanInt((string)($_GET['id'] ?? 0));
        $st = $pdo->prepare('SELECT i.*, c.display_name AS customer_name, c.company_name, c.person_name, u.name AS creator_name '
            . 'FROM invoices i '
            . 'JOIN customers c ON c.id=i.customer_id '
            . 'JOIN users u ON u.id=i.created_by '
            . 'WHERE i.id=?');
        $st->execute([$id]);
        $inv = $st->fetch();
        if (!$inv) {
            showErrorPage('فاکتور پیدا نشد', 'فاکتور مورد نظر یافت نشد.', '?action=finances', 404);
        }

        recalculateInvoice($pdo, $id);

        // Fetch items
        $itemsSt = $pdo->prepare('SELECT it.*, s.service_type_id, t.title AS service_title FROM invoice_items it LEFT JOIN customer_services s ON s.id=it.service_id LEFT JOIN service_types t ON t.id=s.service_type_id WHERE it.invoice_id=? ORDER BY it.id ASC');
        $itemsSt->execute([$id]);
        $items = $itemsSt->fetchAll();

        // Fetch milestones
        $mSt = $pdo->prepare('SELECT * FROM invoice_milestones WHERE invoice_id=? ORDER BY step_number ASC, due_date ASC');
        $mSt->execute([$id]);
        $milestones = $mSt->fetchAll();

        // Fetch payments
        $pSt = $pdo->prepare('SELECT p.*, u.name AS creator_name FROM payments p JOIN users u ON u.id=p.created_by WHERE p.invoice_id=? ORDER BY p.payment_date DESC, p.id DESC');
        $pSt->execute([$id]);
        $payments = $pSt->fetchAll();

        $remain = max(0, (int)$inv['final_toman'] - (int)$inv['paid_toman']);

        $stBadge = match ($inv['status']) {
            'paid' => '<span class="badge badge-success" style="font-size:0.95rem;padding:6px 14px">✓ تسویه‌شده کامل</span>',
            'partial' => '<span class="badge badge-warning" style="font-size:0.95rem;padding:6px 14px">⚡ پرداخت ناقص (دارای مانده)</span>',
            default => '<span class="badge badge-danger" style="font-size:0.95rem;padding:6px 14px"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg> پرداخت‌نشده</span>',
        };

        $html = '<div class="card finance-card">'
            . '<div class="section-head" style="margin-bottom:18px">'
            . '<div>'
            . '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">'
            . '<h1 style="margin:0">' . ($inv['type'] === 'proforma' ? 'پیش‌فاکتور' : 'فاکتور') . ' شماره ' . e($inv['invoice_number']) . '</h1>'
            . $stBadge
            . '</div>'
            . '<p class="muted" style="margin:6px 0 0">مشتری: <a class="customer-table-link" style="font-weight:700" href="?action=customer_detail&amp;id=' . (int)$inv['customer_id'] . '">' . e($inv['customer_name']) . '</a> | صادرکننده: ' . e($inv['creator_name']) . '</p>'
            . '</div>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap">'
            . '<a class="btn" target="_blank" href="?action=invoice_print&amp;id=' . $id . '">🖨 نسخه چاپی / PDF</a>'
            . ($canManageFinance && $remain > 0 ? '<a class="btn" style="background:#16a34a" href="#quick-payment-section">+ ثبت واریزی</a>' : '')
            . ($canManageFinance ? '<form method="post" action="?action=invoice_delete" class="inline-form" onsubmit="return confirm(\'این فاکتور حذف شود؟ خدمات مرتبط به حالت بدون فاکتور بازمی‌گردند.\')"><input type="hidden" name="_csrf" value="' . e(csrf()) . '"><input type="hidden" name="id" value="' . $id . '"><button class="btn btn-danger" type="submit">حذف فاکتور</button></form>' : '')
            . '<a class="btn btn-secondary" href="?action=finances">بازگشت</a>'
            . '</div></div>';

        // Summary Boxes
        $html .= '<div class="grid" style="margin-bottom:20px">'
            . '<div class="card">جمع کل اقلام<div class="num" style="font-size:1.3rem">' . e(formatToman($inv['total_toman'])) . ' <small style="font-size:0.75rem">تومان</small></div></div>'
            . '<div class="card">تخفیف<div class="num" style="font-size:1.3rem;color:var(--danger)">' . e(formatToman($inv['discount_toman'])) . ' <small style="font-size:0.75rem">تومان</small></div></div>'
            . '<div class="card">مبلغ نهایی فاکتور<div class="num" style="font-size:1.3rem;color:var(--primary)">' . e(formatToman($inv['final_toman'])) . ' <small style="font-size:0.75rem">تومان</small></div></div>'
            . '<div class="card">کل دریافتی‌ها<div class="num" style="font-size:1.3rem;color:var(--success)">' . e(formatToman($inv['paid_toman'])) . ' <small style="font-size:0.75rem">تومان</small></div></div>'
            . '<div class="card" style="grid-column:span 2">مانده قابل پرداخت<div class="num" style="font-size:1.4rem;color:' . ($remain > 0 ? 'var(--danger)' : 'var(--success)') . '">' . e(formatToman($remain)) . ' <small style="font-size:0.75rem">تومان</small></div><small style="font-weight:600">' . e(Helpers::tomanToWords($remain)) . '</small></div>'
            . '</div>';

        // Items Table
        $html .= '<div style="margin:24px 0">'
            . '<h3 style="margin-bottom:10px">اقلام و خدمات فاکتور</h3>'
            . '<div class="table-wrap no-table-search"><table><thead><tr>'
            . '<th style="width:50px;text-align:center">#</th>'
            . '<th>شرح خدمت یا کالا</th>'
            . '<th style="width:80px;text-align:center">تعداد</th>'
            . '<th style="width:140px">مبلغ واحد</th>'
            . '<th style="width:150px">جمع کل سطر</th>'
            . '</tr></thead><tbody>';

        $itemIdx = 1;
        foreach ($items as $it) {
            $rClass = ($itemIdx % 2 !== 0) ? 'row-white' : 'row-striped';
            $html .= '<tr class="' . $rClass . '">'
                . '<td style="text-align:center;color:var(--muted)">' . e(Helpers::faDigits((string)$itemIdx)) . '</td>'
                . '<td><strong>' . e($it['description']) . '</strong>' . ($it['service_title'] ? ' <span class="badge" style="font-size:0.75rem">متصل به خدمت</span>' : '') . '</td>'
                . '<td style="text-align:center">' . e(Helpers::faDigits((string)$it['quantity'])) . '</td>'
                . '<td>' . e(formatToman($it['unit_price_toman'])) . ' تومان</td>'
                . '<td><strong>' . e(formatToman($it['total_price_toman'])) . ' تومان</strong></td>'
                . '</tr>';
            $itemIdx++;
        }
        $html .= '</tbody></table></div></div>';

        // Milestones / Installments Table
        if (!empty($milestones)) {
            $html .= '<div style="margin:28px 0">'
                . '<h3 style="margin-bottom:10px">زمان‌بندی مراحل پرداخت و اقساط</h3>'
                . '<div class="table-wrap no-table-search"><table><thead><tr>'
                . '<th style="width:50px;text-align:center">مرحله</th>'
                . '<th>عنوان مرحله</th>'
                . '<th style="width:150px">مبلغ قسط</th>'
                . '<th style="width:130px">موعد سررسید</th>'
                . '<th style="width:110px">وضعیت</th>'
                . '<th style="width:120px">اقدام</th>'
                . '</tr></thead><tbody>';

            $today = date('Y-m-d');
            foreach ($milestones as $m) {
                $isOverdue = ($m['status'] === 'pending' && $m['due_date'] < $today);
                $rClass = ($m['step_number'] % 2 !== 0) ? 'row-white' : 'row-striped';
                if ($isOverdue) {
                    $rClass .= ' followup-overdue';
                }
                $dueFa = Helpers::faDigits(Helpers::gregorianToJalali($m['due_date']));
                $mBadge = ($m['status'] === 'paid')
                    ? '<span class="badge badge-success">✓ پرداخت‌شده</span>'
                    : ($isOverdue ? '<span class="badge badge-danger"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg> معوق</span>' : '<span class="badge badge-warning">در انتظار سررسید</span>');

                $actionHtml = '';
                if ($m['status'] === 'pending' && $canManageFinance) {
                    $actionHtml = '<a class="btn" style="padding:3px 10px;font-size:0.82rem;min-height:28px" href="#quick-payment-section" onclick="fillMilestonePayment(' . (int)$m['id'] . ', ' . (int)$m['amount_toman'] . ', \'' . e(addslashes($m['title'])) . '\')">ثبت واریز این قسط</a>';
                } else {
                    $actionHtml = '<span class="muted" style="font-size:0.82rem">' . ($m['paid_at'] ? e(Helpers::faDigits(Helpers::gregorianToJalali(substr($m['paid_at'], 0, 10)))) : 'تسویه شد') . '</span>';
                }

                $html .= '<tr class="' . $rClass . '">'
                    . '<td style="text-align:center;font-weight:700">' . e(Helpers::faDigits((string)$m['step_number'])) . '</td>'
                    . '<td><strong>' . e($m['title']) . '</strong></td>'
                    . '<td><strong>' . e(formatToman($m['amount_toman'])) . ' تومان</strong></td>'
                    . '<td>' . e($dueFa) . '</td>'
                    . '<td>' . $mBadge . '</td>'
                    . '<td>' . $actionHtml . '</td>'
                    . '</tr>';
            }
            $html .= '</tbody></table></div></div>';
        }

        // Payments History
        $html .= '<div style="margin:28px 0">'
            . '<h3 style="margin-bottom:10px">سوابق واریزی‌ها و رسیدهای ثبت‌شده</h3>';
        if (empty($payments)) {
            $html .= '<p class="muted" style="background:var(--bg);padding:14px;border-radius:10px;margin:0">تاکنون پرداختی برای این فاکتور ثبت نشده است.</p>';
        } else {
            $html .= '<div class="table-wrap no-table-search"><table><thead><tr>'
                . '<th style="width:100px">تاریخ</th>'
                . '<th style="width:140px">مبلغ واریزی</th>'
                . '<th style="width:110px">روش پرداخت</th>'
                . '<th>کد پیگیری / ارجاع</th>'
                . '<th>بانک / حساب</th>'
                . '<th>ثبت‌کننده</th>'
                . '<th>توضیحات</th>'
                . ($canManageFinance ? '<th style="width:60px">حذف</th>' : '')
                . '</tr></thead><tbody>';

            $pIdx = 0;
            foreach ($payments as $p) {
                $rClass = ($pIdx % 2 === 0) ? 'row-white' : 'row-striped';
                $pIdx++;
                $del = '';
                if ($canManageFinance) {
                    $del = '<td><form method="post" action="?action=payment_delete" class="inline-form" onsubmit="return confirm(\'این پرداخت حذف شود؟ مانده فاکتور اصلاح خواهد شد.\')">'
                        . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
                        . '<input type="hidden" name="id" value="' . (int)$p['id'] . '">'
                        . '<button class="btn btn-danger" style="padding:2px 8px;font-size:0.8rem;min-height:26px" type="submit">✕</button>'
                        . '</form></td>';
                }

                $html .= '<tr class="' . $rClass . '">'
                    . '<td>' . e(Helpers::faDigits(Helpers::gregorianToJalali($p['payment_date']))) . '</td>'
                    . '<td style="color:var(--success);font-weight:700">' . e(formatToman($p['amount_toman'])) . ' تومان</td>'
                    . '<td><span class="badge">' . e(Helpers::statusFa($p['payment_method'])) . '</span></td>'
                    . '<td style="direction:ltr;text-align:right;font-family:monospace">' . e($p['tracking_code'] ? Helpers::faDigits($p['tracking_code']) : '—') . '</td>'
                    . '<td>' . e($p['bank_name'] ?: '—') . '</td>'
                    . '<td>' . e($p['creator_name']) . '</td>'
                    . '<td>' . e($p['notes'] ?: '—') . '</td>'
                    . $del
                    . '</tr>';
            }
            $html .= '</tbody></table></div>';
        }
        $html .= '</div>';

        // Quick Payment Registration Form
        if ($canManageFinance && $remain > 0) {
            $presetMilestoneId = (int)Helpers::cleanInt((string)($_GET['pay_milestone'] ?? 0));
            $presetAmount = $remain;
            if ($presetMilestoneId > 0) {
                foreach ($milestones as $m) {
                    if ((int)$m['id'] === $presetMilestoneId && $m['status'] === 'pending') {
                        $presetAmount = (int)$m['amount_toman'];
                        break;
                    }
                }
            }

            $todayJ = Helpers::faDigits(Helpers::gregorianToJalali(date('Y-m-d')));

            $html .= '<div id="quick-payment-section" style="margin-top:32px;padding:22px;background:var(--surface);border:2px solid var(--primary);border-radius:14px">'
                . '<h3 style="margin:0 0 14px;color:var(--primary)">+ ثبت واریزی جدید برای این فاکتور</h3>'
                . '<form method="post" action="?action=payment_create" style="max-width:none">'
                . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
                . '<input type="hidden" name="invoice_id" value="' . $id . '">'
                . '<input type="hidden" name="customer_id" value="' . (int)$inv['customer_id'] . '">'
                . '<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:14px">'
                . '<label>مربوط به قسط / مرحله<select name="milestone_id" id="payment-milestone-select">'
                . '<option value="">-- پرداخت کلی فاکتور (بدون قسط خاص) --</option>';

            foreach ($milestones as $m) {
                if ($m['status'] === 'pending') {
                    $html .= '<option value="' . (int)$m['id'] . '"' . ($presetMilestoneId === (int)$m['id'] ? ' selected' : '') . ' data-amount="' . (int)$m['amount_toman'] . '">' . e($m['title']) . ' (' . formatToman($m['amount_toman']) . ' تومان)</option>';
                }
            }

            $html .= '</select></label>'
                . '<label>مبلغ واریزی (تومان) <span class="required-mark">*</span><input name="amount" id="payment-amount-input" type="text" inputmode="numeric" data-price-toman required value="' . e(formatToman($presetAmount)) . '"></label>'
                . '<label>تاریخ واریز<input name="payment_date" type="text" data-jalali-calendar value="' . e($todayJ) . '" required></label>'
                . '<label>روش پرداخت<select name="payment_method"><option value="card">کارت‌به‌کارت</option><option value="sheba">شبا / پایا</option><option value="pos">دستگاه پوز</option><option value="cash">نقدی</option><option value="cheque">چک</option><option value="other">سایر</option></select></label>'
                . '<label>کد رهگیری / شماره پیگیری فیش<input name="tracking_code" placeholder="شماره پیگیری بانک..."></label>'
                . '<label>بانک مقصد / حساب<input name="bank_name" placeholder="مثال: بانک ملت / کارت شرکت"></label>'
                . '</div>'
                . '<label>توضیحات واریز<input name="notes" placeholder="اختیاری..."></label>'
                . '<div class="form-actions" style="margin-top:14px"><button class="btn" style="background:var(--success)" type="submit">ثبت واریز و تسویه</button></div>'
                . '</form>'
                . '<script>
                function fillMilestonePayment(mId, amt, title){
                    var sel = document.getElementById("payment-milestone-select");
                    if(sel) sel.value = mId;
                    var inp = document.getElementById("payment-amount-input");
                    if(inp){
                        inp.value = String(amt).replace(/\\B(?=(\\d{3})+(?!\\d))/g, ",");
                    }
                }
                document.getElementById("payment-milestone-select").addEventListener("change", function(){
                    var opt = this.options[this.selectedIndex];
                    var amt = opt.getAttribute("data-amount");
                    if(amt){
                        document.getElementById("payment-amount-input").value = String(amt).replace(/\\B(?=(\\d{3})+(?!\\d))/g, ",");
                    }
                });
                </script>'
                . '</div>';
        }

        $html .= '</div>';
        page('مشاهده فاکتور ' . $inv['invoice_number'], $html);
    }

    // ----------------------------------------------------
    // Action: invoice_print (Printable A4 Invoice)
    // ----------------------------------------------------
    if ($action === 'invoice_print') {
        $id = (int)Helpers::cleanInt((string)($_GET['id'] ?? 0));
        $st = $pdo->prepare('SELECT i.*, c.display_name AS customer_name, c.company_name, c.person_name, c.notes AS customer_notes, '
            . 'u.name AS creator_name '
            . 'FROM invoices i '
            . 'JOIN customers c ON c.id=i.customer_id '
            . 'JOIN users u ON u.id=i.created_by '
            . 'WHERE i.id=?');
        $st->execute([$id]);
        $inv = $st->fetch();
        if (!$inv) {
            exit('فاکتور یافت نشد.');
        }

        recalculateInvoice($pdo, $id);

        $items = $pdo->prepare('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY id ASC');
        $items->execute([$id]);
        $items = $items->fetchAll();

        $milestones = $pdo->prepare('SELECT * FROM invoice_milestones WHERE invoice_id=? ORDER BY step_number ASC, due_date ASC');
        $milestones->execute([$id]);
        $milestones = $milestones->fetchAll();

        $payments = $pdo->prepare('SELECT * FROM payments WHERE invoice_id=? ORDER BY payment_date ASC');
        $payments->execute([$id]);
        $payments = $payments->fetchAll();

        // Customer primary contact
        $cContact = $pdo->prepare('SELECT name, mobile FROM contacts WHERE customer_id=? ORDER BY is_primary DESC, id ASC LIMIT 1');
        $cContact->execute([(int)$inv['customer_id']]);
        $primaryContact = $cContact->fetch();

        $isProforma = ($inv['type'] === 'proforma');
        $docTitle = $isProforma ? 'پیش‌فاکتور فروش کالا و خدمات' : 'صورتحساب فروش کالا و خدمات';
        $remain = max(0, (int)$inv['final_toman'] - (int)$inv['paid_toman']);

        ?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($docTitle)?> - <?=e($inv['invoice_number'])?></title>
<link rel="stylesheet" href="/assets/app.css?v=20261122-fin3">
<style>
@media print {
    body { background: #fff !important; margin: 0; padding: 0; color: #000; font-size: 11pt; }
    .no-print { display: none !important; }
    .print-sheet { border: none !important; box-shadow: none !important; margin: 0 !important; padding: 0 !important; width: 100% !important; max-width: none !important; }
    @page { size: A4 portrait; margin: 12mm; }
    th { background: #f1f5f9 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
.print-actions { max-width: 820px; margin: 16px auto; display: flex; justify-content: space-between; align-items: center; }
.print-sheet { max-width: 820px; margin: 0 auto 30px; background: #fff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 36px 40px; box-shadow: 0 4px 16px rgba(0,0,0,0.06); box-sizing: border-box; }
.print-header { display: flex; justify-content: space-between; align-items: flex-start; padding-bottom: 20px; border-bottom: 2px solid #334155; margin-bottom: 24px; }
.print-title { font-size: 1.5rem; font-weight: 800; color: #1e293b; margin: 0 0 6px; }
.print-meta-table td { padding: 4px 8px; font-size: 0.9rem; }
.parties-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 24px; }
.party-box { border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 16px; background: #f8fafc; }
.party-box h4 { margin: 0 0 10px; font-size: 1rem; color: #1e293b; border-bottom: 1px solid #e2e8f0; padding-bottom: 6px; }
.party-box p { margin: 4px 0; font-size: 0.88rem; color: #334155; }
.items-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
.items-table th, .items-table td { border: 1px solid #cbd5e1; padding: 9px 12px; text-align: right; font-size: 0.9rem; }
.items-table th { background: #f1f5f9; font-weight: 700; color: #1e293b; }
.calc-summary-table { width: 340px; margin-right: auto; margin-left: 0; border-collapse: collapse; margin-bottom: 24px; }
.calc-summary-table td { padding: 7px 12px; border: 1px solid #e2e8f0; font-size: 0.92rem; }
.signature-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-top: 40px; text-align: center; }
.signature-box { border: 1px dashed #cbd5e1; border-radius: 8px; padding: 14px; min-height: 100px; display: flex; flex-direction: column; justify-content: space-between; }
</style>
</head>
<body style="background:#f1f5f9;padding:16px">

<div class="print-actions no-print">
    <div>
        <button onclick="window.print()" class="btn" style="padding:8px 20px;font-size:1rem">🖨 چاپ یا ذخیره PDF</button>
        <button onclick="window.close()" class="btn btn-secondary">بستن</button>
    </div>
    <div style="font-weight:600;color:#64748b"><?=e($docTitle)?> شماره <?=e($inv['invoice_number'])?></div>
</div>

<div class="print-sheet">
    <!-- Header -->
    <div class="print-header">
        <div>
            <div style="font-size:1.6rem;font-weight:900;color:#3a5b29;letter-spacing:-0.5px">امیر حسینی</div>
            <div style="font-size:0.86rem;color:#64748b;margin-top:2px">مرجع تخصصی صنعت کاغذ، مقوا و بسته‌بندی کشور</div>
            <div style="font-size:0.86rem;color:#64748b;margin-top:2px">وب‌سایت: crm.2kilopaper.ir | 2kilopaper.ir</div>
        </div>
        <div style="text-align:center">
            <h2 class="print-title"><?=e($docTitle)?></h2>
            <?php if($inv['status'] === 'paid'): ?>
                <div style="display:inline-block;border:2px solid #16a34a;color:#16a34a;border-radius:6px;padding:3px 12px;font-weight:800;font-size:0.95rem;margin-top:4px">تسویه‌شده کامل ✓</div>
            <?php elseif($inv['status'] === 'partial'): ?>
                <div style="display:inline-block;border:2px solid #d97706;color:#d97706;border-radius:6px;padding:3px 12px;font-weight:800;font-size:0.95rem;margin-top:4px">پرداخت ناقص</div>
            <?php else: ?>
                <div style="display:inline-block;border:2px solid #dc2626;color:#dc2626;border-radius:6px;padding:3px 12px;font-weight:800;font-size:0.95rem;margin-top:4px">در انتظار پرداخت</div>
            <?php endif; ?>
        </div>
        <div>
            <table class="print-meta-table">
                <tr><td style="color:#64748b">شماره فاکتور:</td><td><strong><?=e($inv['invoice_number'])?></strong></td></tr>
                <tr><td style="color:#64748b">تاریخ صدور:</td><td><?=e(Helpers::faDigits(Helpers::gregorianToJalali($inv['issue_date'])))?></td></tr>
                <?php if($inv['due_date']): ?>
                <tr><td style="color:#64748b">موعد تسویه:</td><td><?=e(Helpers::faDigits(Helpers::gregorianToJalali($inv['due_date'])))?></td></tr>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- Parties Grid -->
    <div class="parties-grid">
        <div class="party-box">
            <h4>مشخصات فروشنده</h4>
            <p><strong>نام مجموعه:</strong> امیر حسینی</p>
            <p><strong>زمینه فعالیت:</strong> خدمات تبلیغات آنلاین و اشتراک‌های تخصصی</p>
            <p><strong>کارشناس مربوطه:</strong> <?=e($inv['creator_name'])?></p>
        </div>
        <div class="party-box">
            <h4>مشخصات خریدار (مشتری)</h4>
            <p><strong>نام مشتری:</strong> <strong><?=e($inv['customer_name'])?></strong></p>
            <?php if($inv['company_name']): ?><p><strong>نام شرکت:</strong> <?=e($inv['company_name'])?></p><?php endif; ?>
            <?php if($inv['person_name'] || ($primaryContact['name'] ?? null)): ?>
                <p><strong>شخص مسئول / مخاطب:</strong> <?=e($inv['person_name'] ?: ($primaryContact['name'] ?? '—'))?></p>
            <?php endif; ?>
            <?php if(!empty($primaryContact['mobile'])): ?>
                <p><strong>تلفن همراه:</strong> <span dir="ltr"><?=e(Helpers::faDigits((string)$primaryContact['mobile']))?></span></p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Items Table -->
    <table class="items-table">
        <thead>
            <tr>
                <th style="width:40px;text-align:center">ردیف</th>
                <th>شرح خدمات یا کالا</th>
                <th style="width:70px;text-align:center">تعداد</th>
                <th style="width:140px">مبلغ واحد (تومان)</th>
                <th style="width:150px">مبلغ کل (تومان)</th>
            </tr>
        </thead>
        <tbody>
            <?php $iIdx=1; foreach($items as $item): ?>
            <tr>
                <td style="text-align:center;color:#64748b"><?=e(Helpers::faDigits((string)$iIdx))?></td>
                <td><strong><?=e($item['description'])?></strong></td>
                <td style="text-align:center"><?=e(Helpers::faDigits((string)$item['quantity']))?></td>
                <td><?=e(formatToman($item['unit_price_toman']))?></td>
                <td><strong><?=e(formatToman($item['total_price_toman']))?></strong></td>
            </tr>
            <?php $iIdx++; endforeach; ?>
        </tbody>
    </table>

    <!-- Calculations & Total in Words -->
    <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:20px">
        <div style="flex:1;min-width:280px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 16px">
            <div style="font-size:0.88rem;color:#64748b;margin-bottom:4px">مبلغ قابل پرداخت به حروف:</div>
            <div style="font-size:1rem;font-weight:700;color:#1e293b;line-height:1.6"><?=e(Helpers::tomanToWords($inv['final_toman']))?></div>
            <?php if(!empty($inv['notes'])): ?>
                <div style="margin-top:12px;font-size:0.86rem;border-top:1px dashed #cbd5e1;padding-top:8px;color:#475569">
                    <strong>توضیحات و شرایط:</strong> <?=nl2br(e($inv['notes']))?>
                </div>
            <?php endif; ?>
        </div>
        <table class="calc-summary-table">
            <tr><td>جمع کل اقلام:</td><td style="text-align:left"><strong><?=e(formatToman($inv['total_toman']))?> تومان</strong></td></tr>
            <?php if((int)$inv['discount_toman'] > 0): ?>
            <tr><td style="color:#dc2626">مبلغ تخفیف:</td><td style="text-align:left;color:#dc2626"><?=e(formatToman($inv['discount_toman']))?> تومان</td></tr>
            <?php endif; ?>
            <tr style="background:#f1f5f9;font-weight:700"><td>مبلغ نهایی فاکتور:</td><td style="text-align:left;color:#3a5b29"><?=e(formatToman($inv['final_toman']))?> تومان</td></tr>
            <tr><td>مجموع مبالغ پرداخت‌شده:</td><td style="text-align:left;color:#16a34a"><?=e(formatToman($inv['paid_toman']))?> تومان</td></tr>
            <tr style="background:#fee2e2;font-weight:800;color:#b91c1c"><td>مانده قابل پرداخت:</td><td style="text-align:left"><?=e(formatToman($remain))?> تومان</td></tr>
        </table>
    </div>

    <!-- Milestones Table if defined -->
    <?php if(!empty($milestones)): ?>
    <div style="margin-top:24px">
        <div style="font-weight:700;font-size:0.95rem;margin-bottom:8px">جدول زمان‌بندی مراحل پرداخت (اقساط):</div>
        <table class="items-table" style="font-size:0.86rem">
            <thead>
                <tr>
                    <th style="width:50px;text-align:center">مرحله</th>
                    <th>شرح مرحله پرداخت</th>
                    <th style="width:140px">مبلغ قسط</th>
                    <th style="width:120px">موعد سررسید</th>
                    <th style="width:100px">وضعیت تسویه</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($milestones as $m): ?>
                <tr>
                    <td style="text-align:center"><?=e(Helpers::faDigits((string)$m['step_number']))?></td>
                    <td><?=e($m['title'])?></td>
                    <td><?=e(formatToman($m['amount_toman']))?> تومان</td>
                    <td><?=e(Helpers::faDigits(Helpers::gregorianToJalali($m['due_date'])))?></td>
                    <td><?=($m['status'] === 'paid') ? '<span style="color:#16a34a;font-weight:700">پرداخت‌شده ✓</span>' : '<span style="color:#d97706">در انتظار موعد</span>'?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Bank details note -->
    <div style="margin-top:20px;padding:12px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;font-size:0.86rem;color:#334155">
        <strong>اطلاعات حساب جهت واریز:</strong> لطفاً مبالغ فاکتور را به حساب / کارت به نام امیر حسینی واریز نموده و شماره پیگیری را جهت تسویه در سامانه اعلام فرمایید.
    </div>

    <!-- Signatures -->
    <div class="signature-grid">
        <div class="signature-box">
            <span style="font-weight:700">مهر و امضای فروشنده:</span>
            <span style="color:#94a3b8;font-size:0.82rem">امیر حسینی</span>
        </div>
        <div class="signature-box">
            <span style="font-weight:700">مهر و امضای خریدار:</span>
            <span style="color:#94a3b8;font-size:0.82rem"><?=e($inv['customer_name'])?></span>
        </div>
    </div>
</div>

</body>
</html><?php
        exit;
    }

    // ----------------------------------------------------
    // Action: invoice_edit & invoice_update
    // ----------------------------------------------------
    if ($action === 'invoice_edit') {
        if (!$canManageFinance) {
            showErrorPage('دسترسی محدود', 'شما مجوز ویرایش فاکتور را ندارید.', '?action=finances', 403);
        }
        $id = (int)Helpers::cleanInt((string)($_GET['id'] ?? 0));
        $st = $pdo->prepare('SELECT * FROM invoices WHERE id=?');
        $st->execute([$id]);
        $inv = $st->fetch();
        if (!$inv) {
            showErrorPage('فاکتور پیدا نشد', 'فاکتور مورد نظر یافت نشد.', '?action=finances', 404);
        }

        $issueJ = Helpers::faDigits(Helpers::gregorianToJalali($inv['issue_date']));
        $dueJ = $inv['due_date'] ? Helpers::faDigits(Helpers::gregorianToJalali($inv['due_date'])) : '';

        $html = '<div class="card finance-card"><h1>ویرایش فاکتور ' . e($inv['invoice_number']) . '</h1>'
            . '<form method="post" action="?action=invoice_update" style="max-width:100%;width:100%">'
            . '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'
            . '<input type="hidden" name="id" value="' . $id . '">'
            . '<label>نوع سند<select name="type"><option value="invoice"' . ($inv['type'] === 'invoice' ? ' selected' : '') . '>فاکتور رسمی/فروش</option><option value="proforma"' . ($inv['type'] === 'proforma' ? ' selected' : '') . '>پیش‌فاکتور</option></select></label>'
            . '<label>عنوان فاکتور<input name="title" value="' . e($inv['title'] ?? '') . '"></label>'
            . '<label>تاریخ صدور<input name="issue_date" type="text" data-jalali-calendar value="' . e($issueJ) . '" required></label>'
            . '<label>تاریخ سررسید<input name="due_date" type="text" data-jalali-calendar value="' . e($dueJ) . '"></label>'
            . '<label>مبلغ تخفیف (تومان)<input name="discount_toman" type="text" inputmode="numeric" data-price-toman value="' . e(formatToman($inv['discount_toman'])) . '"></label>'
            . '<label>توضیحات و شرایط<textarea name="notes">' . e($inv['notes'] ?? '') . '</textarea></label>'
            . '<div class="form-actions"><button class="btn" type="submit">ذخیره تغییرات</button><a class="btn btn-secondary" href="?action=invoice_view&amp;id=' . $id . '">انصراف</a></div>'
            . '</form></div>';

        page('ویرایش فاکتور', $html);
    }

    if ($action === 'invoice_update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$canManageFinance) {
            showErrorPage('دسترسی محدود', 'شما مجوز ویرایش فاکتور را ندارید.', '?action=finances', 403);
        }
        check_csrf();
        $id = (int)Helpers::cleanInt((string)($_POST['id'] ?? 0));
        $title = trim((string)($_POST['title'] ?? ''));
        $type = ($_POST['type'] ?? 'invoice') === 'proforma' ? 'proforma' : 'invoice';
        $issueDate = Helpers::jalaliToGregorian((string)($_POST['issue_date'] ?? '')) ?: date('Y-m-d');
        $dueDate = Helpers::jalaliToGregorian((string)($_POST['due_date'] ?? ''));
        $discount = parseToman((string)($_POST['discount_toman'] ?? '')) ?: 0;
        $notes = trim((string)($_POST['notes'] ?? ''));

        $st = $pdo->prepare('UPDATE invoices SET title=?, type=?, issue_date=?, due_date=?, discount_toman=?, notes=?, updated_at=NOW() WHERE id=?');
        $st->execute([$title !== '' ? $title : null, $type, $issueDate, $dueDate, $discount, $notes !== '' ? $notes : null, $id]);

        recalculateInvoice($pdo, $id);
        header('Location: ?action=invoice_view&id=' . $id);
        exit;
    }

    // ----------------------------------------------------
    // Action: invoice_delete
    // ----------------------------------------------------
    if ($action === 'invoice_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$canManageFinance) {
            showErrorPage('دسترسی محدود', 'شما مجوز حذف فاکتور را ندارید.', '?action=finances', 403);
        }
        check_csrf();
        $id = (int)Helpers::cleanInt((string)($_POST['id'] ?? 0));

        $pdo->beginTransaction();
        try {
            // Unlink services
            $pdo->prepare('UPDATE customer_services SET invoice_id=NULL WHERE invoice_id=?')->execute([$id]);

            // Find followup IDs linked to milestones of this invoice
            $fSt = $pdo->prepare('SELECT followup_id FROM invoice_milestones WHERE invoice_id=? AND followup_id IS NOT NULL');
            $fSt->execute([$id]);
            $fupIds = $fSt->fetchAll(PDO::FETCH_COLUMN);

            // Delete milestones, items, payments, invoice
            $pdo->prepare('DELETE FROM invoice_milestones WHERE invoice_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM invoice_items WHERE invoice_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM payments WHERE invoice_id=?')->execute([$id]);
            $pdo->prepare('DELETE FROM invoices WHERE id=?')->execute([$id]);

            // Delete orphaned followups if any were linked
            if (!empty($fupIds)) {
                $cleanFupIds = array_filter(array_map('intval', $fupIds));
                if (!empty($cleanFupIds)) {
                    $in = implode(',', $cleanFupIds);
                    $pdo->exec("DELETE FROM followups WHERE id IN ($in)");
                }
            }

            $pdo->commit();
            header('Location: ?action=finances&tab=invoices');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            showErrorPage('خطا در حذف فاکتور', 'حذف فاکتور انجام نشد: ' . $e->getMessage(), '?action=finances', 500);
        }
    }

    // ----------------------------------------------------
    // Action: payment_create (Register Payment Receipt)
    // ----------------------------------------------------
    if ($action === 'payment_create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$canManageFinance) {
            showErrorPage('دسترسی محدود', 'شما مجوز ثبت پرداخت را ندارید.', '?action=finances', 403);
        }
        check_csrf();

        $invoiceId = (int)Helpers::cleanInt((string)($_POST['invoice_id'] ?? 0));
        $customerId = (int)Helpers::cleanInt((string)($_POST['customer_id'] ?? 0));
        $milestoneId = (int)Helpers::cleanInt((string)($_POST['milestone_id'] ?? 0));
        $milestoneId = $milestoneId > 0 ? $milestoneId : null;

        $amount = parseToman((string)($_POST['amount'] ?? ''));
        if (!$amount || $amount <= 0) {
            showErrorPage('مبلغ نامعتبر', 'لطفاً مبلغ واریزی معتبری وارد فرمایید.', '?action=invoice_view&id=' . $invoiceId, 422);
        }

        $paymentDate = Helpers::jalaliToGregorian((string)($_POST['payment_date'] ?? '')) ?: date('Y-m-d');
        $paymentMethod = in_array($_POST['payment_method'] ?? '', ['card', 'sheba', 'pos', 'cash', 'cheque', 'other'], true) ? $_POST['payment_method'] : 'card';
        
        // Tracking code: clean to English digits/characters
        $trackingCode = Helpers::cleanNumeric((string)($_POST['tracking_code'] ?? ''));
        $bankName = trim((string)($_POST['bank_name'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));

        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('INSERT INTO payments(customer_id, invoice_id, milestone_id, amount_toman, payment_date, payment_method, tracking_code, bank_name, notes, created_by, created_at) '
                . 'VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
            $st->execute([
                $customerId,
                $invoiceId > 0 ? $invoiceId : null,
                $milestoneId,
                $amount,
                $paymentDate,
                $paymentMethod,
                $trackingCode !== '' ? $trackingCode : null,
                $bankName !== '' ? $bankName : null,
                $notes !== '' ? $notes : null,
                (int)$_SESSION['user_id']
            ]);

            // If milestone was specified, mark milestone paid and automatically close linked followup!
            if ($milestoneId) {
                $mSt = $pdo->prepare('SELECT followup_id FROM invoice_milestones WHERE id=?');
                $mSt->execute([$milestoneId]);
                $fupId = $mSt->fetchColumn();

                $pdo->prepare('UPDATE invoice_milestones SET status=\'paid\', paid_at=NOW() WHERE id=?')->execute([$milestoneId]);

                if ($fupId) {
                    $pdo->prepare('UPDATE followups SET status=\'done\' WHERE id=?')->execute([(int)$fupId]);
                }
            }

            if ($invoiceId > 0) {
                recalculateInvoice($pdo, $invoiceId);
            }

            $pdo->commit();
            header('Location: ' . ($invoiceId > 0 ? '?action=invoice_view&id=' . $invoiceId . '&paid=1' : '?action=finances&tab=payments'));
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            showErrorPage('خطا در ثبت پرداخت', 'ثبت پرداخت با خطا مواجه شد: ' . $e->getMessage(), '?action=finances', 500);
        }
    }

    // ----------------------------------------------------
    // Action: payment_delete
    // ----------------------------------------------------
    if ($action === 'payment_delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$canManageFinance) {
            showErrorPage('دسترسی محدود', 'شما مجوز حذف پرداخت را ندارید.', '?action=finances', 403);
        }
        check_csrf();
        $id = (int)Helpers::cleanInt((string)($_POST['id'] ?? 0));

        $st = $pdo->prepare('SELECT * FROM payments WHERE id=?');
        $st->execute([$id]);
        $p = $st->fetch();
        if (!$p) {
            showErrorPage('پرداخت پیدا نشد', 'تراکنش پرداخت مورد نظر یافت نشد.', '?action=finances', 404);
        }

        $invoiceId = (int)($p['invoice_id'] ?? 0);
        $milestoneId = (int)($p['milestone_id'] ?? 0);

        $pdo->beginTransaction();
        try {
            if ($milestoneId > 0) {
                $mSt = $pdo->prepare('SELECT followup_id FROM invoice_milestones WHERE id=?');
                $mSt->execute([$milestoneId]);
                $fupId = $mSt->fetchColumn();

                $pdo->prepare('UPDATE invoice_milestones SET status=\'pending\', paid_at=NULL WHERE id=?')->execute([$milestoneId]);
                if ($fupId) {
                    $pdo->prepare('UPDATE followups SET status=\'open\' WHERE id=?')->execute([(int)$fupId]);
                }
            }

            $pdo->prepare('DELETE FROM payments WHERE id=?')->execute([$id]);

            if ($invoiceId > 0) {
                recalculateInvoice($pdo, $invoiceId);
            }

            $pdo->commit();
            header('Location: ' . ($invoiceId > 0 ? '?action=invoice_view&id=' . $invoiceId : '?action=finances&tab=payments'));
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            showErrorPage('خطا در حذف پرداخت', 'حذف با خطا مواجه شد: ' . $e->getMessage(), '?action=finances', 500);
        }
    }
}

/**
 * Customer profile finances widget rendering invoices, summary, and payments
 */
function customerFinancesHtml(PDO $pdo, int $customerId): string {
    $canManageFinance = in_array(($_SESSION['user_role'] ?? 'viewer'), ['owner', 'manager', 'staff'], true);
    
    // Invoices for this customer
    $invSt = $pdo->prepare('SELECT * FROM invoices WHERE customer_id=? ORDER BY issue_date DESC, id DESC');
    $invSt->execute([$customerId]);
    $invoices = $invSt->fetchAll();

    // Payments for this customer
    $paySt = $pdo->prepare('SELECT p.*, inv.invoice_number FROM payments p LEFT JOIN invoices inv ON inv.id=p.invoice_id WHERE p.customer_id=? ORDER BY p.payment_date DESC, p.id DESC');
    $paySt->execute([$customerId]);
    $payments = $paySt->fetchAll();

    // Summary calculations
    $totalInvoiced = 0;
    $totalPaid = 0;
    foreach ($invoices as $inv) {
        if ($inv['type'] === 'invoice' && $inv['status'] !== 'cancelled') {
            $totalInvoiced += (int)$inv['final_toman'];
            $totalPaid += (int)$inv['paid_toman'];
        }
    }
    $allPaymentsTotal = 0;
    foreach ($payments as $p) {
        $allPaymentsTotal += (int)$p['amount_toman'];
    }
    $balanceDue = max(0, $totalInvoiced - $totalPaid);

    $html = '<div class="card finance-customer-card" id="customer-finances">';
    $html .= '<div class="section-head" style="margin-bottom:16px">';
    $html .= '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap"><h2 style="margin:0">امور مالی و صورت‌حساب‌ها</h2>';
    $html .= '<span class="badge" style="background:#e0e7ff;color:#3730a3;font-weight:700">'.Helpers::faDigits((string)count($invoices)).' فاکتور</span>';
    $html .= '</div>';
    if ($canManageFinance) {
        $html .= '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">';
        $html .= '<a class="btn" href="?action=invoice_form&amp;customer_id='.$customerId.'">+ صدور فاکتور جدید</a>';
        if ($balanceDue > 0) {
            $firstUnpaid = null;
            foreach ($invoices as $inv) {
                if ($inv['type'] === 'invoice' && in_array($inv['status'], ['unpaid', 'partial'], true)) {
                    $firstUnpaid = $inv['id'];
                    break;
                }
            }
            if ($firstUnpaid) {
                $html .= '<a class="btn btn-secondary" href="?action=invoice_view&amp;id='.$firstUnpaid.'#register-payment">ثبت دریافتی / واریزی</a>';
            }
        }
        $html .= '</div>';
    }
    $html .= '</div>';

    // Summary tiles
    $html .= '<div class="finance-summary-tiles" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:20px">';
    $html .= '<div style="background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:12px 16px"><div style="font-size:0.82rem;color:var(--muted)">مجموع کل فاکتورها</div><div style="font-size:1.15rem;font-weight:700;margin-top:4px">'.Helpers::faDigits(formatToman($totalInvoiced)).' <small style="font-size:0.75rem;font-weight:normal">تومان</small></div></div>';
    $html .= '<div style="background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:12px 16px"><div style="font-size:0.82rem;color:var(--muted)">مجموع دریافتی‌های ثبت‌شده</div><div style="font-size:1.15rem;font-weight:700;margin-top:4px;color:var(--success)">'.Helpers::faDigits(formatToman($allPaymentsTotal)).' <small style="font-size:0.75rem;font-weight:normal">تومان</small></div></div>';
    $html .= '<div style="background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:12px 16px"><div style="font-size:0.82rem;color:var(--muted)">مانده بدهی مشتری</div><div style="font-size:1.15rem;font-weight:700;margin-top:4px;color:'.($balanceDue > 0 ? 'var(--danger)' : 'var(--success)').'">'.($balanceDue > 0 ? Helpers::faDigits(formatToman($balanceDue)).' <small style="font-size:0.75rem;font-weight:normal">تومان</small>' : 'تسویه کامل ✓').'</div></div>';
    $html .= '</div>';

    // Invoices list table
    $html .= '<h3 style="font-size:1.05rem;margin:18px 0 10px">فهرست فاکتورها و پیش‌فاکتورها</h3>';
    if (empty($invoices)) {
        $html .= '<p class="muted" style="margin-bottom:20px">هنوز هیچ فاکتوری برای این مشتری صادر نشده است.</p>';
    } else {
        $html .= '<div class="table-wrap" style="margin-bottom:22px"><table><thead><tr>';
        $html .= '<th style="width:110px">شماره فاکتور</th><th>عنوان / شرح</th><th style="width:85px">نوع</th><th style="width:95px">تاریخ صدور</th><th style="width:110px">مبلغ نهایی</th><th style="width:100px">دریافتی</th><th style="width:100px">مانده</th><th style="width:95px">وضعیت</th><th style="width:80px">عملیات</th>';
        $html .= '</tr></thead><tbody>';
        $invIdx = 0;
        foreach ($invoices as $inv) {
            $rClass = ($invIdx % 2 === 0) ? 'row-white' : 'row-striped';
            $invIdx++;
            $statusBadge = match($inv['status']) {
                'paid' => '<span class="badge badge-success">تسویه‌شده</span>',
                'partial' => '<span class="badge badge-warning">پرداخت ناقص</span>',
                'cancelled' => '<span class="badge" style="background:#f1f5f9;color:var(--muted)">لغوشده</span>',
                default => '<span class="badge badge-danger">پرداخت‌نشده</span>',
            };
            $typeBadge = $inv['type'] === 'proforma' 
                ? '<span class="badge" style="background:#eff6ff;color:#2563eb">پیش‌فاکتور</span>'
                : '<span class="badge" style="background:#f0fdf4;color:#166534">فاکتور اصلی</span>';
            $rem = max(0, (int)$inv['final_toman'] - (int)$inv['paid_toman']);

            $invOps = '<details class="action-dropdown"><summary class="btn-action-trigger" title="عملیات"><span>عملیات</span><span class="action-arrow">▾</span></summary><div class="action-dropdown-menu">'
                . '<a class="action-menu-item" href="?action=invoice_view&amp;id='.$inv['id'].'"><span class="action-icon">👁</span><span class="action-label">مشاهده و جزئیات</span></a>'
                . '<a class="action-menu-item" href="?action=invoice_print&amp;id='.$inv['id'].'" target="_blank"><span class="action-icon">🖨</span><span class="action-label">نسخه چاپی رسمی</span></a>'
                . ($canManageFinance ? '<a class="action-menu-item item-edit" href="?action=invoice_edit&amp;id='.$inv['id'].'"><span class="action-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg></span><span class="action-label">ویرایش</span></a>' : '')
                . '</div></details>';

            $html .= '<tr class="'.$rClass.'">';
            $html .= '<td><a href="?action=invoice_view&amp;id='.$inv['id'].'" style="font-weight:700">'.e($inv['invoice_number']).'</a></td>';
            $html .= '<td>'.e($inv['title'] ?: '—').'</td>';
            $html .= '<td>'.$typeBadge.'</td>';
            $html .= '<td>'.Helpers::faDigits(Helpers::gregorianToJalali($inv['issue_date'])).'</td>';
            $html .= '<td style="font-weight:600">'.Helpers::faDigits(formatToman($inv['final_toman'])).'</td>';
            $html .= '<td style="color:var(--success)">'.Helpers::faDigits(formatToman($inv['paid_toman'])).'</td>';
            $html .= '<td style="color:'.($rem > 0 ? 'var(--danger)' : 'var(--muted)').';font-weight:'.($rem > 0 ? '700' : 'normal').'">'.($rem > 0 ? Helpers::faDigits(formatToman($rem)) : '۰').'</td>';
            $html .= '<td>'.$statusBadge.'</td>';
            $html .= '<td>'.$invOps.'</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div>';
    }

    // Payments list table
    $html .= '<h3 style="font-size:1.05rem;margin:18px 0 10px">سوابق دریافتی‌ها و فیش‌های واریزی</h3>';
    if (empty($payments)) {
        $html .= '<p class="muted">هنوز پرداخت یا واریزی‌ای برای این مشتری ثبت نشده است.</p>';
    } else {
        $html .= '<div class="table-wrap"><table><thead><tr>';
        $html .= '<th style="width:95px">تاریخ پرداخت</th><th style="width:110px">مبلغ دریافتی</th><th style="width:90px">روش</th><th>فاکتور مرتبط</th><th style="width:120px">کد رهگیری / بانک</th><th>توضیحات</th>';
        $html .= '</tr></thead><tbody>';
        $payIdx = 0;
        foreach ($payments as $p) {
            $rClass = ($payIdx % 2 === 0) ? 'row-white' : 'row-striped';
            $payIdx++;
            $methodFa = Helpers::statusFa($p['payment_method']);
            $invLink = !empty($p['invoice_number'])
                ? '<a href="?action=invoice_view&amp;id='.$p['invoice_id'].'" style="font-weight:600">'.e($p['invoice_number']).'</a>'
                : '<span class="muted">—</span>';
            $refBank = trim((string)($p['tracking_code'] ?: ''));
            if (!empty($p['bank_name'])) {
                $refBank .= ($refBank !== '' ? ' (' : '') . e($p['bank_name']) . ($refBank !== '' ? ')' : '');
            }

            $html .= '<tr class="'.$rClass.'">';
            $html .= '<td>'.Helpers::faDigits(Helpers::gregorianToJalali($p['payment_date'])).'</td>';
            $html .= '<td style="font-weight:700;color:var(--success)">'.Helpers::faDigits(formatToman($p['amount_toman'])).' <small style="font-weight:normal;color:var(--muted)">تومان</small></td>';
            $html .= '<td><span class="badge" style="background:#f8fafc;border:1px solid var(--border)">'.e($methodFa).'</span></td>';
            $html .= '<td>'.$invLink.'</td>';
            $html .= '<td dir="ltr" style="text-align:right">'.($refBank !== '' ? Helpers::faDigits($refBank) : '<span class="muted">—</span>').'</td>';
            $html .= '<td style="white-space:normal">'.e($p['notes'] ?: '—').'</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div>';
    }

    $html .= '</div>';
    return $html;
}
