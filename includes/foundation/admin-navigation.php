<?php
// This directory supplements the visible sidebar. Derive each destination from
// the same permission and feature checks as the page that displays its link.
$adminGroups=[
 'Performance & PMS'=>['pms','performance','reviews'],
 'People'=>['employees','employee-add','employee-view','employee-edit'],
 'Attendance'=>['attendance_dashboard','attendance','attendance_requests','attendance_history','manual_attendance','attendance_exceptions','monthly','daily_work_status'],
 'Biometric devices'=>['devices','cloud_biometric','mapping','punch_log','sync','raw_logs'],
 'Leave'=>['leaves','leave_history','leave_policy','balances'],
 'Payroll'=>['payroll_dashboard','payroll_payslips','payslip_settings','salary_components'],
 'Recruitment'=>['recruitment_dashboard','recruitment_jobs','recruitment_candidates','recruitment_applications','recruitment_interviews','recruitment_offers']
];
$adminSection=$inSettings?'Company settings':'Workspace';
foreach($adminGroups as $section=>$routes)if(in_array($page,$routes,true))$adminSection=$section;
$adminGuide=[
 'pms'=>'Only Super Admins can see these monthly results.',
 'performance'=>'Set measurable goals and track actual results. Employees can see their assigned goals.',
 'reviews'=>'Draft individual feedback here. Employees see a review only after it is published.',
 'overview'=>date('l, j F Y'),
 'employees'=>'Find a person by name or employee ID.'.($user['role']==='super_admin'?' Use the checkboxes for bulk actions.':''),
 'employee-add'=>'Enter personal and employment details. Required fields have an asterisk.',
 'employee-edit'=>'Review the employee’s details, then save your changes.',
 'employee-view'=>'View personal information, work details and available documents.',
 'attendance_dashboard'=>'Review attendance for one date, department or shift.',
 'attendance'=>'Check who is working now or open a previous date.',
 'attendance_history'=>'Review past shifts and recorded working hours.',
 'manual_attendance'=>'Enter a missing attendance record for a specific workday.',
 'attendance_requests'=>'Review submitted corrections or open an employee’s timeline.',
 'daily_work_status'=>'Use the monthly grid to review and correct individual workdays.',
 'attendance_exceptions'=>'Compare actual punches with scheduled shift times.',
 'monthly'=>'Review attendance totals for the selected month.',
 'devices'=>'Check the last contact and saved punches for each device.',
 'mapping'=>'Match each device user ID to the correct employee.',
 'cloud_biometric'=>'Check deliveries from devices that send punches directly.',
 'punch_log'=>'Compare original device times with the processing result.',
 'sync'=>'Check when the portal received attendance data from the sender.',
 'leaves'=>'Review applications by date, employee or approval status.',
 'leave_history'=>'Find earlier applications and their decisions.',
 'leave_policy'=>'Manage leave types and entitlement rules.',
 'balances'=>'Review each employee’s available leave.',
 'payroll_dashboard'=>'Check the payroll month and any issues before publishing.',
 'payroll_payslips'=>'Select a month to review drafts and published payslips.',
 'payslip_settings'=>'Check how the payslip will look before saving the design.',
 'salary_components'=>'Choose a payroll setting below. Individual salaries are managed in People.',
 'recruitment_dashboard'=>'Review vacancies and hiring activity.',
 'recruitment_jobs'=>'Create a job opening or filter existing positions.',
 'account'=>'Manage your own sign-in details.',
 'helpdesk'=>'Review employee questions and record your decision.'
];
$adminHint=$inSettings?'Choose a category and section to manage your company.':($adminGuide[$page]??'');
$adminSearch=[];
foreach($settingsAllowed as $key=>$label)$adminSearch[$key]=[$label,'Company settings'];
foreach(['Leave'=>$adminGroups['Leave'],'Attendance'=>['manual_attendance','attendance_history','attendance_exceptions'],'Biometric devices'=>array_keys($biometricVisible??[]),'People'=>['employee-add']] as $section=>$routes){
 foreach($routes as $key){
  if(isset($pages[$key])&&can($pdo,$user,$pages[$key][1]))$adminSearch[$key]=[$pages[$key][0],$section];
 }
}
?>
<script type="application/json" id="admin-page-index"><?=json_encode($adminSearch,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS)?></script>
