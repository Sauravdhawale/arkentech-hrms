<?php
if(PHP_SAPI!=='cli'||getenv('DB_NAME')!=='peopleflow_ci')exit('Disposable CI database only.');
require dirname(__DIR__).'/auth.php';
require dirname(__DIR__).'/includes/core-hr/service.php';
require dirname(__DIR__).'/includes/recruitment/service.php';
require dirname(__DIR__).'/includes/recruitment/pipeline.php';
function ats_check(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function ats_reject(callable $fn):void {
    try {$fn();} catch(InvalidArgumentException $e) {return;}
    throw new RuntimeException('Invalid transition accepted');
}
$db=db();$hr=['role'=>'super_admin','id'=>1];recruitment_migrate($db);
$before=$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$job=recruitment_job_save($db,$hr,['job_code'=>'ATS-T01','title'=>'Test Analyst','status'=>'Open','employment_type'=>'Full Time','description'=>'Test job']);
$person=['operation'=>'candidate','first_name'=>'Test','last_name'=>'Candidate','email'=>'ats@example.test'];
$save=fn($p,$v)=>ats_save($db,$hr,'recruitment_'.$p,$v);
ats_reject(fn()=>ats_save($db,['id'=>2,'role'=>'employee'],'recruitment_candidates',$person));
ats_reject(fn()=>$save('offers',$person));
$save('candidates',$person);
ats_reject(fn()=>$save('candidates',$person));
$cid=$db->query("SELECT id FROM recruitment_candidates WHERE email='ats@example.test'")->fetchColumn();
$link=['operation'=>'apply','candidate_id'=>$cid,'job_id'=>$job];
$save('applications',$link);
ats_reject(fn()=>$save('applications',$link));
$app=['application_id'=>$db->query("SELECT id FROM recruitment_applications WHERE job_id=".(int)$job)->fetchColumn()];
$advance=fn($old,$new)=>$save('applications',$app+['operation'=>'advance','previous'=>$old,'stage'=>$new]);
ats_reject(fn()=>$advance('Applied','Hired'));
$advance('Applied','Shortlisted');
ats_reject(fn()=>$advance('Applied','Rejected'));
$round=$app+['operation'=>'schedule','interview_date'=>date('Y-m-d',strtotime('+2 days')),'interviewer_id'=>1,'round_name'=>'Technical','start_time'=>'11:30'];
$save('interviews',$round);
ats_reject(fn()=>$save('interviews',$round));
ats_reject(fn()=>$advance('Interview','Selected'));
$iid=(int)$db->query('SELECT id FROM recruitment_interviews WHERE application_id='.(int)$app['application_id'])->fetchColumn();
$feedback=$app+['operation'=>'feedback','interview_id'=>$iid,'rating'=>4,'comments'=>'Test assessment','recommendation'=>'Proceed'];
ats_reject(fn()=>$save('interviews',$feedback));
$db->exec("UPDATE recruitment_interviews SET interview_date='2024-01-01' WHERE id=".$iid);
$save('interviews',$feedback);
ats_reject(fn()=>$save('interviews',$feedback));
$advance('Interview','Selected');
$offer=$app+['operation'=>'offer','ctc'=>'400000','terms'=>'Internal test draft','joining_date'=>date('Y-m-d',strtotime('+20 days')),'offer_expiry_date'=>date('Y-m-d',strtotime('+10 days'))];
$save('offers',$offer);
ats_reject(fn()=>$save('offers',$offer));
$oid=$db->query('SELECT id FROM recruitment_offers WHERE application_id='.(int)$app['application_id'])->fetchColumn();
$move=fn($before,$after)=>$save('offers',$app+['operation'=>'offer_status','offer_id'=>$oid,'status'=>$after,'previous'=>$before]);
ats_reject(fn()=>$move('Draft','Accepted'));
$move('Draft','Approved');$move('Approved','Sent');$move('Sent','Accepted');
$advance('Offer Accepted','Hired');
ats_reject(fn()=>$advance('Offer Accepted','Hired'));
ats_check($before===$db->query('SELECT COUNT(*) FROM users')->fetchColumn(),'Created unsolicited login');
ats_check((int)$db->query("SELECT COUNT(*) FROM hr_audit WHERE action LIKE 'recruitment.%'")->fetchColumn()>=11,'Missing audit events');
echo "PASS: recruitment access, duplicate checks, stage guards, interviews, recorded offer decisions and hire without new accounts.\n";
