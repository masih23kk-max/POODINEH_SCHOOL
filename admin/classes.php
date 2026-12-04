<?php
$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';

if (!isset($_SESSION['classes_csrf'])) {
    $_SESSION['classes_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

function classPersianNumber($number)
{
    return str_replace(
        ['0','1','2','3','4','5','6','7','8','9'],
        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
        (string) $number
    );
}

function classInputLength($value)
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if ($submittedCsrf === '' || !hash_equals($_SESSION['classes_csrf'], $submittedCsrf)) {
        $message = 'درخواست نامعتبر است.';
        $messageType = 'error';
    } else {
        $action = isset($_POST['class_action']) && is_string($_POST['class_action'])
            ? $_POST['class_action']
            : '';

        $classId = isset($_POST['class_id']) && is_scalar($_POST['class_id'])
            ? (int) $_POST['class_id']
            : 0;

        try {
            if ($action === 'create') {
                $grade = isset($_POST['grade']) && is_scalar($_POST['grade'])
                    ? (int) $_POST['grade']
                    : 0;
                $className = isset($_POST['class_name']) && is_string($_POST['class_name'])
                    ? trim($_POST['class_name'])
                    : '';

                if (!in_array($grade, [7, 8, 9], true)) {
                    throw new InvalidArgumentException('پایه تحصیلی معتبر نیست.');
                }
                if ($className === '' || classInputLength($className) > 50) {
                    throw new InvalidArgumentException('نام کلاس باید بین ۱ تا ۵۰ نویسه باشد.');
                }

                $duplicate = $pdo->prepare(
                    'SELECT id FROM classes WHERE grade = ? AND class_name = ? LIMIT 1'
                );
                $duplicate->execute([$grade, $className]);
                if ($duplicate->fetchColumn()) {
                    throw new InvalidArgumentException('این نام کلاس قبلاً برای این پایه ثبت شده است.');
                }

                $insert = $pdo->prepare(
                    'INSERT INTO classes (grade, class_name) VALUES (?, ?)'
                );
                $insert->execute([$grade, $className]);
                $message = 'کلاس با موفقیت ساخته شد.';
                $messageType = 'success';

            } elseif ($action === 'rename') {
                $className = isset($_POST['class_name']) && is_string($_POST['class_name'])
                    ? trim($_POST['class_name'])
                    : '';

                if ($classId <= 0 || $className === '' || classInputLength($className) > 50) {
                    throw new InvalidArgumentException('اطلاعات تغییر نام کلاس معتبر نیست.');
                }

                $classQuery = $pdo->prepare(
                    'SELECT id, grade FROM classes WHERE id = ? LIMIT 1'
                );
                $classQuery->execute([$classId]);
                $class = $classQuery->fetch(PDO::FETCH_ASSOC);
                if (!$class) {
                    throw new InvalidArgumentException('کلاس موردنظر پیدا نشد.');
                }

                $duplicate = $pdo->prepare(
                    'SELECT id FROM classes
                     WHERE grade = ? AND class_name = ? AND id <> ?
                     LIMIT 1'
                );
                $duplicate->execute([(int) $class['grade'], $className, $classId]);
                if ($duplicate->fetchColumn()) {
                    throw new InvalidArgumentException('این نام برای کلاس دیگری در همین پایه استفاده شده است.');
                }

                $rename = $pdo->prepare('UPDATE classes SET class_name = ? WHERE id = ?');
                $rename->execute([$className, $classId]);
                $message = 'نام کلاس با موفقیت تغییر کرد؛ سوابق قبلی حفظ شدند.';
                $messageType = 'success';

            } elseif ($action === 'toggle') {
                if ($classId <= 0) {
                    throw new InvalidArgumentException('شناسه کلاس معتبر نیست.');
                }

                $pdo->beginTransaction();

                $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                $lockSql = 'SELECT id, is_active FROM classes WHERE id = ? LIMIT 1';
                if ($driver === 'mysql') {
                    $lockSql .= ' FOR UPDATE';
                }
                $classQuery = $pdo->prepare($lockSql);
                $classQuery->execute([$classId]);
                $class = $classQuery->fetch(PDO::FETCH_ASSOC);

                if (!$class) {
                    throw new InvalidArgumentException('کلاس موردنظر پیدا نشد.');
                }

                $newStatus = (int) $class['is_active'] === 1 ? 0 : 1;

                if ($newStatus === 0) {
                    $studentCount = $pdo->prepare(
                        'SELECT COUNT(*) FROM students WHERE class_id = ?'
                    );
                    $studentCount->execute([$classId]);
                    if ((int) $studentCount->fetchColumn() > 0) {
                        throw new InvalidArgumentException(
                            'این کلاس هنوز پرونده دانش‌آموز دارد. ابتدا همه دانش‌آموزان را به کلاس مقصد منتقل کنید؛ سوابق حذف نمی‌شوند.'
                        );
                    }
                }

                $update = $pdo->prepare('UPDATE classes SET is_active = ? WHERE id = ?');
                $update->execute([$newStatus, $classId]);
                $pdo->commit();

                $message = $newStatus === 1
                    ? 'کلاس دوباره فعال شد.'
                    : 'کلاس غیرفعال شد؛ سوابق آن حفظ شده‌اند.';
                $messageType = 'success';

            } else {
                throw new InvalidArgumentException('عملیات درخواستی معتبر نیست.');
            }

        } catch (InvalidArgumentException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = $e->getMessage();
            $messageType = 'error';
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Poodineh class management error: ' . $e->getMessage());
            $message = 'خطا در ذخیره تغییرات کلاس. اطلاعات قبلی حفظ شدند.';
            $messageType = 'error';
        }
    }
}

$stmt = $pdo->query(
    'SELECT c.id, c.grade, c.class_name, c.is_active, c.created_at,
            (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id) AS student_count
     FROM classes c
     WHERE 1 = 1
       AND grade IN (7, 8, 9)
     ORDER BY c.is_active DESC, c.grade ASC, c.class_name ASC'
);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت کلاس‌ها | پودینه</title>
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
    <style>
        .class-item{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:16px;border:1px solid rgba(169,154,255,.2);border-radius:16px;margin:12px 0}
        .class-item-main{display:flex;flex-direction:column;gap:7px}
        .class-item-actions{display:flex;align-items:center;gap:9px;flex-wrap:wrap}
        .class-item input[type=text]{max-width:180px;min-width:110px}
        .class-action-button{border:0;border-radius:9px;padding:9px 13px;cursor:pointer;font:inherit}
        .class-action-button.primary{background:#a99aff;color:#171326}
        .class-action-button.muted{background:#39334e;color:#fff}
        .class-status{font-size:.85rem;padding:5px 10px;border-radius:20px;background:#243c37;color:#7de0c0}
        .class-status.inactive{background:#453b2b;color:#ffcf91}
        .class-count{color:#c3badf;font-size:.88rem}
        @media(max-width:600px){.class-item{align-items:stretch}.class-item-actions{width:100%}.class-item-actions form{flex:1}.class-item-actions input{width:100%;max-width:none!important;box-sizing:border-box}}
    </style>
</head>
<body>
<div class="classes-page">
    <div class="classes-header">
        <div>
            <h1>مدیریت کلاس‌ها</h1>
            <p>ساخت، تغییر نام و مدیریت وضعیت کلاس‌های پایه هفتم تا نهم</p>
        </div>
        <a href="dashboard.php" class="classes-back">بازگشت به داشبورد</a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="classes-message <?php echo htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8'); ?>">
            <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <div class="classes-layout">
        <section class="classes-panel">
            <h2>ساخت کلاس جدید</h2>
            <form id="class-create-form" method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['classes_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="class_action" value="create">
                <label for="grade">پایه تحصیلی</label>
                <select name="grade" id="grade" required>
                    <option value="">انتخاب پایه</option>
                    <option value="7">هفتم</option>
                    <option value="8">هشتم</option>
                    <option value="9">نهم</option>
                </select>
                <label for="class_name">نام کلاس</label>
                <input type="text" name="class_name" id="class_name" maxlength="50" placeholder="مثلاً الف یا ۱" required>
                <button type="submit">ساخت کلاس</button>
            </form>
        </section>

        <section class="classes-panel">
            <h2>فهرست کلاس‌ها</h2>
            <div class="classes-count">تعداد کل: <?php echo classPersianNumber(count($classes)); ?></div>
            <?php if ($classes): ?>
                <div class="classes-list">
                    <?php foreach ($classes as $class): ?>
                        <div class="class-item">
                            <div class="class-item-main">
                                <strong>پایه <?php echo classPersianNumber($class['grade']); ?> — کلاس <?php echo htmlspecialchars($class['class_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <span class="class-count">پرونده دانش‌آموزی متصل: <?php echo classPersianNumber($class['student_count']); ?></span>
                                <span class="class-status <?php echo (int) $class['is_active'] === 1 ? '' : 'inactive'; ?>">
                                    <?php echo (int) $class['is_active'] === 1 ? 'فعال' : 'غیرفعال'; ?>
                                </span>
                            </div>
                            <div class="class-item-actions">
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['classes_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="class_action" value="rename">
                                    <input type="hidden" name="class_id" value="<?php echo (int) $class['id']; ?>">
                                    <input type="text" name="class_name" maxlength="50" value="<?php echo htmlspecialchars($class['class_name'], ENT_QUOTES, 'UTF-8'); ?>" aria-label="نام جدید کلاس" required>
                                    <button class="class-action-button primary" type="submit">ذخیره نام</button>
                                </form>
                                <form method="post" onsubmit="return confirm('<?php echo (int) $class['is_active'] === 1 ? 'کلاس غیرفعال شود؟ اگر دانش‌آموزی به آن متصل باشد عملیات انجام نمی‌شود.' : 'کلاس دوباره فعال شود؟'; ?>');">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['classes_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="class_action" value="toggle">
                                    <input type="hidden" name="class_id" value="<?php echo (int) $class['id']; ?>">
                                    <button class="class-action-button muted" type="submit"><?php echo (int) $class['is_active'] === 1 ? 'غیرفعال‌سازی' : 'فعال‌سازی'; ?></button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="classes-empty">هنوز کلاسی ساخته نشده است.</p>
            <?php endif; ?>
        </section>
    </div>
</div>
</body>
</html>
