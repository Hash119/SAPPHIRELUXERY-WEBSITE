<?php
/**
 * Sapphire Luxury Aesthetics - Complete Clinic OS Helper & Auto-Migrations
 * Covers: Clients EMR & Before/After Photos, Appointments & Rescheduling,
 *         Doctors Registry, Services Catalog, Inventory & Reorder Levels,
 *         POS Billing & Invoices, Daily Dashboard & Therapist Category Reports.
 */

function ensure_clinic_tables(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        // 1. Doctors Registry
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_doctors (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                title VARCHAR(150) NULL,
                specialty VARCHAR(150) NULL,
                slmc_reg VARCHAR(64) NULL,
                phone VARCHAR(40) NULL,
                email VARCHAR(150) NULL,
                consultation_fee DECIMAL(10,2) NOT NULL DEFAULT 2500.00,
                employee_id INT NULL,
                status ENUM('active','inactive') NOT NULL DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_doc_status (status),
                INDEX idx_doc_emp (employee_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 2. Treatments & Services Catalog (Categorized for POS & Therapist Reports)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_services (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(200) NOT NULL,
                category VARCHAR(100) NOT NULL DEFAULT 'Facial',
                default_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                duration_mins INT NOT NULL DEFAULT 45,
                status ENUM('active','inactive') NOT NULL DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_srv_cat (category),
                INDEX idx_srv_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 3. Clients Registry (Mandatory: full_name, phone, age, gender)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_clients (
                id INT AUTO_INCREMENT PRIMARY KEY,
                client_code VARCHAR(32) NOT NULL UNIQUE,
                full_name VARCHAR(180) NOT NULL,
                phone VARCHAR(40) NOT NULL,
                dob DATE NULL,
                age INT NOT NULL,
                gender ENUM('Male','Female') NOT NULL,
                address TEXT NULL,
                skin_type VARCHAR(80) NULL,
                allergies_notes TEXT NULL,
                registered_by_id INT NULL,
                registered_by_name VARCHAR(120) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_client_name (full_name),
                INDEX idx_client_phone (phone)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 4. Appointments Scheduler with Rescheduling & Multi-Therapist Support
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_appointments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                appointment_code VARCHAR(36) NOT NULL UNIQUE,
                client_id INT NOT NULL,
                service_id INT NULL,
                treatment_name VARCHAR(200) NOT NULL,
                treatment_category VARCHAR(100) NOT NULL DEFAULT 'Facial',
                handled_by_id INT NULL,
                handled_by_name VARCHAR(120) NOT NULL,
                doctor_id INT NULL,
                doctor_name VARCHAR(150) NULL,
                primary_therapist_id INT NULL,
                primary_therapist_name VARCHAR(150) NULL,
                additional_therapists_json TEXT NULL,
                appointment_date DATE NOT NULL,
                appointment_time TIME NOT NULL,
                placed_at DATETIME NOT NULL,
                status ENUM('Scheduled','Rescheduled','In Progress','Completed','Cancelled','No Show') NOT NULL DEFAULT 'Scheduled',
                is_rescheduled TINYINT(1) NOT NULL DEFAULT 0,
                reschedule_count INT NOT NULL DEFAULT 0,
                original_date DATE NULL,
                original_time TIME NULL,
                reschedule_reason VARCHAR(255) NULL,
                rescheduled_at DATETIME NULL,
                rescheduled_by VARCHAR(120) NULL,
                clinical_notes TEXT NULL,
                invoice_id INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_apt_date (appointment_date),
                INDEX idx_apt_client (client_id),
                INDEX idx_apt_doctor (doctor_id),
                INDEX idx_apt_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 5. Appointment Audit / Reschedule Logs
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_appointment_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                appointment_id INT NOT NULL,
                action_type VARCHAR(60) NOT NULL,
                old_details TEXT NULL,
                new_details TEXT NULL,
                reason VARCHAR(255) NULL,
                changed_by_name VARCHAR(120) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_aptlog_apt (appointment_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 6. Client Treatment Sessions (Journey History)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_client_treatments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                client_id INT NOT NULL,
                appointment_id INT NULL,
                treatment_date DATE NOT NULL,
                treatment_name VARCHAR(200) NOT NULL,
                treatment_category VARCHAR(100) NOT NULL DEFAULT 'Facial',
                doctor_id INT NULL,
                doctor_name VARCHAR(150) NULL,
                therapist_names VARCHAR(255) NULL,
                session_no INT NOT NULL DEFAULT 1,
                clinical_notes TEXT NULL,
                created_by_name VARCHAR(120) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ct_client_date (client_id, treatment_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 7. Client Before / After Clinical Photos
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_client_photos (
                id INT AUTO_INCREMENT PRIMARY KEY,
                client_id INT NOT NULL,
                client_treatment_id INT NULL,
                photo_type ENUM('Before','After','Progress') NOT NULL DEFAULT 'Before',
                photo_date DATE NOT NULL,
                treatment_name VARCHAR(200) NULL,
                caption VARCHAR(255) NULL,
                file_path VARCHAR(255) NOT NULL,
                uploaded_by_name VARCHAR(120) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_cp_client_date (client_id, photo_date),
                INDEX idx_cp_type (photo_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 8. Clinic Inventory with Reorder Level Thresholds
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_inventory (
                id INT AUTO_INCREMENT PRIMARY KEY,
                sku VARCHAR(64) NOT NULL UNIQUE,
                item_name VARCHAR(200) NOT NULL,
                category VARCHAR(100) NOT NULL DEFAULT 'Consumables',
                unit VARCHAR(40) NOT NULL DEFAULT 'pcs',
                current_stock DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                reorder_level DECIMAL(10,2) NOT NULL DEFAULT 5.00,
                cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                selling_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                supplier_name VARCHAR(150) NULL,
                expiry_date DATE NULL,
                status ENUM('active','inactive') NOT NULL DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_inv_cat (category),
                INDEX idx_inv_stock (current_stock, reorder_level)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 9. Inventory Stock Movement Logs
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_inventory_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                inventory_id INT NOT NULL,
                change_type ENUM('Stock In','Stock Out','POS Sale','Treatment Usage','Adjustment') NOT NULL,
                qty_change DECIMAL(10,2) NOT NULL,
                stock_before DECIMAL(10,2) NOT NULL,
                stock_after DECIMAL(10,2) NOT NULL,
                reference_no VARCHAR(80) NULL,
                notes VARCHAR(255) NULL,
                created_by_name VARCHAR(120) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_invlog_item (inventory_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 10. Clinic POS Invoices
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_invoices (
                id INT AUTO_INCREMENT PRIMARY KEY,
                invoice_no VARCHAR(40) NOT NULL UNIQUE,
                invoice_date DATE NOT NULL,
                client_id INT NULL,
                client_name VARCHAR(180) NOT NULL,
                client_phone VARCHAR(40) NULL,
                appointment_id INT NULL,
                doctor_id INT NULL,
                doctor_name VARCHAR(150) NULL,
                consultation_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                payment_method ENUM('Cash','Card','Bank Transfer','Split') NOT NULL DEFAULT 'Cash',
                cash_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                card_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                transfer_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                payment_ref VARCHAR(120) NULL,
                notes TEXT NULL,
                cashier_id INT NULL,
                cashier_name VARCHAR(120) NOT NULL,
                status ENUM('Paid','Void') NOT NULL DEFAULT 'Paid',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_inv_date (invoice_date),
                INDEX idx_inv_client (client_id),
                INDEX idx_inv_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 11. Clinic POS Invoice Line Items (Tracks Category + Therapist + Doctor per item!)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clinic_invoice_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                invoice_id INT NOT NULL,
                item_type ENUM('Treatment','Consultation','Product') NOT NULL DEFAULT 'Treatment',
                service_id INT NULL,
                inventory_id INT NULL,
                item_name VARCHAR(200) NOT NULL,
                category VARCHAR(100) NOT NULL DEFAULT 'Facial',
                doctor_id INT NULL,
                doctor_name VARCHAR(150) NULL,
                therapist_id INT NULL,
                therapist_name VARCHAR(150) NULL,
                qty DECIMAL(10,2) NOT NULL DEFAULT 1.00,
                unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                line_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                INDEX idx_ii_invoice (invoice_id),
                INDEX idx_ii_therapist (therapist_id, category),
                INDEX idx_ii_cat (category)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // One-time seed defaults if tables are completely empty
        seed_clinic_defaults($pdo);

        // One-time migration: set default consultation fee to Rs 2,500.00
        try {
            $chkMig = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'clinic_consult_fee_2500_v1' LIMIT 1");
            $chkMig->execute();
            if ($chkMig->fetchColumn() !== '1') {
                $pdo->exec("ALTER TABLE clinic_doctors MODIFY COLUMN consultation_fee DECIMAL(10,2) NOT NULL DEFAULT 2500.00");
                $pdo->exec("UPDATE clinic_doctors SET consultation_fee = 2500.00 WHERE consultation_fee IN (3500.00, 4000.00)");
                $pdo->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('clinic_consult_fee_2500_v1', '1') ON DUPLICATE KEY UPDATE setting_value = '1'");
            }
        } catch (Exception $ign) {}
    } catch (Exception $e) {
        // Silent in bootstrap; errors surfaced on clinic pages if needed
    }
}

function seed_clinic_defaults(PDO $pdo) {
    // Seed Doctors once if empty
    try {
        $docCount = (int)$pdo->query("SELECT COUNT(*) FROM clinic_doctors")->fetchColumn();
        if ($docCount === 0) {
            $ins = $pdo->prepare("INSERT INTO clinic_doctors (name, title, specialty, slmc_reg, consultation_fee, status) VALUES (?, ?, ?, ?, ?, 'active')");
            $defaultDocs = [
                ['Dr. Indi', 'MBBS (SL) · Clinical Director', 'Aesthetic Medicine & Dermatology', '', 2500.00],
                ['Dr. Gayanika', 'MBBS (SL) · Aesthetic Physician', 'Clinical Aesthetics, PRP & Laser', '', 2500.00],
                ['Dr. Lakdinee Samarasekera', 'MBBS · Fellowship in Aesthetic Medicine', 'Laser & Clinical Dermatology', '31122', 2500.00],
            ];
            foreach ($defaultDocs as $d) {
                $ins->execute($d);
            }
            // Auto-link Dr. Gayanika to existing employee record if name matches
            try {
                $empStmt = $pdo->query("SELECT id, name, calling_name FROM employees WHERE LOWER(name) LIKE '%gayanika%' OR LOWER(calling_name) LIKE '%gayanika%' LIMIT 1");
                $empRow = $empStmt->fetch();
                if ($empRow) {
                    $pdo->prepare("UPDATE clinic_doctors SET employee_id = ? WHERE name = 'Dr. Gayanika'")->execute([(int)$empRow['id']]);
                }
            } catch (Exception $ign) {}
        }
    } catch (Exception $e) {}

    // Seed Treatments / Services once if empty
    try {
        $srvCount = (int)$pdo->query("SELECT COUNT(*) FROM clinic_services")->fetchColumn();
        if ($srvCount === 0) {
            $ins = $pdo->prepare("INSERT INTO clinic_services (name, category, default_price, duration_mins, status) VALUES (?, ?, ?, ?, 'active')");
            $defaultServices = [
                ['Medical HydraFacial Deluxe', 'Facial', 15000.00, 60],
                ['Signature Glow Facial', 'Facial', 12000.00, 45],
                ['Clinical Acne & Scar Revision', 'Acne & Scars', 18000.00, 60],
                ['Medical Chemical Peel', 'Acne & Scars', 12500.00, 40],
                ['Targeted Melasma & Pigmentation Protocol', 'Pigmentation', 16000.00, 45],
                ['Hollywood Carbon Laser Peel', 'Laser', 15000.00, 40],
                ['Triple-Wavelength Laser Hair Removal', 'Laser', 12000.00, 45],
                ['Medical PRP Hair Follicle Regeneration', 'Hair / PRP & GFC', 18000.00, 50],
                ['Medical GFC (Growth Factor Concentrate) Hair Therapy', 'Hair / PRP & GFC', 28000.00, 50],
                ['Scalp Detox & Micro-Nutrient Meso Infusion', 'Hair / PRP & GFC', 12000.00, 45],
                ['Vampire Facial (PRP Skin Bio-Revitalization)', 'Anti-Aging & Injectables', 22000.00, 60],
                ['Anti-Wrinkle Botox & Dermal Fillers', 'Anti-Aging & Injectables', 45000.00, 45],
                ['Profhilo® Hyaluronic Skin Booster', 'Anti-Aging & Injectables', 65000.00, 35],
                ['Sapphire Royal IV Vitamin & Antioxidant Wellness', 'Body & Wellness', 20000.00, 45],
                ['Full Body Medical Polish & Radiance Ritual', 'Body & Wellness', 18500.00, 75],
                ['Medical Skin Tag, Mole & Wart Removal', 'Minor Dermatology', 10000.00, 30],
            ];
            foreach ($defaultServices as $s) {
                $ins->execute($s);
            }
        }
    } catch (Exception $e) {}

    // Seed Starter Inventory once if empty
    try {
        $invCount = (int)$pdo->query("SELECT COUNT(*) FROM clinic_inventory")->fetchColumn();
        if ($invCount === 0) {
            $ins = $pdo->prepare("INSERT INTO clinic_inventory (sku, item_name, category, unit, current_stock, reorder_level, cost_price, selling_price, supplier_name, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
            $defaultInv = [
                ['INV-PRP-01', 'Sterile PRP ACD-A Centrifugation Tubes', 'Laser & PRP Kits', 'tubes', 30, 10, 1200.00, 0.00, 'Medical Supplies LK'],
                ['INV-GFC-01', 'Autologous GFC Activation Kit (Single-Use)', 'Laser & PRP Kits', 'kits', 12, 5, 6500.00, 0.00, 'BioMed Aesthetics'],
                ['INV-HYD-01', 'HydraFacial Hyaluronic Peptide Serum (500ml)', 'Facial Serums & Peels', 'bottles', 6, 3, 9500.00, 0.00, 'DermaPro'],
                ['INV-CBN-01', 'Medical Carbon Laser Cream Gel', 'Facial Serums & Peels', 'tubes', 8, 3, 4200.00, 0.00, 'LaserMed Supplies'],
                ['INV-SPF-01', 'Clinical Broad-Spectrum SPF 50+ Sunscreen', 'Skincare Retail', 'bottles', 15, 5, 3200.00, 5800.00, 'Sapphire Boutique'],
                ['INV-VITC-01', 'Doctor-Prescribed Vitamin C + Niacinamide Serum', 'Skincare Retail', 'bottles', 10, 4, 4100.00, 7500.00, 'Sapphire Boutique'],
                ['INV-CON-01', 'Nitrile Clinical Examination Gloves (Box of 100)', 'Medical Supplies', 'boxes', 12, 4, 1800.00, 0.00, 'MedCare Colombo'],
            ];
            foreach ($defaultInv as $item) {
                $ins->execute($item);
            }
        }
    } catch (Exception $e) {}
}

/**
 * Standard Treatment Categories used across Appointments, POS & Therapist Reports
 */
function clinic_treatment_categories() {
    return [
        'Facial',
        'Acne & Scars',
        'Laser',
        'Hair / PRP & GFC',
        'Anti-Aging & Injectables',
        'Pigmentation',
        'Body & Wellness',
        'Minor Dermatology',
        'Consultation',
        'Other'
    ];
}

function clinic_inventory_categories() {
    return [
        'Consumables',
        'Injectables & Vials',
        'Facial Serums & Peels',
        'Laser & PRP Kits',
        'Skincare Retail',
        'Medical Supplies'
    ];
}

/**
 * Generate unique Client Code (CLI-0001)
 */
function clinic_next_client_code(PDO $pdo) {
    $maxId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM clinic_clients")->fetchColumn();
    return 'CLI-' . str_pad((string)($maxId + 1), 4, '0', STR_PAD_LEFT);
}

/**
 * Generate unique Appointment Code (APT-YYYYMMDD-001)
 */
function clinic_next_appointment_code(PDO $pdo) {
    $prefix = 'APT-' . date('Ymd') . '-';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM clinic_appointments WHERE appointment_code LIKE ?");
    $stmt->execute([$prefix . '%']);
    $n = (int)$stmt->fetchColumn() + 1;
    do {
        $code = $prefix . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
        $chk = $pdo->prepare("SELECT COUNT(*) FROM clinic_appointments WHERE appointment_code = ?");
        $chk->execute([$code]);
        if ((int)$chk->fetchColumn() === 0) return $code;
        $n++;
    } while (true);
}

/**
 * Generate unique Invoice Number (INV-YYYYMMDD-0001)
 */
function clinic_next_invoice_no(PDO $pdo) {
    $prefix = 'INV-' . date('Ymd') . '-';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM clinic_invoices WHERE invoice_no LIKE ?");
    $stmt->execute([$prefix . '%']);
    $n = (int)$stmt->fetchColumn() + 1;
    do {
        $no = $prefix . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
        $chk = $pdo->prepare("SELECT COUNT(*) FROM clinic_invoices WHERE invoice_no = ?");
        $chk->execute([$no]);
        if ((int)$chk->fetchColumn() === 0) return $no;
        $n++;
    } while (true);
}

/**
 * Format additional therapists list nicely ("Duminda, Nisali")
 */
function clinic_format_therapists($primaryName, $additionalJson = '') {
    $names = [];
    if (!empty($primaryName)) $names[] = trim($primaryName);
    if (!empty($additionalJson)) {
        $arr = json_decode($additionalJson, true);
        if (is_array($arr)) {
            foreach ($arr as $t) {
                $n = is_array($t) ? ($t['name'] ?? '') : (string)$t;
                $n = trim($n);
                if ($n !== '' && !in_array($n, $names, true)) {
                    $names[] = $n;
                }
            }
        }
    }
    return empty($names) ? '-' : implode(', ', $names);
}

/**
 * Count low-stock items at or below reorder level (for sidebar badge & dashboard)
 */
function clinic_low_stock_count(PDO $pdo) {
    try {
        return (int)$pdo->query("SELECT COUNT(*) FROM clinic_inventory WHERE status = 'active' AND current_stock <= reorder_level")->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Safe image upload helper for Client Before/After clinical photos
 */
function clinic_upload_client_photo(array $file, int $clientId, string $photoType) {
    if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'No valid image uploaded.'];
    }
    if (($file['size'] ?? 0) > 12 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Image exceeds 12MB limit.'];
    }
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed, true)) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, and WEBP photos are allowed.'];
    }
    $info = @getimagesize($file['tmp_name']);
    if ($info === false) {
        return ['ok' => false, 'error' => 'Uploaded file is not a valid image.'];
    }
    $uploadDir = __DIR__ . '/../uploads/client_photos';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }
    $safeType = strtolower(preg_replace('/[^a-z]/i', '', $photoType));
    $fname = 'cli_' . $clientId . '_' . $safeType . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    $dest = $uploadDir . '/' . $fname;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Failed to save photo on server.'];
    }
    return ['ok' => true, 'path' => 'uploads/client_photos/' . $fname];
}

/**
 * Format LKR currency cleanly
 */
function lkr($amount) {
    return 'LKR ' . number_format((float)$amount, 2);
}
