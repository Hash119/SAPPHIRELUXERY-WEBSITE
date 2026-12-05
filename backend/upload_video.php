<?php
/**
 * Sapphire Luxury Aesthetics - Video Reel & Poster Server Uploader
 * Accepts MP4, MOV, WebM, M4V videos (up to 64MB) and JPG/PNG/WebP posters
 * Saves directly into /Video/ or /Photos/reels/ on Hostinger so all website visitors see them live!
 */
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
    exit;
}

// Lightweight CMS admin token guard
$token = $_SERVER['HTTP_X_ADMIN_TOKEN'] ?? ($_POST['admin_token'] ?? '');
if ($token !== 'SapphireCMS2026!') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized upload request. Please re-login to Admin Portal.']);
    exit;
}

// Detect if POST body exceeded post_max_size (PHP leaves $_FILES empty)
if (empty($_FILES['file'])) {
    $maxPost = ini_get('post_max_size');
    $maxUp   = ini_get('upload_max_filesize');
    http_response_code(413);
    echo json_encode([
        'status'  => 'error',
        'message' => "File was not received or exceeded server upload limit (upload_max_filesize={$maxUp}, post_max_size={$maxPost}). Please compress video under {$maxUp}."
    ]);
    exit;
}

$file = $_FILES['file'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    $errMap = [
        UPLOAD_ERR_INI_SIZE   => 'Video exceeds server upload_max_filesize (' . ini_get('upload_max_filesize') . ').',
        UPLOAD_ERR_FORM_SIZE  => 'Video exceeds form file size limit.',
        UPLOAD_ERR_PARTIAL    => 'Video upload was interrupted. Please try again.',
        UPLOAD_ERR_NO_FILE    => 'No file was selected.',
        UPLOAD_ERR_NO_TMP_DIR => 'Server temporary folder missing.',
        UPLOAD_ERR_CANT_WRITE => 'Server failed to write uploaded file.',
    ];
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $errMap[$file['error']] ?? ('Upload error code: ' . $file['error'])]);
    exit;
}

$rawMediaType = $_POST['media_type'] ?? 'video';
$mediaType = in_array($rawMediaType, ['poster', 'treatment'], true) ? $rawMediaType : 'video';
$origName  = $file['name'] ?? '';
$ext       = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

if ($mediaType === 'video') {
    $allowedExt = ['mp4', 'm4v', 'mov', 'webm', 'ogv'];
    if (!in_array($ext, $allowedExt, true)) {
        http_response_code(400);
        echo json_encode([
            'status'  => 'error',
            'message' => "Unsupported video file extension (.{$ext}). Please upload MP4, MOV, M4V, or WebM."
        ]);
        exit;
    }

    // Basic binary header check so disguised scripts can't be uploaded as .mp4
    $fh = @fopen($file['tmp_name'], 'rb');
    $head = $fh ? fread($fh, 32) : '';
    if ($fh) fclose($fh);
    if (stripos($head, '<?php') !== false || stripos($head, '<html') !== false || stripos($head, '<script') !== false) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid video file content detected.']);
        exit;
    }

    $targetDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Video';
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0755, true);
    }

    $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
    $safeBase = substr(trim($safeBase, '_'), 0, 32) ?: 'clinic_reel';
    $newFile  = 'reel_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '_' . $safeBase . '.' . $ext;
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $newFile;
    $publicUrl = 'Video/' . $newFile;
} else {
    $allowedImg = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($ext, $allowedImg, true)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => "Unsupported image extension (.{$ext}). Use JPG, PNG, or WebP."]);
        exit;
    }
    if (@getimagesize($file['tmp_name']) === false) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Uploaded file is not a valid image.']);
        exit;
    }

    $subFolder = ($mediaType === 'treatment') ? 'treatments' : 'reels';
    $prefix    = ($mediaType === 'treatment') ? 'treatment_' : 'poster_';
    $targetDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Photos' . DIRECTORY_SEPARATOR . $subFolder;
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0755, true);
    }

    $newFile  = $prefix . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $newFile;
    $publicUrl = 'Photos/' . $subFolder . '/' . $newFile;
}

if (!@move_uploaded_file($file['tmp_name'], $destPath)) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Could not save uploaded file to server folder. Check directory permissions.']);
    exit;
}

echo json_encode([
    'status'   => 'success',
    'url'      => $publicUrl,
    'filename' => $newFile,
    'size_mb'  => round($file['size'] / 1048576, 2)
]);
exit;
