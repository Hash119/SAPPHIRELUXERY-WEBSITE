<?php
/**
 * Sapphire Aesthetic & Luxury - Sidebar Navigation
 */
require_once __DIR__ . '/../config/auth.php';
$user = current_user();
$isAdmin = $user && $user['role'] === 'admin';
$isManager = $user && in_array($user['role'], ['admin', 'manager', 'supervisor']);
$canApprove = can_approve_leave($user);
$canPayroll = can_access_payroll($user);
$canCrm = can_access_crm($user);
$canClinic = can_access_clinic($user);
$canPos = can_access_pos($user);
$currentPage = basename($_SERVER['PHP_SELF']);

// Pending counts for badges
$pendingLeavesCount = 0;
$pendingPunchesCount = 0;
$newCrmLeadsCount = 0;
$todayClinicApptsCount = 0;
$lowStockCount = 0;
if (isset($pdo) && $isManager) {
    try {
        $pendingLeavesCount = $pdo->query("SELECT COUNT(*) FROM leaves WHERE status = 'Pending'")->fetchColumn();
        $pendingPunchesCount = $pdo->query("SELECT COUNT(*) FROM manual_punches WHERE status = 'Pending'")->fetchColumn();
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
?>

<!-- Desktop Sidebar -->
<aside class="hidden md:flex md:w-64 md:flex-col bg-slate-900/95 border-r border-slate-800/80 backdrop-blur-md">
    <!-- Brand Header with Sapphire Logo -->
    <div class="flex items-center justify-between px-5 py-4 border-b border-slate-800/80">
        <a href="<?= $isManager ? 'dashboard.php' : 'employee_portal.php' ?>" class="flex items-center gap-3">
            <img src="assets/logo.jpg" alt="Sapphire Logo" onerror="this.src='../Photos/Logo.jpg'"
                 class="w-10 h-10 rounded-full border-2 border-gold-500 object-cover shadow-md shadow-gold-500/20">
            <div>
                <span class="block text-base font-serif font-bold tracking-wider gold-gradient">SAPPHIRE</span>
                <span class="block text-[10px] tracking-widest text-slate-400 uppercase">HR & Attendance</span>
            </div>
        </a>
    </div>

    <!-- User Snippet -->
    <div class="px-5 py-3.5 border-b border-slate-800/60 bg-slate-950/40">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-full bg-slate-800 border border-gold-500/30 flex items-center justify-center text-gold-400 font-semibold text-sm">
                <?= strtoupper(substr($user['calling_name'] ?? $user['name'] ?? 'U', 0, 1)) ?>
            </div>
            <div class="overflow-hidden">
                <p class="text-sm font-medium text-slate-200 truncate"><?= htmlspecialchars($user['calling_name'] ?? $user['name'] ?? 'Staff') ?></p>
                <div class="flex items-center gap-1.5 mt-0.5">
                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium 
                        <?= $user['role'] === 'admin' ? 'bg-amber-500/10 text-amber-400 border border-amber-500/20' : 
                           ($user['role'] === 'manager' || $user['role'] === 'supervisor' ? 'bg-indigo-500/10 text-indigo-400 border border-indigo-500/20' : 'bg-slate-700/50 text-slate-300') ?>">
                        <?= ucfirst($user['role'] ?? 'Staff') ?>
                    </span>
                    <span class="text-[10px] text-slate-500 truncate">#<?= htmlspecialchars($user['machine_user_id'] ?? '') ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 px-3 py-4 space-y-1.5 overflow-y-auto">
        <?php if ($isManager): ?>
            <div class="px-3 pt-2 pb-1 text-[11px] font-bold tracking-wider text-slate-400 uppercase">Management Portal</div>
            
            <a href="dashboard.php" class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'dashboard.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-blue-500/15 text-blue-400 group-hover:bg-blue-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                    <i class="fa-solid fa-chart-pie text-xs"></i>
                </span>
                <span class="font-medium">Dashboard</span>
            </a>

            <a href="attendance.php" class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'attendance.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-emerald-500/15 text-emerald-400 group-hover:bg-emerald-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                    <i class="fa-solid fa-calendar-check text-xs"></i>
                </span>
                <span class="font-medium">Daily Attendance</span>
            </a>

            <a href="upload_attendance.php" class="group flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'upload_attendance.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-teal-500/15 text-teal-400 group-hover:bg-teal-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                        <i class="fa-solid fa-file-excel text-xs"></i>
                    </span>
                    <span class="font-medium">Upload Machine Excel</span>
                </div>
                <span class="px-1.5 py-0.5 text-[10px] font-bold bg-teal-500/20 text-teal-300 rounded border border-teal-500/30 font-mono">USB</span>
            </a>

            <a href="employees.php" class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'employees.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-pink-500/15 text-pink-400 group-hover:bg-pink-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                    <i class="fa-solid fa-users text-xs"></i>
                </span>
                <span class="font-medium">Staff & Maternity Rules</span>
            </a>

            <a href="leaves.php" class="group flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'leaves.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-purple-500/15 text-purple-400 group-hover:bg-purple-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                        <i class="fa-solid fa-calendar-minus text-xs"></i>
                    </span>
                    <span class="font-medium">Leave Approvals</span>
                </div>
                <?php if ($pendingLeavesCount > 0): ?>
                    <span class="px-2 py-0.5 text-xs font-bold bg-rose-500 text-white rounded-full shadow-sm animate-pulse"><?= $pendingLeavesCount ?></span>
                <?php endif; ?>
            </a>

            <a href="manual_punches.php" class="group flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'manual_punches.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-amber-500/15 text-amber-400 group-hover:bg-amber-500 group-hover:text-slate-950 transition-all shrink-0 shadow-sm">
                        <i class="fa-solid fa-fingerprint text-xs"></i>
                    </span>
                    <span class="font-medium">Manual In/Out & History</span>
                </div>
                <?php if ($pendingPunchesCount > 0): ?>
                    <span class="px-2 py-0.5 text-xs font-bold bg-amber-500 text-slate-950 rounded-full shadow-sm"><?= $pendingPunchesCount ?></span>
                <?php endif; ?>
            </a>

            <a href="reports.php" class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'reports.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-indigo-500/15 text-indigo-400 group-hover:bg-indigo-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                    <i class="fa-solid fa-file-invoice text-xs"></i>
                </span>
                <span class="font-medium">Reports (Timesheet & Staff)</span>
            </a>

            <?php if ($canPayroll): ?>
            <a href="payroll.php" class="group flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'payroll.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-emerald-500/15 text-emerald-400 group-hover:bg-emerald-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                        <i class="fa-solid fa-money-check-dollar text-xs"></i>
                    </span>
                    <span class="font-medium">Payroll &amp; Salary Slips</span>
                </div>
                <span class="px-1.5 py-0.5 text-[10px] font-bold bg-gold-500/20 text-gold-400 rounded border border-gold-500/30 font-mono"><i class="fa-solid fa-lock text-[9px] mr-0.5"></i>PDF</span>
            </a>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
            <a href="settings.php" class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'settings.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-amber-600/15 text-amber-500 group-hover:bg-amber-600 group-hover:text-white transition-all shrink-0 shadow-sm">
                    <i class="fa-solid fa-sliders text-xs"></i>
                </span>
                <span class="font-medium">Settings & Shifts</span>
            </a>
            <?php endif; ?>

            <div class="px-3 pt-4 pb-1 text-[11px] font-bold tracking-wider text-slate-400 uppercase">Self Service Portal</div>
        <?php endif; ?>

        <?php if ($canClinic || $canPos): ?>
            <div class="px-3 pt-3 pb-1 text-[11px] font-bold tracking-wider text-gold-400 uppercase">Clinic OS &amp; POS</div>

            <?php if ($canPos): ?>
            <a href="clinic_dashboard.php" class="group flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'clinic_dashboard.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-gold-500/15 text-gold-400 group-hover:bg-gold-500 group-hover:text-slate-950 transition-all shrink-0 shadow-sm">
                        <i class="fa-solid fa-hospital-user text-xs"></i>
                    </span>
                    <span class="font-medium">Clinic Live Dashboard</span>
                </div>
            </a>
            <?php endif; ?>

            <?php if ($canClinic): ?>
            <a href="clinic_clients.php" class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'clinic_clients.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-sky-500/15 text-sky-400 group-hover:bg-sky-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                    <i class="fa-solid fa-address-book text-xs"></i>
                </span>
                <span class="font-medium">Clients &amp; Before/After</span>
            </a>

            <a href="clinic_appointments.php" class="group flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'clinic_appointments.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-violet-500/15 text-violet-400 group-hover:bg-violet-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                        <i class="fa-solid fa-calendar-days text-xs"></i>
                    </span>
                    <span class="font-medium">Appointments</span>
                </div>
                <?php if ($todayClinicApptsCount > 0): ?>
                    <span class="px-2 py-0.5 text-xs font-bold bg-violet-500 text-white rounded-full shadow-sm"><?= $todayClinicApptsCount ?></span>
                <?php endif; ?>
            </a>
            <?php endif; ?>

            <?php if ($canPos): ?>
            <a href="clinic_pos.php" class="group flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'clinic_pos.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-emerald-500/15 text-emerald-400 group-hover:bg-emerald-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                        <i class="fa-solid fa-cash-register text-xs"></i>
                    </span>
                    <span class="font-medium">POS &amp; Billing</span>
                </div>
                <span class="px-1.5 py-0.5 text-[10px] font-bold bg-emerald-500/15 text-emerald-300 rounded border border-emerald-500/30 font-mono">POS</span>
            </a>

            <a href="clinic_inventory.php" class="group flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'clinic_inventory.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-orange-500/15 text-orange-400 group-hover:bg-orange-500 group-hover:text-white transition-all shrink-0 shadow-sm">
                        <i class="fa-solid fa-boxes-stacked text-xs"></i>
                    </span>
                    <span class="font-medium">Inventory &amp; Doctors</span>
                </div>
                <?php if ($lowStockCount > 0): ?>
                    <span class="px-2 py-0.5 text-xs font-bold bg-rose-500 text-white rounded-full shadow-sm animate-pulse" title="Items at or below reorder level"><?= $lowStockCount ?></span>
                <?php endif; ?>
            </a>

            <a href="clinic_reports.php" class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'clinic_reports.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-amber-500/15 text-amber-400 group-hover:bg-amber-500 group-hover:text-slate-950 transition-all shrink-0 shadow-sm">
                    <i class="fa-solid fa-chart-line text-xs"></i>
                </span>
                <span class="font-medium">Sales &amp; Therapist Reports</span>
            </a>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($canCrm): ?>
        <a href="crm.php" class="group flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'crm.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
            <div class="flex items-center gap-3">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-cyan-500/15 text-cyan-400 group-hover:bg-cyan-500 group-hover:text-slate-950 transition-all shrink-0 shadow-sm">
                    <i class="fa-solid fa-funnel-dollar text-xs"></i>
                </span>
                <span class="font-medium">Lead CRM &amp; Meta</span>
            </div>
            <?php if ($newCrmLeadsCount > 0): ?>
                <span class="px-2 py-0.5 text-xs font-bold bg-cyan-500 text-slate-950 rounded-full shadow-sm"><?= $newCrmLeadsCount ?></span>
            <?php else: ?>
                <span class="px-1.5 py-0.5 text-[10px] font-bold bg-cyan-500/15 text-cyan-300 rounded border border-cyan-500/30 font-mono">CRM</span>
            <?php endif; ?>
        </a>
        <?php endif; ?>

        <a href="employee_portal.php" class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'employee_portal.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
            <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-gold-500/20 text-gold-400 group-hover:bg-gold-500 group-hover:text-slate-950 transition-all shrink-0 shadow-sm">
                <i class="fa-solid fa-id-badge text-xs"></i>
            </span>
            <span class="font-medium">My Portal & Leaves</span>
        </a>

        <?php if (!$isManager): ?>
        <a href="manual_punches.php" class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all <?= $currentPage === 'manual_punches.php' ? 'active-nav bg-gold-500/15 text-gold-400 border border-gold-500/30' : 'nav-item text-slate-300 hover:bg-slate-800/60 hover:text-white' ?>">
            <span class="w-8 h-8 rounded-lg flex items-center justify-center bg-amber-500/15 text-amber-400 group-hover:bg-amber-500 group-hover:text-slate-950 transition-all shrink-0 shadow-sm">
                <i class="fa-solid fa-fingerprint text-xs"></i>
            </span>
            <span class="font-medium">Manual In/Out</span>
        </a>
        <?php endif; ?>
    </nav>

    <!-- Bottom Footer (Theme Switcher + Logout) -->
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
    <!-- Top Mobile / Global Bar -->
    <header class="flex items-center justify-between px-4 sm:px-6 py-3.5 bg-slate-900/80 border-b border-slate-800/80 backdrop-blur-md">
        <div class="flex items-center gap-3">
            <button id="mobileMenuBtn" class="md:hidden p-2 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800">
                <i class="fa-solid fa-bars text-lg"></i>
            </button>
            <h1 class="text-lg font-semibold text-white font-serif"><?= htmlspecialchars($pageTitle ?? 'Overview') ?></h1>
        </div>

        <div class="flex items-center gap-3">
            <!-- Theme Toggle in Header -->
            <button onclick="toggleTheme()" class="p-2 rounded-xl bg-slate-800/60 hover:bg-slate-800 text-slate-300 hover:text-gold-400 border border-slate-700/60 transition-colors" title="Toggle Dark/Light Mode">
                <i id="headerThemeIcon" class="fa-solid fa-moon text-sm"></i>
            </button>

            <button type="button" id="liveRefreshToggle" onclick="toggleLiveRefresh()" class="hidden sm:flex items-center gap-2 text-xs text-slate-300 bg-slate-800/60 hover:bg-slate-800 px-3 py-1.5 rounded-full border border-slate-700/50 transition-colors" title="Live 10-second auto-update (click to pause/resume)">
                <span id="liveRefreshDot" class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span id="liveRefreshLabel">Live 10s</span>
            </button>

            <a href="employee_portal.php" class="flex items-center gap-2 px-3 py-1.5 text-xs font-medium text-gold-400 bg-gold-500/10 hover:bg-gold-500/20 rounded-lg border border-gold-500/20 transition-colors">
                <i class="fa-solid fa-user-circle"></i>
                <span class="hidden sm:inline"><?= htmlspecialchars($user['calling_name'] ?? 'My Profile') ?></span>
            </a>
        </div>
    </header>

    <!-- Mobile Drawer Sidebar -->
    <div id="mobileDrawer" class="fixed inset-0 z-50 flex md:hidden hidden">
        <div id="mobileBackdrop" class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm"></div>
        <div class="relative flex-1 flex flex-col max-w-xs w-full bg-slate-900 border-r border-slate-800 shadow-2xl">
            <div class="flex items-center justify-between p-4 border-b border-slate-800">
                <div class="flex items-center gap-2.5">
                    <img src="assets/logo.jpg" alt="Logo" class="w-8 h-8 rounded-full border border-gold-500 object-cover">
                    <span class="font-serif font-bold gold-gradient text-base">SAPPHIRE HR</span>
                </div>
                <button id="mobileCloseBtn" class="text-slate-400 hover:text-white p-2">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <nav class="flex-1 px-3 py-4 space-y-1.5 overflow-y-auto">
                <?php if ($isManager): ?>
                    <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-blue-500/15 text-blue-400 shrink-0"><i class="fa-solid fa-chart-pie text-xs"></i></span>
                        <span>Dashboard</span>
                    </a>
                    <a href="attendance.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-emerald-500/15 text-emerald-400 shrink-0"><i class="fa-solid fa-calendar-check text-xs"></i></span>
                        <span>Daily Attendance</span>
                    </a>
                    <a href="upload_attendance.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-teal-500/15 text-teal-400 shrink-0"><i class="fa-solid fa-file-excel text-xs"></i></span>
                        <span>Upload Machine Excel</span>
                    </a>
                    <a href="employees.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-pink-500/15 text-pink-400 shrink-0"><i class="fa-solid fa-users text-xs"></i></span>
                        <span>Staff & Maternity</span>
                    </a>
                    <a href="leaves.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="flex items-center gap-3">
                            <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-purple-500/15 text-purple-400 shrink-0"><i class="fa-solid fa-calendar-minus text-xs"></i></span>
                            <span>Leaves</span>
                        </span>
                        <?php if ($pendingLeavesCount > 0): ?><span class="bg-rose-500 text-white text-xs px-2 py-0.5 rounded-full font-bold"><?= $pendingLeavesCount ?></span><?php endif; ?>
                    </a>
                    <a href="manual_punches.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="flex items-center gap-3">
                            <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-amber-500/15 text-amber-400 shrink-0"><i class="fa-solid fa-fingerprint text-xs"></i></span>
                            <span>Manual Punches</span>
                        </span>
                        <?php if ($pendingPunchesCount > 0): ?><span class="bg-amber-500 text-slate-950 text-xs px-2 py-0.5 rounded-full font-bold"><?= $pendingPunchesCount ?></span><?php endif; ?>
                    </a>
                    <a href="reports.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-indigo-500/15 text-indigo-400 shrink-0"><i class="fa-solid fa-file-invoice text-xs"></i></span>
                        <span>Reports</span>
                    </a>
                    <?php if ($canPayroll): ?>
                    <a href="payroll.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="flex items-center gap-3">
                            <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-emerald-500/15 text-emerald-400 shrink-0"><i class="fa-solid fa-money-check-dollar text-xs"></i></span>
                            <span>Payroll &amp; Salary Slips</span>
                        </span>
                        <span class="text-[10px] font-bold bg-gold-500/20 text-gold-400 px-1.5 py-0.5 rounded"><i class="fa-solid fa-lock text-[9px] mr-0.5"></i>PDF</span>
                    </a>
                    <?php endif; ?>
                    <?php if ($isAdmin): ?>
                    <a href="settings.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-amber-600/15 text-amber-500 shrink-0"><i class="fa-solid fa-sliders text-xs"></i></span>
                        <span>Settings</span>
                    </a>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($canClinic || $canPos): ?>
                    <div class="px-3 pt-2 pb-1 text-[10px] font-bold tracking-wider text-gold-400 uppercase">Clinic OS &amp; POS</div>
                    <?php if ($canPos): ?>
                    <a href="clinic_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-gold-500/15 text-gold-400 shrink-0"><i class="fa-solid fa-hospital-user text-xs"></i></span>
                        <span>Clinic Live Dashboard</span>
                    </a>
                    <?php endif; ?>
                    <?php if ($canClinic): ?>
                    <a href="clinic_clients.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-sky-500/15 text-sky-400 shrink-0"><i class="fa-solid fa-address-book text-xs"></i></span>
                        <span>Clients &amp; Before/After</span>
                    </a>
                    <a href="clinic_appointments.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="flex items-center gap-3">
                            <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-violet-500/15 text-violet-400 shrink-0"><i class="fa-solid fa-calendar-days text-xs"></i></span>
                            <span>Appointments</span>
                        </span>
                        <?php if ($todayClinicApptsCount > 0): ?><span class="bg-violet-500 text-white text-xs px-2 py-0.5 rounded-full font-bold"><?= $todayClinicApptsCount ?></span><?php endif; ?>
                    </a>
                    <?php endif; ?>
                    <?php if ($canPos): ?>
                    <a href="clinic_pos.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-emerald-500/15 text-emerald-400 shrink-0"><i class="fa-solid fa-cash-register text-xs"></i></span>
                        <span>POS &amp; Billing</span>
                    </a>
                    <a href="clinic_inventory.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="flex items-center gap-3">
                            <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-orange-500/15 text-orange-400 shrink-0"><i class="fa-solid fa-boxes-stacked text-xs"></i></span>
                            <span>Inventory &amp; Doctors</span>
                        </span>
                        <?php if ($lowStockCount > 0): ?><span class="bg-rose-500 text-white text-xs px-2 py-0.5 rounded-full font-bold"><?= $lowStockCount ?></span><?php endif; ?>
                    </a>
                    <a href="clinic_reports.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-amber-500/15 text-amber-400 shrink-0"><i class="fa-solid fa-chart-line text-xs"></i></span>
                        <span>Sales &amp; Therapist Reports</span>
                    </a>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($canCrm): ?>
                <a href="crm.php" class="flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium text-cyan-300 bg-cyan-500/10 hover:bg-cyan-500/20">
                    <span class="flex items-center gap-3">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-cyan-500/20 text-cyan-400 shrink-0"><i class="fa-solid fa-funnel-dollar text-xs"></i></span>
                        <span>Lead CRM &amp; Meta</span>
                    </span>
                    <?php if ($newCrmLeadsCount > 0): ?><span class="bg-cyan-500 text-slate-950 text-xs px-2 py-0.5 rounded-full font-bold"><?= $newCrmLeadsCount ?></span><?php endif; ?>
                </a>
                <?php endif; ?>
                <a href="employee_portal.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-gold-400 bg-gold-500/10">
                    <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-gold-500/20 text-gold-400 shrink-0"><i class="fa-solid fa-id-badge text-xs"></i></span>
                    <span>My Staff Portal</span>
                </a>
                <?php if (!$isManager): ?>
                <a href="manual_punches.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800">
                    <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-amber-500/15 text-amber-400 shrink-0"><i class="fa-solid fa-fingerprint text-xs"></i></span>
                    <span>Manual In/Out</span>
                </a>
                <?php endif; ?>
                <button onclick="toggleTheme()" class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-slate-300 hover:bg-slate-800 mt-2">
                    <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-slate-800 text-slate-300 shrink-0"><i class="fa-solid fa-circle-half-stroke text-xs"></i></span>
                    <span>Switch Dark / Light Theme</span>
                </button>
                <a href="logout.php" class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium text-rose-400 hover:bg-rose-500/10 mt-3">
                    <span class="w-7 h-7 rounded-lg flex items-center justify-center bg-rose-500/15 text-rose-400 shrink-0"><i class="fa-solid fa-right-from-bracket text-xs"></i></span>
                    <span>Sign Out</span>
                </a>
            </nav>
        </div>
    </div>

    <!-- Main Scrollable Body Area -->
    <main class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
