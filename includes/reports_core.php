<?php
// Shared report logic. Used by admin/reports.php and teacher/reports.php.
const REPORT_TYPES = ['daily' => 'Daily', 'monthly' => 'Monthly', 'student' => 'Student-wise', 'subject' => 'Subject-wise'];

// Reads and VALIDATES the filters from the URL. Bad values fall back to safe defaults.
function report_filters(array $in, array $subjectIds, array $studentIds): array {
    $today = date('Y-m-d');
    $type  = array_key_exists($in['type'] ?? '', REPORT_TYPES) ? $in['type'] : 'daily';

    $date = $in['date'] ?? $today;
    if (!valid_date($date) || $date > $today) $date = $today;

    $month = $in['month'] ?? date('Y-m');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || $month > date('Y-m')) $month = date('Y-m');

    $from = $in['from'] ?? date('Y-m-d', strtotime('-30 days'));
    $to   = $in['to']   ?? $today;
    if (!valid_date($from)) $from = date('Y-m-d', strtotime('-30 days'));
    if (!valid_date($to))   $to   = $today;
    if ($from > $to) { [$from, $to] = [$to, $from]; }
    if ($to > $today) $to = $today;

    $subject = (int)($in['subject'] ?? 0);
    if (!in_array($subject, $subjectIds, true)) $subject = 0;
    $student = (int)($in['student'] ?? 0);
    if (!in_array($student, $studentIds, true)) $student = 0;

    return compact('type', 'date', 'month', 'from', 'to', 'subject', 'student');
}

// Builds the report. $teacherId = 0 means admin (all subjects); > 0 limits to that teacher's subjects.
function report_data(mysqli $conn, array $f, int $teacherId): array {
    $r = ['ready' => false, 'title' => '', 'sub' => '', 'headers' => [], 'rows' => [], 'msg' => '',
          'summary' => ['present' => 0, 'absent' => 0, 'total' => 0, 'pct' => 0]];
    $type = $f['type'];

    if ($type === 'student' && !$f['student']) { $r['msg'] = 'Choose a student to generate the report.'; return $r; }
    if ($type === 'subject' && !$f['subject']) { $r['msg'] = 'Choose a subject to generate the report.'; return $r; }

    $from = $f['from']; $to = $f['to'];
    if ($type === 'daily')   { $from = $to = $f['date']; }
    if ($type === 'monthly') { $from = $f['month'] . '-01'; $to = min(date('Y-m-t', strtotime($from)), date('Y-m-d')); }

    // ---- WHERE clause: every value is bound, nothing is pasted into the SQL ----
    $where  = ['(? = 0 OR a.subject_id IN (SELECT subject_id FROM teacher_subjects WHERE teacher_id = ?))',
               'a.attendance_date BETWEEN ? AND ?'];
    $types  = 'iiss';
    $params = [$teacherId, $teacherId, $from, $to];
    if ($type !== 'student' && $f['subject']) { $where[] = 'a.subject_id = ?'; $types .= 'i'; $params[] = $f['subject']; }
    if ($type === 'student')                  { $where[] = 'a.student_id = ?'; $types .= 'i'; $params[] = $f['student']; }

    // Counts only subjects the student is currently enrolled in (same rule as the dashboards)
    $base = "FROM attendance a
             JOIN students s ON s.id = a.student_id
             JOIN users u ON u.id = s.user_id
             JOIN subjects sub ON sub.id = a.subject_id
             JOIN student_subjects ss ON ss.student_id = a.student_id AND ss.subject_id = a.subject_id
             WHERE " . implode(' AND ', $where);

    if ($type === 'daily') {
        $sql = "SELECT a.attendance_date, s.roll_no, u.name, sub.subject_code, a.status $base
                ORDER BY sub.subject_code, s.roll_no";
    } elseif ($type === 'student') {
        $sql = "SELECT sub.subject_code, sub.subject_name, SUM(a.status = 'present') AS p, SUM(a.status = 'absent') AS ab, COUNT(*) AS t $base
                GROUP BY sub.id, sub.subject_code, sub.subject_name ORDER BY sub.subject_code";
    } else {   // monthly and subject-wise: one row per student
        $sql = "SELECT s.roll_no, u.name, SUM(a.status = 'present') AS p, SUM(a.status = 'absent') AS ab, COUNT(*) AS t $base
                GROUP BY s.id, s.roll_no, u.name ORDER BY s.roll_no";
    }
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // ---- titles ----
    $range = date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to));
    if ($type === 'daily')   { $r['title'] = 'Daily Attendance Report';   $r['sub'] = date('l, d M Y', strtotime($from)); }
    if ($type === 'monthly') { $r['title'] = 'Monthly Attendance Report'; $r['sub'] = date('F Y', strtotime($from)); }
    if ($type === 'student') {
        $n = (string)db_value($conn, 'SELECT u.name FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ?', 'i', [$f['student']]);
        $r['title'] = 'Student-wise Report'; $r['sub'] = $n . ' · ' . $range;
    }
    if ($type === 'subject') {
        $n = (string)db_value($conn, "SELECT CONCAT(subject_code, ' - ', subject_name) FROM subjects WHERE id = ?", 'i', [$f['subject']]);
        $r['title'] = 'Subject-wise Report'; $r['sub'] = $n . ' · ' . $range;
    }
    if ($f['subject'] && in_array($type, ['daily', 'monthly'], true)) {
        $code = (string)db_value($conn, 'SELECT subject_code FROM subjects WHERE id = ?', 'i', [$f['subject']]);
        $r['sub'] .= ' · ' . $code;
    }

    // ---- rows + summary. Last cell of every row is the status (used for the coloured badge) ----
    $P = 0; $A = 0;
    if ($type === 'daily') {
        $r['headers'] = ['Date', 'Roll No', 'Student', 'Subject', 'Status'];
        foreach ($data as $d) {
            $isP = $d['status'] === 'present';
            $isP ? $P++ : $A++;
            $r['rows'][] = [date('d M Y', strtotime($d['attendance_date'])), $d['roll_no'], $d['name'], $d['subject_code'], ucfirst($d['status'])];
        }
    } else {
        $r['headers'] = $type === 'student'
            ? ['Subject', 'Subject Name', 'Present', 'Absent', 'Total', 'Attendance %', 'Status']
            : ['Roll No', 'Student', 'Present', 'Absent', 'Total', 'Attendance %', 'Status'];
        foreach ($data as $d) {
            $p = (int)$d['p']; $ab = (int)$d['ab']; $t = (int)$d['t'];
            $P += $p; $A += $ab;
            $pct = calc_percentage($p, $t);
            $first = $type === 'student' ? [$d['subject_code'], $d['subject_name']] : [$d['roll_no'], $d['name']];
            $r['rows'][] = array_merge($first, [$p, $ab, $t, $pct . '%', $pct < LOW_ATTENDANCE_THRESHOLD ? 'Low' : 'OK']);
        }
    }
    $r['summary'] = ['present' => $P, 'absent' => $A, 'total' => $P + $A, 'pct' => calc_percentage($P, $P + $A)];
    $r['ready'] = true;
    return $r;
}

// Stops spreadsheet "formula injection": a cell starting with = + - @ would be run as a formula by Excel
function csv_cell($v): string {
    $v = (string)$v;
    return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
}

// Sends the report as a downloaded CSV file and stops the script
function send_csv(array $r): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendease_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // lets Excel read the file correctly
    $put = function (array $row) use ($out) { fputcsv($out, array_map('csv_cell', $row), ',', '"', ''); };

    $put([$r['title']]);
    $put([$r['sub']]);
    $put(['Generated on', date('d M Y, h:i A')]);
    $put([]);
    $put($r['headers']);
    foreach ($r['rows'] as $row) $put($row);
    $put([]);
    $put(['Total records', $r['summary']['total']]);
    $put(['Present', $r['summary']['present']]);
    $put(['Absent', $r['summary']['absent']]);
    $put(['Attendance %', $r['summary']['pct'] . '%']);
    fclose($out);
    exit;
}