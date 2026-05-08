<?php
/**
 * media_helper.php — CampusConnect shared media upload utilities
 *
 * Usage:
 *   require_once 'media_helper.php';
 *   $banner = upload_event_banner($_FILES['banner'], $event_id);
 *   $gallery = upload_event_gallery($_FILES['gallery'], $event_id);
 *   $attachments = upload_event_attachments($_FILES['attachments'], $event_id);
 *
 * All functions return ['success'=>bool, 'path'=>string|null, 'msg'=>string]
 * For multi-file uploads, returns an array of such results.
 */

define('UPLOAD_BASE',   __DIR__ . '/uploads/events/');
define('ORG_UPLOAD_BASE', __DIR__ . '/uploads/orgs/');

// Build an absolute URL prefix so images load correctly regardless of which
// subfolder the PHP page lives in (e.g. student/student.php, officer/...)
if (!defined('UPLOAD_URL')) {
    $__docRoot  = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
    $__thisDir  = rtrim(__DIR__, '/\\');
    $__relative = str_replace('\\', '/', str_replace($__docRoot, '', $__thisDir));
    define('UPLOAD_URL', $__relative . '/uploads/events/');
    define('ORG_UPLOAD_URL', $__relative . '/uploads/orgs/');
}
define('MAX_IMAGE_SIZE', 5 * 1024 * 1024);    // 5 MB
define('MAX_FILE_SIZE',  10 * 1024 * 1024);   // 10 MB

$ALLOWED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$ALLOWED_FILE_TYPES  = [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/vnd.ms-powerpoint',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
];

// ─── Directory helpers ────────────────────────────────────────────────────────

function ensure_upload_dir(string $subdir): string {
    $path = UPLOAD_BASE . $subdir . '/';
    if (!is_dir($path)) {
        mkdir($path, 0755, true);
    }
    return $path;
}

// ─── Banner upload ────────────────────────────────────────────────────────────

/**
 * Upload a single event banner image.
 *
 * @param array $file        $_FILES['banner']
 * @param int   $event_id
 * @return array ['success'=>bool, 'path'=>string|null, 'msg'=>string]
 */
function upload_event_banner(array $file, int $event_id): array {
    global $ALLOWED_IMAGE_TYPES;

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => true, 'path' => null, 'msg' => 'No banner uploaded.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'path' => null, 'msg' => 'Banner upload error code: ' . $file['error']];
    }
    if ($file['size'] > MAX_IMAGE_SIZE) {
        return ['success' => false, 'path' => null, 'msg' => 'Banner exceeds 5 MB limit.'];
    }

    $mime = mime_content_type($file['tmp_name']);
    if (!in_array($mime, $ALLOWED_IMAGE_TYPES, true)) {
        return ['success' => false, 'path' => null, 'msg' => 'Banner must be JPG, PNG, GIF, or WEBP.'];
    }

    $ext  = pathinfo($file['name'], PATHINFO_EXTENSION);
    $dir  = ensure_upload_dir('banners');
    $filename = 'banner_' . $event_id . '_' . time() . '.' . strtolower($ext);
    $dest = $dir . $filename;

    // Delete old banner for this event if any
    foreach (glob($dir . 'banner_' . $event_id . '_*') as $old) {
        @unlink($old);
    }

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['success' => false, 'path' => null, 'msg' => 'Failed to save banner file.'];
    }

    return ['success' => true, 'path' => UPLOAD_URL . 'banners/' . $filename, 'msg' => 'Banner uploaded.'];
}

// ─── Organization Banner upload ───────────────────────────────────────────────

/**
 * Upload a single organization banner image.
 *
 * @param array $file        $_FILES['org_banner']
 * @param int   $org_id
 * @return array ['success'=>bool, 'path'=>string|null, 'msg'=>string]
 */
function upload_org_banner(array $file, int $org_id): array {
    global $ALLOWED_IMAGE_TYPES;

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => true, 'path' => null, 'msg' => 'No banner uploaded.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'path' => null, 'msg' => 'Banner upload error code: ' . $file['error']];
    }
    if ($file['size'] > MAX_IMAGE_SIZE) {
        return ['success' => false, 'path' => null, 'msg' => 'Banner exceeds 5 MB limit.'];
    }

    $mime = mime_content_type($file['tmp_name']);
    if (!in_array($mime, $ALLOWED_IMAGE_TYPES, true)) {
        return ['success' => false, 'path' => null, 'msg' => 'Banner must be JPG, PNG, GIF, or WEBP.'];
    }

    $ext  = pathinfo($file['name'], PATHINFO_EXTENSION);
    $dir  = ORG_UPLOAD_BASE;
    if (!is_dir($dir)) { mkdir($dir, 0755, true); }
    $filename = 'org_' . $org_id . '_' . time() . '.' . strtolower($ext);
    $dest = $dir . $filename;

    // Delete old banner for this org if any
    foreach (glob($dir . 'org_' . $org_id . '_*') as $old) {
        @unlink($old);
    }

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['success' => false, 'path' => null, 'msg' => 'Failed to save banner file.'];
    }

    return ['success' => true, 'path' => ORG_UPLOAD_URL . $filename, 'msg' => 'Org banner uploaded.'];
}

/**
 * Upload multiple gallery images.
 * $_FILES['gallery'] must be a multi-file input (name="gallery[]").
 *
 * @param array $files       $_FILES['gallery']  (array of files)
 * @param int   $event_id
 * @return array[]  Each element: ['success'=>bool, 'path'=>string|null, 'msg'=>string, 'original_name'=>string]
 */
function upload_event_gallery(array $files, int $event_id): array {
    global $ALLOWED_IMAGE_TYPES;

    $results = [];
    $dir = ensure_upload_dir('gallery');

    // Normalise PHP's quirky multi-file array structure
    $list = normalise_files_array($files);

    foreach ($list as $file) {
        if ($file['error'] === UPLOAD_ERR_NO_FILE) continue;

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $results[] = ['success' => false, 'path' => null, 'msg' => 'Upload error: ' . $file['error'], 'original_name' => $file['name']];
            continue;
        }
        if ($file['size'] > MAX_IMAGE_SIZE) {
            $results[] = ['success' => false, 'path' => null, 'msg' => $file['name'] . ' exceeds 5 MB.', 'original_name' => $file['name']];
            continue;
        }

        $mime = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $ALLOWED_IMAGE_TYPES, true)) {
            $results[] = ['success' => false, 'path' => null, 'msg' => $file['name'] . ' is not a valid image.', 'original_name' => $file['name']];
            continue;
        }

        $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = 'gallery_' . $event_id . '_' . uniqid() . '.' . $ext;
        $dest     = $dir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            $results[] = ['success' => false, 'path' => null, 'msg' => 'Failed to save ' . $file['name'], 'original_name' => $file['name']];
            continue;
        }

        $results[] = [
            'success'       => true,
            'path'          => UPLOAD_URL . 'gallery/' . $filename,
            'msg'           => 'Uploaded.',
            'original_name' => $file['name'],
        ];
    }

    return $results;
}

// ─── Attachments upload ───────────────────────────────────────────────────────

/**
 * Upload multiple file attachments (PDFs, docs, etc.).
 * $_FILES['attachments'] must be a multi-file input (name="attachments[]").
 *
 * @param array $files       $_FILES['attachments']
 * @param int   $event_id
 * @return array[]  Each element: ['success'=>bool, 'path'=>string|null, 'msg'=>string, 'original_name'=>string, 'size'=>int, 'mime'=>string]
 */
function upload_event_attachments(array $files, int $event_id): array {
    global $ALLOWED_FILE_TYPES;

    $results = [];
    $dir = ensure_upload_dir('attachments');

    $list = normalise_files_array($files);

    foreach ($list as $file) {
        if ($file['error'] === UPLOAD_ERR_NO_FILE) continue;

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $results[] = ['success' => false, 'path' => null, 'msg' => 'Upload error: ' . $file['error'], 'original_name' => $file['name']];
            continue;
        }
        if ($file['size'] > MAX_FILE_SIZE) {
            $results[] = ['success' => false, 'path' => null, 'msg' => $file['name'] . ' exceeds 10 MB.', 'original_name' => $file['name']];
            continue;
        }

        $mime = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $ALLOWED_FILE_TYPES, true)) {
            $results[] = ['success' => false, 'path' => null, 'msg' => $file['name'] . ' — unsupported file type.', 'original_name' => $file['name']];
            continue;
        }

        $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $safe_name = preg_replace('/[^a-z0-9_\-]/i', '_', pathinfo($file['name'], PATHINFO_FILENAME));
        $filename  = 'att_' . $event_id . '_' . uniqid() . '_' . $safe_name . '.' . $ext;
        $dest      = $dir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            $results[] = ['success' => false, 'path' => null, 'msg' => 'Failed to save ' . $file['name'], 'original_name' => $file['name']];
            continue;
        }

        $results[] = [
            'success'       => true,
            'path'          => UPLOAD_URL . 'attachments/' . $filename,
            'msg'           => 'Uploaded.',
            'original_name' => $file['name'],
            'size'          => $file['size'],
            'mime'          => $mime,
        ];
    }

    return $results;
}

// ─── Internal: normalise PHP multi-file array ─────────────────────────────────

/**
 * PHP structures $_FILES['input']['name'][0], ['tmp_name'][0], etc.
 * This flips it to an array of individual file arrays.
 */
function normalise_files_array(array $files): array {
    // Single file (not multi)
    if (!is_array($files['name'])) {
        return [$files];
    }

    $out = [];
    foreach ($files['name'] as $i => $name) {
        $out[] = [
            'name'     => $name,
            'tmp_name' => $files['tmp_name'][$i],
            'error'    => $files['error'][$i],
            'size'     => $files['size'][$i],
        ];
    }
    return $out;
}
