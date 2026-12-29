<?php
if(!isset($pdo,$user)||($user['role']??null)!=='super_admin'){http_response_code(403);exit;}
header('Cache-Control: private, no-store');
require_once __DIR__.'/report.php';

function pms_record(PDO $db,string $month,bool $lock=false):?array {
    $q=$db->prepare("SELECT id,version,title,data,updated_at FROM hr_records WHERE module='pms_month' AND title=? AND status='Draft' ORDER BY id DESC LIMIT 1".($lock?' FOR UPDATE':''));
    $q->execute([$month]);
    return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function pms_url(array $params=[]):string {
    return '?'.http_build_query(['page'=>'pms']+$params);
}
function pms_redirect(string $month,string $message,string $anchor=''):void {
    $_SESSION['pms_notice']=$message;
    header('Location: '.pms_url(['month'=>$month]).$anchor,true,303);
    exit;
}
function pms_upload():array {
    $copy=trim((string)($_POST['copy']??''));
    $upload=$_FILES['report']??[];
    if($copy!==''&&($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)throw new InvalidArgumentException('Use either a workbook or a report copy.');
    if($copy!==''){
        if(strlen($copy)>1400000)throw new InvalidArgumentException('The pasted report exceeds the size limit.');
        try{$book=json_decode($copy,true,24,JSON_THROW_ON_ERROR);}catch(JsonException){$book=null;}
        if(!is_array($book))throw new InvalidArgumentException('Paste the full contents of a PMS report copy.');
    }else{
        if(($upload['error']??null)!==UPLOAD_ERR_OK||!is_uploaded_file($upload['tmp_name'])||strtolower(pathinfo($upload['name'],PATHINFO_EXTENSION))!=='xlsx'||$upload['size']>8*1024*1024)
            throw new InvalidArgumentException('Choose the completed monthly .xlsx workbook, up to 8 MB.');
        $book=pms_xlsx($upload['tmp_name']);
    }
    if(strlen(json_encode($book,JSON_THROW_ON_ERROR))>1400000)throw new InvalidArgumentException('This workbook contains too many cells. Upload the combined report only.');
    return $book;
}
function pms_save_report(PDO $db,array $actor,array $stage,bool $confirmed):void {
    if(($actor['role']??'')!=='super_admin'||(int)$actor['id']!==$stage['actor'])throw new InvalidArgumentException('Preview the report again.');
    $report=pms_report($stage['book']);
    $db->beginTransaction();
    try{
        chr_lock($db);
        $old=pms_record($db,$report['month'],true);
        if((int)($old['id']??0)!==$stage['id']||(int)($old['version']??0)!==$stage['version'])throw new InvalidArgumentException('This month changed after preview. Import the workbook again.');
        if($old){
            if(!$confirmed)throw new InvalidArgumentException('Confirm the revision before saving.');
            $db->prepare("UPDATE hr_records SET status='Archived',version=version+1 WHERE id=?")->execute([$old['id']]);
            faudit($db,$actor,'pms.archive',(int)$old['id']);
        }
        $body=json_encode(['book'=>$stage['book'],'notes'=>[]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $db->prepare("INSERT INTO hr_records(module,title,status,data,created_by) VALUES('pms_month',?,'Draft',?,?)")->execute([$report['month'],$body,$actor['id']]);
        faudit($db,$actor,'pms.import',(int)$db->lastInsertId());
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function pms_note(PDO $db,array $actor,string $month,array $in):void {
    if($actor['role']!=='super_admin')throw new InvalidArgumentException('Super Admin access required.');
    $text=trim((string)($in['note']??''));
    if($text===''||strlen($text)>3000)throw new InvalidArgumentException('Enter a review note of up to 3,000 bytes.');
    $db->beginTransaction();
    try{
        $old=pms_record($db,$month,true);
        if(!$old||$old['id']!=(int)($in['id']??0)||$old['version']!=(int)($in['version']??0))throw new InvalidArgumentException('The report changed. Refresh and try again.');
        $body=json_decode($old['data'],true,24,JSON_THROW_ON_ERROR);
        $data=pms_report($body['book']);$key=(string)($in['person']??'');
        $valid=false;
        foreach(array_merge($data['people'],$data['management']['people']) as $person)
            if($person['team'].'-'.$person['row']===$key)$valid=true;
        if(!$valid)throw new InvalidArgumentException('Choose an entry from this month.');
        $body['notes'][$key][]=['text'=>$text,'by'=>$actor['name'],'at'=>date('d M Y, g:i A')];
        $db->prepare('UPDATE hr_records SET data=?,version=version+1 WHERE id=?')->execute([json_encode($body,JSON_THROW_ON_ERROR),$old['id']]);
        faudit($db,$actor,'pms.note',(int)$old['id']);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function pms_download(string $what,array $data,array $book):void {
    $month=$data['month'];
    header('Cache-Control: private, no-store');
    if($what==='copy'){
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="PMS-'.$month.'.json"');
        echo json_encode($book,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        exit;
    }
    if(!in_array($what,['teams','staff','management'],true))throw new InvalidArgumentException('Choose an available export.');
    $headers=$what==='teams'?['Team','Staff']:['Name','Team','Role','Shift','Present days','Working days'];
    $lines=[array_merge($headers,['Attendance %',$what==='management'?'Team score %':'Productivity %','Overall score %','Rating / 5','Review flags'])];
    $rows=match($what){'teams'=>$data['teams']+['all'=>['name'=>'All teams']+$data['summary']],'staff'=>$data['people'],'management'=>$data['management']['people']};
    foreach($rows as $p){
        $line=$what==='teams'?[$p['name'],$p['staff']]:[$p['name'],$p['unit']?:PMS_TEAMS[$p['team']],$p['role'],$p['shift'],$p['present'],$p['working']];
        foreach(['attendance','productivity','score','rating'] as $metric)$line[]=$p[$metric]===null?'':round($p[$metric]*($metric==='rating'?1:100),2);
        $line[]=implode(' ',($p['issues']??[]));$lines[]=$line;
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="PMS-'.$month.'-'.$what.'.csv"');
    $f=fopen('php://output','w');
    foreach($lines as $line)fputcsv($f,array_map(function($v){
        $s=(string)$v;return preg_match('/^[\s\x{FEFF}]*[=+@-]/u',$s)?"'".$s:$s;
    },$line),',','"','');
    fclose($f);exit;
}
function pms_handle(PDO $db,array $actor):array {
    $periods=$db->query("SELECT title FROM hr_records WHERE module='pms_month' AND status='Draft' ORDER BY title DESC")->fetchAll(PDO::FETCH_COLUMN);
    $month=pms_month((string)($_GET['month']??($periods[0]??date('Y-m'))));
    $preview=false;$stage=null;$notes=[];$record=null;$data=null;$book=null;
    if(isset($_SESSION['pms_preview'])&&($_SESSION['pms_preview']['expires']<time()||$_SESSION['pms_preview']['actor']!==(int)$actor['id']))unset($_SESSION['pms_preview']);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        csrf();
        $action=(string)($_POST['action']??'');
        if($action==='pms_preview'){
            unset($_SESSION['pms_preview']);
            $book=pms_upload();
            $data=pms_report($book);$month=$data['month'];
            $old=pms_record($db,$month);
            $stage=['book'=>$book,'id'=>(int)($old['id']??0),'version'=>(int)($old['version']??0),'actor'=>(int)$actor['id'],
                    'token'=>bin2hex(random_bytes(16)),'expires'=>time()+1200];
            $_SESSION['pms_preview']=$stage;
            $preview=true;
        }elseif($action==='pms_note'){
            pms_note($db,$actor,$month,$_POST);
            pms_redirect($month,'Private note saved. Scores are unchanged.','#entry-'.rawurlencode($_POST['person']));
        }elseif(in_array($action,['pms_save','pms_cancel'],true)){
            $stage=$_SESSION['pms_preview']??null;
            if(!$stage||!hash_equals($stage['token'],(string)($_POST['confirmation']??'')))throw new InvalidArgumentException('Preview expired. Select the report again.');
            if($action==='pms_cancel'){
                unset($_SESSION['pms_preview']);pms_redirect($month,'Preview discarded.');
            }
            $month=pms_report($stage['book'])['month'];
            pms_save_report($db,$actor,$stage,($_POST['revise']??'')==='1');
            unset($_SESSION['pms_preview']);
            pms_redirect($month,'Saved '.pms_period($month).' as a private Super Admin draft.');
        }else throw new InvalidArgumentException('Unknown report action.');
    }
    if(!$preview&&in_array($month,$periods,true)){
        $record=pms_record($db,$month);
        if(!$record)throw new InvalidArgumentException('This report is no longer available.');
        $body=json_decode($record['data'],true,24,JSON_THROW_ON_ERROR);
        $notes=$body['notes']??[];$book=$body['book'];$data=pms_report($book);
        if(isset($_GET['download']))pms_download((string)$_GET['download'],$data,$book);
    }
    $previous=null;
    $prior=(new DateTimeImmutable($month.'-01'))->modify('-1 month')->format('Y-m');
    if(in_array($prior,$periods,true)){
        $past=pms_record($db,$prior);
        if($past)$previous=pms_report(json_decode($past['data'],true,24,JSON_THROW_ON_ERROR)['book']);
    }
    return compact('month','periods','data','previous','prior','preview','stage','record','notes');
}
$notice=$_SESSION['pms_notice']??'';
unset($_SESSION['pms_notice']);
$pms=null;
try{
    $pms=pms_handle($pdo,$user);
}catch(InvalidArgumentException $e){
    $error=$e->getMessage();
}catch(Throwable $e){
    $error='The report could not be loaded. Check the workbook format and try again.';
    error_log('PMS report: '.get_class($e));
}
