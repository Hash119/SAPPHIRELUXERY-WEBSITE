<?php
/**
 * Sapphire Luxury Aesthetics - Treatment Appointments & Rescheduling System
 * Accessible by Authorized Clinic Staff & Linked Doctors.
 */
require_once __DIR__ . '/config/auth.php';
require_clinic_access();

$user = current_user();
$userName = $user['calling_name'] ?: ($user['name'] ?? 'Staff');
$loggedInDoctor = get_logged_in_doctor($user);
$canPos = can_access_pos($user);

$message = '';
$error = '';

// Load master dropdown data
$clients   = $pdo->query("SELECT id, client_code, full_name, phone, age, gender FROM clinic_clients ORDER BY full_name ASC")->fetchAll();
$services  = $pdo->query("SELECT * FROM clinic_services WHERE status = 'active' ORDER BY category, name")->fetchAll();
$doctors   = $pdo->query("SELECT * FROM clinic_doctors WHERE status = 'active' ORDER BY name")->fetchAll();
$staffList = $pdo->query("SELECT id, name, calling_name, designation FROM employees WHERE status = 'active' ORDER BY calling_name, name")->fetchAll();

// Map lookups
$docMap = [];
foreach ($doctors as $d) $docMap[(int)$d['id']] = $d['name'];
$staffMap = [];
foreach ($staffList as $s) $staffMap[(int)$s['id']] = ($s['calling_name'] ?: $s['name']);
$srvMap = [];
foreach ($services as $s) $srvMap[(int)$s['id']] = $s;

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_appointment') {
        $clientId = (int)($_POST['client_id'] ?? 0);

        // Support inline quick-register client if requested
        if ($clientId === -1) {
            $qName   = trim($_POST['quick_name'] ?? '');
            $qPhone  = trim($_POST['quick_phone'] ?? '');
            $qAge    = (int)($_POST['quick_age'] ?? 0);
            $qGender = in_array($_POST['quick_gender'] ?? '', ['Male', 'Female'], true) ? $_POST['quick_gender'] : '';
            if ($qName === '' || $qPhone === '' || $qAge <= 0 || $qGender === '') {
                $error = 'For Quick Client Registration, Name, Phone, Age, and Gender are mandatory.';
            } else {
                $cCode = clinic_next_client_code($pdo);
                $insC = $pdo->prepare("INSERT INTO clinic_clients (client_code, full_name, phone, age, gender, registered_by_id, registered_by_name) VALUES (?,?,?,?,?,?,?)");
                $insC->execute([$cCode, $qName, $qPhone, $qAge, $qGender, (int)$user['id'], $userName]);
                $clientId = (int)$pdo->lastInsertId();
            }
        }

        if ($error === '') {
            $serviceId = (int)($_POST['service_id'] ?? 0);
            $customTreatment = trim($_POST['custom_treatment'] ?? '');
            $treatmentName = $customTreatment !== '' ? $customTreatment : ($srvMap[$serviceId]['name'] ?? '');
            $treatmentCat  = trim($_POST['treatment_category'] ?? '') ?: ($srvMap[$serviceId]['category'] ?? 'Facial');
            $doctorId      = (int)($_POST['doctor_id'] ?? 0) ?: null;
            $doctorName    = $doctorId ? ($docMap[$doctorId] ?? '') : '';

            $primaryTherapistId   = (int)($_POST['primary_therapist_id'] ?? 0) ?: null;
            $primaryTherapistName = $primaryTherapistId ? ($staffMap[$primaryTherapistId] ?? '') : '';

            // Additional nurses/therapists (optional array)
            $extraIds = $_POST['extra_therapist_ids'] ?? [];
            $additional = [];
            if (is_array($extraIds)) {
                foreach ($extraIds as $eid) {
                    $eid = (int)$eid;
                    if ($eid > 0 && $eid !== (int)$primaryTherapistId && isset($staffMap[$eid])) {
                        $additional[] = ['id' => $eid, 'name' => $staffMap[$eid]];
                    }
                }
            }

            $aptDate = trim($_POST['appointment_date'] ?? '');
            $aptTime = trim($_POST['appointment_time'] ?? '');
            $notes   = trim($_POST['clinical_notes'] ?? '');

            if ($clientId <= 0 || $treatmentName === '' || $aptDate === '' || $aptTime === '') {
                $error = 'Client, Treatment, Appointment Date, and Appointment Time are required.';
            } else {
                try {
                    $aptCode = clinic_next_appointment_code($pdo);
                    $placedAt = date('Y-m-d H:i:s'); // System date & time!
                    $ins = $pdo->prepare("
                        INSERT INTO clinic_appointments
                        (appointment_code, client_id, service_id, treatment_name, treatment_category,
                         handled_by_id, handled_by_name, doctor_id, doctor_name,
                         primary_therapist_id, primary_therapist_name, additional_therapists_json,
                         appointment_date, appointment_time, placed_at, status, original_date, original_time, clinical_notes)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Scheduled',?,?,?)
                    ");
                    $ins->execute([
                        $aptCode, $clientId, $serviceId ?: null, $treatmentName, $treatmentCat,
                        (int)$user['id'], $userName, $doctorId, $doctorName,
                        $primaryTherapistId, $primaryTherapistName, json_encode($additional),
                        $aptDate, $aptTime, $placedAt, $aptDate, $aptTime, $notes
                    ]);
                    $newAptId = (int)$pdo->lastInsertId();

                    $staffSummary = clinic_format_therapists($primaryTherapistName, json_encode($additional));
                    $pdo->prepare("INSERT INTO clinic_appointment_logs (appointment_id, action_type, new_details, changed_by_name) VALUES (?,?,?,?)")
                        ->execute([$newAptId, 'Created', "Date: {$aptDate} {$aptTime} | Dr: {$doctorName} | Nurse/Therapist: {$staffSummary}", $userName]);

                    header("Location: clinic_appointments.php?msg=" . urlencode("Appointment {$aptCode} placed for {$aptDate} (Handled by {$userName})."));
                    exit;
                } catch (Exception $e) {
                    $error = 'Failed to place appointment: ' . $e->getMessage();
                }
            }
        }
    } elseif ($action === 'reschedule_appointment') {
        $aptId   = (int)($_POST['appointment_id'] ?? 0);
        $newDate = trim($_POST['appointment_date'] ?? '');
        $newTime = trim($_POST['appointment_time'] ?? '');
        $doctorId = (int)($_POST['doctor_id'] ?? 0) ?: null;
        $doctorName = $doctorId ? ($docMap[$doctorId] ?? '') : '';
        $primaryTherapistId = (int)($_POST['primary_therapist_id'] ?? 0) ?: null;
        $primaryTherapistName = $primaryTherapistId ? ($staffMap[$primaryTherapistId] ?? '') : '';
        $extraIds = $_POST['extra_therapist_ids'] ?? [];
        $additional = [];
        if (is_array($extraIds)) {
            foreach ($extraIds as $eid) {
                $eid = (int)$eid;
                if ($eid > 0 && $eid !== (int)$primaryTherapistId && isset($staffMap[$eid])) {
                    $additional[] = ['id' => $eid, 'name' => $staffMap[$eid]];
                }
            }
        }
        $reason = trim($_POST['reschedule_reason'] ?? '');
        $notes  = trim($_POST['clinical_notes'] ?? '');

        $curSt = $pdo->prepare("SELECT * FROM clinic_appointments WHERE id = ?");
        $curSt->execute([$aptId]);
        $cur = $curSt->fetch();

        if (!$cur || $newDate === '' || $newTime === '') {
            $error = 'Invalid appointment or missing new date/time.';
        } else {
            $origDate = $cur['original_date'] ?: $cur['appointment_date'];
            $origTime = $cur['original_time'] ?: $cur['appointment_time'];
            $dateChanged = ($newDate !== $cur['appointment_date'] || substr($newTime, 0, 5) !== substr($cur['appointment_time'], 0, 5));
            $isRescheduled = 1;
            $resCount = (int)$cur['reschedule_count'] + 1;
            $newStatus = 'Rescheduled';

            $upd = $pdo->prepare("
                UPDATE clinic_appointments
                SET appointment_date = ?, appointment_time = ?,
                    doctor_id = ?, doctor_name = ?,
                    primary_therapist_id = ?, primary_therapist_name = ?,
                    additional_therapists_json = ?,
                    status = ?, is_rescheduled = ?, reschedule_count = ?,
                    original_date = ?, original_time = ?,
                    reschedule_reason = ?, rescheduled_at = NOW(), rescheduled_by = ?,
                    clinical_notes = ?
                WHERE id = ?
            ");
            $upd->execute([
                $newDate, $newTime,
                $doctorId, $doctorName,
                $primaryTherapistId, $primaryTherapistName,
                json_encode($additional),
                $newStatus, $isRescheduled, $resCount,
                $origDate, $origTime,
                $reason, $userName, $notes, $aptId
            ]);

            $oldStaff = clinic_format_therapists($cur['primary_therapist_name'], $cur['additional_therapists_json']);
            $newStaff = clinic_format_therapists($primaryTherapistName, json_encode($additional));
            $oldDesc = "Date: {$cur['appointment_date']} {$cur['appointment_time']} | Dr: {$cur['doctor_name']} | Staff: {$oldStaff}";
            $newDesc = "Date: {$newDate} {$newTime} | Dr: {$doctorName} | Staff: {$newStaff}";
            $pdo->prepare("INSERT INTO clinic_appointment_logs (appointment_id, action_type, old_details, new_details, reason, changed_by_name) VALUES (?,?,?,?,?,?)")
                ->execute([$aptId, $dateChanged ? 'Rescheduled' : 'Staff Changed / Rescheduled', $oldDesc, $newDesc, $reason, $userName]);

            header("Location: clinic_appointments.php?msg=" . urlencode("Appointment {$cur['appointment_code']} rescheduled & updated cleanly!"));
            exit;
        }
    } elseif ($action === 'update_status') {
        $aptId = (int)($_POST['appointment_id'] ?? 0);
        $newStatus = $_POST['new_status'] ?? '';
        if ($aptId > 0 && in_array($newStatus, ['Scheduled', 'Rescheduled', 'In Progress', 'Completed', 'Cancelled', 'No Show'], true)) {
            $curSt = $pdo->prepare("SELECT * FROM clinic_appointments WHERE id = ?");
            $curSt->execute([$aptId]);
            $cur = $curSt->fetch();
            if ($cur) {
                $pdo->prepare("UPDATE clinic_appointments SET status = ? WHERE id = ?")->execute([$newStatus, $aptId]);
                $pdo->prepare("INSERT INTO clinic_appointment_logs (appointment_id, action_type, old_details, new_details, changed_by_name) VALUES (?,?,?,?,?)")
                    ->execute([$aptId, 'Status Updated', $cur['status'], $newStatus, $userName]);

                // When marked Completed, auto-log to Client Treatment Journey if not already logged
                if ($newStatus === 'Completed') {
                    $chk = $pdo->prepare("SELECT COUNT(*) FROM clinic_client_treatments WHERE appointment_id = ?");
                    $chk->execute([$aptId]);
                    if ((int)$chk->fetchColumn() === 0) {
                        $tNames = clinic_format_therapists($cur['primary_therapist_name'], $cur['additional_therapists_json']);
                        $pdo->prepare("INSERT INTO clinic_client_treatments (client_id, appointment_id, treatment_date, treatment_name, treatment_category, doctor_id, doctor_name, therapist_names, session_no, clinical_notes, created_by_name) VALUES (?,?,?,?,?,?,?,?,1,?,?)")
                            ->execute([$cur['client_id'], $aptId, $cur['appointment_date'], $cur['treatment_name'], $cur['treatment_category'], $cur['doctor_id'], $cur['doctor_name'], $tNames, $cur['clinical_notes'], $userName]);
                    }
                }
                header("Location: clinic_appointments.php?msg=" . urlencode("Appointment {$cur['appointment_code']} marked as {$newStatus}."));
                exit;
            }
        }
    }
}

if (!empty($_GET['msg'])) $message = $_GET['msg'];

// Filters
$viewMode = $_GET['view'] ?? 'upcoming'; // today | upcoming | rescheduled | all
$fromDate = trim($_GET['from_date'] ?? '');
$toDate   = trim($_GET['to_date'] ?? '');
$filterDoctor = (int)($_GET['doctor_id'] ?? ($loggedInDoctor && !isset($_GET['doctor_id']) ? (int)$loggedInDoctor['id'] : 0));
$filterStatus = trim($_GET['status'] ?? '');
$searchQ = trim($_GET['q'] ?? '');
$bookClientId = (int)($_GET['book_client_id'] ?? 0);

$where = ["1=1"];
$params = [];

if ($fromDate !== '' || $toDate !== '') {
    $viewMode = 'custom';
    if ($fromDate !== '') { $where[] = "a.appointment_date >= ?"; $params[] = $fromDate; }
    if ($toDate !== '')   { $where[] = "a.appointment_date <= ?"; $params[] = $toDate; }
} else {
    if ($viewMode === 'today') {
        $where[] = "a.appointment_date = ?";
        $params[] = date('Y-m-d');
    } elseif ($viewMode === 'upcoming') {
        $where[] = "a.appointment_date >= ?";
        $params[] = date('Y-m-d');
    } elseif ($viewMode === 'rescheduled') {
        $where[] = "a.is_rescheduled = 1";
    }
}
if ($filterDoctor > 0) {
    $where[] = "a.doctor_id = ?";
    $params[] = $filterDoctor;
}
if ($filterStatus !== '') {
    $where[] = "a.status = ?";
    $params[] = $filterStatus;
}
if ($searchQ !== '') {
    $where[] = "(c.full_name LIKE ? OR c.phone LIKE ? OR a.treatment_name LIKE ? OR a.appointment_code LIKE ? OR a.doctor_name LIKE ? OR a.primary_therapist_name LIKE ?)";
    $like = "%{$searchQ}%";
    array_push($params, $like, $like, $like, $like, $like, $like);
}

$sql = "SELECT a.*, c.full_name AS client_name, c.phone AS client_phone, c.client_code, c.gender AS client_gender, c.age AS client_age
        FROM clinic_appointments a
        JOIN clinic_clients c ON c.id = a.client_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY a.appointment_date ASC, a.appointment_time ASC
        LIMIT 250";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$appointments = $stmt->fetchAll();

// Fetch logs for visible appointments
$logsByApt = [];
if (!empty($appointments)) {
    $ids = array_map(fn($r) => (int)$r['id'], $appointments);
    $in = implode(',', $ids);
    $logRows = $pdo->query("SELECT * FROM clinic_appointment_logs WHERE appointment_id IN ({$in}) ORDER BY id DESC")->fetchAll();
    foreach ($logRows as $lr) {
        $logsByApt[(int)$lr['appointment_id']][] = $lr;
    }
}

// Summary KPIs
$todayStr = date('Y-m-d');
$kpiToday = (int)$pdo->query("SELECT COUNT(*) FROM clinic_appointments WHERE appointment_date = '{$todayStr}' AND status NOT IN ('Cancelled')")->fetchColumn();
$kpiRescheduled = (int)$pdo->query("SELECT COUNT(*) FROM clinic_appointments WHERE is_rescheduled = 1 AND status NOT IN ('Cancelled','Completed')")->fetchColumn();
$kpiCompletedToday = (int)$pdo->query("SELECT COUNT(*) FROM clinic_appointments WHERE appointment_date = '{$todayStr}' AND status = 'Completed'")->fetchColumn();

$pageTitle = 'Treatment Appointments & Rescheduling';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<div class="max-w-7xl mx-auto space-y-6">

    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-2xl font-serif font-bold text-white">Treatment Appointments Schedule</h2>
            <p class="text-xs text-slate-400 mt-0.5">
                Authorized Clinic &amp; Doctors View · Handled by: <strong class="text-gold-400"><?= htmlspecialchars($userName) ?></strong>
                <?php if ($loggedInDoctor): ?> · Logged in as <strong class="text-sky-400"><?= htmlspecialchars($loggedInDoctor['name']) ?></strong><?php endif; ?>
            </p>
        </div>
        <button type="button" onclick="openNewApptModal()" class="px-4 py-2.5 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold shadow-lg shadow-gold-500/20 flex items-center gap-2">
            <i class="fa-solid fa-calendar-plus"></i>
            <span>Place New Appointment</span>
        </button>
    </div>

    <?php if ($message): ?>
        <div class="p-3.5 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i><span><?= htmlspecialchars($message) ?></span>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="p-3.5 rounded-xl bg-rose-500/15 border border-rose-500/30 text-rose-300 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation"></i><span><?= htmlspecialchars($error) ?></span>
        </div>
    <?php endif; ?>

    <!-- KPI Row -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800 flex items-center justify-between">
            <div>
                <div class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">Today's Appointments</div>
                <div class="text-2xl font-bold text-white mt-1"><?= $kpiToday ?></div>
            </div>
            <div class="w-11 h-11 rounded-xl bg-violet-500/15 text-violet-400 flex items-center justify-center"><i class="fa-solid fa-calendar-day text-lg"></i></div>
        </div>
        <div class="p-4 rounded-2xl bg-slate-900/90 border border-amber-500/25 flex items-center justify-between">
            <div>
                <div class="text-[11px] uppercase tracking-wider text-amber-400 font-semibold">Active Rescheduled</div>
                <div class="text-2xl font-bold text-amber-300 mt-1"><?= $kpiRescheduled ?></div>
            </div>
            <div class="w-11 h-11 rounded-xl bg-amber-500/15 text-amber-400 flex items-center justify-center"><i class="fa-solid fa-clock-rotate-left text-lg"></i></div>
        </div>
        <div class="p-4 rounded-2xl bg-slate-900/90 border border-emerald-500/25 flex items-center justify-between">
            <div>
                <div class="text-[11px] uppercase tracking-wider text-emerald-400 font-semibold">Completed Today</div>
                <div class="text-2xl font-bold text-emerald-300 mt-1"><?= $kpiCompletedToday ?></div>
            </div>
            <div class="w-11 h-11 rounded-xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center"><i class="fa-solid fa-circle-check text-lg"></i></div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-4 space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            <a href="clinic_appointments.php?view=today<?= $filterDoctor ? '&doctor_id=' . $filterDoctor : '' ?>" class="px-3.5 py-1.5 rounded-full text-xs font-semibold <?= $viewMode === 'today' ? 'bg-gold-500 text-slate-950' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' ?>">Today</a>
            <a href="clinic_appointments.php?view=upcoming<?= $filterDoctor ? '&doctor_id=' . $filterDoctor : '' ?>" class="px-3.5 py-1.5 rounded-full text-xs font-semibold <?= $viewMode === 'upcoming' ? 'bg-gold-500 text-slate-950' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' ?>">Upcoming</a>
            <a href="clinic_appointments.php?view=rescheduled<?= $filterDoctor ? '&doctor_id=' . $filterDoctor : '' ?>" class="px-3.5 py-1.5 rounded-full text-xs font-semibold <?= $viewMode === 'rescheduled' ? 'bg-amber-500 text-slate-950' : 'bg-amber-500/15 text-amber-300 border border-amber-500/30 hover:bg-amber-500/25' ?>"><i class="fa-solid fa-clock-rotate-left mr-1"></i>Rescheduled Only</a>
            <a href="clinic_appointments.php?view=all<?= $filterDoctor ? '&doctor_id=' . $filterDoctor : '' ?>" class="px-3.5 py-1.5 rounded-full text-xs font-semibold <?= $viewMode === 'all' ? 'bg-gold-500 text-slate-950' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' ?>">All History</a>
            <?php if ($loggedInDoctor): ?>
                <a href="clinic_appointments.php?view=<?= htmlspecialchars($viewMode) ?>&doctor_id=<?= $filterDoctor === (int)$loggedInDoctor['id'] ? 0 : (int)$loggedInDoctor['id'] ?>"
                   class="ml-auto px-3.5 py-1.5 rounded-full text-xs font-bold <?= $filterDoctor === (int)$loggedInDoctor['id'] ? 'bg-sky-500 text-slate-950' : 'bg-sky-500/15 text-sky-300 border border-sky-500/30' ?>">
                    <i class="fa-solid fa-user-doctor mr-1"></i><?= $filterDoctor === (int)$loggedInDoctor['id'] ? 'Showing My Appointments (Click for All)' : 'Show My Appointments Only' ?>
                </a>
            <?php endif; ?>
        </div>

        <form method="GET" action="clinic_appointments.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 pt-2 border-t border-slate-800">
            <input type="text" name="q" value="<?= htmlspecialchars($searchQ) ?>" placeholder="Search client, treatment, staff..." class="lg:col-span-2 px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
            <select name="doctor_id" class="px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
                <option value="0">All Doctors</option>
                <?php foreach ($doctors as $d): ?>
                    <option value="<?= $d['id'] ?>" <?= $filterDoctor === (int)$d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="from_date" value="<?= htmlspecialchars($fromDate) ?>" class="px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white" title="From Date">
            <input type="date" name="to_date" value="<?= htmlspecialchars($toDate) ?>" class="px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white" title="To Date">
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold border border-slate-700">Apply Filter</button>
        </form>
    </div>

    <!-- Appointments Table -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-800 bg-slate-950/50 text-[11px] uppercase tracking-wider text-slate-400">
                        <th class="py-3.5 px-4">Appointment Date &amp; Time</th>
                        <th class="py-3.5 px-4">Client &amp; Treatment</th>
                        <th class="py-3.5 px-4">Doctor &amp; Nurse/Therapist(s)</th>
                        <th class="py-3.5 px-4">Handled By &amp; Placed Date</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70 text-xs">
                    <?php if (empty($appointments)): ?>
                        <tr><td colspan="6" class="py-12 text-center text-slate-500">No appointments match your current filter. Click <strong>Place New Appointment</strong> above to schedule one.</td></tr>
                    <?php else: ?>
                        <?php foreach ($appointments as $ap):
                            $therapistsText = clinic_format_therapists($ap['primary_therapist_name'], $ap['additional_therapists_json']);
                            $statusBadge = match($ap['status']) {
                                'Rescheduled' => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
                                'Completed'   => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
                                'In Progress' => 'bg-sky-500/20 text-sky-300 border-sky-500/40',
                                'Cancelled', 'No Show' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
                                default       => 'bg-violet-500/20 text-violet-300 border-violet-500/40',
                            };
                            $aptLogs = $logsByApt[(int)$ap['id']] ?? [];
                        ?>
                        <tr class="hover:bg-slate-800/35 transition-colors <?= $ap['is_rescheduled'] ? 'bg-amber-500/[0.03]' : '' ?>">
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="font-bold text-white text-sm"><?= htmlspecialchars($ap['appointment_date']) ?></div>
                                <div class="text-gold-400 font-semibold"><?= format_time_12h($ap['appointment_time']) ?></div>
                                <div class="text-[10px] font-mono text-slate-500 mt-0.5"><?= htmlspecialchars($ap['appointment_code']) ?></div>
                                <?php if ($ap['is_rescheduled']): ?>
                                    <div class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/30 text-[10px] font-bold">
                                        <i class="fa-solid fa-clock-rotate-left"></i>
                                        <span>Rescheduled #<?= (int)$ap['reschedule_count'] ?></span>
                                    </div>
                                    <?php if ($ap['original_date']): ?>
                                        <div class="text-[10px] text-slate-500 mt-0.5">Orig: <?= htmlspecialchars($ap['original_date']) ?> <?= format_time_12h($ap['original_time']) ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4">
                                <a href="clinic_clients.php?client_id=<?= $ap['client_id'] ?>" class="font-bold text-white hover:text-gold-400 text-sm block">
                                    <?= htmlspecialchars($ap['client_name']) ?>
                                </a>
                                <div class="text-[11px] text-slate-400"><?= htmlspecialchars($ap['client_phone']) ?> · <?= htmlspecialchars($ap['client_gender']) ?>, <?= (int)$ap['client_age'] ?>y</div>
                                <div class="mt-1 inline-flex items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded bg-sky-500/15 text-sky-300 font-semibold"><?= htmlspecialchars($ap['treatment_name']) ?></span>
                                    <span class="text-[10px] text-slate-500"><?= htmlspecialchars($ap['treatment_category']) ?></span>
                                </div>
                                <?php if ($ap['reschedule_reason']): ?>
                                    <div class="text-[10px] text-amber-300/90 mt-1"><i class="fa-solid fa-comment-dots mr-1"></i>Reason: <?= htmlspecialchars($ap['reschedule_reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="text-white font-semibold"><i class="fa-solid fa-user-doctor text-sky-400 mr-1.5"></i><?= htmlspecialchars($ap['doctor_name'] ?: 'Not Assigned') ?></div>
                                <div class="text-slate-300 mt-1"><i class="fa-solid fa-user-nurse text-emerald-400 mr-1.5"></i><?= htmlspecialchars($therapistsText) ?></div>
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="text-slate-200 font-semibold"><i class="fa-solid fa-headset text-gold-400 mr-1"></i><?= htmlspecialchars($ap['handled_by_name']) ?></div>
                                <div class="text-[10px] text-slate-400 mt-0.5">Placed: <?= date('Y-m-d h:i A', strtotime($ap['placed_at'])) ?></div>
                                <?php if ($ap['rescheduled_by']): ?>
                                    <div class="text-[10px] text-amber-400/90">Resched by: <?= htmlspecialchars($ap['rescheduled_by']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold border <?= $statusBadge ?>">
                                    <?= htmlspecialchars($ap['status']) ?>
                                </span>
                                <?php if ($ap['invoice_id']): ?>
                                    <div class="mt-1">
                                        <a href="clinic_receipt.php?id=<?= (int)$ap['invoice_id'] ?>" target="_blank" class="text-[10px] text-emerald-400 hover:underline font-semibold">
                                            <i class="fa-solid fa-receipt mr-0.5"></i>Billed · Receipt
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap space-y-1">
                                <div class="flex flex-wrap justify-end gap-1">
                                    <button type="button" onclick='openRescheduleModal(<?= json_encode($ap, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                        class="px-2.5 py-1.5 rounded-lg bg-amber-500/15 hover:bg-amber-500/30 text-amber-300 border border-amber-500/30 font-semibold" title="Reschedule / Change Doctor or Nurse">
                                        <i class="fa-solid fa-clock-rotate-left mr-1"></i>Reschedule
                                    </button>
                                    <?php if ($canPos && empty($ap['invoice_id']) && $ap['status'] !== 'Cancelled'): ?>
                                        <a href="clinic_pos.php?appointment_id=<?= $ap['id'] ?>"
                                           class="px-2.5 py-1.5 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/30 text-emerald-300 border border-emerald-500/30 font-semibold">
                                            <i class="fa-solid fa-cash-register mr-1"></i>POS Bill
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($ap['status'] !== 'Completed' && $ap['status'] !== 'Cancelled'): ?>
                                        <form method="POST" class="inline">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="appointment_id" value="<?= $ap['id'] ?>">
                                            <input type="hidden" name="new_status" value="Completed">
                                            <button type="submit" class="px-2 py-1.5 rounded-lg bg-sky-500/15 hover:bg-sky-500/30 text-sky-300 border border-sky-500/30 font-semibold" title="Mark Completed">
                                                <i class="fa-solid fa-check"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <button type="button" onclick='openLogsModal(<?= json_encode($ap['appointment_code']) ?>, <?= json_encode($aptLogs, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                        class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 border border-slate-700" title="Audit / Reschedule Log">
                                        <i class="fa-solid fa-list-ul"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL: PLACE NEW APPOINTMENT -->
<div id="newApptModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
    <div class="bg-slate-900 border border-slate-700 rounded-2xl max-w-2xl w-full p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-4 border-b border-slate-800">
            <div>
                <h3 class="text-lg font-serif font-bold text-white">Place Treatment Appointment</h3>
                <p class="text-[11px] text-slate-400">Handled By: <strong class="text-gold-400"><?= htmlspecialchars($userName) ?></strong> · System Placed Date: <strong class="text-slate-200"><?= date('Y-m-d h:i A') ?></strong></p>
            </div>
            <button type="button" onclick="document.getElementById('newApptModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>

        <form method="POST" action="clinic_appointments.php" class="mt-4 space-y-4">
            <input type="hidden" name="action" value="create_appointment">

            <!-- Client Selection + Quick Register Toggle -->
            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">Client Name <span class="text-rose-400">*</span></label>
                <select name="client_id" id="na_client" required onchange="toggleQuickClient()" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                    <option value="">-- Select Registered Client --</option>
                    <option value="-1" class="text-gold-400 font-bold">+ Quick Register New Client Right Here</option>
                    <?php foreach ($clients as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $bookClientId === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['full_name']) ?> (<?= htmlspecialchars($c['phone']) ?> · <?= htmlspecialchars($c['client_code']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Inline Quick Client Register Fields -->
            <div id="quickClientBox" class="hidden p-4 rounded-xl bg-gold-500/5 border border-gold-500/30 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2 text-xs font-bold text-gold-400"><i class="fa-solid fa-user-plus mr-1"></i>Quick Client Registration (Mandatory Fields)</div>
                <input type="text" name="quick_name" placeholder="Client Full Name *" class="px-3 py-2 rounded-lg bg-slate-950 border border-slate-700 text-xs text-white">
                <input type="tel" name="quick_phone" placeholder="Telephone Number *" class="px-3 py-2 rounded-lg bg-slate-950 border border-slate-700 text-xs text-white">
                <input type="number" name="quick_age" min="1" max="120" placeholder="Age (Years) *" class="px-3 py-2 rounded-lg bg-slate-950 border border-slate-700 text-xs text-white">
                <select name="quick_gender" class="px-3 py-2 rounded-lg bg-slate-950 border border-slate-700 text-xs text-white">
                    <option value="Female">Female</option>
                    <option value="Male">Male</option>
                </select>
            </div>

            <!-- Treatment & Category -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Treatment <span class="text-rose-400">*</span></label>
                    <select name="service_id" id="na_service" onchange="syncServiceCategory()" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        <option value="0">-- Select Clinic Treatment --</option>
                        <?php foreach ($services as $s): ?>
                            <option value="<?= $s['id'] ?>" data-cat="<?= htmlspecialchars($s['category']) ?>"><?= htmlspecialchars($s['name']) ?> (<?= htmlspecialchars($s['category']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Or Custom Treatment Name</label>
                    <input type="text" name="custom_treatment" placeholder="Leave blank if selected left" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
            </div>
            <input type="hidden" name="treatment_category" id="na_category" value="Facial">

            <!-- Doctor & Primary Nurse/Therapist -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Appoint Doctor</label>
                    <select name="doctor_id" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        <option value="0">-- Select Doctor --</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Appoint Nurse / Therapist (Primary)</label>
                    <select name="primary_therapist_id" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        <option value="0">-- Select Nurse / Therapist --</option>
                        <?php foreach ($staffList as $s): ?>
                            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['calling_name'] ?: $s['name']) ?> (<?= htmlspecialchars($s['designation'] ?: 'Staff') ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Additional Nurse / Therapist Dynamic Option -->
            <div class="p-3.5 rounded-xl bg-slate-950/60 border border-slate-800 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-300">Additional Nurse / Therapist (Optional)</span>
                    <button type="button" onclick="addExtraTherapist('na_extra_therapists')" class="px-2.5 py-1 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-300 text-[11px] font-bold border border-emerald-500/30">
                        <i class="fa-solid fa-plus mr-1"></i>Add Another Nurse/Therapist
                    </button>
                </div>
                <div id="na_extra_therapists" class="space-y-2"></div>
            </div>

            <!-- Appointment Date, Time & System Placed Date -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Appointment Date <span class="text-rose-400">*</span></label>
                    <input type="date" name="appointment_date" value="<?= date('Y-m-d') ?>" required class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Appointment Time <span class="text-rose-400">*</span></label>
                    <input type="time" name="appointment_time" value="10:00" required class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-400 mb-1">Placed Date (System)</label>
                    <input type="text" value="<?= date('Y-m-d h:i A') ?>" readonly class="w-full px-3 py-2.5 rounded-xl bg-slate-950/50 border border-slate-800 text-xs text-slate-400 cursor-not-allowed">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">Clinical / Booking Notes</label>
                <textarea name="clinical_notes" rows="2" placeholder="Special requests, preparation reminders..." class="w-full px-3.5 py-2 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white"></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('newApptModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-xs text-slate-400 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">Confirm &amp; Place Appointment</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: RESCHEDULE APPOINTMENT & REASSIGN DOCTOR / NURSE -->
<div id="rescheduleModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
    <div class="bg-slate-900 border border-amber-500/40 rounded-2xl max-w-xl w-full p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-4 border-b border-slate-800">
            <div>
                <h3 class="text-lg font-serif font-bold text-amber-300"><i class="fa-solid fa-clock-rotate-left mr-2"></i>Reschedule Appointment</h3>
                <p id="rs_subtitle" class="text-xs text-slate-400 mt-0.5"></p>
            </div>
            <button type="button" onclick="document.getElementById('rescheduleModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>

        <form method="POST" action="clinic_appointments.php" class="mt-4 space-y-4">
            <input type="hidden" name="action" value="reschedule_appointment">
            <input type="hidden" name="appointment_id" id="rs_id" value="0">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">New Appointment Date <span class="text-rose-400">*</span></label>
                    <input type="date" name="appointment_date" id="rs_date" required class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">New Appointment Time <span class="text-rose-400">*</span></label>
                    <input type="time" name="appointment_time" id="rs_time" required class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Change / Assign Doctor</label>
                    <select name="doctor_id" id="rs_doctor" class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        <option value="0">-- Select Doctor --</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Change Primary Nurse/Therapist</label>
                    <select name="primary_therapist_id" id="rs_therapist" class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        <option value="0">-- Select Nurse / Therapist --</option>
                        <?php foreach ($staffList as $s): ?>
                            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['calling_name'] ?: $s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-950/60 border border-slate-800 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-300">Additional Nurse / Therapist(s)</span>
                    <button type="button" onclick="addExtraTherapist('rs_extra_therapists')" class="px-2.5 py-1 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-300 text-[11px] font-bold border border-emerald-500/30">
                        <i class="fa-solid fa-plus mr-1"></i>Add Staff
                    </button>
                </div>
                <div id="rs_extra_therapists" class="space-y-2"></div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">Reschedule Reason</label>
                <input type="text" name="reschedule_reason" id="rs_reason" placeholder="e.g. Client requested afternoon slot / Doctor swapped" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">Notes</label>
                <textarea name="clinical_notes" id="rs_notes" rows="2" class="w-full px-3.5 py-2 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white"></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('rescheduleModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-xs text-slate-400 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold">Save as Rescheduled</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: AUDIT / RESCHEDULE HISTORY LOG -->
<div id="logsModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
    <div class="bg-slate-900 border border-slate-700 rounded-2xl max-w-lg w-full p-6 shadow-2xl max-h-[85vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <h3 id="logsModalTitle" class="text-base font-serif font-bold text-white">Appointment Audit History</h3>
            <button type="button" onclick="document.getElementById('logsModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="logsModalBody" class="mt-4 space-y-2.5 text-xs"></div>
    </div>
</div>

<script>
const STAFF_OPTIONS = <?= json_encode(array_map(fn($s) => ['id' => (int)$s['id'], 'label' => ($s['calling_name'] ?: $s['name']) . ($s['designation'] ? ' (' . $s['designation'] . ')' : '')], $staffList)) ?>;

function openNewApptModal() {
    document.getElementById('na_extra_therapists').innerHTML = '';
    document.getElementById('newApptModal').classList.remove('hidden');
}

function toggleQuickClient() {
    const val = document.getElementById('na_client').value;
    document.getElementById('quickClientBox').classList.toggle('hidden', val !== '-1');
}

function syncServiceCategory() {
    const sel = document.getElementById('na_service');
    const opt = sel.options[sel.selectedIndex];
    const cat = opt ? opt.getAttribute('data-cat') : 'Facial';
    if (cat) document.getElementById('na_category').value = cat;
}

function addExtraTherapist(containerId, selectedId = 0) {
    const wrap = document.getElementById(containerId);
    const row = document.createElement('div');
    row.className = 'flex items-center gap-2';
    let opts = '<option value="0">-- Select Additional Nurse / Therapist --</option>';
    STAFF_OPTIONS.forEach(s => {
        opts += `<option value="${s.id}" ${s.id == selectedId ? 'selected' : ''}>${s.label}</option>`;
    });
    row.innerHTML = `
        <select name="extra_therapist_ids[]" class="flex-1 px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-xs text-white">${opts}</select>
        <button type="button" onclick="this.parentElement.remove()" class="px-2.5 py-2 rounded-lg bg-rose-500/15 text-rose-400 hover:bg-rose-500/25 text-xs"><i class="fa-solid fa-trash"></i></button>
    `;
    wrap.appendChild(row);
}

function openRescheduleModal(ap) {
    document.getElementById('rs_id').value = ap.id;
    document.getElementById('rs_subtitle').textContent = `${ap.appointment_code} · ${ap.client_name} · ${ap.treatment_name}`;
    document.getElementById('rs_date').value = ap.appointment_date || '';
    document.getElementById('rs_time').value = (ap.appointment_time || '10:00').substring(0, 5);
    document.getElementById('rs_doctor').value = ap.doctor_id || 0;
    document.getElementById('rs_therapist').value = ap.primary_therapist_id || 0;
    document.getElementById('rs_reason').value = ap.reschedule_reason || '';
    document.getElementById('rs_notes').value = ap.clinical_notes || '';

    const extraWrap = document.getElementById('rs_extra_therapists');
    extraWrap.innerHTML = '';
    if (ap.additional_therapists_json) {
        try {
            const arr = JSON.parse(ap.additional_therapists_json);
            if (Array.isArray(arr)) arr.forEach(item => addExtraTherapist('rs_extra_therapists', item.id || 0));
        } catch (e) {}
    }
    document.getElementById('rescheduleModal').classList.remove('hidden');
}

function openLogsModal(code, logs) {
    document.getElementById('logsModalTitle').textContent = 'History Log — ' + code;
    const body = document.getElementById('logsModalBody');
    if (!logs || !logs.length) {
        body.innerHTML = '<p class="text-slate-500 text-center py-6">No history logs recorded.</p>';
    } else {
        body.innerHTML = logs.map(l => `
            <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 space-y-1">
                <div class="flex justify-between items-center">
                    <span class="font-bold text-gold-400">${l.action_type}</span>
                    <span class="text-[10px] text-slate-500">${l.created_at} · by ${l.changed_by_name}</span>
                </div>
                ${l.old_details ? `<div class="text-slate-400"><span class="text-rose-400">From:</span> ${l.old_details}</div>` : ''}
                ${l.new_details ? `<div class="text-slate-200"><span class="text-emerald-400">To:</span> ${l.new_details}</div>` : ''}
                ${l.reason ? `<div class="text-amber-300">Reason: ${l.reason}</div>` : ''}
            </div>
        `).join('');
    }
    document.getElementById('logsModal').classList.remove('hidden');
}

<?php if ($bookClientId > 0): ?>
document.addEventListener('DOMContentLoaded', () => openNewApptModal());
<?php endif; ?>
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
