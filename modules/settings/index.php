<?php
// modules/settings/index.php
// System settings

require_once '../../config/database.php';
require_once '../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasRole('Administrator')) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'System Settings';
$current_page = 'settings';
$base_url = BASE_URL;

$errors = [];
$success = false;

// The school only offers two Senior High strands. Keep this list as the
// single source of truth — it drives the Add Section form AND validation
// below, so anything typed or tampered with outside these two is rejected.
$valid_strands = ['GAS', 'HUMSS'];
$strand_labels = [
    'GAS'   => 'GAS - General Academic Strand',
    'HUMSS' => 'HUMSS - Humanities and Social Sciences',
];

// Get all settings
$settings = getRecords("SELECT * FROM system_settings ORDER BY setting_group, setting_key");

// Group settings by group
$grouped_settings = [];
foreach ($settings as $setting) {
    $grouped_settings[$setting['setting_group']][$setting['setting_key']] = $setting['setting_value'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $setting_group = sanitize($_POST['setting_group'] ?? 'general');

        foreach ($_POST as $key => $value) {
            if (strpos($key, 'setting_') === 0) {
                $setting_key = substr($key, 8);
                $setting_value = sanitize($value);

                $existing = getRecord("SELECT setting_id FROM system_settings WHERE setting_key = ?", [$setting_key]);
                if ($existing) {
                    $sql = "UPDATE system_settings SET setting_value = ? WHERE setting_key = ?";
                } else {
                    $sql = "INSERT INTO system_settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)";
                }
                executeQuery($sql, [$setting_value, $setting_key, $setting_group]);
            }
        }

        logActivity($_SESSION['user_id'], 'settings', 'Updated settings', "Updated $setting_group settings");
        $_SESSION['success_message'] = 'Settings updated successfully!';
        header('Location: index.php?success=1');
        exit;
    }
}

$csrf_token = generateCSRFToken();

// ============================================================
// DELETE SECTION / STRAND
// Actually verifies the row was removed before reporting success,
// and refuses to delete a section that still has enrolled students
// so nobody loses their section assignment silently.
// ============================================================
if (isset($_GET['action']) && $_GET['action'] === 'delete_section' && isset($_GET['id'])) {
    $section_id = intval($_GET['id']);
    $section_row = getRecord("SELECT section_name, current_enrollment FROM sections WHERE section_id = ?", [$section_id]);

    if (!$section_row) {
        $_SESSION['error_message'] = 'That section/strand no longer exists.';
    } elseif ((int)$section_row['current_enrollment'] > 0) {
        $_SESSION['error_message'] = "Cannot delete \"{$section_row['section_name']}\" — it still has {$section_row['current_enrollment']} enrolled student(s). Move or unenroll them first.";
    } else {
        $delete_result = executeQuery("DELETE FROM sections WHERE section_id = ?", [$section_id]);

        if ($delete_result && $delete_result->rowCount() > 0) {
            logActivity($_SESSION['user_id'], 'settings', 'Deleted section', "Deleted section/strand: {$section_row['section_name']}");
            $_SESSION['success_message'] = "\"{$section_row['section_name']}\" was deleted from the database.";
        } else {
            $_SESSION['error_message'] = 'The section/strand could not be deleted. Please try again.';
        }
    }

    header('Location: index.php?tab=sections');
    exit;
}

// Handle add section
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_section') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $section_name = sanitize($_POST['section_name'] ?? '');
        $grade_level = sanitize($_POST['grade_level'] ?? '');
        $strand = sanitize($_POST['strand'] ?? '');
        $academic_year = sanitize($_POST['academic_year'] ?? '');
        $capacity = intval($_POST['capacity'] ?? 45);
        $is_senior_high = ($grade_level === 'Grade 11' || $grade_level === 'Grade 12') ? 1 : 0;

        $valid_grades = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];

        if (empty($section_name) || !in_array($grade_level, $valid_grades, true)) {
            $errors[] = 'Enter a section name and select a valid grade level.';
        } elseif ($is_senior_high && !in_array($strand, $valid_strands, true)) {
            $errors[] = 'Select a valid strand (GAS or HUMSS) for Grade 11 or Grade 12.';
        } elseif ($capacity < 1 || $capacity > 60) {
            $errors[] = 'Capacity must be between 1 and 60.';
        } else {
            if (!$is_senior_high) {
                $strand = null;
            }

            if (empty($academic_year)) {
                $active_year = getRecord("SELECT sy_name FROM school_years WHERE is_active = 1 ORDER BY sy_id DESC LIMIT 1");
                $academic_year = $active_year['sy_name'] ?? (date('Y') . '-' . (date('Y') + 1));
            }

            $existing_section = getRecord(
                "SELECT section_id FROM sections WHERE section_name = ? AND academic_year = ? LIMIT 1",
                [$section_name, $academic_year]
            );

            if ($existing_section) {
                $errors[] = 'That section already exists for the selected academic year.';
            } else {
                $sql = "INSERT INTO sections (section_name, grade_level, strand, is_senior_high, academic_year, capacity, current_enrollment, is_active)
                        VALUES (?, ?, ?, ?, ?, ?, 0, 1)";
                $section_id = insertRecord($sql, [$section_name, $grade_level, $strand, $is_senior_high, $academic_year, $capacity]);

                if ($section_id !== false) {
                    logActivity($_SESSION['user_id'], 'settings', 'Added section', "Added {$section_name} ({$grade_level})");
                    $_SESSION['success_message'] = 'Section added successfully!';
                    header('Location: index.php?tab=sections');
                    exit;
                }

                $errors[] = 'The section could not be saved. Check that your sections table uses the current database schema.';
            }
        }
    }
}

// Get sections
$sections = getRecords("SELECT * FROM sections WHERE is_active = 1 ORDER BY grade_level, section_name");

// Section summary stats
$section_total = count($sections);
$section_jhs = count(array_filter($sections, fn($s) => !$s['is_senior_high']));
$section_shs = count(array_filter($sections, fn($s) => $s['is_senior_high']));
$section_enrolled = array_sum(array_column($sections, 'current_enrollment'));

// Get school years
$school_years = getRecords("SELECT * FROM school_years ORDER BY sy_name DESC");

include '../../includes/header.php';
?>

<div class="mb-4">
    <h2 class="mb-1"><i class="fas fa-cog text-primary me-2"></i>System Settings</h2>
    <p class="text-muted mb-0">Configure school details, grading rules, sections/strands, and school years.</p>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert">
        <i class="fas fa-exclamation-circle me-2"></i>
        <?php echo htmlspecialchars(implode(' ', $errors)); ?>
    </div>
<?php endif; ?>

<!-- Tab navigation -->
<ul class="nav nav-tabs mt-2" id="settingsTab" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link <?php echo !isset($_GET['tab']) || $_GET['tab'] === 'general' ? 'active' : ''; ?>"
            data-bs-toggle="tab" data-bs-target="#general" type="button" role="tab">
            <i class="fas fa-cog me-1"></i> General
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?php echo isset($_GET['tab']) && $_GET['tab'] === 'grading' ? 'active' : ''; ?>"
            data-bs-toggle="tab" data-bs-target="#grading" type="button" role="tab">
            <i class="fas fa-calculator me-1"></i> Grading
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?php echo isset($_GET['tab']) && $_GET['tab'] === 'sections' ? 'active' : ''; ?>"
            data-bs-toggle="tab" data-bs-target="#sections" type="button" role="tab">
            <i class="fas fa-layer-group me-1"></i> Sections / Strands
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?php echo isset($_GET['tab']) && $_GET['tab'] === 'school_years' ? 'active' : ''; ?>"
            data-bs-toggle="tab" data-bs-target="#school_years" type="button" role="tab">
            <i class="fas fa-calendar me-1"></i> School Years
        </button>
    </li>
</ul>

<div class="tab-content pt-4" id="settingsTabContent">
    <!-- General Settings -->
    <div class="tab-pane fade show <?php echo !isset($_GET['tab']) || $_GET['tab'] === 'general' ? 'active' : ''; ?>"
        id="general" role="tabpanel">
        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-cog text-primary me-2"></i>General Settings</h5>
                <p class="text-muted small mb-0 mt-1">Shown on report cards, certificates, and outgoing emails.</p>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="setting_group" value="general">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">School Name</label>
                            <input type="text" name="setting_school_name" class="form-control"
                                value="<?php echo htmlspecialchars($grouped_settings['general']['school_name'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">School Address</label>
                            <input type="text" name="setting_school_address" class="form-control"
                                value="<?php echo htmlspecialchars($grouped_settings['general']['school_address'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">School Contact</label>
                            <input type="text" name="setting_school_contact" class="form-control"
                                value="<?php echo htmlspecialchars($grouped_settings['general']['school_contact'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">School Email</label>
                            <input type="email" name="setting_school_email" class="form-control"
                                value="<?php echo htmlspecialchars($grouped_settings['general']['school_email'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Grading Settings -->
    <div class="tab-pane fade <?php echo isset($_GET['tab']) && $_GET['tab'] === 'grading' ? 'show active' : ''; ?>"
        id="grading" role="tabpanel">
        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-calculator text-primary me-2"></i>Grading Settings (DepEd Order No. 8,
                    s. 2015)</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="setting_group" value="grading">

                    <div class="alert alert-info d-flex align-items-start gap-2">
                        <i class="fas fa-info-circle mt-1"></i>
                        <div>These weights follow DepEd Order No. 8, s. 2015. Changes will affect grade computations for the whole school.</div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Passing Grade</label>
                            <input type="number" name="setting_grading_pass_mark" class="form-control"
                                value="<?php echo htmlspecialchars($grouped_settings['grading']['grading_pass_mark'] ?? 75); ?>"
                                min="60" max="100">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Written Works Weight (%)</label>
                            <input type="number" name="setting_grading_ww_weight" class="form-control"
                                value="<?php echo htmlspecialchars($grouped_settings['grading']['grading_ww_weight'] ?? 30); ?>"
                                min="0" max="100">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Performance Tasks Weight (%)</label>
                            <input type="number" name="setting_grading_pt_weight" class="form-control"
                                value="<?php echo htmlspecialchars($grouped_settings['grading']['grading_pt_weight'] ?? 50); ?>"
                                min="0" max="100">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Quarterly Assessment Weight (%)</label>
                            <input type="number" name="setting_grading_qa_weight" class="form-control"
                                value="<?php echo htmlspecialchars($grouped_settings['grading']['grading_qa_weight'] ?? 20); ?>"
                                min="0" max="100">
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Sections / Strands Management -->
    <div class="tab-pane fade <?php echo isset($_GET['tab']) && $_GET['tab'] === 'sections' ? 'show active' : ''; ?>"
        id="sections" role="tabpanel">

        <div class="row g-3 mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="card stats-card border-0 shadow-sm rounded-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">Total Sections</h6>
                                <h2 class="mb-0 fw-bold"><?php echo number_format($section_total); ?></h2>
                            </div>
                            <div class="stats-icon bg-primary bg-opacity-10"><i class="fas fa-layer-group text-primary"></i></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="card stats-card border-0 shadow-sm rounded-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">Junior High</h6>
                                <h2 class="mb-0 fw-bold"><?php echo number_format($section_jhs); ?></h2>
                            </div>
                            <div class="stats-icon bg-secondary bg-opacity-10"><i class="fas fa-school text-secondary"></i></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="card stats-card border-0 shadow-sm rounded-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">Senior High (GAS/HUMSS)</h6>
                                <h2 class="mb-0 fw-bold"><?php echo number_format($section_shs); ?></h2>
                            </div>
                            <div class="stats-icon bg-warning bg-opacity-10"><i class="fas fa-graduation-cap text-warning"></i></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="card stats-card border-0 shadow-sm rounded-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">Total Enrolled</h6>
                                <h2 class="mb-0 fw-bold"><?php echo number_format($section_enrolled); ?></h2>
                            </div>
                            <div class="stats-icon bg-success bg-opacity-10"><i class="fas fa-user-graduate text-success"></i></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0"><i class="fas fa-layer-group text-primary me-2"></i>Sections / Strands Management</h5>
                    <p class="text-muted small mb-0 mt-1">Senior High strands are limited to <strong>GAS</strong> and <strong>HUMSS</strong>. Deleting a section removes it from the database immediately.</p>
                </div>
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addSectionModal">
                    <i class="fas fa-plus me-1"></i>Add Section / Strand
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Grade Level</th>
                                <th>Strand (SHS)</th>
                                <th>Type</th>
                                <th style="min-width: 150px;">Enrollment</th>
                                <th>Status</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($sections && count($sections) > 0): ?>
                                <?php foreach ($sections as $section):
                                    $cap = max(1, (int)$section['capacity']);
                                    $enrolled = (int)$section['current_enrollment'];
                                    $pct = min(100, round(($enrolled / $cap) * 100));
                                    $fill_class = $pct >= 100 ? 'is-full' : ($pct >= 80 ? 'is-near' : '');
                                ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($section['section_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($section['grade_level']); ?></td>
                                        <td>
                                            <?php if ($section['is_senior_high']): ?>
                                                <span
                                                    class="badge bg-info"><?php echo htmlspecialchars($section['strand'] ?? 'N/A'); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span
                                                class="badge bg-<?php echo $section['is_senior_high'] ? 'warning' : 'secondary'; ?>">
                                                <?php echo $section['is_senior_high'] ? 'SHS' : 'JHS'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex justify-content-between small mb-1">
                                                <span class="mono-figure"><?php echo $enrolled; ?> / <?php echo $cap; ?></span>
                                                <span class="text-muted"><?php echo $pct; ?>%</span>
                                            </div>
                                            <div class="capacity-track">
                                                <div class="capacity-fill <?php echo $fill_class; ?>" style="width: <?php echo $pct; ?>%;"></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo $section['is_active'] ? 'success' : 'danger'; ?>">
                                                <?php echo $section['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <div class="btn-group btn-group-sm" role="group">
                                                <button class="btn btn-outline-danger" title="Delete section/strand"
                                                    onclick="confirmDeleteSection(<?php echo $section['section_id']; ?>, '<?php echo htmlspecialchars(addslashes($section['section_name'])); ?>', <?php echo $enrolled; ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        <i class="fas fa-layer-group fa-2x d-block mb-2"></i>
                                        No sections or strands found.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- School Years Management -->
    <div class="tab-pane fade <?php echo isset($_GET['tab']) && $_GET['tab'] === 'school_years' ? 'show active' : ''; ?>"
        id="school_years" role="tabpanel">
        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-calendar text-primary me-2"></i>School Years Management</h5>
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addSYModal">
                    <i class="fas fa-plus me-1"></i>Add School Year
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>School Year</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Status</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($school_years && count($school_years) > 0): ?>
                                <?php foreach ($school_years as $sy): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($sy['sy_name']); ?></strong></td>
                                        <td><?php echo date('M d, Y', strtotime($sy['start_date'])); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($sy['end_date'])); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $sy['is_active'] ? 'success' : 'secondary'; ?>">
                                                <?php echo $sy['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <div class="btn-group btn-group-sm" role="group">
                                                <?php if (!$sy['is_active']): ?>
                                                    <button class="btn btn-outline-success"
                                                        onclick="activateSY(<?php echo $sy['sy_id']; ?>)">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <button class="btn btn-outline-danger"
                                                    onclick="confirmDeleteSY(<?php echo $sy['sy_id']; ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        <i class="fas fa-calendar fa-2x d-block mb-2"></i>
                                        No school years found.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Section / Strand Modal -->
<div class="modal fade" id="addSectionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-plus text-primary me-2"></i>Add Section / Strand</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="?tab=sections">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="add_section">

                    <div class="mb-3">
                        <label class="form-label">Section/Strand Name <span class="text-danger">*</span></label>
                        <input type="text" name="section_name" class="form-control" placeholder="e.g., 7-A or 11-GAS A"
                            required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Grade Level <span class="text-danger">*</span></label>
                        <select name="grade_level" class="form-select" required id="gradeLevelSelect">
                            <option value="">Select Grade Level</option>
                            <?php
                            $grades = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
                            foreach ($grades as $grade):
                                ?>
                                <option value="<?php echo $grade; ?>"><?php echo $grade; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3" id="strandField" style="display: none;">
                        <label class="form-label">Strand (for Grade 11-12) <span class="text-danger">*</span></label>
                        <select name="strand" class="form-select">
                            <option value="">Select Strand</option>
                            <?php foreach ($valid_strands as $strand_code): ?>
                                <option value="<?php echo $strand_code; ?>"><?php echo htmlspecialchars($strand_labels[$strand_code]); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Only GAS and HUMSS are offered at this school.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Academic Year</label>
                        <input type="text" name="academic_year" class="form-control" placeholder="e.g., 2025-2026"
                            value="<?php echo date('Y') . '-' . (date('Y') + 1); ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Capacity</label>
                        <input type="number" name="capacity" class="form-control" value="45" min="1" max="60">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Section / Strand</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add School Year Modal -->
<div class="modal fade" id="addSYModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-calendar-plus text-primary me-2"></i>Add School Year</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="school_years.php?action=add_sy">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="add_sy">

                    <div class="mb-3">
                        <label class="form-label">School Year <span class="text-danger">*</span></label>
                        <input type="text" name="sy_name" class="form-control" placeholder="e.g., 2025-2026" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Start Date <span class="text-danger">*</span></label>
                        <input type="date" name="start_date" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">End Date <span class="text-danger">*</span></label>
                        <input type="date" name="end_date" class="form-control" required>
                    </div>
                    <div class="form-check">
                        <input type="checkbox" name="is_active" class="form-check-input" value="1" checked>
                        <label class="form-check-label">Set as active school year</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add School Year</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    // Show/hide and require the strand field based on grade level.
    const gradeLevelSelect = document.getElementById('gradeLevelSelect');
    const strandField = document.getElementById('strandField');
    const strandSelect = strandField.querySelector('select[name="strand"]');

    function syncStrandField() {
        const isSeniorHigh = gradeLevelSelect.value === 'Grade 11' || gradeLevelSelect.value === 'Grade 12';
        strandField.style.display = isSeniorHigh ? 'block' : 'none';
        strandSelect.required = isSeniorHigh;
        if (!isSeniorHigh) strandSelect.value = '';
    }

    gradeLevelSelect.addEventListener('change', syncStrandField);
    syncStrandField();

    <?php if (!empty($errors) && ($_POST['action'] ?? '') === 'add_section'): ?>
    bootstrap.Modal.getOrCreateInstance(document.getElementById('addSectionModal')).show();
    <?php endif; ?>

    function confirmDeleteSection(sectionId, sectionName, enrolled) {
        if (enrolled > 0) {
            alert('"' + sectionName + '" still has ' + enrolled + ' enrolled student(s). Move or unenroll them before deleting this section/strand.');
            return;
        }
        if (confirm('Delete "' + sectionName + '"? This permanently removes it from the database.')) {
            window.location.href = '?tab=sections&action=delete_section&id=' + sectionId;
        }
    }

    function confirmDeleteSY(syId) {
        if (confirm('Are you sure you want to delete this school year?')) {
            window.location.href = 'school_years.php?action=delete&id=' + syId;
        }
    }

    function activateSY(syId) {
        if (confirm('Set this as the active school year? This will deactivate all others.')) {
            window.location.href = 'school_years.php?action=activate&id=' + syId;
        }
    }
</script>

<?php include '../../includes/footer.php'; ?>
