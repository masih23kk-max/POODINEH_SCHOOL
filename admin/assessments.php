<?php
date_default_timezone_set('Asia/Tehran');
$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';

function adminAssessmentEscape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function adminAssessmentPersianNumber($value)
{
    return strtr((string) $value, array(
        '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹'
    ));
}

$assessments = array();
$totalCount = 0;
$publishedCount = 0;
$attemptCount = 0;
$filteredCount = 0;
$pageSize = 50;
$page = isset($_GET['page']) && is_scalar($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$errorMessage = '';
$searchTerm = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$statusFilter = isset($_GET['status']) && in_array($_GET['status'], array('draft', 'published'), true) ? $_GET['status'] : '';
$kindFilter = isset($_GET['kind']) && in_array($_GET['kind'], array('exam', 'quiz'), true) ? $_GET['kind'] : '';

try {
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total_count,
            COALESCE(SUM(status = 'published'), 0) AS published_count
        FROM teacher_assessments
    ");
    $summary = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($summary) {
        $totalCount = (int) $summary['total_count'];
        $publishedCount = (int) $summary['published_count'];
    }

    $sql = "
        SELECT a.id, a.title, a.kind, a.status, a.subject_name,
            a.opens_at, a.closes_at, a.duration_minutes, a.attempt_limit,
            c.grade, c.class_name, u.full_name AS teacher_name,
            (SELECT COUNT(*) FROM assessment_questions q WHERE q.assessment_id = a.id) AS question_count,
            (SELECT COUNT(*) FROM assessment_attempts t WHERE t.assessment_id = a.id) AS attempt_count
        FROM teacher_assessments a
        INNER JOIN classes c ON c.id = a.class_id
        INNER JOIN users u ON u.id = a.teacher_id
        WHERE 1 = 1";
    $params = array();
    if ($searchTerm !== '') {
        $sql .= " AND (a.title LIKE ? OR a.subject_name LIKE ? OR c.class_name LIKE ? OR u.full_name LIKE ?)";
        $needle = '%' . $searchTerm . '%';
        $params = array($needle, $needle, $needle, $needle);
    }
    if ($statusFilter !== '') {
        $sql .= " AND a.status = ?";
        $params[] = $statusFilter;
    }
    if ($kindFilter !== '') {
        $sql .= " AND a.kind = ?";
        $params[] = $kindFilter;
    }
    $countSql = preg_replace('/SELECT.*?FROM teacher_assessments a/s', 'SELECT COUNT(*) FROM teacher_assessments a', $sql, 1);
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $filteredCount = (int) $countStmt->fetchColumn();
    $pageCount = max(1, (int) ceil($filteredCount / $pageSize));
    if ($page > $pageCount) {
        $page = $pageCount;
    }
    $offset = ($page - 1) * $pageSize;
    $sql .= " ORDER BY a.created_at DESC, a.id DESC LIMIT " . (int) $pageSize . " OFFSET " . (int) $offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $assessments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("SELECT COUNT(*) FROM assessment_attempts");
    $attemptCount = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $errorMessage = 'دریافت فهرست آزمون‌ها انجام نشد. ساختار دیتابیس را بررسی کنید.';
}

$now = new DateTime('now', new DateTimeZone('Asia/Tehran'));
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>نظارت بر آزمون‌ها | پودینه</title>
<link rel="stylesheet" href="../assets/css/main.css">
<link rel="stylesheet" href="../assets/css/admin-assessments.css">
<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>
<body class="admin-assessments">
<main class="assessment-admin-shell">
<header class="assessment-admin-header">
  <div>
    <span class="eyebrow">POODINEH · SCHOOL ADMIN</span>
    <h1>نظارت بر آزمون‌ها</h1>
    <p>نمای کلی آزمون‌ها و کوییزهای ساخته‌شده توسط معلمان</p>
  </div>
  <a class="back-link" href="dashboard.php">بازگشت به داشبورد</a>
</header>

<?php if ($errorMessage !== ''): ?>
  <div class="admin-assessment-error"><?php echo adminAssessmentEscape($errorMessage); ?></div>
<?php else: ?>
<section class="admin-assessment-stats" aria-label="آمار آزمون‌ها">
  <article><span>کل آزمون‌ها</span><strong><?php echo adminAssessmentPersianNumber($totalCount); ?></strong></article>
  <article><span>منتشرشده</span><strong><?php echo adminAssessmentPersianNumber($publishedCount); ?></strong></article>
  <article><span>کل تلاش‌های دانش‌آموزان</span><strong><?php echo adminAssessmentPersianNumber($attemptCount); ?></strong></article>
</section>

<section class="admin-assessment-panel">
  <form class="assessment-filter" method="get" action="assessments.php">
    <label><span>جست‌وجو در عنوان، درس، کلاس یا معلم</span><input type="search" name="q" value="<?php echo adminAssessmentEscape($searchTerm); ?>" placeholder="عنوان آزمون یا نام معلم"></label>
    <label><span>وضعیت</span><select name="status"><option value="">همه وضعیت‌ها</option><option value="published" <?php echo $statusFilter === 'published' ? 'selected' : ''; ?>>منتشرشده</option><option value="draft" <?php echo $statusFilter === 'draft' ? 'selected' : ''; ?>>پیش‌نویس</option></select></label>
    <label><span>نوع</span><select name="kind"><option value="">همه نوع‌ها</option><option value="exam" <?php echo $kindFilter === 'exam' ? 'selected' : ''; ?>>آزمون</option><option value="quiz" <?php echo $kindFilter === 'quiz' ? 'selected' : ''; ?>>کوییز</option></select></label>
    <button type="submit">جست‌وجو</button>
    <?php if ($searchTerm !== '' || $statusFilter !== '' || $kindFilter !== ''): ?><a href="assessments.php">پاک‌کردن</a><?php endif; ?>
  </form>
  <div class="panel-heading">
    <h2>فهرست آزمون‌ها</h2>
    <span><?php echo adminAssessmentPersianNumber($filteredCount); ?> مورد · صفحه <?php echo adminAssessmentPersianNumber($page); ?> از <?php echo adminAssessmentPersianNumber(max(1, (int) ceil($filteredCount / $pageSize))); ?></span>
  </div>
  <?php if (!$assessments): ?>
    <div class="admin-assessment-empty">با این فیلتر آزمونی پیدا نشد.</div>
  <?php else: ?>
  <div class="admin-assessment-table-wrap">
    <table>
      <thead><tr>
        <th>عنوان</th><th>کلاس و درس</th><th>معلم</th><th>نوع</th>
        <th>زمان برگزاری</th><th>سؤال</th><th>تلاش</th><th>وضعیت</th>
      </tr></thead>
      <tbody>
      <?php foreach ($assessments as $item):
        $opens = $item['opens_at'] !== null
            ? new DateTime($item['opens_at'], new DateTimeZone('Asia/Tehran'))
            : null;
        $closes = $item['closes_at'] !== null
            ? new DateTime($item['closes_at'], new DateTimeZone('Asia/Tehran'))
            : null;
        if ($item['status'] !== 'published') {
            $state = 'پیش‌نویس';
            $stateClass = 'draft';
        } elseif ($opens && $now < $opens) {
            $state = 'در انتظار شروع';
            $stateClass = 'upcoming';
        } elseif (!$closes || $now <= $closes) {
            $state = 'در حال برگزاری';
            $stateClass = 'active';
        } else {
            $state = 'پایان‌یافته';
            $stateClass = 'closed';
        }
      ?>
      <tr>
        <td><strong><?php echo adminAssessmentEscape($item['title']); ?></strong><small>شناسه <?php echo adminAssessmentPersianNumber($item['id']); ?></small></td>
        <td>پایه <?php echo adminAssessmentPersianNumber($item['grade']); ?> · <?php echo adminAssessmentEscape($item['class_name']); ?><small><?php echo adminAssessmentEscape($item['subject_name']); ?></small></td>
        <td><?php echo adminAssessmentEscape($item['teacher_name']); ?></td>
        <td><?php echo $item['kind'] === 'exam' ? 'آزمون' : 'کوییز'; ?></td>
        <td><?php if (!$opens && !$closes): ?>بدون محدودیت زمانی<?php else: ?><?php echo $opens ? adminAssessmentPersianNumber($opens->format('Y/m/d H:i')) : 'آزاد'; ?><small>تا <?php echo $closes ? adminAssessmentPersianNumber($closes->format('Y/m/d H:i')) : 'آزاد'; ?></small><?php endif; ?></td>
        <td><?php echo adminAssessmentPersianNumber($item['question_count']); ?></td>
        <td><?php echo adminAssessmentPersianNumber($item['attempt_count']); ?></td>
        <td><span class="state <?php echo adminAssessmentEscape($stateClass); ?>"><?php echo adminAssessmentEscape($state); ?></span></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <?php if ($filteredCount > $pageSize):
    $pageCount = (int) ceil($filteredCount / $pageSize);
    $baseQuery = array();
    if ($searchTerm !== '') { $baseQuery['q'] = $searchTerm; }
    if ($statusFilter !== '') { $baseQuery['status'] = $statusFilter; }
    if ($kindFilter !== '') { $baseQuery['kind'] = $kindFilter; }
  ?>
  <nav class="assessment-pagination" aria-label="صفحه‌های فهرست آزمون‌ها">
    <?php if ($page > 1): $baseQuery['page'] = $page - 1; ?>
      <a href="assessments.php?<?php echo adminAssessmentEscape(http_build_query($baseQuery)); ?>">صفحه قبلی</a>
    <?php endif; ?>
    <span>صفحه <?php echo adminAssessmentPersianNumber($page); ?> / <?php echo adminAssessmentPersianNumber($pageCount); ?></span>
    <?php if ($page < $pageCount): $baseQuery['page'] = $page + 1; ?>
      <a href="assessments.php?<?php echo adminAssessmentEscape(http_build_query($baseQuery)); ?>">صفحه بعدی</a>
    <?php endif; ?>
  </nav>
  <?php endif; ?>
</section>
<?php endif; ?>
<footer>این صفحه فقط برای نظارت مدیریتی است؛ پاسخ‌ها و نمرات دانش‌آموزان در دسترس این فهرست نیستند.</footer>
</main>
</body>
</html>
