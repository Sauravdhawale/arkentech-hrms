<?php
if (!isset($user,$pdo,$suiteReady)||$passwordSetup) {http_response_code(403);exit;}
$groups=people_service_groups($admin);
$keys=people_service_pages($admin);
$counts=[];$due=[];$today=date('Y-m-d');$until=date('Y-m-d',strtotime('+30 days'));
$pending=0;$overdue=0;
if ($suiteReady) {
    $modules=array_values(array_intersect($keys,array_keys($suite)));
    $sql='SELECT id,module,employee_id,title,status,data FROM hr_records WHERE module IN ('.implode(',',array_fill(0,count($modules),'?')).')';
    $params=$modules;
    if (!$admin) {
        $sql.=" AND ((module='policies' AND status='Published') OR (module<>'policies' AND employee_id=? AND (module NOT IN ('reviews','recognition') OR status='Published')))";
        $params[]=(int)$user['id'];
    }
    $records=$pdo->prepare($sql);$records->execute($params);
    while ($r=$records->fetch(PDO::FETCH_ASSOC)) {
        $key=$r['module'];
        $counts[$key]=1+($counts[$key]??0);
        if (people_service_submission($key) && $r['status']==='Pending') $pending++;
        $date=people_service_due($key,$r['status'],json_decode($r['data'],true)?:[]);
        if ($date && $date<=$until) {
            $due[]=['date'=>$date,'title'=>$r['title'],'key'=>$key,'id'=>(int)$r['id'],'employee'=>(int)$r['employee_id']];
            if ($date<$today) $overdue++;
        }
    }
    usort($due,fn($a,$b)=>[$a['date'],$a['id']]<=>[$b['date'],$b['id']]);
}
$duePage=max(1,min(max(1,(int)ceil(count($due)/8)),(int)($_GET['batch']??1)));
?>
<link rel="stylesheet" href="assets/hr-services.css?v=1">
<div class="hr-hub">
<?php if(!$suiteReady):?><p role="alert">Set up the HR records database before using these services.</p></div><?php return;endif;?>
<div class="hr-metrics">
 <?php foreach([['Overdue',$overdue],['Due within 30 days',count($due)-$overdue],['Pending submissions',$pending]] as [$label,$count]):?>
 <div><span><?=h($label)?></span><strong><?=$count?></strong></div>
 <?php endforeach;?>
</div>
<div class="hr-columns">
 <div class="hr-catalog">
 <?php foreach($groups as $section=>$items):?>
 <section><h2><?=h($section)?></h2><div class="hr-links">
 <?php foreach($items as $key):?>
 <a href="?page=<?=h($key)?>"><span><?=h($nav[$key])?></span><small><?=isset($suite[$key])?(int)($counts[$key]??0):'Open'?></small></a>
 <?php endforeach;?>
 </div></section>
 <?php endforeach;?>
 </div>
 <section id="reminders" class="hr-reminders"><p class="eyebrow">NEXT 30 DAYS</p><h2>Deadlines &amp; renewals</h2>
 <?php if(!$due):?><p>No open deadlines through <?=h(date('d M Y',strtotime($until)))?>.</p><?php endif;?>
 <?php foreach(array_slice($due,($duePage-1)*8,8) as $item):
 $link=['page'=>$item['key']];
 if($admin && $item['key']==='documents')$link=['page'=>'employee-view','id'=>$item['employee'],'tab'=>'documents'];
 elseif($admin)$link['edit']=$item['id'];
 ?>
 <a href="?<?=h(http_build_query($link))?>"><span><?=h($nav[$item['key']])?> · #<?=$item['id']?></span>
 <strong><?=h($item['title'])?></strong><time class="<?=$item['date']<$today?'hr-late':''?>" datetime="<?=$item['date']?>"><?=($item['date']<$today?'Overdue · ':'').h(date('d M Y',strtotime($item['date'])))?></time></a>
 <?php endforeach;?>
 <?php if(count($due)>8):?><nav><?php if($duePage>1):?><a href="?page=hr_services&amp;batch=<?=$duePage-1?>#reminders">Previous</a><?php endif;?> <?=$duePage?> / <?=(int)ceil(count($due)/8)?> <?php if($duePage*8<count($due)):?><a href="?page=hr_services&amp;batch=<?=$duePage+1?>#reminders">Next</a><?php endif;?></nav><?php endif;?>
 <p>Pending submissions include expense, travel, benefit and project time requests. Approvals here have no effect on salary.</p>
 </section>
</div></div>
