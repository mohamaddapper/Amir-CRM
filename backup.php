<?php
declare(strict_types=1);
require __DIR__.'/vendor/autoload.php';
use App\Support\Env; use App\Support\Database;
$env=Env::load(__DIR__.'/.env'); if(!$env) exit("not installed\n");
$pdo=Database::connect(['host'=>$env['DB_HOST']??'localhost','database'=>$env['DB_DATABASE']??'','username'=>$env['DB_USERNAME']??'','password'=>$env['DB_PASSWORD']??'']);
$dir=__DIR__.'/storage/private/backups'; if(!is_dir($dir))mkdir($dir,0700,true); $file=$dir.'/backup-'.date('Ymd-His').'.sql'; $fh=fopen($file,'wb');
foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table){$row=$pdo->query('SHOW CREATE TABLE `'.str_replace('`','``',$table).'`')->fetch(PDO::FETCH_ASSOC);fwrite($fh,"DROP TABLE IF EXISTS `{$table}`;\n".$row['Create Table'].";\n");$st=$pdo->query('SELECT * FROM `'.str_replace('`','``',$table).'`');while($r=$st->fetch(PDO::FETCH_ASSOC)){ $vals=[];foreach($r as $v)$vals[]=$v===null?'NULL':$pdo->quote((string)$v);fwrite($fh,'INSERT INTO `'.$table.'` (`'.implode('`,`',array_keys($r)).'`) VALUES ('.implode(',',$vals).');'."\n");}}
fclose($fh); foreach(glob($dir.'/backup-*.sql') as $old)if(filemtime($old)<time()-30*86400)@unlink($old); echo $file."\n";
