<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/reports/index.php
// Reports landing page — the Live Reports dashboard + the report
// generation form. Actual report output happens in generate.php
// (opened in a new tab), so this page never has to render a full
// report inline; it just stays the dashboard.

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasAnyRole(['Administrator', 'Registrar', 'Teacher'])) {
    header('Location: ../../index.php');
    exit;
}

$page_title = 'Reports';
$current_page = 'reports';
$base_url = '../../';

// Get active school year
$active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");

// Get sections for filtering
$sections = getRecords("SELECT section_id, section_name, grade_level FROM sections WHERE is_active = 1 ORDER BY grade_level, section_name");

// Get grade levels
$grade_levels = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];

// Pre-fill the Generate Report form when arriving with query params
// (e.g. a "Generate Report" link from the At-Risk Students page).
$report_type = isset($_GET['report_type']) ? sanitize($_GET['report_type']) : '';
$section_id = isset($_GET['section_id']) ? intval($_GET['section_id']) : 0;
$grade_level = isset($_GET['grade_level']) ? sanitize($_GET['grade_level']) : '';
// Digit string, not intval()'d — may be an LRN, which can start with 0.
$student_id = isset($_GET['student_id']) ? preg_replace('/[^0-9]/', '', trim($_GET['student_id'])) : '';

include '../../includes/header.php';
?>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-file-alt text-primary me-2"></i>Reports</h2>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- LIVE REPORTS — realtime operational dashboard (connected to DB via AJAX) -->
<!-- Simplified into an accordion so each section only shows when opened. -->
<!-- ============================================================ -->
<div class="card shadow-sm rounded-3 mb-4">
    <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0">
            <i class="fas fa-satellite-dish text-success me-2"></i>Live Reports
            <span class="badge bg-success ms-2" id="liveStatusBadge">
            </span>
        </h5>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary d-none align-items-center gap-1" id="gradeFilterPill" style="cursor:pointer;" title="Click to clear the grade filter">
                <i class="fas fa-filter"></i> <span id="gradeFilterPillText"></span> <i class="fas fa-times ms-1"></i>
            </span>
            <small class="text-muted" id="liveUpdatedAt">Loading...</small>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="liveRefreshBtn" title="Refresh now">
                <i class="fas fa-sync-alt"></i>
            </button>
        </div>
    </div>
    <div class="card-body">
        <div class="accordion" id="liveReportsAccordion">

            <!-- 1. Enrollment Status (+ Section Occupancy shown per grade, on click) -->
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseEnrollment">
                        <i class="fas fa-user-check text-primary me-2"></i>Enrollment Status (per Grade Level)
                    </button>
                </h2>
                <div id="collapseEnrollment" class="accordion-collapse collapse show">
                    <div class="accordion-body">
                        <p class="text-muted small mb-2">Click a grade level row to see its section occupancy.</p>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Grade Level</th>
                                        <th class="text-center">Pending</th>
                                        <th class="text-center">Approved</th>
                                        <th class="text-center">Rejected</th>
                                        <th class="text-center">Total</th>
                                    </tr>
                                </thead>
                                <tbody id="liveEnrollmentStatusBody">
                                    <tr><td colspan="5" class="text-center text-muted py-3">Loading...</td></tr>
                                </tbody>
                                <tfoot id="liveEnrollmentStatusFoot"></tfoot>
                            </table>
                        </div>

                        <!-- Section Occupancy detail — filled in only when a grade row above is clicked -->
                        <div id="gradeSectionDetail" class="mt-3" style="display:none;">
                            <hr>
                            <h6 class="text-primary mb-2">
                                <i class="fas fa-chalkboard me-2"></i>Section Occupancy —
                                <span id="gradeSectionDetailTitle"></span>
                            </h6>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Section</th>
                                            <th class="text-center">Capacity</th>
                                            <th class="text-center">Approved</th>
                                            <th class="text-center">Pending</th>
                                            <th class="text-center">Remaining</th>
                                            <th style="min-width:120px;">Occupancy</th>
                                        </tr>
                                    </thead>
                                    <tbody id="liveSectionOccupancyBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Grade Submission Tracker -->
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseGradeTracker">
                        <i class="fas fa-tasks text-primary me-2"></i>Grade Submission Tracker
                        <small class="text-muted ms-2 grade-scope-label" style="display:none;"></small>
                    </button>
                </h2>
                <div id="collapseGradeTracker" class="accordion-collapse collapse">
                    <div class="accordion-body">
                        <div class="d-flex justify-content-end mb-2">
                            <select id="liveTermSelect" class="form-select form-select-sm" style="width:auto;">
                                <option value="1st Quarter">1st Quarter</option>
                                <option value="2nd Quarter">2nd Quarter</option>
                                <option value="3rd Quarter">3rd Quarter</option>
                                <option value="4th Quarter">4th Quarter</option>
                            </select>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Teacher</th>
                                        <th>Subject</th>
                                        <th>Section</th>
                                        <th class="text-center">Graded / Expected</th>
                                        <th class="text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="liveGradeCompletionBody">
                                    <tr><td colspan="5" class="text-center text-muted py-3">Loading...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. At-Risk / Failing Students — summary only, full list moved to its own page -->
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAtRisk">
                        <i class="fas fa-exclamation-triangle text-primary me-2"></i>At-Risk &amp; Failing Students
                        <span class="badge bg-warning text-dark ms-2" id="atRiskCountBadge">0</span>
                        <small class="text-muted ms-2 grade-scope-label" style="display:none;"></small>
                    </button>
                </h2>
                <div id="collapseAtRisk" class="accordion-collapse collapse">
                    <div class="accordion-body">
                        <p class="mb-2" id="atRiskSummaryText">Loading...</p>
                        <a href="at_risk.php" class="btn btn-sm btn-warning" id="viewAtRiskLink">
                            <i class="fas fa-list me-1"></i>View At-Risk Students
                        </a>
                    </div>
                </div>
            </div>

            <!-- 4. Teacher Load -->
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTeacherLoad">
                        <i class="fas fa-chalkboard-teacher text-primary me-2"></i>Teacher Load
                        <small class="text-muted ms-2 grade-scope-label" style="display:none;"></small>
                    </button>
                </h2>
                <div id="collapseTeacherLoad" class="accordion-collapse collapse">
                    <div class="accordion-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Teacher</th>
                                        <th class="text-center">Subjects Handled</th>
                                        <th class="text-center">Sections Handled</th>
                                    </tr>
                                </thead>
                                <tbody id="liveTeacherLoadBody">
                                    <tr><td colspan="3" class="text-center text-muted py-3">Loading...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Report Generation Form -->
<div class="card shadow-sm rounded-3 mb-4">
    <div class="card-body">
        <h5 class="mb-3"><i class="fas fa-cog text-primary me-2"></i>Generate Report</h5>
        <form method="GET" action="generate.php" class="row g-3" target="_blank">
            <div class="col-md-3">
                <label class="form-label">Report Type <span class="text-danger">*</span></label>
                <select name="report_type" class="form-select" required>
                    <option value="">Select Report</option>
                    <option value="sf1">SF1 - School Register</option>
                    <option value="sf5">SF5 - Promotion Report</option>
                    <option value="sf9">SF9 - Report Card</option>
                    <option value="grade_summary">Grade Summary</option>
                    <option value="report_card">Report Card</option>
                    <option value="at_risk_student">At-Risk Student Report</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Grade Level</label>
                <select name="grade_level" id="reportGradeLevel" class="form-select">
                    <option value="">All Grade Levels</option>
                    <?php foreach ($grade_levels as $g): ?>
                        <option value="<?php echo $g; ?>" <?php echo ($grade_level === $g) ? 'selected' : ''; ?>><?php echo $g; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Section</label>
                <select name="section_id" id="reportSection" class="form-select">
                    <option value="">All Sections</option>
                    <?php foreach ($sections as $sec): ?>
                        <option value="<?php echo $sec['section_id']; ?>"
                                data-grade="<?php echo htmlspecialchars($sec['grade_level']); ?>"
                                <?php echo ($section_id === (int)$sec['section_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sec['section_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Student LRN or Student ID (for SF9, Report Card, At-Risk)</label>
                <input type="text" inputmode="numeric" pattern="[0-9]*" name="student_id" id="reportStudentId" class="form-control" placeholder="e.g. 110100100052"
                       value="<?php echo htmlspecialchars($student_id); ?>">
                <small class="text-muted">Enter the student's LRN (or internal Student ID). If a student is picked with SF5, you'll get that student's focused report instead of the whole section.</small>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-file-pdf me-2"></i>Generate Report
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Quick Reports -->
<div class="row g-3">
    <div class="col-md-6">
        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-file-alt text-primary me-2"></i>Quick Reports</h5>
            </div>
            <div class="card-body">
                <div class="list-group">
                    <a href="generate.php?report_type=sf1" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" target="_blank">
                        <span><i class="fas fa-users me-2"></i>SF1 - School Register</span>
                        <span class="badge bg-primary">All Students</span>
                    </a>
                    <a href="generate.php?report_type=sf5" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" target="_blank">
                        <span><i class="fas fa-chart-bar me-2"></i>SF5 - Promotion Report</span>
                        <span class="badge bg-primary">All Students</span>
                    </a>
                    <a href="generate.php?report_type=grade_summary" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" target="_blank">
                        <span><i class="fas fa-calculator me-2"></i>Grade Summary</span>
                        <span class="badge bg-primary">All Students</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-6">
        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-download text-primary me-2"></i>Export Options</h5>
            </div>
            <div class="card-body">
                <div class="list-group">
                    <a href="#" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" onclick="exportTable()">
                        <span><i class="fas fa-file-excel me-2 text-success"></i>Export to Excel</span>
                        <span class="badge bg-success">CSV</span>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" onclick="window.print(); return false;" title="Prints this Live Reports dashboard page. To print a specific student's report, use the Print button inside that report's own tab.">
                        <span><i class="fas fa-print me-2 text-primary"></i>Print This Dashboard</span>
                        <span class="badge bg-primary">Print</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function exportTable() {
    showToast('Export feature coming soon!', 'info');
}
</script>
<script>
// ============================================================
// LIVE REPORTS DASHBOARD — fetches modules/reports/live_data.php,
// renders it, then polls on an interval so the numbers stay connected
// to the database without a full page reload.
// ============================================================
(function () {
    var REFRESH_INTERVAL_MS = 20000; // 20s
    var termSelect = document.getElementById('liveTermSelect');
    var refreshBtn = document.getElementById('liveRefreshBtn');
    var updatedAtEl = document.getElementById('liveUpdatedAt');
    var statusBadge = document.getElementById('liveStatusBadge');
    var gradeFilterPill = document.getElementById('gradeFilterPill');
    var gradeFilterPillText = document.getElementById('gradeFilterPillText');
    var pollTimer = null;
    var latestSectionOccupancy = []; // kept in memory so clicking a grade row doesn't need another request
    // Which grade is currently selected. Doubles as: (a) which grade's
    // Section Occupancy detail is expanded, and (b) the ?grade_level=
    // filter sent to live_data.php, which narrows Grade Submission
    // Tracker, At-Risk & Failing Students, and Teacher Load down to
    // just that grade. Clicking the same grade row again clears it.
    var gradeFilter = null;

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = (str === null || str === undefined) ? '' : String(str);
        return div.innerHTML;
    }

    // Reflects the current gradeFilter in the UI: the header pill, the
    // "(Grade X)" hints on the three scoped accordion sections, the
    // highlighted row in Enrollment Status, and the At-Risk page link.
    function updateGradeFilterUI() {
        if (gradeFilter) {
            gradeFilterPill.classList.remove('d-none');
            gradeFilterPill.classList.add('d-inline-flex');
            gradeFilterPillText.textContent = gradeFilter;
        } else {
            gradeFilterPill.classList.add('d-none');
            gradeFilterPill.classList.remove('d-inline-flex');
        }

        Array.prototype.forEach.call(document.querySelectorAll('.grade-scope-label'), function (el) {
            if (gradeFilter) {
                el.textContent = '(' + gradeFilter + ')';
                el.style.display = '';
            } else {
                el.style.display = 'none';
            }
        });

        Array.prototype.forEach.call(document.querySelectorAll('#liveEnrollmentStatusBody .grade-row'), function (r) {
            r.classList.toggle('table-primary', !!gradeFilter && r.dataset.grade === gradeFilter);
        });

        var viewAtRiskLink = document.getElementById('viewAtRiskLink');
        if (viewAtRiskLink) {
            viewAtRiskLink.href = gradeFilter ? ('at_risk.php?grade_level=' + encodeURIComponent(gradeFilter)) : 'at_risk.php';
        }
    }

    function setGradeFilter(grade) {
        if (gradeFilter === grade) {
            // Clicking the same grade again clears the filter.
            gradeFilter = null;
            document.getElementById('gradeSectionDetail').style.display = 'none';
        } else {
            gradeFilter = grade;
            showGradeSections(grade);
        }
        updateGradeFilterUI();
        loadLiveData();
    }

    if (gradeFilterPill) {
        gradeFilterPill.addEventListener('click', function () {
            setGradeFilter(gradeFilter); // same value in => toggles off
        });
    }

    function renderEnrollmentStatus(rows, totals) {
        var body = document.getElementById('liveEnrollmentStatusBody');
        var foot = document.getElementById('liveEnrollmentStatusFoot');
        if (!rows || rows.length === 0) {
            body.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No enrollment data yet.</td></tr>';
            foot.innerHTML = '';
            return;
        }
        body.innerHTML = rows.map(function (r) {
            return '<tr class="grade-row" data-grade="' + escapeHtml(r.grade_level) + '" style="cursor:pointer;" title="Click to view section occupancy">' +
                '<td>' + escapeHtml(r.grade_level) + ' <i class="fas fa-chevron-right text-muted small"></i></td>' +
                '<td class="text-center"><span class="badge bg-warning text-dark">' + r.pending + '</span></td>' +
                '<td class="text-center"><span class="badge bg-success">' + r.approved + '</span></td>' +
                '<td class="text-center"><span class="badge bg-danger">' + r.rejected + '</span></td>' +
                '<td class="text-center"><strong>' + r.total + '</strong></td>' +
                '</tr>';
        }).join('');
        if (totals) {
            foot.innerHTML = '<tr class="table-light">' +
                '<td><strong>Overall</strong></td>' +
                '<td class="text-center"><strong>' + (totals.pending || 0) + '</strong></td>' +
                '<td class="text-center"><strong>' + (totals.approved || 0) + '</strong></td>' +
                '<td class="text-center"><strong>' + (totals.rejected || 0) + '</strong></td>' +
                '<td class="text-center"><strong>' + (totals.total || 0) + '</strong></td>' +
                '</tr>';
        }

        // Wire up click-to-expand/filter on each grade row
        Array.prototype.forEach.call(body.querySelectorAll('.grade-row'), function (row) {
            row.addEventListener('click', function () {
                setGradeFilter(row.dataset.grade);
            });
        });

        // Keep the section-occupancy detail open (with fresh data) if a
        // grade was already selected before this refresh, and re-apply
        // highlighting/pill state since the rows were just rebuilt.
        if (gradeFilter) {
            showGradeSections(gradeFilter);
        }
        updateGradeFilterUI();
    }

    function showGradeSections(grade) {
        var detail = document.getElementById('gradeSectionDetail');
        var title = document.getElementById('gradeSectionDetailTitle');
        var body = document.getElementById('liveSectionOccupancyBody');

        var rows = latestSectionOccupancy.filter(function (s) { return s.grade_level === grade; });

        title.textContent = grade;
        detail.style.display = '';

        if (rows.length === 0) {
            body.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">No active sections for ' + escapeHtml(grade) + '.</td></tr>';
            return;
        }
        body.innerHTML = rows.map(function (s) {
            var barColor = s.percent_full >= 100 ? 'bg-danger' : (s.percent_full >= 80 ? 'bg-warning' : 'bg-success');
            var label = escapeHtml(s.section_name) + (s.strand ? ' (' + escapeHtml(s.strand) + ')' : '');
            return '<tr>' +
                '<td>' + label + '</td>' +
                '<td class="text-center">' + s.capacity + '</td>' +
                '<td class="text-center"><span class="badge bg-success">' + s.approved + '</span></td>' +
                '<td class="text-center"><span class="badge bg-warning text-dark">' + s.pending + '</span></td>' +
                '<td class="text-center">' + (s.remaining <= 0 ? '<span class="badge bg-danger">Full</span>' : s.remaining) + '</td>' +
                '<td>' +
                    '<div class="progress" style="height:8px;">' +
                        '<div class="progress-bar ' + barColor + '" style="width:' + s.percent_full + '%"></div>' +
                    '</div>' +
                    '<small class="text-muted">' + s.percent_full + '%</small>' +
                '</td>' +
                '</tr>';
        }).join('');

        detail.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function renderGradeCompletion(rows) {
        var body = document.getElementById('liveGradeCompletionBody');
        if (!rows || rows.length === 0) {
            body.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No subject assignments for this school year.</td></tr>';
            return;
        }
        body.innerHTML = rows.map(function (r) {
            var statusBadgeHtml = r.complete
                ? '<span class="badge bg-success">Complete</span>'
                : '<span class="badge bg-warning text-dark">Incomplete</span>';
            return '<tr>' +
                '<td>' + escapeHtml(r.teacher_name) + '</td>' +
                '<td>' + escapeHtml(r.subject_name) + '</td>' +
                '<td>' + escapeHtml(r.section_name) + ' <small class="text-muted">(' + escapeHtml(r.grade_level) + ')</small></td>' +
                '<td class="text-center">' + r.graded_students + ' / ' + r.expected_students + '</td>' +
                '<td class="text-center">' + statusBadgeHtml + '</td>' +
                '</tr>';
        }).join('');
    }

    function renderAtRiskSummary(atRisk, failing) {
        var countBadge = document.getElementById('atRiskCountBadge');
        var summaryText = document.getElementById('atRiskSummaryText');
        var atRiskCount = (atRisk || []).length;
        var failingCount = (failing || []).length;
        var total = atRiskCount + failingCount;

        countBadge.textContent = total;
        countBadge.className = 'badge ms-2 ' + (total > 0 ? 'bg-warning text-dark' : 'bg-secondary');

        if (total === 0) {
            summaryText.textContent = 'No at-risk or failing students right now.';
        } else {
            summaryText.textContent = failingCount + ' student(s) currently failing, ' + atRiskCount + ' student(s) at risk.';
        }
    }

    function renderTeacherLoad(rows) {
        var body = document.getElementById('liveTeacherLoadBody');
        if (!rows || rows.length === 0) {
            body.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-3">No teacher assignments for this school year.</td></tr>';
            return;
        }
        body.innerHTML = rows.map(function (t) {
            return '<tr>' +
                '<td>' + escapeHtml(t.teacher_name) + '</td>' +
                '<td class="text-center">' + t.subjects_count + '</td>' +
                '<td class="text-center">' + t.sections_count + '</td>' +
                '</tr>';
        }).join('');
    }

    function loadLiveData() {
        var term = termSelect ? termSelect.value : '1st Quarter';
        statusBadge.classList.remove('bg-danger');
        statusBadge.classList.add('bg-success');

        var url = 'live_data.php?term=' + encodeURIComponent(term);
        if (gradeFilter) {
            url += '&grade_level=' + encodeURIComponent(gradeFilter);
        }

        fetch(url, { credentials: 'same-origin' })
            .then(function (res) {
                if (!res.ok) throw new Error('Request failed: ' + res.status);
                return res.json();
            })
            .then(function (data) {
                latestSectionOccupancy = data.section_occupancy || [];
                renderEnrollmentStatus(data.enrollment_status, data.enrollment_totals);
                renderGradeCompletion(data.grade_completion);
                renderAtRiskSummary(data.at_risk, data.failing);
                renderTeacherLoad(data.teacher_load);
                updatedAtEl.textContent = 'Updated ' + data.generated_at;
            })
            .catch(function (err) {
                statusBadge.classList.remove('bg-success');
                statusBadge.classList.add('bg-danger');
                updatedAtEl.textContent = 'Failed to refresh — will retry';
                console.error('Live report refresh failed:', err);
            });
    }

    if (refreshBtn) refreshBtn.addEventListener('click', loadLiveData);
    if (termSelect) termSelect.addEventListener('change', loadLiveData);

    loadLiveData();
    pollTimer = setInterval(loadLiveData, REFRESH_INTERVAL_MS);

    // Stop polling if the tab is hidden, resume when visible again — avoids
    // hammering the server with requests for tabs nobody's looking at.
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            clearInterval(pollTimer);
        } else {
            loadLiveData();
            pollTimer = setInterval(loadLiveData, REFRESH_INTERVAL_MS);
        }
    });
})();
</script>

<script>
// Realtime filter: Section dropdown only shows sections that belong to the
// currently selected Grade Level. Runs on page load too, so a report
// re-opened with ?grade_level=... in the URL filters correctly right away.
(function () {
    var gradeSelect = document.getElementById('reportGradeLevel');
    var sectionSelect = document.getElementById('reportSection');
    if (!gradeSelect || !sectionSelect) return;

    var sectionOptions = Array.prototype.slice.call(sectionSelect.options);

    function filterSections() {
        var selectedGrade = gradeSelect.value;
        var currentSectionValue = sectionSelect.value;
        var currentStillValid = false;

        sectionOptions.forEach(function (opt) {
            // Always keep the "All Sections" placeholder (no data-grade) visible
            if (!opt.dataset.grade) {
                opt.hidden = false;
                opt.disabled = false;
                return;
            }

            var matches = !selectedGrade || opt.dataset.grade === selectedGrade;
            opt.hidden = !matches;
            opt.disabled = !matches;

            if (matches && opt.value === currentSectionValue) {
                currentStillValid = true;
            }
        });

        // If the section that was selected no longer matches the chosen
        // grade level, reset back to "All Sections" instead of leaving a
        // stale, hidden option selected.
        if (currentSectionValue && !currentStillValid) {
            sectionSelect.value = '';
        }
    }

    gradeSelect.addEventListener('change', filterSections);
    filterSections(); // initialize on page load
})();
</script>

<?php include '../../includes/footer.php'; ?>