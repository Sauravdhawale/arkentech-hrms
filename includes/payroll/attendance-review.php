<?php
/** A shared, read-only check. The official payroll snapshot remains unchanged. */
function pay_attendance_context(PDO $db, string $from, string $to): array {
    $ctx = chr_report_context($db, $from, $to);
    $pending = $db->prepare("SELECT user_id,start_date,COALESCE(end_date,start_date) AS day_end
        FROM hr_requests WHERE kind='regularisation' AND status='Pending'
        AND start_date<=? AND COALESCE(end_date,start_date)>=?");
    $pending->execute([$to,$from]);
    foreach ($pending as $request) {
        $first = max($from,$request['start_date']);
        $last = min($to,$request['day_end']);
        if ($first <= $last) {
            foreach (chr_dates($first,$last) as $day) {
                $ctx['corrections'][(int)$request['user_id']][$day] = true;
            }
        }
    }
    return $ctx;
}

function pay_attendance_day(array $ctx, array $employee, string $day): array {
    $row = chr_day($ctx,$employee,$day);
    $id = (int)$employee['user_id'];
    $row['correction_pending'] = !empty($ctx['corrections'][$id][$day]);
    $row['leave_pending'] = !empty($ctx['pending_leave'][$id][$day]);
    return $row;
}

function pay_day_issue(array $day): string {
    if (in_array($day['status'],['Not started','Not active'],true)) return '';
    if (!empty($day['correction_pending'])) return 'Attendance correction pending';
    if (!empty($day['leave_pending']) && !in_array($day['status'],['Leave Pending','Half Day Leave Pending'],true)) return 'Leave Pending';
    $note = (string)($day['note'] ?? '');
    if (in_array($day['status'],['Unscheduled','Review needed','Open','Pending','Check-out missing','Leave Pending','Half Day Leave Pending'],true)
        || $note === 'Check-out pending' || str_starts_with($note,'Punch recorded during approved leave')) {
        return $day['status'].($note !== '' ? ' — '.$note : '');
    }
    return '';
}

/** Normalize PDO numbers and JSON numbers. Descriptive notes and display names do not change pay. */
function pay_attendance_values(array $day): array {
    $values = [];
    foreach (['employee_id','shift_id','working_days','present','absent','leave','paid_leave','unpaid_leave',
        'holidays','week_offs','half_days','late_count','working_minutes','late_minutes','early_minutes','overtime_minutes'] as $key) {
        $values[$key] = (float)($day[$key] ?? 0);
    }
    foreach (['date','status','scheduled_in','scheduled_out','check_in','check_out','leave_codes'] as $key) {
        $values[$key] = (string)($day[$key] ?? '');
    }
    return $values;
}

/** One attendance context per run. Look only at unresolved drafts in the requested scope. */
function pay_attendance_changes(PDO $db, string $month, array $entries): array {
    $drafts = array_filter($entries, static fn($e) => !pay_entry_locked($e) && $e['exceptions']==='' && $e['status']!=='On Hold');
    if (!$drafts) return [];
    [$from,$to] = pay_month($month);
    $dates = chr_dates($from,$to);
    $ctx = pay_attendance_context($db,$from,$to);
    $changes = [];
    foreach ($drafts as $entry) {
        $id = (int)$entry['id'];
        $employee = foundation_employee($db,(int)$entry['employee_id']);
        if (!$employee || !$employee['active'] || $employee['employment_status']!=='Active' || !empty($employee['deleted_at'])) {
            $changes[$id][] = 'Employee eligibility needs review';
            continue;
        }
        $snapshot = json_decode($entry['snapshot'],true);
        $prior = $snapshot['daily_attendance'] ?? [];
        if (!is_array($prior) || count($prior)!==count($dates) || array_column($prior,'date')!==$dates) {
            $changes[$id][] = 'Incomplete attendance snapshot';
            continue;
        }
        foreach ($dates as $i=>$date) {
            $current = pay_attendance_day($ctx,$employee,$date);
            $issue = pay_day_issue($current);
            if ($issue !== '') {
                $changes[$id][] = $date.': '.$issue;
            } elseif (pay_attendance_values($current)!==pay_attendance_values($prior[$i])) {
                $changes[$id][] = $date.': Attendance changed after calculation';
            }
        }
    }
    return $changes;
}

function pay_require_current_attendance(PDO $db, array $run, ?array $entries=null): void {
    if ($entries===null) {
        $q=$db->prepare('SELECT id,employee_id,snapshot,status,published_at,exceptions FROM hr_payroll_entries WHERE run_id=? AND published_at IS NULL');
        $q->execute([$run['id']]);
        $entries=$q->fetchAll(PDO::FETCH_ASSOC);
    }
    $changes=pay_attendance_changes($db,$run['month'],$entries);
    if ($changes) {
        $first = reset($changes)[0];
        throw new InvalidArgumentException('Attendance needs review. '.$first.'. Resolve pending requests and update draft payslips before continuing.');
    }
}
