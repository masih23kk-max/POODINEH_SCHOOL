<?php
$teacherSubmit = file_get_contents(__DIR__ . '/../../teacher/announcement_submit.php');
$adminReview = file_get_contents(__DIR__ . '/../../admin/announcement_review.php');
$adminPage = file_get_contents(__DIR__ . '/../../admin/announcements.php');
$publicView = file_get_contents(__DIR__ . '/../../includes/announcements_view.php');
function announcementContractAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
announcementContractAssert(strpos($teacherSubmit, "$"."requiredRole = 'teacher'") !== false, 'Only teachers may submit teacher announcements.');
announcementContractAssert(strpos($teacherSubmit, "['student','parent']") !== false, 'Teacher announcements must target only students or parents.');
announcementContractAssert(strpos($teacherSubmit, "'pending',NULL") !== false, 'Teacher announcements must wait for admin approval.');
announcementContractAssert(strpos($teacherSubmit, 'teacher_user.role') !== false && strpos($teacherSubmit, 'teacher_user.is_active') !== false, 'Teacher may submit only for active assigned teacher accounts.');
announcementContractAssert(strpos($adminReview, "$"."requiredRole='admin'") !== false, 'Only administrators may review announcements.');
announcementContractAssert(strpos($adminReview, "['approve','reject']") !== false && strpos($adminReview, "WHERE id=? AND status=?") !== false, 'Review must accept only approve/reject decisions for pending announcements.');
announcementContractAssert(strpos($adminPage, "['all','student','teacher','parent']") !== false, 'Admin announcement audience must be allow-listed.');
announcementContractAssert(strpos($publicView, "a.status = 'published'") !== false, 'Only published announcements may be visible to users.');
announcementContractAssert(strpos($publicView, "a.audience_role IN ('all', :role)") !== false, 'Announcement audience must match the signed-in role.');
echo "Announcement approval and audience contract passed." . PHP_EOL;
