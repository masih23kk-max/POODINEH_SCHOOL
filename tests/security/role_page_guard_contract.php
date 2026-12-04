<?php
/**
 * Ensure every PHP page inside a role directory declares the matching role
 * and loads the shared authentication guard before any page output.
 *
 * Run from the repository root:
 *   php tests/security/role_page_guard_contract.php
 */

$root = dirname(__DIR__, 2);
$roles = array('admin', 'teacher', 'student', 'parent');
$errors = array();
$checked = 0;

foreach ($roles as $role) {
    $directory = $root . DIRECTORY_SEPARATOR . $role;
    $files = glob($directory . DIRECTORY_SEPARATOR . '*.php');

    if ($files === false || !$files) {
        $errors[] = $role . ': no PHP pages found';
        continue;
    }

    foreach ($files as $file) {
        $checked++;
        $relative = $role . '/' . basename($file);
        $source = file_get_contents($file);

        if ($source === false) {
            $errors[] = $relative . ': unable to read file';
            continue;
        }

        if (!preg_match('/^\s*<\?php/', $source)) {
            $errors[] = $relative . ': PHP guard must run before output';
            continue;
        }

        $rolePattern = '/\$requiredRole\s*=\s*([\'"])'
            . preg_quote($role, '/')
            . '\\1\s*;/';

        if (!preg_match($rolePattern, $source, $roleMatch, PREG_OFFSET_CAPTURE)) {
            $errors[] = $relative . ': missing required role declaration';
            continue;
        }

        $authPattern = '/require(?:_once)?\s*\(?\s*__DIR__\s*\.\s*'
            . '([\'"])\\/\\.\\.\\/includes\\/auth\\.php\\1'
            . '\s*\)?\s*;/';

        if (!preg_match($authPattern, $source, $authMatch, PREG_OFFSET_CAPTURE)) {
            $errors[] = $relative . ': missing shared authentication guard';
            continue;
        }

        if ($roleMatch[0][1] > $authMatch[0][1]) {
            $errors[] = $relative . ': authentication guard loads before role declaration';
        }
    }
}

if ($errors) {
    fwrite(STDERR, "Role-page authentication contract failed:\n");
    foreach ($errors as $error) {
        fwrite(STDERR, ' - ' . $error . "\n");
    }
    exit(1);
}

echo 'Role-page authentication contract passed: '
    . $checked
    . " PHP pages checked across 4 roles.\n";
