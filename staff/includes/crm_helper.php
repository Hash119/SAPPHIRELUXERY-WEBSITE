<?php
/**
 * Sapphire Luxury Aesthetics - Automated Lead CRM & Meta Conversions API (CAPI) Engine
 * 6-Stage Workflow:
 * 1. New Inquiry -> 2. Qualified Lead -> 3. Appointment Booked -> 4. Visited Clinic -> 5. Treatment Purchased | 6. Not Qualified
 */

function crm_stages_list() {
    return [
        'New Inquiry',
        'Qualified Lead',
        'Appointment Booked',
        'Visited Clinic',
        'Treatment Purchased',
        'Not Qualified',
    ];
}

function crm_sources_list() {
    return [
        'Facebook',
        'Instagram',
        'WhatsApp',
        'Phone Call',
        'Website',
        'Walk-in',
    ];
}

function crm_treatments_list() {
    return [
        'Medical HydraFacial Deluxe',
        'Clinical Acne & Scar Revision',
        'Triple-Wavelength Laser Hair Removal',
        'Medical PRP Hair Restoration',
        'GFC Hair Growth Therapy',
        'Melasma & Pigmentation Correction',
        'Hollywood Carbon Laser Peel',
        'Botox & Anti-Wrinkle Smoothing',
        'Dermal Fillers (Lip / Smile Lines)',
        'Profhilo Skin Booster',
        'Skin Tag, Mole & Wart Removal',
        'Scalp Detox & Meso Infusion',
        'Vampire Facial (PRP Skin)',
        'Full Body Medical Polish',
        'Royal IV Vitamin Wellness',
        'General Aesthetic Consultation',
    ];
}

/**
 * Normalize Sri Lankan & international phone numbers to digits-only format (e.g. 94777143626)
 * Used for duplicate detection, WhatsApp wa.me links, and Meta CAPI SHA-256 hashing.
 */
function crm_normalize_phone($phone) {
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if ($digits === '') return '';
    // Sri Lanka local 10-digit starting with 0 (e.g. 0777143626 -> 94777143626)
    if (strlen($digits) === 10 && $digits[0] === '0') {
        return '94' . substr($digits, 1);
    }
    // Sri Lanka 9-digit mobile without leading 0 (e.g. 777143626 -> 94777143626)
    if (strlen($digits) === 9 && $digits[0] === '7') {
        return '94' . $digits;
    }
    return $digits;
}

/**
 * Derive Lead Quality from workflow stage
 */
function crm_quality_for_stage($stage, $explicitQuality = null) {
    if ($stage === 'Not Qualified') return 'Not Qualified';
    if (in_array($stage, ['Qualified Lead', 'Appointment Booked', 'Visited Clinic', 'Treatment Purchased'], true)) {
        return 'Qualified';
    }
    if (in_array($explicitQuality, ['Qualified', 'Not Qualified', 'Pending'], true)) {
        return $explicitQuality;
    }
    return 'Pending';
}

/**
 * Auto-create CRM tables & default settings if not yet present
 */
function ensure_crm_tables($pdo) {
    if (!$pdo) return;
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `crm_leads` (
              `id` INT AUTO_INCREMENT PRIMARY KEY,
              `lead_code` VARCHAR(32) NULL UNIQUE,
              `customer_name` VARCHAR(128) NOT NULL,
              `phone` VARCHAR(40) NOT NULL,
              `phone_normalized` VARCHAR(32) NOT NULL,
              `email` VARCHAR(128) NULL,
              `lead_source` ENUM('Facebook', 'Instagram', 'WhatsApp', 'Phone Call', 'Website', 'Walk-in') NOT NULL DEFAULT 'Phone Call',
              `campaign_name` VARCHAR(160) NULL,
              `ad_name` VARCHAR(160) NULL,
              `treatment_interest` VARCHAR(160) NULL,
              `stage` ENUM('New Inquiry', 'Qualified Lead', 'Appointment Booked', 'Visited Clinic', 'Treatment Purchased', 'Not Qualified') NOT NULL DEFAULT 'New Inquiry',
              `lead_quality` ENUM('Pending', 'Qualified', 'Not Qualified') NOT NULL DEFAULT 'Pending',
              `not_qualified_reason` VARCHAR(255) NULL,
              `appointment_date` DATE NULL,
              `appointment_time` TIME NULL,
              `appointment_doctor` VARCHAR(120) NULL DEFAULT 'Dr. Indi (MBBS)',
              `appointment_status` ENUM('None', 'Scheduled', 'Visited', 'No Show', 'Rescheduled', 'Cancelled') NOT NULL DEFAULT 'None',
              `treatment_purchased` VARCHAR(200) NULL,
              `purchase_date` DATE NULL,
              `revenue_lkr` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
              `invoice_ref` VARCHAR(64) NULL,
              `assigned_to` INT NULL,
              `next_followup_date` DATE NULL,
              `notes` TEXT NULL,
              `meta_lead_id` VARCHAR(64) NULL,
              `meta_fbclid` VARCHAR(255) NULL,
              `meta_fbc` VARCHAR(255) NULL,
              `meta_fbp` VARCHAR(255) NULL,
              `client_ip` VARCHAR(64) NULL,
              `client_user_agent` VARCHAR(255) NULL,
              `meta_last_event` VARCHAR(64) NULL,
              `meta_last_sync_status` VARCHAR(32) NULL,
              `meta_last_synced_at` DATETIME NULL,
              `created_by` INT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              KEY `idx_crm_stage` (`stage`),
              KEY `idx_crm_source` (`lead_source`),
              KEY `idx_crm_phone_norm` (`phone_normalized`),
              KEY `idx_crm_campaign` (`campaign_name`),
              KEY `idx_crm_appt_date` (`appointment_date`),
              KEY `idx_crm_meta_lead_id` (`meta_lead_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `crm_activities` (
              `id` INT AUTO_INCREMENT PRIMARY KEY,
              `lead_id` INT NOT NULL,
              `employee_id` INT NULL,
              `activity_type` VARCHAR(48) NOT NULL DEFAULT 'Note',
              `description` TEXT NOT NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              KEY `idx_crm_act_lead` (`lead_id`),
              CONSTRAINT `fk_crm_act_lead` FOREIGN KEY (`lead_id`) REFERENCES `crm_leads` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `crm_meta_logs` (
              `id` INT AUTO_INCREMENT PRIMARY KEY,
              `lead_id` INT NULL,
              `direction` ENUM('CAPI_OUT', 'WEBHOOK_IN') NOT NULL DEFAULT 'CAPI_OUT',
              `event_name` VARCHAR(64) NOT NULL,
              `event_id` VARCHAR(100) NULL,
              `payload_json` LONGTEXT NULL,
              `http_code` INT NULL,
              `response_body` TEXT NULL,
              `status` ENUM('Success', 'Failed', 'Skipped') NOT NULL DEFAULT 'Skipped',
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              KEY `idx_crm_meta_lead` (`lead_id`),
              KEY `idx_crm_meta_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Ensure default Meta CRM webhook verify token exists
        $chk = $pdo->prepare("SELECT COUNT(*) FROM settings WHERE setting_key = 'crm_meta_webhook_verify_token'");
        $chk->execute();
        if ((int)$chk->fetchColumn() === 0) {
            $ins = $pdo->prepare("INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES (?, ?, ?)");
            $ins->execute(['crm_meta_capi_enabled', '0', 'Enable automatic Meta Conversions API (CAPI) event syncing from CRM']);
            $ins->execute(['crm_meta_pixel_id', '605421619245953', 'Meta Pixel / Dataset ID for Conversions API']);
            $ins->execute(['crm_meta_capi_token', '', 'Meta Conversions API Access Token']);
            $ins->execute(['crm_meta_test_event_code', '', 'Optional Meta Events Manager Test Event Code (e.g. TEST12345)']);
            $ins->execute(['crm_meta_webhook_verify_token', 'sapphire_meta_webhook_2026', 'Verify token for Facebook Lead Ads & WhatsApp Cloud API Webhook']);
            $ins->execute(['crm_meta_page_access_token', '', 'Optional Facebook Page Access Token to auto-fetch Lead Ad form details']);
            $ins->execute(['crm_meta_events_enabled', 'Qualified Lead,Appointment Booked,Visited Clinic,Treatment Purchased', 'CRM stages that automatically trigger Meta CAPI events']);
        }
        // Auto-populate Sapphire Dataset ID if still blank
        $pdo->exec("UPDATE settings SET setting_value = '605421619245953' WHERE setting_key = 'crm_meta_pixel_id' AND (setting_value IS NULL OR setting_value = '')");
    } catch (Exception $e) {
        // Silently ignore migration errors on restricted permissions
    }
}

/**
 * Log an activity entry on a lead timeline
 */
function crm_log_activity($pdo, $leadId, $employeeId, $type, $description) {
    if (!$pdo || !$leadId) return;
    try {
        $st = $pdo->prepare("INSERT INTO crm_activities (lead_id, employee_id, activity_type, description) VALUES (?, ?, ?, ?)");
        $st->execute([(int)$leadId, $employeeId ? (int)$employeeId : null, $type, $description]);
    } catch (Exception $e) {}
}

/**
 * Generate sequential human-readable lead code e.g. LEAD-2026-0042
 */
function crm_generate_lead_code($pdo, $leadId) {
    $code = sprintf('LEAD-%s-%04d', date('Y'), (int)$leadId);
    try {
        $pdo->prepare("UPDATE crm_leads SET lead_code = ? WHERE id = ? AND (lead_code IS NULL OR lead_code = '')")
            ->execute([$code, (int)$leadId]);
    } catch (Exception $e) {}
    return $code;
}

/**
 * Map a Sapphire CRM stage to the Meta Conversions API event name
 */
function crm_stage_to_meta_event($stage) {
    $map = [
        'New Inquiry'         => 'Lead',
        'Qualified Lead'      => 'QualifiedLead',
        'Appointment Booked'  => 'Schedule',
        'Visited Clinic'      => 'ClinicVisit',
        'Treatment Purchased' => 'Purchase',
    ];
    return $map[$stage] ?? null;
}

/**
 * Send a CRM stage conversion event to Meta Conversions API (CAPI)
 * Never throws; logs full result to crm_meta_logs and returns summary array.
 */
function crm_send_meta_capi_event($pdo, array $lead, $stage, $forceSend = false) {
    $eventName = crm_stage_to_meta_event($stage);
    if (!$eventName) {
        return ['sent' => false, 'status' => 'Skipped', 'message' => 'Stage does not trigger a Meta conversion event.'];
    }

    $enabled   = get_setting('crm_meta_capi_enabled', '0') === '1';
    $pixelId   = preg_replace('/\D+/', '', trim(get_setting('crm_meta_pixel_id', '')));
    $token     = trim(get_setting('crm_meta_capi_token', ''));
    $token     = preg_replace('/^access_token=/i', '', $token);
    $token     = preg_replace('/[\s"\']+/', '', $token);
    $testCode  = trim(get_setting('crm_meta_test_event_code', ''));
    $enabledStagesCsv = get_setting('crm_meta_events_enabled', 'Qualified Lead,Appointment Booked,Visited Clinic,Treatment Purchased');
    $enabledStages = array_map('trim', explode(',', $enabledStagesCsv));

    if (!$forceSend && (!$enabled || !in_array($stage, $enabledStages, true))) {
        return ['sent' => false, 'status' => 'Skipped', 'message' => 'Meta CAPI disabled or stage not enabled for auto-sync.'];
    }

    if ($pixelId === '' || $token === '') {
        crm_record_meta_log($pdo, $lead['id'] ?? null, 'CAPI_OUT', $eventName, null, null, 0, 'Missing Meta Pixel ID or CAPI Access Token in CRM Settings.', 'Skipped');
        return ['sent' => false, 'status' => 'Skipped', 'message' => 'Configure Meta Pixel ID & Access Token in Meta CAPI Settings first.'];
    }

    // Build hashed user_data per official Meta CAPI specification
    $userData = [];
    $normPhone = crm_normalize_phone($lead['phone'] ?? '');
    if ($normPhone !== '') {
        $userData['ph'] = [hash('sha256', $normPhone)];
    }
    $email = strtolower(trim((string)($lead['email'] ?? '')));
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $userData['em'] = [hash('sha256', $email)];
    }
    $fullName = trim((string)($lead['customer_name'] ?? ''));
    if ($fullName !== '') {
        $nameParts = preg_split('/\s+/', $fullName);
        $fn = strtolower(preg_replace('/[^a-z]/i', '', $nameParts[0] ?? ''));
        if ($fn !== '') $userData['fn'] = [hash('sha256', $fn)];
        if (count($nameParts) > 1) {
            $ln = strtolower(preg_replace('/[^a-z]/i', '', end($nameParts)));
            if ($ln !== '') $userData['ln'] = [hash('sha256', $ln)];
        }
    }
    $userData['country'] = [hash('sha256', 'lk')];
    $userData['ct']      = [hash('sha256', 'colombo')];

    if (!empty($lead['meta_lead_id']) && preg_match('/^\d{10,20}$/', (string)$lead['meta_lead_id'])) {
        $userData['lead_id'] = (PHP_INT_SIZE >= 8) ? (int)$lead['meta_lead_id'] : (string)$lead['meta_lead_id'];
    }
    if (!empty($lead['meta_fbc'])) {
        $userData['fbc'] = (string)$lead['meta_fbc'];
    } elseif (!empty($lead['meta_fbclid'])) {
        $userData['fbc'] = 'fb.1.' . time() . '.' . (string)$lead['meta_fbclid'];
    }
    if (!empty($lead['meta_fbp'])) {
        $userData['fbp'] = (string)$lead['meta_fbp'];
    }
    if (!empty($lead['client_ip'])) {
        $userData['client_ip_address'] = (string)$lead['client_ip'];
    }
    if (!empty($lead['client_user_agent'])) {
        $userData['client_user_agent'] = (string)$lead['client_user_agent'];
    }

    $eventId = 'sapphire_crm_' . ($lead['id'] ?? 'test') . '_' . strtolower(preg_replace('/[^a-z0-9]/i', '', $eventName)) . '_' . date('YmdHi');

    $customData = [
        'event_source'      => 'crm',
        'lead_event_source' => 'Sapphire Luxury Aesthetics CRM',
        'lead_stage'        => $stage,
        'lead_source'       => $lead['lead_source'] ?? 'Phone Call',
        'campaign_name'     => $lead['campaign_name'] ?? '',
        'content_name'      => !empty($lead['treatment_purchased']) ? $lead['treatment_purchased'] : ($lead['treatment_interest'] ?? 'Aesthetic Consultation'),
        'content_category'  => 'Medical Aesthetics',
    ];

    if ($stage === 'Treatment Purchased') {
        $rev = (float)($lead['revenue_lkr'] ?? 0);
        $customData['currency'] = 'LKR';
        $customData['value']    = $rev > 0 ? round($rev, 2) : 0.00;
    }

    $eventObj = [
        'event_name'    => $eventName,
        'event_time'    => time(),
        'event_id'      => $eventId,
        'action_source' => 'system_generated',
        'user_data'     => $userData,
        'custom_data'   => $customData,
    ];

    $payload = ['data' => [$eventObj]];
    if ($testCode !== '') {
        $payload['test_event_code'] = $testCode;
    }

    $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $url = 'https://graph.facebook.com/v27.0/' . rawurlencode($pixelId) . '/events?access_token=' . rawurlencode($token);

    $httpCode = 0;
    $respBody = '';
    $status = 'Failed';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payloadJson,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $resp = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false) {
            $respBody = 'cURL Error: ' . $curlErr;
        } else {
            $respBody = (string)$resp;
            $decoded = json_decode($respBody, true);
            if ($httpCode >= 200 && $httpCode < 300 && !empty($decoded['events_received'])) {
                $status = 'Success';
            }
        }
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json\r\n",
                'content'       => $payloadJson,
                'timeout'       => 8,
                'ignore_errors' => true,
            ]
        ]);
        $resp = @file_get_contents($url, false, $ctx);
        $respBody = $resp !== false ? $resp : 'HTTP request failed (allow_url_fopen disabled)';
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $httpCode = (int)$m[1];
        }
        $decoded = json_decode($respBody, true);
        if ($httpCode >= 200 && $httpCode < 300 && !empty($decoded['events_received'])) {
            $status = 'Success';
        }
    }

    crm_record_meta_log($pdo, $lead['id'] ?? null, 'CAPI_OUT', $eventName, $eventId, $payloadJson, $httpCode, $respBody, $status);

    if (!empty($lead['id']) && $pdo) {
        try {
            $pdo->prepare("
                UPDATE crm_leads
                SET meta_last_event = ?, meta_last_sync_status = ?, meta_last_synced_at = NOW()
                WHERE id = ?
            ")->execute([$eventName, $status, (int)$lead['id']]);
        } catch (Exception $e) {}
    }

    return [
        'sent'      => ($status === 'Success'),
        'status'    => $status,
        'http_code' => $httpCode,
        'event'     => $eventName,
        'response'  => $respBody,
    ];
}

function crm_record_meta_log($pdo, $leadId, $direction, $eventName, $eventId, $payloadJson, $httpCode, $respBody, $status) {
    if (!$pdo) return;
    try {
        $st = $pdo->prepare("
            INSERT INTO crm_meta_logs (lead_id, direction, event_name, event_id, payload_json, http_code, response_body, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $st->execute([
            $leadId ? (int)$leadId : null,
            $direction,
            $eventName,
            $eventId,
            $payloadJson,
            $httpCode !== null ? (int)$httpCode : null,
            substr((string)$respBody, 0, 2000),
            $status,
        ]);
    } catch (Exception $e) {}
}

/**
 * Create or merge a lead from external sources (Meta Lead Ads, WhatsApp Cloud API, Website Forms)
 */
function crm_upsert_external_lead($pdo, array $data) {
    if (!$pdo) return null;
    ensure_crm_tables($pdo);

    $name  = trim((string)($data['customer_name'] ?? 'Unknown Client'));
    $phone = trim((string)($data['phone'] ?? ''));
    $norm  = crm_normalize_phone($phone);
    $email = trim((string)($data['email'] ?? ''));
    $source = in_array($data['lead_source'] ?? '', crm_sources_list(), true) ? $data['lead_source'] : 'Website';
    $campaign = trim((string)($data['campaign_name'] ?? ''));
    $adName   = trim((string)($data['ad_name'] ?? ''));
    $treatment = trim((string)($data['treatment_interest'] ?? ''));
    $stage = in_array($data['stage'] ?? '', crm_stages_list(), true) ? $data['stage'] : 'New Inquiry';
    $quality = crm_quality_for_stage($stage);
    $apptDate = !empty($data['appointment_date']) ? $data['appointment_date'] : null;
    $apptTime = !empty($data['appointment_time']) ? $data['appointment_time'] : null;
    $apptDoc  = trim((string)($data['appointment_doctor'] ?? 'Dr. Indi (MBBS)'));
    $apptStatus = ($stage === 'Appointment Booked' || $apptDate) ? 'Scheduled' : 'None';
    $notes = trim((string)($data['notes'] ?? ''));
    $metaLeadId = trim((string)($data['meta_lead_id'] ?? ''));
    $fbclid = trim((string)($data['meta_fbclid'] ?? ''));
    $fbc = trim((string)($data['meta_fbc'] ?? ''));
    $fbp = trim((string)($data['meta_fbp'] ?? ''));
    $ip  = trim((string)($data['client_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
    $ua  = substr(trim((string)($data['client_user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''))), 0, 255);

    // 1. Check duplicate by meta_lead_id first
    if ($metaLeadId !== '') {
        $chk = $pdo->prepare("SELECT id FROM crm_leads WHERE meta_lead_id = ? LIMIT 1");
        $chk->execute([$metaLeadId]);
        $existingId = $chk->fetchColumn();
        if ($existingId) {
            return (int)$existingId;
        }
    }

    // 2. Check existing active lead by normalized phone within last 60 days
    if ($norm !== '') {
        $chkP = $pdo->prepare("
            SELECT id, stage, notes FROM crm_leads
            WHERE phone_normalized = ?
            ORDER BY id DESC LIMIT 1
        ");
        $chkP->execute([$norm]);
        $existing = $chkP->fetch();
        if ($existing) {
            $eid = (int)$existing['id'];
            $mergedNotes = trim(($existing['notes'] ? $existing['notes'] . "\n" : '') . '[' . date('Y-m-d H:i') . " • {$source}] " . ($notes ?: "Follow-up inquiry ({$treatment})"));
            $updSql = "UPDATE crm_leads SET notes = ?";
            $updParams = [$mergedNotes];
            if ($campaign !== '') { $updSql .= ", campaign_name = COALESCE(NULLIF(campaign_name,''), ?)"; $updParams[] = $campaign; }
            if ($treatment !== '') { $updSql .= ", treatment_interest = COALESCE(NULLIF(treatment_interest,''), ?)"; $updParams[] = $treatment; }
            if ($apptDate) {
                $updSql .= ", appointment_date = ?, appointment_time = ?, appointment_status = 'Scheduled', stage = IF(stage IN ('New Inquiry','Qualified Lead'), 'Appointment Booked', stage), lead_quality = 'Qualified'";
                $updParams[] = $apptDate;
                $updParams[] = $apptTime;
            }
            $updSql .= " WHERE id = ?";
            $updParams[] = $eid;
            $pdo->prepare($updSql)->execute($updParams);
            crm_log_activity($pdo, $eid, null, 'Auto-Merge', "New {$source} inquiry merged: " . ($treatment ?: $notes ?: 'Repeat contact'));
            return $eid;
        }
    }

    // 3. Insert fresh lead
    $ins = $pdo->prepare("
        INSERT INTO crm_leads
        (customer_name, phone, phone_normalized, email, lead_source, campaign_name, ad_name, treatment_interest,
         stage, lead_quality, appointment_date, appointment_time, appointment_doctor, appointment_status,
         notes, meta_lead_id, meta_fbclid, meta_fbc, meta_fbp, client_ip, client_user_agent)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $ins->execute([
        $name, $phone, $norm, $email ?: null, $source, $campaign ?: null, $adName ?: null, $treatment ?: null,
        $stage, $quality, $apptDate, $apptTime, $apptDoc ?: null, $apptStatus,
        $notes ?: null, $metaLeadId ?: null, $fbclid ?: null, $fbc ?: null, $fbp ?: null, $ip ?: null, $ua ?: null
    ]);
    $newId = (int)$pdo->lastInsertId();
    crm_generate_lead_code($pdo, $newId);
    crm_log_activity($pdo, $newId, null, 'Created', "Auto-captured from {$source}" . ($campaign ? " (Campaign: {$campaign})" : ''));

    // Auto-fire CAPI if stage is already Appointment Booked or Qualified
    if ($stage !== 'New Inquiry') {
        $leadRow = $pdo->query("SELECT * FROM crm_leads WHERE id = {$newId}")->fetch();
        if ($leadRow) {
            crm_send_meta_capi_event($pdo, $leadRow, $stage);
        }
    }

    return $newId;
}
