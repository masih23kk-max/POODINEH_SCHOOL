<?php
/**
 * Ensure no PHP source file sends output before its first <?php tag.
 *
 * A leading newline, space, or UTF-8 BOM is sent to the browser before the
 * script runs. When PHP output buffering is off, that breaks session_start()
 * and every header() redirect, so authenticated pages stop redirecting and
 * warnings are written to the server log.
 *
 * Run from the repository root:
 *   php tests/security/php_output_prefix_contract.php
 */

$root = dirname(__DIR__, 2);
$errors = array();
$checked = 0;

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }

    $path = $file->getPathname();
    $relative = str_replace('\\', '/', substr($path, strlen($root) + 1));

    if (strpos($relative, '.git/') === 0) {
        continue;
    }

    $source = file_get_contents($path);
    if ($source === false) {
        $errors[] = $relative . ': unable to read file';
        continue;
    }

    if (substr($source, 0, 3) === "\xEF\xBB\xBF") {
        $errors[] = $relative . ': UTF-8 BOM before the first PHP tag';
        continue;
    }

    $openTag = strpos($source, '<?php');
    if ($openTag === false) {
        continue;
    }

    $checked++;

    if ($openTag !== 0) {
        $errors[] = $relative . ': output before the first PHP tag';
    }
}

if ($errors) {
    fwrite(STDERR, "PHP output prefix contract failed:\n");
    foreach ($errors as $error) {
        fwrite(STDERR, ' - ' . $error . "\n");
    }
    exit(1);
}

$homeworkSource = file_get_contents($root . '/student/submit_homework.php');
if ($homeworkSource === false) {
    fwrite(STDERR, "Unable to read student homework submission source.\\n");
    exit(1);
}
if (strpos($homeworkSource, "is_string($_POST['csrf_token'])") === false) {
    fwrite(STDERR, "Homework submission must reject non-string CSRF tokens before hash_equals().\\n");
    exit(1);
}

echo 'PHP output prefix contract passed: '
    . $checked
    . " PHP files start with their opening tag; homework CSRF input is type-checked.\\n";