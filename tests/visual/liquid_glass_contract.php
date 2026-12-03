<?php
/*
 * Ensures every rendered application page loads the shared Liquid Glass
 * layer after its page-specific styles, and that shared views keep it too.
 */
$pages = [
    'index.php',
    'login.php',
    'change_password.php',
    'admin/announcements.php',
    'admin/assessments.php',
    'admin/classes.php',
    'admin/dashboard.php',
    'admin/grades.php',
    'admin/parents.php',
    'admin/schedule.php',
    'admin/student_edit.php',
    'admin/students.php',
    'admin/students_import.php',
    'admin/teachers.php',
    'parent/dashboard.php',
    'parent/grades.php',
    'parent/student.php',
    'student/dashboard.php',
    'student/exam_take.php',
    'student/exams.php',
    'student/grades.php',
    'student/homework.php',
    'student/schedule.php',
    'student/submit_homework.php',
    'teacher/announcement_submit.php',
    'teacher/assessment_attempt_review.php',
    'teacher/assessment_results.php',
    'teacher/class.php',
    'teacher/dashboard.php',
    'teacher/exams.php',
    'teacher/homework.php',
    'teacher/homework_submissions.php',
    'teacher/schedule.php',
    'teacher/student.php'
];

$sharedViews = [
    'includes/messages_view.php',
    'includes/notifications_view.php',
    'includes/announcements_view.php'
];

$sharedRoutes = [
    'admin/messages.php' => 'includes/messages_view.php',
    'admin/notifications.php' => 'includes/notifications_view.php',
    'parent/announcements.php' => 'includes/announcements_view.php',
    'parent/messages.php' => 'includes/messages_view.php',
    'parent/notifications.php' => 'includes/notifications_view.php',
    'student/announcements.php' => 'includes/announcements_view.php',
    'student/messages.php' => 'includes/messages_view.php',
    'student/notifications.php' => 'includes/notifications_view.php',
    'teacher/announcements.php' => 'includes/announcements_view.php',
    'teacher/messages.php' => 'includes/messages_view.php',
    'teacher/notifications.php' => 'includes/notifications_view.php'
];

$failures = [];
$checked = array_merge($pages, $sharedViews);

foreach ($checked as $path) {
    $fullPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, $path);

    if (!is_file($fullPath)) {
        $failures[] = $path . ': file is missing';
        continue;
    }

    $source = file_get_contents($fullPath);
    if (!is_string($source)) {
        $failures[] = $path . ': could not be read';
        continue;
    }

    $count = preg_match_all(
        '~<link[^>]*liquid-glass.css[^>]*>~i',
        $source
    );

    if ($count !== 1) {
        $failures[] = $path . ': expected exactly one Liquid Glass stylesheet link; found ' . (int) $count;
        continue;
    }

    $linkPosition = strpos($source, 'liquid-glass.css');
    $lastPageStylePosition = 0;
    if (preg_match_all('~<link[^>]*.css[^>]*>~i', $source, $matches, PREG_OFFSET_CAPTURE)) {
        foreach ($matches[0] as $match) {
            if (strpos($match[0], 'liquid-glass.css') === false) {
                $lastPageStylePosition = max($lastPageStylePosition, $match[1]);
            }
        }
    }

    if ($linkPosition === false || $linkPosition < $lastPageStylePosition) {
        $failures[] = $path . ': Liquid Glass must load after page-specific styles';
    }
}

foreach ($sharedRoutes as $route => $view) {
    $routePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, $route);
    if (!is_file($routePath)) {
        $failures[] = $route . ': shared route file is missing';
        continue;
    }

    $routeSource = file_get_contents($routePath);
    $expectedInclude = str_replace('/', DIRECTORY_SEPARATOR, $view);
    if (!is_string($routeSource) || strpos($routeSource, $view) === false) {
        $failures[] = $route . ': expected shared view include is missing';
    }
}

if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo 'Liquid Glass stylesheet contract passed for '
    . count($pages) . ' rendered pages and '
    . count($sharedViews) . ' shared views.' . PHP_EOL;
