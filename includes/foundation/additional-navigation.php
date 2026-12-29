<?php
if(($user['role']??'')!=='super_admin')return;
$pmsPages=['pms'=>'Performance dashboard','performance'=>'Goals & KPIs','reviews'=>'Performance reviews'];
?>
<details class="attendance-navigation" <?=isset($pmsPages[$page])?'open':''?>>
 <summary>▦ <span>Performance &amp; PMS</span></summary>
 <div><?php foreach($pmsPages as $slug=>$text)fnav($slug,$text);?></div>
</details>
