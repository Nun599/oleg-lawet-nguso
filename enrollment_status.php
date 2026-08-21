<?php
// enrollment_status.php
// Public tracker — applicants check their online enrollment application status.

session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/enrollment_helpers_online.php';

$ref = sanitize($_GET['ref'] ?? $_POST['ref'] ?? '');
$application = null;
$documents = [];
$error = '';

if ($ref !== '') {
    $application = getRecord("SELECT * FROM online_applications WHERE reference_no = ?", [$ref]);
    if ($application) {
        $documents = getApplicationDocuments($application['application_id']);
    } else {
        $error = 'No application found for reference number "' . htmlspecialchars($ref) . '".';
    }
}

$status_meta = [
    'Pending' => ['warning', 'fa-hourglass-half', 'Your application is queued for review by the registrar.'],
    'Under Review' => ['info', 'fa-magnifying-glass', 'The registrar is currently checking your documents.'],
    'Approved' => ['success', 'fa-circle-check', 'Congratulations! Your enrollment has been approved.'],
    'Rejected' => ['danger', 'fa-circle-xmark', 'Your application was not approved. See the remarks below.'],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Enrollment Application</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #eef2f7; font-family: 'Segoe UI', Tahoma, sans-serif; }
        .wrap { max-width: 760px; margin: 50px auto; padding: 0 15px; }
        .card-x { background: #fff; border-radius: 16px; box-shadow: 0 10px 40px rgba(13, 71, 161, .12); padding: 26px 28px; margin-bottom: 20px; }
    </style>
</head>

<body>
    <div class="wrap">
        <div class="text-center mb-4">
            <h3 class="fw-bold text-primary"><i class="fas fa-magnifying-glass me-2"></i>Track Your Enrollment</h3>
            <p class="text-muted mb-0">Enter the reference number you received after submitting your application.</p>
        </div>

        <div class="card-x">
            <form method="GET" class="d-flex gap-2">
                <input type="text" name="ref" class="form-control" placeholder="e.g. OE-2026-4F7K2Q" value="<?php echo htmlspecialchars($ref); ?>" required>
                <button class="btn btn-primary px-4">Track</button>
            </form>
            <?php if ($error): ?><div class="alert alert-danger mt-3 mb-0"><?php echo $error; ?></div><?php endif; ?>
        </div>

        <?php if ($application): ?>
            <?php $m = $status_meta[$application['status']] ?? $status_meta['Pending']; ?>
            <div class="card-x text-center">
                <i class="fas <?php echo $m[1]; ?> text-<?php echo $m[0]; ?>" style="font-size:56px"></i>
                <h4 class="mt-3 fw-bold">Application <?php echo htmlspecialchars($application['status']); ?></h4>
                <p class="text-muted"><?php echo $m[2]; ?></p>
                <span class="badge bg-<?php echo $m[0]; ?> px-3 py-2"><?php echo htmlspecialchars($application['reference_no']); ?></span>
            </div>

            <div class="card-x">
                <h6 class="fw-bold mb-3">Application Details</h6>
                <table class="table table-sm mb-0">
                    <tr><th width="40%">Applicant</th><td><?php echo htmlspecialchars($application['last_name'] . ', ' . $application['first_name'] . ' ' . $application['middle_name']); ?></td></tr>
                    <tr><th>Grade Level</th><td><?php echo htmlspecialchars($application['grade_level']); ?><?php echo $application['strand'] ? ' — ' . htmlspecialchars($application['strand']) : ''; ?></td></tr>
                    <tr><th>Applicant Type</th><td><?php echo htmlspecialchars($application['application_type']); ?></td></tr>
                    <tr><th>Date Submitted</th><td><?php echo formatDate($application['created_at'], 'M d, Y h:i A'); ?></td></tr>
                    <tr><th>Documents Uploaded</th><td><?php echo count($documents); ?> file(s)</td></tr>
                    <?php if (!empty($application['remarks'])): ?>
                        <tr><th>Registrar's Remarks</th><td><?php echo nl2br(htmlspecialchars($application['remarks'])); ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        <?php endif; ?>

        <div class="text-center">
            <a href="online_enrollment.php" class="btn btn-outline-primary btn-sm"><i class="fas fa-file-pen me-1"></i>New online application</a>
        </div>
    </div>
</body>

</html>
