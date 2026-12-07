<?php
// Minimum attendance percentage. Change here and the whole project updates.
const LOW_ATTENDANCE_THRESHOLD = 75;

// Output escaping (prevents XSS). Use e($value) whenever printing database/user data.
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Attendance % = present / total x 100. Returns 0 when there are no classes (no division by zero).
function calc_percentage(int $present, int $total): float {
    if ($total <= 0) {
        return 0.0;
    }
    return round(($present / $total) * 100, 1);
}

// Extra consecutive classes a student must attend to reach 75%.
// Derived from (P + x) / (T + x) >= 0.75  ->  x >= 3T - 4P   (for a 75% threshold)
function classes_needed(int $present, int $total): int {
    if ($total <= 0 || calc_percentage($present, $total) >= LOW_ATTENDANCE_THRESHOLD) {
        return 0;
    }
    return max(0, 3 * $total - 4 * $present);
}

// ---------- Flash messages (shown once after a redirect) ----------
function set_flash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}
function show_flash(): void {
    if (empty($_SESSION['flash'])) return;
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $cls  = $f['type'] === 'success' ? 'success' : 'danger';
    $icon = $f['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation';
    echo '<div class="alert alert-' . $cls . ' alert-auto"><i class="fa-solid ' . $icon . ' me-2"></i>' . e($f['msg']) . '</div>';
}

// ---------- CSRF protection for forms ----------
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf'] ?? '') . '">';
}
function csrf_valid(): bool {
    return isset($_SESSION['csrf'], $_POST['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

// ---------- Search / sort / pagination helpers ----------
// Builds a link that keeps the current search, changing only the given values
function url_with(array $changes): string {
    return '?' . http_build_query(array_merge($_GET, $changes));
}
function sort_th(string $col, string $label, string $sort, string $dir): string {
    $newDir = ($sort === $col && $dir === 'asc') ? 'desc' : 'asc';
    $icon   = $sort === $col ? ($dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort';
    return '<a class="sort-link" href="' . e(url_with(['sort' => $col, 'dir' => $newDir, 'page' => 1])) . '">'
         . e($label) . ' <i class="fa-solid ' . $icon . ' ms-1 small"></i></a>';
}
function render_pagination(int $page, int $pages): void {
    if ($pages <= 1) return;
    echo '<nav><ul class="pagination pagination-sm justify-content-center mb-0 mt-3">';
    echo '<li class="page-item ' . ($page <= 1 ? 'disabled' : '') . '"><a class="page-link" href="' . e(url_with(['page' => $page - 1])) . '">&laquo;</a></li>';
    for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++) {
        echo '<li class="page-item ' . ($i === $page ? 'active' : '') . '"><a class="page-link" href="' . e(url_with(['page' => $i])) . '">' . $i . '</a></li>';
    }
    echo '<li class="page-item ' . ($page >= $pages ? 'disabled' : '') . '"><a class="page-link" href="' . e(url_with(['page' => $page + 1])) . '">&raquo;</a></li>';
    echo '</ul></nav>';
}

// ---------- Attendance helpers ----------
// True only for a real date written as YYYY-MM-DD (rejects 2026-02-31 etc.)
function valid_date(string $d): bool {
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

// Does this teacher teach this subject? Used to stop teachers touching other subjects.
function teacher_teaches(mysqli $conn, int $teacherId, int $subjectId): bool {
    $stmt = $conn->prepare('SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_id = ?');
    $stmt->bind_param('ii', $teacherId, $subjectId);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

// ---------- Data helpers (Part 4) ----------
// Returns one value from a query, e.g. a COUNT(*). Safe: values are bound, never pasted into SQL.
function db_value(mysqli $conn, string $sql, string $types = '', array $params = []) {
    $stmt = $conn->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    return $row[0] ?? 0;
}

// Per-subject present/total for ONE student. Counts only subjects the student is enrolled in.
function student_subject_stats(mysqli $conn, int $studentId): array {
    $sql = "SELECT sub.id, sub.subject_code, sub.subject_name,
              COUNT(a.id) AS total, COALESCE(SUM(a.status = 'present'), 0) AS present
            FROM student_subjects ss
            JOIN subjects sub ON sub.id = ss.subject_id
            LEFT JOIN attendance a ON a.subject_id = ss.subject_id AND a.student_id = ss.student_id
            WHERE ss.student_id = ?
            GROUP BY sub.id ORDER BY sub.subject_code";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $studentId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as &$r) { $r['total'] = (int)$r['total']; $r['present'] = (int)$r['present']; }
    return $rows;
}

// Students below the threshold, lowest first. $teacherId > 0 limits it to that teacher's subjects.
// The integers pasted into the SQL are cast with (int) / are constants, so they are safe.
function low_attendance_students(mysqli $conn, int $teacherId = 0, int $limit = 0): array {
    $join = $teacherId > 0
        ? 'JOIN teacher_subjects ts ON ts.subject_id = ss.subject_id AND ts.teacher_id = ' . (int)$teacherId : '';
    $lim  = $limit > 0 ? ' LIMIT ' . (int)$limit : '';
    $sql = "SELECT s.id, s.roll_no, u.name, COUNT(a.id) AS total, SUM(a.status = 'present') AS present
            FROM student_subjects ss
            $join
            JOIN students s ON s.id = ss.student_id
            JOIN users u ON u.id = s.user_id
            JOIN attendance a ON a.student_id = ss.student_id AND a.subject_id = ss.subject_id
            GROUP BY s.id, s.roll_no, u.name
            HAVING SUM(a.status = 'present') / COUNT(a.id) * 100 < " . LOW_ATTENDANCE_THRESHOLD . "
            ORDER BY SUM(a.status = 'present') / COUNT(a.id) ASC, u.name $lim";
    return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
}

// ---------- Low attendance per student AND subject (Phase 6) ----------
// $teacherId > 0 limits it to that teacher's subjects. Integers are cast, so the SQL is safe.
function low_subject_rows(mysqli $conn, int $teacherId = 0): array {
    $join = $teacherId > 0
        ? 'JOIN teacher_subjects ts ON ts.subject_id = ss.subject_id AND ts.teacher_id = ' . (int)$teacherId : '';
    $sql = "SELECT s.id AS student_id, s.roll_no, u.name, sub.id AS subject_id, sub.subject_code, sub.subject_name,
              COUNT(a.id) AS total, SUM(a.status = 'present') AS present
            FROM student_subjects ss
            $join
            JOIN students s ON s.id = ss.student_id
            JOIN users u ON u.id = s.user_id
            JOIN subjects sub ON sub.id = ss.subject_id
            JOIN attendance a ON a.student_id = ss.student_id AND a.subject_id = ss.subject_id
            GROUP BY s.id, s.roll_no, u.name, sub.id, sub.subject_code, sub.subject_name
            HAVING SUM(a.status = 'present') / COUNT(a.id) * 100 < " . LOW_ATTENDANCE_THRESHOLD . "
            ORDER BY SUM(a.status = 'present') / COUNT(a.id) ASC, u.name";
    return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
}

// ---------- Notification bell (real data only) ----------
function notification_info(mysqli $conn, string $role, int $profileId): array {
    $items = []; $count = 0; $link = '#'; $heading = 'Notifications';

    if ($role === 'admin' || $role === 'teacher') {
        $low   = low_attendance_students($conn, $role === 'teacher' ? $profileId : 0);
        $count = count($low);
        $link  = BASE_URL . $role . '/low_attendance.php';
        $heading = 'Low attendance alerts';
        foreach (array_slice($low, 0, 5) as $r) {
            $items[] = [$r['name'] . ' (' . $r['roll_no'] . ')',
                        calc_percentage((int)$r['present'], (int)$r['total']) . '% attendance'];
        }
    } elseif ($role === 'student' && $profileId > 0) {
        $subs = student_subject_stats($conn, $profileId);
        $p = array_sum(array_column($subs, 'present'));
        $t = array_sum(array_column($subs, 'total'));
        $link = BASE_URL . 'student/dashboard.php';
        $heading = 'Your alerts';
        if ($t > 0 && calc_percentage($p, $t) < LOW_ATTENDANCE_THRESHOLD) {
            $count = 1;
            $items[] = ['Your attendance is ' . calc_percentage($p, $t) . '%',
                        'Attend the next ' . classes_needed($p, $t) . ' class(es) to reach ' . LOW_ATTENDANCE_THRESHOLD . '%'];
        }
    }
    return ['count' => $count, 'items' => $items, 'link' => $link, 'heading' => $heading];
}