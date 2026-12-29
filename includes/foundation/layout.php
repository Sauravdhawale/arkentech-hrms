<?php
require_once __DIR__.'/request-links.php';
function admin_initial(string $name):string {
    return preg_match('/^\X/u',trim($name),$first)?strtoupper($first[0]):'';
}
function fi(string $name):string {$icons=['overview'=>'▦','employees'=>'♙','settings'=>'⚙','departments'=>'▤','designations'=>'◇','roles'=>'◎','account'=>'◉'];return $icons[$name]??'↗';}
function fnav(string $key,string $label):void {global $page;echo '<a href="?page='.h($key).'" '.($page===$key||($key==='punch_log'&&$page==='raw_logs')||($key==='employees'&&str_starts_with($page,'employee-'))?'class="selected" aria-current="page"':'').'><span aria-hidden="true">'.fi($key).'</span>'.h($label).'</a>';}
function field(string $key,string $label,array $v,string $type='text',bool $required=false,int $max=190):void {echo '<label>'.h($label).($required?' <span aria-label="required">*</span>':'').'<input type="'.h($type).'" name="'.h($key).'" value="'.h($v[$key]??'').'" maxlength="'.$max.'" '.($required?'required':'').'></label>';}
function choose(string $key,string $label,array $v,array $options):void {echo '<label>'.h($label).'<select name="'.h($key).'">';foreach($options as $o)echo '<option '.(($v[$key]??'')===$o?'selected':'').'>'.h($o).'</option>';echo '</select></label>';}
function fbadge(string $text,bool $ok=true):void {echo '<span class="badge '.($ok?'':'muted-badge').'">'.h($text).'</span>';}
$settingsSections=['leave_routes'=>'Leave Approval Routes','settings'=>'Company Profile','departments'=>'Departments','designations'=>'Designations','roles'=>'Roles & Permissions','attendance_settings'=>'Attendance Mode','shifts'=>'Shifts','shift_defaults'=>'Default Shifts','time_policies'=>'Time Policies','biometric_integration'=>'Biometric Integration','company_calendar'=>'Company Calendar','roster'=>'Employee Shift Assignments','holidays'=>'Holidays'];

$inSettings=isset($settingsSections[$page]);$settingsAllowed=[];foreach($settingsSections as $key=>$label)if(can($pdo,$user,$pages[$key][1])&&(!in_array($key,['devices','mapping','sync','raw_logs'],true)||att_biometric_enabled($pdo)))$settingsAllowed[$key]=$label;
$hasLogo=$installed?(bool)$pdo->query("SELECT id FROM hr_media WHERE purpose='company_logo' LIMIT 1")->fetchColumn():false;
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($pages[$page][0])?> · PeopleFlow</title><link rel="stylesheet" href="assets/foundation.css?v=<?=filemtime(dirname(__DIR__,2).'/assets/foundation.css')?>"><script src="assets/foundation.js?v=<?=filemtime(dirname(__DIR__,2).'/assets/foundation.js')?>" defer></script><link rel="stylesheet" href="assets/tables.css?v=<?=filemtime(__DIR__.'/../../assets/tables.css')?>"><script src="assets/tables.js?v=<?=filemtime(__DIR__.'/../../assets/tables.js')?>" defer></script><link rel="stylesheet" href="assets/settings-workspace.css?v=2"><?php if(!empty($suiteLayout)):?><link rel="stylesheet" href="assets/admin-modules.css?v=<?=filemtime(__DIR__.'/../../assets/admin-modules.css')?>"><script src="assets/admin-modules.js?v=<?=filemtime(__DIR__.'/../../assets/admin-modules.js')?>" defer></script><?php endif;?><link rel="stylesheet" href="assets/admin-audit.css?v=1"><script src="assets/shift-preview.js?v=1" defer></script><link rel="stylesheet" href="assets/payroll.css"><link rel="stylesheet" href="assets/payroll-four.css"><?php require dirname(__DIR__).'/theme-assets.php';?><link rel="stylesheet" href="assets/admin-workspace.css?v=<?=filemtime(__DIR__.'/../../assets/admin-workspace.css')?>">
<script src="assets/admin-workspace.js?v=<?=filemtime(__DIR__.'/../../assets/admin-workspace.js')?>" defer></script>
<?php if($page==='pms'):?>
<link rel="stylesheet" href="assets/pms.css?v=<?=filemtime(__DIR__.'/../../assets/pms.css')?>">
<script src="assets/pms.js?v=<?=filemtime(__DIR__.'/../../assets/pms.js')?>" defer></script>
<?php endif;?>
</head><body class="shrms-ui has-app-shell admin-shell" data-section="<?=h($page)?>">
<aside class="sidebar" id="navigation"><a class="brand" href="index.php"><b>p.</b><span>peopleflow<small>ARKENTECH HRMS</small></span></a><div class="company-switch"><?php if($hasLogo):?><img src="media.php" alt="Company logo"><?php else:?><span class="company-icon">▥</span><?php endif;?><span><?=h($company['name'])?><small>People & culture</small></span></div><p class="nav-caption">WORKSPACE</p><nav aria-label="Main navigation"><?php foreach(['overview','employees'] as $key)if(can($pdo,$user,$pages[$key][1]))fnav($key,$key==='overview'?'Overview':'People');require dirname(__DIR__).'/attendance/navigation.php';require dirname(__DIR__).'/payroll/navigation.php';require dirname(__DIR__).'/recruitment/navigation.php';require __DIR__.'/additional-navigation.php';?><p class="nav-caption">ADMINISTRATION</p><?php if($settingsAllowed):?><a href="?page=<?=h((isset($settingsAllowed['settings'])?'settings':array_key_first($settingsAllowed)))?>" <?=$inSettings?'class="selected" aria-current="true"':''?>><span aria-hidden="true">⚙</span>Company Settings</a><?php endif;?></nav><div class="sidebar-bottom"><?php fnav('account','My account');?><form method="post" action="logout.php"><?php ftoken();?><button class="logout-button">↪ <span>Sign out</span></button></form></div></aside>
<div class="app"><header class="topbar"><button class="icon-button menu-toggle" aria-label="Toggle navigation" aria-expanded="false" aria-controls="navigation">☰</button><span class="breadcrumb"><?=h($company['name'])?> <span>›</span> <strong><?=h($pages[$page][0])?></strong></span><div class="top-actions"><button type="button" class="my-punches-open" data-my-punches-open aria-haspopup="dialog">My punches</button><button class="icon-button" id="theme-toggle" aria-label="Toggle dark mode">◐</button><?php if($installed&&$user['role']==='super_admin')require __DIR__.'/notifications.php';?><a class="user-link" href="?page=account"><span class="avatar small"><?=h(admin_initial($user['name']))?></span><span><?=h($user['name'])?><small><?=$user['role']==='super_admin'?'Super Administrator':'Team workspace'?></small></span></a></div></header>
<?php require __DIR__.'/admin-navigation.php';?>
<main id="main">
<div class="page-heading">
 <div>
  <p class="eyebrow"><?=h(strtoupper($adminSection))?></p>
  <h1><?=h($inSettings?'Company Settings':($page==='overview'?'Good '.((int)date('H')<12?'morning':((int)date('H')<17?'afternoon':'evening')).', '.explode(' ',$user['name'])[0]:$pages[$page][0]))?></h1>
  <?php if($adminHint!==''):?><p class="subtitle"><?=h($adminHint)?></p><?php endif;?>
 </div>
 <?php if($installed&&$page==='employees'&&can($pdo,$user,'employees.create')):?>
 <div class="directory-buttons">
  <a class="button primary" href="?page=employee-add">+ Add employee</a>
  <button class="button" type="button" data-open-dialog="employee-csv-dialog">Bulk Add Employees</button>
  <a class="link" href="assets/employee-template.csv" download>Download CSV template</a>
 </div>
 <?php elseif($installed&&$page==='overview'):?>
 <nav class="home-shortcuts" aria-label="Quick actions">
  <?php foreach(['attendance'=>'Daily attendance','daily_work_status'=>'Attendance sheet','employee-add'=>'+ Add employee'] as $key=>$label):
    if(!can($pdo,$user,$pages[$key][1]))continue;?>
    <a class="button <?=$key==='employee-add'?'primary':''?>" href="?page=<?=h($key)?>"><?=h($label)?></a>
  <?php endforeach;?>
 </nav>
 <?php endif;?>
</div>
<?php if($notice):?><div class="alert success" role="status"><?=h($notice)?></div><?php endif;?><?php if($error):?><div class="alert error" role="alert"><?=h($error)?></div><?php endif;?>
<?php if(!$installed):?><section class="card empty-state"><h2>Set up the Phase 1 foundation</h2><p>This adds company settings, employee profiles and configurable roles, preserving your existing users and records.</p><form method="post"><?php ftoken();?><input type="hidden" name="action" value="install_foundation"><button class="button primary">Install Phase 1 database</button></form></section><?php else:
if($inSettings):
$settingGroups=['General'=>['settings'],'Organization'=>['departments','designations'],'Attendance'=>['attendance_settings','shifts','shift_defaults','roster','time_policies','biometric_integration'],'Calendar'=>['holidays','company_calendar'],'Access Control'=>['roles','leave_routes']];
$availableGroups=[];$activeGroup='';foreach($settingGroups as $group=>$keys){$visible=array_values(array_filter($keys,fn($key)=>isset($settingsAllowed[$key])));if(!$visible)continue;$availableGroups[$group]=$visible;if(in_array($page,$visible,true))$activeGroup=$group;}
?><div class="settings-shell settings-workspace"><nav class="settings-menu" aria-label="Company settings sections">
<label class="settings-jump">Go to setting
 <select data-settings-jump><?php foreach($availableGroups as $group=>$keys):?>
  <optgroup label="<?=h($group)?>"><?php foreach($keys as $key):?>
   <option value="?page=<?=h($key)?>" <?=$page===$key?'selected':''?>><?=h($settingsAllowed[$key])?></option>
  <?php endforeach;?></optgroup>
 <?php endforeach;?></select>
</label><div class="settings-category-tabs" aria-label="Settings categories"><?php foreach($availableGroups as $group=>$keys):?><a class="settings-category" href="?page=<?=h($group===$activeGroup?$page:$keys[0])?>" <?=$group===$activeGroup?'aria-current="true"':''?>><?=h($group)?></a><?php endforeach;?></div><div class="settings-section-tabs" aria-label="<?=h($activeGroup)?> settings"><?php foreach($availableGroups[$activeGroup]??[] as $key):?><a href="?page=<?=h($key)?>" <?=$page===$key?'aria-current="page"':''?>><?=h($settingsAllowed[$key])?></a><?php endforeach;?></div></nav><div class="settings-content"><div class="settings-section-heading"><div><span class="settings-context"><?=h($activeGroup)?></span><h2><?=h($settingsSections[$page])?></h2></div></div><?php endif;
if($page==='pms'){require dirname(__DIR__).'/pms/view.php';}
elseif(!empty($suiteLayout)){echo '<div class="admin-module-content">';require dirname(__DIR__).'/workspace-content.php';echo '</div>';}elseif($page==='leave_routes')require dirname(__DIR__).'/ess/settings.php';elseif(isset($payPages[$page]))require dirname(__DIR__).'/payroll/view.php';elseif(isset($corePages[$page]))require dirname(__DIR__).'/core-hr/view.php';elseif(isset($recruitmentPages[$page]))require dirname(__DIR__).'/recruitment/view.php';elseif($page==='overview')require __DIR__.'/overview.php';elseif(str_starts_with($page,'employee'))require __DIR__.'/people.php';elseif(in_array($page,['settings','departments','designations','roles'],true))require __DIR__.'/settings.php';else require __DIR__.'/account.php';if($inSettings)echo '</div></div>';endif;?>
<footer class="page-footer">PeopleFlow · <?=h($company['name'])?></footer></main></div></body></html>








