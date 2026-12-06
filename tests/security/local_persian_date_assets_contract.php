<?php
/**
 * Ensure Jalali date picker assets are served locally, not from public CDNs.
 * Run: php tests/security/local_persian_date_assets_contract.php
 */
function localPersianAssetsAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$root = dirname(__DIR__, 2);
$pages = array(
    'teacher/homework.php' => array(
        '../assets/vendor/jquery/jquery.min.js',
        '../assets/vendor/persian-date/persian-date.min.js',
        '../assets/vendor/persian-datepicker/persian-datepicker.min.js',
        '../assets/vendor/persian-datepicker/persian-datepicker.min.css'
    ),
    'admin/student_edit.php' => array(
        '../assets/vendor/jquery/jquery.min.js',
        '../assets/vendor/persian-date/persian-date.min.js',
        '../assets/vendor/persian-datepicker/persian-datepicker.min.js',
        '../assets/vendor/persian-datepicker/persian-datepicker.min.css'
    )
);

foreach ($pages as $relativePath => $references) {
    $source = file_get_contents($root . '/' . $relativePath);
    localPersianAssetsAssert($source !== false, 'Could not read ' . $relativePath . '.');
    localPersianAssetsAssert(
        strpos($source, 'cdn.jsdelivr.net') === false &&
        strpos($source, 'unpkg.com') === false &&
        strpos($source, 'cdnjs.cloudflare.com') === false,
        $relativePath . ' must not depend on a public CDN.'
    );

    $lastPosition = -1;
    foreach ($references as $reference) {
        $position = strpos($source, $reference);
        localPersianAssetsAssert($position !== false, $relativePath . ' is missing local asset ' . $reference . '.');
        if (strpos($reference, '.css') === false) {
            localPersianAssetsAssert($position > $lastPosition, 'JavaScript dependencies must load in jQuery, Persian Date, Datepicker order.');
            $lastPosition = $position;
        }
        $assetPath = $root . '/' . dirname($relativePath) . '/' . $reference;
        localPersianAssetsAssert(is_file($assetPath), 'Local asset file is missing: ' . $assetPath);
    }
}

$scheduleStylesheets = array(
    'assets/css/admin-schedule.css',
    'assets/css/student-schedule.css'
);
foreach ($scheduleStylesheets as $stylesheet) {
    $css = file_get_contents($root . '/' . $stylesheet);
    localPersianAssetsAssert($css !== false, 'Could not read ' . $stylesheet . '.');
    localPersianAssetsAssert(
        strpos($css, 'fonts.googleapis.com') === false &&
        strpos($css, 'fonts.gstatic.com') === false,
        $stylesheet . ' must not load fonts from Google Fonts.'
    );
    foreach (array('Vazirmatn-Regular.ttf', 'Vazirmatn-SemiBold.ttf', 'Vazirmatn-Bold.ttf') as $fontFile) {
        localPersianAssetsAssert(
            strpos($css, $fontFile) !== false,
            $stylesheet . ' must use the bundled ' . $fontFile . ' font.'
        );
        localPersianAssetsAssert(
            is_file($root . '/assets/fonts/' . $fontFile),
            'Bundled font file is missing: ' . $fontFile
        );
    }
}

$vendorFiles = array(
    'assets/vendor/jquery/jquery.min.js',
    'assets/vendor/persian-date/persian-date.min.js',
    'assets/vendor/persian-datepicker/persian-datepicker.min.js',
    'assets/vendor/persian-datepicker/persian-datepicker.min.css',
    'assets/vendor/jquery/LICENSE.txt',
    'assets/vendor/README.md',
    'assets/fonts/OFL.txt'
);
foreach ($vendorFiles as $file) {
    localPersianAssetsAssert(is_file($root . '/' . $file), 'Required vendored asset or license notice is missing: ' . $file);
}

echo "Local Persian date assets contract passed." . PHP_EOL;
