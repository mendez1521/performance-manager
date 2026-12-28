<?php
/** Route submitted work to the designated reviewer or the employee's supervisor. */
function notify_work_submitted(string $kind, string $title, int $employeeId, int $assignmentId,
    int $reviewerEmployeeId, string $target, int $fallbackEmployeeId = 0): bool {
    if (!in_array($kind, ['task', 'objective', 'deliverable'], true) || $employeeId <= 0) return false;
    try {
        $company = (int)current_company_id();
        $actor = (int)(current_user()['id'] ?? 0);
        $userForEmployee = static function (int $id) use ($company): int {
            if ($id <= 0) return 0;
            return (int)Database::value(
                'SELECT u.id FROM employees e JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id
                 WHERE e.id=? AND e.company_id=? AND u.is_active=1', [$id, $company]
            );
        };
        $recipient = $reviewerEmployeeId !== $employeeId ? $userForEmployee($reviewerEmployeeId) : 0;
        if (!$recipient || $recipient === $actor) {
            $assignment = $assignmentId ? employee_assignment($assignmentId) : null;
            if (!$assignment || (int)$assignment['employee_id'] !== $employeeId) {
                $assignment = primary_employee_assignment($employeeId);
            }
            $reviewer = $assignment ? job_profile_reviewer($assignment) : null;
            $recipient = (int)($reviewer['user_id'] ?? 0);
        }
        if (!$recipient || $recipient === $actor) {
            $supervisorId = (int)Database::value(
                'SELECT supervisor_id FROM employees WHERE id=? AND company_id=?', [$employeeId, $company]
            );
            if ($supervisorId !== $employeeId) $recipient = $userForEmployee($supervisorId);
        }
        if (!$recipient || $recipient === $actor) $recipient = $userForEmployee($fallbackEmployeeId);
        if (!$recipient || $recipient === $actor) return false;
        $label = ucfirst($kind);
        return create_notification($recipient, $label . ' submitted for review',
            'The ' . $kind . ' "' . $title . '" was submitted. Please review the submission.',
            'package', $target);
    } catch (Throwable $error) {
        error_log('Performance Manager: submission notification failed.');
        return false;
    }
}
