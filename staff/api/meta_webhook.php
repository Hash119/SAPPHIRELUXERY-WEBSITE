<?php
/**
 * Sapphire Luxury Aesthetics - Meta Webhook Receiver
 * Supports:
 * 1. Facebook & Instagram Lead Ads (object = "page", field = "leadgen")
 * 2. Official Meta WhatsApp Cloud API (object = "whatsapp_business_account", field = "messages")
 * Callback URL: https://staff.sapphireaesthetic.com/api/meta_webhook.php
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/crm_helper.php';

if (isset($pdo)) {
    ensure_crm_tables($pdo);
}

// ======================================================
// 1. META WEBHOOK VERIFICATION HANDSHAKE (GET)
// ======================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mode      = $_GET['hub_mode'] ?? $_GET['hub.mode'] ?? '';
    $token     = $_GET['hub_verify_token'] ?? $_GET['hub.verify_token'] ?? '';
    $challenge = $_GET['hub_challenge'] ?? $_GET['hub.challenge'] ?? '';

    $expectedToken = get_setting('crm_meta_webhook_verify_token', 'sapphire_meta_webhook_2026');
    if ($mode === 'subscribe' && $token !== '' && hash_equals($expectedToken, $token)) {
        header('Content-Type: text/plain; charset=utf-8');
        http_response_code(200);
        echo $challenge;
        exit;
    }

    http_response_code(403);
    echo 'Forbidden: Invalid verify token.';
    exit;
}

// ======================================================
// 2. INCOMING META WEBHOOK PAYLOAD (POST)
// ======================================================
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody, true);

if (!is_array($payload) || !isset($pdo)) {
    http_response_code(200);
    echo json_encode(['ok' => true, 'processed' => 0]);
    exit;
}

$object = $payload['object'] ?? '';
$processed = 0;

/**
 * Helper: Fetch full Lead Ad fields from Meta Graph API using stored Page Access Token
 */
function fetch_meta_leadgen_details($leadgenId, $pageToken) {
    if (!$leadgenId || !$pageToken) return null;
    $url = 'https://graph.facebook.com/v27.0/' . rawurlencode($leadgenId)
         . '?fields=id,created_time,ad_id,ad_name,adset_name,campaign_name,platform,field_data'
         . '&access_token=' . rawurlencode($pageToken);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($resp && $code >= 200 && $code < 300) {
            return json_decode($resp, true);
        }
    }
    return null;
}

try {
    // A. FACEBOOK / INSTAGRAM LEAD ADS
    if ($object === 'page' && !empty($payload['entry'])) {
        $pageToken = trim(get_setting('crm_meta_page_access_token', ''));

        foreach ($payload['entry'] as $entry) {
            foreach (($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? '') !== 'leadgen') continue;
                $val = $change['value'] ?? [];
                $leadgenId = (string)($val['leadgen_id'] ?? '');
                if ($leadgenId === '') continue;

                $name = 'Meta Lead #' . substr($leadgenId, -6);
                $phone = '';
                $email = '';
                $treatment = '';
                $campaignName = '';
                $adName = '';
                $leadSource = 'Facebook';
                $extraNotes = [];

                $graphData = fetch_meta_leadgen_details($leadgenId, $pageToken);
                if (is_array($graphData)) {
                    $campaignName = trim((string)($graphData['campaign_name'] ?? ''));
                    $adName = trim((string)($graphData['ad_name'] ?? ''));
                    $platform = strtolower((string)($graphData['platform'] ?? 'fb'));
                    $leadSource = ($platform === 'ig' || $platform === 'instagram') ? 'Instagram' : 'Facebook';

                    foreach (($graphData['field_data'] ?? []) as $fd) {
                        $fName = strtolower((string)($fd['name'] ?? ''));
                        $fVal  = trim((string)($fd['values'][0] ?? ''));
                        if ($fVal === '') continue;

                        if (in_array($fName, ['full_name', 'name', 'first_name'], true)) {
                            $name = $fVal;
                        } elseif (strpos($fName, 'phone') !== false || strpos($fName, 'mobile') !== false || strpos($fName, 'whatsapp') !== false) {
                            $phone = $fVal;
                        } elseif (strpos($fName, 'email') !== false) {
                            $email = $fVal;
                        } elseif (strpos($fName, 'treatment') !== false || strpos($fName, 'service') !== false || strpos($fName, 'interest') !== false) {
                            $treatment = $fVal;
                        } else {
                            $extraNotes[] = "{$fName}: {$fVal}";
                        }
                    }
                }

                $leadId = crm_upsert_external_lead($pdo, [
                    'customer_name'      => $name,
                    'phone'              => $phone ?: 'Pending (See Meta Lead ID)',
                    'email'              => $email,
                    'lead_source'        => $leadSource,
                    'campaign_name'      => $campaignName ?: 'Meta Lead Ad',
                    'ad_name'            => $adName,
                    'treatment_interest' => $treatment,
                    'stage'              => 'New Inquiry',
                    'meta_lead_id'       => $leadgenId,
                    'notes'              => !empty($extraNotes) ? implode(' | ', $extraNotes) : 'Auto-imported from Meta Lead Ad',
                ]);

                crm_record_meta_log($pdo, $leadId, 'WEBHOOK_IN', 'leadgen', $leadgenId, $rawBody, 200, "Lead #{$leadId} captured ({$leadSource})", 'Success');
                $processed++;
            }
        }
    }

    // B. OFFICIAL WHATSAPP CLOUD API MESSAGES (including Click-to-WhatsApp Ad Referrals!)
    elseif ($object === 'whatsapp_business_account' && !empty($payload['entry'])) {
        foreach ($payload['entry'] as $entry) {
            foreach (($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? '') !== 'messages') continue;
                $val = $change['value'] ?? [];
                $contacts = $val['contacts'] ?? [];
                $messages = $val['messages'] ?? [];
                if (empty($messages)) continue;

                $contactNames = [];
                foreach ($contacts as $ct) {
                    $waId = (string)($ct['wa_id'] ?? '');
                    if ($waId !== '') {
                        $contactNames[$waId] = trim((string)($ct['profile']['name'] ?? 'WhatsApp Client'));
                    }
                }

                foreach ($messages as $msg) {
                    $from = (string)($msg['from'] ?? '');
                    if ($from === '') continue;
                    $senderName = $contactNames[$from] ?? ('WhatsApp +' . $from);
                    $msgBody = trim((string)($msg['text']['body'] ?? ($msg['type'] ?? 'WhatsApp message')));

                    // Check Click-to-WhatsApp Meta Ad Referral
                    $ref = $msg['referral'] ?? [];
                    $campaignName = trim((string)($ref['headline'] ?? ($ref['source_id'] ?? '')));
                    $ctwaClid = trim((string)($ref['ctwa_clid'] ?? ''));

                    $leadId = crm_upsert_external_lead($pdo, [
                        'customer_name' => $senderName,
                        'phone'         => '+' . ltrim($from, '+'),
                        'lead_source'   => 'WhatsApp',
                        'campaign_name' => $campaignName,
                        'stage'         => 'New Inquiry',
                        'meta_fbclid'   => $ctwaClid,
                        'notes'         => 'WhatsApp: ' . substr($msgBody, 0, 500),
                    ]);

                    crm_record_meta_log($pdo, $leadId, 'WEBHOOK_IN', 'whatsapp_message', (string)($msg['id'] ?? ''), $rawBody, 200, "WhatsApp lead #{$leadId} synced", 'Success');
                    $processed++;
                }
            }
        }
    }
} catch (Exception $e) {
    crm_record_meta_log($pdo, null, 'WEBHOOK_IN', 'webhook_error', null, $rawBody, 500, $e->getMessage(), 'Failed');
}

http_response_code(200);
echo json_encode(['ok' => true, 'processed' => $processed]);
exit;
