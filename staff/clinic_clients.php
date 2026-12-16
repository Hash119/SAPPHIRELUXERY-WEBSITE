<?php
/**
 * Sapphire Luxury Aesthetics - Clients Registration & Clinical Before/After Journey Portal
 */
require_once __DIR__ . '/config/auth.php';
require_clinic_access();

$user = current_user();
$userName = $user['calling_name'] ?: ($user['name'] ?? 'Staff');
$isAdmin = ($user['role'] ?? '') === 'admin';
$canPos = can_access_pos($user);

$message = '';
$error = '';

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_client') {
        $clientId = (int)($_POST['client_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $dob      = trim($_POST['dob'] ?? '') ?: null;
        $ageRaw   = trim($_POST['age'] ?? '');
        $gender   = trim($_POST['gender'] ?? '');
        $address  = trim($_POST['address'] ?? '');
        $skinType = trim($_POST['skin_type'] ?? '');
        $allergies = trim($_POST['allergies_notes'] ?? '');

        // Auto-compute age from DOB if age is blank and DOB is given
        if ($ageRaw === '' && $dob) {
            try {
                $ageRaw = (string)(new DateTime($dob))->diff(new DateTime('today'))->y;
            } catch (Exception $e) {}
        }
        $age = ($ageRaw !== '' && is_numeric($ageRaw)) ? (int)$ageRaw : -1;

        if ($fullName === '' || $phone === '' || $age < 0 || $age > 120 || !in_array($gender, ['Male', 'Female'], true)) {
            $error = 'Client Name, Telephone Number, Age, and Gender (Male/Female) are mandatory fields.';
        } else {
            try {
                if ($clientId > 0) {
                    $st = $pdo->prepare("UPDATE clinic_clients SET full_name=?, phone=?, dob=?, age=?, gender=?, address=?, skin_type=?, allergies_notes=? WHERE id=?");
                    $st->execute([$fullName, $phone, $dob, $age, $gender, $address, $skinType, $allergies, $clientId]);
                    $message = "Client profile updated for {$fullName}.";
                    header("Location: clinic_clients.php?client_id={$clientId}&msg=" . urlencode($message));
                    exit;
                } else {
                    $code = clinic_next_client_code($pdo);
                    $st = $pdo->prepare("INSERT INTO clinic_clients (client_code, full_name, phone, dob, age, gender, address, skin_type, allergies_notes, registered_by_id, registered_by_name) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
                    $st->execute([$code, $fullName, $phone, $dob, $age, $gender, $address, $skinType, $allergies, (int)$user['id'], $userName]);
                    $newId = (int)$pdo->lastInsertId();
                    $message = "Client {$fullName} ({$code}) registered successfully!";
                    header("Location: clinic_clients.php?client_id={$newId}&msg=" . urlencode($message));
                    exit;
                }
            } catch (Exception $e) {
                $error = 'Error saving client: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'upload_photos') {
        $clientId = (int)($_POST['client_id'] ?? 0);
        $photoType = in_array($_POST['photo_type'] ?? '', ['Before', 'After', 'Progress'], true) ? $_POST['photo_type'] : 'Before';
        $photoDate = trim($_POST['photo_date'] ?? '') ?: date('Y-m-d');
        $treatmentName = trim($_POST['treatment_name'] ?? '');
        $caption = trim($_POST['caption'] ?? '');
        $treatmentId = (int)($_POST['client_treatment_id'] ?? 0) ?: null;

        if ($clientId <= 0) {
            $error = 'Invalid client selected.';
        } elseif (empty($_FILES['photos']['name'][0])) {
            $error = 'Please choose at least one image file to upload.';
        } else {
            $uploaded = 0;
            $errors = [];
            $countFiles = count($_FILES['photos']['name']);
            for ($i = 0; $i < $countFiles; $i++) {
                $single = [
                    'name'     => $_FILES['photos']['name'][$i],
                    'type'     => $_FILES['photos']['type'][$i],
                    'tmp_name' => $_FILES['photos']['tmp_name'][$i],
                    'error'    => $_FILES['photos']['error'][$i],
                    'size'     => $_FILES['photos']['size'][$i],
                ];
                $res = clinic_upload_client_photo($single, $clientId, $photoType);
                if ($res['ok']) {
                    $ins = $pdo->prepare("INSERT INTO clinic_client_photos (client_id, client_treatment_id, photo_type, photo_date, treatment_name, caption, file_path, uploaded_by_name) VALUES (?,?,?,?,?,?,?,?)");
                    $ins->execute([$clientId, $treatmentId, $photoType, $photoDate, $treatmentName, $caption, $res['path'], $userName]);
                    $uploaded++;
                } else {
                    $errors[] = ($single['name'] ?: 'Photo') . ': ' . $res['error'];
                }
            }
            if ($uploaded > 0) {
                $msg = "{$uploaded} {$photoType} photo(s) uploaded to client journey.";
                if (!empty($errors)) $msg .= ' (' . implode('; ', $errors) . ')';
                header("Location: clinic_clients.php?client_id={$clientId}&msg=" . urlencode($msg));
                exit;
            } else {
                $error = implode('; ', $errors) ?: 'Failed to upload photos.';
            }
        }
    } elseif ($action === 'delete_photo') {
        $photoId = (int)($_POST['photo_id'] ?? 0);
        $clientId = (int)($_POST['client_id'] ?? 0);
        if ($photoId > 0) {
            $row = $pdo->prepare("SELECT file_path FROM clinic_client_photos WHERE id = ? AND client_id = ?");
            $row->execute([$photoId, $clientId]);
            $p = $row->fetch();
            if ($p) {
                $full = __DIR__ . '/' . ltrim($p['file_path'], '/');
                if (is_file($full)) @unlink($full);
                $pdo->prepare("DELETE FROM clinic_client_photos WHERE id = ?")->execute([$photoId]);
                header("Location: clinic_clients.php?client_id={$clientId}&msg=" . urlencode('Photo removed.'));
                exit;
            }
        }
    } elseif ($action === 'add_treatment_session') {
        $clientId = (int)($_POST['client_id'] ?? 0);
        $tDate = trim($_POST['treatment_date'] ?? '') ?: date('Y-m-d');
        $tName = trim($_POST['treatment_name'] ?? '');
        $tCat  = trim($_POST['treatment_category'] ?? 'Facial');
        $docId = (int)($_POST['doctor_id'] ?? 0) ?: null;
        $docName = '';
        if ($docId) {
            $dSt = $pdo->prepare("SELECT name FROM clinic_doctors WHERE id = ?");
            $dSt->execute([$docId]);
            $docName = (string)$dSt->fetchColumn();
        }
        $therapistNames = trim($_POST['therapist_names'] ?? '');
        $sessionNo = max(1, (int)($_POST['session_no'] ?? 1));
        $notes = trim($_POST['clinical_notes'] ?? '');

        if ($clientId > 0 && $tName !== '') {
            $ins = $pdo->prepare("INSERT INTO clinic_client_treatments (client_id, treatment_date, treatment_name, treatment_category, doctor_id, doctor_name, therapist_names, session_no, clinical_notes, created_by_name) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $ins->execute([$clientId, $tDate, $tName, $tCat, $docId, $docName, $therapistNames, $sessionNo, $notes, $userName]);
            header("Location: clinic_clients.php?client_id={$clientId}&msg=" . urlencode("Treatment session '{$tName}' logged to client journey."));
            exit;
        } else {
            $error = 'Please enter the treatment name.';
        }
    }
}

if (!empty($_GET['msg'])) $message = $_GET['msg'];

// Filters & Data
$search = trim($_GET['q'] ?? '');
$selectedClientId = (int)($_GET['client_id'] ?? 0);
$fromDate = trim($_GET['from_date'] ?? '');
$toDate   = trim($_GET['to_date'] ?? '');
$photoTreatmentFilter = trim($_GET['treatment_filter'] ?? '');

// Load master services, doctors, staff therapists
$services = $pdo->query("SELECT * FROM clinic_services WHERE status = 'active' ORDER BY category, name")->fetchAll();
$doctors  = $pdo->query("SELECT * FROM clinic_doctors WHERE status = 'active' ORDER BY name")->fetchAll();
$staffList = $pdo->query("SELECT id, name, calling_name, designation FROM employees WHERE status = 'active' ORDER BY calling_name, name")->fetchAll();

// Load Clients List
$cSql = "SELECT c.*,
            (SELECT COUNT(*) FROM clinic_client_photos p WHERE p.client_id = c.id) AS photo_count,
            (SELECT COUNT(*) FROM clinic_client_treatments ct WHERE ct.client_id = c.id) AS treatment_count,
            (SELECT COUNT(*) FROM clinic_appointments a WHERE a.client_id = c.id) AS appt_count
         FROM clinic_clients c";
$cParams = [];
if ($search !== '') {
    $cSql .= " WHERE c.full_name LIKE ? OR c.phone LIKE ? OR c.client_code LIKE ?";
    $like = "%{$search}%";
    $cParams = [$like, $like, $like];
}
$cSql .= " ORDER BY c.id DESC LIMIT 200";
$cStmt = $pdo->prepare($cSql);
$cStmt->execute($cParams);
$clients = $cStmt->fetchAll();

// Selected Client Profile Details
$selectedClient = null;
$beforePhotos = [];
$afterPhotos = [];
$progressPhotos = [];
$clientTreatments = [];
$clientAppts = [];
$clientInvoices = [];

if ($selectedClientId > 0) {
    $st = $pdo->prepare("SELECT * FROM clinic_clients WHERE id = ?");
    $st->execute([$selectedClientId]);
    $selectedClient = $st->fetch();

    if ($selectedClient) {
        // Photos filtered by date range & optional treatment
        $pSql = "SELECT * FROM clinic_client_photos WHERE client_id = ?";
        $pParams = [$selectedClientId];
        if ($fromDate !== '') { $pSql .= " AND photo_date >= ?"; $pParams[] = $fromDate; }
        if ($toDate !== '')   { $pSql .= " AND photo_date <= ?"; $pParams[] = $toDate; }
        if ($photoTreatmentFilter !== '') { $pSql .= " AND treatment_name LIKE ?"; $pParams[] = "%{$photoTreatmentFilter}%"; }
        $pSql .= " ORDER BY photo_date DESC, id DESC";
        $pStmt = $pdo->prepare($pSql);
        $pStmt->execute($pParams);
        foreach ($pStmt->fetchAll() as $ph) {
            if ($ph['photo_type'] === 'Before') $beforePhotos[] = $ph;
            elseif ($ph['photo_type'] === 'After') $afterPhotos[] = $ph;
            else $progressPhotos[] = $ph;
        }

        // Treatment sessions filtered by date range
        $tSql = "SELECT * FROM clinic_client_treatments WHERE client_id = ?";
        $tParams = [$selectedClientId];
        if ($fromDate !== '') { $tSql .= " AND treatment_date >= ?"; $tParams[] = $fromDate; }
        if ($toDate !== '')   { $tSql .= " AND treatment_date <= ?"; $tParams[] = $toDate; }
        $tSql .= " ORDER BY treatment_date DESC, id DESC";
        $tStmt = $pdo->prepare($tSql);
        $tStmt->execute($tParams);
        $clientTreatments = $tStmt->fetchAll();

        // Client appointments (also date-filtered if set)
        $aSql = "SELECT * FROM clinic_appointments WHERE client_id = ?";
        $aParams = [$selectedClientId];
        if ($fromDate !== '') { $aSql .= " AND appointment_date >= ?"; $aParams[] = $fromDate; }
        if ($toDate !== '')   { $aSql .= " AND appointment_date <= ?"; $aParams[] = $toDate; }
        $aSql .= " ORDER BY appointment_date DESC, appointment_time DESC LIMIT 50";
        $aStmt = $pdo->prepare($aSql);
        $aStmt->execute($aParams);
        $clientAppts = $aStmt->fetchAll();

        // Client billing history
        $iStmt = $pdo->prepare("SELECT * FROM clinic_invoices WHERE client_id = ? AND status = 'Paid' ORDER BY invoice_date DESC, id DESC LIMIT 30");
        $iStmt->execute([$selectedClientId]);
        $clientInvoices = $iStmt->fetchAll();
    }
}

$pageTitle = 'Clients Portal & Before/After Journey';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<div class="max-w-7xl mx-auto space-y-6">

    <!-- Header & Quick Register Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-2xl font-serif font-bold text-white">Clients Registry &amp; Treatment Journey</h2>
            <p class="text-xs text-slate-400 mt-0.5">Register clinic clients, track treatments, and compare Before &amp; After clinical photos by date range.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <?php if ($selectedClient): ?>
                <a href="clinic_clients.php" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold border border-slate-700">
                    <i class="fa-solid fa-arrow-left mr-1.5"></i>All Clients
                </a>
            <?php endif; ?>
            <button type="button" onclick="openClientModal()" class="px-4 py-2.5 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold shadow-lg shadow-gold-500/20 flex items-center gap-2">
                <i class="fa-solid fa-user-plus"></i>
                <span>Register New Client</span>
            </button>
        </div>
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

    <?php if ($selectedClient): ?>
        <!-- ============================================================= -->
        <!-- SELECTED CLIENT JOURNEY & BEFORE/AFTER GALLERY VIEW           -->
        <!-- ============================================================= -->
        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 sm:p-6 shadow-xl">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-5 border-b border-slate-800">
                <div class="flex items-start gap-4">
                    <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-gold-500/25 to-sky-500/20 border border-gold-500/40 flex items-center justify-center text-gold-400 font-serif text-2xl font-bold shrink-0">
                        <?= strtoupper(substr($selectedClient['full_name'], 0, 1)) ?>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2 py-0.5 rounded-md bg-gold-500/15 text-gold-400 border border-gold-500/30 text-[11px] font-mono font-bold"><?= htmlspecialchars($selectedClient['client_code']) ?></span>
                            <h3 class="text-xl font-bold text-white"><?= htmlspecialchars($selectedClient['full_name']) ?></h3>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold <?= $selectedClient['gender'] === 'Female' ? 'bg-pink-500/15 text-pink-300' : 'bg-sky-500/15 text-sky-300' ?>">
                                <?= htmlspecialchars($selectedClient['gender']) ?> · <?= (int)$selectedClient['age'] ?> yrs
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-400 mt-1.5">
                            <span><i class="fa-solid fa-phone text-gold-400 mr-1"></i><?= htmlspecialchars($selectedClient['phone']) ?></span>
                            <?php if ($selectedClient['dob']): ?>
                                <span><i class="fa-solid fa-cake-candles text-gold-400 mr-1"></i>DOB: <?= htmlspecialchars($selectedClient['dob']) ?></span>
                            <?php endif; ?>
                            <?php if ($selectedClient['address']): ?>
                                <span><i class="fa-solid fa-location-dot text-gold-400 mr-1"></i><?= htmlspecialchars($selectedClient['address']) ?></span>
                            <?php endif; ?>
                            <?php if ($selectedClient['skin_type']): ?>
                                <span><i class="fa-solid fa-droplet text-sky-400 mr-1"></i>Skin: <?= htmlspecialchars($selectedClient['skin_type']) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($selectedClient['allergies_notes']): ?>
                            <div class="mt-2 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-rose-500/10 border border-rose-500/25 text-rose-300 text-xs">
                                <i class="fa-solid fa-triangle-exclamation"></i>
                                <span>Clinical Note / Allergies: <?= htmlspecialchars($selectedClient['allergies_notes']) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" onclick='openEditClientModal(<?= json_encode($selectedClient, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                        class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold border border-slate-700">
                        <i class="fa-solid fa-pen mr-1"></i>Edit Profile
                    </button>
                    <a href="clinic_appointments.php?book_client_id=<?= $selectedClient['id'] ?>"
                        class="px-3.5 py-2 rounded-xl bg-violet-500/20 hover:bg-violet-500/30 text-violet-300 text-xs font-semibold border border-violet-500/30">
                        <i class="fa-solid fa-calendar-plus mr-1"></i>Book Appointment
                    </a>
                    <?php if ($canPos): ?>
                    <a href="clinic_pos.php?client_id=<?= $selectedClient['id'] ?>"
                        class="px-3.5 py-2 rounded-xl bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 text-xs font-semibold border border-emerald-500/30">
                        <i class="fa-solid fa-cash-register mr-1"></i>Bill in POS
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Date Range Filter for Client Treatment Journey & Before/After Photos -->
            <form method="GET" action="clinic_clients.php" class="mt-5 p-4 rounded-xl bg-slate-950/60 border border-slate-800 flex flex-wrap items-end gap-3">
                <input type="hidden" name="client_id" value="<?= $selectedClient['id'] ?>">
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Journey From Date</label>
                    <input type="date" name="from_date" value="<?= htmlspecialchars($fromDate) ?>" class="px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-slate-200 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Journey To Date</label>
                    <input type="date" name="to_date" value="<?= htmlspecialchars($toDate) ?>" class="px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-slate-200 text-xs">
                </div>
                <div class="flex-1 min-w-[180px]">
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Filter by Treatment Name</label>
                    <input type="text" name="treatment_filter" value="<?= htmlspecialchars($photoTreatmentFilter) ?>" placeholder="e.g. PRP, Acne, HydraFacial..." class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-slate-200 text-xs">
                </div>
                <button type="submit" class="px-4 py-2 rounded-lg bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">
                    <i class="fa-solid fa-filter mr-1"></i>Apply Date Range
                </button>
                <?php if ($fromDate || $toDate || $photoTreatmentFilter): ?>
                    <a href="clinic_clients.php?client_id=<?= $selectedClient['id'] ?>" class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- SEPARATE BEFORE & AFTER CLINICAL PHOTOS COMPARISON SECTION -->
        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 sm:p-6 shadow-xl space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-lg font-serif font-bold text-white flex items-center gap-2">
                        <i class="fa-solid fa-images text-gold-400"></i>
                        <span>Before &amp; After Clinical Photo Journey</span>
                    </h3>
                    <p class="text-xs text-slate-400">
                        Showing <?= count($beforePhotos) ?> Before, <?= count($afterPhotos) ?> After<?= count($progressPhotos) ? ', ' . count($progressPhotos) . ' Progress' : '' ?> photo(s)
                        <?= ($fromDate || $toDate) ? ' for ' . ($fromDate ?: 'Start') . ' → ' . ($toDate ?: 'Today') : ' (All Dates)' ?>
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" onclick="openUploadPhotoModal('Before')" class="px-3.5 py-2 rounded-xl bg-amber-500/20 hover:bg-amber-500/30 text-amber-300 text-xs font-bold border border-amber-500/30">
                        <i class="fa-solid fa-camera mr-1"></i>+ Upload Before Photo
                    </button>
                    <button type="button" onclick="openUploadPhotoModal('After')" class="px-3.5 py-2 rounded-xl bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 text-xs font-bold border border-emerald-500/30">
                        <i class="fa-solid fa-sparkles mr-1"></i>+ Upload After Photo
                    </button>
                    <button type="button" onclick="openTreatmentSessionModal()" class="px-3.5 py-2 rounded-xl bg-sky-500/20 hover:bg-sky-500/30 text-sky-300 text-xs font-bold border border-sky-500/30">
                        <i class="fa-solid fa-notes-medical mr-1"></i>+ Log Treatment
                    </button>
                </div>
            </div>

            <!-- Side-by-Side Separate BEFORE vs AFTER Columns -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- BEFORE Column -->
                <div class="rounded-2xl bg-slate-950/60 border border-amber-500/25 p-4 space-y-3">
                    <div class="flex items-center justify-between pb-2 border-b border-slate-800">
                        <span class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-amber-400">
                            <span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>
                            BEFORE PHOTOS (<?= count($beforePhotos) ?>)
                        </span>
                    </div>
                    <?php if (empty($beforePhotos)): ?>
                        <div class="py-10 text-center text-xs text-slate-500">No Before photos in this date range yet.</div>
                    <?php else: ?>
                        <div class="grid grid-cols-2 gap-3">
                            <?php foreach ($beforePhotos as $ph): ?>
                                <div class="group relative rounded-xl overflow-hidden bg-slate-900 border border-slate-800">
                                    <img src="<?= htmlspecialchars($ph['file_path']) ?>" alt="Before" onclick="openLightbox('<?= htmlspecialchars($ph['file_path']) ?>', 'BEFORE — <?= htmlspecialchars(addslashes($ph['treatment_name'] ?: 'Clinical Photo')) ?> (<?= htmlspecialchars($ph['photo_date']) ?>)')"
                                         class="w-full h-44 object-cover cursor-zoom-in group-hover:scale-105 transition-transform duration-300">
                                    <div class="p-2.5 bg-slate-900/95 space-y-0.5">
                                        <div class="flex items-center justify-between gap-1">
                                            <span class="text-[10px] font-bold text-amber-400"><?= htmlspecialchars($ph['photo_date']) ?></span>
                                            <form method="POST" onsubmit="return confirm('Delete this photo?');" class="inline">
                                                <input type="hidden" name="action" value="delete_photo">
                                                <input type="hidden" name="client_id" value="<?= $selectedClient['id'] ?>">
                                                <input type="hidden" name="photo_id" value="<?= $ph['id'] ?>">
                                                <button type="submit" class="text-slate-500 hover:text-rose-400 text-[11px]" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                        </div>
                                        <div class="text-xs font-semibold text-white truncate"><?= htmlspecialchars($ph['treatment_name'] ?: 'General Assessment') ?></div>
                                        <?php if ($ph['caption']): ?><div class="text-[11px] text-slate-400 truncate"><?= htmlspecialchars($ph['caption']) ?></div><?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- AFTER Column -->
                <div class="rounded-2xl bg-slate-950/60 border border-emerald-500/25 p-4 space-y-3">
                    <div class="flex items-center justify-between pb-2 border-b border-slate-800">
                        <span class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-emerald-400">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                            AFTER PHOTOS (<?= count($afterPhotos) ?>)
                        </span>
                    </div>
                    <?php if (empty($afterPhotos)): ?>
                        <div class="py-10 text-center text-xs text-slate-500">No After photos in this date range yet.</div>
                    <?php else: ?>
                        <div class="grid grid-cols-2 gap-3">
                            <?php foreach ($afterPhotos as $ph): ?>
                                <div class="group relative rounded-xl overflow-hidden bg-slate-900 border border-slate-800">
                                    <img src="<?= htmlspecialchars($ph['file_path']) ?>" alt="After" onclick="openLightbox('<?= htmlspecialchars($ph['file_path']) ?>', 'AFTER — <?= htmlspecialchars(addslashes($ph['treatment_name'] ?: 'Clinical Photo')) ?> (<?= htmlspecialchars($ph['photo_date']) ?>)')"
                                         class="w-full h-44 object-cover cursor-zoom-in group-hover:scale-105 transition-transform duration-300">
                                    <div class="p-2.5 bg-slate-900/95 space-y-0.5">
                                        <div class="flex items-center justify-between gap-1">
                                            <span class="text-[10px] font-bold text-emerald-400"><?= htmlspecialchars($ph['photo_date']) ?></span>
                                            <form method="POST" onsubmit="return confirm('Delete this photo?');" class="inline">
                                                <input type="hidden" name="action" value="delete_photo">
                                                <input type="hidden" name="client_id" value="<?= $selectedClient['id'] ?>">
                                                <input type="hidden" name="photo_id" value="<?= $ph['id'] ?>">
                                                <button type="submit" class="text-slate-500 hover:text-rose-400 text-[11px]" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                        </div>
                                        <div class="text-xs font-semibold text-white truncate"><?= htmlspecialchars($ph['treatment_name'] ?: 'Post-Treatment Result') ?></div>
                                        <?php if ($ph['caption']): ?><div class="text-[11px] text-slate-400 truncate"><?= htmlspecialchars($ph['caption']) ?></div><?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($progressPhotos)): ?>
                <div class="rounded-2xl bg-slate-950/60 border border-sky-500/25 p-4 space-y-3">
                    <span class="text-xs font-bold uppercase tracking-wider text-sky-400">PROGRESS / INTERIM PHOTOS (<?= count($progressPhotos) ?>)</span>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <?php foreach ($progressPhotos as $ph): ?>
                            <div class="rounded-xl overflow-hidden bg-slate-900 border border-slate-800">
                                <img src="<?= htmlspecialchars($ph['file_path']) ?>" alt="Progress" onclick="openLightbox('<?= htmlspecialchars($ph['file_path']) ?>', 'PROGRESS — <?= htmlspecialchars(addslashes($ph['treatment_name'] ?: '')) ?> (<?= htmlspecialchars($ph['photo_date']) ?>)')"
                                     class="w-full h-36 object-cover cursor-zoom-in">
                                <div class="p-2 text-[11px]">
                                    <div class="text-sky-400 font-bold"><?= htmlspecialchars($ph['photo_date']) ?></div>
                                    <div class="text-white truncate"><?= htmlspecialchars($ph['treatment_name'] ?: 'Progress') ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Client Treatment History + Appointments + Invoices Tabs Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Treatment Sessions Timeline -->
            <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h4 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-notes-medical text-sky-400 mr-2"></i>Treatment Journey Log (<?= count($clientTreatments) ?>)</h4>
                    <button type="button" onclick="openTreatmentSessionModal()" class="text-xs text-gold-400 hover:underline font-semibold">+ Add Session</button>
                </div>
                <?php if (empty($clientTreatments)): ?>
                    <p class="text-xs text-slate-500 py-6 text-center">No treatment sessions logged in this date range.</p>
                <?php else: ?>
                    <div class="space-y-3 max-h-96 overflow-y-auto pr-1">
                        <?php foreach ($clientTreatments as $ct): ?>
                            <div class="p-3.5 rounded-xl bg-slate-950/60 border border-slate-800">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-white"><?= htmlspecialchars($ct['treatment_name']) ?></span>
                                    <span class="text-[11px] font-mono text-gold-400"><?= htmlspecialchars($ct['treatment_date']) ?></span>
                                </div>
                                <div class="flex flex-wrap gap-2 text-[11px] text-slate-400 mt-1">
                                    <span class="px-2 py-0.5 rounded bg-slate-800 text-slate-300"><?= htmlspecialchars($ct['treatment_category']) ?></span>
                                    <span>Session #<?= (int)$ct['session_no'] ?></span>
                                    <?php if ($ct['doctor_name']): ?><span>Dr: <?= htmlspecialchars($ct['doctor_name']) ?></span><?php endif; ?>
                                    <?php if ($ct['therapist_names']): ?><span>Therapist: <?= htmlspecialchars($ct['therapist_names']) ?></span><?php endif; ?>
                                </div>
                                <?php if ($ct['clinical_notes']): ?>
                                    <p class="text-xs text-slate-300 mt-2 pt-2 border-t border-slate-800/80"><?= nl2br(htmlspecialchars($ct['clinical_notes'])) ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Appointments & Invoices History -->
            <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h4 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-calendar-days text-violet-400 mr-2"></i>Appointments &amp; Billing</h4>
                    <a href="clinic_appointments.php?book_client_id=<?= $selectedClient['id'] ?>" class="text-xs text-violet-400 hover:underline font-semibold">+ Schedule</a>
                </div>
                <?php if (empty($clientAppts) && empty($clientInvoices)): ?>
                    <p class="text-xs text-slate-500 py-6 text-center">No appointments or bills recorded yet.</p>
                <?php else: ?>
                    <div class="space-y-2.5 max-h-96 overflow-y-auto pr-1">
                        <?php foreach ($clientAppts as $ap): ?>
                            <div class="p-3 rounded-xl bg-slate-950/60 border border-slate-800 flex items-center justify-between gap-2">
                                <div>
                                    <div class="text-xs font-bold text-white flex items-center gap-2">
                                        <span><?= htmlspecialchars($ap['treatment_name']) ?></span>
                                        <?php if ($ap['is_rescheduled']): ?>
                                            <span class="px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 text-[10px] font-bold">Rescheduled</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">
                                        <?= htmlspecialchars($ap['appointment_date']) ?> at <?= format_time_12h($ap['appointment_time']) ?> · Dr: <?= htmlspecialchars($ap['doctor_name'] ?: '-') ?> · Staff: <?= htmlspecialchars(clinic_format_therapists($ap['primary_therapist_name'], $ap['additional_therapists_json'])) ?>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-slate-300 shrink-0"><?= htmlspecialchars($ap['status']) ?></span>
                            </div>
                        <?php endforeach; ?>
                        <?php foreach ($clientInvoices as $inv): ?>
                            <div class="p-3 rounded-xl bg-emerald-500/5 border border-emerald-500/20 flex items-center justify-between gap-2">
                                <div>
                                    <div class="text-xs font-bold text-emerald-300"><?= htmlspecialchars($inv['invoice_no']) ?> · <?= lkr($inv['total_amount']) ?></div>
                                    <div class="text-[11px] text-slate-400"><?= htmlspecialchars($inv['invoice_date']) ?> · Paid via <?= htmlspecialchars($inv['payment_method']) ?></div>
                                </div>
                                <a href="clinic_receipt.php?id=<?= $inv['id'] ?>" target="_blank" class="px-2.5 py-1 rounded-lg bg-emerald-500/20 text-emerald-300 text-[11px] font-semibold hover:bg-emerald-500/30">Receipt</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php else: ?>
        <!-- ============================================================= -->
        <!-- ALL CLIENTS DIRECTORY TABLE                                   -->
        <!-- ============================================================= -->
        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-4">
            <form method="GET" action="clinic_clients.php" class="flex flex-wrap gap-3 items-center justify-between">
                <div class="relative flex-1 min-w-[240px]">
                    <i class="fa-solid fa-magnifying-glass text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2 text-xs"></i>
                    <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search by Client Name, Telephone, or Code (e.g. CLI-0001)..."
                           class="w-full pl-9 pr-4 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white focus:border-gold-500 focus:outline-none">
                </div>
                <button type="submit" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold border border-slate-700">Search</button>
                <?php if ($search): ?>
                    <a href="clinic_clients.php" class="px-3 py-2.5 rounded-xl bg-slate-800 text-slate-400 text-xs">Clear</a>
                <?php endif; ?>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-800 text-[11px] uppercase tracking-wider text-slate-400">
                            <th class="py-3 px-3">Client</th>
                            <th class="py-3 px-3">Phone</th>
                            <th class="py-3 px-3">Age / Gender</th>
                            <th class="py-3 px-3">Address</th>
                            <th class="py-3 px-3 text-center">Photos / Visits</th>
                            <th class="py-3 px-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70 text-sm">
                        <?php if (empty($clients)): ?>
                            <tr><td colspan="6" class="py-12 text-center text-slate-500 text-xs">No clients registered yet. Click <strong>Register New Client</strong> to add your first client!</td></tr>
                        <?php else: ?>
                            <?php foreach ($clients as $c): ?>
                                <tr class="hover:bg-slate-800/40 transition-colors">
                                    <td class="py-3 px-3">
                                        <a href="clinic_clients.php?client_id=<?= $c['id'] ?>" class="font-semibold text-white hover:text-gold-400 block"><?= htmlspecialchars($c['full_name']) ?></a>
                                        <span class="text-[10px] font-mono text-gold-400"><?= htmlspecialchars($c['client_code']) ?></span>
                                    </td>
                                    <td class="py-3 px-3 text-slate-300 text-xs font-mono"><?= htmlspecialchars($c['phone']) ?></td>
                                    <td class="py-3 px-3 text-xs">
                                        <span class="px-2 py-0.5 rounded-full font-semibold <?= $c['gender'] === 'Female' ? 'bg-pink-500/15 text-pink-300' : 'bg-sky-500/15 text-sky-300' ?>">
                                            <?= htmlspecialchars($c['gender']) ?> · <?= (int)$c['age'] ?>y
                                        </span>
                                        <?php if ($c['dob']): ?><span class="block text-[10px] text-slate-500 mt-0.5"><?= htmlspecialchars($c['dob']) ?></span><?php endif; ?>
                                    </td>
                                    <td class="py-3 px-3 text-xs text-slate-400 max-w-[200px] truncate"><?= htmlspecialchars($c['address'] ?: '-') ?></td>
                                    <td class="py-3 px-3 text-center text-xs">
                                        <span class="px-2 py-0.5 rounded bg-amber-500/15 text-amber-300 font-semibold"><?= (int)$c['photo_count'] ?> Photos</span>
                                        <span class="px-2 py-0.5 rounded bg-violet-500/15 text-violet-300 font-semibold ml-1"><?= (int)$c['appt_count'] + (int)$c['treatment_count'] ?> Visits</span>
                                    </td>
                                    <td class="py-3 px-3 text-right whitespace-nowrap space-x-1">
                                        <a href="clinic_clients.php?client_id=<?= $c['id'] ?>" class="px-3 py-1.5 rounded-lg bg-gold-500/15 hover:bg-gold-500/25 text-gold-400 text-xs font-semibold border border-gold-500/30">
                                            <i class="fa-solid fa-images mr-1"></i>Journey &amp; Photos
                                        </a>
                                        <a href="clinic_appointments.php?book_client_id=<?= $c['id'] ?>" class="px-2.5 py-1.5 rounded-lg bg-violet-500/15 hover:bg-violet-500/25 text-violet-300 text-xs font-semibold border border-violet-500/30" title="Book Appointment">
                                            <i class="fa-solid fa-calendar-plus"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

</div>

<!-- MODAL: REGISTER / EDIT CLIENT -->
<div id="clientModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
    <div class="bg-slate-900 border border-slate-700 rounded-2xl max-w-xl w-full p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-4 border-b border-slate-800">
            <h3 id="clientModalTitle" class="text-lg font-serif font-bold text-white">Register New Client</h3>
            <button type="button" onclick="closeClientModal()" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form method="POST" action="clinic_clients.php" class="mt-4 space-y-4">
            <input type="hidden" name="action" value="save_client">
            <input type="hidden" name="client_id" id="cm_id" value="0">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Client Full Name <span class="text-rose-400">*</span></label>
                    <input type="text" name="full_name" id="cm_name" required placeholder="e.g. Ayesha Perera" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Telephone Number <span class="text-rose-400">*</span></label>
                    <input type="tel" name="phone" id="cm_phone" required placeholder="e.g. 077 123 4567" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Gender <span class="text-rose-400">*</span></label>
                    <select name="gender" id="cm_gender" required class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        <option value="Female">Female</option>
                        <option value="Male">Male</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Date of Birth <span class="text-slate-500">(Optional — auto-fills Age)</span></label>
                    <input type="date" name="dob" id="cm_dob" onchange="autoCalcAge()" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Age (Years) <span class="text-rose-400">*</span></label>
                    <input type="number" name="age" id="cm_age" required min="1" max="120" placeholder="e.g. 28" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Address <span class="text-slate-500">(Optional)</span></label>
                    <input type="text" name="address" id="cm_address" placeholder="e.g. No. 24, Havelock Road, Colombo 05" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Skin / Scalp Type</label>
                    <input type="text" name="skin_type" id="cm_skin" placeholder="e.g. Oily / Combination / Sensitive" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Allergies / Medical Notes</label>
                    <input type="text" name="allergies_notes" id="cm_allergies" placeholder="e.g. Sensitive to retinol" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                <button type="button" onclick="closeClientModal()" class="px-4 py-2 rounded-xl text-xs text-slate-400 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">Save Client</button>
            </div>
        </form>
    </div>
</div>

<?php if ($selectedClient): ?>
<!-- MODAL: UPLOAD BEFORE / AFTER PHOTOS -->
<div id="photoUploadModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
    <div class="bg-slate-900 border border-slate-700 rounded-2xl max-w-lg w-full p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-4 border-b border-slate-800">
            <h3 class="text-lg font-serif font-bold text-white">Upload Before / After Clinical Photos</h3>
            <button type="button" onclick="document.getElementById('photoUploadModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form method="POST" action="clinic_clients.php" enctype="multipart/form-data" class="mt-4 space-y-4">
            <input type="hidden" name="action" value="upload_photos">
            <input type="hidden" name="client_id" value="<?= $selectedClient['id'] ?>">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Photo Stage <span class="text-rose-400">*</span></label>
                    <select name="photo_type" id="pu_type" required class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        <option value="Before">Before Treatment</option>
                        <option value="After">After Treatment</option>
                        <option value="Progress">Interim Progress</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Photo Date <span class="text-rose-400">*</span></label>
                    <input type="date" name="photo_date" value="<?= date('Y-m-d') ?>" required class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">Treatment Name</label>
                <input type="text" name="treatment_name" list="clinicServicesList" placeholder="Select or type treatment..." class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                <datalist id="clinicServicesList">
                    <?php foreach ($services as $s): ?>
                        <option value="<?= htmlspecialchars($s['name']) ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">Notes / Caption (Optional)</label>
                <input type="text" name="caption" placeholder="e.g. Session 1 baseline — left cheek" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">Select Photo(s) (JPG / PNG / WEBP — Multiple Allowed) <span class="text-rose-400">*</span></label>
                <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required
                       class="w-full text-xs text-slate-300 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-gold-500 file:text-slate-950 file:font-bold bg-slate-950 border border-slate-700 rounded-xl p-2">
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('photoUploadModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-xs text-slate-400 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">Upload Photos</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: LOG TREATMENT SESSION -->
<div id="treatmentSessionModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
    <div class="bg-slate-900 border border-slate-700 rounded-2xl max-w-lg w-full p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-4 border-b border-slate-800">
            <h3 class="text-lg font-serif font-bold text-white">Log Client Treatment Session</h3>
            <button type="button" onclick="document.getElementById('treatmentSessionModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form method="POST" action="clinic_clients.php" class="mt-4 space-y-4">
            <input type="hidden" name="action" value="add_treatment_session">
            <input type="hidden" name="client_id" value="<?= $selectedClient['id'] ?>">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Treatment Date</label>
                    <input type="date" name="treatment_date" value="<?= date('Y-m-d') ?>" required class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Session #</label>
                    <input type="number" name="session_no" value="<?= count($clientTreatments) + 1 ?>" min="1" class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">Treatment Name <span class="text-rose-400">*</span></label>
                <input type="text" name="treatment_name" list="clinicServicesList" required placeholder="e.g. Medical PRP Hair" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Category</label>
                    <select name="treatment_category" class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        <?php foreach (clinic_treatment_categories() as $cat): ?>
                            <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Doctor</label>
                    <select name="doctor_id" class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        <option value="">-- Select Doctor --</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">Nurse / Therapist(s)</label>
                <input type="text" name="therapist_names" placeholder="e.g. Duminda, Nisali" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">Clinical Notes / Parameters</label>
                <textarea name="clinical_notes" rows="3" placeholder="Settings, observations, aftercare prescribed..." class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white"></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('treatmentSessionModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-xs text-slate-400 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">Save Session</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- FULLSCREEN IMAGE LIGHTBOX -->
<div id="photoLightbox" onclick="this.classList.add('hidden')" class="fixed inset-0 z-[60] hidden bg-black/90 backdrop-blur-md flex flex-col items-center justify-center p-4 cursor-zoom-out">
    <img id="lbImg" src="" alt="" class="max-h-[84vh] max-w-[92vw] rounded-2xl shadow-2xl border border-gold-500/40 object-contain">
    <div id="lbCaption" class="mt-3 text-sm font-semibold text-gold-300 text-center"></div>
</div>

<script>
function openClientModal() {
    document.getElementById('clientModalTitle').textContent = 'Register New Client';
    document.getElementById('cm_id').value = 0;
    document.getElementById('cm_name').value = '';
    document.getElementById('cm_phone').value = '';
    document.getElementById('cm_dob').value = '';
    document.getElementById('cm_age').value = '';
    document.getElementById('cm_gender').value = 'Female';
    document.getElementById('cm_address').value = '';
    document.getElementById('cm_skin').value = '';
    document.getElementById('cm_allergies').value = '';
    document.getElementById('clientModal').classList.remove('hidden');
}
function openEditClientModal(c) {
    document.getElementById('clientModalTitle').textContent = 'Edit Client — ' + c.client_code;
    document.getElementById('cm_id').value = c.id;
    document.getElementById('cm_name').value = c.full_name || '';
    document.getElementById('cm_phone').value = c.phone || '';
    document.getElementById('cm_dob').value = c.dob || '';
    document.getElementById('cm_age').value = c.age || '';
    document.getElementById('cm_gender').value = c.gender || 'Female';
    document.getElementById('cm_address').value = c.address || '';
    document.getElementById('cm_skin').value = c.skin_type || '';
    document.getElementById('cm_allergies').value = c.allergies_notes || '';
    document.getElementById('clientModal').classList.remove('hidden');
}
function closeClientModal() {
    document.getElementById('clientModal').classList.add('hidden');
}
function autoCalcAge() {
    const dob = document.getElementById('cm_dob').value;
    if (!dob) return;
    const birth = new Date(dob);
    const today = new Date();
    let age = today.getFullYear() - birth.getFullYear();
    const m = today.getMonth() - birth.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) age--;
    if (age >= 0 && age <= 120) document.getElementById('cm_age').value = age;
}
function openUploadPhotoModal(type) {
    const sel = document.getElementById('pu_type');
    if (sel && type) sel.value = type;
    document.getElementById('photoUploadModal').classList.remove('hidden');
}
function openTreatmentSessionModal() {
    document.getElementById('treatmentSessionModal').classList.remove('hidden');
}
function openLightbox(src, caption) {
    document.getElementById('lbImg').src = src;
    document.getElementById('lbCaption').textContent = caption;
    document.getElementById('photoLightbox').classList.remove('hidden');
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
