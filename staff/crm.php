<?php
/**
 * Sapphire Luxury Aesthetics - Automated Lead CRM & Meta Conversions API (CAPI)
 * 6-Stage Workflow:
 * 1. New Inquiry | 2. Qualified Lead | 3. Appointment Booked | 4. Visited Clinic | 5. Treatment Purchased | 6. Not Qualified
 */
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/crm_helper.php';
require_crm_access();

$user = current_user();
$isAdmin = ($user['role'] === 'admin');
$pageTitle = 'Lead CRM & Meta Pipeline';
$message = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

if (isset($pdo)) {
    ensure_crm_tables($pdo);
}

$stages = crm_stages_list();
$sources = crm_sources_list();
$treatmentsList = crm_treatments_list();

$activeTab = $_GET['tab'] ?? 'kanban';
if (!in_array($activeTab, ['kanban', 'list', 'appointments', 'reports', 'meta'], true)) {
    $activeTab = 'kanban';
}

// ======================================================
// HANDLE POST ACTIONS
// ======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo)) {
    $action = $_POST['action'] ?? '';
    $returnTab = $_POST['return_tab'] ?? $activeTab;
    if (!in_array($returnTab, ['kanban', 'list', 'appointments', 'reports', 'meta'], true)) {
        $returnTab = 'kanban';
    }

    // 1. Create or Update Lead
    if ($action === 'create_lead' || $action === 'update_lead') {
        $leadId = (int)($_POST['lead_id'] ?? 0);
        $name = trim($_POST['customer_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $phoneNorm = crm_normalize_phone($phone);
        $email = trim($_POST['email'] ?? '');
        $source = in_array($_POST['lead_source'] ?? '', $sources, true) ? $_POST['lead_source'] : 'Phone Call';
        $campaign = trim($_POST['campaign_name'] ?? '');
        $adName = trim($_POST['ad_name'] ?? '');
        $treatmentInterest = trim($_POST['treatment_interest'] ?? '');
        $stage = in_array($_POST['stage'] ?? '', $stages, true) ? $_POST['stage'] : 'New Inquiry';
        $explicitQuality = $_POST['lead_quality'] ?? '';
        $quality = crm_quality_for_stage($stage, $explicitQuality);
        $notQualReason = trim($_POST['not_qualified_reason'] ?? '');

        $apptDate = !empty($_POST['appointment_date']) ? $_POST['appointment_date'] : null;
        $apptTime = !empty($_POST['appointment_time']) ? $_POST['appointment_time'] : null;
        $apptDoctor = trim($_POST['appointment_doctor'] ?? 'Dr. Indi (MBBS)');
        $apptStatus = $_POST['appointment_status'] ?? 'None';
        if (!in_array($apptStatus, ['None', 'Scheduled', 'Visited', 'No Show', 'Rescheduled', 'Cancelled'], true)) {
            $apptStatus = 'None';
        }
        if ($stage === 'Appointment Booked' && $apptStatus === 'None') $apptStatus = 'Scheduled';
        if (in_array($stage, ['Visited Clinic', 'Treatment Purchased'], true)) $apptStatus = 'Visited';

        $treatmentPurchased = trim($_POST['treatment_purchased'] ?? '');
        $purchaseDate = !empty($_POST['purchase_date']) ? $_POST['purchase_date'] : ($stage === 'Treatment Purchased' ? date('Y-m-d') : null);
        $revenueLkr = max(0, (float)($_POST['revenue_lkr'] ?? 0));
        $invoiceRef = trim($_POST['invoice_ref'] ?? '');
        $assignedTo = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : (int)$user['id'];
        $nextFollowup = !empty($_POST['next_followup_date']) ? $_POST['next_followup_date'] : null;
        $notes = trim($_POST['notes'] ?? '');
        $metaLeadId = trim($_POST['meta_lead_id'] ?? '');

        if ($name === '' || $phone === '') {
            $error = 'Customer Name and Phone Number are required.';
        } else {
            try {
                if ($action === 'create_lead') {
                    $ins = $pdo->prepare("
                        INSERT INTO crm_leads
                        (customer_name, phone, phone_normalized, email, lead_source, campaign_name, ad_name, treatment_interest,
                         stage, lead_quality, not_qualified_reason, appointment_date, appointment_time, appointment_doctor, appointment_status,
                         treatment_purchased, purchase_date, revenue_lkr, invoice_ref, assigned_to, next_followup_date, notes, meta_lead_id, created_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $ins->execute([
                        $name, $phone, $phoneNorm, $email ?: null, $source, $campaign ?: null, $adName ?: null, $treatmentInterest ?: null,
                        $stage, $quality, $notQualReason ?: null, $apptDate, $apptTime, $apptDoctor ?: null, $apptStatus,
                        $treatmentPurchased ?: null, $purchaseDate, $revenueLkr, $invoiceRef ?: null, $assignedTo ?: null, $nextFollowup, $notes ?: null, $metaLeadId ?: null, (int)$user['id']
                    ]);
                    $newId = (int)$pdo->lastInsertId();
                    $code = crm_generate_lead_code($pdo, $newId);
                    crm_log_activity($pdo, $newId, $user['id'], 'Created', "Lead {$code} added ({$source}, Stage: {$stage})");

                    $capiNote = '';
                    $leadRow = $pdo->query("SELECT * FROM crm_leads WHERE id = {$newId}")->fetch();
                    if ($leadRow) {
                        $capi = crm_send_meta_capi_event($pdo, $leadRow, $stage);
                        if ($capi['sent']) $capiNote = " • Meta CAPI '{$capi['event']}' synced!";
                        elseif (($capi['status'] ?? '') === 'Failed') $capiNote = " • Meta CAPI Error ({$capi['http_code']}): " . substr((string)$capi['response'], 0, 180);
                    }

                    header("Location: crm.php?tab={$returnTab}&success=" . urlencode("✅ Lead {$name} ({$code}) added to '{$stage}'!{$capiNote}"));
                    exit;
                } else {
                    $prevStmt = $pdo->prepare("SELECT stage, revenue_lkr FROM crm_leads WHERE id = ? LIMIT 1");
                    $prevStmt->execute([$leadId]);
                    $prev = $prevStmt->fetch();
                    $prevStage = $prev['stage'] ?? '';

                    $upd = $pdo->prepare("
                        UPDATE crm_leads SET
                            customer_name = ?, phone = ?, phone_normalized = ?, email = ?,
                            lead_source = ?, campaign_name = ?, ad_name = ?, treatment_interest = ?,
                            stage = ?, lead_quality = ?, not_qualified_reason = ?,
                            appointment_date = ?, appointment_time = ?, appointment_doctor = ?, appointment_status = ?,
                            treatment_purchased = ?, purchase_date = ?, revenue_lkr = ?, invoice_ref = ?,
                            assigned_to = ?, next_followup_date = ?, notes = ?, meta_lead_id = ?
                        WHERE id = ?
                    ");
                    $upd->execute([
                        $name, $phone, $phoneNorm, $email ?: null,
                        $source, $campaign ?: null, $adName ?: null, $treatmentInterest ?: null,
                        $stage, $quality, $notQualReason ?: null,
                        $apptDate, $apptTime, $apptDoctor ?: null, $apptStatus,
                        $treatmentPurchased ?: null, $purchaseDate, $revenueLkr, $invoiceRef ?: null,
                        $assignedTo ?: null, $nextFollowup, $notes ?: null, $metaLeadId ?: null,
                        $leadId
                    ]);

                    $capiNote = '';
                    if ($prevStage !== $stage) {
                        crm_log_activity($pdo, $leadId, $user['id'], 'Stage Change', "Stage updated: {$prevStage} -> {$stage}");
                        $leadRow = $pdo->query("SELECT * FROM crm_leads WHERE id = {$leadId}")->fetch();
                        if ($leadRow) {
                            $capi = crm_send_meta_capi_event($pdo, $leadRow, $stage);
                            if ($capi['sent']) $capiNote = " • Meta CAPI '{$capi['event']}' synced!";
                        }
                    } else {
                        crm_log_activity($pdo, $leadId, $user['id'], 'Updated', "Lead details updated.");
                    }

                    header("Location: crm.php?tab={$returnTab}&success=" . urlencode("✅ Updated {$name} ({$stage})!{$capiNote}"));
                    exit;
                }
            } catch (Exception $e) {
                $error = 'Failed to save lead: ' . $e->getMessage();
            }
        }
    }

    // 2. Quick 1-Click Stage Transition (from Kanban card or Appointments tab)
    elseif ($action === 'quick_stage') {
        $leadId = (int)($_POST['lead_id'] ?? 0);
        $newStage = $_POST['new_stage'] ?? '';
        if ($leadId > 0 && in_array($newStage, $stages, true)) {
            try {
                $st = $pdo->prepare("SELECT * FROM crm_leads WHERE id = ? LIMIT 1");
                $st->execute([$leadId]);
                $lead = $st->fetch();
                if ($lead) {
                    $newQuality = crm_quality_for_stage($newStage);
                    $apptStatus = $lead['appointment_status'];
                    if ($newStage === 'Appointment Booked' && $apptStatus === 'None') $apptStatus = 'Scheduled';
                    if (in_array($newStage, ['Visited Clinic', 'Treatment Purchased'], true)) $apptStatus = 'Visited';
                    $purchaseDate = ($newStage === 'Treatment Purchased' && empty($lead['purchase_date'])) ? date('Y-m-d') : $lead['purchase_date'];

                    $pdo->prepare("
                        UPDATE crm_leads
                        SET stage = ?, lead_quality = ?, appointment_status = ?, purchase_date = ?
                        WHERE id = ?
                    ")->execute([$newStage, $newQuality, $apptStatus, $purchaseDate, $leadId]);

                    crm_log_activity($pdo, $leadId, $user['id'], 'Stage Change', "Moved from '{$lead['stage']}' to '{$newStage}'");

                    $lead['stage'] = $newStage;
                    $lead['lead_quality'] = $newQuality;
                    $lead['purchase_date'] = $purchaseDate;
                    $capi = crm_send_meta_capi_event($pdo, $lead, $newStage);
                    $capiMsg = $capi['sent'] ? " • Meta CAPI '{$capi['event']}' sent!" : '';

                    header("Location: crm.php?tab={$returnTab}&success=" . urlencode("✅ Moved {$lead['customer_name']} → {$newStage}{$capiMsg}"));
                    exit;
                }
            } catch (Exception $e) {
                $error = 'Stage update failed: ' . $e->getMessage();
            }
        }
    }

    // 3. Delete Lead (Admin only)
    elseif ($action === 'delete_lead' && $isAdmin) {
        $leadId = (int)($_POST['lead_id'] ?? 0);
        if ($leadId > 0) {
            try {
                $pdo->prepare("DELETE FROM crm_leads WHERE id = ?")->execute([$leadId]);
                header("Location: crm.php?tab={$returnTab}&success=" . urlencode('🗑️ Lead deleted cleanly.'));
                exit;
            } catch (Exception $e) {
                $error = 'Delete failed: ' . $e->getMessage();
            }
        }
    }

    // 4. Save Meta Conversions API & Webhook Settings
    elseif ($action === 'save_meta_settings') {
        try {
            $capiEnabled = isset($_POST['crm_meta_capi_enabled']) ? '1' : '0';
            $pixelId = trim($_POST['crm_meta_pixel_id'] ?? '');
            $capiToken = trim($_POST['crm_meta_capi_token'] ?? '');
            $testCode = trim($_POST['crm_meta_test_event_code'] ?? '');
            $verifyToken = trim($_POST['crm_meta_webhook_verify_token'] ?? 'sapphire_meta_webhook_2026');
            $pageToken = trim($_POST['crm_meta_page_access_token'] ?? '');
            $evArr = $_POST['crm_meta_events'] ?? [];
            $evCsv = implode(',', array_intersect($evArr, $stages));

            $saveSetting = $pdo->prepare("
                INSERT INTO settings (setting_key, setting_value, description)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            $saveSetting->execute(['crm_meta_capi_enabled', $capiEnabled, 'Enable automatic Meta CAPI sync']);
            $saveSetting->execute(['crm_meta_pixel_id', $pixelId, 'Meta Pixel / Dataset ID']);
            if ($capiToken !== '') {
                $saveSetting->execute(['crm_meta_capi_token', $capiToken, 'Meta CAPI Access Token']);
            }
            $saveSetting->execute(['crm_meta_test_event_code', $testCode, 'Meta Events Manager Test Event Code']);
            $saveSetting->execute(['crm_meta_webhook_verify_token', $verifyToken ?: 'sapphire_meta_webhook_2026', 'Meta Webhook Verify Token']);
            if ($pageToken !== '') {
                $saveSetting->execute(['crm_meta_page_access_token', $pageToken, 'Meta Page Access Token']);
            }
            $saveSetting->execute(['crm_meta_events_enabled', $evCsv, 'CRM stages triggering Meta CAPI']);

            header('Location: crm.php?tab=meta&success=' . urlencode('✅ Meta Conversions API & Webhook settings saved!'));
            exit;
        } catch (Exception $e) {
            $error = 'Failed to save Meta settings: ' . $e->getMessage();
        }
    }

    // 5. Send Test Event or Retry CAPI Event
    elseif ($action === 'test_meta_capi') {
        $testLead = [
            'id' => null,
            'customer_name' => 'Sapphire Test Client',
            'phone' => '0777143626',
            'email' => 'test@sapphireaesthetic.com',
            'lead_source' => 'Facebook',
            'campaign_name' => 'CRM_CAPI_Connection_Test',
            'treatment_interest' => 'Medical HydraFacial Deluxe',
            'revenue_lkr' => 0,
        ];
        $res = crm_send_meta_capi_event($pdo, $testLead, 'Qualified Lead', true);
        if ($res['sent']) {
            header('Location: crm.php?tab=meta&success=' . urlencode("✅ Meta CAPI Test Event ('QualifiedLead') received cleanly by Meta (HTTP {$res['http_code']})! Check Meta Events Manager -> Test Events."));
        } else {
            header('Location: crm.php?tab=meta&error=' . urlencode("❌ Meta CAPI Test failed (HTTP " . ($res['http_code'] ?? 0) . "): " . substr((string)($res['response'] ?? $res['message'] ?? 'Unknown error'), 0, 220)));
        }
        exit;
    }

    elseif ($action === 'retry_meta_capi') {
        $leadId = (int)($_POST['lead_id'] ?? 0);
        if ($leadId > 0) {
            $st = $pdo->prepare("SELECT * FROM crm_leads WHERE id = ? LIMIT 1");
            $st->execute([$leadId]);
            $leadRow = $st->fetch();
            if ($leadRow) {
                $res = crm_send_meta_capi_event($pdo, $leadRow, $leadRow['stage'], true);
                if ($res['sent']) {
                    header('Location: crm.php?tab=meta&success=' . urlencode("✅ Resent '{$res['event']}' to Meta CAPI for {$leadRow['customer_name']}!"));
                } else {
                    header('Location: crm.php?tab=meta&error=' . urlencode("❌ Retry failed: " . substr((string)($res['response'] ?? $res['message'] ?? ''), 0, 200)));
                }
                exit;
            }
        }
    }
}

// ======================================================
// FILTERS & DATA QUERIES
// ======================================================
$filterPeriod = $_GET['period'] ?? 'month'; // all | month | 30d | today
$filterSource = $_GET['source'] ?? '';
$filterStage  = $_GET['stage'] ?? '';
$filterQuality = $_GET['quality'] ?? '';
$filterCampaign = trim($_GET['campaign'] ?? '');
$searchQ = trim($_GET['q'] ?? '');

$whereParts = ['1=1'];
$whereParams = [];

if ($filterPeriod === 'today') {
    $whereParts[] = "DATE(l.created_at) = CURDATE()";
} elseif ($filterPeriod === '30d') {
    $whereParts[] = "l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
} elseif ($filterPeriod === 'month') {
    $whereParts[] = "DATE_FORMAT(l.created_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')";
}

if ($filterSource !== '' && in_array($filterSource, $sources, true)) {
    $whereParts[] = "l.lead_source = ?";
    $whereParams[] = $filterSource;
}
if ($filterStage !== '' && in_array($filterStage, $stages, true)) {
    $whereParts[] = "l.stage = ?";
    $whereParams[] = $filterStage;
}
if ($filterQuality !== '' && in_array($filterQuality, ['Qualified', 'Not Qualified', 'Pending'], true)) {
    $whereParts[] = "l.lead_quality = ?";
    $whereParams[] = $filterQuality;
}
if ($filterCampaign !== '') {
    $whereParts[] = "l.campaign_name LIKE ?";
    $whereParams[] = '%' . $filterCampaign . '%';
}
if ($searchQ !== '') {
    $whereParts[] = "(l.customer_name LIKE ? OR l.phone LIKE ? OR l.lead_code LIKE ? OR l.treatment_interest LIKE ? OR l.campaign_name LIKE ?)";
    $like = '%' . $searchQ . '%';
    array_push($whereParams, $like, $like, $like, $like, $like);
}

$whereSql = implode(' AND ', $whereParts);

$leads = [];
$staffList = [];
$campaignsList = [];
$metaLogs = [];
$upcomingAppts = [];
$overdueFollowups = [];

if (isset($pdo)) {
    $stmt = $pdo->prepare("
        SELECT l.*, e.name AS assigned_name, e.calling_name AS assigned_calling
        FROM crm_leads l
        LEFT JOIN employees e ON e.id = l.assigned_to
        WHERE {$whereSql}
        ORDER BY l.updated_at DESC, l.id DESC
    ");
    $stmt->execute($whereParams);
    $leads = $stmt->fetchAll();

    $staffList = $pdo->query("SELECT id, name, calling_name, role FROM employees WHERE status = 'active' ORDER BY name ASC")->fetchAll();
    $campaignsList = $pdo->query("SELECT DISTINCT campaign_name FROM crm_leads WHERE campaign_name IS NOT NULL AND campaign_name != '' ORDER BY campaign_name ASC")->fetchAll(PDO::FETCH_COLUMN);

    // Appointments & Followups (always across all active leads regardless of created_at period)
    $upcomingAppts = $pdo->query("
        SELECT l.*, e.calling_name AS assigned_calling
        FROM crm_leads l
        LEFT JOIN employees e ON e.id = l.assigned_to
        WHERE l.appointment_date IS NOT NULL
          AND l.stage IN ('Appointment Booked', 'Visited Clinic')
          AND l.appointment_date >= DATE_SUB(CURDATE(), INTERVAL 1 DAY)
        ORDER BY l.appointment_date ASC, l.appointment_time ASC
        LIMIT 60
    ")->fetchAll();

    $overdueFollowups = $pdo->query("
        SELECT l.*, e.calling_name AS assigned_calling
        FROM crm_leads l
        LEFT JOIN employees e ON e.id = l.assigned_to
        WHERE l.next_followup_date IS NOT NULL
          AND l.next_followup_date <= CURDATE()
          AND l.stage NOT IN ('Treatment Purchased', 'Not Qualified')
        ORDER BY l.next_followup_date ASC
        LIMIT 40
    ")->fetchAll();

    $metaLogs = $pdo->query("
        SELECT m.*, l.customer_name, l.lead_code, l.stage AS current_stage
        FROM crm_meta_logs m
        LEFT JOIN crm_leads l ON l.id = m.lead_id
        ORDER BY m.id DESC
        LIMIT 40
    ")->fetchAll();
}

// CSV EXPORT
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Sapphire_CRM_Leads_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Lead Code', 'Customer Name', 'Phone', 'Email', 'Lead Source', 'Campaign Name', 'Ad Name',
        'Treatment Interest', 'Stage', 'Lead Quality', 'Appointment Date', 'Appointment Time', 'Doctor',
        'Treatment Purchased', 'Purchase Date', 'Revenue (LKR)', 'Invoice Ref', 'Assigned To', 'Next Follow-up', 'Meta Sync Status', 'Created At'
    ]);
    foreach ($leads as $r) {
        fputcsv($out, [
            $r['lead_code'], $r['customer_name'], $r['phone'], $r['email'], $r['lead_source'], $r['campaign_name'], $r['ad_name'],
            $r['treatment_interest'], $r['stage'], $r['lead_quality'], $r['appointment_date'], $r['appointment_time'], $r['appointment_doctor'],
            $r['treatment_purchased'], $r['purchase_date'], number_format((float)$r['revenue_lkr'], 2, '.', ''), $r['invoice_ref'],
            $r['assigned_calling'] ?: $r['assigned_name'], $r['next_followup_date'], $r['meta_last_sync_status'], $r['created_at']
        ]);
    }
    fclose($out);
    exit;
}

// ======================================================
// COMPUTE KPIs, FUNNEL, SOURCE & CAMPAIGN ANALYTICS
// ======================================================
$stageBuckets = [];
foreach ($stages as $stName) $stageBuckets[$stName] = [];

$totalLeads = count($leads);
$cntQualified = 0;
$cntBooked = 0;
$cntVisited = 0;
$cntPurchased = 0;
$cntNotQual = 0;
$totalRevenue = 0.0;

$sourceStats = [];
foreach ($sources as $src) {
    $sourceStats[$src] = ['leads' => 0, 'qualified' => 0, 'booked' => 0, 'visited' => 0, 'purchased' => 0, 'not_qualified' => 0, 'revenue' => 0.0];
}
$campaignStats = [];
$treatmentRevStats = [];

foreach ($leads as $l) {
    $st = $l['stage'];
    if (isset($stageBuckets[$st])) $stageBuckets[$st][] = $l;

    $isQual = ($l['lead_quality'] === 'Qualified' || in_array($st, ['Qualified Lead', 'Appointment Booked', 'Visited Clinic', 'Treatment Purchased'], true));
    $isBooked = in_array($st, ['Appointment Booked', 'Visited Clinic', 'Treatment Purchased'], true) || !empty($l['appointment_date']);
    $isVisited = in_array($st, ['Visited Clinic', 'Treatment Purchased'], true);
    $isPurchased = ($st === 'Treatment Purchased');
    $isNotQual = ($st === 'Not Qualified' || $l['lead_quality'] === 'Not Qualified');
    $rev = $isPurchased ? (float)$l['revenue_lkr'] : 0.0;

    if ($isQual) $cntQualified++;
    if ($isBooked) $cntBooked++;
    if ($isVisited) $cntVisited++;
    if ($isPurchased) { $cntPurchased++; $totalRevenue += $rev; }
    if ($isNotQual) $cntNotQual++;

    $src = $l['lead_source'] ?: 'Phone Call';
    if (!isset($sourceStats[$src])) {
        $sourceStats[$src] = ['leads' => 0, 'qualified' => 0, 'booked' => 0, 'visited' => 0, 'purchased' => 0, 'not_qualified' => 0, 'revenue' => 0.0];
    }
    $sourceStats[$src]['leads']++;
    if ($isQual) $sourceStats[$src]['qualified']++;
    if ($isBooked) $sourceStats[$src]['booked']++;
    if ($isVisited) $sourceStats[$src]['visited']++;
    if ($isPurchased) { $sourceStats[$src]['purchased']++; $sourceStats[$src]['revenue'] += $rev; }
    if ($isNotQual) $sourceStats[$src]['not_qualified']++;

    $campKey = trim((string)($l['campaign_name'] ?? '')) !== '' ? trim((string)$l['campaign_name']) : '(Organic / Direct — No Campaign)';
    if (!isset($campaignStats[$campKey])) {
        $campaignStats[$campKey] = ['leads' => 0, 'qualified' => 0, 'booked' => 0, 'visited' => 0, 'purchased' => 0, 'revenue' => 0.0];
    }
    $campaignStats[$campKey]['leads']++;
    if ($isQual) $campaignStats[$campKey]['qualified']++;
    if ($isBooked) $campaignStats[$campKey]['booked']++;
    if ($isVisited) $campaignStats[$campKey]['visited']++;
    if ($isPurchased) { $campaignStats[$campKey]['purchased']++; $campaignStats[$campKey]['revenue'] += $rev; }

    if ($isPurchased) {
        $trKey = trim((string)($l['treatment_purchased'] ?: $l['treatment_interest'] ?: 'Other Treatment'));
        if (!isset($treatmentRevStats[$trKey])) $treatmentRevStats[$trKey] = ['count' => 0, 'revenue' => 0.0];
        $treatmentRevStats[$trKey]['count']++;
        $treatmentRevStats[$trKey]['revenue'] += $rev;
    }
}

uasort($campaignStats, fn($a, $b) => ($b['revenue'] <=> $a['revenue']) ?: ($b['leads'] <=> $a['leads']));
uasort($treatmentRevStats, fn($a, $b) => $b['revenue'] <=> $a['revenue']);

$pctQual = $totalLeads > 0 ? round(($cntQualified / $totalLeads) * 100, 1) : 0;
$pctBooked = $totalLeads > 0 ? round(($cntBooked / $totalLeads) * 100, 1) : 0;
$pctVisited = $cntBooked > 0 ? round(($cntVisited / $cntBooked) * 100, 1) : 0;
$pctPurchased = $totalLeads > 0 ? round(($cntPurchased / $totalLeads) * 100, 1) : 0;
$avgTicket = $cntPurchased > 0 ? ($totalRevenue / $cntPurchased) : 0;

// Meta CAPI Settings values
$metaEnabled     = get_setting('crm_meta_capi_enabled', '0') === '1';
$metaPixelId     = get_setting('crm_meta_pixel_id', '');
$metaTokenRaw    = preg_replace('/[\s"\']+/', '', trim(get_setting('crm_meta_capi_token', '')));
$metaTokenSet    = $metaTokenRaw !== '';
$metaTokenPreview = $metaTokenSet ? (substr($metaTokenRaw, 0, 6) . '...' . substr($metaTokenRaw, -4) . ' (' . strlen($metaTokenRaw) . ' chars)') : '';
$metaTestCode    = get_setting('crm_meta_test_event_code', '');
$metaVerifyToken = get_setting('crm_meta_webhook_verify_token', 'sapphire_meta_webhook_2026');
$metaPageTokSet  = trim(get_setting('crm_meta_page_access_token', '')) !== '';
$metaEnabledStages = array_map('trim', explode(',', get_setting('crm_meta_events_enabled', 'Qualified Lead,Appointment Booked,Visited Clinic,Treatment Purchased')));

$stageStyles = [
    'New Inquiry'         => ['border' => 'border-sky-500/40',     'badge' => 'bg-sky-500/15 text-sky-300 border-sky-500/30',         'dot' => 'bg-sky-400',     'num' => '1'],
    'Qualified Lead'      => ['border' => 'border-indigo-500/40',  'badge' => 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30','dot' => 'bg-indigo-400',  'num' => '2'],
    'Appointment Booked'  => ['border' => 'border-amber-500/40',   'badge' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',   'dot' => 'bg-amber-400',   'num' => '3'],
    'Visited Clinic'      => ['border' => 'border-purple-500/40',  'badge' => 'bg-purple-500/15 text-purple-300 border-purple-500/30','dot' => 'bg-purple-400',  'num' => '4'],
    'Treatment Purchased' => ['border' => 'border-emerald-500/40', 'badge' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30','dot' => 'bg-emerald-400','num' => '5'],
    'Not Qualified'       => ['border' => 'border-rose-500/35',    'badge' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',      'dot' => 'bg-rose-400',    'num' => '6'],
];

function crm_source_badge($src) {
    return match($src) {
        'Facebook'   => ['bg-blue-500/15 text-blue-300 border-blue-500/30', 'fa-brands fa-facebook'],
        'Instagram'  => ['bg-pink-500/15 text-pink-300 border-pink-500/30', 'fa-brands fa-instagram'],
        'WhatsApp'   => ['bg-emerald-500/15 text-emerald-300 border-emerald-500/30', 'fa-brands fa-whatsapp'],
        'Phone Call' => ['bg-amber-500/15 text-amber-300 border-amber-500/30', 'fa-solid fa-phone'],
        'Website'    => ['bg-cyan-500/15 text-cyan-300 border-cyan-500/30', 'fa-solid fa-globe'],
        default      => ['bg-slate-700/40 text-slate-300 border-slate-600', 'fa-solid fa-person-walking'],
    };
}

$webhookUrl = 'https://staff.sapphireaesthetic.com/api/meta_webhook.php';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="space-y-6">
    <!-- Top Header & Actions -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h2 class="text-xl sm:text-2xl font-serif font-bold text-white">Automated Lead CRM &amp; Meta Pipeline</h2>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border <?= $metaEnabled && $metaPixelId ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35' : 'bg-slate-800 text-slate-400 border-slate-700' ?>">
                    <i class="fa-brands fa-meta mr-1"></i><?= $metaEnabled && $metaPixelId ? 'Meta CAPI Live' : 'Meta CAPI Standby' ?>
                </span>
            </div>
            <p class="text-xs text-slate-400 mt-1">Track Phone Calls, WhatsApp, Facebook &amp; Instagram leads from New Inquiry to Treatment Purchased — synced with Meta Conversions API</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <!-- Period Filter -->
            <form method="GET" action="crm.php" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
                <select name="period" onchange="this.form.submit()" class="px-3 py-2 bg-slate-900 border border-slate-800 rounded-xl text-xs text-slate-200 focus:border-gold-500 focus:outline-none">
                    <option value="month" <?= $filterPeriod === 'month' ? 'selected' : '' ?>>This Month (<?= date('M Y') ?>)</option>
                    <option value="30d" <?= $filterPeriod === '30d' ? 'selected' : '' ?>>Last 30 Days</option>
                    <option value="today" <?= $filterPeriod === 'today' ? 'selected' : '' ?>>Today Only</option>
                    <option value="all" <?= $filterPeriod === 'all' ? 'selected' : '' ?>>All Time</option>
                </select>
            </form>

            <a href="crm.php?period=<?= urlencode($filterPeriod) ?>&export=csv"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold text-slate-200 bg-slate-800 hover:bg-slate-700 border border-slate-700 transition-colors">
                <i class="fa-solid fa-file-csv text-emerald-400"></i>
                <span>Export CSV</span>
            </a>

            <button onclick="openNewLeadModal('Phone Call')" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold text-slate-950 bg-gradient-to-r from-gold-500 to-amber-400 hover:from-gold-400 hover:to-amber-300 shadow-lg shadow-gold-500/20 transition-all">
                <i class="fa-solid fa-plus"></i>
                <span>Add Lead / Log Call</span>
            </button>
        </div>
    </div>

    <!-- Alerts -->
    <?php if ($message): ?>
        <div class="p-3.5 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-xs flex items-center gap-2">
            <i class="fa-solid fa-circle-check shrink-0"></i>
            <span><?= htmlspecialchars($message) ?></span>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="p-3.5 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs flex items-center gap-2">
            <i class="fa-solid fa-triangle-exclamation shrink-0"></i>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
    <?php endif; ?>

    <!-- KPI Summary Strip -->
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
        <div class="bg-slate-900/75 border border-slate-800 rounded-2xl p-4">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Total Inquiries</span>
            <div class="text-2xl font-bold text-white mt-1"><?= $totalLeads ?></div>
            <div class="text-[10px] text-sky-400 mt-0.5"><?= count($stageBuckets['New Inquiry']) ?> new waiting</div>
        </div>
        <div class="bg-slate-900/75 border border-slate-800 rounded-2xl p-4">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Qualified Leads</span>
            <div class="text-2xl font-bold text-indigo-300 mt-1"><?= $cntQualified ?></div>
            <div class="text-[10px] text-slate-400 mt-0.5"><?= $pctQual ?>% qual rate</div>
        </div>
        <div class="bg-slate-900/75 border border-slate-800 rounded-2xl p-4">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Booked Appts</span>
            <div class="text-2xl font-bold text-amber-300 mt-1"><?= $cntBooked ?></div>
            <div class="text-[10px] text-slate-400 mt-0.5"><?= $pctBooked ?>% booking rate</div>
        </div>
        <div class="bg-slate-900/75 border border-slate-800 rounded-2xl p-4">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Visited Clinic</span>
            <div class="text-2xl font-bold text-purple-300 mt-1"><?= $cntVisited ?></div>
            <div class="text-[10px] text-slate-400 mt-0.5"><?= $pctVisited ?>% show-up rate</div>
        </div>
        <div class="bg-slate-900/75 border border-emerald-500/25 rounded-2xl p-4">
            <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-400">Purchased</span>
            <div class="text-2xl font-bold text-emerald-300 mt-1"><?= $cntPurchased ?></div>
            <div class="text-[10px] text-emerald-400/80 mt-0.5"><?= $pctPurchased ?>% conversion</div>
        </div>
        <div class="bg-gradient-to-br from-slate-900 via-slate-900 to-amber-950/30 border border-gold-500/35 rounded-2xl p-4">
            <span class="text-[10px] font-bold uppercase tracking-wider text-gold-400">CRM Revenue</span>
            <div class="text-xl font-bold text-white mt-1 font-mono">LKR <?= number_format($totalRevenue, 0) ?></div>
            <div class="text-[10px] text-gold-300/80 mt-0.5">Avg: LKR <?= number_format($avgTicket, 0) ?></div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-800 pb-3">
        <?php
        $tabs = [
            'kanban'       => ['Pipeline Board (6 Stages)', 'fa-solid fa-table-columns', null],
            'list'         => ['All Leads & Filter', 'fa-solid fa-list', $totalLeads],
            'appointments' => ['Appointments & Follow-ups', 'fa-solid fa-calendar-days', count($upcomingAppts)],
            'reports'      => ['Revenue & Conversion Reports', 'fa-solid fa-chart-line', null],
            'meta'         => ['Meta CAPI & Webhook', 'fa-brands fa-meta', null],
        ];
        foreach ($tabs as $tKey => [$tLabel, $tIcon, $tCount]):
            $isAct = ($activeTab === $tKey);
        ?>
            <a href="crm.php?tab=<?= $tKey ?>&period=<?= urlencode($filterPeriod) ?>"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold transition-all border <?= $isAct ? 'bg-gold-500/15 text-gold-300 border-gold-500/40 shadow-sm' : 'bg-slate-900/70 text-slate-400 border-slate-800 hover:text-white hover:border-slate-700' ?>">
                <i class="<?= $tIcon ?>"></i>
                <span><?= $tLabel ?></span>
                <?php if ($tCount !== null): ?>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-mono <?= $isAct ? 'bg-gold-500 text-slate-950 font-bold' : 'bg-slate-800 text-slate-300' ?>"><?= $tCount ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- ====================================================== -->
    <!-- TAB 1: 6-STAGE KANBAN PIPELINE BOARD                   -->
    <!-- ====================================================== -->
    <?php if ($activeTab === 'kanban'): ?>
        <!-- Quick Source + Search Filter Bar -->
        <form method="GET" action="crm.php" class="flex flex-wrap items-center gap-2.5 bg-slate-900/70 p-3 rounded-2xl border border-slate-800">
            <input type="hidden" name="tab" value="kanban">
            <input type="hidden" name="period" value="<?= htmlspecialchars($filterPeriod) ?>">
            <input type="text" name="q" value="<?= htmlspecialchars($searchQ) ?>" placeholder="Search name, phone, treatment, campaign..."
                   class="flex-1 min-w-[200px] px-3.5 py-2 bg-slate-950 border border-slate-800 rounded-xl text-xs text-slate-100 focus:border-gold-500 focus:outline-none">
            <select name="source" class="px-3 py-2 bg-slate-950 border border-slate-800 rounded-xl text-xs text-slate-200">
                <option value="">All Sources</option>
                <?php foreach ($sources as $s): ?>
                    <option value="<?= htmlspecialchars($s) ?>" <?= $filterSource === $s ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="campaign" class="px-3 py-2 bg-slate-950 border border-slate-800 rounded-xl text-xs text-slate-200">
                <option value="">All Campaigns</option>
                <?php foreach ($campaignsList as $cName): ?>
                    <option value="<?= htmlspecialchars($cName) ?>" <?= $filterCampaign === $cName ? 'selected' : '' ?>><?= htmlspecialchars($cName) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl bg-gold-400 hover:bg-gold-500 text-slate-950 text-xs font-bold">Filter</button>
            <?php if ($searchQ || $filterSource || $filterCampaign): ?>
                <a href="crm.php?tab=kanban&period=<?= urlencode($filterPeriod) ?>" class="px-3 py-2 rounded-xl bg-slate-800 text-slate-300 text-xs">Reset</a>
            <?php endif; ?>
        </form>

        <!-- 6-Stage Horizontal Kanban Board -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6 gap-4 items-start">
            <?php foreach ($stages as $stageName):
                $stStyle = $stageStyles[$stageName];
                $cards = $stageBuckets[$stageName];
                $colRevenue = 0;
                foreach ($cards as $cRow) $colRevenue += (float)$cRow['revenue_lkr'];
            ?>
            <div class="bg-slate-900/75 border <?= $stStyle['border'] ?> rounded-2xl flex flex-col max-h-[75vh]">
                <div class="p-3.5 border-b border-slate-800 flex items-center justify-between gap-2 bg-slate-950/60 rounded-t-2xl">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-5 h-5 rounded-full text-[10px] font-bold flex items-center justify-center bg-slate-800 text-slate-200 shrink-0"><?= $stStyle['num'] ?></span>
                        <span class="text-xs font-bold text-white truncate" title="<?= htmlspecialchars($stageName) ?>"><?= htmlspecialchars($stageName) ?></span>
                    </div>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border <?= $stStyle['badge'] ?> shrink-0"><?= count($cards) ?></span>
                </div>
                <?php if ($stageName === 'Treatment Purchased' && $colRevenue > 0): ?>
                    <div class="px-3.5 py-1.5 bg-emerald-500/10 border-b border-emerald-500/20 text-[11px] font-mono font-bold text-emerald-300">
                        Total: LKR <?= number_format($colRevenue, 0) ?>
                    </div>
                <?php endif; ?>

                <div class="p-2.5 space-y-2.5 overflow-y-auto flex-1">
                    <?php if (empty($cards)): ?>
                        <div class="text-center py-8 text-[11px] text-slate-600">No leads here</div>
                    <?php else: ?>
                        <?php foreach ($cards as $lead):
                            [$srcCls, $srcIco] = crm_source_badge($lead['lead_source']);
                            $waNum = crm_normalize_phone($lead['phone']);
                            $waMsg = rawurlencode("Hi {$lead['customer_name']}, this is Sapphire Luxury Aesthetics Colombo 05 following up on your " . ($lead['treatment_interest'] ?: 'aesthetic') . " inquiry.");
                        ?>
                        <div class="p-3 rounded-xl bg-slate-950/90 border border-slate-800 hover:border-gold-500/40 transition-all space-y-2 shadow-sm">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-semibold text-white text-xs truncate"><?= htmlspecialchars($lead['customer_name']) ?></div>
                                    <div class="text-[11px] font-mono text-slate-400"><?= htmlspecialchars($lead['phone']) ?></div>
                                </div>
                                <button onclick='openEditLeadModal(<?= json_encode($lead, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'
                                        class="text-slate-400 hover:text-gold-400 p-1 text-xs shrink-0" title="Edit / Full Details">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                </button>
                            </div>

                            <!-- Source + Campaign Badges -->
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold border <?= $srcCls ?>">
                                    <i class="<?= $srcIco ?> text-[9px]"></i> <?= htmlspecialchars($lead['lead_source']) ?>
                                </span>
                                <?php if (!empty($lead['campaign_name'])): ?>
                                    <span class="px-1.5 py-0.5 rounded text-[10px] bg-slate-800 text-slate-300 border border-slate-700 truncate max-w-[140px]" title="Campaign: <?= htmlspecialchars($lead['campaign_name']) ?>">
                                        <i class="fa-solid fa-bullhorn text-[8px] text-gold-400 mr-0.5"></i><?= htmlspecialchars($lead['campaign_name']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($lead['treatment_interest']) || !empty($lead['treatment_purchased'])): ?>
                                <div class="text-[11px] text-slate-300 truncate">
                                    <i class="fa-solid fa-sparkles text-[9px] text-gold-400 mr-1"></i><?= htmlspecialchars($lead['treatment_purchased'] ?: $lead['treatment_interest']) ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($lead['appointment_date'])): ?>
                                <div class="text-[10px] font-mono text-amber-300 bg-amber-500/10 border border-amber-500/20 px-2 py-1 rounded-lg">
                                    <i class="fa-regular fa-calendar mr-1"></i><?= htmlspecialchars($lead['appointment_date']) ?> <?= $lead['appointment_time'] ? substr($lead['appointment_time'], 0, 5) : '' ?>
                                </div>
                            <?php endif; ?>

                            <?php if ((float)$lead['revenue_lkr'] > 0): ?>
                                <div class="text-[11px] font-mono font-bold text-emerald-400">
                                    LKR <?= number_format((float)$lead['revenue_lkr'], 0) ?>
                                </div>
                            <?php endif; ?>

                            <!-- Quick Actions + Stage Switch -->
                            <div class="pt-2 border-t border-slate-800/80 flex items-center justify-between gap-1.5">
                                <div class="flex items-center gap-1">
                                    <a href="tel:<?= htmlspecialchars($lead['phone']) ?>" class="w-6 h-6 rounded-lg bg-slate-800 hover:bg-amber-500/20 text-amber-400 flex items-center justify-center text-[10px]" title="Call">
                                        <i class="fa-solid fa-phone"></i>
                                    </a>
                                    <?php if ($waNum): ?>
                                    <a href="https://wa.me/<?= htmlspecialchars($waNum) ?>?text=<?= $waMsg ?>" target="_blank" rel="noopener noreferrer" class="w-6 h-6 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/30 text-emerald-400 flex items-center justify-center text-[11px]" title="WhatsApp Client">
                                        <i class="fa-brands fa-whatsapp"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($lead['meta_last_sync_status'] === 'Success'): ?>
                                        <span class="px-1.5 py-0.5 rounded bg-blue-500/15 text-blue-300 text-[9px] font-bold" title="Meta CAPI Synced: <?= htmlspecialchars($lead['meta_last_event']) ?>">CAPI ✓</span>
                                    <?php endif; ?>
                                </div>

                                <form method="POST" action="crm.php" class="flex-1 max-w-[130px]">
                                    <input type="hidden" name="action" value="quick_stage">
                                    <input type="hidden" name="return_tab" value="kanban">
                                    <input type="hidden" name="lead_id" value="<?= $lead['id'] ?>">
                                    <select name="new_stage" onchange="this.form.submit()" class="w-full px-1.5 py-1 rounded-lg bg-slate-900 border border-slate-700 text-[10px] text-slate-200 focus:border-gold-500 focus:outline-none">
                                        <?php foreach ($stages as $optStage): ?>
                                            <option value="<?= htmlspecialchars($optStage) ?>" <?= $lead['stage'] === $optStage ? 'selected' : '' ?>><?= htmlspecialchars($optStage) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

    <!-- ====================================================== -->
    <!-- TAB 2: ALL LEADS TABLE VIEW & FILTERS                  -->
    <!-- ====================================================== -->
    <?php elseif ($activeTab === 'list'): ?>
        <form method="GET" action="crm.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 bg-slate-900/70 p-3.5 rounded-2xl border border-slate-800">
            <input type="hidden" name="tab" value="list">
            <input type="hidden" name="period" value="<?= htmlspecialchars($filterPeriod) ?>">
            <input type="text" name="q" value="<?= htmlspecialchars($searchQ) ?>" placeholder="Search name, phone, treatment..."
                   class="lg:col-span-2 px-3.5 py-2 bg-slate-950 border border-slate-800 rounded-xl text-xs text-slate-100 focus:border-gold-500 focus:outline-none">
            <select name="source" class="px-3 py-2 bg-slate-950 border border-slate-800 rounded-xl text-xs text-slate-200">
                <option value="">All Sources</option>
                <?php foreach ($sources as $s): ?>
                    <option value="<?= htmlspecialchars($s) ?>" <?= $filterSource === $s ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="stage" class="px-3 py-2 bg-slate-950 border border-slate-800 rounded-xl text-xs text-slate-200">
                <option value="">All 6 Stages</option>
                <?php foreach ($stages as $s): ?>
                    <option value="<?= htmlspecialchars($s) ?>" <?= $filterStage === $s ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="quality" class="px-3 py-2 bg-slate-950 border border-slate-800 rounded-xl text-xs text-slate-200">
                <option value="">All Quality</option>
                <option value="Qualified" <?= $filterQuality === 'Qualified' ? 'selected' : '' ?>>Qualified</option>
                <option value="Not Qualified" <?= $filterQuality === 'Not Qualified' ? 'selected' : '' ?>>Not Qualified</option>
                <option value="Pending" <?= $filterQuality === 'Pending' ? 'selected' : '' ?>>Pending</option>
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl bg-gold-400 hover:bg-gold-500 text-slate-950 text-xs font-bold">Apply Filters</button>
        </form>

        <div class="bg-slate-900/70 border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-300">
                    <thead class="bg-slate-950/70 text-[11px] font-semibold uppercase tracking-wider text-slate-400 border-b border-slate-800">
                        <tr>
                            <th class="py-3 px-4">Customer</th>
                            <th class="py-3 px-4">Source / Campaign</th>
                            <th class="py-3 px-4">Treatment</th>
                            <th class="py-3 px-4">Stage &amp; Quality</th>
                            <th class="py-3 px-4">Appointment</th>
                            <th class="py-3 px-4">Revenue (LKR)</th>
                            <th class="py-3 px-4">Meta CAPI</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        <?php if (empty($leads)): ?>
                            <tr><td colspan="8" class="text-center py-10 text-slate-500">No leads found for this filter. Click <strong>Add Lead / Log Call</strong> to add your first inquiry.</td></tr>
                        <?php else: ?>
                            <?php foreach ($leads as $lead):
                                [$srcCls, $srcIco] = crm_source_badge($lead['lead_source']);
                                $stStyle = $stageStyles[$lead['stage']] ?? $stageStyles['New Inquiry'];
                                $waNum = crm_normalize_phone($lead['phone']);
                            ?>
                            <tr class="hover:bg-slate-800/35 transition-colors">
                                <td class="py-3 px-4">
                                    <div class="font-semibold text-white"><?= htmlspecialchars($lead['customer_name']) ?></div>
                                    <div class="text-[11px] font-mono text-slate-400"><?= htmlspecialchars($lead['phone']) ?> <span class="text-slate-600">&bull; <?= htmlspecialchars($lead['lead_code'] ?? ('#' . $lead['id'])) ?></span></div>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold border <?= $srcCls ?>">
                                        <i class="<?= $srcIco ?>"></i> <?= htmlspecialchars($lead['lead_source']) ?>
                                    </span>
                                    <?php if (!empty($lead['campaign_name'])): ?>
                                        <div class="text-[10px] text-slate-400 mt-1 truncate max-w-[170px]"><?= htmlspecialchars($lead['campaign_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="text-slate-200"><?= htmlspecialchars($lead['treatment_purchased'] ?: ($lead['treatment_interest'] ?: '—')) ?></div>
                                    <?php if (!empty($lead['assigned_calling'])): ?>
                                        <div class="text-[10px] text-slate-500">Staff: <?= htmlspecialchars($lead['assigned_calling']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold border <?= $stStyle['badge'] ?>"><?= htmlspecialchars($lead['stage']) ?></span>
                                    <div class="text-[10px] mt-1 <?= $lead['lead_quality'] === 'Qualified' ? 'text-emerald-400' : ($lead['lead_quality'] === 'Not Qualified' ? 'text-rose-400' : 'text-slate-500') ?>">
                                        Quality: <?= htmlspecialchars($lead['lead_quality']) ?>
                                    </div>
                                </td>
                                <td class="py-3 px-4 font-mono text-[11px]">
                                    <?php if (!empty($lead['appointment_date'])): ?>
                                        <div class="text-amber-300"><?= htmlspecialchars($lead['appointment_date']) ?></div>
                                        <div class="text-[10px] text-slate-400"><?= $lead['appointment_time'] ? format_time_12h($lead['appointment_time']) : '' ?> (<?= htmlspecialchars($lead['appointment_status']) ?>)</div>
                                    <?php else: ?>
                                        <span class="text-slate-600">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-4 font-mono font-bold <?= (float)$lead['revenue_lkr'] > 0 ? 'text-emerald-400' : 'text-slate-600' ?>">
                                    <?= (float)$lead['revenue_lkr'] > 0 ? 'LKR ' . number_format((float)$lead['revenue_lkr'], 0) : '—' ?>
                                </td>
                                <td class="py-3 px-4 text-[10px]">
                                    <?php if ($lead['meta_last_sync_status'] === 'Success'): ?>
                                        <span class="px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 font-semibold"><?= htmlspecialchars($lead['meta_last_event']) ?> ✓</span>
                                    <?php elseif ($lead['meta_last_sync_status'] === 'Failed'): ?>
                                        <span class="px-2 py-0.5 rounded bg-rose-500/15 text-rose-300 border border-rose-500/30 font-semibold">Failed</span>
                                    <?php else: ?>
                                        <span class="text-slate-600">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                    <?php if ($waNum): ?>
                                    <a href="https://wa.me/<?= htmlspecialchars($waNum) ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center px-2 py-1 rounded-lg bg-emerald-500/15 text-emerald-400 hover:bg-emerald-500/25 border border-emerald-500/30">
                                        <i class="fa-brands fa-whatsapp"></i>
                                    </a>
                                    <?php endif; ?>
                                    <button onclick='openEditLeadModal(<?= json_encode($lead, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'
                                            class="px-2.5 py-1 rounded-lg text-xs font-medium text-gold-400 hover:bg-gold-500/10 border border-gold-500/25">
                                        <i class="fa-solid fa-pen"></i> Edit
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <!-- ====================================================== -->
    <!-- TAB 3: APPOINTMENTS & FOLLOW-UPS TRACKER               -->
    <!-- ====================================================== -->
    <?php elseif ($activeTab === 'appointments'): ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Upcoming / Today's Appointments -->
            <div class="bg-slate-900/75 border border-amber-500/30 rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-slate-800 flex items-center justify-between bg-amber-950/20">
                    <h3 class="font-serif font-bold text-white text-sm"><i class="fa-solid fa-calendar-check text-amber-400 mr-2"></i>Upcoming &amp; Today's Clinic Appointments</h3>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-500/20 text-amber-300"><?= count($upcomingAppts) ?></span>
                </div>
                <div class="divide-y divide-slate-800/70 max-h-[65vh] overflow-y-auto">
                    <?php if (empty($upcomingAppts)): ?>
                        <div class="p-8 text-center text-xs text-slate-500">No upcoming appointments booked yet.</div>
                    <?php else: ?>
                        <?php foreach ($upcomingAppts as $ap):
                            $isToday = ($ap['appointment_date'] === date('Y-m-d'));
                        ?>
                        <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 <?= $isToday ? 'bg-amber-500/5' : '' ?>">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-white text-sm"><?= htmlspecialchars($ap['customer_name']) ?></span>
                                    <?php if ($isToday): ?>
                                        <span class="px-1.5 py-0.5 rounded bg-amber-500 text-slate-950 text-[9px] font-bold uppercase">TODAY</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-xs font-mono text-amber-300 mt-0.5">
                                    <?= htmlspecialchars($ap['appointment_date']) ?> &bull; <?= $ap['appointment_time'] ? format_time_12h($ap['appointment_time']) : 'Time TBD' ?> &bull; <?= htmlspecialchars($ap['appointment_doctor'] ?: 'Dr. Indi') ?>
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    <?= htmlspecialchars($ap['phone']) ?> &bull; <?= htmlspecialchars($ap['treatment_interest'] ?: 'Consultation') ?>
                                </div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <?php if ($ap['stage'] === 'Appointment Booked'): ?>
                                    <form method="POST" action="crm.php">
                                        <input type="hidden" name="action" value="quick_stage">
                                        <input type="hidden" name="return_tab" value="appointments">
                                        <input type="hidden" name="lead_id" value="<?= $ap['id'] ?>">
                                        <input type="hidden" name="new_stage" value="Visited Clinic">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-purple-500/20 hover:bg-purple-500/30 text-purple-300 border border-purple-500/40 text-[11px] font-bold">
                                            Mark Visited
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <button onclick='openEditLeadModal(<?= json_encode($ap, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'
                                        class="px-3 py-1.5 rounded-lg bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 border border-emerald-500/40 text-[11px] font-bold">
                                    Record Purchase
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Due / Overdue Follow-ups -->
            <div class="bg-slate-900/75 border border-rose-500/30 rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-slate-800 flex items-center justify-between bg-rose-950/20">
                    <h3 class="font-serif font-bold text-white text-sm"><i class="fa-solid fa-bell text-rose-400 mr-2"></i>Follow-ups Due Today &amp; Overdue</h3>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-500/20 text-rose-300"><?= count($overdueFollowups) ?></span>
                </div>
                <div class="divide-y divide-slate-800/70 max-h-[65vh] overflow-y-auto">
                    <?php if (empty($overdueFollowups)): ?>
                        <div class="p-8 text-center text-xs text-slate-500">All caught up! No overdue follow-ups.</div>
                    <?php else: ?>
                        <?php foreach ($overdueFollowups as $fu):
                            $waNum = crm_normalize_phone($fu['phone']);
                        ?>
                        <div class="p-4 flex items-center justify-between gap-3">
                            <div>
                                <div class="font-semibold text-white text-sm"><?= htmlspecialchars($fu['customer_name']) ?></div>
                                <div class="text-xs font-mono text-rose-300 mt-0.5">Due: <?= htmlspecialchars($fu['next_followup_date']) ?> &bull; Stage: <?= htmlspecialchars($fu['stage']) ?></div>
                                <div class="text-[11px] text-slate-400 mt-0.5"><?= htmlspecialchars($fu['phone']) ?> &bull; <?= htmlspecialchars($fu['treatment_interest'] ?: 'General') ?></div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <?php if ($waNum): ?>
                                    <a href="https://wa.me/<?= htmlspecialchars($waNum) ?>" target="_blank" rel="noopener noreferrer" class="px-2.5 py-1.5 rounded-lg bg-emerald-500/20 text-emerald-300 text-xs"><i class="fa-brands fa-whatsapp"></i></a>
                                <?php endif; ?>
                                <button onclick='openEditLeadModal(<?= json_encode($fu, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'
                                        class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-gold-300 text-[11px] font-bold">Update</button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <!-- ====================================================== -->
    <!-- TAB 4: REVENUE & CONVERSION REPORTS                    -->
    <!-- ====================================================== -->
    <?php elseif ($activeTab === 'reports'): ?>
        <!-- Visual 6-Stage Funnel -->
        <div class="bg-slate-900/75 border border-slate-800 rounded-2xl p-6 space-y-4">
            <h3 class="font-serif font-bold text-white text-base">Lead-to-Revenue Conversion Funnel</h3>
            <div class="space-y-3">
                <?php
                $funnelSteps = [
                    ['1. Total Inquiries Captured', $totalLeads, 100, 'bg-sky-500'],
                    ['2. Qualified Leads', $cntQualified, $pctQual, 'bg-indigo-500'],
                    ['3. Appointments Booked', $cntBooked, $pctBooked, 'bg-amber-500'],
                    ['4. Visited Clinic', $cntVisited, $totalLeads > 0 ? round(($cntVisited / $totalLeads) * 100, 1) : 0, 'bg-purple-500'],
                    ['5. Treatment Purchased', $cntPurchased, $pctPurchased, 'bg-emerald-500'],
                    ['6. Not Qualified', $cntNotQual, $totalLeads > 0 ? round(($cntNotQual / $totalLeads) * 100, 1) : 0, 'bg-rose-500'],
                ];
                foreach ($funnelSteps as [$fLabel, $fCount, $fPct, $fBar]):
                ?>
                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <span class="text-slate-200 font-medium"><?= $fLabel ?></span>
                        <span class="font-mono text-slate-300"><strong><?= $fCount ?></strong> (<?= $fPct ?>%)</span>
                    </div>
                    <div class="w-full h-2.5 bg-slate-950 rounded-full overflow-hidden border border-slate-800">
                        <div class="h-full <?= $fBar ?> rounded-full transition-all" style="width: <?= min(100, max($fCount > 0 ? 3 : 0, $fPct)) ?>%"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Source Performance Table -->
        <div class="bg-slate-900/75 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="p-4 border-b border-slate-800">
                <h3 class="font-serif font-bold text-white text-base">Conversion &amp; Revenue by Lead Source (Facebook, Instagram, WhatsApp, Phone Call)</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-300">
                    <thead class="bg-slate-950/70 text-[11px] uppercase text-slate-400 border-b border-slate-800">
                        <tr>
                            <th class="py-3 px-4">Lead Source</th>
                            <th class="py-3 px-4">Total Leads</th>
                            <th class="py-3 px-4">Qualified</th>
                            <th class="py-3 px-4">Booked</th>
                            <th class="py-3 px-4">Visited</th>
                            <th class="py-3 px-4">Purchased</th>
                            <th class="py-3 px-4">Conv %</th>
                            <th class="py-3 px-4 text-right">Revenue (LKR)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60 font-mono">
                        <?php foreach ($sourceStats as $sName => $st):
                            $conv = $st['leads'] > 0 ? round(($st['purchased'] / $st['leads']) * 100, 1) : 0;
                            [$srcCls, $srcIco] = crm_source_badge($sName);
                        ?>
                        <tr class="hover:bg-slate-800/30">
                            <td class="py-3 px-4 font-sans">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold border <?= $srcCls ?>">
                                    <i class="<?= $srcIco ?>"></i> <?= htmlspecialchars($sName) ?>
                                </span>
                            </td>
                            <td class="py-3 px-4 text-white font-bold"><?= $st['leads'] ?></td>
                            <td class="py-3 px-4 text-indigo-300"><?= $st['qualified'] ?></td>
                            <td class="py-3 px-4 text-amber-300"><?= $st['booked'] ?></td>
                            <td class="py-3 px-4 text-purple-300"><?= $st['visited'] ?></td>
                            <td class="py-3 px-4 text-emerald-300 font-bold"><?= $st['purchased'] ?></td>
                            <td class="py-3 px-4 text-gold-300"><?= $conv ?>%</td>
                            <td class="py-3 px-4 text-right font-bold text-emerald-400">LKR <?= number_format($st['revenue'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Campaign Performance & Top Treatments -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-slate-900/75 border border-slate-800 rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-slate-800">
                    <h3 class="font-serif font-bold text-white text-base">Campaign ROI &amp; Conversion Breakdown</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-slate-300">
                        <thead class="bg-slate-950/70 text-[11px] uppercase text-slate-400 border-b border-slate-800">
                            <tr>
                                <th class="py-3 px-4">Campaign Name</th>
                                <th class="py-3 px-4">Leads</th>
                                <th class="py-3 px-4">Qualified</th>
                                <th class="py-3 px-4">Booked</th>
                                <th class="py-3 px-4">Purchased</th>
                                <th class="py-3 px-4 text-right">Revenue (LKR)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/60 font-mono">
                            <?php if (empty($campaignStats)): ?>
                                <tr><td colspan="6" class="text-center py-8 text-slate-500 font-sans">No campaign data recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($campaignStats as $cName => $cs): ?>
                                <tr>
                                    <td class="py-3 px-4 font-sans font-medium text-white"><?= htmlspecialchars($cName) ?></td>
                                    <td class="py-3 px-4"><?= $cs['leads'] ?></td>
                                    <td class="py-3 px-4 text-indigo-300"><?= $cs['qualified'] ?></td>
                                    <td class="py-3 px-4 text-amber-300"><?= $cs['booked'] ?></td>
                                    <td class="py-3 px-4 text-emerald-300 font-bold"><?= $cs['purchased'] ?></td>
                                    <td class="py-3 px-4 text-right font-bold text-emerald-400">LKR <?= number_format($cs['revenue'], 0) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-slate-900/75 border border-slate-800 rounded-2xl overflow-hidden">
                <div class="p-4 border-b border-slate-800">
                    <h3 class="font-serif font-bold text-white text-base">Top Purchased Treatments</h3>
                </div>
                <div class="p-4 space-y-3">
                    <?php if (empty($treatmentRevStats)): ?>
                        <p class="text-xs text-slate-500 text-center py-6">No treatment purchases recorded in this period yet.</p>
                    <?php else: ?>
                        <?php foreach ($treatmentRevStats as $tName => $ts): ?>
                        <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-xs font-semibold text-white truncate"><?= htmlspecialchars($tName) ?></div>
                                <div class="text-[10px] text-slate-400"><?= $ts['count'] ?> purchase(s)</div>
                            </div>
                            <div class="text-xs font-mono font-bold text-emerald-400 shrink-0">LKR <?= number_format($ts['revenue'], 0) ?></div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <!-- ====================================================== -->
    <!-- TAB 5: META CONVERSIONS API (CAPI) & WEBHOOK SETTINGS  -->
    <!-- ====================================================== -->
    <?php elseif ($activeTab === 'meta'): ?>
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Left: Meta CAPI Settings Form -->
            <div class="lg:col-span-7 bg-slate-900/75 border border-slate-800 rounded-2xl p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-slate-800 pb-4">
                    <div>
                        <h3 class="font-serif font-bold text-white text-base"><i class="fa-brands fa-meta text-blue-400 mr-2"></i>Meta Conversions API (CAPI) Settings</h3>
                        <p class="text-xs text-slate-400 mt-0.5">Automatically send Qualified Leads, Appointments, Clinic Visits &amp; Purchases back to Meta Ads to lower ad cost.</p>
                    </div>
                </div>

                <form method="POST" action="crm.php" class="space-y-4">
                    <input type="hidden" name="action" value="save_meta_settings">
                    <input type="hidden" name="return_tab" value="meta">

                    <label class="flex items-center gap-3 p-3.5 rounded-xl bg-blue-950/25 border border-blue-500/30 cursor-pointer">
                        <input type="checkbox" name="crm_meta_capi_enabled" value="1" <?= $metaEnabled ? 'checked' : '' ?> class="w-4 h-4 rounded text-blue-500 bg-slate-900 border-slate-700">
                        <div>
                            <span class="text-xs font-bold text-blue-300 block">Enable Automatic Meta Conversions API Sync</span>
                            <span class="text-[11px] text-slate-400">When enabled, moving a lead to any checked stage below automatically fires a hashed CAPI event to Meta.</span>
                        </div>
                    </label>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Meta Pixel / Dataset ID *</label>
                            <input type="text" name="crm_meta_pixel_id" value="<?= htmlspecialchars($metaPixelId) ?>" placeholder="e.g. 123456789012345"
                                   class="w-full px-3.5 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white font-mono focus:border-gold-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Test Event Code (Optional)</label>
                            <input type="text" name="crm_meta_test_event_code" value="<?= htmlspecialchars($metaTestCode) ?>" placeholder="e.g. TEST48219 (clear for live)"
                                   class="w-full px-3.5 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white font-mono focus:border-gold-500 focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                            Conversions API Access Token <?= $metaTokenSet ? '<span class="text-emerald-400">(Saved: ' . htmlspecialchars($metaTokenPreview) . ' — paste new to replace)</span>' : '' ?>
                        </label>
                        <input type="password" name="crm_meta_capi_token" placeholder="<?= $metaTokenSet ? '•••••••••••••••••••••••• (Saved)' : 'Paste Meta Events Manager Access Token (EAA...)' ?>"
                               class="w-full px-3.5 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white font-mono focus:border-gold-500 focus:outline-none">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Webhook Verify Token</label>
                            <input type="text" name="crm_meta_webhook_verify_token" value="<?= htmlspecialchars($metaVerifyToken) ?>"
                                   class="w-full px-3.5 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-gold-300 font-mono focus:border-gold-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                                Page Access Token <?= $metaPageTokSet ? '<span class="text-emerald-400">(Saved)</span>' : '<span class="text-slate-500">(For Lead Ads Auto-Fetch)</span>' ?>
                            </label>
                            <input type="password" name="crm_meta_page_access_token" placeholder="<?= $metaPageTokSet ? '•••••••••••••••• (Saved)' : 'Paste Page Token (optional)' ?>"
                                   class="w-full px-3.5 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white font-mono focus:border-gold-500 focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-2">Stages That Auto-Fire Meta CAPI Events:</label>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <?php foreach (['New Inquiry' => 'Lead', 'Qualified Lead' => 'QualifiedLead', 'Appointment Booked' => 'Schedule', 'Visited Clinic' => 'ClinicVisit', 'Treatment Purchased' => 'Purchase (LKR)'] as $stK => $evLbl): ?>
                            <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-950 border border-slate-800 cursor-pointer text-xs">
                                <input type="checkbox" name="crm_meta_events[]" value="<?= htmlspecialchars($stK) ?>" <?= in_array($stK, $metaEnabledStages, true) ? 'checked' : '' ?> class="rounded text-gold-500 bg-slate-900 border-slate-700">
                                <span><strong class="text-slate-200 block"><?= htmlspecialchars($stK) ?></strong><span class="text-[10px] text-slate-500">→ <?= htmlspecialchars($evLbl) ?></span></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-800">
                        <button type="submit" class="px-5 py-2.5 rounded-xl text-xs font-bold text-slate-950 bg-gold-400 hover:bg-gold-500">
                            <i class="fa-solid fa-floppy-disk mr-1"></i> Save Meta Settings
                        </button>
                    </div>
                </form>

                <!-- Test CAPI Connection Button -->
                <form method="POST" action="crm.php" class="pt-3 border-t border-slate-800 flex items-center justify-between gap-3">
                    <input type="hidden" name="action" value="test_meta_capi">
                    <span class="text-xs text-slate-400">Verify your Pixel ID &amp; Token right now:</span>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-500 text-white">
                        <i class="fa-solid fa-paper-plane mr-1"></i> Send Test CAPI Event
                    </button>
                </form>
            </div>

            <!-- Right: Webhook Setup Guide -->
            <div class="lg:col-span-5 bg-slate-900/75 border border-slate-800 rounded-2xl p-6 space-y-4">
                <h3 class="font-serif font-bold text-white text-base"><i class="fa-solid fa-plug text-gold-400 mr-2"></i>Meta Webhook Setup (Lead Ads &amp; WhatsApp)</h3>
                <p class="text-xs text-slate-400 leading-relaxed">
                    Connect Facebook/Instagram Lead Ads &amp; WhatsApp Cloud API to auto-import every new lead straight into <strong>1. New Inquiry</strong>:
                </p>

                <div class="space-y-3 text-xs">
                    <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                        <span class="text-[10px] uppercase font-bold text-slate-500 block mb-1">Callback URL</span>
                        <code class="text-gold-300 break-all select-all"><?= htmlspecialchars($webhookUrl) ?></code>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                        <span class="text-[10px] uppercase font-bold text-slate-500 block mb-1">Verify Token</span>
                        <code class="text-emerald-300 select-all"><?= htmlspecialchars($metaVerifyToken) ?></code>
                    </div>
                </div>

                <ol class="list-decimal pl-5 space-y-2 text-xs text-slate-300 leading-relaxed pt-2">
                    <li>Open <strong>Meta Events Manager → Data Sources → Your Pixel → Settings</strong>, copy <strong>Dataset ID</strong> &amp; generate a <strong>Conversions API Access Token</strong>, then paste on the left.</li>
                    <li>For auto Facebook/IG Lead Ads: In <strong>Meta for Developers → Webhooks → Page</strong>, subscribe to <code class="text-gold-300">leadgen</code> using the Callback URL &amp; Verify Token above.</li>
                    <li>For auto WhatsApp Cloud API: Subscribe to <code class="text-emerald-300">messages</code> under <strong>WhatsApp Business Account</strong> with the exact same URL!</li>
                    <li>Website appointment bookings &amp; contact inquiries from <strong>sapphireaesthetic.com</strong> are already wired to auto-save here!</li>
                </ol>
            </div>
        </div>

        <!-- Live Meta CAPI & Webhook Delivery Log -->
        <div class="bg-slate-900/75 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="p-4 border-b border-slate-800 flex items-center justify-between">
                <h3 class="font-serif font-bold text-white text-sm">Recent Meta CAPI &amp; Webhook Activity Log</h3>
                <span class="text-[11px] text-slate-500">Last 40 events</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-300">
                    <thead class="bg-slate-950/70 text-[10px] uppercase text-slate-400 border-b border-slate-800">
                        <tr>
                            <th class="py-2.5 px-4">Time</th>
                            <th class="py-2.5 px-4">Direction</th>
                            <th class="py-2.5 px-4">Lead</th>
                            <th class="py-2.5 px-4">Event</th>
                            <th class="py-2.5 px-4">Status</th>
                            <th class="py-2.5 px-4">Meta Response</th>
                            <th class="py-2.5 px-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60 font-mono text-[11px]">
                        <?php if (empty($metaLogs)): ?>
                            <tr><td colspan="7" class="text-center py-8 text-slate-500 font-sans">No Meta events logged yet. Configure your Pixel ID &amp; click "Send Test CAPI Event".</td></tr>
                        <?php else: ?>
                            <?php foreach ($metaLogs as $ml): ?>
                            <tr>
                                <td class="py-2.5 px-4 text-slate-400 whitespace-nowrap"><?= htmlspecialchars($ml['created_at']) ?></td>
                                <td class="py-2.5 px-4">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] <?= $ml['direction'] === 'CAPI_OUT' ? 'bg-blue-500/15 text-blue-300' : 'bg-purple-500/15 text-purple-300' ?>"><?= htmlspecialchars($ml['direction']) ?></span>
                                </td>
                                <td class="py-2.5 px-4 font-sans text-white"><?= htmlspecialchars($ml['customer_name'] ?: 'System Test') ?></td>
                                <td class="py-2.5 px-4 text-gold-300"><?= htmlspecialchars($ml['event_name']) ?></td>
                                <td class="py-2.5 px-4">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold <?= $ml['status'] === 'Success' ? 'bg-emerald-500/20 text-emerald-300' : ($ml['status'] === 'Failed' ? 'bg-rose-500/20 text-rose-300' : 'bg-slate-800 text-slate-400') ?>">
                                        <?= htmlspecialchars($ml['status']) ?> <?= $ml['http_code'] ? '(' . $ml['http_code'] . ')' : '' ?>
                                    </span>
                                </td>
                                <td class="py-2.5 px-4 text-slate-300 max-w-md break-words whitespace-normal font-mono text-[10px]">
                                    <?php
                                    $rawResp = (string)($ml['response_body'] ?? '');
                                    $decResp = json_decode($rawResp, true);
                                    if (is_array($decResp) && !empty($decResp['error']['message'])) {
                                        echo '<span class="text-rose-300 font-semibold">' . htmlspecialchars($decResp['error']['message']) . '</span>';
                                        if (!empty($decResp['error']['error_user_msg'])) {
                                            echo '<div class="text-amber-300 mt-0.5">' . htmlspecialchars($decResp['error']['error_user_msg']) . '</div>';
                                        }
                                    } else {
                                        echo htmlspecialchars(substr($rawResp, 0, 260));
                                    }
                                    ?>
                                </td>
                                <td class="py-2.5 px-4 text-right">
                                    <?php if (!empty($ml['lead_id']) && $ml['direction'] === 'CAPI_OUT'): ?>
                                    <form method="POST" action="crm.php" class="inline">
                                        <input type="hidden" name="action" value="retry_meta_capi">
                                        <input type="hidden" name="lead_id" value="<?= (int)$ml['lead_id'] ?>">
                                        <button type="submit" class="px-2 py-1 rounded bg-slate-800 hover:bg-blue-600 text-slate-200 text-[10px]">Retry</button>
                                    </form>
                                    <?php endif; ?>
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

<!-- ====================================================== -->
<!-- MODAL: ADD / EDIT LEAD                                 -->
<!-- ====================================================== -->
<div id="leadModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/85 backdrop-blur-sm hidden overflow-y-auto">
    <div class="relative w-full max-w-3xl bg-slate-900 border border-slate-800 rounded-2xl p-6 sm:p-8 shadow-2xl my-8">
        <div class="flex items-center justify-between pb-4 border-b border-slate-800 mb-5">
            <h3 id="leadModalTitle" class="text-lg font-serif font-bold text-white">Add New Lead / Log Inquiry</h3>
            <button type="button" onclick="closeLeadModal()" class="text-slate-400 hover:text-white p-2"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form method="POST" action="crm.php" class="space-y-4">
            <input type="hidden" name="action" id="l_action" value="create_lead">
            <input type="hidden" name="lead_id" id="l_id" value="">
            <input type="hidden" name="return_tab" value="<?= htmlspecialchars($activeTab) ?>">

            <!-- 1. Customer Details -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Customer Name *</label>
                    <input type="text" name="customer_name" id="l_name" required placeholder="e.g. Dilini Perera"
                           class="w-full px-3 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white focus:border-gold-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Phone Number *</label>
                    <input type="text" name="phone" id="l_phone" required placeholder="077XXXXXXX"
                           class="w-full px-3 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white font-mono focus:border-gold-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Email (Optional)</label>
                    <input type="email" name="email" id="l_email" placeholder="client@email.com"
                           class="w-full px-3 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white focus:border-gold-500 focus:outline-none">
                </div>
            </div>

            <!-- 2. Lead Source + Campaign Tracking + Treatment Interest -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Lead Source *</label>
                    <select name="lead_source" id="l_source" class="w-full px-3 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white focus:border-gold-500 focus:outline-none">
                        <?php foreach ($sources as $s): ?>
                            <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Campaign Name</label>
                    <input type="text" name="campaign_name" id="l_campaign" list="campaignSuggestions" placeholder="e.g. Dec_HydraFacial_Colombo"
                           class="w-full px-3 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white focus:border-gold-500 focus:outline-none">
                    <datalist id="campaignSuggestions">
                        <?php foreach ($campaignsList as $cName): ?>
                            <option value="<?= htmlspecialchars($cName) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Treatment Interest</label>
                    <input type="text" name="treatment_interest" id="l_treatment_interest" list="treatmentSuggestions" placeholder="e.g. Medical HydraFacial Deluxe"
                           class="w-full px-3 py-2.5 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white focus:border-gold-500 focus:outline-none">
                    <datalist id="treatmentSuggestions">
                        <?php foreach ($treatmentsList as $tItem): ?>
                            <option value="<?= htmlspecialchars($tItem) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
            </div>

            <!-- 3. Lead Workflow Stage & Quality -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3.5 rounded-xl bg-slate-950/70 border border-slate-800">
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-gold-400 mb-1">Workflow Stage *</label>
                    <select name="stage" id="l_stage" onchange="syncLeadQualityFromStage()" class="w-full px-3 py-2.5 bg-slate-900 border border-slate-700 rounded-xl text-xs text-white font-semibold focus:border-gold-500 focus:outline-none">
                        <?php foreach ($stages as $i => $s): ?>
                            <option value="<?= htmlspecialchars($s) ?>"><?= ($i + 1) ?>. <?= htmlspecialchars($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Lead Quality</label>
                    <select name="lead_quality" id="l_quality" class="w-full px-3 py-2.5 bg-slate-900 border border-slate-700 rounded-xl text-xs text-white focus:border-gold-500 focus:outline-none">
                        <option value="Pending">Pending Review</option>
                        <option value="Qualified">Qualified</option>
                        <option value="Not Qualified">Not Qualified</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Not Qualified Reason</label>
                    <input type="text" name="not_qualified_reason" id="l_not_qual_reason" placeholder="e.g. Out of Colombo / No reply"
                           class="w-full px-3 py-2.5 bg-slate-900 border border-slate-700 rounded-xl text-xs text-white focus:border-gold-500 focus:outline-none">
                </div>
            </div>

            <!-- 4. Appointment Tracking -->
            <div class="p-3.5 rounded-xl bg-amber-950/15 border border-amber-500/25 space-y-2.5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-amber-300"><i class="fa-solid fa-calendar-check mr-1"></i>Appointment Tracking</div>
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-[10px] text-slate-400 mb-1">Appointment Date</label>
                        <input type="date" name="appointment_date" id="l_appt_date" class="w-full px-2.5 py-2 bg-slate-950 border border-slate-800 rounded-lg text-xs text-white font-mono">
                    </div>
                    <div>
                        <label class="block text-[10px] text-slate-400 mb-1">Time</label>
                        <input type="time" name="appointment_time" id="l_appt_time" class="w-full px-2.5 py-2 bg-slate-950 border border-slate-800 rounded-lg text-xs text-white font-mono">
                    </div>
                    <div>
                        <label class="block text-[10px] text-slate-400 mb-1">Doctor / Specialist</label>
                        <input type="text" name="appointment_doctor" id="l_appt_doctor" value="Dr. Indi (MBBS)" class="w-full px-2.5 py-2 bg-slate-950 border border-slate-800 rounded-lg text-xs text-white">
                    </div>
                    <div>
                        <label class="block text-[10px] text-slate-400 mb-1">Appointment Status</label>
                        <select name="appointment_status" id="l_appt_status" class="w-full px-2.5 py-2 bg-slate-950 border border-slate-800 rounded-lg text-xs text-white">
                            <option value="None">None</option>
                            <option value="Scheduled">Scheduled</option>
                            <option value="Visited">Visited</option>
                            <option value="No Show">No Show</option>
                            <option value="Rescheduled">Rescheduled</option>
                            <option value="Cancelled">Cancelled</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- 5. Treatment Purchased & Revenue -->
            <div class="p-3.5 rounded-xl bg-emerald-950/15 border border-emerald-500/25 space-y-2.5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-300"><i class="fa-solid fa-receipt mr-1"></i>Treatment Purchased &amp; Revenue (Sends Meta Purchase Event)</div>
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] text-slate-400 mb-1">Treatment Purchased</label>
                        <input type="text" name="treatment_purchased" id="l_treatment_purchased" list="treatmentSuggestions" placeholder="e.g. GFC Hair Package (4 Sessions)"
                               class="w-full px-2.5 py-2 bg-slate-950 border border-slate-800 rounded-lg text-xs text-white">
                    </div>
                    <div>
                        <label class="block text-[10px] text-slate-400 mb-1">Revenue (LKR)</label>
                        <input type="number" step="0.01" min="0" name="revenue_lkr" id="l_revenue" value="0"
                               class="w-full px-2.5 py-2 bg-slate-950 border border-slate-800 rounded-lg text-xs text-emerald-300 font-mono font-bold">
                    </div>
                    <div>
                        <label class="block text-[10px] text-slate-400 mb-1">Purchase Date</label>
                        <input type="date" name="purchase_date" id="l_purchase_date" class="w-full px-2.5 py-2 bg-slate-950 border border-slate-800 rounded-lg text-xs text-white font-mono">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[10px] text-slate-400 mb-1">Invoice / Receipt Ref</label>
                        <input type="text" name="invoice_ref" id="l_invoice_ref" placeholder="e.g. INV-2026-104" class="w-full px-2.5 py-2 bg-slate-950 border border-slate-800 rounded-lg text-xs text-white font-mono">
                    </div>
                    <div>
                        <label class="block text-[10px] text-slate-400 mb-1">Assigned Staff</label>
                        <select name="assigned_to" id="l_assigned_to" class="w-full px-2.5 py-2 bg-slate-950 border border-slate-800 rounded-lg text-xs text-white">
                            <?php foreach ($staffList as $stf): ?>
                                <option value="<?= (int)$stf['id'] ?>"><?= htmlspecialchars($stf['calling_name'] ?: $stf['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] text-slate-400 mb-1">Next Follow-up Date</label>
                        <input type="date" name="next_followup_date" id="l_followup_date" class="w-full px-2.5 py-2 bg-slate-950 border border-slate-800 rounded-lg text-xs text-white font-mono">
                    </div>
                </div>
            </div>

            <!-- Notes & Meta Lead ID -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Call / WhatsApp / Clinical Notes</label>
                    <textarea name="notes" id="l_notes" rows="2" placeholder="Client questions, preferred days, follow-up notes..."
                              class="w-full px-3 py-2 bg-slate-950 border border-slate-800 rounded-xl text-xs text-white focus:border-gold-500 focus:outline-none"></textarea>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Meta Lead ID / Ad Name</label>
                    <input type="text" name="meta_lead_id" id="l_meta_lead_id" placeholder="Auto-filled from Meta"
                           class="w-full px-3 py-2 bg-slate-950 border border-slate-800 rounded-xl text-xs text-slate-300 font-mono mb-2">
                    <input type="text" name="ad_name" id="l_ad_name" placeholder="Ad Name (Optional)"
                           class="w-full px-3 py-2 bg-slate-950 border border-slate-800 rounded-xl text-xs text-slate-300">
                </div>
            </div>

            <div class="flex items-center justify-between gap-3 pt-4 border-t border-slate-800">
                <div id="deleteLeadContainer" class="hidden">
                    <?php if ($isAdmin): ?>
                    <button type="button" onclick="confirmDeleteLead()" class="px-3.5 py-2 rounded-xl text-xs font-semibold text-rose-400 hover:bg-rose-500/15 border border-rose-500/30">
                        <i class="fa-solid fa-trash mr-1"></i> Delete Lead
                    </button>
                    <?php endif; ?>
                </div>
                <div class="flex items-center gap-3 ml-auto">
                    <button type="button" onclick="closeLeadModal()" class="px-4 py-2.5 rounded-xl text-xs font-medium text-slate-400 hover:bg-slate-800">Cancel</button>
                    <button type="submit" class="px-6 py-2.5 rounded-xl text-xs font-bold text-slate-950 bg-gold-400 hover:bg-gold-500 shadow-lg">Save Lead</button>
                </div>
            </div>
        </form>

        <?php if ($isAdmin): ?>
        <form method="POST" action="crm.php" id="deleteLeadForm" class="hidden">
            <input type="hidden" name="action" value="delete_lead">
            <input type="hidden" name="return_tab" value="<?= htmlspecialchars($activeTab) ?>">
            <input type="hidden" name="lead_id" id="del_lead_id" value="">
        </form>
        <?php endif; ?>
    </div>
</div>

<script>
const leadModal = document.getElementById('leadModal');

function syncLeadQualityFromStage() {
    const st = document.getElementById('l_stage').value;
    const qEl = document.getElementById('l_quality');
    const apEl = document.getElementById('l_appt_status');
    if (st === 'Not Qualified') {
        qEl.value = 'Not Qualified';
    } else if (st === 'New Inquiry') {
        qEl.value = 'Pending';
    } else {
        qEl.value = 'Qualified';
    }
    if (st === 'Appointment Booked' && apEl.value === 'None') apEl.value = 'Scheduled';
    if (st === 'Visited Clinic' || st === 'Treatment Purchased') apEl.value = 'Visited';
    if (st === 'Treatment Purchased' && !document.getElementById('l_purchase_date').value) {
        document.getElementById('l_purchase_date').value = '<?= date('Y-m-d') ?>';
    }
}

function openNewLeadModal(defaultSource = 'Phone Call') {
    document.getElementById('leadModalTitle').innerText = 'Add New Lead / Log Inquiry';
    document.getElementById('l_action').value = 'create_lead';
    document.getElementById('l_id').value = '';
    document.getElementById('l_name').value = '';
    document.getElementById('l_phone').value = '';
    document.getElementById('l_email').value = '';
    document.getElementById('l_source').value = defaultSource;
    document.getElementById('l_campaign').value = '';
    document.getElementById('l_ad_name').value = '';
    document.getElementById('l_treatment_interest').value = '';
    document.getElementById('l_stage').value = 'New Inquiry';
    document.getElementById('l_quality').value = 'Pending';
    document.getElementById('l_not_qual_reason').value = '';
    document.getElementById('l_appt_date').value = '';
    document.getElementById('l_appt_time').value = '';
    document.getElementById('l_appt_doctor').value = 'Dr. Indi (MBBS)';
    document.getElementById('l_appt_status').value = 'None';
    document.getElementById('l_treatment_purchased').value = '';
    document.getElementById('l_revenue').value = '0';
    document.getElementById('l_purchase_date').value = '';
    document.getElementById('l_invoice_ref').value = '';
    document.getElementById('l_assigned_to').value = '<?= (int)$user['id'] ?>';
    document.getElementById('l_followup_date').value = '';
    document.getElementById('l_notes').value = '';
    document.getElementById('l_meta_lead_id').value = '';
    document.getElementById('deleteLeadContainer').classList.add('hidden');
    leadModal.classList.remove('hidden');
}

function openEditLeadModal(lead) {
    document.getElementById('leadModalTitle').innerText = 'Edit Lead ' + (lead.lead_code || ('#' + lead.id));
    document.getElementById('l_action').value = 'update_lead';
    document.getElementById('l_id').value = lead.id;
    document.getElementById('l_name').value = lead.customer_name || '';
    document.getElementById('l_phone').value = lead.phone || '';
    document.getElementById('l_email').value = lead.email || '';
    document.getElementById('l_source').value = lead.lead_source || 'Phone Call';
    document.getElementById('l_campaign').value = lead.campaign_name || '';
    document.getElementById('l_ad_name').value = lead.ad_name || '';
    document.getElementById('l_treatment_interest').value = lead.treatment_interest || '';
    document.getElementById('l_stage').value = lead.stage || 'New Inquiry';
    document.getElementById('l_quality').value = lead.lead_quality || 'Pending';
    document.getElementById('l_not_qual_reason').value = lead.not_qualified_reason || '';
    document.getElementById('l_appt_date').value = lead.appointment_date || '';
    document.getElementById('l_appt_time').value = lead.appointment_time ? lead.appointment_time.substring(0, 5) : '';
    document.getElementById('l_appt_doctor').value = lead.appointment_doctor || 'Dr. Indi (MBBS)';
    document.getElementById('l_appt_status').value = lead.appointment_status || 'None';
    document.getElementById('l_treatment_purchased').value = lead.treatment_purchased || '';
    document.getElementById('l_revenue').value = lead.revenue_lkr || 0;
    document.getElementById('l_purchase_date').value = lead.purchase_date || '';
    document.getElementById('l_invoice_ref').value = lead.invoice_ref || '';
    if (lead.assigned_to) document.getElementById('l_assigned_to').value = lead.assigned_to;
    document.getElementById('l_followup_date').value = lead.next_followup_date || '';
    document.getElementById('l_notes').value = lead.notes || '';
    document.getElementById('l_meta_lead_id').value = lead.meta_lead_id || '';
    const delBox = document.getElementById('deleteLeadContainer');
    const delId = document.getElementById('del_lead_id');
    if (delBox && delId) {
        delId.value = lead.id;
        delBox.classList.remove('hidden');
    }
    leadModal.classList.remove('hidden');
}

function closeLeadModal() {
    leadModal.classList.add('hidden');
}

function confirmDeleteLead() {
    if (confirm('Permanently delete this lead from the CRM?')) {
        document.getElementById('deleteLeadForm').submit();
    }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
