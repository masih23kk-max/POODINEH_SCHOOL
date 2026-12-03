<?php
$role = $_SESSION['role'];
$userId = (int) $_SESSION['user_id'];
$classSql = "SELECT s.class_id FROM students s INNER JOIN users student_user ON student_user.id = s.user_id AND student_user.role = 'student' AND student_user.is_active = 1 INNER JOIN classes active_class ON active_class.id = s.class_id AND active_class.is_active = 1 WHERE s.user_id = " . $userId;
if ($role === 'teacher') {
    $classSql = "SELECT ta.class_id FROM teacher_assignments ta INNER JOIN users teacher_user ON teacher_user.id = ta.teacher_id AND teacher_user.role = 'teacher' AND teacher_user.is_active = 1 INNER JOIN classes assigned_class ON assigned_class.id = ta.class_id AND assigned_class.is_active = 1 WHERE ta.teacher_id = " . $userId;
} elseif ($role === 'parent') {
    $classSql = "SELECT s.class_id FROM student_parents sp INNER JOIN parents p ON p.id = sp.parent_id INNER JOIN students s ON s.id = sp.student_id INNER JOIN users student_user ON student_user.id = s.user_id AND student_user.role = 'student' AND student_user.is_active = 1 INNER JOIN classes active_class ON active_class.id = s.class_id AND active_class.is_active = 1 WHERE p.user_id = " . $userId;
}
if ($role === 'admin') {
    $stmt = $pdo->query("SELECT a.*, u.full_name AS author_name, c.grade, c.class_name FROM school_announcements a INNER JOIN users u ON u.id = a.author_id LEFT JOIN classes c ON c.id = a.class_id WHERE a.status = 'published' ORDER BY a.published_at DESC, a.id DESC LIMIT 100");
} else {
    $sql = "SELECT a.*, u.full_name AS author_name, c.grade, c.class_name FROM school_announcements a INNER JOIN users u ON u.id = a.author_id LEFT JOIN classes c ON c.id = a.class_id WHERE a.status = 'published' AND a.audience_role IN ('all', :role) AND (a.class_id IS NULL OR (c.is_active = 1 AND a.class_id IN (" . $classSql . "))) ORDER BY a.published_at DESC, a.id DESC LIMIT 100";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':role' => $role]);
}
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
function announcementViewEscape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>اطلاعیه‌ها | پودینه</title><link rel="stylesheet" href="../assets/css/main.css"><link rel="stylesheet" href="../assets/css/announcements.css">    <link rel="stylesheet" href="../assets/css/liquid-glass.css">
</head>
<body class="announcements-page"><main class="announcements-shell"><header class="announcements-header"><div><span class="announcement-eyebrow">POODINEH SCHOOL</span><h1>اطلاعیه‌های مدرسه</h1><p>پیام‌های رسمی و خبرهای مدرسه</p></div><div class="announcement-header-actions"><?php if($role==='teacher'):?><a class="announcement-back" href="announcement_submit.php">ارسال خبر برای تأیید مدیر</a><?php endif;?></div><a class="announcement-back" href="dashboard.php">بازگشت به داشبورد</a></header>
<?php if (!$items): ?><section class="announcement-panel"><p class="announcement-empty">در حال حاضر اطلاعیه‌ای برای نمایش وجود ندارد.</p></section><?php else: ?><div class="announcement-list"><?php foreach ($items as $item): ?><article class="announcement-item"><div class="announcement-item-meta"><span class="announcement-status published">اطلاعیه</span><time><?php echo announcementViewEscape($item['published_at']); ?></time></div><h2><?php echo announcementViewEscape($item['title']); ?></h2><p><?php echo nl2br(announcementViewEscape($item['body'])); ?></p><small>از طرف <?php echo announcementViewEscape($item['author_name']); ?><?php if ($item['class_id']): ?> · پایه <?php echo (int) $item['grade']; ?>، <?php echo announcementViewEscape($item['class_name']); ?><?php endif; ?></small></article><?php endforeach; ?></div><?php endif; ?></main></body></html>