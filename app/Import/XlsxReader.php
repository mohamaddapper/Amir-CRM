<?php
declare(strict_types=1);
namespace App\Import;

final class XlsxReader
{
    public static function read(string $file): array
    {
        if (!class_exists('ZipArchive')) throw new \RuntimeException('افزونهٔ ZipArchive روی PHP فعال نیست.');
        $zip=new \ZipArchive(); if($zip->open($file)!==true)throw new \RuntimeException('فایل Excel قابل خواندن نیست.');
        $shared=[]; $ss=(string)$zip->getFromName('xl/sharedStrings.xml'); if($ss!==''){preg_match_all('/<si\b[^>]*>(.*?)<\/si>/s',$ss,$ms);foreach($ms[1]??[] as $part){preg_match_all('/<t\b[^>]*>(.*?)<\/t>/s',$part,$ts);$shared[]=html_entity_decode(strip_tags(implode('',$ts[1]??[])),ENT_QUOTES|ENT_XML1,'UTF-8');}}
        $wb=(string)$zip->getFromName('xl/workbook.xml'); $rels=(string)$zip->getFromName('xl/_rels/workbook.xml.rels'); $map=[];preg_match_all('/<Relationship\b[^>]*Id="([^"]+)"[^>]*Target="([^"]+)"/',$rels,$rm,PREG_SET_ORDER);foreach($rm as $m)$map[$m[1]]=$m[2];$out=[];preg_match_all('/<sheet\b[^>]*name="([^"]+)"[^>]*r:id="([^"]+)"[^>]*\/>/',$wb,$sm,PREG_SET_ORDER);foreach($sm as $sheet){$name=html_entity_decode($sheet[1],ENT_QUOTES|ENT_XML1,'UTF-8');$target=$map[$sheet[2]]??'';if($target==='')continue;$target=ltrim(str_replace('\\','/',$target),'/');if(strpos($target,'xl/')!==0)$target='xl/'.$target;$xml=(string)$zip->getFromName($target);$rows=[];preg_match_all('/<row\b[^>]*>(.*?)<\/row>/s',$xml,$rr);foreach($rr[1]??[] as $row){$cells=[];preg_match_all('/<c\b([^>]*)>(.*?)<\/c>/s',$row,$cc,PREG_SET_ORDER);foreach($cc as $c){$attrs=$c[1];$body=$c[2];preg_match('/\br="([A-Z]+)\d+"/',$attrs,$ref);$col=0;foreach(str_split($ref[1]??'A') as $ch)$col=$col*26+ord($ch)-64;$col--;preg_match('/<v\b[^>]*>(.*?)<\/v>/s',$body,$vv);$v=html_entity_decode((string)($vv[1]??''),ENT_QUOTES|ENT_XML1,'UTF-8');if(strpos($attrs,'t="s"')!==false)$v=$shared[(int)$v]??'';$cells[$col]=$v;} $rows[]=$cells;}$out[$name]=$rows;}
        $zip->close(); return $out;
    }
}
