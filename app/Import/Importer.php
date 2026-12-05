<?php
declare(strict_types=1);
namespace App\Import;
use PDO;

final class Importer
{
    public static function apply(PDO $pdo, array $sheets, int $userId): int
    {
        $count=0; $pdo->beginTransaction();
        try { foreach($sheets as $sheet=>$rows){ $head=array_map(fn($v)=>mb_strtolower(trim((string)$v),'UTF-8'),array_values($rows[0]??[])); $special=mb_strpos($sheet,'تبلیغ')!==false; $ci=$special?1:0; $ti=$special?0:($sheet==='اشتراک پیامک'?2:1); $di=$special?2:1; $oi=$special?3:2; foreach($rows as $i=>$row){ if($i===0)continue; $vals=array_values($row); $name=trim((string)($vals[$ci]??'')); $title=trim((string)($vals[$ti]??'')); if(!$special)$title=$sheet==='اشتراک پیامک'?'اشتراک پیامک':'اشتراک'; $days=(int)($vals[$di]??0); $order=(int)($vals[$oi]??0); if($name===''||$title===''||$days<1||$order<1)continue; $start=(new \DateTimeImmutable('1899-12-30',new \DateTimeZone('UTC')))->modify('+'.$order.' days')->format('Y-m-d'); $st=$pdo->prepare('SELECT id FROM customers WHERE display_name=? LIMIT 1');$st->execute([$name]);$cid=(int)($st->fetchColumn()?:0);if(!$cid){$st=$pdo->prepare("INSERT INTO customers(kind,display_name,is_active,sms_allowed,created_at) VALUES('company',?,1,0,NOW())");$st->execute([$name]);$cid=(int)$pdo->lastInsertId();} $st=$pdo->prepare('SELECT id FROM service_types WHERE title=? LIMIT 1');$st->execute([$title]);$tid=(int)($st->fetchColumn()?:0);if(!$tid){$st=$pdo->prepare('INSERT INTO service_types(category,title,default_days,is_sellable,created_at) VALUES(?,?,?,0,NOW())');$st->execute([$sheet,$title,$days]);$tid=(int)$pdo->lastInsertId();} $st=$pdo->prepare('SELECT id FROM customer_services WHERE customer_id=? AND service_type_id=? AND start_date=? LIMIT 1');$st->execute([$cid,$tid,$start]);if($st->fetchColumn())continue; $end=(new \DateTimeImmutable($start,new \DateTimeZone('Asia/Tehran')))->modify('+'.$days.' days')->format('Y-m-d');$st=$pdo->prepare("INSERT INTO customer_services(customer_id,service_type_id,order_date,start_date,duration_days,end_date,status,reminder_enabled,created_by,created_at,notes) VALUES(?,?,?,?,?,?,'active',0,?,NOW(),?)");$st->execute([$cid,$tid,$start,$start,$days,$end,$userId,'ورود Excel: '.$sheet]);$count++; }} $pdo->commit(); return $count; } catch(\Throwable $e){$pdo->rollBack();throw $e;}
    }
}
