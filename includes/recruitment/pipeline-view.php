<?php
require_once __DIR__.'/pipeline.php';
function ats_form(string $operation, array $ids=[],string $class='ats-line'):void {
    echo '<form method="post" class="'.h($class).'">';
    ftoken();
    foreach (['action'=>'recruitment_pipeline','operation'=>$operation]+$ids as $key=>$value) {
        echo '<input type="hidden" name="'.h($key).'" value="'.h($value).'">';
    }
}
function ats_options(string $field, string $label, array $options):void {
    echo '<label>'.h($label).'<select name="'.h($field).'" required><option value="">Choose…</option>';
    foreach ($options as $key=>$title) echo '<option value="'.h($key).'">'.h($title).'</option>';
    echo '</select></label>';
}
function ats_end(string $label):void {
    echo '<button class="button primary" type="submit">'.h($label).'</button></form>';
}
$descriptions=[
    'recruitment_candidates'=>['Add candidate','One candidate can apply to several job openings.'],
    'recruitment_applications'=>['Link to job','Shortlist an application, then schedule an interview. Complete a round before selecting the candidate.'],
    'recruitment_interviews'=>['Schedule interview','Use company time. Record your assessment after the scheduled start. No invitation will be sent.'],
    'recruitment_offers'=>['Create draft offer','Record approval and the response here. Mark as sent only after delivering the offer separately.']
];
[$title,$description]=$descriptions[$page];
$kind=substr($page,12);
$makeOptions=static fn($sql)=>$pdo->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
$names="CONCAT(c.first_name,' ',c.last_name,' · ',j.title,' / ',a.application_code)";
$joins=" FROM recruitment_applications a JOIN recruitment_candidates c ON c.id=a.candidate_id JOIN recruitment_jobs j ON j.id=a.job_id ";
$tables=[
 'candidates'=>["SELECT c.id,c.first_name,c.last_name,c.email,c.phone,c.source,c.candidate_code,c.skills,c.notes,c.created_at,c.status FROM recruitment_candidates c","CONCAT_WS(' ',c.first_name,c.last_name,c.email,c.candidate_code)"],
 'applications'=>["SELECT a.id,a.stage,a.status,a.applied_date,a.notes,$names AS title,
 (SELECT COUNT(*) FROM recruitment_interviews i WHERE i.application_id=a.id AND i.status='Scheduled') AS scheduled,
 (SELECT COUNT(*) FROM recruitment_interviews i WHERE i.application_id=a.id AND i.status='Completed') AS completed,
 (SELECT COUNT(*) FROM recruitment_offers o WHERE o.application_id=a.id) AS offers ".$joins,$names],
 'interviews'=>["SELECT i.*,u.name AS interviewer,f.comments,f.recommendation,f.overall_rating,$names AS title ".$joins."
 JOIN recruitment_interviews i ON i.application_id=a.id
 LEFT JOIN recruitment_interviewers ix ON ix.interview_id=i.id LEFT JOIN users u ON u.id=ix.user_id
 LEFT JOIN recruitment_interview_feedback f ON f.interview_id=i.id",$names],
 'offers'=>["SELECT o.*,$names AS title ".$joins." JOIN recruitment_offers o ON o.application_id=a.id",$names]
];
[$listSQL,$searchColumn]=$tables[$kind];
$term=substr(trim((string)($_GET['find']??'')),0,100);
$offset=max(0,min(1000000,(int)($_GET['offset']??0)));
$q=$pdo->prepare($listSQL." WHERE $searchColumn LIKE ? ORDER BY 1 DESC LIMIT 26 OFFSET ".$offset);
$q->execute(['%'.$term.'%']);
$list=$q->fetchAll(PDO::FETCH_ASSOC);
$nextBatch=count($list)>25;
$list=array_slice($list,0,25);
?>
<link rel="stylesheet" href="assets/hr-services.css?v=1">
<section class="card ats-board" data-ats="<?=h($kind)?>">
 <nav class="ats-tabs" aria-label="Hiring steps"><?php foreach(['jobs'=>'Job openings','candidates'=>'Candidates','applications'=>'Applications','interviews'=>'Interviews','offers'=>'Offers'] as $key=>$titleTab):?>
 <a href="?page=recruitment_<?=$key?>" <?=$key===$kind?'aria-current="page"':''?>><?=h($titleTab)?></a><?php endforeach;?></nav>
 <p class="muted"><?=h($description)?></p>
 <details class="ats-details" <?=$error||(!$list&&$term==='')?'open':''?>><summary>+ <?=h($title)?></summary>
 <?php if ($kind==='candidates'):
    ats_form('candidate',[],'ats-fields');
    field('first_name','First name',[],'text',true,100);
    field('last_name','Last name',[],'text',true,100);
    field('email','Email',[],'email',true);
    field('phone','Phone',[],'tel',false,40);
    field('source','Source',[],'text',false,50);
    field('skills','Skills',[],'text',false,2000);
    field('notes','Recruiter notes',[],'text',false,3000);
    ats_end('Save candidate');
 elseif($kind==='applications'):
    $candidates=$makeOptions("SELECT id,CONCAT(first_name,' ',last_name,' · ',candidate_code) FROM recruitment_candidates WHERE status='Active' ORDER BY first_name,last_name");
    $jobs=$makeOptions("SELECT id,CONCAT(title,' · ',job_code) FROM recruitment_jobs WHERE status='Open' ORDER BY title");
    if($candidates && $jobs){
        ats_form('apply',[],'ats-fields');
        ats_options('candidate_id','Candidate',$candidates);
        ats_options('job_id','Open position',$jobs);
        field('notes','Application notes',[],'text',false,3000);
        ats_end('Create application');
    }else echo '<p>Add an active candidate and an open job to start.</p>';
 elseif($kind==='interviews'):
    $options=$makeOptions("SELECT a.id,$names ".$joins." WHERE a.stage IN ('Shortlisted','Interview') AND a.status='Active' AND j.status='Open' ORDER BY a.id DESC");
    if($options){
        ats_form('schedule',[],'ats-fields');
        ats_options('application_id','Application',$options);
        ats_options('interviewer_id','Interviewer',$makeOptions('SELECT id,CONCAT(name," #",id) FROM users WHERE active=1 ORDER BY name'));
        field('round_name','Round name',[],'text',true,120);
        field('interview_date','Date',[],'date',true);
        field('start_time','Start time',[],'time',true);
        field('location','Location or meeting link',[],'text',false,500);
        ats_end('Schedule round');
    }else echo '<p>Shortlist an application to schedule a round.</p>';
 else:
    $options=$makeOptions("SELECT a.id,$names ".$joins." WHERE a.stage='Selected' AND a.status='Active' AND j.status='Open' AND NOT EXISTS(SELECT 1 FROM recruitment_offers o WHERE o.application_id=a.id) ORDER BY a.id DESC");
    if($options){
        ats_form('offer',[],'ats-fields');
        ats_options('application_id','Selected application',$options);
        echo '<label>Annual CTC (₹)<input type="number" step="0.01" min="0.01" required name="ctc"></label>';
        field('offer_expiry_date','Offer expires',[],'date',true);
        field('joining_date','Proposed joining date',[],'date',true);
        echo '<label>Offer terms<textarea name="terms" maxlength="5000" required></textarea></label>';
        ats_end('Save draft');
    }else echo '<p>Select a candidate after the interview to prepare an offer.</p>';
 endif;?>
 </details>
 <form class="ats-line" method="get"><input type="hidden" name="page" value="<?=h($page)?>">
 <label>Search <?=h($kind)?><input type="search" name="find" value="<?=h($term)?>" maxlength="100"></label><button class="button">Search</button>
 <?php if($term!==''):?><a href="?page=<?=h($page)?>">Clear</a><?php endif;?></form>
 <?php if(!$list):?><p class="muted"><?= $term!==''?'No matches. Try another name or code.':'No '.h($kind).' yet.'?></p><?php endif;?>
 <?php foreach($list as $row):?>
 <article class="ats-row"><div><strong><?=h($row['title']??($row['first_name'].' '.$row['last_name']))?></strong>
 <span class="badge"><?=h($row['stage']??$row['status'])?></span>
 <?php if($kind==='candidates'):?>
 <p><?=h($row['candidate_code'].' · '.$row['email'].' · '.$row['source'])?></p>
 <details><summary>Details</summary><p><?=nl2br(h(implode("\n",array_filter([$row['phone'],$row['skills'],$row['notes']]))?:'No further details'))?></p></details></div><a class="button" href="?page=recruitment_applications">Applications</a>
 <?php elseif($kind==='applications'):?>
 <p>Applied <?=h($row['applied_date'])?> · <?=(int)$row['completed']?> completed rounds · <?=(int)$row['scheduled']?> scheduled</p>
 <?php if($row['notes']):?><p><?=h($row['notes'])?></p><?php endif;?></div>
 <?php $moves=ats_stages()[$row['stage']]??[];
 if(!$row['completed'])$moves=array_diff($moves,['Selected']);
 if($row['status']==='Active' && !$row['scheduled'] && $moves && (!$row['offers']||$row['stage']==='Offer Accepted')){
    ats_form('advance',['application_id'=>$row['id'],'previous'=>$row['stage']]);
    ats_options('stage','Next stage',array_combine($moves,$moves));
    ats_end('Record stage');
 }
 if(in_array($row['stage'],['Shortlisted','Interview'],true))echo '<a class="button" href="?page=recruitment_interviews">Interviews</a>';
 if(in_array($row['stage'],['Selected','Offer Sent'],true))echo '<a class="button" href="?page=recruitment_offers">Offers</a>';
 if($row['stage']==='Hired'){echo '<a class="button" href="?page=onboarding">Onboarding tasks</a>';}
 elseif($row['stage']==='Offer Accepted'){echo '<small>Recording a hire here does not create a login or salary.</small>';}
 ?>
 <?php elseif($kind==='interviews'):?>
 <p><?=h($row['round_name'].' · '.$row['interview_date'].' '.substr($row['start_time'],0,5).' · '.$row['interviewer'])?></p>
 <p><?=h($row['location_meeting_link'])?></p>
 <?php if($row['comments']!==null):?><p><?=h($row['recommendation'].' · '.$row['overall_rating'].'/5 · '.$row['comments'])?></p><?php endif;?></div>
 <?php if($row['status']==='Scheduled'):
 $ids=['application_id'=>$row['application_id'],'interview_id'=>$row['id']];?>
 <details><summary>Record assessment</summary><?php ats_form('feedback',$ids,'ats-fields');
 ats_options('rating','Overall rating',[1=>1,2=>2,3=>3,4=>4,5=>5]);
 ats_options('recommendation','Recommendation',['Proceed'=>'Proceed','Hold'=>'Hold','Decline'=>'Decline']);
 echo '<label>Assessment<textarea name="comments" required maxlength="3000"></textarea></label>';
 ats_end('Complete interview');?></details>
 <details><summary>Cancel round</summary><?php ats_form('cancel',$ids);ats_end('Confirm cancellation');?></details>
 <?php endif;else:?>
 <p>₹<?=h(number_format((float)$row['ctc'],2))?> annual CTC · Expires <?=h($row['offer_expiry_date'])?> · Joining <?=h($row['joining_date'])?></p>
 <details><summary>Offer terms</summary><p><?=nl2br(h($row['terms']))?></p></details></div>
 <?php $moves=ats_offer_moves()[$row['status']]??[];
 if($moves){
    ats_form('offer_status',['application_id'=>$row['application_id'],'offer_id'=>$row['id'],'previous'=>$row['status']]);
    ats_options('status','Record decision',array_combine($moves,$moves));
    ats_end('Update status');
 }elseif($row['status']==='Accepted')echo '<a class="button" href="?page=recruitment_applications">Review hire</a>';
 endif;?>
 </article>
 <?php endforeach;?>
 <nav class="ats-line" aria-label="Results"><?php foreach(['Previous'=>$offset-25,'Next'=>$offset+25] as $caption=>$pos):
 if($pos<0||($pos>$offset&&!$nextBatch))continue;?><a class="button" href="?<?=h(http_build_query(['page'=>$page,'find'=>$term,'offset'=>$pos]))?>"><?=$caption?></a><?php endforeach;?></nav>
</section>
