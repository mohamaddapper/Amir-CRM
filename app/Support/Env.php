<?php
declare(strict_types=1);
namespace App\Support;
final class Env {
 public static function load(string $file): array { $out=[]; if(!is_file($file)) return $out; foreach(file($file,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line){$line=trim($line); if($line===''||str_starts_with($line,'#')||!str_contains($line,'='))continue; [$k,$v]=explode('=',$line,2); $v=trim($v); if(strlen($v)>=2 && (($v[0]==='"'&&substr($v,-1)==='"')||($v[0]==="'"&&substr($v,-1)==="'")))$v=substr($v,1,-1); $out[trim($k)]=$v;} return $out; }
}
