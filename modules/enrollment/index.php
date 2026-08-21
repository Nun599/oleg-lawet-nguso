<?php
// modules/enrollment/index.php
// Enrollment management

require_once '../../config/database.php';
require_once '../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasAnyRole(['Administrator', 'Registrar'])) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'Enrollment Management';
$current_page = 'enrollment';
$base_url = BASE_URL;

$search = sanitize($_GET['search'] ?? '');
$status = sanitize($_GET['status'] ?? '');
$grade_level = sanitize($_GET['grade_level'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 15;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where = "e.enrollment_status != 'Graduated'";
$params = [];

if ($search) {
    $where .= " AND (s.lrn LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR CONCAT(s.last_name, ', ', s.first_name) LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

if ($status) {
    $where .= " AND e.enrollment_status = ?";
    $params[] = $status;
}

if ($grade_level) {
    $where .= " AND e.grade_level = ?";
    $params[] = $grade_level;
}

// Get total count
$count_sql = "SELECT COUNT(*) as total FROM enrollments e 
              JOIN students s ON e.student_id = s.student_id 
              WHERE $where";
$count_result = getRecord($count_sql, $params);
$total_records = $count_result ? $count_result['total'] : 0;
$total_pages = ceil($total_records / $limit);

// Get enrollments
$sql = "SELECT e.*, s.lrn, s.first_name, s.last_name, s.middle_name, 
               s.grade_level as student_grade, 
               sec.section_name, 
               sec.strand as section_strand,
               sy.sy_name,
               u.first_name as processed_first, u.last_name as processed_last
        FROM enrollments e 
        JOIN students s ON e.student_id = s.student_id 
        LEFT JOIN sections sec ON e.section_id = sec.section_id 
        LEFT JOIN school_years sy ON e.school_year_id = sy.sy_id 
        LEFT JOIN users u ON e.processed_by = u.user_id 
        WHERE $where 
        ORDER BY e.enrollment_date DESC, e.enrollment_status ASC
        LIMIT $offset, $limit";

$enrollments = getRecords($sql, $params);

// Get filter options
$statuses = ['Pending', 'Approved', 'Rejected', 'Transferred'];
$grade_levels = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];

include '../../includes/header.php';
?>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-user-plus text-primary me-2"></i>Enrollment Management</h2>
            <a href="new.php" class="btn btn-primary">
                <i class="fas fa-plus me-2"></i>New Enrollment
            </a>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card shadow-sm rounded-3 mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control" placeholder="Search students..." value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <?php foreach ($statuses as $st): ?>
                        <option value="<?php echo $st; ?>" <?php echo $status == $st ? 'selected' : ''; ?>>
                            <?php echo $st; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="grade_level" class="form-select">
                    <option value="">All Grade Levels</option>
                    <?php foreach ($grade_levels as $g): ?>
                        <option value="<?php echo $g; ?>" <?php echo $grade_level == $g ? 'selected' : ''; ?>>
                            <?php echo $g; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search me-2"></i>Filter
                </button>
                <a href="index.php" class="btn btn-secondary">
                    <i class="fas fa-undo me-2"></i>Reset
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Enrollments Table -->
<div class="card shadow-sm rounded-3">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>LRN</th>
                        <th>Student Name</th>
                        <th>Grade Level</th>
                        <th>Strand</th>
                        <th>School Year</th>
                        <th>Section</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($enrollments && count($enrollments) > 0): ?>
                        <?php foreach ($enrollments as $enrollment): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($enrollment['lrn']); ?></strong></td>
                                <td>
                                    <?php echo htmlspecialchars($enrollment['last_name'] . ', ' . $enrollment['first_name']); ?>
                                </td>
                                <td><?php echo htmlspecialchars($enrollment['grade_level']); ?></td>
                                <td>
                                    <?php 
                                    // Get strand from enrollment or from section
                                    $strand = $enrollment['strand'] ?? '';
                                    if (empty($strand) || $strand === 'Not Assigned') {
                                        $strand = $enrollment['section_strand'] ?? '';
                                    }
                                    if (!empty($strand) && $strand !== 'Not Assigned') {
                                        echo '<span class="badge bg-info">' . htmlspecialchars($strand) . '</span>';
                                    } else {
                                        echo '<span class="text-muted">N/A</span>';
                                    }
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars($enrollment['sy_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($enrollment['section_name'] ?? 'Not Assigned'); ?></td>
                                <td>
                                    <?php
                                    $status_class = [
                                        'Pending' => 'warning',
                                        'Approved' => 'success',
                                        'Rejected' => 'danger',
                                        'Transferred' => 'info'
                                    ];
                                    $status = $enrollment['enrollment_status'];
                                    $class = $status_class[$status] ?? 'secondary';
                                    ?>
                                    <span class="badge bg-<?php echo $class; ?>"><?php echo $status; ?></span>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($enrollment['enrollment_date'])); ?></td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm" role="group">
                                        <a href="view.php?id=<?php echo $enrollment['enrollment_id']; ?>" class="btn btn-outline-primary" title="View">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <?php if ($enrollment['enrollment_status'] == 'Pending'): ?>
                                            <a href="approve.php?id=<?php echo $enrollment['enrollment_id']; ?>" class="btn btn-outline-success" title="Approve" onclick="return confirm('Approve this enrollment?')">
                                                <i class="fas fa-check"></i>
                                            </a>
                                            <a href="reject.php?id=<?php echo $enrollment['enrollment_id']; ?>" class="btn btn-outline-danger" title="Reject" onclick="return confirm('Reject this enrollment?')">
                                                <i class="fas fa-times"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">
                                <i class="fas fa-user-plus fa-2x d-block mb-2"></i>
                                No enrollment records found.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
        <div class="card-footer bg-white border-0">
            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-center mb-0">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>&grade_level=<?php echo urlencode($grade_level); ?>">
                                Previous
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>&grade_level=<?php echo urlencode($grade_level); ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>&grade_level=<?php echo urlencode($grade_level); ?>">
                                Next
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<?php include '../../includes/footer.php'; ?>