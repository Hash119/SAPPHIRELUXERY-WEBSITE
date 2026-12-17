<?php
/**
 * Sapphire Luxury Aesthetics - Main Menu Workspace Launcher
 * Cleanly separates the system into two role-aware modules:
 *   1) HR, Attendance & Payroll
 *   2) Clinic POS, Clients, Appointments, Inventory & Sales Reports
 * Each logged-in user sees ONLY the workspaces and tools they are authorized to access.
 */
require_once __DIR__ . '/config/auth.php';
require_login();

$user = current_user();
$userName = $user['calling_name'] ?: ($user['name'] ?? 'Staff');
$isAdmin = ($user['role'] ?? '') === 'admin';
$isManager = in_array($user['role'] ?? '', ['admin', 'manager', 'supervisor'], true);
$canPayroll = can_access_payroll($user);
$canCrm = can_access_crm($user);
$canClinic = can_access_clinic($user);
$canPos = can_access_pos($user);
$loggedInDoctor = get_logged_in_doctor($user);

$hasPosWorkspace = ($canClinic || $canPos || $canCrm);

// Fetch lightweight live summary badges for what this user can see
$today = date('Y-m-d');
$pendingLeaves = 0;
$pendingPunches = 0;
$todayPresent = 0;
$todaySales = 0.0;
$todayAppts = 0;
$lowStockCount = 0;
$newLeads = 0;

if (isset($pdo)) {
    if ($isManager) {
        try {
            $pendingLeaves = (int)$pdo->query("SELECT COUNT(*) FROM leaves WHERE status = 'Pending'")->fetchColumn();
            $pendingPunches = (int)$pdo->query("SELECT COUNT(*) FROM manual_punches WHERE status = 'Pending'")->fetchColumn();
            $stAtt = $pdo->prepare("SELECT COUNT(DISTINCT employee_id) FROM attendance WHERE date = ? AND status IN ('Present','Late','Half Day')");
            $stAtt->execute([$today]);
            $todayPresent = (int)$stAtt->fetchColumn();
        } catch (Exception $e) {}
    }
    if ($canPos) {
        try {
            $stS = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM clinic_invoices WHERE invoice_date = ? AND status = 'Paid'");
            $stS->execute([$today]);
            $todaySales = (float)$stS->fetchColumn();
            $lowStockCount = clinic_low_stock_count($pdo);
        } catch (Exception $e) {}
    }
    if ($canClinic) {
        try {
            $stA = $pdo->prepare("SELECT COUNT(*) FROM clinic_appointments WHERE appointment_date = ? AND status IN ('Scheduled','Rescheduled','In Progress')");
            $stA->execute([$today]);
            $todayAppts = (int)$stA->fetchColumn();
        } catch (Exception $e) {}
    }
    if ($canCrm) {
        try {
            $newLeads = (int)$pdo->query("SELECT COUNT(*) FROM crm_leads WHERE stage = 'New Inquiry'")->fetchColumn();
        } catch (Exception $e) {}
    }
}

$pageTitle = 'Main Menu — Sapphire Portal';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<div class="max-w-7xl mx-auto space-y-6">

    <!-- Welcome Hero Banner -->
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-slate-900 to-[#102B3B] border border-gold-500/30 p-6 sm:p-8 shadow-2xl">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-5 relative z-10">
            <div class="flex items-center gap-4">
                <img src="assets/logo.jpg" alt="Sapphire" onerror="this.src='../Photos/Logo.jpg'"
                     class="w-16 h-16 rounded-2xl border-2 border-gold-500/70 object-cover shadow-lg shadow-gold-500/20 shrink-0">
                <div>
                    <div class="inline-flex items-center gap-2 px-2.5 py-0.5 rounded-full bg-gold-500/15 border border-gold-500/30 text-gold-400 text-[10px] font-bold uppercase tracking-widest mb-1.5">
                        <span>Sapphire Cosmetic &amp; Medical Wellness</span>
                    </div>
                    <h2 class="text-2xl sm:text-3xl font-serif font-bold text-white">
                        Welcome back, <span class="gold-gradient"><?= htmlspecialchars($userName) ?></span>
                    </h2>
                    <p class="text-xs sm:text-sm text-slate-400 mt-1">
                        Choose a workspace below to get started · <?= date('l, F j, Y') ?>
                        <?php if ($loggedInDoctor): ?> · <strong class="text-sky-400"><?= htmlspecialchars($loggedInDoctor['name']) ?></strong><?php endif; ?>
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <?php if ($canPos): ?>
                    <a href="clinic_pos.php" class="px-5 py-3 rounded-xl bg-gradient-to-r from-sky-500 to-cyan-500 hover:from-sky-600 hover:to-cyan-600 text-slate-950 font-bold text-xs uppercase tracking-wider shadow-lg shadow-sky-500/25 flex items-center gap-2 transition-all">
                        <i class="fa-solid fa-cash-register text-sm"></i>
                        <span>Open POS Terminal</span>
                    </a>
                <?php endif; ?>
                <?php if ($canClinic): ?>
                    <a href="clinic_appointments.php" class="px-4 py-3 rounded-xl bg-slate-800/90 hover:bg-slate-700 text-white font-semibold text-xs border border-slate-700 flex items-center gap-2 transition-all">
                        <i class="fa-solid fa-calendar-plus text-violet-400"></i>
                        <span>Appointments</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TWO-CATEGORY MAIN WORKSPACE CARDS -->
    <div class="grid grid-cols-1 <?= $hasPosWorkspace ? 'lg:grid-cols-2' : '' ?> gap-6">

        <!-- =============================================================== -->
        <!-- CATEGORY 1: HR, IN/OUT ATTENDANCE & PAYROLL WORKSPACE           -->
        <!-- =============================================================== -->
        <div class="rounded-3xl bg-slate-900/90 border border-slate-800 hover:border-gold-500/40 p-6 shadow-xl flex flex-col justify-between space-y-6 transition-all">
            <div class="space-y-5">
                <!-- Category Header -->
                <div class="flex items-start justify-between gap-4 pb-4 border-b border-slate-800">
                    <div class="flex items-center gap-3.5">
                        <div class="w-13 h-13 p-3.5 rounded-2xl bg-gradient-to-br from-blue-500/25 to-indigo-500/20 border border-blue-500/35 text-blue-400 flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-users-gear text-2xl"></i>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-[0.2em] text-blue-400">Module 01</span>
                            <h3 class="text-xl font-serif font-bold text-white">HR, In/Out &amp; Payroll</h3>
                            <p class="text-xs text-slate-400 mt-0.5">
                                <?= $isManager ? 'Attendance, Manual In/Out, Staff, Leave Approvals & Salary Slips' : 'My Attendance, Leave Requests & Manual In/Out Punches' ?>
                            </p>
                        </div>
                    </div>
                    <a href="<?= $isManager ? 'dashboard.php' : 'employee_portal.php' ?>"
                       class="px-3.5 py-2 rounded-xl bg-blue-500/15 hover:bg-blue-500 text-blue-300 hover:text-white text-xs font-bold border border-blue-500/30 transition-all shrink-0">
                        Open HR →
                    </a>
                </div>

                <!-- Live HR Quick Stats (for Managers) -->
                <?php if ($isManager): ?>
                <div class="grid grid-cols-3 gap-2.5 text-center">
                    <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800">
                        <div class="text-lg font-bold text-emerald-400"><?= $todayPresent ?></div>
                        <div class="text-[10px] uppercase tracking-wider text-slate-400 mt-0.5">Present Today</div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-950/70 border <?= $pendingLeaves > 0 ? 'border-rose-500/40' : 'border-slate-800' ?>">
                        <div class="text-lg font-bold <?= $pendingLeaves > 0 ? 'text-rose-400' : 'text-slate-200' ?>"><?= $pendingLeaves ?></div>
                        <div class="text-[10px] uppercase tracking-wider text-slate-400 mt-0.5">Pending Leaves</div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-950/70 border <?= $pendingPunches > 0 ? 'border-amber-500/40' : 'border-slate-800' ?>">
                        <div class="text-lg font-bold <?= $pendingPunches > 0 ? 'text-amber-400' : 'text-slate-200' ?>"><?= $pendingPunches ?></div>
                        <div class="text-[10px] uppercase tracking-wider text-slate-400 mt-0.5">Manual In/Out</div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- HR Module Action Tiles (Role-Filtered) -->
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                    <?php if ($isManager): ?>
                        <a href="dashboard.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-blue-500/40 transition-all group">
                            <i class="fa-solid fa-chart-pie text-blue-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-blue-300">HR Dashboard</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Daily overview</div>
                        </a>
                        <a href="attendance.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-emerald-500/40 transition-all group">
                            <i class="fa-solid fa-calendar-check text-emerald-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-emerald-300">Daily Attendance</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">In / Out logs</div>
                        </a>
                        <a href="manual_punches.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-amber-500/40 transition-all group relative">
                            <?php if ($pendingPunches > 0): ?><span class="absolute top-2.5 right-2.5 px-1.5 py-0.5 rounded-full bg-amber-500 text-slate-950 text-[9px] font-bold"><?= $pendingPunches ?></span><?php endif; ?>
                            <i class="fa-solid fa-fingerprint text-amber-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-amber-300">Manual In / Out</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Punch requests</div>
                        </a>
                        <a href="leaves.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-purple-500/40 transition-all group relative">
                            <?php if ($pendingLeaves > 0): ?><span class="absolute top-2.5 right-2.5 px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[9px] font-bold"><?= $pendingLeaves ?></span><?php endif; ?>
                            <i class="fa-solid fa-calendar-minus text-purple-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-purple-300">Leave Approvals</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Approve / reject</div>
                        </a>
                        <a href="employees.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-pink-500/40 transition-all group">
                            <i class="fa-solid fa-users text-pink-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-pink-300">Staff &amp; Access</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Roles &amp; rules</div>
                        </a>
                        <a href="upload_attendance.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-teal-500/40 transition-all group">
                            <i class="fa-solid fa-file-excel text-teal-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-teal-300">USB Machine Excel</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Sync punches</div>
                        </a>
                        <a href="reports.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-indigo-500/40 transition-all group">
                            <i class="fa-solid fa-file-invoice text-indigo-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-indigo-300">HR Timesheets</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Attendance reports</div>
                        </a>
                        <?php if ($canPayroll): ?>
                        <a href="payroll.php" class="p-3.5 rounded-2xl bg-emerald-500/10 hover:bg-emerald-500/20 border border-emerald-500/30 transition-all group">
                            <i class="fa-solid fa-money-check-dollar text-emerald-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-emerald-300">Payroll &amp; Slips</div>
                            <div class="text-[10px] text-emerald-400/75 mt-0.5"><i class="fa-solid fa-lock mr-0.5"></i>Vault PDF</div>
                        </a>
                        <?php endif; ?>
                        <?php if ($isAdmin): ?>
                        <a href="settings.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-gold-500/40 transition-all group">
                            <i class="fa-solid fa-sliders text-amber-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-amber-300">Shifts &amp; Settings</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">System config</div>
                        </a>
                        <?php endif; ?>
                    <?php endif; ?>

                    <!-- Always available: Employee Self-Service -->
                    <a href="employee_portal.php" class="p-3.5 rounded-2xl bg-gold-500/10 hover:bg-gold-500/20 border border-gold-500/30 transition-all group">
                        <i class="fa-solid fa-id-badge text-gold-400 text-base mb-2 block"></i>
                        <div class="text-xs font-bold text-gold-300">My Portal &amp; Leaves</div>
                        <div class="text-[10px] text-gold-400/75 mt-0.5">Apply leave &amp; logs</div>
                    </a>
                    <?php if (!$isManager): ?>
                    <a href="manual_punches.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-amber-500/40 transition-all group">
                        <i class="fa-solid fa-fingerprint text-amber-400 text-base mb-2 block"></i>
                        <div class="text-xs font-bold text-white group-hover:text-amber-300">Manual In / Out</div>
                        <div class="text-[10px] text-slate-500 mt-0.5">Submit punch</div>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- =============================================================== -->
        <!-- CATEGORY 2: CLINIC POS, CLIENTS, APPOINTMENTS & INVENTORY       -->
        <!-- (Shown ONLY to Authorized Clinic / POS / Doctor / CRM users!)   -->
        <!-- =============================================================== -->
        <?php if ($hasPosWorkspace): ?>
        <div class="rounded-3xl bg-slate-900/90 border border-sky-500/30 hover:border-sky-400/50 p-6 shadow-xl flex flex-col justify-between space-y-6 transition-all">
            <div class="space-y-5">
                <!-- Category Header -->
                <div class="flex items-start justify-between gap-4 pb-4 border-b border-slate-800">
                    <div class="flex items-center gap-3.5">
                        <div class="w-13 h-13 p-3.5 rounded-2xl bg-gradient-to-br from-sky-500/25 to-emerald-500/20 border border-sky-500/35 text-sky-400 flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-cash-register text-2xl"></i>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-[0.2em] text-sky-400">Module 02</span>
                            <h3 class="text-xl font-serif font-bold text-white">Clinic POS &amp; Operations</h3>
                            <p class="text-xs text-slate-400 mt-0.5">Clients, Before/After Photos, Appointments, POS Billing, Inventory &amp; Sales</p>
                        </div>
                    </div>
                    <a href="<?= $canPos ? 'clinic_dashboard.php' : ($canClinic ? 'clinic_appointments.php' : 'crm.php') ?>"
                       class="px-3.5 py-2 rounded-xl bg-sky-500/15 hover:bg-sky-500 text-sky-300 hover:text-slate-950 text-xs font-bold border border-sky-500/30 transition-all shrink-0">
                        Open POS →
                    </a>
                </div>

                <!-- Live Clinic POS Quick Stats -->
                <div class="grid grid-cols-3 gap-2.5 text-center">
                    <?php if ($canPos): ?>
                    <div class="p-3 rounded-xl bg-slate-950/70 border border-emerald-500/30">
                        <div class="text-sm sm:text-base font-bold font-mono text-emerald-400">Rs <?= number_format($todaySales, 0) ?></div>
                        <div class="text-[10px] uppercase tracking-wider text-slate-400 mt-0.5">Today Sales</div>
                    </div>
                    <?php endif; ?>
                    <?php if ($canClinic): ?>
                    <div class="p-3 rounded-xl bg-slate-950/70 border border-violet-500/30">
                        <div class="text-lg font-bold text-violet-300"><?= $todayAppts ?></div>
                        <div class="text-[10px] uppercase tracking-wider text-slate-400 mt-0.5">Today Appts</div>
                    </div>
                    <?php endif; ?>
                    <?php if ($canPos): ?>
                    <div class="p-3 rounded-xl bg-slate-950/70 border <?= $lowStockCount > 0 ? 'border-rose-500/40' : 'border-slate-800' ?>">
                        <div class="text-lg font-bold <?= $lowStockCount > 0 ? 'text-rose-400' : 'text-emerald-400' ?>"><?= $lowStockCount ?></div>
                        <div class="text-[10px] uppercase tracking-wider text-slate-400 mt-0.5">Reorder Alerts</div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Clinic POS & Operations Tiles (Strictly Permission-Filtered) -->
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                    <?php if ($canPos): ?>
                        <a href="clinic_dashboard.php" class="p-3.5 rounded-2xl bg-sky-500/10 hover:bg-sky-500/20 border border-sky-500/30 transition-all group">
                            <i class="fa-solid fa-hospital-user text-sky-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-sky-300">POS Dashboard</div>
                            <div class="text-[10px] text-sky-400/75 mt-0.5">Sales &amp; charts</div>
                        </a>
                        <a href="clinic_pos.php" class="p-3.5 rounded-2xl bg-emerald-500/10 hover:bg-emerald-500/20 border border-emerald-500/30 transition-all group">
                            <i class="fa-solid fa-cash-register text-emerald-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-emerald-300">POS Billing</div>
                            <div class="text-[10px] text-emerald-400/75 mt-0.5">Cash / Card / Bank</div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canClinic): ?>
                        <a href="clinic_clients.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-sky-500/40 transition-all group">
                            <i class="fa-solid fa-address-book text-sky-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-sky-300">Clients &amp; Photos</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Before / After EMR</div>
                        </a>
                        <a href="clinic_appointments.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-violet-500/40 transition-all group relative">
                            <?php if ($todayAppts > 0): ?><span class="absolute top-2.5 right-2.5 px-1.5 py-0.5 rounded-full bg-violet-500 text-white text-[9px] font-bold"><?= $todayAppts ?></span><?php endif; ?>
                            <i class="fa-solid fa-calendar-days text-violet-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-violet-300">Appointments</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Book &amp; reschedule</div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canPos): ?>
                        <a href="clinic_inventory.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-orange-500/40 transition-all group relative">
                            <?php if ($lowStockCount > 0): ?><span class="absolute top-2.5 right-2.5 px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[9px] font-bold"><?= $lowStockCount ?></span><?php endif; ?>
                            <i class="fa-solid fa-boxes-stacked text-orange-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-orange-300">Inventory &amp; Doctors</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Stock &amp; fees</div>
                        </a>
                        <a href="clinic_reports.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-amber-500/40 transition-all group">
                            <i class="fa-solid fa-chart-line text-amber-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-amber-300">Sales Reports</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Therapist &amp; category</div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canCrm): ?>
                        <a href="crm.php" class="p-3.5 rounded-2xl bg-slate-950/60 hover:bg-slate-800/80 border border-slate-800 hover:border-cyan-500/40 transition-all group relative">
                            <?php if ($newLeads > 0): ?><span class="absolute top-2.5 right-2.5 px-1.5 py-0.5 rounded-full bg-cyan-500 text-slate-950 text-[9px] font-bold"><?= $newLeads ?></span><?php endif; ?>
                            <i class="fa-solid fa-funnel-dollar text-cyan-400 text-base mb-2 block"></i>
                            <div class="text-xs font-bold text-white group-hover:text-cyan-300">Lead CRM &amp; Meta</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">6-stage pipeline</div>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
