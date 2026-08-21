<?php
// modules/enrollment/applications.php
// ADMIN — inbox of ONLINE enrollment applications submitted through the public form.

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/enrollment_helpers_online.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasAnyRole(['Administrator', 'Registrar'])) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'Online Applications';
$current_page = 'applications';
$base_url = BASE_URL;

$search = sanitize($_GET['search'] ?? '');
$status = sanitize($_GET['status'] ?? '');
$grade_level = sanitize($_GET['grade_level'] ?? '');

$where = '1=1';
$params = [];
if ($search) {
    $where .= " AND (a.reference_no LIKE ? OR a.lrn LIKE ? OR a.first_name LIKE ? OR a.last_name LIKE ?)";
    $p = "%$search%";
    $params = array_merge($params, [$p, $p, $p, $p]);
}
if ($status) { $where .= " AND a.status = ?"; $params[] = $status; }
if ($grade_level) { $where .= " AND a.grade_level = ?"; $params[] = $grade_level; }

$applications = getRecords("
    SELECT a.*, (SELECT COUNT(*) FROM application_documents d WHERE d.application_id = a.application_id) AS doc_count
    FROM online_applications a
    WHERE $where
    ORDER BY FIELD(a.status,'Pending','Under Review','Approved','Rejected'), a.created_at DESC
", $params);

$counts = getRecord("
    SELECT
      SUM(status = 'Pending') AS pending,
      SUM(status = 'Under Review') AS reviewing,
      SUM(status = 'Approved') AS approved,
      SUM(status = 'Rejected') AS rejected
    FROM online_applications
");

include '../../includes/header.php';
?>

<div class="row mt-4">
    <div class="col-12 d-flex justify-content-between align-items-center flex-wrap mb-4">
        <div>
            <h2><i class="fas fa-inbox text-primary me-2"></i>Online Enrollment Applications</h2>
            <small class="text-muted">Applications submitted by students through the public online enrollment form.</small>
        </div>
        <a href="index.php" class="btn btn-outline-secondary"><i class="fas fa-user-plus me-2"></i>Walk-in Enrollment</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <?php
    $cards = [
        ['Pending', intval($counts['pending'] ?? 0), 'warning', 'fa-hourglass-half'],
        ['Under Review', intval($counts['reviewing'] ?? 0), 'info', 'fa-magnifying-glass'],
        ['Approved', intval($counts['approved'] ?? 0), 'success', 'fa-circle-check'],
        ['Rejected', intval($counts['rejected'] ?? 0), 'danger', 'fa-circle-xmark'],
    ];
    foreach ($cards as $c): ?>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center gap-3">
                    <i class="fas <?php echo $c[3]; ?> text-<?php echo $c[2]; ?>" style="font-size:26px"></i>
                    <div>
                        <h4 class="mb-0 fw-bold"><?php echo $c[1]; ?></h4>
                        <small class="text-muted"><?php echo $c[0]; ?></small>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2">
            <div class="col-md-5"><input type="text" name="search" class="form-control" placeholder="Search reference no., LRN or name" value="<?php echo htmlspecialchars($search); ?>"></div>
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">All statuses</option>
                    <?php foreach (['Pending', 'Under Review', 'Approved', 'Rejected'] as $s): ?>
                        <option value="<?php echo $s; ?>" <?php echo $status === $s ? 'selected' : ''; ?>><?php echo $s; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="grade_level" class="form-select">
                    <option value="">All grade levels</option>
                    <?php foreach (getOnlineGradeLevels() as $g): ?>
                        <option value="<?php echo $g; ?>" <?php echo $grade_level === $g ? 'selected' : ''; ?>><?php echo $g; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1 d-grid"><button class="btn btn-primary"><i class="fas fa-filter"></i></button></div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Reference No.</th>
                    <th>Applicant</th>
                    <th>Grade / Strand</th>
                    <th>Type</th>
                    <th>Docs</th>
                    <th>Ave.</th>
                    <th>Submitted</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($applications)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-5"><i class="fas fa-inbox d-block mb-2" style="font-size:32px"></i>No online applications yet.</td></tr>
                <?php else: foreach ($applications as $a):
                    $badge = ['Pending' => 'warning', 'Under Review' => 'info', 'Approved' => 'success', 'Rejected' => 'danger'][$a['status']] ?? 'secondary'; ?>
                    <tr>
                        <td><code><?php echo htmlspecialchars($a['reference_no']); ?></code></td>
                        <td>
                            <strong><?php echo htmlspecialchars($a['last_name'] . ', ' . $a['first_name']); ?></strong><br>
                            <small class="text-muted">LRN: <?php echo htmlspecialchars($a['lrn'] ?: 'N/A'); ?></small>
                        </td>
                        <td><?php echo htmlspecialchars($a['grade_level']); ?><?php echo $a['strand'] ? ' <span class="badge bg-primary">' . htmlspecialchars($a['strand']) . '</span>' : ''; ?></td>
                        <td><small><?php echo htmlspecialchars($a['application_type']); ?></small></td>
                        <td><span class="badge bg-secondary"><?php echo intval($a['doc_count']); ?></span></td>
                        <td><?php echo number_format((float) $a['average_grade'], 2); ?></td>
                        <td><small><?php echo formatDate($a['created_at'], 'M d, Y'); ?></small></td>
                        <td><span class="badge bg-<?php echo $badge; ?>"><?php echo htmlspecialchars($a['status']); ?></span></td>
                        <td class="text-end">
                            <a href="view_application.php?id=<?php echo $a['application_id']; ?>" class="btn btn-sm btn-primary"><i class="fas fa-eye me-1"></i>Review</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
