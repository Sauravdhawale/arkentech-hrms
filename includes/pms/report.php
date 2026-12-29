<?php
declare(strict_types=1);
// A report is a private monthly snapshot. Keep the workbook's own denominators,
// team totals, rounded ratings and unavailable values. Never execute formulas.
const PMS_TEAMS=[
    'dba'=>'DBA', 'marketing'=>'Marketing', 'web'=>'Web Developer',
    'tele'=>'Telemarketing', 'cd'=>'Operations / CD', 'delivery'=>'Delivery',
    'qa'=>'Quality Analyst', 'mis'=>'MIS / Email Marketing', 'management'=>'Management'
];
const PMS_METHODS=[
    'dba'=>'Productivity points compared with the team benchmark. Database KPIs are reported separately.',
    'qa'=>'DRO and QA counts are compared with the highest counts in each activity. Only activities with work contribute to the employee’s productivity.',
    'mis'=>'Leads packaged divided by allocation. Packaging above 100% is capped for the individual score.',
    'delivery'=>'Accepted leads divided by delivered leads. The workbook may use acceptance alone when attendance is unavailable.',
    'cd'=>'The November targets are 150 pre-QA and 120 qualified per present day. Qualified output equals pre-QA minus disqualified. The team score uses pooled output and attendance.',
    'tele'=>'Qualified leads divided by total leads. Half days count toward attendance.',
    'web'=>'Completed tasks or POCs compared with the highest count for the month.',
    'marketing'=>'Task count compared with the team maximum. The work summary describes what was delivered.',
    'management'=>'The assigned team score and the manager’s own attendance normally carry equal weight. This group is separate from staff totals.'
];
function pms_key(string $s):string {
    return strtolower(preg_replace('/[^A-Za-z0-9]/','',$s));
}
function pms_team(string $name):?string {
    return match(pms_key($name)){
        'overview'=>'overview','dba'=>'dba','marketing'=>'marketing','webdeveloper','webdevelopment'=>'web',
        'telemarketing','telecalling'=>'tele','operationscd','cd','cdteam','operations'=>'cd',
        'delivery'=>'delivery','qa','qualityanalyst','qualityanalystteam'=>'qa',
        'misemail','emailmarketing','misemailmarketing'=>'mis','management'=>'management',default=>null
    };
}
function pms_month(string $value):string {
    if(!preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D',$value))throw new InvalidArgumentException('Choose a valid reporting month.');
    return $value;
}
function pms_period(string $month):string {
    return (new DateTimeImmutable(pms_month($month).'-01'))->format('F Y');
}
function pms_value($value,float $max=100):?float {
    if($value===null||in_array(strtolower(trim((string)$value)),['','-','—','n.a.','n/a','na','n.a','–','#n/a'],true))return null;
    $v=trim((string)$value);
    $pct=str_ends_with($v,'%');
    if($pct)$v=substr($v,0,-1);
    if(!is_numeric($v)||!is_finite((float)$v))throw new InvalidArgumentException('A numeric result is invalid. Recalculate the workbook in Excel and save it before importing.');
    $n=(float)$v/($pct?100:1);
    if($n<0||$n>$max+0.00000001)throw new InvalidArgumentException('A value exceeds its scale. Check the attendance, score and rating columns.');
    return $n;
}
function pms_average(array $values):?float {
    $valid=array_filter($values,fn($x)=>$x!==null);
    return $valid?array_sum($valid)/count($valid):null;
}
function pms_index(array $row):array {
    $result=[];
    foreach($row as $k=>$value)if(trim((string)$value)!=='')$result[pms_key((string)$value)]=$k;
    return $result;
}
function pms_col(array $map,string $options,bool $optional=false):?string {
    foreach(explode('|',$options) as $key)if(isset($map[$key]))return (string)$map[$key];
    if($optional)return null;
    throw new InvalidArgumentException('A required column is missing ('.explode('|',$options)[0].'). Use the monthly Final Report format.');
}
function pms_xlsx(string $file):array {
    if(!class_exists('ZipArchive')||!function_exists('simplexml_load_string'))throw new InvalidArgumentException('Excel import needs ZIP and SimpleXML. You can paste a report copy below.');
    $zip=new ZipArchive();
    if($zip->open($file,ZipArchive::RDONLY)!==true)throw new InvalidArgumentException('Choose a valid Excel workbook (.xlsx).');
    try {
        $remaining=28*1024*1024;
        $xml=function(string $path)use($zip,&$remaining){
            $stat=$zip->statName($path);
            if(!$stat||$stat['size']>6*1024*1024||($remaining-=$stat['size'])<0)throw new InvalidArgumentException('A report sheet is missing or too large.');
            $src=$zip->getFromName($path);
            if($src===false||stripos($src,'<!DOCTYPE')!==false||str_contains($src,chr(0)))throw new InvalidArgumentException('Unsupported XML in workbook.');
            $old=libxml_use_internal_errors(true);
            try{
                $doc=simplexml_load_string($src,'SimpleXMLElement',LIBXML_NONET);
                if($doc===false)throw new InvalidArgumentException('Unable to read the workbook XML.');
                return $doc;
            }finally{libxml_clear_errors();libxml_use_internal_errors($old);}
        };
        $strings=[];
        $text=function($node){
            $s='';foreach($node->xpath('.//*[local-name()="t"]') as $part)$s.=(string)$part;
            return trim($s);
        };
        if($zip->locateName('xl/sharedStrings.xml')!==false)foreach($xml('xl/sharedStrings.xml')->xpath('./*[local-name()="si"]') as $si)$strings[]=$text($si);
        $paths=[];
        foreach($xml('xl/_rels/workbook.xml.rels')->xpath('./*[local-name()="Relationship"]') as $rel){
            if((string)$rel['TargetMode']==='External')continue;
            $path=(string)$rel['Target'];
            $paths[(string)$rel['Id']]=str_starts_with($path,'/xl/')?substr($path,1):'xl/'.$path;
        }
        $tables=[];
        foreach($xml('xl/workbook.xml')->xpath('./*[local-name()="sheets"]/*[local-name()="sheet"]') as $sheet){
            $key=pms_team((string)$sheet['name']);
            if(!$key)continue;
            if(isset($tables[$key]))throw new InvalidArgumentException('A team worksheet appears twice.');
            $id=(string)$sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id;
            $path=$paths[$id]??'';
            if(!preg_match('~^xl/worksheets/[A-Za-z0-9_-]+\.xml$~D',$path))throw new InvalidArgumentException('A worksheet has an unsupported location.');
            $rows=[];$refs=[];
            foreach($xml($path)->xpath('./*[local-name()="sheetData"]/*[local-name()="row"]') as $row){
                foreach($row->xpath('./*[local-name()="c"]') as $cell){
                    $nodes=$cell->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                    if(!preg_match('/^([A-Z])([1-9]\d*)$/D',(string)$cell['r'],$m))continue;
                    $col=$m[1];$num=(int)$m[2];
                    if($num>3000)continue;
                    $v=trim((string)$nodes->v);
                    if(isset($nodes->f)){
                        if(!isset($nodes->v))throw new InvalidArgumentException('A formula has no saved result. Recalculate and save in Excel, then upload again.');
                        // Save only reference row numbers for a reviewer. Never store executable formula text.
                        if(preg_match_all('/(?<![!:$A-Z])\$?[A-Z]{1,2}([1-9]\d*)\b/i',(string)$nodes->f,$matches)){
                            $other=array_diff(array_unique(array_map('intval',$matches[1])),[$num]);
                            if($other)$refs[$num][$col]=array_values($other);
                        }
                    }
                    if((string)$cell['t']==='s')$v=$strings[(int)$v]??'';
                    if((string)$cell['t']==='inlineStr')$v=$text($cell);
                    if($v!=='')$rows[$num][$col]=$v;
                }
            }
            $tables[$key]=['rows'=>$rows,'refs'=>$refs];
        }
        return ['format'=>'peopleflow-month-v1','tables'=>$tables];
    }finally{$zip->close();}
}
function pms_bounds(array $book):void {
    if(($book['format']??null)!=='peopleflow-month-v1'||!is_array($book['tables']??null)||!isset($book['tables']['overview']))throw new InvalidArgumentException('Choose the combined monthly report with an Overview sheet.');
    foreach($book['tables'] as $team=>$table){
        if(!isset(PMS_TEAMS[$team])&&$team!=='overview')throw new InvalidArgumentException('Unknown report team.');
        if(!is_array($table['rows']??null)||count($table['rows'])>3000||!is_array($table['refs']??null))throw new InvalidArgumentException('Invalid report table.');
        foreach($table['rows'] as $num=>$row){
            if(!is_int($num)||$num<1||$num>3000||!is_array($row)||count($row)>26)throw new InvalidArgumentException('Invalid report row.');
            foreach($row as $k=>$v)if(!preg_match('/^[A-Z]$/D',(string)$k)||!is_string($v)||strlen($v)>4096||str_contains($v,chr(0)))throw new InvalidArgumentException('Invalid or oversized cell.');
        }
        foreach($table['refs'] as $row){
            if(!is_array($row))throw new InvalidArgumentException('Invalid reference data.');
            foreach($row as $numbers){
                if(!is_array($numbers))throw new InvalidArgumentException('Invalid references.');
                foreach($numbers as $n)if(!is_int($n)||$n<1)throw new InvalidArgumentException('Invalid reference row.');
            }
        }
    }
}
function pms_header(array $rows,string $key):array {
    foreach(array_slice($rows,0,12,true) as $n=>$r){
        $idx=pms_index($r);
        if(isset($idx['attendance'])&&($key==='overview'?isset($idx['staff']):isset($idx['workingdays'])))return [$n,$idx,$r];
    }
    throw new InvalidArgumentException('Missing column headers on '.(PMS_TEAMS[$key]??'Overview').'.');
}
function pms_metrics(array $row,array $map,string $key):array {
    $prod=match($key){
        'mis'=>'packaging|packaged','delivery'=>'acceptance|delivery','cd','tele'=>'qualified',
        'web'=>'productivity|pocproductivity','qa','marketing'=>'workproductivity|productivity',
        'management'=>'teamscore|teamperformance5',default=>'productivity'
    };
    $rating=pms_value($row[pms_col($map,'rating5|finalrating5')]??null,5);
    $overall=pms_col($map,'overallscore',true);
    if(!$overall&&$key!=='management')throw new InvalidArgumentException('Missing overall score column.');
    $productivity=pms_value($row[pms_col($map,$prod)]??null);
    if($key==='management'&&isset($map['teamperformance5'])&&!isset($map['teamscore'])&&$productivity!==null)$productivity/=5;
    return ['attendance'=>pms_value($row[pms_col($map,'attendance')]??null,1),
            'productivity'=>$productivity,
            'score'=>$overall?pms_value($row[$overall]??null,1):($rating===null?null:$rating/5),'rating'=>$rating];
}
function pms_people(array $tab,string $team,?int $expected):array {
    [$line,$map,$head]=pms_header($tab['rows'],$team);
    $who=pms_col($map,'employee|agentname|deliveryagent|name');
    $work=pms_col($map,'workingdays');$present=pms_col($map,'presentdays');
    $people=[];$totals=[];$summary=null;$kpis=[];$kpiHead=[];
    foreach($tab['rows'] as $n=>$row){
        if($n<=$line)continue;
        $label=trim($row[$who]??'');
        $first=trim((string)reset($row));
        if($team==='dba'&&pms_key($first)==='kpi'){$kpiHead=$row;continue;}
        if($kpiHead){
            if(!str_contains(strtolower($first),'total'))$kpis[]=pms_fields($kpiHead,$row);
            continue;
        }
        if(preg_match('/^(?:team |available |management )?(?:total|average)\b/i',$first)){
            if(!$totals){$totals=pms_fields($head,$row,[$who]);$summary=pms_metrics($row,$map,$team);}
            continue;
        }
        if($label===''||$totals)continue;
        $m=pms_metrics($row,$map,$team);
        $p=pms_value($row[$present]??null,31);$w=pms_value($row[$work]??null,31);
        $notes=[];
        $ref=$tab['refs'][$n][$map['overallscore']??'']??[];
        if($ref&&$team!=='management')$notes[]='Overall score references row '.implode(', ',$ref).' instead of row '.$n.'. Check the workbook.';
        if($m['score']===null||$m['rating']===null)$notes[]='No complete score and rating in the report.';
        if($m['attendance']===null)$notes[]='Attendance unavailable in the report.';
        if($p!==null&&$w!==null&&$w>0&&$m['attendance']!==null&&abs($m['attendance']-$p/$w)>0.0001)$notes[]='Attendance differs from present days divided by working days.';
        $people[]=$m+['name'=>$label,'present'=>$p,'working'=>$w,'row'=>$n,'issues'=>$notes,'team'=>$team,
            'role'=>$row[$map['role']??'']??'','unit'=>$row[$map['team']??'']??'','shift'=>$row[$map['shift']??'']??'',
            'fields'=>pms_fields($head,$row,[$who,$map['overallscore']??'',$map['attendance']??'',$map['rating5']??'',$map['finalrating5']??'',$map['starrating']??''])];
    }
    if($expected!==null&&count($people)!==$expected)throw new InvalidArgumentException(PMS_TEAMS[$team].' staff count does not match the Overview.');
    if($team==='management'&&!$summary)foreach(['attendance','productivity','score','rating'] as $metric)$summary[$metric]=pms_average(array_column($people,$metric));
    return ['people'=>$people,'totals'=>$totals,'summary'=>$summary,'kpis'=>$kpis];
}
function pms_fields(array $head,array $row,array $skip=[]):array {
    $out=[];
    foreach($head as $k=>$name){
        if(in_array($k,$skip,true)||!trim($name))continue;
        $v=trim($row[$k]??'');
        if($v===''||in_array(strtolower($v),['n.a.','n/a','-'],true))$v='—';
        elseif(is_numeric($v)&&(str_contains($name,'%')||pms_key($name)==='weightage'))$v=number_format(((float)$v)*100,2).'%';
        elseif(is_numeric($v))$v=rtrim(rtrim(number_format((float)$v,2),'0'),'.');
        $out[trim($name)]=$v;
    }
    return $out;
}
function pms_report(array $book):array {
    pms_bounds($book);
    $sheets=$book['tables'];$overview=$sheets['overview']['rows'];
    [$line,$map]=pms_header($overview,'overview');
    $title=implode(' ',array_map(fn($row)=>implode(' ',$row),array_filter($overview,fn($n)=>$n<$line,ARRAY_FILTER_USE_KEY)));
    if(!preg_match('/\b(January|February|March|April|May|June|July|August|September|October|November|December)\s+(20\d\d)\b/i',$title,$m))throw new InvalidArgumentException('Put the reporting month and year in the Overview title, for example November 2026.');
    $month=(new DateTimeImmutable('1 '.$m[1].' '.$m[2]))->format('Y-m');
    $teams=[];$summary=null;$people=[];$warnings=0;
    foreach($overview as $n=>$row){
        if($n<=$line)continue;
        $label=$row[$map['team']??'']??'';
        if(!$label)continue;
        $count=pms_value($row[$map['staff']]??null,3000);
        if($count===null||floor($count)!==$count)throw new InvalidArgumentException('Overview needs whole staff counts. Recalculate in Excel and save first.');
        $metrics=pms_metrics($row,$map,'overview')+['staff'=>(int)$count];
        if(str_starts_with(pms_key($label),'allteams')){$summary=$metrics;break;}
        $id=pms_team($label);
        if(!$id||$id==='overview'||$id==='management'||isset($teams[$id])||!isset($sheets[$id]))throw new InvalidArgumentException('Check the Overview and team sheets. Each team needs one matching sheet.');
        $detail=pms_people($sheets[$id],$id,(int)$count);
        $teams[$id]=$metrics+['name'=>PMS_TEAMS[$id],'status'=>$row[$map['status']??'']??'','totals'=>$detail['totals'],'kpis'=>$detail['kpis']];
        $people=array_merge($people,$detail['people']);
    }
    if(!$teams||!$summary||!$summary['staff']||$summary['staff']!==count($people))throw new InvalidArgumentException('Check staff counts against All Teams Summary on the Overview sheet.');
    if($summary['score']===null||$summary['rating']===null)throw new InvalidArgumentException('Save the calculated team scores and ratings in Excel first.');
    $management=isset($sheets['management'])?pms_people($sheets['management'],'management',null):['people'=>[],'summary'=>null];
    foreach(array_merge($people,$management['people']) as $person)if($person['issues'])$warnings++;
    return compact('month','summary','teams','people','management','warnings');
}
