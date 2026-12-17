<?php
/**
 * Sapphire Aesthetic & Luxury - 2-Category Workspace Sidebar & Top Navigation
 * Separates Portal cleanly into:
 *   - Main Menu Hub (home.php)
 *   - Workspace 1: HR, In/Out & Payroll
 *   - Workspace 2: Clinic POS & Operations (Clients, Appointments, POS, Inventory, Doctors, Reports, CRM)
 */
require_once __DIR__ . '/../config/auth.php';
$user = current_user();
$isAdmin = $user && $user['role'] === 'admin';
$isManager = $user && in_array($user['role'], ['admin', 'manager', 'supervisor'], true);
$canApprove = can_approve_leave($user);
$canPayroll = can_access_payroll($user);
$canCrm = can_access_crm($user);
$canClinic = can_access_clinic($user);
$canPos = can_access_pos($user);
$hasPosWorkspace = ($canClinic || $canPos || $canCrm);
$currentPage = basename($_SERVER['PHP_SELF']);

// Detect active workspace so the matching category auto-expands
$posPages = ['clinic_dashboard.php', 'clinic_clients.php', 'clinic_appointments.php', 'clinic_pos.php', 'clinic_receipt.php', 'clinic_inventory.php', 'clinic_reports.php', 'crm.php'];
$hrPages  = ['dashboard.php', 'attendance.php', 'upload_attendance.php', 'employees.php', 'leaves.php', 'manual_punches.php', 'reports.php', 'payroll.php', 'settings.php', 'employee_portal.php'];

$activeWorkspace = in_array($currentPage, $posPages, true) ? 'pos' : (in_array($currentPage, $hrPages, true) ? 'hr' : 'home');
$hrOpen  = ($activeWorkspace === 'hr' || ($activeWorkspace === 'home' && !$hasPosWorkspace));
$posOpen = ($activeWorkspace === 'pos' || ($activeWorkspace === 'home' && $hasPosWorkspace));

// Pending counts for badges
$pendingLeavesCount = 0;
$pendingPunchesCount = 0;
$newCrmLeadsCount = 0;
$todayClinicApptsCount = 0;
$lowStockCount = 0;
if (isset($pdo) && $isManager) {
    try {
        $pendingLeavesCount = (int)$pdo->query("SELECT COUNT(*) FROM leaves WHERE status = 'Pending'")->fetchColumn();
        $pendingPunchesCount = (int)$pdo->query("SELECT COUNT(*) FROM manual_punches WHERE status = 'Pending'")->fetchColumn();
    } catch (Exception $e) {}
}
if (isset($pdo) && $canCrm) {
    try {
        $newCrmLeadsCount = (int)$pdo->query("SELECT COUNT(*) FROM crm_leads WHERE stage = 'New Inquiry'")->fetchColumn();
    } catch (Exception $e) {}
}
if (isset($pdo) && $canClinic) {
    try {
        $stApt = $pdo->prepare("SELECT COUNT(*) FROM clinic_appointments WHERE appointment_date = ? AND status IN ('Scheduled','Rescheduled','In Progress')");
        $stApt->execute([date('Y-m-d')]);
        $todayClinicApptsCount = (int)$stApt->fetchColumn();
    } catch (Exception $e) {}
}
if (isset($pdo) && $canPos && function_exists('clinic_low_stock_count')) {
    $lowStockCount = clinic_low_stock_count($pdo);
}

$hrTotalAlerts = $pendingLeavesCount + $pendingPunchesCount;
$posTotalAlerts = $lowStockCount + $todayClinicApptsCount;
$posLandingUrl = $canPos ? 'clinic_dashboard.php' : ($canClinic ? 'clinic_appointments.php' : 'crm.php');
$hrLandingUrl  = $isManager ? 'dashboard.php' : 'employee_portal.php';
?>

<!-- Desktop Sidebar -->
<aside class="hidden md:flex md:w-64 md:flex-col bg-slate-900/95 border-r border-slate-800/80 backdrop-blur-md">
    <!-- Brand Header -->
    <div class="flex items-center justify-between px-5 py-4 border-b border-slate-800/80">
        <a href="home.php" class="flex items-center gap-3">
            <img src="assets/logo.jpg" alt="Sapphire Logo" onerror="this.src='../Photos/Logo.jpg'"
                 class="w-10 h-10 rounded-full border-2 border-gold-500 object-cover shadow-md shadow-gold-500/20">
            <div>
                <span class="block text-base font-serif font-bold tracking-wider gold-gradient">SAPPHIRE</span>
                <span class="block text-[9px] tracking-widest text-slate-400 uppercase">
                    <?= $activeWorkspace === 'pos' ? 'Clinic POS & Ops' : ($activeWorkspace === 'hr' ? 'HR & Payroll' : 'Medical Wellness') ?>
                </span>
            </div>
        </a>
    </div>

    <!-- User Snippet -->
    <div class="px-5 py-3 border-b border-slate-800/60 bg-slate-950/40">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-full bg-slate-800 border border-gold-500/30 flex items-center justify-center text-gold-400 font-semibold text-sm">
                <?= strtoupper(substr($user['calling_name'] ?? $user['name'] ?? 'U', 0, 1)) ?>
            </div>
            <div class="overflow-hidden">
                <p class="text-sm font-medium text-slate-200 truncate"><?= htmlspecialchars($user['calling_name'] ?? $user['name'] ?? 'Staff') ?></p>
                <div class="flex items-center gap-1.5 mt-0.5">
                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium
                        <?= $user['role'] === 'admin' ? 'bg-amber-500/10 text-amber-400 border border-amber-500/20' :
                           ($isManager ? 'bg-indigo-500/10 text-indigo-400 border border-indigo-500/20' : 'bg-slate-700/50 text-slate-300') ?>">
                        <?= ucfirst($user['role'] ?? 'Staff') ?>
                    </span>
                    <span class="text-[10px] text-slate-500 truncate">#<?= htmlspecialchars($user['machine_user_id'] ?? '') ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Clean 2-Category Navigation -->
    <nav class="flex-1 px-3 py-3 space-y-2 overflow-y-auto">

        <!-- Main Menu Home Link -->
        <a href="home.php" class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-all <?= $currentPage === 'home.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-200 hover:bg-slate-800/70 hover:text-white' ?>">
            <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-gold-500/20 text-gold-400 group-hover:bg-gold-500 group-hover:text-slate-950 transition-all shrink-0">
                <i class="fa-solid fa-grid-2 fa-house text-xs"></i>
            </span>
            <span>Main Menu</span>
        </a>

        <!-- =============================================================== -->
        <!-- CATEGORY 1: HR, IN/OUT & PAYROLL                                -->
        <!-- =============================================================== -->
        <div class="rounded-2xl border <?= $activeWorkspace === 'hr' ? 'border-blue-500/30 bg-slate-950/35' : 'border-slate-800/80 bg-slate-950/20' ?> overflow-hidden">
            <button type="button" onclick="toggleNavGroup('navGroupHR', 'navChevronHR')"
                    class="w-full flex items-center justify-between px-3 py-2.5 text-left hover:bg-slate-800/40 transition-colors">
                <span class="flex items-center gap-2.5">
                    <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-blue-500/20 text-blue-400 shrink-0">
                        <i class="fa-solid fa-users-gear text-xs"></i>
                    </span>
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-200">HR &amp; Payroll</span>
                </span>
                <span class="flex items-center gap-1.5">
                    <?php if ($hrTotalAlerts > 0): ?>
                        <span class="px-1.5 py-0.5 text-[10px] font-bold bg-rose-500 text-white rounded-full"><?= $hrTotalAlerts ?></span>
                    <?php endif; ?>
                    <i id="navChevronHR" class="fa-solid fa-chevron-down text-[10px] text-slate-400 transition-transform duration-200 <?= $hrOpen ? 'rotate-180' : '' ?>"></i>
                </span>
            </button>

            <div id="navGroupHR" class="px-2 pb-2 space-y-1 <?= $hrOpen ? '' : 'hidden' ?>">
                <?php if ($isManager): ?>
                    <a href="dashboard.php" class="group flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'dashboard.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                        <i class="fa-solid fa-chart-pie text-blue-400 w-4 text-center"></i><span>HR Dashboard</span>
                    </a>
                    <a href="attendance.php" class="group flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'attendance.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                        <i class="fa-solid fa-calendar-check text-emerald-400 w-4 text-center"></i><span>Daily Attendance (In/Out)</span>
                    </a>
                    <a href="manual_punches.php" class="group flex items-center justify-between px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'manual_punches.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                        <span class="flex items-center gap-2.5"><i class="fa-solid fa-fingerprint text-amber-400 w-4 text-center"></i><span>Manual In/Out</span></span>
                        <?php if ($pendingPunchesCount > 0): ?><span class="px-1.5 py-0.5 text-[10px] font-bold bg-amber-500 text-slate-950 rounded-full"><?= $pendingPunchesCount ?></span><?php endif; ?>
                    </a>
                    <a href="upload_attendance.php" class="group flex items-center justify-between px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'upload_attendance.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                        <span class="flex items-center gap-2.5"><i class="fa-solid fa-file-excel text-teal-400 w-4 text-center"></i><span>Upload Machine Excel</span></span>
                        <span class="text-[9px] font-mono px-1 rounded bg-teal-500/20 text-teal-300">USB</span>
                    </a>
                    <a href="leaves.php" class="group flex items-center justify-between px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'leaves.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                        <span class="flex items-center gap-2.5"><i class="fa-solid fa-calendar-minus text-purple-400 w-4 text-center"></i><span>Leave Approvals</span></span>
                        <?php if ($pendingLeavesCount > 0): ?><span class="px-1.5 py-0.5 text-[10px] font-bold bg-rose-500 text-white rounded-full animate-pulse"><?= $pendingLeavesCount ?></span><?php endif; ?>
                    </a>
                    <a href="employees.php" class="group flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'employees.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                        <i class="fa-solid fa-users text-pink-400 w-4 text-center"></i><span>Staff &amp; Permissions</span>
                    </a>
                    <a href="reports.php" class="group flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'reports.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                        <i class="fa-solid fa-file-invoice text-indigo-400 w-4 text-center"></i><span>HR Timesheet Reports</span>
                    </a>
                    <?php if ($canPayroll): ?>
                    <a href="payroll.php" class="group flex items-center justify-between px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'payroll.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                        <span class="flex items-center gap-2.5"><i class="fa-solid fa-money-check-dollar text-emerald-400 w-4 text-center"></i><span>Payroll &amp; Salary Slips</span></span>
                        <span class="text-[9px] font-mono px-1 rounded bg-gold-500/20 text-gold-400"><i class="fa-solid fa-lock"></i></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($isAdmin): ?>
                    <a href="settings.php" class="group flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'settings.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                        <i class="fa-solid fa-sliders text-amber-400 w-4 text-center"></i><span>Settings &amp; Shifts</span>
                    </a>
                    <?php endif; ?>
                <?php endif; ?>

                <a href="employee_portal.php" class="group flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'employee_portal.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                    <i class="fa-solid fa-id-badge text-gold-400 w-4 text-center"></i><span>My Portal &amp; Leaves</span>
                </a>
                <?php if (!$isManager): ?>
                <a href="manual_punches.php" class="group flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'manual_punches.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                    <i class="fa-solid fa-fingerprint text-amber-400 w-4 text-center"></i><span>Manual In/Out</span>
                </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- =============================================================== -->
        <!-- CATEGORY 2: CLINIC POS & OPERATIONS                             -->
        <!-- =============================================================== -->
        <?php if ($hasPosWorkspace): ?>
        <div class="rounded-2xl border <?= $activeWorkspace === 'pos' ? 'border-sky-500/35 bg-slate-950/35' : 'border-slate-800/80 bg-slate-950/20' ?> overflow-hidden">
            <button type="button" onclick="toggleNavGroup('navGroupPOS', 'navChevronPOS')"
                    class="w-full flex items-center justify-between px-3 py-2.5 text-left hover:bg-slate-800/40 transition-colors">
                <span class="flex items-center gap-2.5">
                    <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-sky-500/20 text-sky-400 shrink-0">
                        <i class="fa-solid fa-cash-register text-xs"></i>
                    </span>
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-200">Clinic POS &amp; Ops</span>
                </span>
                <span class="flex items-center gap-1.5">
                    <?php if ($lowStockCount > 0): ?>
                        <span class="px-1.5 py-0.5 text-[10px] font-bold bg-rose-500 text-white rounded-full animate-pulse" title="Low stock reorder alerts"><?= $lowStockCount ?></span>
                    <?php elseif ($todayClinicApptsCount > 0): ?>
                        <span class="px-1.5 py-0.5 text-[10px] font-bold bg-violet-500 text-white rounded-full"><?= $todayClinicApptsCount ?></span>
                    <?php endif; ?>
                    <i id="navChevronPOS" class="fa-solid fa-chevron-down text-[10px] text-slate-400 transition-transform duration-200 <?= $posOpen ? 'rotate-180' : '' ?>"></i>
                </span>
            </button>

            <div id="navGroupPOS" class="px-2 pb-2 space-y-1 <?= $posOpen ? '' : 'hidden' ?>">
                <?php if ($canPos): ?>
                <a href="clinic_dashboard.php" class="group flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'clinic_dashboard.php' ? 'active-nav bg-sky-500/20 text-sky-300 border border-sky-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                    <i class="fa-solid fa-hospital-user text-sky-400 w-4 text-center"></i><span>POS Dashboard</span>
                </a>
                <a href="clinic_pos.php" class="group flex items-center justify-between px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'clinic_pos.php' ? 'active-nav bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                    <span class="flex items-center gap-2.5"><i class="fa-solid fa-cash-register text-emerald-400 w-4 text-center"></i><span>POS &amp; Billing</span></span>
                    <span class="text-[9px] font-mono px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300">POS</span>
                </a>
                <?php endif; ?>

                <?php if ($canClinic): ?>
                <a href="clinic_clients.php" class="group flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'clinic_clients.php' ? 'active-nav bg-sky-500/20 text-sky-300 border border-sky-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                    <i class="fa-solid fa-address-book text-sky-400 w-4 text-center"></i><span>Clients &amp; Before/After</span>
                </a>
                <a href="clinic_appointments.php" class="group flex items-center justify-between px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'clinic_appointments.php' ? 'active-nav bg-sky-500/20 text-sky-300 border border-sky-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                    <span class="flex items-center gap-2.5"><i class="fa-solid fa-calendar-days text-violet-400 w-4 text-center"></i><span>Appointments</span></span>
                    <?php if ($todayClinicApptsCount > 0): ?><span class="px-1.5 py-0.5 text-[10px] font-bold bg-violet-500 text-white rounded-full"><?= $todayClinicApptsCount ?></span><?php endif; ?>
                </a>
                <?php endif; ?>

                <?php if ($canPos): ?>
                <a href="clinic_inventory.php" class="group flex items-center justify-between px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'clinic_inventory.php' ? 'active-nav bg-sky-500/20 text-sky-300 border border-sky-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                    <span class="flex items-center gap-2.5"><i class="fa-solid fa-boxes-stacked text-orange-400 w-4 text-center"></i><span>Inventory &amp; Doctors</span></span>
                    <?php if ($lowStockCount > 0): ?><span class="px-1.5 py-0.5 text-[10px] font-bold bg-rose-500 text-white rounded-full animate-pulse"><?= $lowStockCount ?></span><?php endif; ?>
                </a>
                <a href="clinic_reports.php" class="group flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'clinic_reports.php' ? 'active-nav bg-sky-500/20 text-sky-300 border border-sky-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                    <i class="fa-solid fa-chart-line text-amber-400 w-4 text-center"></i><span>Sales &amp; Therapist Reports</span>
                </a>
                <?php endif; ?>

                <?php if ($canCrm): ?>
                <a href="crm.php" class="group flex items-center justify-between px-2.5 py-2 rounded-lg text-xs font-medium transition-all <?= $currentPage === 'crm.php' ? 'active-nav bg-cyan-500/20 text-cyan-300 border border-cyan-500/30' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                    <span class="flex items-center gap-2.5"><i class="fa-solid fa-funnel-dollar text-cyan-400 w-4 text-center"></i><span>Lead CRM &amp; Meta</span></span>
                    <?php if ($newCrmLeadsCount > 0): ?><span class="px-1.5 py-0.5 text-[10px] font-bold bg-cyan-500 text-slate-950 rounded-full"><?= $newCrmLeadsCount ?></span><?php endif; ?>
                </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

    </nav>

    <!-- Bottom Footer -->
    <div class="p-3 border-t border-slate-800/80 bg-slate-950/50 space-y-1">
        <button onclick="toggleTheme()" class="w-full flex items-center justify-between px-3 py-2 text-xs font-medium text-slate-400 hover:text-gold-400 rounded-lg hover:bg-slate-800/50 transition-colors">
            <span class="flex items-center gap-2.5">
                <i id="themeIcon" class="fa-solid fa-moon w-4 text-center"></i>
                <span id="themeLabel">Dark Theme</span>
            </span>
            <span class="text-[10px] text-slate-500 uppercase font-mono">Switch</span>
        </button>

        <a href="https://sapphireaesthetic.com" target="_blank" class="flex items-center gap-2.5 px-3 py-2 text-xs font-medium text-slate-400 hover:text-gold-400 rounded-lg hover:bg-slate-800/50 transition-colors">
            <i class="fa-solid fa-arrow-up-right-from-square w-4"></i>
            <span>Sapphire Website</span>
        </a>
        <a href="logout.php" class="flex items-center gap-2.5 px-3 py-2 text-xs font-medium text-rose-400 hover:text-rose-300 rounded-lg hover:bg-rose-500/10 transition-colors">
            <i class="fa-solid fa-right-from-bracket w-4"></i>
            <span>Sign Out</span>
        </a>
    </div>
</aside>

<!-- Main Content Wrapper -->
<div class="flex-1 flex flex-col overflow-hidden bg-slate-950">
    <!-- Top Header Bar (StoreMate-Inspired Workspace Switcher + Quick POS Pill) -->
    <header class="flex items-center justify-between px-4 sm:px-6 py-3 bg-slate-900/85 border-b border-slate-800/80 backdrop-blur-md gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <button id="mobileMenuBtn" class="md:hidden p-2 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800">
                <i class="fa-solid fa-bars text-lg"></i>
            </button>
            <h1 class="text-base sm:text-lg font-semibold text-white font-serif truncate"><?= htmlspecialchars($pageTitle ?? 'Overview') ?></h1>

            <!-- Quick 2-Category Workspace Switcher Pill -->
            <?php if ($hasPosWorkspace): ?>
            <div class="hidden xl:flex items-center bg-slate-950/70 border border-slate-800 rounded-full p-1 ml-2 text-[11px] font-semibold">
                <a href="home.php" class="px-3 py-1 rounded-full transition-all <?= $activeWorkspace === 'home' ? 'bg-gold-500 text-slate-950 font-bold' : 'text-slate-400 hover:text-white' ?>">Main Menu</a>
                <a href="<?= $hrLandingUrl ?>" class="px-3 py-1 rounded-full transition-all <?= $activeWorkspace === 'hr' ? 'bg-blue-500 text-white font-bold' : 'text-slate-400 hover:text-white' ?>">HR &amp; Payroll</a>
                <a href="<?= $posLandingUrl ?>" class="px-3 py-1 rounded-full transition-all <?= $activeWorkspace === 'pos' ? 'bg-sky-500 text-slate-950 font-bold' : 'text-slate-400 hover:text-white' ?>">Clinic POS</a>
            </div>
            <?php endif; ?>
        </div>

        <div class="flex items-center gap-2 sm:gap-2.5 shrink-0">
            <?php if ($canPos): ?>
            <a href="clinic_pos.php" class="flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-gradient-to-r from-sky-500 to-cyan-500 hover:from-sky-600 hover:to-cyan-600 text-slate-950 font-bold text-xs shadow-md shadow-sky-500/20 transition-all" title="Launch Clinic POS Terminal">
                <i class="fa-solid fa-desktop text-[11px]"></i>
                <span>POS</span>
            </a>
            <?php endif; ?>

            <button onclick="toggleTheme()" class="p-2 rounded-xl bg-slate-800/60 hover:bg-slate-800 text-slate-300 hover:text-gold-400 border border-slate-700/60 transition-colors" title="Toggle Dark/Light Mode">
                <i id="headerThemeIcon" class="fa-solid fa-moon text-sm"></i>
            </button>

            <button type="button" id="liveRefreshToggle" onclick="toggleLiveRefresh()" class="hidden sm:flex items-center gap-1.5 text-xs text-slate-300 bg-slate-800/60 hover:bg-slate-800 px-3 py-1.5 rounded-full border border-slate-700/50 transition-colors" title="Live 10-second auto-update">
                <span id="liveRefreshDot" class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span id="liveRefreshLabel">Live 10s</span>
            </button>

            <a href="home.php" class="flex items-center gap-2 px-3 py-1.5 text-xs font-medium text-gold-400 bg-gold-500/10 hover:bg-gold-500/20 rounded-lg border border-gold-500/20 transition-colors" title="Main Menu">
                <i class="fa-solid fa-user-circle"></i>
                <span class="hidden sm:inline"><?= htmlspecialchars($user['calling_name'] ?? 'Profile') ?></span>
            </a>
        </div>
    </header>

    <!-- Mobile Drawer Sidebar -->
    <div id="mobileDrawer" class="fixed inset-0 z-50 flex md:hidden hidden">
        <div id="mobileBackdrop" class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm"></div>
        <div class="relative flex-1 flex flex-col max-w-xs w-full bg-slate-900 border-r border-slate-800 shadow-2xl">
            <div class="flex items-center justify-between p-4 border-b border-slate-800">
                <a href="home.php" class="flex items-center gap-2.5">
                    <img src="assets/logo.jpg" alt="Logo" class="w-8 h-8 rounded-full border border-gold-500 object-cover">
                    <span class="font-serif font-bold gold-gradient text-base">SAPPHIRE OS</span>
                </a>
                <button id="mobileCloseBtn" class="text-slate-400 hover:text-white p-2">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <nav class="flex-1 px-3 py-4 space-y-1.5 overflow-y-auto text-sm">
                <a href="home.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl font-bold text-gold-400 bg-gold-500/10 border border-gold-500/25">
                    <i class="fa-solid fa-house w-5 text-center"></i><span>Main Menu</span>
                </a>

                <div class="px-3 pt-3 pb-1 text-[10px] font-bold tracking-wider text-blue-400 uppercase">HR &amp; Payroll</div>
                <?php if ($isManager): ?>
                    <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-chart-pie text-blue-400 w-5 text-center"></i><span>HR Dashboard</span></a>
                    <a href="attendance.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-calendar-check text-emerald-400 w-5 text-center"></i><span>Daily Attendance</span></a>
                    <a href="manual_punches.php" class="flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><span class="flex items-center gap-3"><i class="fa-solid fa-fingerprint text-amber-400 w-5 text-center"></i><span>Manual In/Out</span></span><?php if ($pendingPunchesCount > 0): ?><span class="bg-amber-500 text-slate-950 text-xs px-2 py-0.5 rounded-full font-bold"><?= $pendingPunchesCount ?></span><?php endif; ?></a>
                    <a href="upload_attendance.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-file-excel text-teal-400 w-5 text-center"></i><span>Upload Excel</span></a>
                    <a href="leaves.php" class="flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><span class="flex items-center gap-3"><i class="fa-solid fa-calendar-minus text-purple-400 w-5 text-center"></i><span>Leaves</span></span><?php if ($pendingLeavesCount > 0): ?><span class="bg-rose-500 text-white text-xs px-2 py-0.5 rounded-full font-bold"><?= $pendingLeavesCount ?></span><?php endif; ?></a>
                    <a href="employees.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-users text-pink-400 w-5 text-center"></i><span>Staff &amp; Permissions</span></a>
                    <a href="reports.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-file-invoice text-indigo-400 w-5 text-center"></i><span>HR Reports</span></a>
                    <?php if ($canPayroll): ?><a href="payroll.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-emerald-300 hover:bg-slate-800"><i class="fa-solid fa-money-check-dollar w-5 text-center"></i><span>Payroll &amp; Slips</span></a><?php endif; ?>
                    <?php if ($isAdmin): ?><a href="settings.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-sliders text-amber-400 w-5 text-center"></i><span>Settings</span></a><?php endif; ?>
                <?php endif; ?>
                <a href="employee_portal.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-id-badge text-gold-400 w-5 text-center"></i><span>My Portal &amp; Leaves</span></a>
                <?php if (!$isManager): ?><a href="manual_punches.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-fingerprint text-amber-400 w-5 text-center"></i><span>Manual In/Out</span></a><?php endif; ?>

                <?php if ($hasPosWorkspace): ?>
                <div class="px-3 pt-3 pb-1 text-[10px] font-bold tracking-wider text-sky-400 uppercase">Clinic POS &amp; Operations</div>
                <?php if ($canPos): ?>
                    <a href="clinic_dashboard.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-hospital-user text-sky-400 w-5 text-center"></i><span>POS Dashboard</span></a>
                    <a href="clinic_pos.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-emerald-300 hover:bg-slate-800"><i class="fa-solid fa-cash-register w-5 text-center"></i><span>POS &amp; Billing</span></a>
                <?php endif; ?>
                <?php if ($canClinic): ?>
                    <a href="clinic_clients.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-address-book text-sky-400 w-5 text-center"></i><span>Clients &amp; Photos</span></a>
                    <a href="clinic_appointments.php" class="flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><span class="flex items-center gap-3"><i class="fa-solid fa-calendar-days text-violet-400 w-5 text-center"></i><span>Appointments</span></span><?php if ($todayClinicApptsCount > 0): ?><span class="bg-violet-500 text-white text-xs px-2 py-0.5 rounded-full font-bold"><?= $todayClinicApptsCount ?></span><?php endif; ?></a>
                <?php endif; ?>
                <?php if ($canPos): ?>
                    <a href="clinic_inventory.php" class="flex items-center justify-between px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><span class="flex items-center gap-3"><i class="fa-solid fa-boxes-stacked text-orange-400 w-5 text-center"></i><span>Inventory &amp; Doctors</span></span><?php if ($lowStockCount > 0): ?><span class="bg-rose-500 text-white text-xs px-2 py-0.5 rounded-full font-bold"><?= $lowStockCount ?></span><?php endif; ?></a>
                    <a href="clinic_reports.php" class="flex items-center gap-3 px-3 py-2 rounded-xl text-slate-300 hover:bg-slate-800"><i class="fa-solid fa-chart-line text-amber-400 w-5 text-center"></i><span>Sales &amp; Therapist Reports</span></a>
                <?php endif; ?>
                <?php if ($canCrm): ?>
                    <a href="crm.php" class="flex items-center justify-between px-3 py-2 rounded-xl text-cyan-300 hover:bg-slate-800"><span class="flex items-center gap-3"><i class="fa-solid fa-funnel-dollar w-5 text-center"></i><span>Lead CRM &amp; Meta</span></span><?php if ($newCrmLeadsCount > 0): ?><span class="bg-cyan-500 text-slate-950 text-xs px-2 py-0.5 rounded-full font-bold"><?= $newCrmLeadsCount ?></span><?php endif; ?></a>
                <?php endif; ?>
                <?php endif; ?>

                <button onclick="toggleTheme()" class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-300 hover:bg-slate-800 mt-2">
                    <i class="fa-solid fa-circle-half-stroke w-5 text-center"></i><span>Switch Dark / Light Theme</span>
                </button>
                <a href="logout.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-rose-400 hover:bg-rose-500/10 mt-2">
                    <i class="fa-solid fa-right-from-bracket w-5 text-center"></i><span>Sign Out</span>
                </a>
            </nav>
        </div>
    </div>

    <script>
    function toggleNavGroup(groupId, chevId) {
        const g = document.getElementById(groupId);
        const c = document.getElementById(chevId);
        if (!g) return;
        g.classList.toggle('hidden');
        if (c) c.classList.toggle('rotate-180');
    }
    </script>

    <!-- Main Scrollable Body Area -->
    <main class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
