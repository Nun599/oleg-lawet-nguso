<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/grading/items.php
// Manage Assessment Items — the "Excel-style" list of quizzes, performance
// tasks, exams, attendance, recitation, etc. that feed the auto-computed
// Written Work / Performance Task / Quarterly Assessment percentages.

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/grading_helpers.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasAnyRole(['Administrator', 'Teacher'])) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'Manage Assessment Items';
$current_page = 'grading';
$base_url = BASE_URL;

$active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");
if (!$active_sy) {
    include '../../includes/header.php';
    echo '<div class="alert alert-warning mt-4">⚠️ No active school year found.</div>';
    include '../../includes/footer.php';
    exit;
}

$teacher_id = $_SESSION['user_id'];
$section_id = isset($_GET['section_id']) ? intval($_GET['section_id']) : 0;
$subject_code = isset($_GET['subject_code']) ? sanitize($_GET['subject_code']) : '';
$term = isset($_GET['term']) ? sanitize($_GET['term']) : '1st Quarter';
$terms = ['1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter'];
$categories = ['WW' => 'Written Works', 'PT' => 'Performance Tasks', 'QA' => 'Quarterly Assessment'];

// Verify teacher owns this subject/section
$section_info = getRecord("SELECT * FROM sections WHERE section_id = ?", [$section_id]);
$subject_info = getRecord("
    SELECT sub.*, ts.teacher_id FROM subjects sub
    INNER JOIN teacher_subjects ts ON ts.subject_code = sub.subject_code
    WHERE sub.subject_code = ? AND ts.section_id = ? AND ts.teacher_id = ? AND ts.school_year_id = ?
", [$subject_code, $section_id, $teacher_id, $active_sy['sy_id']]);

if (!$section_info || !$subject_info) {
    header('Location: ' . BASE_URL . 'modules/grading/index.php');
    exit;
}

$csrf_token = generateCSRFToken();

// ============================================================
// HANDLE ADD / EDIT / DELETE ITEM
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error_message'] = 'Invalid security token.';
    } else {
        if (isset($_POST['add_item'])) {
            $item_name = trim(sanitize($_POST['item_name'] ?? ''));
            $category = sanitize($_POST['category'] ?? '');
            $highest_score = floatval($_POST['highest_score'] ?? 0);

            if ($item_name === '' || !array_key_exists($category, $categories) || $highest_score <= 0) {
                $_SESSION['error_message'] = 'Please provide a valid item name, category, and highest possible score.';
            } else {
                $order = getRecord("SELECT COALESCE(MAX(item_order), 0) as m FROM assessment_items WHERE teacher_id = ? AND subject_code = ? AND section_id = ? AND school_year_id = ? AND term = ? AND category = ?",
                    [$teacher_id, $subject_code, $section_id, $active_sy['sy_id'], $term, $category]);
                $next_order = ($order['m'] ?? 0) + 1;

                executeQuery("INSERT INTO assessment_items (teacher_id, subject_code, section_id, school_year_id, term, category, item_name, highest_score, item_order)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$teacher_id, $subject_code, $section_id, $active_sy['sy_id'], $term, $category, $item_name, $highest_score, $next_order]);

                logActivity($teacher_id, 'Added assessment item', 'grading', "Added '$item_name' ($category) for $subject_code / section $section_id / $term");
                $_SESSION['success_message'] = 'Item added successfully!';
            }
        } elseif (isset($_POST['edit_item'])) {
            $item_id = intval($_POST['item_id'] ?? 0);
            $item_name = trim(sanitize($_POST['item_name'] ?? ''));
            $highest_score = floatval($_POST['highest_score'] ?? 0);

            if ($item_name === '' || $highest_score <= 0) {
                $_SESSION['error_message'] = 'Please provide a valid item name and highest possible score.';
            } else {
                executeQuery("UPDATE assessment_items SET item_name = ?, highest_score = ? WHERE item_id = ? AND teacher_id = ?",
                    [$item_name, $highest_score, $item_id, $teacher_id]);
                $_SESSION['success_message'] = 'Item updated successfully!';
            }
        } elseif (isset($_POST['delete_item'])) {
            $item_id = intval($_POST['item_id'] ?? 0);
            executeQuery("DELETE FROM assessment_items WHERE item_id = ? AND teacher_id = ?", [$item_id, $teacher_id]);
            $_SESSION['success_message'] = 'Item removed.';
        }
    }

    header("Location: items.php?section_id=$section_id&subject_code=" . urlencode($subject_code) . "&term=" . urlencode($term));
    exit;
}

$items = getAssessmentItems($teacher_id, $subject_code, $section_id, $active_sy['sy_id'], $term);

include '../../includes/header.php';
?>

<style>
    .cat-panel { border-radius: 14px; border: 1px solid var(--border); background: var(--surface); }
    .cat-panel .cat-head { padding: 16px 20px; border-bottom: 1px solid var(--border); display:flex; justify-content: space-between; align-items:center; }
    .cat-panel .cat-head h6 { margin:0; }
    .item-row { display:flex; align-items:center; justify-content: space-between; padding: 10px 20px; border-bottom: 1px solid var(--border); }
    .item-row:last-child { border-bottom: none; }
    .item-row .item-name { font-weight: 600; color: var(--ink); }
    .item-row .item-hps { font-family: 'IBM Plex Mono', monospace; color: var(--text-muted); font-size: 13px; }
    .add-item-form { padding: 14px 20px; background: var(--bg); border-top: 1px solid var(--border); }
    .empty-items { padding: 24px 20px; text-align:center; color: var(--text-muted); font-size: 14px; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3 mt-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-1"><i class="fas fa-list-check text-primary me-2"></i>Manage Assessment Items</h4>
        <small class="text-muted">
            <?php echo htmlspecialchars($section_info['section_name']); ?> •
            <?php echo htmlspecialchars($subject_info['subject_name']); ?> •
            <?php echo htmlspecialchars($term); ?>
        </small>
    </div>
    <div class="d-flex gap-2">
        <select class="form-select form-select-sm" style="width:auto;" onchange="location.href='?section_id=<?php echo $section_id; ?>&subject_code=<?php echo urlencode($subject_code); ?>&term=' + encodeURIComponent(this.value)">
            <?php foreach ($terms as $t): ?>
                <option value="<?php echo $t; ?>" <?php echo $term == $t ? 'selected' : ''; ?>><?php echo $t; ?></option>
            <?php endforeach; ?>
        </select>
        <a href="index.php?step=5&section_id=<?php echo $section_id; ?>&subject_code=<?php echo urlencode($subject_code); ?>&term=<?php echo urlencode($term); ?>" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i> Back to Encoding
        </a>
    </div>
</div>

<?php if (isset($_SESSION['success_message'])): ?>
    <div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>
<?php if (isset($_SESSION['error_message'])): ?>
    <div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="alert alert-info">
    <i class="fas fa-circle-info me-2"></i>
    Idagdag dito ang bawat quiz, seatwork, performance task, exam, attendance, recitation, atbp. na gusto mong isama sa grade. Awtomatikong kukuwentahin ng system ang <strong>% Score</strong> ng bawat kategorya (Total Raw Score ÷ Total Highest Possible Score × 100) — kagaya ng Excel — at ito na ang gagamitin sa <a href="index.php?step=5&section_id=<?php echo $section_id; ?>&subject_code=<?php echo urlencode($subject_code); ?>&term=<?php echo urlencode($term); ?>">Encode Grades</a>.
</div>

<div class="row g-3">
    <?php foreach ($categories as $cat_key => $cat_label): ?>
        <div class="col-md-4">
            <div class="cat-panel">
                <div class="cat-head">
                    <h6><?php echo $cat_label; ?> <span class="badge bg-secondary ms-1"><?php echo count($items[$cat_key]); ?></span></h6>
                </div>

                <?php if (empty($items[$cat_key])): ?>
                    <div class="empty-items">No items yet.</div>
                <?php else: ?>
                    <?php foreach ($items[$cat_key] as $item): ?>
                        <div class="item-row">
                            <form method="POST" class="d-flex align-items-center gap-2 flex-grow-1 me-2" onsubmit="return true;">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                <input type="hidden" name="edit_item" value="1">
                                <input type="hidden" name="item_id" value="<?php echo $item['item_id']; ?>">
                                <input type="text" name="item_name" class="form-control form-control-sm" value="<?php echo htmlspecialchars($item['item_name']); ?>" style="max-width:150px;">
                                <span class="text-muted">/</span>
                                <input type="number" name="highest_score" class="form-control form-control-sm" value="<?php echo rtrim(rtrim($item['highest_score'], '0'), '.'); ?>" style="width:70px;" step="0.01" min="0.01">
                                <button type="submit" class="btn btn-sm btn-outline-primary" title="Save"><i class="fas fa-check"></i></button>
                            </form>
                            <form method="POST" onsubmit="return confirm('Alisin ang item na ito? Mabubura rin ang mga score na naka-encode dito.');">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                <input type="hidden" name="delete_item" value="1">
                                <input type="hidden" name="item_id" value="<?php echo $item['item_id']; ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="fas fa-trash"></i></button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <form method="POST" class="add-item-form">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="add_item" value="1">
                    <input type="hidden" name="category" value="<?php echo $cat_key; ?>">
                    <div class="input-group input-group-sm mb-2">
                        <input type="text" name="item_name" class="form-control" placeholder="e.g. Quiz 1, Attendance" required>
                    </div>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">HPS</span>
                        <input type="number" name="highest_score" class="form-control" placeholder="100" step="0.01" min="0.01" required>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i>Add</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php include '../../includes/footer.php'; ?>
