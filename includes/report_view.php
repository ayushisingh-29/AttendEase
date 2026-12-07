<?php
// Expects: $f (filters), $report, $subjectsList, $studentsList, $today
$badgeClass = ['Present' => 'badge-present', 'Absent' => 'badge-absent', 'Low' => 'badge-low', 'OK' => 'badge-present'];
$csvLink    = '?' . http_build_query(array_merge($_GET, ['export' => 'csv']));
?>
<div class="card-box mb-3 no-print">
  <form method="GET" class="row g-3 align-items-end">
    <div class="col-md-3">
      <label class="form-label fw-semibold">Report type</label>
      <select name="type" id="rType" class="form-select">
        <?php foreach (REPORT_TYPES as $k => $label): ?>
          <option value="<?= e($k) ?>" <?= $f['type'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-3 rf" data-types="daily">
      <label class="form-label fw-semibold">Date</label>
      <input type="date" name="date" class="form-control" value="<?= e($f['date']) ?>" max="<?= e($today) ?>"></div>

    <div class="col-md-3 rf" data-types="monthly">
      <label class="form-label fw-semibold">Month</label>
      <input type="month" name="month" class="form-control" value="<?= e($f['month']) ?>" max="<?= e(date('Y-m')) ?>"></div>

    <div class="col-6 col-md-2 rf" data-types="student subject">
      <label class="form-label fw-semibold">From</label>
      <input type="date" name="from" class="form-control" value="<?= e($f['from']) ?>" max="<?= e($today) ?>"></div>
    <div class="col-6 col-md-2 rf" data-types="student subject">
      <label class="form-label fw-semibold">To</label>
      <input type="date" name="to" class="form-control" value="<?= e($f['to']) ?>" max="<?= e($today) ?>"></div>

    <div class="col-md-3 rf" data-types="daily monthly subject">
      <label class="form-label fw-semibold">Subject</label>
      <select name="subject" class="form-select">
        <option value="0">All subjects</option>
        <?php foreach ($subjectsList as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= $f['subject'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['subject_code']) ?> · <?= e($s['subject_name']) ?></option>
        <?php endforeach; ?>
      </select></div>

    <div class="col-md-3 rf" data-types="student">
      <label class="form-label fw-semibold">Student</label>
      <select name="student" class="form-select">
        <option value="0">— Select a student —</option>
        <?php foreach ($studentsList as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= $f['student'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?> (<?= e($s['roll_no']) ?>)</option>
        <?php endforeach; ?>
      </select></div>

    <div class="col-md-2"><button class="btn btn-primary-grad w-100" type="submit">Generate</button></div>
  </form>
</div>

<div class="card-box">
  <?php if (!$report['ready']): ?>
    <div class="empty-state"><i class="fa-solid fa-hand-pointer d-block"></i><?= e($report['msg']) ?></div>
  <?php else: ?>
    <div class="toolbar">
      <div>
        <h5 class="mb-0"><?= e($report['title']) ?></h5>
        <div class="text-muted small"><?= e($report['sub']) ?></div>
      </div>
      <?php if ($report['rows']): ?>
      <div class="d-flex gap-2 no-print">
        <a class="btn btn-sm btn-outline-success" href="<?= e($csvLink) ?>"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>Print</button>
      </div>
      <?php endif; ?>
    </div>

    <?php if (!$report['rows']): ?>
      <div class="empty-state"><i class="fa-solid fa-file-circle-xmark d-block"></i>No attendance records were found for these filters.</div>
    <?php else: $sm = $report['summary']; ?>
      <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><div class="card-box stat-card"><div class="stat-icon blue"><i class="fa-solid fa-list-check"></i></div>
          <div><div class="stat-value"><?= (int)$sm['total'] ?></div><div class="stat-label">Total records</div></div></div></div>
        <div class="col-6 col-md-3"><div class="card-box stat-card"><div class="stat-icon green"><i class="fa-solid fa-user-check"></i></div>
          <div><div class="stat-value"><?= (int)$sm['present'] ?></div><div class="stat-label">Present</div></div></div></div>
        <div class="col-6 col-md-3"><div class="card-box stat-card"><div class="stat-icon red"><i class="fa-solid fa-user-xmark"></i></div>
          <div><div class="stat-value"><?= (int)$sm['absent'] ?></div><div class="stat-label">Absent</div></div></div></div>
        <div class="col-6 col-md-3"><div class="card-box stat-card"><div class="stat-icon purple"><i class="fa-solid fa-percent"></i></div>
          <div><div class="stat-value"><?= e($sm['pct']) ?>%</div><div class="stat-label">Attendance</div></div></div></div>
      </div>

      <div class="table-responsive">
        <table class="table table-modern">
          <thead><tr><?php foreach ($report['headers'] as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
          <tbody>
          <?php foreach ($report['rows'] as $row): $last = count($row) - 1; ?>
            <tr>
              <?php foreach ($row as $i => $cell): ?>
                <td>
                  <?php if ($i === $last): ?>
                    <span class="badge-status <?= e($badgeClass[$cell] ?? '') ?>"><?= e($cell) ?></span>
                  <?php else: ?><?= e($cell) ?><?php endif; ?>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="text-muted small mt-2"><?= count($report['rows']) ?> row(s) · Generated <?= e(date('d M Y, h:i A')) ?></div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<script>
  // Show only the filters that belong to the chosen report type
  const rType = document.getElementById('rType');
  function syncFilters() {
    document.querySelectorAll('.rf').forEach(function (el) {
      el.classList.toggle('d-none', !el.dataset.types.split(' ').includes(rType.value));
    });
  }
  rType.addEventListener('change', syncFilters);
  syncFilters();
</script>