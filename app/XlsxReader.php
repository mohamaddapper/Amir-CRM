<?php
declare(strict_types=1);
namespace App\Import;

final class XlsxReader
{
    public static function read(string $file): array
    {
        if (!class_exists('ZipArchive')) throw new \RuntimeException('افزونهٔ ZipArchive روی PHP فعال نیست.');
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) throw new \RuntimeException('فایل Excel قابل خواندن نیست.');
        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml) {
            $sx = simplexml_load_string($sharedXml);
            if ($sx) foreach ($sx->si as $si) { $v=''; foreach ($si->t as $t) $v.=(string)$t; foreach ($si->r as $r) $v.=(string)$r->t; $shared[]=$v; }
        }
        $workbook = simplexml_load_string((string)$zip->getFromName('xl/workbook.xml'));
        $rels = simplexml_load_string((string)$zip->getFromName('xl/_rels/workbook.xml.rels'));
        $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main'; $rns='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $out=[];
        if (!$workbook || !$rels) return [];
        $relMap=[]; foreach($rels->Relationship as $rel) $relMap[(string)$rel['Id']]=(string)$rel['Target'];
        foreach($workbook->children($ns)->sheets->sheet as $sheet){
            $name=(string)$sheet['name']; $rid=(string)$sheet->attributes($rns)['id']; $target=$relMap[$rid]??''; if(!$target)continue; $target=ltrim(str_replace('\\','/',$target),'/'); if(strpos($target,'xl/')!==0)$target='xl/'.$target;
            $xml=$zip->getFromName($target); if(!$xml)continue; $sx=simplexml_load_string($xml); if(!$sx)continue; $rows=[];
            foreach($sx->sheetData->row as $row){$cells=[]; foreach($row->c as $c){$ref=(string)$c['r']; preg_match('/([A-Z]+)/',$ref,$m); $col=0; foreach(str_split($m[1]??'A') as $ch)$col=$col*26+(ord($ch)-64); $col--; $v=(string)$c->v; if((string)$c['t']==='s')$v=$shared[(int)$v]??''; $cells[$col]=$v;} $rows[]=$cells;}
            $out[$name]=$rows;
        }
        $zip->close(); return $out;
    }
}
