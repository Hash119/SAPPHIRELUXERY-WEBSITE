<?php
/**
 * Sapphire HR Portal - Lightweight Live Pulse Endpoint (Zero-Cache)
 * Polled every 10 seconds by logged-in users so new leave requests,
 * approvals/rejections by any manager, and manual punches reflect immediately.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-LiteSpeed-Cache-Control: no-cache');

require_once __DIR__ . '/../config/auth.php';
if (!is_logged_in() || !isset($pdo)) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}

$user = current_user();
$isMgr = is_admin_or_manager($user);
$empId = (int)($user['id'] ?? 0);

try {
    if ($isMgr) {
        $lRow = $pdo->query("
            SELECT COUNT(*) AS total_cnt,
                   SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_cnt,
                   SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS approved_cnt,
                   SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_cnt,
                   COALESCE(MAX(id), 0) AS max_id,
                   COALESCE(MAX(approved_at), '') AS last_action
            FROM leaves
        ")->fetch();

        $pRow = $pdo->query("
            SELECT COUNT(*) AS total_cnt,
                   SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_cnt,
                   COALESCE(MAX(id), 0) AS max_id
            FROM manual_punches
        ")->fetch();

        $aRow = $pdo->query("
            SELECT COUNT(*) AS today_cnt, COALESCE(MAX(updated_at), '') AS last_att
            FROM attendance_logs
            WHERE date = CURDATE()
        ")->fetch();
    } else {
        $stL = $pdo->prepare("
            SELECT COUNT(*) AS total_cnt,
                   SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_cnt,
                   SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS approved_cnt,
                   SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_cnt,
                   COALESCE(MAX(id), 0) AS max_id,
                   COALESCE(MAX(approved_at), '') AS last_action
            FROM leaves WHERE employee_id = ?
        ");
        $stL->execute([$empId]);
        $lRow = $stL->fetch();

        $stP = $pdo->prepare("
            SELECT COUNT(*) AS total_cnt,
                   SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_cnt,
                   COALESCE(MAX(id), 0) AS max_id
            FROM manual_punches WHERE employee_id = ?
        ");
        $stP->execute([$empId]);
        $pRow = $stP->fetch();

        $stA = $pdo->prepare("
            SELECT COUNT(*) AS today_cnt, COALESCE(MAX(updated_at), '') AS last_att
            FROM attendance_logs WHERE employee_id = ? AND date = CURDATE()
        ");
        $stA->execute([$empId]);
        $aRow = $stA->fetch();
    }

    $sig = implode('|', [
        (int)($lRow['total_cnt'] ?? 0),
        (int)($lRow['pending_cnt'] ?? 0),
        (int)($lRow['approved_cnt'] ?? 0),
        (int)($lRow['rejected_cnt'] ?? 0),
        (int)($lRow['max_id'] ?? 0),
        (string)($lRow['last_action'] ?? ''),
        (int)($pRow['total_cnt'] ?? 0),
        (int)($pRow['pending_cnt'] ?? 0),
        (int)($pRow['max_id'] ?? 0),
        (int)($aRow['today_cnt'] ?? 0),
        (string)($aRow['last_att'] ?? ''),
    ]);

    echo json_encode([
        'ok'             => true,
        'sig'            => $sig,
        'pending_leaves' => (int)($lRow['pending_cnt'] ?? 0),
        'pending_punches'=> (int)($pRow['pending_cnt'] ?? 0),
        'ts'             => time(),
    ]);
} catch (Exception $e) {
    echo json_encode(['ok' => false]);
}
