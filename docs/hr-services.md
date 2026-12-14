# HR services and recruitment

The HR services sidebar opens a role-specific directory. Super Admin sees the administrative registers. Employees see only their assigned items, personal requests, published policies, personal recognition and existing employee services. This release does not change the payroll, biometric or attendance engines. No additional migration is needed on a system that already has the HR suite and Recruitment 008 installed. An administrator can run the existing Recruitment setup separately if needed.

## Operating guide

* Use the dashboard to check overdue dates and the next 30 days. Employees can update assigned onboarding and learning tasks. HR verifies certificates independently. Deadlines are displayed in the portal, with no outgoing reminder emails.
* Employees can submit project time, expense, travel and benefit requests. The current employee ID and Pending state come from the server. HR reviews submissions and can record payment for approved expenses. No amounts flow to payroll. Project hours cannot exceed 24 hours for one person on a date across pending and approved projects.
* Publish a handbook version and have employees acknowledge it in Policies. HR sees the number of employee acknowledgements for the current version. Review document renewals via People. Document ownership stays fixed in the register.
* Keep probation, headcount, succession, compensation reviews and engagement follow-up with Super Admin. These are planning records. They never grant access, change employment, alter a salary or collect an anonymous survey.
* Use Recruitment to add a candidate, link to an open job and shortlist the application. Schedule and complete an interview before selecting the applicant. HR records the assessment under the signed-in administrator's identity. The assigned interviewer is tracked separately. Record a draft offer, approval, external delivery and response. No messages are sent. An accepted offer can be marked hired subject to the vacancy count. Create the employee separately through People, then assign onboarding tasks. No account or employee salary is created automatically.

## Scope and rollout

Only the existing Super Admin role operates the hiring pipeline. Decisions are audited. There is no delegated hiring team, mandatory second approver, interview calendar integration, automated provisioning, electronic signature or disbursement. The shared register shows the latest 1,000 rows by module. Recruitment lists have server-side pagination and search. An employee can view only their own records, apart from published company material. New validation requires new submissions to begin pending and protects the employee and submitted details when a decision is recorded.

Test on a separate environment using the repository's existing disposable database workflow. Check employee isolation and forced password setup, desktop and mobile navigation, and a synthetic hire from open position to acceptance. Preserve any records created after launch when reverting the branch. Reverting cannot undo recorded business decisions.
