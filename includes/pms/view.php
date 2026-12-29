<?php
if(($user['role']??'')!=='super_admin'){http_response_code(403);exit;}
if(!$pms){?><a class="button" href="?page=pms">Return to the dashboard</a><?php return;}
$report=$pms['data'];
$preview=$pms['preview'];
$month=$pms['month'];
function pms_metric(?float $number,string $key):string {
    if($number===null)return '—';
    return match($key){
        'staff'=>(string)(int)$number, 'rating'=>number_format($number,2), default=>number_format(100*$number,2).'%'
    };
}
function pms_detail_grid(array $fields):void {
    if(!$fields)return; ?>
    <dl class="pm-facts"><?php foreach($fields as $label=>$value):?>
        <div <?=strlen((string)$value)>45?'class="pm-long"':''?>><dt><?=h($label)?></dt><dd><?=h($value)?></dd></div>
    <?php endforeach;?></dl>
<?php }
function pms_columns(array $row,bool $team=false):void {
    foreach(['attendance'=>'Attendance','productivity'=>($row['team']??'')==='management'?'Team score':'Productivity','score'=>'Overall score','rating'=>'Rating'] as $key=>$label):?>
        <span class="pm-value pm-<?=h($key)?>"><span><?=h($label)?></span>
            <strong><?=pms_metric($row[$key],$key)?></strong>
            <?php if($team&&$key!=='rating'&&$row[$key]!==null):?>
                <progress aria-hidden="true" value="<?=min(100,round($row[$key]*100,2))?>" max="100"></progress>
            <?php elseif($key==='rating'&&$row[$key]!==null):?><small> / 5</small><?php endif;?>
        </span>
    <?php endforeach;
}
?>
<section class="pms" aria-label="Monthly performance">
<?php if(!$preview):?>
    <div class="pm-bar">
        <?php if($pms['periods']):?>
        <form method="get" class="pm-actions" action="super-admin.php">
            <input type="hidden" name="page" value="pms">
            <select aria-label="Report month" name="month" data-pm-month>
                <?php foreach($pms['periods'] as $period):?><option value="<?=h($period)?>" <?=$period===$month?'selected':''?>><?=h(pms_period($period))?></option><?php endforeach;?>
            </select>
            <button type="submit" class="button" data-pm-load>View month</button>
            <?php if($report):?><span class="pm-state">Private draft</span><?php endif;?>
        </form>
        <?php endif;?>
        <?php if($report):?>
        <div class="pm-actions">
            <details class="pm-export"><summary class="button">Export <span aria-hidden="true">⌄</span></summary>
                <div><?php foreach(['teams'=>'Teams CSV','staff'=>'Employees CSV','management'=>'Management CSV','copy'=>'Report copy (JSON)'] as $what=>$label):?>
                    <a download href="<?=h(pms_url(['month'=>$month,'download'=>$what]))?>"><?=h($label)?></a>
                <?php endforeach;?><small>Excludes private notes</small></div>
            </details>
            <button class="button primary" data-pm-import type="button" aria-expanded="false" aria-controls="pm-import">Import report</button>
        </div>
        <?php endif;?>
    </div>
    <section id="pm-import" class="pm-box pm-import" <?=$report?'hidden':''?>>
        <h2><?=$report?'Import a monthly report':'Add a monthly performance report'?></h2>
        <p>Choose the final Excel workbook with the Overview and team sheets. Save calculated results in Excel first. You can check the figures before saving a private draft.</p>
        <form method="post" enctype="multipart/form-data" action="<?=h(pms_url(['month'=>$month]))?>">
            <?php ftoken();?>
            <input type="hidden" name="action" value="pms_preview">
            <label>Monthly report (.xlsx, up to 8 MB)<input type="file" name="report" accept=".xlsx"></label>
            <details><summary>Use a report copy instead</summary>
                <label>Paste a report copy<textarea name="copy" spellcheck="false" autocomplete="off" rows="4" placeholder="Paste the contents of the JSON report copy"></textarea></label>
            </details>
            <button class="button primary" type="submit">Preview report</button>
        </form>
        <small>Super Admins only. Imports won’t change attendance, payroll or published reviews.</small>
    </section>
<?php else:?>
    <form class="pm-box pm-preview" method="post" action="<?=h(pms_url(['month'=>$month]))?>">
        <?php ftoken();?>
        <input type="hidden" name="confirmation" value="<?=h($pms['stage']['token'])?>">
        <div><h2>Preview · <?=h(pms_period($month))?></h2>
        <p>Only Super Admins can see this report. Saving it won’t update attendance, payroll or employee reviews.</p>
        <?php if($pms['stage']['id']):?>
            <label class="pm-revise"><input type="checkbox" name="revise" value="1"> Archive the existing draft with its notes and start a new version for this month.</label>
        <?php endif;?></div>
        <div class="pm-actions">
            <button type="submit" class="button primary" name="action" value="pms_save">Save private draft</button>
            <button type="submit" class="button" name="action" value="pms_cancel">Cancel</button>
        </div>
    </form>
<?php endif;?>
<?php if($report):
    $managers=$report['management']['people'];
    $summary=$report['summary'];
    $metrics=['staff'=>'Staff entries','attendance'=>'Attendance','productivity'=>'Productivity','score'=>'Overall score','rating'=>'Rating'];
    $views=['teams'=>['Teams',count($report['teams'])],'staff'=>['Employees',$summary['staff']],'management'=>['Management',count($managers)],'check'=>['Needs review',$report['warnings']]];
?>
    <div class="pm-stats" aria-label="Overview for <?=h(pms_period($month))?>">
        <?php foreach($metrics as $key=>$label):
            $before=$pms['previous']['summary'][$key]??null;?>
            <div class="pm-box pm-<?=h($key)?>">
                <span><?=h($label)?></span>
                <strong><?=pms_metric($summary[$key],$key)?><?php if($key==='rating'):?><small> / 5</small><?php endif;?></strong>
                <?php if($key==='staff'):?><small><?=count($report['teams'])?> teams</small>
                <?php elseif($before!==null&&$summary[$key]!==null):
                    $change=($summary[$key]-$before)*($key==='rating'?1:100);?>
                    <small><?=sprintf('%+.2f',$change)?><?=$key==='rating'?'':' pp'?> vs <?=h(date('M',strtotime($pms['prior'].'-01')))?></small>
                <?php endif;?>
            </div>
        <?php endforeach;?>
    </div>
    <div class="pm-box pm-results">
        <div class="pm-views" role="group" aria-label="Report views">
            <?php foreach($views as $view=>[$label,$count]):?>
            <button type="button" data-pm-view="<?=h($view)?>" aria-pressed="<?=$view==='teams'?'true':'false'?>"><?=h($label)?> <b><?=$count?></b></button>
            <?php endforeach;?>
        </div>
        <section data-pm-teams>
            <div class="pm-info"><h2>Team performance</h2><p>Open a team to see its targets, totals and scoring method.</p></div>
            <div class="pm-row pm-labels" aria-hidden="true"><span>Team</span><span>Attendance</span><span>Productivity</span><span>Overall score</span><span>Rating</span></div>
            <?php foreach($report['teams'] as $key=>$team):?>
            <details class="pm-entry">
                <summary class="pm-row">
                    <span class="pm-name"><?=h($team['name'])?><small><?=$team['staff']?> staff</small></span>
                    <?php pms_columns($team,true);?>
                </summary>
                <div class="pm-body">
                    <div class="pm-bar">
                        <div><h3>How this team is measured</h3><p><?=h(PMS_METHODS[$key])?></p></div>
                        <button class="button" type="button" data-pm-drill="<?=h($key)?>">View staff (<?=$team['staff']?>)</button>
                    </div>
                    <?php if($team['status']):?><p><?=h($team['status'])?></p><?php endif;?>
                    <?php pms_detail_grid($team['totals']);?>
                    <?php if($team['kpis']):?><h3>Database KPIs</h3>
                        <?php foreach($team['kpis'] as $kpi)pms_detail_grid($kpi);?>
                    <?php endif;?>
                </div>
            </details>
            <?php endforeach;?>
        </section>
        <section data-pm-roster hidden>
            <div class="pm-info" data-pm-help="staff"><h2>Employee performance</h2><p>Open an entry for work details, attendance and private notes.</p></div>
            <div class="pm-info" data-pm-help="management" hidden>
                <h2>Management performance</h2><p><?=h(PMS_METHODS['management'])?></p>
                <?php if($managers):?><p><?php foreach(['attendance'=>'Attendance','productivity'=>'Team score','score'=>'Overall score','rating'=>'Rating'] as $key=>$label):?>
                    <span class="pm-average"><?=h($label)?> <b><?=pms_metric($report['management']['summary'][$key],$key)?></b></span>
                <?php endforeach;?></p><?php endif;?>
            </div>
            <div class="pm-info" data-pm-help="check" hidden><h2>Rows to check in Excel</h2><p>Check the highlighted source rows. A missing value may be intentional. To update the figures, import a corrected workbook.</p></div>
            <div class="pm-filters">
                <input type="search" aria-label="Search report" placeholder="Search name, team or shift" data-pm-query>
                <select aria-label="Filter team" data-pm-team><option value="">All teams</option>
                    <?php foreach($report['teams'] as $id=>$t):?><option value="<?=h($id)?>"><?=h($t['name'])?></option><?php endforeach;?>
                    <option value="management">Management</option>
                </select>
                <span role="status" data-pm-count></span>
            </div>
            <div class="pm-row pm-labels" aria-hidden="true"><span>Name &amp; team</span><span>Attendance</span><span data-pm-prod>Productivity</span><span>Overall score</span><span>Rating</span></div>
            <?php foreach(array_merge($report['people'],$managers) as $person):
                $key=$person['team'].'-'.$person['row'];
                $group=$person['team']==='management'?'management':'staff';
                $sub=implode(' · ',array_filter([$person['unit']?:PMS_TEAMS[$person['team']],$person['role'],$person['shift']]));
                $notes=$pms['notes'][$key]??[];
            ?>
            <details class="pm-entry" id="entry-<?=h($key)?>" data-pm-group="<?=$group?>" data-team="<?=h($person['team'])?>" data-review="<?=$person['issues']?'1':'0'?>">
                <summary class="pm-row">
                    <span class="pm-name"><?=h($person['name'])?><small><?=h($sub)?></small>
                        <?php if($person['issues']):?><span class="pm-flag">Needs review</span><?php endif;?>
                        <?php if($notes):?><small><?=count($notes)?> private <?=count($notes)===1?'note':'notes'?></small><?php endif;?>
                    </span>
                    <?php pms_columns($person);?>
                </summary>
                <div class="pm-body">
                    <h3><?=h(PMS_TEAMS[$person['team']])?> · Excel row <?=$person['row']?></h3>
                    <?php foreach($person['issues'] as $issue):?><p class="pm-flag"><?=h($issue)?></p><?php endforeach;?>
                    <?php pms_detail_grid($person['fields']);?>
                    <?php if(!$preview):?>
                    <h3>Private review notes</h3>
                    <?php foreach($notes as $note):?><div class="pm-comment"><small><?=h($note['by'])?> · <?=h($note['at'])?></small><p><?=h($note['text'])?></p></div><?php endforeach;?>
                    <form method="post" class="pm-note" action="<?=h(pms_url(['month'=>$month]))?>">
                        <?php ftoken();?>
                        <input type="hidden" name="action" value="pms_note">
                        <input type="hidden" name="person" value="<?=h($key)?>">
                        <input type="hidden" name="id" value="<?=(int)$pms['record']['id']?>">
                        <input type="hidden" name="version" value="<?=(int)$pms['record']['version']?>">
                        <label>Add a note for Super Admins<textarea name="note" maxlength="1000" rows="2" required placeholder="What needs checking or follow-up?"></textarea></label>
                        <button type="submit" class="button">Save private note</button>
                    </form>
                    <?php endif;?>
                </div>
            </details>
            <?php endforeach;?>
            <p class="pm-empty" data-pm-empty hidden>No matching entries.</p>
        </section>
    </div>
    <p class="pm-caption">Figures follow the saved Excel results. A dash means no value was provided. Management is separate from the staff overview.</p>
<?php endif;?>
</section>
