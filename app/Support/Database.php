<?php
declare(strict_types=1);
namespace App\Support;
use PDO;
final class Database { private static ?PDO $pdo=null; public static function connect(array $c): PDO { if(self::$pdo)return self::$pdo; $dsn="mysql:host={$c['host']};dbname={$c['database']};charset=utf8mb4"; return self::$pdo=new PDO($dsn,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>true]); } }
