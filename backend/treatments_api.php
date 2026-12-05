<?php
/**
 * Sapphire Luxury Aesthetics - Live Treatments Storage API
 * Persists treatments list on server (backend/data/treatments.json)
 * so Admin Portal updates appear live for ALL visitors on every device!
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$dataDir  = __DIR__ . DIRECTORY_SEPARATOR . 'data';
$dataFile = $dataDir . DIRECTORY_SEPARATOR . 'treatments.json';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (file_exists($dataFile)) {
        $raw = @file_get_contents($dataFile);
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            echo json_encode(['status' => 'success', 'treatments' => $decoded]);
            exit;
        }
    }
    echo json_encode(['status' => 'default', 'treatments' => null]);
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

    if (!empty($input['reset'])) {
        if (file_exists($dataFile)) {
            @unlink($dataFile);
        }
        echo json_encode(['status' => 'success', 'reset' => true]);
        exit;
    }

    if (!isset($input['treatments']) || !is_array($input['treatments'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid treatments payload']);
        exit;
    }

    if (!is_dir($dataDir)) {
        @mkdir($dataDir, 0755, true);
    }

    $ok = @file_put_contents(
        $dataFile,
        json_encode($input['treatments'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
    );
    if ($ok === false) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Failed to save treatments.json on server']);
        exit;
    }

    echo json_encode(['status' => 'success', 'count' => count($input['treatments'])]);
    exit;
}

http_response_code(405);
echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
exit;
