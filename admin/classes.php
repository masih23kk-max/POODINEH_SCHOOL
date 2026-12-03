
<?php
$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';

if (!isset($_SESSION['classes_csrf'])) {
    $_SESSION['classes_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedCsrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (
        $submittedCsrf === '' ||
        !hash_equals($_SESSION['classes_csrf'], $submittedCsrf)
    ) {
        $message = 'درخواست نامعتبر است.';
        $messageType = 'error';

    } else {

        $grade = isset($_POST['grade']) && is_scalar($_POST['grade'])
            ? (int) $_POST['grade']
            : 0;

        $className = isset($_POST['class_name']) && is_string($_POST['class_name'])
            ? trim($_POST['class_name'])
            : '';

        if (!in_array($grade, [7, 8, 9], true)) {

            $message = 'پایه تحصیلی معتبر نیست.';
            $messageType = 'error';

        } elseif ($className === '' || mb_strlen($className) > 50) {

            $message = 'نام کلاس را وارد کنید.';
            $messageType = 'error';

        } else {

            try {
                $duplicateStmt = $pdo->prepare(
                    "SELECT id
                     FROM classes
                     WHERE grade = :grade
                       AND class_name = :class_name
                     LIMIT 1"
                );

                $duplicateStmt->execute([
                    ':grade' => $grade,
                    ':class_name' => $className
                ]);

                if ($duplicateStmt->fetch(PDO::FETCH_ASSOC)) {
                    $message = 'این کلاس قبلاً برای این پایه ساخته شده است.';
                    $messageType = 'error';
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO classes (grade, class_name)
                         VALUES (:grade, :class_name)"
                    );

                    $stmt->execute([
                        ':grade' => $grade,
                        ':class_name' => $className
                    ]);

                    $message = 'کلاس با موفقیت ساخته شد.';
                    $messageType = 'success';
                }

            } catch (PDOException $e) {

                if ($e->getCode() === '23000') {
                    $message = 'این کلاس قبلاً برای این پایه ساخته شده است.';
                } else {
                    $message = 'خطا در ذخیره کلاس. دوباره تلاش کنید.';
                }

                $messageType = 'error';
            }
        }
    }
}

$stmt = $pdo->query(
    "SELECT id, grade, class_name, created_at
     FROM classes
     WHERE is_active = 1
       AND grade IN (7, 8, 9)
     ORDER BY grade ASC, class_name ASC"
);

$classes = $stmt->fetchAll();

function classPersianNumber($number)
{
    return str_replace(
        ['0','1','2','3','4','5','6','7','8','9'],
        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
        (string) $number
    );
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>مدیریت کلاس‌ها | پودینه</title>

    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>
<body>

<div class="classes-page">

    <div class="classes-header">
        <div>
            <h1>مدیریت کلاس‌ها</h1>
            <p>ساخت و مشاهده کلاس‌های مدرسه</p>
        </div>

        <a href="dashboard.php" class="classes-back">
            بازگشت به داشبورد
        </a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="classes-message <?php echo htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8'); ?>">
            <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <div class="classes-layout">

        <section class="classes-panel">

            <h2>ساخت کلاس جدید</h2>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['classes_csrf'], ENT_QUOTES, 'UTF-8'); ?>"
                >

                <label for="grade">پایه تحصیلی</label>

                <select name="grade" id="grade" required>
                    <option value="">انتخاب پایه</option>
                    <option value="7">هفتم</option>
                    <option value="8">هشتم</option>
                    <option value="9">نهم</option>
                </select>

                <label for="class_name">نام کلاس</label>

                <input
                    type="text"
                    name="class_name"
                    id="class_name"
                    maxlength="50"
                    placeholder="مثلاً الف یا ۱"
                    required
                >

                <button type="submit">
                    ساخت کلاس
                </button>

            </form>

        </section>

        <section class="classes-panel">

            <h2>کلاس‌های ساخته‌شده</h2>

            <div class="classes-count">
                تعداد کلاس‌ها:
                <?php echo classPersianNumber(count($classes)); ?>
            </div>

            <?php if (count($classes) > 0): ?>

                <div class="classes-list">

                    <?php foreach ($classes as $class): ?>

                        <div class="class-item">

                            <div>
                                <strong>
                                    پایه <?php echo classPersianNumber($class['grade']); ?>
                                </strong>

                                <span>
                                    کلاس <?php echo htmlspecialchars($class['class_name'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <span class="class-status">
                                فعال
                            </span>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <p class="classes-empty">
                    هنوز کلاسی ساخته نشده است.
                </p>

            <?php endif; ?>

        </section>

    </div>

</div>

</body>
</html>
