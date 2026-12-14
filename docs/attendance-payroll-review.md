# Review attendance before publication

This change needs no schema migration, scheduler change or data backfill. The existing four payroll pages, rates, leave rules, employee access and published snapshots stay in place.

* An unmarked scheduled shift remains pending through the later of the end of its attendance date and its checkout collection window. For a shift ending at 03:00 with 120 minutes allowed, check again after 05:00 local time. This also applies to the unworked half of a partial leave day. A deliberate manual status still takes precedence.
* The Payslips page shows affected dates for pending corrections, undecided leave even when punches exist, and changes since the last calculation. Correct the source records first. Return a reviewed or approved month to draft if necessary and use **Update draft payslips**. Review revised deductions and totals before publishing.
* The backend rechecks selected drafts under the payroll transaction lock, and the monthly review, approval and finalization paths check all eligible drafts. A changed employee outside a selected subset does not invalidate that subset. A finalized entry retains its authoritative snapshot. For an already published month use the existing authorized adjustment or documented reopen workflow.
* An elapsed window does not prove the device uploaded every punch. Confirm the receiver and the last successful transfer before closing payroll. This guard does not recalculate salary revisions, infer new policies or prove statutory compliance.

## Staging checks

Run the existing HRMS checks workflow against a disposable database. Additional coverage in core_hr_calculations.php, payroll.php and payroll_selected.php includes overnight month-end, partial leave, manual status precedence, delayed punch corrections, stale runs and selected publication. Also review a synthetic overnight pay period in the UI. For rollback revert the code change before publication. No data conversion runs during deployment.
