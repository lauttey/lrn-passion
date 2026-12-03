<?php
/**
 * Supervisor uploads for the home page builder and the menu: photos (JPG, PNG, WebP, GIF up to 8 MB)
 * and videos (MP4, WebM up to 40 MB). Files are saved in the uploads folder (lrn-passion/uploads), which the web server must be able to write to.
 * multipart/form-data: file, kind (image | video), module (Home page | Menu)
 */
require __DIR__ . '/_api.php';

api_run(function (array $in) {
    api_require_role('SUPERVISOR');
    if (($in['action'] ?? '') === 'library') {
        return ['files' => array_map(fn ($f) => $f + ['url' => url($f['path'])], media_library(($in['kind'] ?? 'image') === 'video' ? 'video' : 'image'))];
    }
    if (empty($_FILES['file'])) {
        fail('Choose a file to upload. Large videos may be over the php.ini post_max_size limit.');
    }
    $kind = ($_POST['kind'] ?? 'image') === 'video' ? 'video' : 'image';
    $module = ($_POST['module'] ?? '') === 'Menu' ? 'Menu' : 'Home page';
    $path = store_upload($_FILES['file'], $kind, $module);
    return ['path' => $path, 'url' => url($path)];
});
