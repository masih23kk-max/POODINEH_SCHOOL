
<?php
date_default_timezone_set('Asia/Tehran');

$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';

/* =========================================================
   تنظیمات و توابع
========================================================= */

if (empty($_SESSION['teachers_csrf'])) {
    $_SESSION['teachers_csrf'] = bin2hex(random_bytes(32));
}

function teacherEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function teacherPostString($key, $default = '')
{
    if (!isset($_POST[$key]) || !is_scalar($_POST[$key])) {
        return $default;
    }

    return trim((string)$_POST[$key]);
}

function teacherLength($value)
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

function teacherRedirect($url = 'teachers.php')
{
    header('Location: ' . $url);
    exit;
}

function teacherNotice($message, $type = 'success')
{
    $_SESSION['teachers_notice'] = $message;
    $_SESSION['teachers_notice_type'] = $type;
}

function teacherMakeUsername($name)
{
    $name = str_replace(
        array('ي', 'ى', 'ك', 'ۀ', 'ة'),
        array('ی', 'ی', 'ک', 'ه', 'ه'),
        trim($name)
    );

    $map = array(
        'ا'=>'a','آ'=>'a','أ'=>'a','إ'=>'e',
        'ب'=>'b','پ'=>'p','ت'=>'t','ث'=>'s',
        'ج'=>'j','چ'=>'ch','ح'=>'h','خ'=>'kh',
        'د'=>'d','ذ'=>'z','ر'=>'r','ز'=>'z',
        'ژ'=>'zh','س'=>'s','ش'=>'sh','ص'=>'s',
        'ض'=>'z','ط'=>'t','ظ'=>'z','ع'=>'a',
        'غ'=>'gh','ف'=>'f','ق'=>'gh','ک'=>'k',
        'گ'=>'g','ل'=>'l','م'=>'m','ن'=>'n',
        'و'=>'v','ه'=>'h','ی'=>'y'
    );

    $result = '';

    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        $length = mb_strlen($name, 'UTF-8');

        for ($i = 0; $i < $length; $i++) {
            $char = mb_substr($name, $i, 1, 'UTF-8');

            if (isset($map[$char])) {
                $result .= $map[$char];
            } elseif (preg_match('/[a-zA-Z0-9]/', $char)) {
                $result .= strtolower($char);
            } elseif (in_array($char, array(' ', '-', '_'), true)) {
                $result .= '_';
            }
        }
    } else {
        $result = strtolower(
            preg_replace('/[^a-zA-Z0-9]+/', '_', $name)
        );
    }

    $result = trim(preg_replace('/_+/', '_', $result), '_');

    if ($result === '') {
        $result = 'teacher';
    }

    return substr($result, 0, 40);
}

function teacherCleanUsername($username)
{
    $username = strtolower(trim($username));
    return preg_replace('/[^a-z0-9._-]/', '', $username);
}

function teacherUsernameExists($pdo, $username, $exceptId = 0)
{
    $query = $pdo->prepare(
        "SELECT id FROM users
         WHERE username = ?
           AND id <> ?
         LIMIT 1"
    );

    $query->execute(array($username, $exceptId));
    return (bool)$query->fetch(PDO::FETCH_ASSOC);
}

function teacherUniqueUsername($pdo, $base)
{
    $base = teacherCleanUsername($base);

    if ($base === '') {
        $base = 'teacher';
    }

    $username = substr($base, 0, 40);
    $number = 1;

    while (teacherUsernameExists($pdo, $username)) {
        $number++;
        $suffix = (string)$number;
        $username = substr($base, 0, 40 - strlen($suffix)) . $suffix;
    }

    return $username;
}

function teacherCleanSubjects($subjects)
{
    $result = array();

    foreach ((array)$subjects as $subject) {
        if (!is_scalar($subject)) {
            continue;
        }

        $subject = trim((string)$subject);

        if ($subject !== '' && teacherLength($subject) <= 100) {
            $result[] = $subject;
        }
    }

    return array_values(array_unique($result));
}

function teacherCleanGrades($grades)
{
    $result = array();

    foreach ((array)$grades as $grade) {
        if (!is_scalar($grade)) {
            continue;
        }

        $grade = (int)$grade;

        if (in_array($grade, array(7, 8, 9), true)) {
            $result[] = $grade;
        }
    }

    return array_values(array_unique($result));
}

function teacherSaveCategories($pdo, $teacherId, $subjects, $grades)
{
    $subjects = teacherCleanSubjects($subjects);
    $grades = teacherCleanGrades($grades);

    $delete = $pdo->prepare(
        "DELETE FROM teacher_subjects WHERE teacher_id = ?"
    );
    $delete->execute(array($teacherId));

    $delete = $pdo->prepare(
        "DELETE FROM teacher_grades WHERE teacher_id = ?"
    );
    $delete->execute(array($teacherId));

    $insertSubject = $pdo->prepare(
        "INSERT IGNORE INTO teacher_subjects
         (teacher_id, subject_name) VALUES (?, ?)"
    );

    foreach ($subjects as $subject) {
        $insertSubject->execute(array($teacherId, $subject));
    }

    $insertGrade = $pdo->prepare(
        "INSERT IGNORE INTO teacher_grades
         (teacher_id, grade) VALUES (?, ?)"
    );

    foreach ($grades as $grade) {
        $insertGrade->execute(array($teacherId, $grade));
    }

    /*
     * درس‌ها و پایه‌هایی که از تخصیص کلاس به دست آمده‌اند
     * نباید با ذخیره دسته‌بندی حذف شوند.
     */
    $sync = $pdo->prepare(
        "SELECT DISTINCT ta.subject_name, c.grade
         FROM teacher_assignments ta
         INNER JOIN classes c ON c.id = ta.class_id
          WHERE ta.teacher_id = ?
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)"
    );

    $sync->execute(array($teacherId));

    while ($row = $sync->fetch(PDO::FETCH_ASSOC)) {
        $insertSubject->execute(array(
            $teacherId,
            $row['subject_name']
        ));

        $insertGrade->execute(array(
            $teacherId,
            (int)$row['grade']
        ));
    }
}

function teacherGetById($pdo, $teacherId)
{
    $query = $pdo->prepare(
        "SELECT id, full_name, username, is_active, created_at
         FROM users
         WHERE id = ? AND role = 'teacher'
         LIMIT 1"
    );

    $query->execute(array($teacherId));
    return $query->fetch(PDO::FETCH_ASSOC);
}

/* =========================================================
   درس‌های پیش‌فرض
========================================================= */

$subjectsList = array(
    'ریاضی',
    'علوم',
    'فارسی',
    'عربی',
    'زبان انگلیسی',
    'مطالعات اجتماعی',
    'پیام‌های آسمان',
    'قرآن',
    'کار و فناوری',
    'فرهنگ و هنر',
    'ورزش',
    'تفکر و سبک زندگی'
);

/* =========================================================
   پیام صفحه
========================================================= */

$notice = '';
$noticeType = 'success';

if (isset($_SESSION['teachers_notice'])) {
    $notice = $_SESSION['teachers_notice'];
    $noticeType = isset($_SESSION['teachers_notice_type'])
        ? $_SESSION['teachers_notice_type']
        : 'success';

    unset(
        $_SESSION['teachers_notice'],
        $_SESSION['teachers_notice_type']
    );
}

/* =========================================================
   پردازش فرم‌ها
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = isset($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;

    if (
        !is_string($csrfToken) ||
        !isset($_SESSION['teachers_csrf']) ||
        !hash_equals($_SESSION['teachers_csrf'], $csrfToken)
    ) {
        http_response_code(403);
        exit('درخواست نامعتبر است. صفحه را دوباره بارگذاری کنید.');
    }

    $action = teacherPostString('action');

    try {

        /* -------------------------------------------------
           ساخت یا ویرایش اطلاعات معلم
        ------------------------------------------------- */

        if ($action === 'save_teacher') {

            $teacherId = (int)teacherPostString('teacher_id', '0');
            $fullName = teacherPostString('full_name');

            if ($fullName === '') {
                throw new Exception('نام معلم را وارد کنید.');
            }

            if (teacherLength($fullName) > 150) {
                throw new Exception('نام معلم بیش از حد طولانی است.');
            }

            $subjects = teacherCleanSubjects(
                isset($_POST['subjects']) ? $_POST['subjects'] : array()
            );

            $customSubject = teacherPostString('custom_subject');

            if ($customSubject !== '') {
                foreach (explode(',', $customSubject) as $item) {
                    $item = trim($item);

                    if ($item !== '' && teacherLength($item) <= 100) {
                        $subjects[] = $item;
                    }
                }
            }

            $subjects = teacherCleanSubjects($subjects);

            $grades = teacherCleanGrades(
                isset($_POST['grades']) ? $_POST['grades'] : array()
            );

            if ($teacherId > 0) {

                $teacher = teacherGetById($pdo, $teacherId);

                if (!$teacher) {
                    throw new Exception('معلم موردنظر پیدا نشد.');
                }

                $username = teacherCleanUsername(
                    teacherPostString('username')
                );

                if (
                    $username === '' ||
                    !preg_match('/^[a-z0-9._-]{3,40}$/', $username)
                ) {
                    throw new Exception(
                        'نام کاربری باید ۳ تا ۴۰ کاراکتر انگلیسی، عدد یا . _ - باشد.'
                    );
                }

                if (teacherUsernameExists($pdo, $username, $teacherId)) {
                    throw new Exception('این نام کاربری قبلاً استفاده شده است.');
                }

                $pdo->beginTransaction();

                $update = $pdo->prepare(
                    "UPDATE users
                     SET full_name = ?, username = ?
                     WHERE id = ? AND role = 'teacher'"
                );

                $update->execute(array(
                    $fullName,
                    $username,
                    $teacherId
                ));

                teacherSaveCategories(
                    $pdo,
                    $teacherId,
                    $subjects,
                    $grades
                );

                $pdo->commit();

                teacherNotice('اطلاعات معلم با موفقیت ویرایش شد.');
                teacherRedirect('teachers.php?edit=' . $teacherId);
            }

            /* ساخت حساب جدید */

            $username = teacherUniqueUsername(
                $pdo,
                teacherMakeUsername($fullName)
            );

            $temporaryPassword = bin2hex(random_bytes(16));
            $passwordHash = password_hash(
                $temporaryPassword,
                PASSWORD_DEFAULT
            );

            if ($passwordHash === false) {
                throw new Exception('ساخت رمز عبور با خطا مواجه شد.');
            }

            $pdo->beginTransaction();

            $insert = $pdo->prepare(
                "INSERT INTO users
                 (username, password_hash, full_name, role,
                  is_active, must_change_password)
                 VALUES (?, ?, ?, 'teacher', 1, 1)"
            );

            $insert->execute(array(
                $username,
                $passwordHash,
                $fullName
            ));

            $teacherId = (int)$pdo->lastInsertId();

            $history = $pdo->prepare(
                "INSERT INTO password_history
                 (user_id, password_hash)
                 VALUES (?, ?)"
            );
            $history->execute(array($teacherId, $passwordHash));

            teacherSaveCategories(
                $pdo,
                $teacherId,
                $subjects,
                $grades
            );

            $pdo->commit();

            teacherNotice(
                "حساب معلم ساخته شد.\n"
                . "نام کاربری: " . $username . "\n"
                . "رمز اولیه: " . $temporaryPassword,
                'credentials'
            );

            teacherRedirect('teachers.php?edit=' . $teacherId);
        }

        /* -------------------------------------------------
           تغییر رمز معلم توسط مدیر
        ------------------------------------------------- */

        if ($action === 'reset_teacher_password') {

            $teacherId = (int)teacherPostString('teacher_id', '0');
            $teacher = teacherGetById($pdo, $teacherId);

            if (!$teacher) {
                throw new Exception('معلم موردنظر پیدا نشد.');
            }

            $temporaryPassword = bin2hex(random_bytes(16));
            $passwordHash = password_hash(
                $temporaryPassword,
                PASSWORD_DEFAULT
            );

            if ($passwordHash === false) {
                throw new Exception('ساخت رمز جدید ناموفق بود.');
            }

            $pdo->beginTransaction();

            $update = $pdo->prepare(
                "UPDATE users
                 SET password_hash = ?,
                     must_change_password = 1
                 WHERE id = ? AND role = 'teacher'"
            );

            $update->execute(array($passwordHash, $teacherId));

            $history = $pdo->prepare(
                "INSERT INTO password_history
                 (user_id, password_hash)
                 VALUES (?, ?)"
            );

            $history->execute(array($teacherId, $passwordHash));

            $pdo->commit();

            teacherNotice(
                "رمز معلم بازنشانی شد.\n"
                . "نام کاربری: " . $teacher['username'] . "\n"
                . "رمز موقت جدید: " . $temporaryPassword
            );

            teacherRedirect('teachers.php?edit=' . $teacherId);
        }

        /* -------------------------------------------------
           افزودن یا ویرایش تخصیص
        ------------------------------------------------- */

        if ($action === 'save_assignment') {

            $teacherId = (int)teacherPostString('teacher_id', '0');
            $assignmentId = (int)teacherPostString('assignment_id', '0');
            $classId = (int)teacherPostString('class_id', '0');
            $subject = teacherPostString('assignment_subject');

            if ($teacherId < 1 || $classId < 1 || $subject === '') {
                throw new Exception('معلم، کلاس و درس را انتخاب کنید.');
            }

            if (teacherLength($subject) > 100) {
                throw new Exception('نام درس بیش از ۱۰۰ حرف است.');
            }

            if (!teacherGetById($pdo, $teacherId)) {
                throw new Exception('معلم موردنظر پیدا نشد.');
            }

            $classQuery = $pdo->prepare(
                "SELECT id, grade
                 FROM classes
                 WHERE id = ?
                   AND is_active = 1
                   AND grade IN (7, 8, 9)
                 LIMIT 1"
            );

            $classQuery->execute(array($classId));
            $class = $classQuery->fetch(PDO::FETCH_ASSOC);

            if (!$class) {
                throw new Exception('کلاس پیدا نشد یا غیرفعال است.');
            }

            $pdo->beginTransaction();

            $duplicate = $pdo->prepare(
                "SELECT id
                 FROM teacher_assignments
                 WHERE teacher_id = ?
                   AND class_id = ?
                   AND subject_name = ?
                   AND id <> ?
                 LIMIT 1"
            );

            $duplicate->execute(array(
                $teacherId,
                $classId,
                $subject,
                $assignmentId
            ));

            if ($duplicate->fetch(PDO::FETCH_ASSOC)) {
                throw new Exception(
                    'این درس قبلاً برای همین کلاس به معلم تخصیص داده شده است.'
                );
            }

            if ($assignmentId > 0) {

                $checkAssignment = $pdo->prepare(
                    "SELECT id
                     FROM teacher_assignments
                     WHERE id = ? AND teacher_id = ?
                     LIMIT 1"
                );

                $checkAssignment->execute(array(
                    $assignmentId,
                    $teacherId
                ));

                if (!$checkAssignment->fetch(PDO::FETCH_ASSOC)) {
                    throw new Exception('تخصیص موردنظر پیدا نشد.');
                }

                $update = $pdo->prepare(
                    "UPDATE teacher_assignments
                     SET class_id = ?, subject_name = ?
                     WHERE id = ? AND teacher_id = ?"
                );

                $update->execute(array(
                    $classId,
                    $subject,
                    $assignmentId,
                    $teacherId
                ));

                $message = 'تخصیص کلاس و درس ویرایش شد.';

            } else {

                $insert = $pdo->prepare(
                    "INSERT INTO teacher_assignments
                     (teacher_id, class_id, subject_name)
                     VALUES (?, ?, ?)"
                );

                $insert->execute(array(
                    $teacherId,
                    $classId,
                    $subject
                ));

                $message = 'تخصیص کلاس و درس ثبت شد.';
            }

            $insertSubject = $pdo->prepare(
                "INSERT IGNORE INTO teacher_subjects
                 (teacher_id, subject_name)
                 VALUES (?, ?)"
            );
            $insertSubject->execute(array($teacherId, $subject));

            $insertGrade = $pdo->prepare(
                "INSERT IGNORE INTO teacher_grades
                 (teacher_id, grade)
                 VALUES (?, ?)"
            );
            $insertGrade->execute(array(
                $teacherId,
                (int)$class['grade']
            ));

            $pdo->commit();

            teacherNotice($message);
            teacherRedirect('teachers.php?edit=' . $teacherId);
        }

        /* -------------------------------------------------
           حذف تخصیص
        ------------------------------------------------- */

        if ($action === 'delete_assignment') {

            $teacherId = (int)teacherPostString('teacher_id', '0');
            $assignmentId = (int)teacherPostString('assignment_id', '0');

            if (!teacherGetById($pdo, $teacherId)) {
                throw new Exception('معلم موردنظر پیدا نشد.');
            }

            $delete = $pdo->prepare(
                "DELETE FROM teacher_assignments
                 WHERE id = ? AND teacher_id = ?"
            );

            $delete->execute(array($assignmentId, $teacherId));

            teacherNotice('تخصیص حذف شد.');
            teacherRedirect('teachers.php?edit=' . $teacherId);
        }

        /* -------------------------------------------------
           فعال / غیرفعال کردن معلم
        ------------------------------------------------- */

        if ($action === 'toggle_teacher') {

            $teacherId = (int)teacherPostString('teacher_id', '0');

            if (!teacherGetById($pdo, $teacherId)) {
                throw new Exception('معلم موردنظر پیدا نشد.');
            }

            $toggle = $pdo->prepare(
                "UPDATE users
                 SET is_active = IF(is_active = 1, 0, 1)
                 WHERE id = ? AND role = 'teacher'"
            );

            $toggle->execute(array($teacherId));

            teacherNotice('وضعیت حساب معلم تغییر کرد.');
            teacherRedirect();
        }

        /* -------------------------------------------------
           حذف معلم
        ------------------------------------------------- */

        if ($action === 'delete_teacher') {

            $teacherId = (int)teacherPostString('teacher_id', '0');

            if (!teacherGetById($pdo, $teacherId)) {
                throw new Exception('معلم موردنظر پیدا نشد.');
            }

            /*
             * ابتدا دسترسی حساب قطع می‌شود.
             */
            $deactivate = $pdo->prepare(
                "UPDATE users
                 SET is_active = 0
                 WHERE id = ? AND role = 'teacher'"
            );

            $deactivate->execute(array($teacherId));

            try {
                $pdo->beginTransaction();

                /*
                 * حذف کاربر می‌تواند به‌واسطهٔ کلیدهای خارجی، تکالیف، اطلاعیه‌ها،
                 * آزمون‌ها، پیام‌ها و سوابق مدرسه را به‌صورت آبشاری پاک کند.
                 * تا وقتی هرکدام از این سوابق وجود دارد، حذف دائمی ممنوع است.
                 */
                $protectedTeacherHistory = array(
                    'teacher_homework' => 'teacher_id',
                    'school_announcements' => 'author_id',
                    'teacher_assessments' => 'teacher_id',
                    'school_conversations' => 'created_by',
                    'school_messages' => 'sender_id',
                    'school_notifications' => 'author_id',
                    'class_schedules' => 'teacher_id',
                    'attendance_records' => 'teacher_id',
                    'student_discipline_records' => 'teacher_id'
                );

                /*
                 * Also preserve class/direct conversations where this teacher
                 * only received messages and never authored one.
                 */
                $receivedTeacherMessageHistory = $pdo->prepare("
                    SELECT 1
                    FROM conversation_members cm
                    INNER JOIN school_messages sm
                        ON sm.conversation_id = cm.conversation_id
                    WHERE cm.user_id = ?
                    LIMIT 1
                ");
                $receivedTeacherMessageHistory->execute(array($teacherId));

                if ($receivedTeacherMessageHistory->fetchColumn()) {
                    throw new Exception('Teacher has received school messages; permanent deletion was blocked.');
                }

                foreach ($protectedTeacherHistory as $historyTable => $historyColumn) {
                    $historyCheck = $pdo->prepare(
                        'SELECT COUNT(*) FROM ' . $historyTable . ' WHERE ' . $historyColumn . ' = ?'
                    );
                    $historyCheck->execute(array($teacherId));

                    if ((int) $historyCheck->fetchColumn() > 0) {
                        throw new Exception('Teacher has linked school history; permanent deletion was blocked.');
                    }
                }

                $tables = array(
                    'teacher_subjects' => 'teacher_id',
                    'teacher_grades' => 'teacher_id',
                    'teacher_assignments' => 'teacher_id',
                    'password_history' => 'user_id'
                );

                foreach ($tables as $table => $column) {
                    $delete = $pdo->prepare(
                        "DELETE FROM " . $table . "
                         WHERE " . $column . " = ?"
                    );
                    $delete->execute(array($teacherId));
                }

                $deleteUser = $pdo->prepare(
                    "DELETE FROM users
                     WHERE id = ? AND role = 'teacher'"
                );

                $deleteUser->execute(array($teacherId));

                $pdo->commit();

                teacherNotice('حساب معلم حذف شد.');

            } catch (Exception $deleteError) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                try {
                    $deactivateTeacher = $pdo->prepare(
                        "UPDATE users SET is_active = 0 WHERE id = ? AND role = 'teacher'"
                    );
                    $deactivateTeacher->execute(array($teacherId));
                } catch (Exception $deactivateError) {
                    // Keep the original deletion failure visible if deactivation also fails.
                }

                teacherNotice(
                    'حذف دائمی انجام نشد؛ حساب معلم برای حفظ سوابق غیرفعال شد.',
                    'error'
                );
            }

            teacherRedirect();
        }

        throw new Exception('عملیات ناشناخته است.');

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        teacherNotice($e->getMessage(), 'error');
        teacherRedirect();
    }
}

/* =========================================================
   درس‌های موجود
========================================================= */

$subjectOptions = $subjectsList;

try {
    $query = $pdo->query(
        "SELECT subject_name FROM teacher_subjects
         UNION
         SELECT subject_name FROM teacher_assignments
         ORDER BY subject_name ASC"
    );

    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        $subjectOptions[] = trim((string)$row['subject_name']);
    }
} catch (Exception $e) {
    // درس‌های پیش‌فرض باقی می‌مانند.
}

$subjectOptions = teacherCleanSubjects($subjectOptions);

/* =========================================================
   جست‌وجو و فیلتر
========================================================= */

$search = isset($_GET['q']) && is_scalar($_GET['q'])
    ? trim((string)$_GET['q'])
    : '';

$subjectFilter = isset($_GET['subject']) && is_scalar($_GET['subject'])
    ? trim((string)$_GET['subject'])
    : '';

$gradeFilter = isset($_GET['grade']) && is_scalar($_GET['grade'])
    ? (int)$_GET['grade']
    : 0;

$statusFilter = isset($_GET['status']) && is_scalar($_GET['status'])
    ? (string)$_GET['status']
    : '';

$page = isset($_GET['page']) && is_scalar($_GET['page'])
    ? max(1, (int)$_GET['page'])
    : 1;

$perPage = 25;

$where = array("u.role = 'teacher'");
$params = array();

if ($search !== '') {
    $where[] = "(u.full_name LIKE ? OR u.username LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

if ($subjectFilter !== '') {
    $where[] = "(
        EXISTS (
            SELECT 1 FROM teacher_subjects ts
            WHERE ts.teacher_id = u.id
              AND ts.subject_name = ?
        )
        OR EXISTS (
            SELECT 1 FROM teacher_assignments ta
            INNER JOIN classes assigned_class
                ON assigned_class.id = ta.class_id
               AND assigned_class.is_active = 1
               AND assigned_class.grade IN (7, 8, 9)
            WHERE ta.teacher_id = u.id
              AND ta.subject_name = ?
        )
    )";

    $params[] = $subjectFilter;
    $params[] = $subjectFilter;
}

if (in_array($gradeFilter, array(7, 8, 9), true)) {
    $where[] = "(
        EXISTS (
            SELECT 1 FROM teacher_grades tg
            WHERE tg.teacher_id = u.id
              AND tg.grade = ?
        )
        OR EXISTS (
            SELECT 1
            FROM teacher_assignments ta
            INNER JOIN classes c ON c.id = ta.class_id
            WHERE ta.teacher_id = u.id
              AND c.is_active = 1
              AND c.grade IN (7, 8, 9)
              AND c.grade = ?
        )
    )";

    $params[] = $gradeFilter;
    $params[] = $gradeFilter;
}

if ($statusFilter === 'active') {
    $where[] = 'u.is_active = 1';
} elseif ($statusFilter === 'inactive') {
    $where[] = 'u.is_active = 0';
}

$whereSql = implode(' AND ', $where);

$countQuery = $pdo->prepare(
    "SELECT COUNT(*) FROM users u WHERE " . $whereSql
);
$countQuery->execute($params);

$totalTeachers = (int)$countQuery->fetchColumn();
$totalPages = max(1, (int)ceil($totalTeachers / $perPage));

$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$listQuery = $pdo->prepare(
    "SELECT u.id, u.full_name, u.username,
            u.is_active, u.created_at
     FROM users u
     WHERE " . $whereSql . "
     ORDER BY u.full_name ASC
     LIMIT " . (int)$perPage . "
     OFFSET " . (int)$offset
);

$listQuery->execute($params);
$teachers = $listQuery->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   اطلاعات ویرایش
========================================================= */

$editTeacher = null;
$editSubjects = array();
$editGrades = array();
$editCustomSubjects = array();

$editId = isset($_GET['edit']) && is_scalar($_GET['edit'])
    ? (int)$_GET['edit']
    : 0;

if ($editId > 0) {
    $editTeacher = teacherGetById($pdo, $editId);

    if ($editTeacher) {
        $query = $pdo->prepare(
            "SELECT subject_name
             FROM teacher_subjects
             WHERE teacher_id = ?
             ORDER BY subject_name"
        );
        $query->execute(array($editId));

        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $subject = $row['subject_name'];
            $editSubjects[] = $subject;

            if (!in_array($subject, $subjectsList, true)) {
                $editCustomSubjects[] = $subject;
            }
        }

        $query = $pdo->prepare(
            "SELECT grade FROM teacher_grades
             WHERE teacher_id = ?
             ORDER BY grade"
        );
        $query->execute(array($editId));

        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $editGrades[] = (int)$row['grade'];
        }
    }
}

/* =========================================================
   کلاس‌ها و تخصیص‌ها
========================================================= */

$availableClasses = $pdo->query(
    "SELECT id, grade, class_name
     FROM classes
     WHERE is_active = 1
       AND grade IN (7, 8, 9)
     ORDER BY grade, class_name"
)->fetchAll(PDO::FETCH_ASSOC);

$teacherAssignments = array();

if ($editTeacher) {
    $query = $pdo->prepare(
        "SELECT ta.id, ta.class_id, ta.subject_name,
                c.grade, c.class_name
         FROM teacher_assignments ta
         INNER JOIN classes c ON c.id = ta.class_id
         WHERE ta.teacher_id = ?
           AND c.is_active = 1
           AND c.grade IN (7, 8, 9)
         ORDER BY c.grade, c.class_name, ta.subject_name"
    );

    $query->execute(array($editId));
    $teacherAssignments = $query->fetchAll(PDO::FETCH_ASSOC);
}

/* تخصیص انتخاب‌شده برای ویرایش */

$editAssignment = null;

$editAssignmentId = isset($_GET['edit_assignment'])
    && is_scalar($_GET['edit_assignment'])
    ? (int)$_GET['edit_assignment']
    : 0;

if ($editTeacher && $editAssignmentId > 0) {
    $query = $pdo->prepare(
        "SELECT ta.id, ta.class_id, ta.subject_name
         FROM teacher_assignments ta
          INNER JOIN classes c
             ON c.id = ta.class_id
            AND c.is_active = 1
            AND c.grade IN (7, 8, 9)
          WHERE ta.id = ? AND ta.teacher_id = ?
          LIMIT 1"
    );

    $query->execute(array($editAssignmentId, $editId));
    $editAssignment = $query->fetch(PDO::FETCH_ASSOC);
}

/* =========================================================
   کارتابل مشاهده معلم
========================================================= */

$viewTeacher = null;
$viewAssignments = array();
$viewSubjects = array();
$viewGrades = array();

$viewId = isset($_GET['view']) && is_scalar($_GET['view'])
    ? (int)$_GET['view']
    : 0;

if ($viewId > 0) {
    $viewTeacher = teacherGetById($pdo, $viewId);

    if ($viewTeacher) {
        $query = $pdo->prepare(
            "SELECT ta.subject_name, c.grade, c.class_name
             FROM teacher_assignments ta
             INNER JOIN classes c ON c.id = ta.class_id
              WHERE ta.teacher_id = ?
                AND c.is_active = 1
                AND c.grade IN (7, 8, 9)
              ORDER BY c.grade, c.class_name, ta.subject_name"
        );
        $query->execute(array($viewId));
        $viewAssignments = $query->fetchAll(PDO::FETCH_ASSOC);

        $query = $pdo->prepare(
            "SELECT subject_name FROM teacher_subjects
             WHERE teacher_id = ? ORDER BY subject_name"
        );
        $query->execute(array($viewId));

        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $viewSubjects[] = $row['subject_name'];
        }

        $query = $pdo->prepare(
            "SELECT grade FROM teacher_grades
             WHERE teacher_id = ? ORDER BY grade"
        );
        $query->execute(array($viewId));

        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $viewGrades[] = (int)$row['grade'];
        }
    }
}

/* =========================================================
   دسته‌بندی فهرست
========================================================= */

$teacherCategories = array();

if (count($teachers) > 0) {
    $teacherIds = array();

    foreach ($teachers as $teacher) {
        $teacherIds[] = (int)$teacher['id'];
    }

    $marks = implode(',', array_fill(0, count($teacherIds), '?'));

    $query = $pdo->prepare(
        "SELECT teacher_id, subject_name
         FROM teacher_subjects
         WHERE teacher_id IN (" . $marks . ")"
    );
    $query->execute($teacherIds);

    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        $id = (int)$row['teacher_id'];

        if (!isset($teacherCategories[$id])) {
            $teacherCategories[$id] = array(
                'subjects' => array(),
                'grades' => array()
            );
        }

        $teacherCategories[$id]['subjects'][] = $row['subject_name'];
    }

    $query = $pdo->prepare(
        "SELECT teacher_id, grade
         FROM teacher_grades
         WHERE teacher_id IN (" . $marks . ")"
    );
    $query->execute($teacherIds);

    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        $id = (int)$row['teacher_id'];

        if (!isset($teacherCategories[$id])) {
            $teacherCategories[$id] = array(
                'subjects' => array(),
                'grades' => array()
            );
        }

        $teacherCategories[$id]['grades'][] = (int)$row['grade'];
    }

    $query = $pdo->prepare(
        "SELECT ta.teacher_id, ta.subject_name, c.grade
         FROM teacher_assignments ta
         INNER JOIN classes c ON c.id = ta.class_id
         WHERE ta.teacher_id IN (" . $marks . ")"
    );
    $query->execute($teacherIds);

    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        $id = (int)$row['teacher_id'];

        if (!isset($teacherCategories[$id])) {
            $teacherCategories[$id] = array(
                'subjects' => array(),
                'grades' => array()
            );
        }

        $teacherCategories[$id]['subjects'][] = $row['subject_name'];
        $teacherCategories[$id]['grades'][] = (int)$row['grade'];
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>مدیریت معلم‌ها | پودینه</title>
    <link rel="stylesheet" href="../assets/css/admin-teachers.css?v=6">
    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>
<body>

<div class="teachers-page">

<header class="teachers-header">
    <div>
        <h1>مدیریت معلم‌ها</h1>
        <p>مدیریت حساب، درس‌ها، پایه‌ها و کلاس‌های معلمان</p>
    </div>
    <a class="back-link" href="dashboard.php">بازگشت به داشبورد</a>
</header>

<?php if ($notice !== ''): ?>
    <div class="notice <?php echo teacherEscape($noticeType); ?>">
        <pre><?php echo teacherEscape($notice); ?></pre>
    </div>
<?php endif; ?>

<?php if ($viewTeacher): ?>
<section class="teacher-list-card">
    <div class="list-heading">
        <div>
            <h2>کارتابل اطلاعات معلم</h2>
            <p><?php echo teacherEscape($viewTeacher['full_name']); ?></p>
        </div>
        <a class="cancel-button" href="teachers.php">بستن کارتابل</a>
    </div>

    <div class="teacher-profile-details">
        <p><strong>نام:</strong> <?php echo teacherEscape($viewTeacher['full_name']); ?></p>
        <p><strong>نام کاربری:</strong> <?php echo teacherEscape($viewTeacher['username']); ?></p>
        <p><strong>وضعیت:</strong> <?php echo $viewTeacher['is_active'] ? 'فعال' : 'غیرفعال'; ?></p>
        <p><strong>تاریخ ایجاد:</strong> <?php echo teacherEscape($viewTeacher['created_at']); ?></p>
        <p><strong>درس‌ها:</strong>
            <?php echo teacherEscape(implode('، ', array_unique($viewSubjects))); ?>
        </p>
        <p><strong>پایه‌ها:</strong>
            <?php
            $labels = array();
            foreach (array_unique($viewGrades) as $grade) {
                $labels[] = 'پایه ' . (int)$grade;
            }
            echo teacherEscape(implode('، ', $labels));
            ?>
        </p>
    </div>

    <h3>کلاس‌ها و درس‌ها</h3>

    <div class="teachers-table-wrap">
        <table class="teachers-table">
            <thead>
            <tr>
                <th>پایه</th>
                <th>کلاس</th>
                <th>درس</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$viewAssignments): ?>
                <tr><td colspan="3" class="empty-row">تخصیصی ثبت نشده است.</td></tr>
            <?php else: ?>
                <?php foreach ($viewAssignments as $item): ?>
                <tr>
                    <td>پایه <?php echo (int)$item['grade']; ?></td>
                    <td><?php echo teacherEscape($item['class_name']); ?></td>
                    <td><?php echo teacherEscape($item['subject_name']); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="form-actions">
        <a class="small-button edit-button"
           href="teachers.php?edit=<?php echo (int)$viewTeacher['id']; ?>">
            ویرایش معلم
        </a>
    </div>
</section>
<?php elseif ($viewId > 0): ?>
    <div class="notice error">معلم موردنظر پیدا نشد.</div>
<?php endif; ?>

<section class="teacher-form-card">
    <h2><?php echo $editTeacher ? 'ویرایش اطلاعات معلم' : 'افزودن معلم جدید'; ?></h2>

    <form method="post" action="teachers.php">
        <input type="hidden" name="csrf_token"
               value="<?php echo teacherEscape($_SESSION['teachers_csrf']); ?>">
        <input type="hidden" name="action" value="save_teacher">
        <input type="hidden" name="teacher_id"
               value="<?php echo $editTeacher ? (int)$editTeacher['id'] : 0; ?>">

        <div class="form-group">
            <label for="full_name">نام و نام خانوادگی</label>
            <input type="text" id="full_name" name="full_name"
                   required maxlength="150"
                   value="<?php echo $editTeacher ? teacherEscape($editTeacher['full_name']) : ''; ?>">
        </div>

        <?php if ($editTeacher): ?>
        <div class="form-group">
            <label for="username">نام کاربری</label>
            <input type="text" id="username" name="username"
                   required minlength="3" maxlength="40"
                   pattern="[a-zA-Z0-9._-]+"
                   dir="ltr"
                   value="<?php echo teacherEscape($editTeacher['username']); ?>">
            <small>فقط حروف انگلیسی، عدد و . _ - مجاز است.</small>
        </div>
        <?php else: ?>
        <div class="username-preview">
            نام کاربری پیشنهادی:
            <span id="usernamePreview"></span>
        </div>
        <?php endif; ?>

        <div class="form-group">
            <label>درس‌های تدریس</label>
            <div class="checkbox-grid">
                <?php foreach ($subjectsList as $subject): ?>
                <label class="check-option">
                    <input type="checkbox" name="subjects[]"
                           value="<?php echo teacherEscape($subject); ?>"
                        <?php echo in_array($subject, $editSubjects, true) ? 'checked' : ''; ?>>
                    <span><?php echo teacherEscape($subject); ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="custom_subject">درس‌های اختصاصی</label>
            <input type="text" id="custom_subject" name="custom_subject"
                   value="<?php echo teacherEscape(implode(', ', $editCustomSubjects)); ?>"
                   placeholder="مثلاً رباتیک، خوشنویسی">
            <small>برای چند درس، آن‌ها را با ویرگول جدا کن.</small>
        </div>

        <div class="form-group">
            <label>پایه‌های تدریس</label>
            <div class="grade-options">
                <?php foreach (array(7, 8, 9) as $grade): ?>
                <label class="check-option">
                    <input type="checkbox" name="grades[]" value="<?php echo $grade; ?>"
                        <?php echo in_array($grade, $editGrades, true) ? 'checked' : ''; ?>>
                    <span>پایه <?php echo $grade; ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="primary-button">
                <?php echo $editTeacher ? 'ذخیره تغییرات' : 'ساخت حساب معلم'; ?>
            </button>
            <?php if ($editTeacher): ?>
                <a class="cancel-button" href="teachers.php">لغو ویرایش</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($editTeacher): ?>
    <div class="teacher-account-actions">
        <h3>مدیریت حساب</h3>
        <p>با بازنشانی رمز، معلم باید در ورود بعدی رمز جدید تعیین کند.</p>

        <form method="post" action="teachers.php"
              onsubmit="return confirm('رمز این معلم بازنشانی شود؟');">
            <input type="hidden" name="csrf_token"
                   value="<?php echo teacherEscape($_SESSION['teachers_csrf']); ?>">
            <input type="hidden" name="action" value="reset_teacher_password">
            <input type="hidden" name="teacher_id"
                   value="<?php echo (int)$editTeacher['id']; ?>">
            <button type="submit" class="small-button toggle-button">
                بازنشانی رمز عبور
            </button>
        </form>
    </div>
    <?php endif; ?>
</section>

<?php if ($editTeacher): ?>
<section class="teacher-list-card">
    <div class="list-heading">
        <div>
            <h2><?php echo $editAssignment ? 'ویرایش تخصیص' : 'تخصیص کلاس و درس'; ?></h2>
            <p>معلم: <?php echo teacherEscape($editTeacher['full_name']); ?></p>
        </div>
    </div>

    <form method="post" action="teachers.php" class="search-form">
        <input type="hidden" name="csrf_token"
               value="<?php echo teacherEscape($_SESSION['teachers_csrf']); ?>">
        <input type="hidden" name="action" value="save_assignment">
        <input type="hidden" name="teacher_id"
               value="<?php echo (int)$editTeacher['id']; ?>">
        <input type="hidden" name="assignment_id"
               value="<?php echo $editAssignment ? (int)$editAssignment['id'] : 0; ?>">

        <div class="form-group">
            <label for="assignment_class">کلاس</label>
            <select name="class_id" id="assignment_class" required>
                <option value="">انتخاب کلاس</option>
                <?php foreach ($availableClasses as $class): ?>
                <option value="<?php echo (int)$class['id']; ?>"
                    <?php echo $editAssignment && (int)$editAssignment['class_id'] === (int)$class['id'] ? 'selected' : ''; ?>>
                    <?php echo teacherEscape('پایه ' . $class['grade'] . ' - کلاس ' . $class['class_name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="assignment_subject">درس</label>
            <input type="text" name="assignment_subject"
                   id="assignment_subject" list="teacherSubjectsList"
                   maxlength="100" required
                   value="<?php echo $editAssignment ? teacherEscape($editAssignment['subject_name']) : ''; ?>">
            <datalist id="teacherSubjectsList">
                <?php foreach ($subjectOptions as $subject): ?>
                <option value="<?php echo teacherEscape($subject); ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </div>

        <button type="submit" class="primary-button">
            <?php echo $editAssignment ? 'ذخیره تخصیص' : 'ثبت تخصیص'; ?>
        </button>

        <?php if ($editAssignment): ?>
            <a class="cancel-button"
               href="teachers.php?edit=<?php echo (int)$editTeacher['id']; ?>">
                لغو ویرایش تخصیص
            </a>
        <?php endif; ?>
    </form>

    <h3>کلاس‌ها و درس‌های تخصیص‌یافته</h3>

    <div class="teachers-table-wrap">
        <table class="teachers-table">
            <thead>
            <tr>
                <th>پایه</th>
                <th>کلاس</th>
                <th>درس</th>
                <th>عملیات</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$teacherAssignments): ?>
                <tr><td colspan="4" class="empty-row">تخصیصی ثبت نشده است.</td></tr>
            <?php else: ?>
                <?php foreach ($teacherAssignments as $assignment): ?>
                <tr>
                    <td>پایه <?php echo (int)$assignment['grade']; ?></td>
                    <td><?php echo teacherEscape($assignment['class_name']); ?></td>
                    <td><?php echo teacherEscape($assignment['subject_name']); ?></td>
                    <td class="actions-cell">
                        <a class="small-button edit-button"
                           href="teachers.php?edit=<?php echo (int)$editTeacher['id']; ?>&edit_assignment=<?php echo (int)$assignment['id']; ?>">
                            ویرایش
                        </a>

                        <form method="post" action="teachers.php"
                              onsubmit="return confirm('این تخصیص حذف شود؟');">
                            <input type="hidden" name="csrf_token"
                                   value="<?php echo teacherEscape($_SESSION['teachers_csrf']); ?>">
                            <input type="hidden" name="action" value="delete_assignment">
                            <input type="hidden" name="teacher_id"
                                   value="<?php echo (int)$editTeacher['id']; ?>">
                            <input type="hidden" name="assignment_id"
                                   value="<?php echo (int)$assignment['id']; ?>">
                            <button type="submit" class="small-button delete-button">حذف</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<section class="teacher-list-card">
    <div class="list-heading">
        <div>
            <h2>فهرست معلم‌ها</h2>
            <p>تعداد نتیجه: <?php echo $totalTeachers; ?></p>
        </div>
    </div>

    <form method="get" action="teachers.php" class="search-form">
        <input type="text" name="q"
               value="<?php echo teacherEscape($search); ?>"
               placeholder="جست‌وجوی نام یا نام کاربری">

        <select name="subject">
            <option value="">همه درس‌ها</option>
            <?php foreach ($subjectOptions as $subject): ?>
            <option value="<?php echo teacherEscape($subject); ?>"
                <?php echo $subjectFilter === $subject ? 'selected' : ''; ?>>
                <?php echo teacherEscape($subject); ?>
            </option>
            <?php endforeach; ?>
        </select>

        <select name="grade">
            <option value="">همه پایه‌ها</option>
            <option value="7" <?php echo $gradeFilter === 7 ? 'selected' : ''; ?>>هفتم</option>
            <option value="8" <?php echo $gradeFilter === 8 ? 'selected' : ''; ?>>هشتم</option>
            <option value="9" <?php echo $gradeFilter === 9 ? 'selected' : ''; ?>>نهم</option>
        </select>

        <select name="status">
            <option value="">همه وضعیت‌ها</option>
            <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>فعال</option>
            <option value="inactive" <?php echo $statusFilter === 'inactive' ? 'selected' : ''; ?>>غیرفعال</option>
        </select>

        <button type="submit" class="primary-button">جست‌وجو</button>
        <a href="teachers.php" class="cancel-button">پاک کردن فیلتر</a>
    </form>

    <div class="teachers-table-wrap">
        <table class="teachers-table">
            <thead>
            <tr>
                <th>نام معلم</th>
                <th>نام کاربری</th>
                <th>درس‌ها</th>
                <th>پایه‌ها</th>
                <th>وضعیت</th>
                <th>عملیات</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$teachers): ?>
                <tr><td colspan="6" class="empty-row">معلمی پیدا نشد.</td></tr>
            <?php else: ?>
                <?php foreach ($teachers as $teacher): ?>
                <?php
                $id = (int)$teacher['id'];
                $categories = isset($teacherCategories[$id])
                    ? $teacherCategories[$id]
                    : array('subjects' => array(), 'grades' => array());

                $teacherSubjects = array_unique($categories['subjects']);
                $teacherGrades = array_unique($categories['grades']);
                ?>
                <tr>
                    <td>
                        <a class="teacher-name-link"
                           href="teachers.php?view=<?php echo $id; ?>">
                            <?php echo teacherEscape($teacher['full_name']); ?>
                        </a>
                    </td>

                    <td>
                        <span class="username-cell">
                            <?php echo teacherEscape($teacher['username']); ?>
                        </span>
                    </td>

                    <td>
                        <?php echo teacherEscape(implode('، ', $teacherSubjects)); ?>
                    </td>

                    <td>
                        <?php
                        $labels = array();
                        foreach ($teacherGrades as $grade) {
                            $labels[] = 'پایه ' . (int)$grade;
                        }
                        echo teacherEscape(implode('، ', $labels));
                        ?>
                    </td>

                    <td>
                        <?php if ((int)$teacher['is_active'] === 1): ?>
                            <span class="status active">فعال</span>
                        <?php else: ?>
                            <span class="status inactive">غیرفعال</span>
                        <?php endif; ?>
                    </td>

                    <td class="actions-cell">
                        <a class="small-button edit-button"
                           href="teachers.php?edit=<?php echo $id; ?>">
                            ویرایش
                        </a>

                        <form method="post" action="teachers.php">
                            <input type="hidden" name="csrf_token"
                                   value="<?php echo teacherEscape($_SESSION['teachers_csrf']); ?>">
                            <input type="hidden" name="action" value="toggle_teacher">
                            <input type="hidden" name="teacher_id" value="<?php echo $id; ?>">
                            <button type="submit" class="small-button toggle-button">
                                <?php echo (int)$teacher['is_active'] === 1 ? 'غیرفعال' : 'فعال'; ?>
                            </button>
                        </form>

                        <form method="post" action="teachers.php"
                              onsubmit="return confirm('حساب معلم حذف شود؟ در صورت وجود سوابق، حساب غیرفعال خواهد شد.');">
                            <input type="hidden" name="csrf_token"
                                   value="<?php echo teacherEscape($_SESSION['teachers_csrf']); ?>">
                            <input type="hidden" name="action" value="delete_teacher">
                            <input type="hidden" name="teacher_id" value="<?php echo $id; ?>">
                            <button type="submit" class="small-button delete-button">حذف</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <?php
            $queryParams = $_GET;
            $queryParams['page'] = $p;
            $pageUrl = 'teachers.php?' . http_build_query($queryParams);
            ?>
            <a href="<?php echo teacherEscape($pageUrl); ?>"
               class="<?php echo $p === $page ? 'current' : ''; ?>">
                <?php echo $p; ?>
            </a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</section>

</div>

<?php if (!$editTeacher): ?>
<script>
(function () {
    var nameInput = document.getElementById('full_name');
    var preview = document.getElementById('usernamePreview');

    if (!nameInput || !preview) {
        return;
    }

    var map = {
        'ا':'a','آ':'a','أ':'a','إ':'e',
        'ب':'b','پ':'p','ت':'t','ث':'s',
        'ج':'j','چ':'ch','ح':'h','خ':'kh',
        'د':'d','ذ':'z','ر':'r','ز':'z',
        'ژ':'zh','س':'s','ش':'sh','ص':'s',
        'ض':'z','ط':'t','ظ':'z','ع':'a',
        'غ':'gh','ف':'f','ق':'gh','ک':'k',
        'گ':'g','ل':'l','م':'m','ن':'n',
        'و':'v','ه':'h','ی':'y','ي':'y',
        'ى':'y','ك':'k'
    };

    function makeUsername(value) {
        var result = '';

        for (var i = 0; i < value.length; i++) {
            var ch = value.charAt(i);

            if (map[ch]) {
                result += map[ch];
            } else if (/[a-zA-Z0-9]/.test(ch)) {
                result += ch.toLowerCase();
            } else if (ch === ' ' || ch === '-' || ch === '_') {
                result += '_';
            }
        }

        result = result.replace(/_+/g, '_');
        result = result.replace(/^_+|_+$/g, '');

        return result || 'teacher';
    }

    nameInput.addEventListener('input', function () {
        preview.textContent = makeUsername(nameInput.value);
    });

    preview.textContent = makeUsername(nameInput.value);
})();
</script>
<?php endif; ?>

<style>
.teacher-name-link {
    color: inherit;
    font-weight: 700;
    text-decoration: none;
    border-bottom: 1px dashed currentColor;
}
.teacher-name-link:hover {
    color: #a99aff;
}
.teacher-profile-details {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 8px 18px;
    margin: 18px 0 24px;
}
.teacher-profile-details p {
    margin: 0;
    padding: 12px 14px;
    border-radius: 12px;
    background: rgba(169, 154, 255, 0.08);
}
.notice pre {
    white-space: pre-wrap;
    font-family: inherit;
    margin: 0;
}
.username-preview span {
    display: inline-block;
    direction: ltr;
    margin-right: 8px;
    font-weight: 700;
}
.actions-cell form {
    display: inline-block;
    margin: 3px;
}
.teacher-form-card,
.teacher-list-card {
    margin-bottom: 24px;
}
.teacher-account-actions {
    margin-top: 25px;
    padding: 18px;
    border-radius: 15px;
    background: rgba(169, 154, 255, 0.08);
}
.teacher-account-actions h3 {
    margin-top: 0;
}
@media (max-width: 700px) {
    .teachers-table-wrap {
        overflow-x: auto;
    }
    .teachers-table {
        min-width: 700px;
    }
    .search-form {
        display: flex;
        flex-direction: column;
    }
}
</style>

</body>
</html>
