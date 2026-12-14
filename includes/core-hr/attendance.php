<?php
require_once dirname(__DIR__).'/ess/punch-status.php';
function chr_datetime(string $value):string {
 $value=str_replace('T',' ',$value);$format=strlen($value)===16?'Y-m-d H:i':'Y-m-d H:i:s';$date=DateTimeImmutable::createFromFormat('!'.$format,$value);if(!$date||$date->format($format)!==$value)throw new InvalidArgumentException('Enter a valid date and time.');return $date->format('Y-m-d H:i:s');
}
function chr_save_attendance(PDO $db,array $actor,array $in,bool $self=false,bool $preserveTimeline=false):int {
 if($self){if(!att_ready($db)||empty(att_config($db)['web_punch_enabled'])||(int)($in['employee_id']??0)!==(int)$actor['id']||($in['source']??'')!=='Employee Web')throw new InvalidArgumentException('Web attendance is unavailable.');}elseif(!can($db,$actor,'attendance.manage'))throw new InvalidArgumentException('Attendance editing is not permitted.');$employee=(int)($in['employee_id']??0);chr_employee($db,$employee);$day=chr_date((string)($in['attendance_date']??''));$checkin=chr_datetime((string)($in['check_in']??''));$checkout=empty($in['check_out'])?null:chr_datetime((string)$in['check_out']);if($checkin>date('Y-m-d H:i:s')||($checkout&&$checkout>date('Y-m-d H:i:s')))throw new InvalidArgumentException('Punch timestamps cannot be in the future.');$source=$in['source']??'Admin';if(!in_array($source,['Manual','Web','Admin','eSSL','API','Admin Manual','CSV Import','Biometric','Employee Web'],true))throw new InvalidArgumentException('Select a valid source.');$notes=ftext($in,'notes',3000);$id=(int)($in['id']??0);if($id&&$notes==='')throw new InvalidArgumentException('Add a reason for correcting attendance.');
 $ownsTransaction=!$db->inTransaction();if($ownsTransaction)$db->beginTransaction();try{chr_lock($db);$old=null;if($id){$q=$db->prepare('SELECT * FROM hr_attendance WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch(PDO::FETCH_ASSOC);if(!$old||(int)$old['version']!==(int)($in['version']??0))throw new InvalidArgumentException('Attendance changed. Reload before editing.');if((int)$old['employee_id']!==$employee||$old['attendance_date']!==$day)throw new InvalidArgumentException('Employee and attendance date cannot be changed on an existing record.');}
 if($self){$now=time();if($old){if($old['check_out']||$checkin!==$old['check_in']||!$checkout||abs(strtotime($checkout)-$now)>10)throw new InvalidArgumentException('Only the current open punch can be checked out.');}elseif($checkout||$day!==date('Y-m-d')||abs(strtotime($checkin)-$now)>10)throw new InvalidArgumentException('Check-in must use the current time.');}
 $shift=chr_assignment($db,$employee,$day);$snapshot=$old?json_decode($old['shift_snapshot'],true):($shift['values']??null);
 // A night-shift punch after midnight belongs to the prior shift date. Validate the window before allowing it.
 $resolvedWindow=false;if(substr($checkin,0,10)!==$day){$window=att_punch_shift($db,$employee,$checkin);if($window['day']!==$day)throw new InvalidArgumentException('Check-in does not belong to this shift date.');$resolvedWindow=true;}
 $metrics=chr_calculate($day,$checkin,$checkout,$snapshot,$resolvedWindow);$values=[$checkin,$checkout,$old?$old['shift_id']:($shift['id']??null),json_encode($snapshot),$metrics['working_minutes'],$metrics['late_minutes'],$metrics['early_minutes'],$metrics['overtime_minutes'],$metrics['status'],$source,$notes,$actor['id']];
 if($old)$db->prepare('UPDATE hr_attendance SET check_in=?,check_out=?,shift_id=?,shift_snapshot=?,working_minutes=?,late_minutes=?,early_minutes=?,overtime_minutes=?,status=?,source=?,notes=?,updated_by=?,version=version+1 WHERE id=?')->execute([...$values,$id]);else{$db->prepare('INSERT INTO hr_attendance(check_in,check_out,shift_id,shift_snapshot,working_minutes,late_minutes,early_minutes,overtime_minutes,status,source,notes,updated_by,employee_id,attendance_date) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([...$values,$employee,$day]);$id=(int)$db->lastInsertId();}if(!$preserveTimeline&&att_ready($db))$db->prepare("UPDATE hr_records SET status='Superseded',version=version+1 WHERE module='attendance_timeline' AND employee_id=? AND status='Active' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.date'))=?")->execute([$employee,$day]);faudit($db,$actor,'core.attendance.saved',$id);if(att_ready($db))att_record_write($db,$actor,'attendance_changes',['title'=>'Attendance #'.$id],['attendance_id'=>$id,'before'=>$old,'check_in'=>$checkin,'check_out'=>$checkout,'reason'=>$notes,'source'=>$source],$employee);if($ownsTransaction)$db->commit();return $id;
 }catch(Throwable $e){if($ownsTransaction&&$db->inTransaction())$db->rollBack();throw $e;}
}
// Preload once per report; no employee-by-day database queries.
function chr_report_context(PDO $db,string $from,string $to):array {
 $ctx=att_resolution_context($db)+['holidays'=>[],'attendance'=>[],'leave'=>[],'leave_parts'=>[],'paid_leave'=>[],'unpaid_leave'=>[],'pending_leave'=>[],'pending_leave_parts'=>[],'manual_status'=>[],'sheet_status'=>[],'leave_codes'=>[],'pending_leave_codes'=>[],'devices'=>[]]; foreach(chr_rows($db,'holidays') as $r)if($r['status']==='Published'&&($r['values']['holiday_type']??'Company Holiday')!=='Optional Holiday')$ctx['holidays'][$r['values']['date']??'']=$r;
 foreach(chr_rows($db,'attendance_status') as $r)if($r['status']==='Active'&&($r['values']['date']??'')>=$from&&$r['values']['date']<=$to)$ctx['manual_status'][(int)$r['employee_id']][$r['values']['date']]=$r;
 foreach(chr_rows($db,'attendance_sheet_status') as $r)if($r['status']==='Active'&&($r['values']['date']??'')>=$from&&$r['values']['date']<=$to)$ctx['sheet_status'][(int)$r['employee_id']][$r['values']['date']]=$r;
 $ctx['punch_after_minutes']=att_ready($db)?(int)att_config($db)['punch_after_minutes']:120;
 $q=$db->prepare('SELECT * FROM hr_attendance WHERE attendance_date BETWEEN ? AND ?');$q->execute([$from,$to]);foreach($q as $r)$ctx['attendance'][(int)$r['employee_id']][$r['attendance_date']]=$r;
 if(att_ready($db)){$q=$db->prepare('SELECT DISTINCT x.employee_id,x.attendance_date,p.device_code FROM hr_punch_processing x JOIN hr_punches p ON p.id=x.punch_id WHERE x.attendance_date BETWEEN ? AND ?');$q->execute([$from,$to]);foreach($q as $row)$ctx['devices'][(int)$row['employee_id']][$row['attendance_date']][]=$row['device_code'];}
 // Reconcile legacy first/last calculations for reports without rewriting stored rows or payslips.
 if(att_ready($db)){
  require_once dirname(__DIR__).'/attendance/punch-bounds.php';
  $q=$db->prepare("SELECT p.id,p.punched_at,p.direction,x.employee_id,x.attendance_date FROM hr_punches p JOIN hr_punch_processing x ON x.punch_id=p.id JOIN hr_attendance a ON a.employee_id=x.employee_id AND a.attendance_date=x.attendance_date WHERE x.attendance_date BETWEEN ? AND ? AND x.status='Processed' AND a.source='Biometric' ORDER BY p.punched_at,p.id");
  $q->execute([$from,$to]);$sequences=[];foreach($q as $raw)$sequences[(int)$raw['employee_id']][$raw['attendance_date']][]=$raw;
  foreach($sequences as $employee=>$days)foreach($days as $day=>$raw)$ctx['attendance'][$employee][$day]=att_biometric_record($ctx['attendance'][$employee][$day],$raw);
 }
 if(att_ready($db))att_timeline_reports($db,$ctx,$from,$to);
 $q=$db->prepare("SELECT r.* FROM hr_requests r WHERE r.kind='leave' AND r.status='Pending' AND r.start_date<=? AND r.end_date>=?");$q->execute([$to,$from]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)foreach(chr_request_days($db,$r) as $d)if($d['leave_date']>=$from&&$d['leave_date']<=$to&&(float)$d['units']>0){$ctx['pending_leave'][(int)$r['user_id']][$d['leave_date']]=min(1,($ctx['pending_leave'][(int)$r['user_id']][$d['leave_date']]??0)+(float)$d['units']);$ctx['pending_leave_parts'][(int)$r['user_id']][$d['leave_date']]=$d['day_part'];$ctx['pending_leave_codes'][(int)$r['user_id']][$d['leave_date']][]=$r['category'];}
 $q=$db->prepare("SELECT r.*,d.policy_snapshot FROM hr_requests r LEFT JOIN hr_leave_details d ON d.request_id=r.id WHERE r.kind='leave' AND r.status='Approved' AND r.start_date<=? AND r.end_date>=?");$q->execute([$to,$from]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)foreach(chr_request_days($db,$r) as $d)if($d['leave_date']>=$from&&$d['leave_date']<=$to){$policy=json_decode($r['policy_snapshot']??'null',true);$bucket=($policy?(!empty($policy['paid'])):($r['category']!=='LWP'))?'paid_leave':'unpaid_leave';$ctx[$bucket][(int)$r['user_id']][$d['leave_date']]=($ctx[$bucket][(int)$r['user_id']][$d['leave_date']]??0)+(float)$d['units'];$ctx['leave'][(int)$r['user_id']][$d['leave_date']]=min(1,($ctx['leave'][(int)$r['user_id']][$d['leave_date']]??0)+(float)$d['units']);if((float)$d['units']>0)$ctx['leave_parts'][(int)$r['user_id']][$d['leave_date']]=$d['day_part'];if((float)$d['units']>0)$ctx['leave_codes'][(int)$r['user_id']][$d['leave_date']][]=$r['category'];}return $ctx;
}
function chr_day(array $ctx,array $employee,string $day,?int $asOf=null):array {
 $asOf ??= time();
 $id=(int)$employee['user_id'];$p=$ctx['attendance'][$id][$day]??null;$shift=null;$resolutionError='';try{$shift=att_resolve($ctx,$employee,$day);}catch(InvalidArgumentException $e){$resolutionError=$e->getMessage();}
 $r=['date'=>$day,'employee_id'=>$id,'name'=>$employee['name'],'employee_code'=>$employee['employee_code']??'','department'=>$employee['department_name']??'','shift'=>$shift['title']??'Unassigned','shift_id'=>$shift['id']??0,'status'=>'Unscheduled','working_days'=>0,'present'=>0,'absent'=>0,'leave'=>0,'paid_leave'=>0,'unpaid_leave'=>0,'holidays'=>0,'week_offs'=>0,'half_days'=>0,'late_count'=>0,'working_minutes'=>0,'late_minutes'=>0,'early_minutes'=>0,'overtime_minutes'=>0,'check_in'=>'','check_out'=>'','record_id'=>$p['id']??null,'source'=>$p['source']??'','devices'=>implode(', ',$ctx['devices'][$id][$day]??[]),'scheduled_in'=>'','scheduled_out'=>'','note'=>'','leave_codes'=>implode(' / ',array_unique($ctx['leave_codes'][$id][$day]??[])),'pending_leave_codes'=>implode(' / ',array_unique($ctx['pending_leave_codes'][$id][$day]??[]))];
 if($p){foreach(['working_minutes','late_minutes','early_minutes','overtime_minutes','check_in','check_out'] as $k)$r[$k]=$p[$k]??'';$r['late_count']=$p['late_minutes']>0?1:0;$r['shift_id']=$p['shift_id']??0;$r['shift']=$ctx['shifts'][(int)$r['shift_id']]['title']??'Unassigned';}
 $schedule=$p?json_decode($p['shift_snapshot'],true):($shift['values']??null);if($schedule){[$a,$b]=chr_shift_bounds($day,$schedule);$r['scheduled_in']=$a->format('Y-m-d H:i:s');$r['scheduled_out']=$b->format('Y-m-d H:i:s');}
 // The shift date stays open across midnight until its configured collection window ends.
 $windowOpen=$schedule && $asOf<=strtotime($r['scheduled_out'])+max(0,(int)($ctx['punch_after_minutes']??120))*60;
 $awaiting=$day>=date('Y-m-d',$asOf)||$windowOpen;
 $punchIssue=$p?chr_punch_issue($day,$p['check_in'],$p['check_out']?:null,$schedule):'';
 if($punchIssue!==''){
  // Keep original punches visible, but do not total invalid durations or penalties.
  foreach(['working_minutes','late_minutes','early_minutes','overtime_minutes','late_count'] as $key)$r[$key]=0;
  $r['note']=$punchIssue;
 }
 if($resolutionError!==''){$r['status']='Review needed';$r['note']=$resolutionError;return $r;}
 if(!empty($employee['joining_date'])&&$day<$employee['joining_date']){$r['status']='Not started';return $r;}
 if(!empty($employee['deleted_at'])&&$day>=substr($employee['deleted_at'],0,10)&&!$p){$r['status']='Not active';return $r;}
 $holiday=isset($ctx['holidays'][$day]);$off=chr_weekoff($shift,$day);$leave=(float)($ctx['leave'][$id][$day]??0);
 $manual=$ctx['sheet_status'][$id][$day]['values']??null;
 if($manual&&$leave<=0&&empty($ctx['pending_leave'][$id][$day])){
  $status=$manual['status']??'';
  if(in_array($status,['Present','Absent','Half Day','Holiday','Week Off'],true)){
   $r['status']=$status;$r['source']='Admin Manual';$r['note']='Status correction: '.($manual['notes']??'');
   $r['working_days']=in_array($status,['Present','Absent','Half Day'],true)?1:0;
   $r['present']=$status==='Present'?1:($status==='Half Day'?0.5:0);
   $r['absent']=$status==='Absent'?1:($status==='Half Day'?0.5:0);
   $r['half_days']=$status==='Half Day'?1:0;$r['holidays']=$status==='Holiday'?1:0;$r['week_offs']=$status==='Week Off'?1:0;
   if(in_array($status,['Absent','Holiday','Week Off'],true))foreach(['working_minutes','late_minutes','early_minutes','overtime_minutes','late_count'] as $key)$r[$key]=0;
   return $r;
  }
 }
 if($holiday){$r['status']='Holiday';$r['holidays']=1;$r['late_count']=$r['late_minutes']=$r['early_minutes']=0;return $r;}if($off){$r['status']='Week Off';$r['week_offs']=1;$r['late_count']=$r['late_minutes']=$r['early_minutes']=0;return $r;}
 $r['working_days']=$shift?1:0;$r['paid_leave']=$ctx['paid_leave'][$id][$day]??0;$r['unpaid_leave']=$ctx['unpaid_leave'][$id][$day]??0;$pendingLeave=(float)($ctx['pending_leave'][$id][$day]??0);if($pendingLeave>0&&!$p){$r['status']=$pendingLeave>=1?'Leave Pending':'Half Day Leave Pending';$r['note']='Leave request awaiting approval';return $r;}
 if($leave>=1){$r['status']='Leave';$r['leave']=1;$r['late_count']=$r['late_minutes']=$r['early_minutes']=0;if($p)$r['note']='Punch recorded during approved leave; review';return $r;}
 if($leave>0){
  if(($ctx['leave_parts'][$id][$day]??'')==='First Half')$r['late_count']=$r['late_minutes']=0;else $r['early_minutes']=0;$r['status']='Half Day Leave';$r['leave']=0.5;$r['half_days']=1;
  if($p&&$punchIssue!=='')$r['status']='Review needed';
  elseif($p&&$p['check_out'])$r['present']=0.5;
  elseif($p){$r['note']='Check-out pending';if($schedule&&!$windowOpen)$r['status']='Check-out missing';}
  elseif(!$shift){$r['status']='Unscheduled';}
  elseif($awaiting){$r['status']='Pending';$r['note']='Remaining half shift is still open';}
  else $r['absent']=0.5;
  return $r;
 }
 if($p&&$punchIssue!==''){$r['status']='Review needed';return $r;}
 if($p&&!$p['check_out']&&(($schedule&&!$windowOpen)||(!$schedule&&strtotime($p['check_in'])<$asOf-36*3600))){$r['status']='Check-out missing';$r['note']='No check-out was recorded for this shift. Request a correction; working hours are not final.';return $r;}
 if($p){$r['status']=$p['status'];if($p['check_out']){$r['present']=$p['status']==='Absent'?0:($p['status']==='Half Day'?0.5:1);if($p['status']==='Absent')$r['absent']=1;$r['half_days']=$p['status']==='Half Day'?1:0;if($shift&&$p['status']==='Half Day')$r['absent']=0.5;}return $r;}
 if(isset($ctx['manual_status'][$id][$day])){$r['status']='Absent';$r['absent']=1;$r['source']='Admin Manual';$r['note']=$ctx['manual_status'][$id][$day]['values']['notes']??'';return $r;}
 if($awaiting){$r['status']='Pending';return $r;}
 if($shift){$r['status']='Absent';$r['absent']=1;}return $r;
}
function chr_report(PDO $db,string $from,string $to,array $filters=[]):array {
 $dates=chr_dates($from,$to);$where=['1=1'];$args=[];if(!empty($filters['employee_id'])){$where[]='e.user_id=?';$args[]=(int)$filters['employee_id'];}if(!empty($filters['department_id'])){$where[]='e.department_id=?';$args[]=(int)$filters['department_id'];}if(!empty($filters['search'])){$where[]='(u.name LIKE ? OR e.employee_code LIKE ?)';$args[]='%'.$filters['search'].'%';$args[]='%'.$filters['search'].'%';}
 $q=$db->prepare('SELECT e.*,u.name,d.name department_name FROM employees e JOIN users u ON u.id=e.user_id LEFT JOIN departments d ON d.id=e.department_id WHERE '.implode(' AND ',$where).' ORDER BY u.name');$q->execute($args);$employees=$q->fetchAll(PDO::FETCH_ASSOC);if(count($employees)*count($dates)>200000)throw new InvalidArgumentException('Narrow the employee, department or date filter for this report.');$ctx=chr_report_context($db,$from,$to);$rows=[];
 foreach($employees as $e)foreach($dates as $day){$r=chr_day($ctx,$e,$day);if(!empty($filters['source'])&&$filters['source']!==$r['source'])continue;if(!empty($filters['device_code'])&&!in_array($filters['device_code'],$ctx['devices'][(int)$e['user_id']][$day]??[],true))continue;if(!empty($filters['status'])&&$filters['status']!==$r['status'])continue;if(!empty($filters['shift_id'])&&(int)$filters['shift_id']!==(int)$r['shift_id'])continue;$rows[]=$r;}return $rows;
}
function chr_monthly(array $rows):array {
 $summary=[];$keys=['working_days','present','absent','leave','paid_leave','unpaid_leave','holidays','week_offs','late_count','half_days','working_minutes','overtime_minutes'];foreach($rows as $r){$id=$r['employee_id'];if(!isset($summary[$id])){$summary[$id]=array_intersect_key($r,array_flip(['employee_id','name','employee_code','department']));foreach($keys as $k)$summary[$id][$k]=0;}foreach($keys as $k)$summary[$id][$k]+=$r[$k];}return array_values($summary);
}
