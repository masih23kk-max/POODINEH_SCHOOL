<?php
/**
 * Static regression checks for Apache access-control rules.
 * The PHP development server used by browser CI ignores .htaccess,
 * so this contract test guards the deployed Apache policy itself.
 */
$root = dirname(__DIR__, 2);

function securityContractRequire($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$rootRules = file_get_contents($root . '/.htaccess');
securityContractRequire($rootRules !== false, 'Root .htaccess is missing.');
securityContractRequire(strpos($rootRules, 'Options -Indexes') !== false, 'Directory listing must be disabled.');
securityContractRequire(strpos($rootRules, 'Header always set X-Content-Type-Options "nosniff"') !== false, 'Responses must prevent MIME sniffing.');
securityContractRequire(strpos($rootRules, 'Header always set X-Frame-Options "SAMEORIGIN"') !== false, 'Responses must prevent cross-origin framing.');
securityContractRequire(strpos($rootRules, 'Header always set Referrer-Policy "strict-origin-when-cross-origin"') !== false, 'Referrer policy must limit cross-origin URL leakage.');
securityContractRequire(strpos($rootRules, 'Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"') !== false, 'Unused browser capabilities must be disabled.');
securityContractRequire(strpos($rootRules, '<FilesMatch') !== false, 'Hidden and sensitive artifact files must be denied.');
securityContractRequire(
    strpos($rootRules, '(^\\.|.*\\.') !== false,
    'FilesMatch must escape literal dots correctly.'
);
securityContractRequire(
    preg_match('/FilesMatch.*sql.*bak.*backup.*log.*ini.*swp/s', $rootRules) === 1,
    'Root rules must block database dumps, backups, logs, and hidden files.'
);
securityContractRequire(
    preg_match('/RewriteRule\s+\^\(config\|database\|includes\|tests\|tools\|\\\.github\|\\\.agents\)/', $rootRules) === 1,
    'Root rules must block internal application directories.'
);
securityContractRequire(
    preg_match('/RewriteRule\s+\^uploads\/.*\\\.\(php\[0-9\]\?\|phtml\|phar\)\$/', $rootRules) === 1,
    'Root rules must block executable scripts in uploads.'
);

$handoffGuide = file_get_contents($root . '/docs/XAMPP_SCHOOL_HANDOFF_FA.md');
securityContractRequire($handoffGuide !== false, 'The XAMPP handoff guide must be available.');
securityContractRequire(
    strpos($handoffGuide, 'AllowOverride') !== false &&
    strpos($handoffGuide, 'AuthConfig FileInfo Indexes') !== false,
    'The XAMPP handoff guide must explain which Apache overrides are required.'
);
securityContractRequire(
    strpos($handoffGuide, '403 Forbidden') !== false &&
    strpos($handoffGuide, 'uploads/homework_submissions') !== false,
    'The XAMPP handoff checklist must require a direct-upload URL denial test.'
);

$protectedDirectories = array('config', 'database', 'includes', 'tests', 'tools', 'uploads');
foreach ($protectedDirectories as $directory) {
    $rules = file_get_contents($root . '/' . $directory . '/.htaccess');
    securityContractRequire($rules !== false, $directory . '/.htaccess is missing.');
    securityContractRequire(
        strpos($rules, 'Require all denied') !== false && strpos($rules, 'Deny from all') !== false,
        $directory . '/.htaccess must deny access on modern and legacy Apache.'
    );
}

echo "Apache access-control contract passed." . PHP_EOL;
