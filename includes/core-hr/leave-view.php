<?php if(can($pdo,$user,'leave.create')):?><div class="balance-actions"><button type="button" class="button primary" data-open-dialog="leave-request-dialog">+ Create leave request</button></div><dialog id="leave-request-dialog" class="attendance-dialog balance-dialog" aria-labelledby="leave-request-title" <?=($error&&($_POST['action']??'')==='core_leave')?'data-auto-open':''?>><div class="card-heading"><div><h2 id="leave-request-title">Create leave request</h2><p class="hint">Select an employee, leave type and dates.</p></div><button type="button" class="button small" data-close-dialog aria-label="Close leave request form">Close</button></div><?php if($error&&($_POST['action']??'')==='core_leave'):?><p class="alert error" role="alert"><?=h($error)?></p><?php endif;?><form method="post" enctype="multipart/form-data" class="form-grid core-form"><?php ftoken();chr_hidden('action','core_leave');$v=$error?$_POST:[];chr_select('employee_id','Employee',$v['employee_id']??'', [''=>'Select employee']+$employeeOptions);$activeTypes=[];foreach(chr_rows($pdo,'leave_policy') as $p)if($p['status']==='Published')$activeTypes[$p['values']['type']]=$p['title'];chr_select('category','Leave type',$v['category']??'', [''=>'Select type']+$activeTypes);field('start_date','From',$v,'date',true);field('end_date','To',$v,'date',true);choose('day_part','Day period',$v,['Full Day','First Half','Second Half']);field('subject','Subject',$v,'text',true,180);?><label class="full">Reason<textarea name="details" maxlength="5000" required><?=h($v['details']??'')?></textarea></label><label>Optional attachment<input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png"></label><p class="full">Published holidays and assigned weekly offs are excluded. Half-day requests cover one date and count as 0.5 day. Without an assigned shift, no weekly off is assumed. Requests become effective only after approval.</p><div class="full"><button class="button primary">Submit request</button></div></form></dialog><?php endif;?>
<form method="get" class="card form-grid core-form"><?php chr_hidden('page',$page);chr_select('employee_id','Employee',$_GET['employee_id']??'', [''=>'All employees']+$historyEmployeeOptions);chr_select('department_id','Department',$_GET['department_id']??'', [''=>'All departments']+$departmentOptions);chr_select('category','Leave type',$_GET['category']??'', [''=>'All types']+$leaveOptions);chr_select('status','Status',$_GET['status']??'', [''=>'All statuses','Pending'=>'Pending','Approved'=>'Approved','Rejected'=>'Rejected','Cancelled'=>'Cancelled']);field('from','From (optional)',$_GET,'date');field('to','To (optional)',$_GET,'date');?><div class="full filter-actions"><button class="button primary">Apply filters</button><a class="button" href="?page=<?=h($page)?>">Reset</a></div></form>
<?php
$where=["r.kind='leave'"];$args=[];
$focusRequest=admin_requested_id();
if($focusRequest){$where[]="r.id=? AND r.status='Pending'";$args[]=$focusRequest;}
if(!empty($_GET['from'])&&!empty($_GET['to'])&&$_GET['from']>$_GET['to']){
 echo '<div class="alert error" role="alert">Choose an end date on or after the start date.</div>';return;
}
foreach(['employee_id'=>'r.user_id','department_id'=>'e.department_id','category'=>'r.category','status'=>'r.status'] as $key=>$column)if(!empty($_GET[$key])){$where[]=$column.'=?';$args[]=$_GET[$key];}try{if(!empty($_GET['from'])){$where[]='r.end_date>=?';$args[]=chr_date($_GET['from']);}if(!empty($_GET['to'])){$where[]='r.start_date<=?';$args[]=chr_date($_GET['to']);}}catch(InvalidArgumentException $e){echo '<div class="alert error">'.h($e->getMessage()).'</div>';return;}
if($user['role']!=='super_admin'){$where[]="(r.user_id=? OR EXISTS (SELECT 1 FROM hr_records wf WHERE wf.module='leave_workflow' AND wf.title=CONCAT('Leave #',r.id) AND JSON_CONTAINS(JSON_EXTRACT(wf.data,'$.approvers'),JSON_OBJECT('id',CAST(? AS UNSIGNED)))))";$args[]=$user['id'];$args[]=$user['id'];}
$base=' FROM hr_requests r JOIN users u ON u.id=r.user_id LEFT JOIN employees e ON e.user_id=r.user_id LEFT JOIN users reviewer ON reviewer.id=r.reviewer_id LEFT JOIN hr_leave_details ld ON ld.request_id=r.id WHERE '.implode(' AND ',$where);$q=$pdo->prepare('SELECT COUNT(*)'.$base);$q->execute($args);$count=(int)$q->fetchColumn();$number=min(max(1,(int)ceil($count/30)),max(1,(int)($_GET['p']??1)));$offset=($number-1)*30;$q=$pdo->prepare('SELECT r.*,u.name,reviewer.name reviewer_name,ld.days,ld.day_part,ld.attachment_record_id'.$base.' ORDER BY r.id DESC LIMIT 30 OFFSET '.$offset);$q->execute($args);$requests=$q->fetchAll(PDO::FETCH_ASSOC);
?>
<section class="card" id="leave-requests">
 <?php admin_review_notice('leave',$focusRequest,(bool)$requests);?>
 <h2>Submitted leave applications <span class="badge"><?=$count?></span></h2>
 <p>Open the reason to see more details and any attachment.</p>
 <div class="table-scroll" aria-label="Submitted leave applications">
  <table class="directory leave-list" data-card-list>
   <thead><tr><th>Employee</th><th>Leave</th><th>Reason</th><th>Status</th><th>Actions</th></tr></thead>
   <tbody>
   <?php if(!$requests):?><tr><td colspan="5">No matching requests.</td></tr><?php endif;?>
   <?php foreach($requests as $r):
      $canDecide=$r['status']==='Pending' && ess_can_review($pdo,$user,$r);
      $canCancel=in_array($r['status'],['Pending','Approved'],true)&&can($pdo,$user,'leave.manage')
         &&($user['role']==='super_admin'||ess_can_review($pdo,$user,$r));
      $decisionFailed=$error&&($_POST['action']??'')==='core_review'&&(int)($_POST['id']??0)===(int)$r['id'];
      $days=$r['days']??count(chr_request_days($pdo,$r));
   ?>
    <tr>
     <td><strong><?=h($r['name'])?></strong><small>Request #<?=(int)$r['id']?></small><small>Applied <?=h($r['created_at'])?></small></td>
     <td><?=h($leaveOptions[$r['category']]??$r['category'])?>
      <small><?=h($r['start_date'])?><?php if($r['end_date']&&$r['start_date']!==$r['end_date']):?> to <?=h($r['end_date'])?><?php endif;?></small>
      <small><?=h((string)(float)$days)?> <?=(float)$days===1.0?'day':'days'?> · <?=h($r['day_part']??'Full day')?></small>
     </td>
     <td><details <?=($focusRequest||$decisionFailed)?'open':''?>><summary><?=h($r['subject'])?></summary><p><?=nl2br(h($r['details']))?></p>
      <?php if($r['attachment_record_id']):
       $f=$pdo->prepare('SELECT id FROM hr_files WHERE record_id=? ORDER BY id DESC LIMIT 1');
       $f->execute([$r['attachment_record_id']]);$fid=$f->fetchColumn();
       if($fid):?><a href="document.php?id=<?=(int)$fid?>">Download attachment</a><?php endif;endif;?>
      </details></td>
     <td><?php fbadge($r['status'],$r['status']==='Approved');?><small><?=h($r['reviewer_name']??($r['status']==='Pending'?'Awaiting review':''))?></small></td>
     <td>
     <?php if($canDecide||$canCancel):?>
      <form method="post" data-confirm="Save this leave decision?" data-leave-review="<?=h($r['name'])?> · #<?=(int)$r['id']?>">
       <?php ftoken();chr_hidden('action','core_review');chr_hidden('id',$r['id']);?>
       <label>Decision reason<input name="decision_reason" maxlength="3000" value="<?=h($decisionFailed?($_POST['decision_reason']??''):'')?>" placeholder="Reason for your decision"></label>
       <?php if($canDecide):?>
        <small>Required for rejection or override.</small>
        <button class="button primary" name="status" value="Approved">Approve</button>
        <button class="button" name="status" value="Rejected">Reject</button>
       <?php endif;?>
       <?php if($canCancel):?><button class="button" name="status" value="Cancelled">Cancel leave</button><?php endif;?>
      </form>
     <?php else:?><span class="hint">No actions</span><?php endif;?>
     </td>
    </tr>
   <?php endforeach;?>
   </tbody>
  </table>
 </div>
 <?php if($count>30):?>
  <nav class="pagination" aria-label="Leave pages">
   <?php for($i=max(1,$number-2);$i<=min((int)ceil($count/30),$number+2);$i++):?>
    <a class="button" <?=$i===$number?'aria-current="page"':''?> href="?<?=h(http_build_query(array_merge($_GET,['p'=>$i])))?>#leave-requests"><?=$i?></a>
   <?php endfor;?>
  </nav>
 <?php endif;?>
</section>
<p class="hint">Earlier requests keep their original day counts. Cancelling approved leave restores its balance and keeps the record.</p>
