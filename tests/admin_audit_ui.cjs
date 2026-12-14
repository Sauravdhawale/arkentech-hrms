/* Live-like workflows against the disposable CI database. Never production. */
const assert=require('node:assert/strict');
const {spawn,execFileSync}=require('node:child_process');
const {readFileSync,mkdirSync}=require('node:fs');
const {chromium}=require(process.env.UI_PLAYWRIGHT_PATH||'playwright');
assert.equal(process.env.DB_NAME,'peopleflow_ci');
const fixture=JSON.parse(execFileSync('php',['-r',`if(getenv('DB_NAME')!=='peopleflow_ci')exit(1);require 'auth.php';$db=db();$employee=(int)$db->query("SELECT id FROM users WHERE username='ess.applicant'")->fetchColumn();if(!$employee)exit(2);$q=$db->prepare("INSERT INTO hr_requests(user_id,kind,category,subject,details,start_date,end_date,status) VALUES(?,'regularisation','Attendance',?,'Missed scan: UI audit test','2026-02-02','2026-02-02',?)");for($i=0;$i<27;$i++)$q->execute([$employee,'UI audit correction '.$i,'Pending']);$q->execute([$employee,'UI audit reviewed','Approved']);echo json_encode(['employee'=>$employee,'pending'=>(int)$db->query("SELECT COUNT(*) FROM hr_requests WHERE kind='regularisation' AND status='Pending' AND user_id=".$employee)->fetchColumn()]);`],{encoding:'utf8'}));
const server=spawn('php',['-S','127.0.0.1:8101','-t','.'],{stdio:'ignore'}),base='http://127.0.0.1:8101';
(async()=>{let browser;try{
 for(let n=0;n<50;n++){try{if((await fetch(base+'/login.php')).ok)break;}catch{}await new Promise(r=>setTimeout(r,100));}
 browser=await chromium.launch({headless:true});const page=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(base+'/login.php');await page.locator('[name=email]').fill('test.admin');await page.locator('[name=password]').fill('Admin-Changed-2026!');await Promise.all([page.waitForURL(u=>!u.pathname.endsWith('/login.php')),page.locator('.login-submit').click()]);
 mkdirSync('/tmp/shrms-ui-screenshots',{recursive:true});
 async function healthy(){assert.ok(await page.locator('body').evaluate(e=>e.scrollWidth<=innerWidth+1),'Page overflow '+page.url());assert.equal(/Fatal error|Warning:|Workspace temporarily unavailable/.test(await page.locator('body').innerText()),false);}
 async function filterAttendance(status){
  await page.getByLabel('Request status').selectOption(status);
  await Promise.all([
   page.waitForURL(url=>url.searchParams.get('page')==='attendance_requests'&&url.searchParams.get('status')===status&&!url.searchParams.has('p')),
   page.getByRole('button',{name:'Apply filters',exact:true}).click()
  ]);
  await page.locator('#employee-requests .request-list').waitFor({state:'visible'});
  assert.equal(await page.getByLabel('Request status').inputValue(),status);
 }
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});await page.goto(base+'/super-admin.php?page=shifts');await healthy();
  await page.getByRole('button',{name:'+ Add Shifts',exact:true}).click();const form=page.locator('[data-shift-editor]');
  await form.locator('[name=start]').fill('09:00 AM');await form.locator('[name=end]').fill('06:00 PM');await form.locator('[name=break_hours]').fill('1');await form.locator('[name=break_remainder]').fill('0');await form.locator('[name=required_hours]').fill('8');
  assert.match(await form.locator('[data-shift-preview]').innerText(),/9h 00m scheduled.*8h 00m after break/);
  assert.match(await form.locator('[data-shift-preview]').innerText(),/same day/);
  await form.locator('[name=end]').fill('06:00 AM');assert.match(await form.locator('[data-shift-preview]').innerText(),/21h 00m/);assert.match(await form.locator('[data-shift-preview]').innerText(),/longer than 16 hours/);
  await form.locator('[name=start]').fill('06:00 PM');await form.locator('[name=end]').fill('03:00 AM');assert.match(await form.locator('[data-shift-preview]').innerText(),/Ends next day/);await healthy();
  await page.screenshot({path:'/tmp/shrms-ui-screenshots/shift-preview-'+width+'.png'});await page.keyboard.press('Escape');
  await page.goto(base+'/super-admin.php?page=attendance_requests&employee_id='+fixture.employee);await healthy();
  assert.equal(await page.locator('.request-item').count(),25);assert.equal(await page.getByLabel('Request status').inputValue(),'Pending');
  // count() is an immediate snapshot. Wait for the destination, including
  // its paging controls, before checking the number of remaining requests.
  const pagination=page.getByRole('navigation',{name:'Attendance request pages'});
  await Promise.all([
   page.waitForURL(url=>url.searchParams.get('p')==='2'&&url.searchParams.get('employee_id')===String(fixture.employee)),
   pagination.getByRole('link',{name:'Next',exact:true}).click()
  ]);
  await pagination.getByRole('link',{name:'Previous',exact:true}).waitFor({state:'visible'});
  assert.equal(await page.locator('.request-item').count(),fixture.pending-25);
  await filterAttendance('Approved');
  assert.ok((await page.locator('.request-list').innerText()).includes('UI audit reviewed'));
  await filterAttendance('Pending');
  await page.locator('.request-item>summary').first().click();
  assert.ok(await page.locator('.request-item[open] [name=check_in]').isVisible());await healthy();await page.screenshot({path:'/tmp/shrms-ui-screenshots/attendance-requests-'+width+'.png',fullPage:true});
  await page.goto(base+'/super-admin.php?page=payroll_payslips&month=2025-09');await healthy();
  await page.locator('.pay-row-issue>summary').first().click();assert.ok(await page.locator('.pay-issue-groups').first().isVisible());assert.ok(await page.getByRole('link',{name:'Download PDF',exact:true}).count());assert.equal(await page.getByText('Download text PDF',{exact:true}).count(),0);
  await page.screenshot({path:'/tmp/shrms-ui-screenshots/payroll-guidance-'+width+'.png',fullPage:true});
  await page.goto(base+'/super-admin.php?page=sync');await healthy();assert.ok(await page.getByRole('columnheader',{name:'Received at',exact:true}).count());assert.ok((await page.locator('main').innerText()).includes('Saved punches confirms receipt'));
  await page.screenshot({path:'/tmp/shrms-ui-screenshots/sync-history-'+width+'.png',fullPage:true});
 }
 await page.setViewportSize({width:1440,height:1000});
 await page.goto(base+'/super-admin.php?page=attendance_requests&employee_id='+fixture.employee);await page.locator('.request-item>summary').first().click();
 const first=page.locator('.request-item[open]');await first.locator('[name=decision]').selectOption('Rejected');await first.locator('[name=notes]').fill('CI test: insufficient information');await first.getByRole('button',{name:'Save decision',exact:true}).click();await healthy();
 await filterAttendance('Rejected');
 assert.match(await page.locator('.request-list').innerText(),/UI audit correction 26/);
 await page.goto(base+'/super-admin.php?page=recruitment_dashboard');
 const installRecruitment=page.getByRole('button',{name:'Install Recruitment database',exact:true});if(await installRecruitment.count())await installRecruitment.click();await healthy();
 for(const route of ['recruitment_candidates','recruitment_applications','recruitment_interviews','recruitment_offers']){await page.goto(base+'/super-admin.php?page='+route);assert.ok(await page.getByText('Planned feature',{exact:true}).isVisible());await healthy();}
 await page.goto(base+'/super-admin.php?page=employee-add');const department=page.locator('[name=department_id]'),designation=page.locator('[name=designation_id]');const available=await department.locator('option').evaluateAll(es=>es.filter(e=>e.value).map(e=>e.value));for(const id of available.slice(0,3)){await department.selectOption(id);assert.ok(await designation.locator('option').evaluateAll((es,id)=>es.every(e=>!e.value||e.hidden||e.disabled||e.dataset.department===id||e.dataset.legacyDepartment===id),id));}
 await page.goto(base+'/super-admin.php?page=settings');assert.equal(await page.getByRole('heading',{name:'Company Profile',exact:false}).count(),1);await healthy();
 // Verify the exact request is reachable even beyond the first page of a queue.
 const requests=JSON.parse(execFileSync('php',['-r',`if(getenv('DB_NAME')!=='peopleflow_ci')exit(1);
 require 'auth.php';$db=db();$u=(int)$db->query("SELECT id FROM users WHERE username='ess.applicant'")->fetchColumn();
 $id=(int)$db->query("SELECT MIN(id) FROM hr_requests WHERE subject='UI audit correction 0' AND status='Pending'")->fetchColumn();
 $db->exec("UPDATE hr_requests SET created_at='2000-01-01 00:00:00' WHERE id=".$id);
 $stmt=$db->prepare("INSERT INTO hr_requests(user_id,kind,category,subject,details,start_date,end_date) VALUES(?,?,?,?,'Only this request','2026-02-03','2026-02-03')");
 $stmt->execute([$u,'leave','CL','Targeted leave test']);$lid=$db->lastInsertId();
 $stmt->execute([$u,'helpdesk','HR','Targeted support test']);
 echo json_encode(['late'=>$id,'leave'=>$lid,'helpdesk'=>$db->lastInsertId()]);`],{encoding:'utf8'}));
 const routeURL=route=>base+'/super-admin.php?page='+route;
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:910});
  await page.goto(routeURL('overview'));await healthy();
  const item=page.locator('.home-request[href*="focus_request='+requests.late+'#"]');
  await item.click();
  await page.waitForURL(routeURL('attendance_requests&status=Pending&focus_request='+requests.late+'#employee-requests'));
  await page.locator('#employee-requests .request-item[open]').waitFor({state:'visible'});
  assert.equal(await page.locator('.request-item').count(),1);
  assert.equal(await page.locator('.request-item[open] [name=request_id]').inputValue(),String(requests.late));
  await page.getByRole('link',{name:'All pending requests',exact:true}).click();
  await page.waitForURL(routeURL('attendance_requests&status=Pending#employee-requests'));
  await healthy();
  await page.locator('#employee-requests .request-list').waitFor({state:'visible'});
  assert.equal(await page.locator('.request-item').count(),25);
  for(const kind of ['leave','helpdesk']){
   await page.goto(routeURL('overview'));
   await page.locator('.notification-toggle').click();
   const target=page.locator('.notification-item[href*="focus_request='+requests[kind]+'#"]');
   const expected=new URL(await target.getAttribute('href'),page.url()).href;
   await target.click();
   await page.waitForURL(expected);
   await page.locator('.review-context').waitFor({state:'visible'});
   await healthy();
   const form=page.locator(kind==='leave'?'.leave-list tbody form':'.request-card form');
   assert.equal(await form.count(),1);
   assert.equal(await form.locator('input[name=id]').inputValue(),requests[kind]);
   assert.equal(await page.locator('.review-context').count(),1);
   if(kind==='leave'){
    assert.equal(await page.locator('.leave-list details[open]').count(),1);
    assert.ok(await page.locator('.leave-list').evaluate(el=>el.parentElement.scrollWidth<=el.parentElement.clientWidth+1));
    await page.screenshot({path:'/tmp/shrms-ui-screenshots/leave-review-'+width+'.png'});
    let confirmation='';
    page.once('dialog',async dialog=>{confirmation=dialog.message();await dialog.dismiss();});
    await form.getByRole('button',{name:'Approve',exact:true}).click();
    assert.ok(confirmation.includes('Approve leave for')&&confirmation.includes('#'+requests.leave));
    assert.equal(await form.count(),1,'cancelling keeps the request open');
   }
  }
  await page.goto(routeURL('leaves&status=Pending&focus_request='+requests.late));
  assert.equal(await page.locator('.leave-list tbody form').count(),0);
  await page.goto(routeURL('leaves&from=2026-05-03&to=2026-05-01'));
  assert.match(await page.locator('.alert.error').innerText(),/end date/);
  await page.goto(routeURL('employees'));await healthy();
  await page.locator('[data-employee-select]').first().check();
  assert.match(await page.locator('[data-picked-count]').innerText(),/1 selected/);
  if(width===390){
   for(const el of ['.staff-list','.staff-list .actions','.staff-list .person']){
    assert.ok(await page.locator(el).first().evaluate(e=>e.getBoundingClientRect().right<=innerWidth+1),el);
   }
   await page.locator('.menu-toggle').click();await page.getByRole('button',{name:'Close navigation'}).click();
   assert.ok(await page.locator('#navigation').evaluate(e=>e.inert));
   await page.goto(routeURL('settings'));
   await page.locator('[data-settings-jump]').selectOption('?page=shifts');
   await page.waitForURL(routeURL('shifts'));
  }
  await page.goto(routeURL('overview'));await page.keyboard.press('Control+k');
  await page.locator('#ui-menu-query').fill('holidays');
  await page.keyboard.press('ArrowDown');
  assert.equal(await page.evaluate(()=>document.activeElement.getAttribute('href')),'?page=holidays');
  await page.keyboard.press('Enter');await page.waitForURL(routeURL('holidays'));
  await page.goto(routeURL('overview'));await page.locator('.ui-search-trigger').click();
  assert.equal(await page.locator('#ui-menu-query').inputValue(),'');
  await page.locator('#ui-menu-query').fill('missed punch');
  await page.keyboard.press('Enter');await page.waitForURL(routeURL('attendance_requests'));
  await page.goto(routeURL('overview'));await page.locator('#theme-toggle').click();await healthy();
  await page.screenshot({path:'/tmp/shrms-ui-screenshots/home-review-'+width+'.png'});
  await page.locator('#theme-toggle').click();
 }
 console.log('PASS: targeted review links, stale requests, filter validation, directory cards, mobile settings, keyboard search and dark mode.');
 assert.deepEqual(errors,[]);console.log('PASS: shift previews, correction filters/pagination/rejection, payroll guidance/download actions, sync labels, planned sections and employee department filtering at desktop/mobile widths.');
}finally{if(browser)await browser.close();server.kill();}})().catch(e=>{console.error(e);process.exitCode=1;});
