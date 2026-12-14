"""HTTP regression checks against the isolated CI database, never production."""
import os, re, subprocess, time, urllib.request, urllib.parse, http.cookiejar
assert os.environ.get('DB_NAME') == 'peopleflow_ci'
base='http://127.0.0.1:8087/'
log=open('/tmp/peopleflow-http-test.log','w')
server=subprocess.Popen(['php','-S','127.0.0.1:8087','-t','.'],stdout=log,stderr=log)
def client(): return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def get(c,path):
 with c.open(base+path) as r: return r.geturl(),r.read().decode()
def post(c,path,values):
 with c.open(base+path,urllib.parse.urlencode(values).encode()) as r: return r.geturl(),r.read().decode()
def token(html): return re.search(r'name="csrf" value="([^"]+)"',html).group(1)
def login(username):
 c=client();_,h=get(c,'login.php');url,h=post(c,'login.php',{'csrf':token(h),'email':username,'password':'User@123'});assert 'login.php' not in url,(username,h[:200]);return c,url,h
try:
 for _ in range(50):
  try:get(client(),'login.php');break
  except OSError:time.sleep(.1)
 admin,_,_=login('test.admin')
 pages=['overview','employees','employment','devices','mapping','shifts','roster','holidays','balances','leave_policy','restricted','jobs','recruitment','interviews','offers','onboarding','exit_tasks','performance','reviews','pip','assets','access','policies','tasks','documents','expenses','settings','departments','designations','attendance','monthly','raw_logs','sync','reports','leaves','regularisation','helpdesk','announcements','offboarding','system']
 for page in pages:
  if page in ['devices','mapping','raw_logs','sync']:
   try:get(admin,'super-admin.php?page='+page);raise AssertionError('Biometric OFF route accessible')
   except urllib.error.HTTPError as e:assert e.code==403
   continue
  _,h=get(admin,'super-admin.php?page='+page)
  assert 'Fatal error' not in h and 'Parse error' not in h,page
 emp,_,_=login('test.one')
 for route in ['super-admin.php?page=payroll_processing','super-admin.php?page=payroll_loans','payslip.php']:
  try:get(admin,route);raise AssertionError('Retired payroll route accessible: '+route)
  except urllib.error.HTTPError as e:assert e.code==410,(route,e.code)
 emp,_,_=login('test.one');_,h=get(emp,'employee.php?page=employment');assert 'Private One' in h and 'Private Two' not in h
 _,h=get(emp,'employee.php?page=tasks');url,h=post(emp,'employee.php?page=tasks',{'csrf':token(h),'action':'suite_save','employee_id':'3','title':'Forbidden write','status':'Completed'});assert 'requires administrator access' in h
 _,h=get(admin,'super-admin.php?page=tasks&new=1');post(admin,'super-admin.php?page=tasks',{'csrf':token(h),'action':'suite_save','employee_id':'2','title':'HTTP assigned task','status':'To do','due':'2026-10-01','priority':'Normal','instructions':'A synthetic test task'})
 _,h=get(emp,'employee.php?page=tasks');assert 'HTTP assigned task' in h
 print('PASS: admin sections render, username login, employee record isolation, payroll visibility, rejected unauthorized write and persisted task.')
 # All operations are confined to peopleflow_ci and never contact an applicant.
 subprocess.run(['php','tests/hr_recruitment.php'],check=True)
 for k in ['candidates','applications','interviews','offers']:
  _,h=get(admin,'super-admin.php?page=recruitment_'+k)
  assert 'data-ats="'+k+'"' in h and 'Test Candidate' in h and 'Warning:' not in h and 'Planned feature' not in h,(k,h[-320:])
 _,h=get(admin,'super-admin.php?page=hr_services')
 assert 'Deadlines &amp; renewals' in h and 'Training assignments' in h and 'Compensation reviews' in h and 'Warning:' not in h
 other,_,_=login('test.two')
 for page in ['training','certifications','skills','probation','project_time','benefit_requests','travel_requests','recognition','headcount','succession','pay_reviews','engagement_actions']:
  _,form=get(admin,'super-admin.php?page='+page+'&new=1')
  assert 'Save record' in form and 'Warning:' not in form,page
 for page in ['probation','pay_reviews','headcount','succession','engagement_actions']:
  try:get(emp,'employee.php?page='+page);raise AssertionError('Private module visible')
  except urllib.error.HTTPError as e:assert e.code==403
 def create(c,path,**data):
  _,h=get(c,path)
  return post(c,path,dict(action='suite_save',csrf=token(h),**data))[1]
 r=create(admin,'super-admin.php?page=training',title='Only One Training',due='2024-02-01',provider='Trainer',instructions='Learn',status='To do',employee_id='2')
 assert 'Only One Training' in r
 assert 'Only One Training' in get(emp,'employee.php?page=hr_services')[1]
 assert 'Only One Training' not in get(other,'employee.php?page=hr_services')[1]
 _,h=get(emp,'employee.php?page=training')
 rec=re.search(r'name="id" value="(\d+)"',h).group(1)
 _,h=post(emp,'employee.php?page=training',dict(action='suite_progress',status='Completed',version=1,id=rec,csrf=token(h)))
 assert 'Only One Training' not in get(emp,'employee.php?page=hr_services')[1]
 entry=dict(title='Time report Alpha',date='2024-03-12',project='Sample',hours='18',work='Test',employee_id='3',status='Approved')
 h=create(emp,'employee.php?page=project_time',**entry)
 assert 'Time report Alpha' in h and 'Pending' in h
 assert 'Time report Alpha' not in get(other,'employee.php?page=project_time')[1]
 assert 'exceed 24' in create(emp,'employee.php?page=project_time',**entry)
 _,h=get(admin,'super-admin.php?page=project_time')
 rec=re.search(r'page=project_time&amp;edit=(\d+)',h).group(1)
 assert 'cannot change owner' in create(admin,'super-admin.php?page=project_time',**entry,id=rec,version=1)
 entry['employee_id']='2'
 assert 'Approved' in create(admin,'super-admin.php?page=project_time',**entry,id=rec,version=1)
 assert 'record changed' in create(admin,'super-admin.php?page=project_time',**entry,id=rec,version=1)
 h=create(admin,'super-admin.php?page=recognition',title='Private kudos',employee_id='2',status='Draft',date='2025-03-01',value='Feedback',message='Private')
 assert 'Private kudos' in h and 'Private kudos' not in get(emp,'employee.php?page=recognition')[1]
 print('PASS: hiring screens, new services, private records, deadline resolution, project hours, owner and version checks.')
finally:
 server.terminate();server.wait(timeout=10);log.close()
 if __import__('sys').exc_info()[0]: print(open('/tmp/peopleflow-http-test.log').read())

