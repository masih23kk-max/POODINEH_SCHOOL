<?php
/*
 * Ensures every rendered application page loads the shared Liquid Glass
 * layer after its page-specific styles, and that shared views keep it too.
 */
$pages = [
    'index.php',
    'login.php',
    'logout.php',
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


/*
 * Discover full HTML documents automatically so newly added pages cannot
 * silently miss the shared visual layer.
 */
$projectRoot = dirname(__DIR__, 2);
$documentIterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($projectRoot, FilesystemIterator::SKIP_DOTS)
);
$discoveredDocuments = 0;

foreach ($documentIterator as $fileInfo) {
    if (!$fileInfo->isFile() || strtolower($fileInfo->getExtension()) !== 'php') {
        continue;
    }

    $relativePath = substr($fileInfo->getPathname(), strlen($projectRoot) + 1);
    $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
    if (strpos($relativePath, 'tests/') === 0
        || strpos($relativePath, 'tools/') === 0
        || strpos($relativePath, 'config/') === 0
    ) {
        continue;
    }

    $documentSource = file_get_contents($fileInfo->getPathname());
    if (!is_string($documentSource) || !preg_match('~<html(?:\\s|>)~i', $documentSource)) {
        continue;
    }

    $discoveredDocuments++;
    $documentLinkCount = preg_match_all(
        '~<link[^>]*liquid-glass\\.css[^>]*>~i',
        $documentSource
    );
    if ($documentLinkCount !== 1) {
        $failures[] = $relativePath
            . ': discovered HTML document must load Liquid Glass exactly once; found '
            . (int) $documentLinkCount;
        continue;
    }

    $structurePatterns = [
        'html opening' => '~<html(?:\\s|>)~i',
        'html closing' => '~</html\\s*>~i',
        'head opening' => '~<head(?:\\s|>)~i',
        'head closing' => '~</head\\s*>~i',
        'body opening' => '~<body(?:\\s|>)~i',
        'body closing' => '~</body\\s*>~i'
    ];
    foreach ($structurePatterns as $label => $pattern) {
        if (preg_match_all($pattern, $documentSource) !== 1) {
            $failures[] = $relativePath . ': expected exactly one ' . $label . ' tag';
        }
    }

    $documentLinkPosition = strpos($documentSource, 'liquid-glass.css');
    $documentHeadStart = stripos($documentSource, '<head');
    $documentHeadEnd = stripos($documentSource, '</head>');
    $documentBodyStart = stripos($documentSource, '<body');
    if ($documentLinkPosition === false || $documentHeadStart === false
        || $documentHeadEnd === false || $documentBodyStart === false
        || $documentLinkPosition < $documentHeadStart
        || $documentLinkPosition > $documentHeadEnd
        || $documentHeadEnd > $documentBodyStart
    ) {
        $failures[] = $relativePath . ': Liquid Glass link and document tags must be in valid head/body order';
    }
}

if ($discoveredDocuments === 0) {
    $failures[] = 'No rendered HTML documents were discovered for the Liquid Glass contract';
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


/* The shared layer must include the main public preview surfaces as well. */
$visualCssPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR
    . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR
    . 'liquid-glass.css';
$visualCss = is_file($visualCssPath) ? file_get_contents($visualCssPath) : false;
$requiredVisualSelectors = [
    '.hero-login .role-card',
    '.student-dashboard-preview',
    '.admin-dashboard-preview',
    '.feature-card',
    '.about-section',
    '.admin-dashboard .admin-sidebar',
    '.student-dashboard-page .student-sidebar',
    '.teacher-dashboard-page .teacher-sidebar',
    '.parent-grades-page .grades-section',
    '.change-password-page .password-card',
    '.logout-page .logout-card'
];
if (!is_string($visualCss)) {
    $failures[] = 'Liquid Glass stylesheet could not be read';
} else {
    foreach ($requiredVisualSelectors as $selector) {
        if (strpos($visualCss, $selector) === false) {
            $failures[] = 'Liquid Glass visual selector is missing: ' . $selector;
        }
    }
    if (strpos($visualCss, 'prefers-reduced-motion') === false) {
        $failures[] = 'Liquid Glass layer must respect reduced-motion preferences';
    }
    if (strpos($visualCss, ':focus-visible') === false) {
        $failures[] = 'Liquid Glass layer must provide visible keyboard focus';
    }
    if (strpos($visualCss, '@supports not (backdrop-filter: blur(1px))') === false) {
        $failures[] = 'Liquid Glass layer must provide a no-backdrop-filter fallback';
    }
    if (strpos($visualCss, '@media (forced-colors: active)') === false) {
        $failures[] = 'Liquid Glass layer must support forced-colors accessibility';
    }
}


/* The logout confirmation must restore the user's saved visual theme safely. */
$logoutPath = $projectRoot . DIRECTORY_SEPARATOR . 'logout.php';
$themeScriptPath = $projectRoot . DIRECTORY_SEPARATOR . 'assets'
    . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'theme.js';
$logoutSource = is_file($logoutPath) ? file_get_contents($logoutPath) : false;
$themeSource = is_file($themeScriptPath) ? file_get_contents($themeScriptPath) : false;
if (!is_string($logoutSource)
    || strpos($logoutSource, '<script src="assets/js/theme.js" defer></script>') === false
) {
    $failures[] = 'Logout confirmation must load the saved-theme restoration script';
}
if (!is_string($themeSource)
    || strpos($themeSource, 'poodineh-theme') === false
    || strpos($themeSource, 'localStorage.getItem') === false
    || strpos($themeSource, 'dark-mode') === false
    || strpos($themeSource, 'catch (error)') === false
) {
    $failures[] = 'Saved-theme restoration must handle dark mode and unavailable storage safely';
}

if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo 'Liquid Glass stylesheet contract passed for '
    . count($pages) . ' rendered pages and '
    . count($sharedViews) . ' shared views and '
    . $discoveredDocuments . ' auto-discovered HTML documents.' . PHP_EOL;
