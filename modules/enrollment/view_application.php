<?php
// modules/enrollment/view_application.php
// ADMIN — review one online enrollment application, view uploaded documents, approve or reject.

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

$application_id = intval($_GET['id'] ?? 0);
$application = getRecord("SELECT * FROM online_applications WHERE application_id = ?", [$application_id]);

if (!$application) {
    $_SESSION['error_message'] = 'Application not found.';
    header('Location: applications.php');
    exit;
}

// Mark as Under Review the first time a staff member opens it
if ($application['status'] === 'Pending') {
    executeQuery("UPDATE online_applications SET status = 'Under Review', reviewed_by = ? WHERE application_id = ?", [$_SESSION['user_id'], $application_id]);
    $application['status'] = 'Under Review';
}

$documents = getApplicationDocuments($application_id);
$doc_by_key = [];
foreach ($documents as $d) $doc_by_key[$d['doc_key']] = $d;
$required_docs = getRequiredDocuments($application['grade_level']);

$page_title = 'Review Application';
$current_page = 'applications';
$base_url = BASE_URL;
$csrf_token = generateCSRFToken();

include '../../includes/header.php';

$badge = ['Pending' => 'warning', 'Under Review' => 'info', 'Approved' => 'success', 'Rejected' => 'danger'][$application['status']] ?? 'secondary';
$full_name = trim($application['last_name'] . ', ' . $application['first_name'] . ' ' . $application['middle_name'] . ' ' . $application['suffix']);
?>

<div class="d-flex justify-content-between align-items-center flex-wrap mt-4 mb-4">
    <div>
        <h2 class="mb-1"><i class="fas fa-file-circle-check text-primary me-2"></i>Online Application Review</h2>
        <code class="fs-6"><?php echo htmlspecialchars($application['reference_no']); ?></code>
        <span class="badge bg-<?php echo $badge; ?> ms-2"><?php echo htmlspecialchars($application['status']); ?></span>
    </div>
    <a href="applications.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-2"></i>Back to inbox</a>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-bold">Learner Information</div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <tr><th width="35%">Full Name</th><td><?php echo htmlspecialchars($full_name); ?></td></tr>
                    <tr><th>LRN</th><td><?php echo htmlspecialchars($application['lrn'] ?: 'None (new learner)'); ?></td></tr>
                    <tr><th>Applying for</th><td><strong><?php echo htmlspecialchars($application['grade_level']); ?></strong><?php echo $application['strand'] ? ' — ' . htmlspecialchars($application['strand']) : ''; ?> (<?php echo htmlspecialchars($application['application_type']); ?>)</td></tr>
                    <tr><th>Date of Birth</th><td><?php echo formatDate($application['birth_date']); ?> · <?php echo htmlspecialchars($application['birth_place']); ?></td></tr>
                    <tr><th>Sex</th><td><?php echo htmlspecialchars($application['gender']); ?></td></tr>
                    <tr><th>Religion / Nationality</th><td><?php echo htmlspecialchars($application['religion'] . ' / ' . $application['nationality']); ?></td></tr>
                    <tr><th>Contact</th><td><?php echo htmlspecialchars($application['contact_number']); ?> · <?php echo htmlspecialchars($application['email']); ?></td></tr>
                    <tr><th>Address</th><td><?php echo htmlspecialchars($application['address']); ?></td></tr>
                </table>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-bold">Parent / Guardian</div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <tr><th width="35%">Father</th><td><?php echo htmlspecialchars($application['father_name'] ?: '—'); ?></td></tr>
                    <tr><th>Mother</th><td><?php echo htmlspecialchars($application['mother_name'] ?: '—'); ?></td></tr>
                    <tr><th>Guardian</th><td><?php echo htmlspecialchars($application['guardian_name']); ?> (<?php echo htmlspecialchars($application['guardian_relationship'] ?: 'Guardian'); ?>)</td></tr>
                    <tr><th>Guardian Contact</th><td><?php echo htmlspecialchars($application['guardian_contact']); ?></td></tr>
                </table>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Previous School &amp; Grades</div>
            <div class="card-body">
                <table class="table table-sm">
                    <tr><th width="35%">Last School</th><td><?php echo htmlspecialchars($application['last_school_name'] ?: '—'); ?></td></tr>
                    <tr><th>School Address</th><td><?php echo htmlspecialchars($application['last_school_address'] ?: '—'); ?></td></tr>
                    <tr><th>School Year</th><td><?php echo htmlspecialchars($application['last_school_year'] ?: '—'); ?></td></tr>
                </table>
                <div class="row g-2 text-center">
                    <?php
                    $gf = ['english_grade' => 'English', 'math_grade' => 'Math', 'science_grade' => 'Science', 'filipino_grade' => 'Filipino', 'ap_grade' => 'AP', 'tle_grade' => 'TLE', 'mapeh_grade' => 'MAPEH'];
                    foreach ($gf as $k => $label): ?>
                        <div class="col-4 col-md-3">
                            <div class="border rounded py-2">
                                <div class="fw-bold"><?php echo number_format((float) $application[$k], 2); ?></div>
                                <small class="text-muted"><?php echo $label; ?></small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="col-4 col-md-3">
                        <div class="border rounded py-2 bg-primary text-white">
                            <div class="fw-bold"><?php echo number_format((float) $application['average_grade'], 2); ?></div>
                            <small>Average</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-bold">Submitted Requirements (<?php echo htmlspecialchars($application['grade_level']); ?>)</div>
            <div class="card-body">
                <?php foreach ($required_docs as $doc):
                    $d = $doc_by_key[$doc['key']] ?? null; ?>
                    <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                        <div>
                            <div class="fw-semibold" style="font-size:14px"><?php echo htmlspecialchars($doc['label']); ?></div>
                            <small class="<?php echo $doc['required'] ? 'text-danger' : 'text-muted'; ?>"><?php echo $doc['required'] ? 'Required' : 'Optional'; ?></small>
                        </div>
                        <?php if ($d): ?>
                            <a href="<?php echo BASE_URL . htmlspecialchars($d['file_path']); ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-file-arrow-down me-1"></i>View
                            </a>
                        <?php else: ?>
                            <span class="badge bg-light text-muted border">Not submitted</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (in_array($application['status'], ['Pending', 'Under Review'], true)): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold">Decision</div>
                <div class="card-body">
                    <form method="POST" action="application_action.php">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="application_id" value="<?php echo $application_id; ?>">

                        <label class="form-label fw-semibold">Remarks (sent to the applicant)</label>
                        <textarea name="remarks" class="form-control mb-3" rows="3" placeholder="e.g. Blurred Form 138, please re-submit."></textarea>

                        <p class="text-muted" style="font-size:13px">
                            <i class="fas fa-circle-info me-1"></i>Approving creates the student record and a pending enrollment with an automatically assigned section.
                        </p>

                        <div class="d-grid gap-2">
                            <button type="submit" name="action" value="approve" class="btn btn-success" onclick="return confirm('Approve this application and create the student record?')">
                                <i class="fas fa-circle-check me-2"></i>Approve Application
                            </button>
                            <button type="submit" name="action" value="reject" class="btn btn-outline-danger" onclick="return confirm('Reject this application?')">
                                <i class="fas fa-circle-xmark me-2"></i>Reject Application
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-<?php echo $badge; ?>">
                <strong>Already <?php echo htmlspecialchars($application['status']); ?></strong>
                <?php if ($application['reviewed_at']): ?><br><small>on <?php echo formatDate($application['reviewed_at'], 'M d, Y h:i A'); ?></small><?php endif; ?>
                <?php if ($application['remarks']): ?><hr><?php echo nl2br(htmlspecialchars($application['remarks'])); ?><?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
