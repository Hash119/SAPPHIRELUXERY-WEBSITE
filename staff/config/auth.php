<?php
/**
 * Sapphire Aesthetic & Luxury - Session and Authentication Helpers
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Prevent browser or Hostinger LiteSpeed from serving stale cached HR/Leave pages
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-LiteSpeed-Cache-Control: no-cache');
}

require_once __DIR__ . '/db.php';

function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function current_user() {
    if (!is_logged_in()) return null;
    return $_SESSION['user'] ?? null;
}

function require_login() {
    if (!is_logged_in()) {
        header('Location: index.php');
        exit;
    }
    // Enforce mandatory password change if still on default password
    $curPage = basename($_SERVER['PHP_SELF'] ?? '');
    if (!empty($_SESSION['must_change_password']) && $curPage !== 'change_password.php' && $curPage !== 'logout.php') {
        header('Location: change_password.php');
        exit;
    }
}

function require_admin() {
    require_login();
    $user = current_user();
    if (!$user || $user['role'] !== 'admin') {
        header('Location: dashboard.php?error=unauthorized');
        exit;
    }
}

function can_approve_leave($user = null) {
    global $pdo;
    if (!$user) $user = current_user();
    if (!$user) return false;
    if ($user['role'] === 'admin') return true;
    if (isset($pdo) && !empty($user['id'])) {
        try {
            $st = $pdo->prepare("SELECT can_approve_leave, status FROM employees WHERE id = ? LIMIT 1");
            $st->execute([(int)$user['id']]);
            $r = $st->fetch();
            if ($r) return ($r['status'] === 'active' && (int)$r['can_approve_leave'] === 1);
        } catch (Exception $e) {}
    }
    return !empty($user['can_approve_leave']) && $user['can_approve_leave'] == 1;
}

function can_approve_manual_punch($user = null) {
    global $pdo;
    if (!$user) $user = current_user();
    if (!$user) return false;
    if ($user['role'] === 'admin') return true;
    if (isset($pdo) && !empty($user['id'])) {
        try {
            $st = $pdo->prepare("SELECT can_approve_manual_punch, status FROM employees WHERE id = ? LIMIT 1");
            $st->execute([(int)$user['id']]);
            $r = $st->fetch();
            if ($r) return ($r['status'] === 'active' && (int)$r['can_approve_manual_punch'] === 1);
        } catch (Exception $e) {}
    }
    return !empty($user['can_approve_manual_punch']) && $user['can_approve_manual_punch'] == 1;
}

function is_admin_or_manager($user = null) {
    if (!$user) $user = current_user();
    if (!$user) return false;
    return in_array($user['role'], ['admin', 'manager', 'supervisor']);
}

/**
 * Dedicated Payroll Access Permission (live-checked from DB so changes apply immediately).
 * Only users explicitly granted `can_access_payroll = 1` can see or open Payroll & Salary Slips.
 */
function can_access_payroll($user = null) {
    global $pdo;
    if (!$user) $user = current_user();
    if (!$user || empty($user['id'])) return false;

    if (isset($pdo)) {
        try {
            $stmt = $pdo->prepare("SELECT can_access_payroll, status FROM employees WHERE id = ? LIMIT 1");
            $stmt->execute([(int)$user['id']]);
            $row = $stmt->fetch();
            if ($row) {
                return ($row['status'] === 'active' && (int)$row['can_access_payroll'] === 1);
            }
        } catch (Exception $e) {}
    }
    return !empty($user['can_access_payroll']) && (int)$user['can_access_payroll'] === 1;
}

function require_payroll_access() {
    require_login();
    if (!can_access_payroll()) {
        header('Location: dashboard.php?error=' . urlencode('Access Denied: Dedicated Payroll permission is required.'));
        exit;
    }
}

/**
 * Dedicated Lead CRM & Meta Access Permission (live-checked from DB so changes apply immediately).
 * Only users explicitly granted `can_access_crm = 1` (or Admin) can view or manage the CRM.
 */
function can_access_crm($user = null) {
    global $pdo;
    if (!$user) $user = current_user();
    if (!$user || empty($user['id'])) return false;
    if (($user['role'] ?? '') === 'admin') return true;

    if (isset($pdo)) {
        try {
            $stmt = $pdo->prepare("SELECT can_access_crm, status FROM employees WHERE id = ? LIMIT 1");
            $stmt->execute([(int)$user['id']]);
            $row = $stmt->fetch();
            if ($row) {
                return ($row['status'] === 'active' && (int)$row['can_access_crm'] === 1);
            }
        } catch (Exception $e) {}
    }
    return !empty($user['can_access_crm']) && (int)$user['can_access_crm'] === 1;
}

function require_crm_access() {
    require_login();
    if (!can_access_crm()) {
        header('Location: dashboard.php?error=' . urlencode('Access Denied: Dedicated Lead CRM permission is required.'));
        exit;
    }
}

/**
 * Check if logged-in user is linked as an active Doctor in clinic_doctors
 */
function get_logged_in_doctor($user = null) {
    global $pdo;
    if (!$user) $user = current_user();
    if (!$user || empty($user['id']) || !isset($pdo)) return null;
    try {
        $stmt = $pdo->prepare("SELECT * FROM clinic_doctors WHERE employee_id = ? AND status = 'active' LIMIT 1");
        $stmt->execute([(int)$user['id']]);
        return $stmt->fetch() ?: null;
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Clinic Portal & Appointments Access (Clients, Before/After Photos, Appointments & Rescheduling)
 * Granted to Admins, users with can_access_clinic = 1, OR linked Clinic Doctors.
 */
function can_access_clinic($user = null) {
    global $pdo;
    if (!$user) $user = current_user();
    if (!$user || empty($user['id'])) return false;
    if (($user['role'] ?? '') === 'admin') return true;
    if (get_logged_in_doctor($user)) return true;

    if (isset($pdo)) {
        try {
            $stmt = $pdo->prepare("SELECT can_access_clinic, status FROM employees WHERE id = ? LIMIT 1");
            $stmt->execute([(int)$user['id']]);
            $row = $stmt->fetch();
            if ($row) {
                return ($row['status'] === 'active' && (int)$row['can_access_clinic'] === 1);
            }
        } catch (Exception $e) {}
    }
    return !empty($user['can_access_clinic']) && (int)$user['can_access_clinic'] === 1;
}

function require_clinic_access() {
    require_login();
    if (!can_access_clinic()) {
        header('Location: employee_portal.php?error=' . urlencode('Access Denied: Clinic Portal authorization is required.'));
        exit;
    }
}

/**
 * Clinic POS, Billing, Inventory & Sales Reports Access
 */
function can_access_pos($user = null) {
    global $pdo;
    if (!$user) $user = current_user();
    if (!$user || empty($user['id'])) return false;
    if (($user['role'] ?? '') === 'admin') return true;

    if (isset($pdo)) {
        try {
            $stmt = $pdo->prepare("SELECT can_access_pos, status FROM employees WHERE id = ? LIMIT 1");
            $stmt->execute([(int)$user['id']]);
            $row = $stmt->fetch();
            if ($row) {
                return ($row['status'] === 'active' && (int)$row['can_access_pos'] === 1);
            }
        } catch (Exception $e) {}
    }
    return !empty($user['can_access_pos']) && (int)$user['can_access_pos'] === 1;
}

function require_pos_access() {
    require_login();
    if (!can_access_pos()) {
        header('Location: employee_portal.php?error=' . urlencode('Access Denied: Clinic POS & Inventory permission is required.'));
        exit;
    }
}

/**
 * Second-layer Dedicated Payroll Vault Password Lock (30-min inactivity auto-lock)
 */
function get_payroll_vault_hash() {
    return get_setting('payroll_vault_password_hash', '');
}

function is_payroll_vault_unlocked() {
    $hash = get_payroll_vault_hash();
    if (empty($hash)) return false; // Must set up a dedicated Payroll Password first
    if (empty($_SESSION['payroll_vault_unlocked']) || empty($_SESSION['payroll_vault_at'])) {
        return false;
    }
    // Auto-lock after 30 minutes of inactivity
    if ((time() - (int)$_SESSION['payroll_vault_at']) > 1800) {
        unset($_SESSION['payroll_vault_unlocked'], $_SESSION['payroll_vault_at']);
        return false;
    }
    $_SESSION['payroll_vault_at'] = time();
    return true;
}

function lock_payroll_vault() {
    unset($_SESSION['payroll_vault_unlocked'], $_SESSION['payroll_vault_at']);
}
