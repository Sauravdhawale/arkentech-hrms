<?php
$counts=$pdo->query("SELECT COUNT(*) total,COALESCE(SUM(u.active=1),0) active,COALESCE(SUM(e.department_id IS NULL OR e.designation_id IS NULL OR e.joining_date IS NULL OR NULLIF(TRIM(u.email),'') IS NULL),0) incomplete FROM employees e JOIN users u ON u.id=e.user_id WHERE e.deleted_at IS NULL")->fetch(PDO::FETCH_ASSOC);
$departmentCount=(int)$pdo->query('SELECT COUNT(*) FROM departments WHERE active=1')->fetchColumn();$designationCount=(int)$pdo->query('SELECT COUNT(*) FROM designations WHERE active=1')->fetchColumn();$total=(int)$counts['total'];$active=(int)$counts['active'];$percent=$total?round($active/$total*100,1):0;
$months=[];$growth=[];for($i=5;$i>=0;$i--){$start=new DateTimeImmutable('first day of this month');$m=$start->modify("-$i months");$months[]=$m->format('M');$q=$pdo->prepare('SELECT COUNT(*) FROM employees WHERE deleted_at IS NULL AND joining_date IS NOT NULL AND joining_date<=?');$q->execute([min($m->format('Y-m-t'),date('Y-m-d'))]);$growth[]=(int)$q->fetchColumn();}
$max=max(1,...$growth);$points=[];foreach($growth as $i=>$n)$points[]=($i*100).','.round(150-$n/$max*125,1);$line=implode(' ',$points);
$month=(string)($_GET['month']??date('Y-m'));if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$month))$month=date('Y-m');$monthDate=new DateTimeImmutable($month.'-01');$monthNumber=(int)$monthDate->format('n');
$q=$pdo->prepare('SELECT u.id,u.name,e.birth_date,e.joining_date FROM employees e JOIN users u ON u.id=e.user_id WHERE e.deleted_at IS NULL AND u.active=1 AND (MONTH(e.birth_date)=? OR MONTH(e.joining_date)=?) ORDER BY u.name');$q->execute([$monthNumber,$monthNumber]);
$events=[];
foreach($q->fetchAll(PDO::FETCH_ASSOC) as $person){
    foreach(['birth_date'=>'Birthday','joining_date'=>'Work anniversary'] as $field=>$kind){
        if(!$person[$field])continue;
        [$year,$number,$day]=array_map('intval',explode('-',substr($person[$field],0,10)));
        $displayYear=(int)$monthDate->format('Y');
        if($number!==$monthNumber || !checkdate($number,$day,$displayYear))continue;
        if($year>$displayYear || ($field==='joining_date'&&$year===$displayYear))continue;
        $events[]=['name'=>$person['name'],'day'=>$day,'kind'=>$kind];
    }
}
usort($events,fn($a,$b)=>[$a['day'],$a['name']]<=>[$b['day'],$b['name']]);
$eventDays=array_column($events,'day');
$pending=[];
if($user['role']==='super_admin'){
    $pending=$pdo->query("SELECT r.id,r.kind,r.subject,r.created_at,u.name FROM hr_requests r JOIN users u ON u.id=r.user_id WHERE r.status='Pending' AND r.kind IN ('leave','regularisation','helpdesk') ORDER BY r.created_at,r.id LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
}
$overviewMetrics=[
  ['All employees',$total,'employees','Directory'],
  ['Active accounts',$active,'employees','Enabled for sign-in'],
  ['Departments',$departmentCount,'departments','Active departments'],
  ['Designations',$designationCount,'designations','Active job titles']
];
?>
<div class="home-metrics">
<?php foreach($overviewMetrics as [$label,$number,$destination,$detail]):
 $jump=can($pdo,$user,$pages[$destination][1])&&$label!=='Active accounts';?>
 <div class="home-metric"><div><?=h($label)?></div><strong><?=number_format($number)?></strong>
 <?php if($jump):?><a href="?page=<?=h($destination)?>" aria-label="View <?=h(strtolower($label))?>"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 19 19 5 M5 5h14v14"/></svg></a><?php endif;?>
 <small><?=h($detail)?></small></div>
<?php endforeach;?>
</div>
<div class="home-grid">
<?php if($user['role']==='super_admin'):?>
<section class="card home-inbox">
 <div class="card-heading"><div><p class="eyebrow">INBOX</p><h2>Pending requests <span class="badge"><?=$notificationCount?></span></h2></div>
 <?php if($pending):?><span class="hint">Oldest first</span><?php endif;?></div>
 <nav class="queue-links" aria-label="Pending requests by type">
 <?php foreach(['leave'=>'Leave','regularisation'=>'Attendance','helpdesk'=>'Helpdesk'] as $kind=>$label):?>
  <a href="<?=h(admin_request_url($kind))?>"><?=h($label)?> <b><?=$queueCounts[$kind]?></b></a>
 <?php endforeach;?></nav>
 <?php if(!$pending):?>
  <div class="home-clear"><strong>You’re all caught up</strong><p>No requests are waiting for review.</p></div>
 <?php else:foreach($pending as $request):?>
  <a class="home-request" href="<?=h(admin_request_url($request['kind'],(int)$request['id']))?>">
   <span class="avatar small" aria-hidden="true"><?=h(admin_initial($request['name']))?></span>
   <span class="home-person"><strong><?=h($request['name'])?></strong><small><?=h($notificationKinds[$request['kind']])?> #<?=(int)$request['id']?> · <?=h($request['subject'])?></small></span>
   <span class="review-action">Review <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 6 6 6-6 6"/></svg></span>
  </a>
 <?php endforeach;endif;?>
 <?php if($notificationCount>count($pending)):?><p class="hint">Showing <?=count($pending)?> of <?=$notificationCount?>. Choose a request type above to see the full list.</p><?php endif;?>
</section>
<?php endif;?>
<section class="card home-directory">
 <div class="card-heading"><div><p class="eyebrow">PEOPLE</p><h2>Employee account status</h2></div></div>
 <div class="donut-row">
  <div class="donut" style="--percent:<?=$percent?>%" role="img" aria-label="<?=$percent?> percent active accounts"><span><?=$percent?>%<small>Active</small></span></div>
  <div class="legend"><p><span><i></i>Active</span><strong><?=$active?></strong></p><p><span><i></i>Inactive</span><strong><?=$total-$active?></strong></p></div>
 </div>
 <div class="profile-health">
  <strong><?=$counts['incomplete']?> incomplete <?=(int)$counts['incomplete']===1?'profile':'profiles'?></strong>
  <p class="hint">Checks department, designation, joining date and work email.</p>
  <?php if(can($pdo,$user,'employees.view')):?>
   <a class="link" href="?page=employees<?=(int)$counts['incomplete']?'&amp;incomplete=1':''?>"><?=(int)$counts['incomplete']?'Review incomplete profiles':'View all employees'?></a>
  <?php endif;?>
 </div>
</section>
<section class="card home-calendar" id="celebrations"><div class="card-heading"><div><p class="eyebrow"><?=h(strtoupper($monthDate->format('F Y')))?></p><h2>Celebrations calendar</h2></div><div class="actions"><a class="button small" aria-label="Previous month" href="?page=overview&amp;month=<?=$monthDate->modify('-1 month')->format('Y-m')?>#celebrations">‹</a><a class="button small" aria-label="Next month" href="?page=overview&amp;month=<?=$monthDate->modify('+1 month')->format('Y-m')?>#celebrations">›</a></div></div><table class="calendar"><thead><tr><?php foreach(['MON','TUE','WED','THU','FRI','SAT','SUN'] as $d):?><th scope="col"><?=$d?></th><?php endforeach;?></tr></thead><tbody><?php $offset=(int)$monthDate->format('N')-1;$days=(int)$monthDate->format('t');for($cell=0;$cell<ceil(($offset+$days)/7)*7;$cell++):if($cell%7===0)echo '<tr>';$day=$cell-$offset+1;$valid=$day>0&&$day<=$days;$today=$valid&&$month.'-'.str_pad((string)$day,2,'0',STR_PAD_LEFT)===date('Y-m-d');?><td class="<?=$today?'today ':''?><?=$valid&&in_array($day,$eventDays,true)?'event':''?>"><span><?=$valid?$day:''?></span></td><?php if($cell%7===6)echo '</tr>';endfor;?></tbody></table><p class="hint">Dots mark birthdays and work anniversaries.</p></section>
<section class="card home-events"><div class="card-heading"><div><p class="eyebrow">PEOPLE · <?=h(strtoupper($monthDate->format('F')))?></p><h2>Celebrations</h2></div></div><?php if(!$events):?><p class="hint">No birthdays or joining anniversaries recorded for this month.</p><?php else:foreach($events as $event):?><div class="list-row"><span class="avatar small"><?=h(admin_initial($event['name']))?></span><div class="grow"><strong><?=h($event['name'])?></strong><small><?=h($event['kind'])?></small></div><span class="badge muted-badge"><?=$event['day'].' '.$monthDate->format('M')?></span></div><?php endforeach;endif;?></section>
<section class="card home-joins"><div class="card-heading"><div><p class="eyebrow">WORKFORCE</p><h2>Employees by joining date</h2></div><span class="badge muted-badge">Last 6 months</span></div><strong class="stat-value"><?=end($growth)?></strong><span class="hint">Employees who have joined to date</span><svg class="chart" viewBox="0 0 500 165" role="img" aria-label="Cumulative employee joining counts: <?=h(implode(', ',array_map(fn($m,$n)=>$m.' '.$n,$months,$growth)))?>"><path d="M0 150 H500 M0 90 H500 M0 25 H500" stroke="var(--line)" stroke-dasharray="3 4" fill="none"/><polygon points="0,160 <?=$line?> 500,160" fill="var(--light)"/><polyline points="<?=$line?>" fill="none" stroke="var(--brand-readable)" stroke-width="2.5"/><?php foreach($points as $pt):[$x,$y]=explode(',',$pt);?><circle cx="<?=$x?>" cy="<?=$y?>" r="3" fill="var(--brand-readable)"/><?php endforeach;?></svg><div class="chart-labels"><?php foreach($months as $m):?><span><?=$m?></span><?php endforeach;?></div><p class="hint">Cumulative joins for profiles in the directory. Future and missing joining dates are excluded.</p></section>
</div>
