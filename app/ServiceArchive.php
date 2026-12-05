<?php
declare(strict_types=1);

if (in_array($action, ['service_archive','service_restore'], true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('روش درخواست معتبر نیست.'); }
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare('SELECT status,end_date FROM customer_services WHERE id=? FOR UPDATE');
        $statement->execute([$id]);
        $service = $statement->fetch();
        if (!$service) throw new RuntimeException('خدمت پیدا نشد.');
        $key = 'service_archive_'.$id;
        if ($action === 'service_archive') {
            if (!in_array($service['status'], ['active','pending'], true) || $service['end_date'] >= date('Y-m-d')) throw new RuntimeException('فقط خدمات منقضی قابل بایگانی هستند.');
            $statement = $pdo->prepare('INSERT INTO app_settings(setting_key,setting_value,is_secret,updated_at) VALUES(?,?,0,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()');
            $statement->execute([$key,$service['status']]);
            $pdo->prepare("UPDATE customer_services SET status='archived' WHERE id=?")->execute([$id]);
        } else {
            if ($service['status'] !== 'archived') throw new RuntimeException('این خدمت بایگانی نشده است.');
            $statement = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key=?');
            $statement->execute([$key]);
            $previous = $statement->fetchColumn();
            if (!in_array($previous, ['active','pending'], true)) throw new RuntimeException('وضعیت پیشین خدمت موجود نیست؛ بازیابی خودکار امکان‌پذیر نیست.');
            $pdo->prepare('UPDATE customer_services SET status=? WHERE id=?')->execute([$previous,$id]);
            $pdo->prepare('DELETE FROM app_settings WHERE setting_key=?')->execute([$key]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        showErrorPage('خطای عملیات بایگانی', $error->getMessage(), '?action=services', 422);
    }
    header('Location: ?action=services'.($action === 'service_restore' ? '&archive=1' : '')); exit;
}
