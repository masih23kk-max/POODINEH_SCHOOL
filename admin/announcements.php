<?php
date_default_timezone_set('Asia/Tehran');
$requiredRole = 'admin';
require_once __DIR__ . '/../includes/auth.php';

function announcementTextLength($value)
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    $length = preg_match_all('/./us', $value, $characters);

    return $length === false ? strlen($value) : $length;
}

if (empty($_SESSION['announcement_csrf'])) {
    $_SESSION['announcement_csrf'] = bin2hex(random_bytes(32));
}
$message = '';
$messageType = 'success';
if(isset($_SESSION['announcement_review_flash'])){$message=$_SESSION['announcement_review_flash'];unset($_SESSION['announcement_review_flash']);}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if ($token === '' || !hash_equals($_SESSION['announcement_csrf'], $token)) {
        $message = 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
        $messageType = 'error';
    } else {
        $title = isset($_POST['title']) && is_string($_POST['title']) ? trim($_POST['title']) : '';
        $body = isset($_POST['body']) && is_string($_POST['body']) ? trim($_POST['body']) : '';
        $audience = isset($_POST['audience_role']) && is_string($_POST['audience_role']) ? $_POST['audience_role'] : '';
        $classIdInput = !isset($_POST['class_id']) ? '0' : (is_string($_POST['class_id']) ? $_POST['class_id'] : '');
        $classIdValid = preg_match('/^\\d+$/D', $classIdInput) === 1;
        $classId = $classIdValid ? (int) $classIdInput : -1;
        $status = isset($_POST['status']) && is_string($_POST['status']) ? $_POST['status'] : '';
        if (!$classIdValid || $classId < 0) {
            $message = 'کلاس انتخاب‌شده معتبر نیست.';
            $messageType = 'error';
        } elseif ($title === '' || $body === '' || announcementTextLength($title) > 150 || announcementTextLength($body) > 12000) {
            $message = 'عنوان و متن را وارد کنید؛ عنوان حداکثر ۱۵۰ و متن حداکثر ۱۲۰۰۰ کاراکتر است.';
            $messageType = 'error';
        } elseif (!in_array($audience, ['all','student','teacher','parent'], true) || !in_array($status, ['draft','published'], true)) {
            $message = 'گزینه انتخاب‌شده معتبر نیست.';
            $messageType = 'error';
        } else {
            try {
                if ($classId > 0) {
                    $check = $pdo->prepare('SELECT id FROM classes WHERE id = ? AND is_active = 1 LIMIT 1');
                    $check->execute([$classId]);
                    if (!$check->fetchColumn()) {
                        throw new Exception('کلاس انتخاب‌شده معتبر یا فعال نیست.');
                    }
                }
                $stmt = $pdo->prepare("INSERT INTO school_announcements
                    (author_id, title, body, audience_role, class_id, status, published_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    (int) $_SESSION['user_id'], $title, $body, $audience,
                    $classId > 0 ? $classId : null, $status,
                    $status === 'published' ? date('Y-m-d H:i:s') : null
                ]);
                $message = $status === 'published' ? 'اطلاعیه منتشر شد.' : 'پیش‌نویس ذخیره شد.';
            } catch (Exception $e) {
                $message = $e instanceof PDOException ? 'ذخیره اطلاعیه با خطا مواجه شد.' : $e->getMessage();
                $messageType = 'error';
            }
        }
    }
}

$pendingAnnouncements=$pdo->query("SELECT a.*,u.full_name AS author_name,c.grade,c.class_name FROM school_announcements a JOIN users u ON u.id=a.author_id LEFT JOIN classes c ON c.id=a.class_id WHERE a.status='pending' ORDER BY a.created_at ASC")->fetchAll(PDO::FETCH_ASSOC);
$classes = $pdo->query('SELECT id, grade, class_name FROM classes WHERE is_active = 1 ORDER BY grade, class_name')->fetchAll(PDO::FETCH_ASSOC);
$announcements = $pdo->query("SELECT a.*, c.grade, c.class_name FROM school_announcements a
    LEFT JOIN classes c ON c.id = a.class_id ORDER BY a.created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
function announcementAdminEscape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>اطلاعیه‌های مدرسه | پودینه</title>
<link rel="stylesheet" href="../assets/css/main.css"><link rel="stylesheet" href="../assets/css/announcements.css">
<link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>
<body class="announcements-page admin-announcements">
<main class="announcements-shell">
<header class="announcements-header"><div><span class="announcement-eyebrow">POODINEH SCHOOL</span><h1>اطلاعیه‌های مدرسه</h1><p>خبرها و پیام‌های رسمی مدرسه را مدیریت کن.</p></div><a class="announcement-back" href="dashboard.php">بازگشت به داشبورد</a></header>
<?php if ($message !== ''): ?><div class="announcement-flash <?php echo announcementAdminEscape($messageType); ?>" role="status"><?php echo announcementAdminEscape($message); ?></div><?php endif; ?>
<section class="announcement-panel">
<h2>ایجاد اطلاعیه</h2>
<form method="post" class="announcement-form">
<input type="hidden" name="csrf_token" value="<?php echo announcementAdminEscape($_SESSION['announcement_csrf']); ?>">
<label>عنوان<input name="title" maxlength="150" required></label>
<label>متن اطلاعیه<textarea name="body" rows="6" maxlength="12000" required></textarea></label>
<div class="announcement-form-grid">
<label>مخاطب<select name="audience_role"><option value="all">همه کاربران</option><option value="student">دانش‌آموزان</option><option value="teacher">معلمان</option><option value="parent">والدین</option></select></label>
<label>کلاس (اختیاری)<select name="class_id"><option value="0">همه کلاس‌ها</option><?php foreach ($classes as $class): ?><option value="<?php echo (int) $class['id']; ?>">پایه <?php echo (int) $class['grade']; ?> - <?php echo announcementAdminEscape($class['class_name']); ?></option><?php endforeach; ?></select></label>
<label>وضعیت<select name="status"><option value="published">انتشار فوری</option><option value="draft">ذخیره پیش‌نویس</option></select></label>
</div>
<button type="submit" class="announcement-submit">ذخیره اطلاعیه</button>
</form>
</section>
<section class="announcement-panel"><h2>در انتظار تأیید مدیر</h2><?php if(!$pendingAnnouncements):?><p class="announcement-empty">خبر در انتظار بررسی وجود ندارد.</p><?php else:?><div class="announcement-list"><?php foreach($pendingAnnouncements as $pending):?><article class="announcement-item" data-pending-announcement><div class="announcement-item-meta"><span class="announcement-status pending">در انتظار تأیید</span><time><?php echo announcementAdminEscape($pending['created_at']);?></time></div><h3><?php echo announcementAdminEscape($pending['title']);?></h3><p><?php echo nl2br(announcementAdminEscape($pending['body']));?></p><small>ارسال‌کننده: <?php echo announcementAdminEscape($pending['author_name']);?> · <?php echo $pending['audience_role']==='parent'?'والدین':'دانش‌آموزان';?><?php if($pending['class_id']):?> · پایه <?php echo (int)$pending['grade'];?>، <?php echo announcementAdminEscape($pending['class_name']);?><?php endif;?></small><div class="announcement-review-actions"><form method="post" action="announcement_review.php"><input type="hidden" name="csrf_token" value="<?php echo announcementAdminEscape($_SESSION['announcement_csrf']);?>"><input type="hidden" name="announcement_id" value="<?php echo (int)$pending['id'];?>"><button type="submit" name="decision" value="approve" class="announcement-submit">تأیید و انتشار</button></form><form method="post" action="announcement_review.php"><input type="hidden" name="csrf_token" value="<?php echo announcementAdminEscape($_SESSION['announcement_csrf']);?>"><input type="hidden" name="announcement_id" value="<?php echo (int)$pending['id'];?>"><button type="submit" name="decision" value="reject" class="announcement-review-reject">رد خبر</button></form></div></article><?php endforeach;?></div><?php endif;?></section>
<section class="announcement-panel"><h2>اطلاعیه‌های اخیر</h2>
<?php if (!$announcements): ?><p class="announcement-empty">هنوز اطلاعیه‌ای ثبت نشده است.</p><?php else: ?>
<div class="announcement-list"><?php foreach ($announcements as $item): ?><article class="announcement-item"><div class="announcement-item-meta"><span class="announcement-status <?php echo $item['status']; ?>"><?php echo $item['status']==='published'?'منتشرشده':($item['status']==='draft'?'پیش‌نویس':($item['status']==='pending'?'در انتظار تأیید':'ردشده')); ?></span><time><?php echo announcementAdminEscape($item['created_at']); ?></time></div><h3><?php echo announcementAdminEscape($item['title']); ?></h3><p><?php echo nl2br(announcementAdminEscape($item['body'])); ?></p><small><?php echo $item['audience_role'] === 'all' ? 'همه کاربران' : ($item['audience_role'] === 'student' ? 'دانش‌آموزان' : ($item['audience_role'] === 'teacher' ? 'معلمان' : 'والدین')); ?><?php if ($item['class_id']): ?> · پایه <?php echo (int) $item['grade']; ?>، <?php echo announcementAdminEscape($item['class_name']); ?><?php endif; ?></small></article><?php endforeach; ?></div>
<?php endif; ?></section>
</main></body></html>