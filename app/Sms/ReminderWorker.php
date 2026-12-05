<?php
declare(strict_types=1);
namespace App\Sms;

use App\Support\Helpers;
use PDO;

/** Runs only explicitly configured reminders and claims each message before delivery. */
final class ReminderWorker
{
    public static function run(PDO $pdo, array $rules, string $mode, string $footer, ?MelipayamakClient $client, string $sender, string $admin, array $templates = []): int
    {
        if (!in_array($mode, ['preview','test','live'], true)) return 0;
        if ($mode === 'test' && !Helpers::normalizeMobile($admin)) return 0;
        if ($mode !== 'preview' && (!$client || $sender === '')) return 0;

        $custFooter = trim($footer) ?: 'لغو۱۱';
        $today = date('Y-m-d');

        $select = $pdo->prepare("SELECT s.id, s.end_date, s.reminder_enabled, s.reminder_admin_enabled,
                   c.id AS customer_id, c.display_name, c.is_active AS customer_active, c.sms_allowed AS customer_sms_allowed,
                   ct.name AS contact_name, ct.mobile AS contact_mobile, ct.is_active AS contact_active, ct.sms_allowed AS contact_sms_allowed,
                   t.title AS service_title, t.category AS service_category,
                   u.name AS assigned_user_name, u.mobile AS assigned_user_mobile
            FROM customer_services s
            JOIN customers c ON c.id=s.customer_id
            LEFT JOIN contacts ct ON ct.id=COALESCE(s.contact_id, (SELECT csub.id FROM contacts csub WHERE csub.customer_id=c.id AND csub.is_active=1 AND csub.sms_allowed=1 AND csub.mobile IS NOT NULL ORDER BY csub.is_primary DESC, csub.id ASC LIMIT 1))
            JOIN service_types t ON t.id=s.service_type_id
            LEFT JOIN users u ON u.id=c.assigned_user_id
            WHERE s.status IN ('active','pending')
              AND s.start_date <= ?
              AND s.next_id IS NULL
              AND (s.reminder_enabled=1 OR s.reminder_admin_enabled=1)
              AND s.end_date = ?");

        $insert = $pdo->prepare('INSERT IGNORE INTO sms_outbox(service_id,recipient,kind,target_type,message_text,scheduled_at,status,attempts,created_at) VALUES(?,?,?,?,?,NOW(),?,?,NOW())');
        $update = $pdo->prepare('UPDATE sms_outbox SET status=?,provider_id=?,error_message=?,updated_at=NOW() WHERE id=?');

        $count = 0;

        foreach ($rules as $rule) {
            if (!is_array($rule) || !isset($rule['days'])) continue;
            try {
                $days = ReminderConfig::parseDays((string)$rule['days']);
                if (count($days) !== 1) continue;
                $days = $days[0];
            } catch (\InvalidArgumentException $e) { continue; }

            $notifyCustomer = !isset($rule['notify_customer']) || !empty($rule['notify_customer']);
            $notifyStaff = !empty($rule['notify_staff']);

            $targetDate = (new \DateTimeImmutable('today'))->modify('+' . $days . ' days')->format('Y-m-d');
            $select->execute([$today, $targetDate]);
            $services = $select->fetchAll();

            foreach ($services as $r) {
                $isAd = (mb_stripos((string)$r['service_category'], 'تبلیغ') !== false);

                // Select template by timing stage (before vs after expiry)
                if ($days > 0) {
                    $defaultCustTpl = $isAd
                        ? ($templates['ad_before'] ?? $templates['ad'] ?? 'مشتری عزیز، {روز_مانده} روز تا پایان نمایش تبلیغ شما در ۲ کیلو کاغذ باقی مانده است. برای ادامه نمایش بدون وقفه، تبلیغتان را تمدید کنید.')
                        : ($templates['sub_before'] ?? $templates['sub'] ?? 'مشتری عزیز، {روز_مانده} روز تا پایان اشتراک شما در ۲ کیلو کاغذ باقی مانده است. برای حفظ امکانات صفحه شرکتتان، اشتراکتان را تمدید کنید.');
                    $serviceStaffTemplate = $templates['staff_before'] ?? $templates['staff'] ?? 'همکار گرامی، {روز_مانده} روز دیگر خدمت {خدمت} مربوط به مشتری «{مشتری}» منقضی می‌شود. لطفاً جهت پیگیری تمدید اقدام فرمایید.';
                } else {
                    $defaultCustTpl = $isAd
                        ? ($templates['ad_after'] ?? $templates['ad'] ?? 'مشتری عزیز، دوره نمایش تبلیغ شما در ۲ کیلو کاغذ به پایان رسید. برای نمایش دوباره، تبلیغتان را تمدید کنید.')
                        : ($templates['sub_after'] ?? $templates['sub'] ?? 'مشتری عزیز، اشتراک شما در ۲ کیلو کاغذ به پایان رسید و صفحه شرکتتان به حالت پایه برگشت. برای فعالسازی دوباره امکانات، اشتراکتان را تمدید کنید.');
                    $serviceStaffTemplate = $templates['staff_after'] ?? $templates['staff'] ?? 'همکار گرامی، خدمت {خدمت} مربوط به مشتری «{مشتری}» به پایان رسید و منقضی شد. لطفاً وضعیت تمدید را پیگیری نمایید.';
                }

                $serviceCustomerTemplate = !empty($rule['template']) ? $rule['template'] : $defaultCustTpl;

                $renderValues = [
                    'customer' => (string)$r['display_name'],
                    'contact' => (string)($r['contact_name'] ?? ''),
                    'service' => (string)$r['service_title'],
                    'category' => (string)$r['service_category'],
                    'staff' => (string)($r['assigned_user_name'] ?? 'مدیریت'),
                    'end_date' => (string)$r['end_date'],
                    'days' => $days
                ];

                // 1. Send to Customer (Always ensure 'لغو۱۱' footer)
                if ($notifyCustomer && (int)$r['reminder_enabled'] === 1 && (int)$r['customer_active'] === 1 && (int)$r['customer_sms_allowed'] === 1 && (int)($r['contact_active'] ?? 0) === 1 && (int)($r['contact_sms_allowed'] ?? 0) === 1) {
                    $custMobile = Helpers::normalizeMobile((string)($r['contact_mobile'] ?? ''));
                    if ($custMobile) {
                        $recipient = $mode === 'test' ? Helpers::normalizeMobile($admin) : $custMobile;
                        $kind = 'rem_cust_' . str_replace('-','',$r['end_date']) . '_' . $days;
                        $body = ReminderConfig::render($serviceCustomerTemplate, $renderValues, $custFooter);

                        $insert->execute([(int)$r['id'], $recipient, $kind, 'customer', $body, $mode === 'preview' ? 'preview' : 'processing', $mode === 'preview' ? 0 : 1]);
                        if ($insert->rowCount()) {
                            $outboxId = (int)$pdo->lastInsertId();
                            ++$count;
                            if ($mode !== 'preview') {
                                try {
                                    $result = $client->send($recipient, $sender, $body);
                                    $update->execute([$result['ok'] ? 'accepted' : 'failed', $result['value'] ?? null, $result['ok'] ? null : ($result['message'] ?? 'خطای ارسال'), $outboxId]);
                                } catch (\Throwable $e) {
                                    $update->execute(['unknown', null, 'نتیجه ارسال نامشخص است.', $outboxId]);
                                }
                            }
                        }
                    }
                }

                // 2. Send to Staff / Admin
                if ($notifyStaff && (int)$r['reminder_admin_enabled'] === 1) {
                    $staffMobile = Helpers::normalizeMobile((string)($r['assigned_user_mobile'] ?? '')) ?: Helpers::normalizeMobile($admin);
                    if ($staffMobile) {
                        $recipient = $mode === 'test' ? Helpers::normalizeMobile($admin) : $staffMobile;
                        $kind = 'rem_stf_' . str_replace('-','',$r['end_date']) . '_' . $days;
                        $body = ReminderConfig::render($serviceStaffTemplate, $renderValues, '');

                        $insert->execute([(int)$r['id'], $recipient, $kind, 'staff', $body, $mode === 'preview' ? 'preview' : 'processing', $mode === 'preview' ? 0 : 1]);
                        if ($insert->rowCount()) {
                            $outboxId = (int)$pdo->lastInsertId();
                            ++$count;
                            if ($mode !== 'preview') {
                                try {
                                    $result = $client->send($recipient, $sender, $body);
                                    $update->execute([$result['ok'] ? 'accepted' : 'failed', $result['value'] ?? null, $result['ok'] ? null : ($result['message'] ?? 'خطای ارسال'), $outboxId]);
                                } catch (\Throwable $e) {
                                    $update->execute(['unknown', null, 'نتیجه ارسال نامشخص است.', $outboxId]);
                                }
                            }
                        }
                    }
                }
            }
        }

        return $count;
    }

    public static function runMilestones(PDO $pdo, string $mode, string $footer, ?MelipayamakClient $client, string $sender, string $admin): int
    {
        if (!in_array($mode, ['preview','test','live'], true)) return 0;
        if ($mode === 'test' && !Helpers::normalizeMobile($admin)) return 0;
        if ($mode !== 'preview' && (!$client || $sender === '')) return 0;

        $custFooter = trim($footer) ?: 'لغو۱۱';

        try {
            $st = $pdo->prepare("SELECT m.id AS milestone_id, m.step_number, m.title AS milestone_title, m.amount_toman, m.due_date,
                    inv.id AS invoice_id, inv.invoice_number,
                    c.id AS customer_id, c.display_name, c.sms_allowed AS customer_sms_allowed,
                    ct.mobile AS contact_mobile, ct.name AS contact_name
                FROM invoice_milestones m
                JOIN invoices inv ON inv.id=m.invoice_id
                JOIN customers c ON c.id=inv.customer_id
                LEFT JOIN contacts ct ON ct.id = (
                    SELECT csub.id FROM contacts csub 
                    WHERE csub.customer_id=c.id AND csub.is_active=1 AND csub.sms_allowed=1 AND csub.mobile IS NOT NULL 
                    ORDER BY csub.is_primary DESC, csub.id ASC LIMIT 1
                )
                WHERE m.status='pending'
                  AND m.reminder_sent=0
                  AND m.due_date <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)
                  AND inv.status IN ('unpaid','partial')");
            $st->execute();
            $milestones = $st->fetchAll();
        } catch (\Throwable $e) {
            return 0;
        }

        $count = 0;
        $insert = $pdo->prepare('INSERT IGNORE INTO sms_outbox(service_id,recipient,kind,target_type,message_text,scheduled_at,status,attempts,created_at) VALUES(NULL,?,?,?,?,NOW(),?,?,NOW())');
        $update = $pdo->prepare('UPDATE sms_outbox SET status=?,provider_id=?,error_message=?,updated_at=NOW() WHERE id=?');
        $markSent = $pdo->prepare('UPDATE invoice_milestones SET reminder_sent=1 WHERE id=?');

        foreach ($milestones as $m) {
            $mobile = Helpers::normalizeMobile($m['contact_mobile'] ?? '');
            if (!$mobile || empty($m['customer_sms_allowed'])) continue;

            $recipient = ($mode === 'test') ? (Helpers::normalizeMobile($admin) ?? $mobile) : $mobile;
            $amountFa = Helpers::faDigits(number_format((float)$m['amount_toman'], 0, '.', ','));
            $dueFa = Helpers::faDigits(Helpers::gregorianToJalali($m['due_date']));
            $body = "مشتری گرامی «{$m['display_name']}»، سررسید مرحله {$m['step_number']} فاکتور {$m['invoice_number']} به مبلغ {$amountFa} تومان در تاریخ {$dueFa} است.\n{$custFooter}";
            $kind = 'milestone_' . $m['milestone_id'];

            $insert->execute([$recipient, $kind, 'customer', $body, $mode === 'preview' ? 'preview' : 'processing', $mode === 'preview' ? 0 : 1]);
            if ($insert->rowCount()) {
                $outboxId = (int)$pdo->lastInsertId();
                ++$count;
                if ($mode !== 'preview') {
                    try {
                        $result = $client->send($recipient, $sender, $body);
                        $update->execute([$result['ok'] ? 'accepted' : 'failed', $result['value'] ?? null, $result['ok'] ? null : ($result['message'] ?? 'خطای ارسال'), $outboxId]);
                    } catch (\Throwable $e) {
                        $update->execute(['unknown', null, 'نتیجه ارسال نامشخص است.', $outboxId]);
                    }
                }
                $markSent->execute([(int)$m['milestone_id']]);
            }
        }

        return $count;
    }
}
