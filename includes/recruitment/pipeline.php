<?php
/** Internal tracker only. No external messages, employee accounts or salary writes. */
function ats_row(PDO $db, string $sql, array $params): array {
    $q=$db->prepare($sql);
    $q->execute($params);
    $row=$q->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new InvalidArgumentException('This record is unavailable or changed. Refresh and try again.');
    return $row;
}
function ats_stages(): array {
    return [
        'Applied'=>['Screening','Shortlisted','Rejected','Withdrawn'],
        'Screening'=>['Shortlisted','Rejected','Withdrawn'],
        'Shortlisted'=>['Rejected','Withdrawn'],
        'Interview'=>['Selected','Rejected','Withdrawn'],
        'Selected'=>['Rejected','Withdrawn'],
        'Offer Accepted'=>['Hired']
    ];
}
function ats_offer_moves(): array {
    return ['Draft'=>['Approved','Withdrawn'],'Approved'=>['Sent','Withdrawn'],'Sent'=>['Accepted','Declined','Withdrawn']];
}
function ats_require(bool $condition, string $reason): void {
    if (!$condition) throw new InvalidArgumentException($reason);
}
function ats_save(PDO $db, array $actor, string $page, array $input): string {
    $operations=[
        'candidate'=>'candidates','apply'=>'applications','advance'=>'applications',
        'schedule'=>'interviews','feedback'=>'interviews','cancel'=>'interviews',
        'offer'=>'offers','offer_status'=>'offers'
    ];
    $op=$input['operation']??'';
    ats_require(($actor['role']??'')==='super_admin' && is_string($op) && isset($operations[$op])
        && $page==='recruitment_'.$operations[$op],'Recruitment access required.');
    ats_require(recruitment_ready($db),'Set up Recruitment first.');
    $uid=(int)$actor['id'];
    $today=date('Y-m-d');
    $db->beginTransaction();
    try {
        // Serialize related candidate, job and stage transitions including duplicate checks.
        chr_lock($db);
        if ($op==='candidate') {
            $email=femail($input,'email');
            ats_require((bool)$email,'Enter the candidate’s email address.');
            $q=$db->prepare('SELECT id FROM recruitment_candidates WHERE email=? LIMIT 1 FOR UPDATE');
            $q->execute([$email]);
            ats_require(!$q->fetchColumn(),'An existing candidate uses this email. Link their application instead.');
            $q=$db->prepare('INSERT INTO recruitment_candidates(candidate_code,first_name,last_name,email,phone,source,skills,notes,created_by) VALUES (?,?,?,?,?,?,?,?,?)');
            $q->execute(['C-'.strtoupper(bin2hex(random_bytes(5))),ftext($input,'first_name',100,true),ftext($input,'last_name',100,true),
                $email,ftext($input,'phone',40),ftext($input,'source',50)?:'Other',ftext($input,'skills',2000),ftext($input,'notes',3000),$uid]);
            $record=(int)$db->lastInsertId();
        } elseif ($op==='apply') {
            $candidate=ats_row($db,"SELECT id,source FROM recruitment_candidates WHERE id=? AND status='Active' FOR UPDATE",[(int)($input['candidate_id']??0)]);
            $job=ats_row($db,"SELECT * FROM recruitment_jobs WHERE id=? AND status='Open' FOR UPDATE",[(int)($input['job_id']??0)]);
            ats_require((!$job['opening_date']||$job['opening_date']<=$today) && (!$job['closing_date']||$job['closing_date']>=$today),'The job is outside its application dates.');
            $q=$db->prepare('SELECT id FROM recruitment_applications WHERE candidate_id=? AND job_id=?');
            $q->execute([$candidate['id'],$job['id']]);
            ats_require(!$q->fetchColumn(),'This candidate is already linked to the job.');
            $db->prepare('INSERT INTO recruitment_applications(application_code,candidate_id,job_id,applied_date,source,notes,created_by) VALUES (?,?,?,?,?,?,?)')
                ->execute(['A-'.strtoupper(bin2hex(random_bytes(5))),$candidate['id'],$job['id'],$today,$candidate['source'],ftext($input,'notes',3000),$uid]);
            $record=(int)$db->lastInsertId();
        } else {
            $app=ats_row($db,"SELECT a.*,j.status job_status,j.vacancies,j.employment_type FROM recruitment_applications a JOIN recruitment_jobs j ON j.id=a.job_id WHERE a.id=? AND a.status='Active' FOR UPDATE",[(int)($input['application_id']??0)]);
            $aid=(int)$app['id'];
            $stage=$app['stage'];
            $record=$aid;
            $next=$stage;
            $action=$op;
            if ($op==='advance') {
                $next=ftext($input,'stage',40,true);
                ats_require(($input['previous']??'')===$stage && in_array($next,ats_stages()[$stage]??[],true),'The stage changed or this move is unavailable.');
                $q=$db->prepare("SELECT COUNT(*) FROM recruitment_interviews WHERE application_id=? AND status='Scheduled'");
                $q->execute([$aid]);
                ats_require(!(int)$q->fetchColumn(),'Complete or cancel open interviews first.');
                if ($stage==='Selected') {
                    $q=$db->prepare("SELECT COUNT(*) FROM recruitment_offers WHERE application_id=?");
                    $q->execute([$aid]);
                    ats_require(!(int)$q->fetchColumn(),'Use Offers to withdraw this offer.');
                }
                if ($next==='Selected') {
                    ats_row($db,"SELECT id FROM recruitment_interviews WHERE application_id=? AND status='Completed' LIMIT 1",[$aid]);
                }
                if ($next==='Hired') {
                    ats_row($db,"SELECT id FROM recruitment_offers WHERE application_id=? AND status='Accepted'",[$aid]);
                    $q=$db->prepare("SELECT COUNT(*) FROM recruitment_applications WHERE job_id=? AND stage='Hired'");
                    $q->execute([$app['job_id']]);
                    ats_require($app['job_status']==='Open' && (int)$q->fetchColumn()<(int)$app['vacancies'],'Check job status and available positions.');
                }
                $action=$next;
            } elseif ($op==='schedule') {
                ats_require(in_array($stage,['Shortlisted','Interview'],true) && $app['job_status']==='Open','Choose a shortlisted candidate for an open job.');
                $date=fdate($input,'interview_date');
                $start=ftext($input,'start_time',5,true);
                ats_require($date && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$start) && $date.' '.$start>=date('Y-m-d H:i'),'Choose a valid future interview time.');
                $interviewer=(int)($input['interviewer_id']??0);
                ats_row($db,'SELECT id FROM users WHERE id=? AND active=1',[$interviewer]);
                $q=$db->prepare("SELECT COUNT(*) FROM recruitment_interviews i LEFT JOIN recruitment_interviewers u ON u.interview_id=i.id
                    WHERE i.status='Scheduled' AND i.interview_date=? AND i.start_time=? AND (i.application_id=? OR u.user_id=?)");
                $q->execute([$date,$start,$aid,$interviewer]);
                ats_require(!(int)$q->fetchColumn(),'The interviewer or application already has this start time.');
                $round=ats_row($db,'SELECT COALESCE(MAX(round_no),0)+1 n FROM recruitment_interviews WHERE application_id=?',[$aid]);
                $db->prepare('INSERT INTO recruitment_interviews(application_id,round_no,round_name,interview_date,start_time,location_meeting_link,notes,created_by) VALUES(?,?,?,?,?,?,?,?)')
                    ->execute([$aid,$round['n'],ftext($input,'round_name',120,true),$date,$start,ftext($input,'location',500),'',$uid]);
                $record=(int)$db->lastInsertId();
                $db->prepare('INSERT INTO recruitment_interviewers(interview_id,user_id) VALUES(?,?)')->execute([$record,$interviewer]);
                $next='Interview';
            } elseif ($op==='feedback'||$op==='cancel') {
                $record=(int)($input['interview_id']??0);
                $meeting=ats_row($db,"SELECT * FROM recruitment_interviews WHERE id=? AND application_id=? AND status='Scheduled' FOR UPDATE",[$record,$aid]);
                ats_require($stage==='Interview','This interview is no longer open.');
                if ($op==='feedback') {
                    ats_require($meeting['interview_date'].' '.$meeting['start_time']<=date('Y-m-d H:i:s'),'The interview has not started.');
                    $rating=filter_var($input['rating']??0,FILTER_VALIDATE_INT);
                    $recommendation=ftext($input,'recommendation',30,true);
                    ats_require($rating>=1 && $rating<=5 && in_array($recommendation,['Proceed','Hold','Decline'],true),'Check the rating and recommendation.');
                    $db->prepare("INSERT INTO recruitment_interview_feedback(interview_id,interviewer_id,overall_rating,comments,recommendation,strengths,concerns) VALUES(?,?,?,?,?,'','')")
                        ->execute([$record,$uid,$rating,ftext($input,'comments',3000,true),$recommendation]);
                }
                $db->prepare('UPDATE recruitment_interviews SET status=? WHERE id=?')->execute([$op==='cancel'?'Cancelled':'Completed',$record]);
            } elseif ($op==='offer') {
                ats_require($stage==='Selected' && $app['job_status']==='Open','Choose a selected applicant for an open job.');
                $join=fdate($input,'joining_date');
                $expiry=fdate($input,'offer_expiry_date');
                $ctc=ftext($input,'ctc',15,true);
                ats_require($join && $expiry && $expiry>=$today && $join>=$expiry,'Set an expiry from today through the proposed joining date.');
                ats_require((bool)preg_match('/^\d{1,12}(\.\d{1,2})?$/D',$ctc) && (float)$ctc>0,'Enter annual CTC in rupees.');
                $q=$db->prepare('SELECT id FROM recruitment_offers WHERE application_id=?');
                $q->execute([$aid]);
                ats_require(!$q->fetchColumn(),'An offer already exists for this application.');
                $db->prepare('INSERT INTO recruitment_offers(application_id,employment_type,joining_date,offer_expiry_date,ctc,terms,created_by) VALUES(?,?,?,?,?,?,?)')
                    ->execute([$aid,$app['employment_type'],$join,$expiry,$ctc,ftext($input,'terms',5000,true),$uid]);
                $record=(int)$db->lastInsertId();
            } else {
                $offer=ats_row($db,'SELECT * FROM recruitment_offers WHERE application_id=? AND id=? FOR UPDATE',[$aid,(int)($input['offer_id']??0)]);
                $record=(int)$offer['id'];
                $status=ftext($input,'status',30,true);
                ats_require(($input['previous']??'')===$offer['status'] && in_array($status,ats_offer_moves()[$offer['status']]??[],true),'This offer has changed. Review its latest status.');
                if ($status!=='Withdrawn' && $status!=='Declined') {
                    ats_require($app['job_status']==='Open' && $offer['offer_expiry_date']>=$today,'The job is not open or the offer has expired.');
                }
                $db->prepare('UPDATE recruitment_offers SET status=? WHERE id=?')->execute([$status,$record]);
                $action='Offer '.$status;
                $next=match($status){'Approved'=>'Selected','Sent'=>'Offer Sent','Accepted'=>'Offer Accepted',default=>'Offer '.$status};
            }
            $closed=in_array($next,['Rejected','Withdrawn','Hired','Offer Declined','Offer Withdrawn'],true);
            $db->prepare('UPDATE recruitment_applications SET stage=?,status=?,last_action=? WHERE id=?')->execute([$next,$closed?'Closed':'Active',$action,$aid]);
        }
        faudit($db,$actor,'recruitment.'.$op.(isset($action)?'.'.strtolower(str_replace(' ','_',$action)):''),$record);
        $db->commit();
        return $op==='offer_status'?'Offer status recorded. No email was sent.':'Recruitment record saved.';
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
