<?php
declare(strict_types=1);
namespace App\Sms;

final class MelipayamakClient
{
    private const ENDPOINT = 'https://rest.payamak-panel.com/api/SendSMS/';

    public function __construct(private string $username, private string $password, private int $timeout = 15) {}

    /** @return array{ok:bool,status:int,value:?string,ret_status:?int,message:string,raw:?string} */
    public function getCredit(): array
    {
        return $this->request('GetCredit', [
            'UserName' => $this->username,
            'PassWord' => $this->password,
        ]);
    }

    /** @return array{ok:bool,status:int,value:?string,ret_status:?int,message:string,raw:?string} */
    public function send(string $to, string $from, string $text): array
    {
        return $this->request('SendSMS', [
            'username' => $this->username,
            'password' => $this->password,
            'to' => $to,
            'from' => $from,
            'text' => $text,
            'isFlash' => 'false',
        ]);
    }

    /** @return array{ok:bool,status:int,value:?string,ret_status:?int,message:string,raw:?string} */
    public function sendByPattern(string $to, string $text, int $bodyId): array
    {
        return $this->request('BaseServiceNumber', [
            'username' => $this->username,
            'password' => $this->password,
            'to' => $to,
            'text' => $text,
            'bodyId' => (string)$bodyId,
        ]);
    }

    /** @return array{ok:bool,status:int,value:?string,ret_status:?int,message:string,raw:?string} */
    public function getDelivery(string $recId): array
    {
        return $this->request('GetDeliveries2', [
            'UserName' => $this->username,
            'PassWord' => $this->password,
            'recID' => $recId,
        ]);
    }

    private function request(string $operation, array $fields): array
    {
        $ch = curl_init(self::ENDPOINT . $operation);
        if ($ch === false) return ['ok'=>false,'status'=>0,'value'=>null,'ret_status'=>null,'message'=>'ساخت اتصال cURL ناموفق بود.','raw'=>null];
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields, '', '&', PHP_QUERY_RFC3986),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded; charset=UTF-8'],
        ]);
        $raw = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false) return ['ok'=>false,'status'=>$status,'value'=>null,'ret_status'=>null,'message'=>'ارتباط با سرویس پیامک برقرار نشد: '.$error,'raw'=>null];
        $decoded = json_decode((string)$raw, true);
        $value = is_array($decoded) ? ($decoded['Value'] ?? $decoded['value'] ?? null) : null;
        $ret = is_array($decoded) ? ($decoded['RetStatus'] ?? $decoded['retStatus'] ?? null) : null;
        $ok = $status >= 200 && $status < 300 && ($ret === null || (int)$ret === 1 || (string)$ret === '1');
        return ['ok'=>$ok,'status'=>$status,'value'=>$value===null?null:(string)$value,'ret_status'=>$ret===null?null:(int)$ret,'message'=>$ok?'پاسخ سرویس دریافت شد.':'سرویس پیامک پاسخ موفق برنگرداند.','raw'=>is_string($raw)?substr($raw,0,1000):null];
    }
}
