<?php
/**
 * Sapphire Luxury Aesthetics - Live Clinical Reels Storage API
 * Persists reels list on server (backend/data/reels.json) so all visitors see newly uploaded videos live!
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$dataDir  = __DIR__ . DIRECTORY_SEPARATOR . 'data';
$dataFile = $dataDir . DIRECTORY_SEPARATOR . 'reels.json';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (file_exists($dataFile)) {
        $raw = @file_get_contents($dataFile);
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            echo json_encode(['status' => 'success', 'reels' => $decoded]);
            exit;
        }
    }
    echo json_encode(['status' => 'default', 'reels' => null]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_SERVER['HTTP_X_ADMIN_TOKEN'] ?? '';
    if ($token !== 'SapphireCMS2026!') {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!isset($input['reels']) || !is_array($input['reels'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid reels payload']);
        exit;
    }

    if (!is_dir($dataDir)) {
        @mkdir($dataDir, 0755, true);
    }

    $ok = @file_put_contents($dataFile, json_encode($input['reels'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    if ($ok === false) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Failed to save reels.json on server']);
        exit;
    }

    echo json_encode(['status' => 'success', 'count' => count($input['reels'])]);
    exit;
}

http_response_code(405);
echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
exit;
