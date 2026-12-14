<?php
/** Extend the existing HR record registry. No new storage or parallel employee master. */
function people_service_definitions(): array {
    $date=fn($label,$must=true)=>[$label,'date',$must];
    $text=fn($label,$must=true)=>[$label,'text',$must];
    $pick=fn($label,...$choices)=>[$label,'select',true,$choices];
    $note=['Notes','textarea',false];
    return [
        'training'=>['Training assignments','Learning','own',true,['To do','In progress','Completed'],[
            'provider'=>$text('Trainer or provider'),'due'=>$date('Complete by'),'instructions'=>['Learning instructions','textarea',true]]],
        'certifications'=>['Certificates','Learning','own',true,['In review','Verified','Expired'],[
            'issuer'=>$text('Issuer'),'from'=>$date('Issued on'),'expires'=>$date('Renew by',false),'notes'=>$note]],
        'skills'=>['Skill assessments','Learning','own',true,['Assessed','Development planned','Reassess'],[
            'level'=>$pick('Proficiency','Learning','Working knowledge','Independent','Expert'),'assessed'=>$date('Assessment date'),'due'=>$date('Next review',false),'evidence'=>$text('Assessment evidence')]],
        'probation'=>['Probation reviews','Employment','admin',true,['Scheduled','Extended','Confirmed','Closed'],[
            'reviewer'=>$text('Reviewer'),'due'=>$date('Review date'),'notes'=>['Review notes','textarea',false]]],
        'project_time'=>['Project timesheets','Project time','own',true,['Pending','Approved','Rejected'],[
            'date'=>$date('Work date'),'project'=>$text('Project or campaign'),'hours'=>['Hours','number',true],'work'=>['Work completed','textarea',true]]],
        'benefit_requests'=>['Benefit requests','Benefits','own',true,['Pending','Approved','Rejected'],[
            'benefit'=>$text('Benefit or plan'),'from'=>$date('Requested start'),'to'=>$date('Requested end',false),'notes'=>['Business details only. Leave out health and banking information.','textarea',false]]],
        'travel_requests'=>['Travel requests','Travel','own',true,['Pending','Approved','Rejected'],[
            'destination'=>$text('Destination'),'from'=>$date('Departure'),'to'=>$date('Return'),'budget'=>['Estimated cost (₹)','number',true],'purpose'=>$text('Business purpose')]],
        'recognition'=>['Recognition','Recognition','own',true,['Draft','Published'],[
            'date'=>$date('Recognition date'),'value'=>$text('Value or achievement'),'message'=>['Message for the employee','textarea',true]]],
        'headcount'=>['Headcount plans','Workforce planning','admin',false,['Proposed','Approved','Deferred','Closed'],[
            'team'=>$text('Department'),'positions'=>['Requested positions','number',true],'due'=>$date('Target start'),'owner'=>$text('Hiring manager'),'notes'=>$note]],
        'succession'=>['Succession plans','Workforce planning','admin',true,['Proposed','Developing','Ready','Closed'],[
            'role_name'=>$text('Target role'),'owner'=>$text('Review owner'),'due'=>$date('Review date'),'development'=>['Development plan','textarea',true]]],
        'pay_reviews'=>['Compensation reviews','Workforce planning','admin',true,['Scheduled','In review','Completed'],[
            'cycle'=>$text('Review cycle'),'reviewer'=>$text('Reviewer'),'due'=>$date('Review by'),'notes'=>['Decision notes only. Salary changes use the employee profile.','textarea',false]]],
        'engagement_actions'=>['Engagement actions','Culture','admin',false,['To do','In progress','Completed'],[
            'owner'=>$text('Owner'),'due'=>$date('Follow up by'),'theme'=>$text('Topic'),'notes'=>['Action and outcome. Use group feedback only.','textarea',true]]],
    ];
}
function people_service_groups(bool $admin): array {
    if (!$admin) return [
        'My work'=>['onboarding','tasks','project_time','expenses','travel_requests','benefit_requests'],
        'My development'=>['training','certifications','skills','performance','reviews','recognition'],
        'Company'=>['policies','documents','announcements','helpdesk']
    ];
    return [
        'Employment'=>['onboarding','probation','documents','exit_tasks','assets','access'],
        'Requests & support'=>['helpdesk','expenses','travel_requests','benefit_requests','project_time','tasks'],
        'Learning & performance'=>['training','certifications','skills','performance','reviews','pip'],
        'Planning & culture'=>['headcount','succession','pay_reviews','engagement_actions','recognition','announcements','policies','audit']
    ];
}
function people_service_pages(bool $admin): array {
    return array_merge(...array_values(people_service_groups($admin)));
}
function people_service_submission(string $module): bool {
    return in_array($module,['expenses','travel_requests','benefit_requests','project_time'],true);
}
function people_service_validate(PDO $db,string $module,array $data,string $status,?array $old,int $employee,int $actor):void {
    if ($module==='certifications' && !empty($data['expires']) && $data['expires']<$data['from']) {
        throw new InvalidArgumentException('The renewal date cannot precede issue.');
    }
    if ($module==='skills' && !empty($data['due']) && $data['due']<$data['assessed']) {
        throw new InvalidArgumentException('The next review must follow the assessment.');
    }
    if ($module==='headcount' && !preg_match('/^[1-9]\d{0,4}$/D',$data['positions'])) {
        throw new InvalidArgumentException('Enter a whole number of positions between 1 and 99,999.');
    }
    if (!people_service_submission($module)) return;
    if (!$old && $status!=='Pending') throw new InvalidArgumentException('New requests must start as Pending.');
    if ($old) {
        $moves=['Pending'=>['Pending','Approved','Rejected'],'Approved'=>$module==='expenses'?['Paid']:[]];
        if ($employee!==(int)$old['employee_id'] || !in_array($status,$moves[$old['status']]??[],true)) {
            throw new InvalidArgumentException('This request cannot change owner or move to that status.');
        }
        if ($status!=='Pending') {
            if ($actor===$employee) throw new InvalidArgumentException('You cannot approve your own request.');
            if ($data!==json_decode($old['data'],true)) throw new InvalidArgumentException('Review the submitted values without changing them.');
        }
    }
    if ($module==='expenses' && ((float)$data['amount']<=0 || !preg_match('/^\d+(?:\.\d{1,2})?$/D',$data['amount']))) {
        throw new InvalidArgumentException('Enter a positive expense with at most two decimal places.');
    }
    if ($module==='project_time') {
        if ($data['date']>date('Y-m-d') || (float)$data['hours']<=0 || (float)$data['hours']>24 || !preg_match('/^\d{1,2}(\.\d{1,2})?$/D',$data['hours'])) {
            throw new InvalidArgumentException('Enter a work date through today and more than zero hours, up to 24.');
        }
        $q=$db->prepare("SELECT data FROM hr_records WHERE employee_id=? AND module='project_time' AND status<>'Rejected' AND id<>?");
        $q->execute([$employee,(int)($old['id']??0)]);
        $units=(int)round((float)$data['hours']*100);
        foreach($q as $record) {
            $prior=json_decode($record['data'],true);
            if (($prior['date']??'')===$data['date']) $units+=(int)round((float)$prior['hours']*100);
        }
        if ($units>2400 && $status!=='Rejected') throw new InvalidArgumentException('Total project time for this day would exceed 24 hours.');
    }
}
/** The due list is informational. It never changes employment, document or payroll status. */
function people_service_due(string $module,string $status,array $data): ?string {
    if (in_array($status,['Completed','Returned','Revoked','Confirmed','Closed','Cancelled','Rejected','Lost','Expired'],true)) return null;
    $key=match ($module) {
        'access','certifications','documents'=>'expires',
        'onboarding','exit_tasks','probation','training','tasks','skills','pay_reviews','headcount','engagement_actions','succession','performance'=>'due',
        'pip'=>'to',
        default=>null
    };
    $when=$key?($data[$key]??''):'';
    $date=is_string($when)?DateTimeImmutable::createFromFormat('!Y-m-d',$when):false;
    return $date && $date->format('Y-m-d')===$when?$when:null;
}
