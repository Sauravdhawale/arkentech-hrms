<?php
// Admin review queue only; no employee account context or unread-state writes.
$notificationKinds=['leave'=>'Leave request','regularisation'=>'Attendance correction','helpdesk'=>'Helpdesk'];
$queueCounts=array_fill_keys(array_keys($notificationKinds),0);
foreach($pdo->query("SELECT kind,COUNT(*) n FROM hr_requests WHERE status='Pending' GROUP BY kind") as $row){
    if(isset($queueCounts[$row['kind']]))$queueCounts[$row['kind']]=(int)$row['n'];
}
$notificationCount=array_sum($queueCounts);
$notificationRows=$pdo->query("SELECT r.id,r.kind,r.created_at,u.name FROM hr_requests r JOIN users u ON u.id=r.user_id WHERE r.status='Pending' AND r.kind IN ('leave','regularisation','helpdesk') ORDER BY r.created_at DESC,r.id DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="admin-notifications">
<button type="button" class="icon-button notification-toggle" aria-label="Notifications: <?=$notificationCount?> pending requests" aria-expanded="false" aria-controls="admin-notification-panel">
<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
<?php if($notificationCount):?><span class="notification-count" aria-hidden="true"><?=$notificationCount>99?'99+':$notificationCount?></span><?php endif;?>
</button>
<section class="notification-panel" id="admin-notification-panel" aria-labelledby="admin-notification-title" hidden>
<div class="notification-heading"><div><h2 id="admin-notification-title">Notifications</h2><p class="hint">Pending requests</p></div><span class="badge"><?=$notificationCount?></span></div>
<?php if(!$notificationRows):?><div class="empty-state"><strong>You’re all caught up</strong><p>No requests are waiting for review.</p></div><?php else:?><div class="notification-items">
<?php foreach($notificationRows as $notification):$notificationLabel=$notificationKinds[$notification['kind']];?>
<a class="notification-item" href="<?=h(admin_request_url($notification['kind'],(int)$notification['id']))?>"><strong><?=h($notification['name'])?></strong><span><?=h($notificationLabel)?> #<?=(int)$notification['id']?></span><small><?=h($notification['created_at'])?> · Review request →</small></a>
<?php endforeach;?></div><?php endif;?>
<div class="notification-footer"><?php foreach(['leave'=>'Leave','regularisation'=>'Attendance','helpdesk'=>'Helpdesk'] as $key=>$label):?><a href="<?=h(admin_request_url($key))?>"><?=h($label)?> (<?=$queueCounts[$key]?>)</a><?php endforeach;?></div>
<p class="notification-note">Updates when you load or refresh a page.</p>
</section></div>
