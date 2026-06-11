<?php
session_start();

// Enforce admin session
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin_login.php');
    exit;
}

// Enforce employee session
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

$employee_id = trim($_GET['employee_id'] ?? '');
$claim_id = trim($_GET['id'] ?? '');

if ($employee_id === '' && $claim_id === '') {
    header('Location: login.php');
    exit;
}

$employee = null;
$claim = null;
$latest_claim = null;
$error_msg = '';
$is_eligible = false;
$eligibility_info = null;

$options = array(
    'http' => array(
        'timeout' => 5,
        'ignore_errors' => true
    )
);
$context = stream_context_create($options);

if ($employee_id !== '') {
    // New Form flow: fetch employee profile
    $url = 'http://127.0.0.1:5000/api/employee/' . urlencode($employee_id);
    $response_json = @file_get_contents($url, false, $context);
    
    if ($response_json === FALSE) {
        $error_msg = 'Unable to connect to the backend profile service. Please verify the Python Flask API is running.';
    } else {
        $data = json_decode($response_json, true);
        if (isset($data['success']) && $data['success'] === true) {
            $employee = $data['employee'];
            $latest_claim = $data['latest_claim'] ?? null;
        } else {
            $error_msg = $data['message'] ?? 'Error fetching employee details.';
        }
    }
    
    // Check eligibility limit
    if ($employee) {
        $check_url = 'http://127.0.0.1:5000/api/reimbursement/check/' . urlencode($employee_id);
        $check_json = @file_get_contents($check_url, false, $context);
        if ($check_json !== FALSE) {
            $eligibility_info = json_decode($check_json, true);
            $is_eligible = $eligibility_info['allowed'] ?? false;
        }
    }
    
    // Check if eligible
    if ($employee && !$is_eligible) {
        $last_applied_str = isset($eligibility_info['last_applied']) ? date('d-M-Y', strtotime($eligibility_info['last_applied'])) : 'N/A';
        $next_eligible_str = isset($eligibility_info['next_eligible']) ? date('d-M-Y', strtotime($eligibility_info['next_eligible'])) : 'N/A';
        $remaining_yrs = $eligibility_info['years_remaining'] ?? '5';
        $error_msg = "Employee is ineligible to apply. A claim was already made on $last_applied_str. Next eligible date is $next_eligible_str (Remaining: ~$remaining_yrs Years).";
    }
} else if ($claim_id !== '') {
    // Viewing existing claim (approved or draft)
    $url = 'http://127.0.0.1:5000/api/reimbursement/' . urlencode($claim_id);
    $response_json = @file_get_contents($url, false, $context);
    
    if ($response_json === FALSE) {
        $error_msg = 'Unable to connect to the backend service to fetch claim details. Please verify the Python Flask API is running.';
    } else {
        $data = json_decode($response_json, true);
        if (isset($data['success']) && $data['success'] === true) {
            $claim = $data['claim'];
        } else {
            $error_msg = $data['message'] ?? 'Error fetching reimbursement details from database.';
        }
    }
}

function escapeHtml($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>ICF - PCMO Recommendation & PDF Generation</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Noto+Serif:wght@500;600;700&display=swap" rel="stylesheet" />
    
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --ir-blue: #0a5490;
            --ir-blue-dark: #073b66;
            --ir-blue-light: #e8f1f8;
            --ir-saffron: #ff9933;
            --ir-green: #128807;
            --ir-green-light: #e8f7e8;
            --white: #ffffff;
            --bg-gray: #f4f6f9;
            --text-dark: #1f2937;
            --text-muted: #6b7280;
            --border-color: #d1d5db;
            --shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            --radius: 12px;
        }

        body {
            font-family: 'Outfit', sans-serif;
            background-color: var(--bg-gray);
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Top Government Banner */
        .gov-banner {
            background: #111827;
            color: rgba(255,255,255,0.85);
            font-size: 11px;
            padding: 6px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 500;
            border-bottom: 2px solid var(--ir-saffron);
        }
        .gov-banner-left {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .gov-banner-right a {
            color: rgba(255,255,255,0.85);
            text-decoration: none;
            margin-left: 12px;
        }
        .gov-banner-right a:hover {
            color: var(--ir-saffron);
        }

        /* Header */
        .portal-header {
            background: linear-gradient(to right, var(--ir-blue-dark), var(--ir-blue));
            color: var(--white);
            padding: 18px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 4px solid var(--ir-saffron);
        }
        .header-brand {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .header-logo-badge {
            width: 46px;
            height: 46px;
            background-color: var(--white);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--ir-blue);
            font-weight: 800;
            font-size: 13px;
            border: 2px solid var(--ir-saffron);
        }
        .header-titles h1 {
            font-family: 'Noto Serif', serif;
            font-size: 18px;
            font-weight: 700;
        }
        .header-titles p {
            font-size: 11px;
            color: rgba(255, 255, 255, 0.85);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .header-actions {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .user-greeting {
            text-align: right;
            font-size: 14px;
        }
        .user-greeting span {
            display: block;
            font-weight: 600;
            color: var(--ir-saffron);
        }

        /* Container */
        .workspace {
            max-width: 960px;
            width: 100%;
            margin: 32px auto;
            padding: 0 24px;
            flex-grow: 1;
        }

        .alert-error {
            background-color: #fef2f2;
            border-left: 4px solid #ef4444;
            color: #b91c1c;
            padding: 16px;
            border-radius: 8px;
            font-size: 14.5px;
            font-weight: 500;
            margin-bottom: 24px;
        }

        .panel {
            background-color: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border: 1px solid #e5e7eb;
            overflow: hidden;
            margin-bottom: 24px;
        }
        
        .panel-header {
            background-color: var(--ir-blue-light);
            border-bottom: 1.5px solid rgba(10, 84, 144, 0.15);
            padding: 18px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .panel-header h2 {
            font-size: 16px;
            font-weight: 700;
            color: var(--ir-blue-dark);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .panel-body {
            padding: 24px 32px;
        }

        /* Grid inputs */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
            margin-bottom: 24px;
        }
        @media(min-width: 600px) {
            .form-grid {
                grid-template-columns: 1fr 1fr;
            }
        }
        .form-grid-full {
            grid-column: 1 / -1;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }
        .form-group label {
            font-size: 13px;
            font-weight: 600;
            color: var(--ir-blue-dark);
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .form-group input, .form-group select, .form-group textarea {
            padding: 11px 14px;
            border: 1.5px solid var(--border-color);
            border-radius: 6px;
            font-size: 14px;
            font-family: inherit;
            color: var(--text-dark);
            background-color: #fafafa;
            transition: all 0.2s;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            border-color: var(--ir-blue);
            background-color: var(--white);
            outline: none;
            box-shadow: 0 0 0 3px rgba(10, 84, 144, 0.12);
        }

        .section-divider {
            grid-column: 1 / -1;
            border-top: 1px solid #e5e7eb;
            margin: 10px 0;
            padding-top: 15px;
        }
        .section-divider h3 {
            font-size: 14px;
            font-weight: 700;
            color: var(--ir-saffron);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Review Grid styling */
        .review-section {
            border-bottom: 1.5px solid #e5e7eb;
            padding-bottom: 20px;
            margin-bottom: 20px;
        }
        .review-section:last-of-type {
            border-bottom: none;
            padding-bottom: 0;
            margin-bottom: 0;
        }
        .review-section h3 {
            font-size: 13.5px;
            font-weight: 700;
            color: var(--ir-saffron);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 14px;
        }
        
        .review-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 16px;
        }
        @media(min-width: 600px) {
            .review-grid {
                grid-template-columns: 1fr 1fr;
            }
        }
        
        .review-item {
            display: flex;
            flex-direction: column;
        }
        .review-label {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }
        .review-value {
            font-size: 14.5px;
            font-weight: 500;
            color: var(--text-dark);
        }

        /* Signature block preview */
        .signature-preview-card {
            border: 1px solid var(--border-color);
            background-color: #fafafa;
            padding: 12px;
            border-radius: 6px;
            display: inline-block;
            margin-top: 6px;
        }
        .signature-preview-img {
            max-width: 280px;
            height: auto;
            border: 1px solid #e5e7eb;
            background-color: #ffffff;
            display: block;
        }

        /* Declaration box */
        .declaration-box {
            background-color: #fef8f2;
            border: 1px solid rgba(255, 153, 51, 0.25);
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 28px;
            font-size: 13.5px;
            line-height: 1.5;
            color: var(--ir-blue-dark);
        }
        .declaration-box strong {
            color: #b45309;
            font-weight: 700;
            display: block;
            margin-bottom: 6px;
        }

        /* Action buttons layout */
        .action-buttons {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            margin-top: 20px;
        }
        .btn-edit {
            flex: 1;
            min-width: 150px;
            padding: 14px;
            background-color: #e5e7eb;
            color: var(--text-dark);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 14.5px;
            font-weight: 700;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            text-align: center;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-edit:hover {
            background-color: #d1d5db;
        }
        
        .btn-generate {
            flex: 2;
            min-width: 250px;
            padding: 14px;
            background: linear-gradient(to right, var(--ir-green), #0d6e06);
            color: var(--white);
            border: none;
            border-radius: 8px;
            font-size: 14.5px;
            font-weight: 700;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 4px 10px rgba(18, 136, 7, 0.2);
            transition: all 0.2s;
        }
        .btn-generate:hover {
            background: linear-gradient(to right, #0d6e06, #094f04);
            box-shadow: 0 6px 14px rgba(18, 136, 7, 0.35);
            transform: translateY(-1px);
        }

        /* Loading overlay */
        .loader-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(10, 84, 144, 0.75);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            color: var(--white);
            flex-direction: column;
            gap: 16px;
        }
        .spinner {
            width: 48px;
            height: 48px;
            border: 4px solid rgba(255, 255, 255, 0.3);
            border-top: 4px solid var(--ir-saffron);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Success Dialog */
        .success-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(17, 24, 39, 0.85);
            z-index: 10000;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .success-card {
            background-color: var(--white);
            max-width: 500px;
            width: 100%;
            border-radius: 12px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.3);
            overflow: hidden;
            text-align: center;
            animation: slideUp 0.35s ease-out;
            border: 2px solid var(--ir-green);
        }
        @keyframes slideUp {
            from { transform: translateY(40px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .success-card-header {
            background-color: var(--ir-green-light);
            padding: 30px;
            color: var(--ir-green);
            border-bottom: 1px solid rgba(18, 136, 7, 0.15);
        }
        .success-checkmark-circle {
            width: 68px;
            height: 68px;
            background-color: var(--ir-green);
            color: var(--white);
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            font-weight: 700;
            margin-bottom: 14px;
            box-shadow: 0 4px 12px rgba(18, 136, 7, 0.3);
        }
        .success-card-header h2 {
            font-size: 20px;
            font-weight: 700;
        }
        .success-card-body {
            padding: 30px;
        }
        .success-card-body p {
            font-size: 14px;
            line-height: 1.5;
            color: #4b5563;
            margin-bottom: 24px;
        }
        .success-actions {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .btn-pdf-download {
            background-color: var(--ir-green);
            color: var(--white);
            text-decoration: none;
            padding: 12px;
            border-radius: 6px;
            font-size: 14.5px;
            font-weight: 700;
            display: block;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.2s;
        }
        .btn-pdf-download:hover {
            background-color: #0d6e06;
        }
        .btn-back-dashboard {
            background-color: var(--ir-blue);
            color: var(--white);
            text-decoration: none;
            padding: 12px;
            border-radius: 6px;
            font-size: 14.5px;
            font-weight: 700;
            display: block;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.2s;
        }
        .btn-back-dashboard:hover {
            background-color: var(--ir-blue-dark);
        }

        /* Footer */
        .footer {
            background-color: #111827;
            color: rgba(255, 255, 255, 0.6);
            text-align: center;
            padding: 20px 24px;
            font-size: 12px;
            border-top: 3px solid var(--ir-saffron);
            margin-top: auto;
        }
        .footer p {
            margin-bottom: 6px;
        }
        .footer-links a {
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            margin: 0 10px;
        }
        .footer-links a:hover {
            color: var(--ir-saffron);
        }
    </style>
</head>
<body>
    <!-- Top Gov Banner -->
    <div class="gov-banner">
        <div class="gov-banner-left">
            <span>GOVERNMENT OF INDIA</span>
            <span style="color: rgba(255,255,255,0.4)">|</span>
            <span>MINISTRY OF RAILWAYS</span>
        </div>
        <div class="gov-banner-right">
            <span style="color: rgba(255,255,255,0.7); margin-right: 15px;">Admin Session: <strong><?php echo escapeHtml($_SESSION['admin_username']); ?></strong></span>
            <a href="admin_logout.php" style="color: var(--ir-saffron); font-weight: 600;">Logout Admin</a>
        </div>
    </div>

    <!-- Official Portal Header -->
    <header class="portal-header">
        <div class="header-brand">
            <div class="header-logo-badge">ICF</div>
            <div class="header-titles">
                <h1>INTEGRAL COACH FACTORY</h1>
                <p>Employee Reimbursement Portal</p>
            </div>
        </div>
        <div class="header-actions">
            <div class="user-greeting">
                Welcome,
                <span><?php echo escapeHtml($employee['employee_name'] ?? ($claim['employee_name'] ?? '')); ?></span>
            </div>
        </div>
    </header>

    <!-- Main Workspace -->
    <main class="workspace">
        <?php if ($error_msg !== ''): ?>
            <div class="alert-error"><?php echo escapeHtml($error_msg); ?></div>
            <div class="action-buttons">
                <a href="login.php" class="btn-edit" style="background-color: var(--ir-blue); color: white; border: none; text-align: center; text-decoration: none;">Back to Lookup</a>
            </div>
        <?php endif; ?>

        <?php if ($employee && $error_msg === ''): ?>
            <!-- Page 3 Form: Recommendation inputs to generate Draft PDF -->
            <div class="panel">
                <div class="panel-header">
                    <h2>3. Enter Recommendation Details (PDF Generation Page)</h2>
                </div>
                <div class="panel-body">
                    <form id="recommendation-form">
                        <input type="hidden" name="employee_id" value="<?php echo escapeHtml($employee['employee_id']); ?>" />
                        
                        <div class="form-grid">
                            <!-- Section: Dependant/Patient Details -->
                            <div class="section-divider">
                                <h3>1. Patient & Employee Information</h3>
                            </div>
                            
                            <div class="form-group">
                                <label for="patient_name">Patient's Full Name, Gender & Age</label>
                                <input type="text" id="patient_name" name="patient_name" value="<?php echo escapeHtml($latest_claim['patient_name'] ?? ''); ?>" placeholder="e.g. Shri/Smt. C.YAMUNA BAI/F/79Yrs" required autocomplete="off" />
                            </div>

                            <div class="form-group">
                                <label for="out_patient_regn_no">Out Patient Regn. No</label>
                                <input type="text" id="out_patient_regn_no" name="out_patient_regn_no" value="<?php echo escapeHtml($latest_claim['out_patient_regn_no'] ?? ''); ?>" placeholder="e.g. 21901" required autocomplete="off" />
                            </div>
                            
                            <div class="form-group">
                                <label for="patient_relationship">Relationship to Employee</label>
                                <select id="patient_relationship" name="patient_relationship" required>
                                    <option value="" disabled <?php echo !isset($latest_claim['patient_relationship']) ? 'selected' : ''; ?>>Select Relationship</option>
                                    <option value="Self" <?php echo (isset($latest_claim['patient_relationship']) && $latest_claim['patient_relationship'] === 'Self') ? 'selected' : ''; ?>>Self (Employee)</option>
                                    <option value="Wife" <?php echo (isset($latest_claim['patient_relationship']) && $latest_claim['patient_relationship'] === 'Wife') ? 'selected' : ''; ?>>Wife</option>
                                    <option value="Husband" <?php echo (isset($latest_claim['patient_relationship']) && $latest_claim['patient_relationship'] === 'Husband') ? 'selected' : ''; ?>>Husband</option>
                                    <option value="Father" <?php echo (isset($latest_claim['patient_relationship']) && $latest_claim['patient_relationship'] === 'Father') ? 'selected' : ''; ?>>Father</option>
                                    <option value="Mother" <?php echo (isset($latest_claim['patient_relationship']) && $latest_claim['patient_relationship'] === 'Mother') ? 'selected' : ''; ?>>Mother</option>
                                    <option value="Son" <?php echo (isset($latest_claim['patient_relationship']) && $latest_claim['patient_relationship'] === 'Son') ? 'selected' : ''; ?>>Son (Dependent)</option>
                                    <option value="Daughter" <?php echo (isset($latest_claim['patient_relationship']) && $latest_claim['patient_relationship'] === 'Daughter') ? 'selected' : ''; ?>>Daughter (Dependent)</option>
                                    <option value="Other Dependant" <?php echo (isset($latest_claim['patient_relationship']) && $latest_claim['patient_relationship'] === 'Other Dependant') ? 'selected' : ''; ?>>Other Dependant</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="relhs_no">Employee/RELHS No.</label>
                                <input type="text" id="relhs_no" name="relhs_no" value="<?php echo escapeHtml($latest_claim['relhs_no'] ?? ''); ?>" placeholder="e.g. RE- 002302" required autocomplete="off" />
                            </div>

                            <div class="form-group">
                                <label for="token_no">Token No.</label>
                                <input type="text" id="token_no" name="token_no" value="<?php echo escapeHtml($latest_claim['token_no'] ?? ''); ?>" placeholder="e.g. 102 (Leave blank if none)" autocomplete="off" />
                            </div>

                            <div class="form-group">
                                <label for="basic_pay">Basic Pay (Rs.)</label>
                                <input type="number" step="0.01" id="basic_pay" name="basic_pay" value="<?php echo escapeHtml($latest_claim['basic_pay'] ?? $employee['basic_pay']); ?>" required autocomplete="off" />
                            </div>

                            <!-- Section: Diagnosis and Audiological details -->
                            <div class="section-divider">
                                <h3>2. Diagnosis & Audiological PTA Reports</h3>
                            </div>

                            <div class="form-group form-grid-full">
                                <label for="provisional_diagnosis">Provisional Diagnosis</label>
                                <input type="text" id="provisional_diagnosis" name="provisional_diagnosis" value="<?php echo escapeHtml($latest_claim['provisional_diagnosis'] ?? ''); ?>" placeholder="e.g. Bilateral Sensory Neural Hearing Loss" required autocomplete="off" />
                            </div>

                            <div class="form-group">
                                <label for="pta_reports_re">PTA Reports: RE (Right Ear)</label>
                                <input type="text" id="pta_reports_re" name="pta_reports_re" value="<?php echo escapeHtml($latest_claim['pta_reports_re'] ?? ''); ?>" placeholder="e.g. 55 dB" required autocomplete="off" />
                            </div>

                            <div class="form-group">
                                <label for="pta_reports_le">PTA Reports: LE (Left Ear)</label>
                                <input type="text" id="pta_reports_le" name="pta_reports_le" value="<?php echo escapeHtml($latest_claim['pta_reports_le'] ?? ''); ?>" placeholder="e.g. 60 dB" required autocomplete="off" />
                            </div>

                            <div class="form-group">
                                <label for="date_of_last_procurement">Date of Last Procurement</label>
                                <input type="text" id="date_of_last_procurement" name="date_of_last_procurement" value="<?php echo escapeHtml($latest_claim['date_of_last_procurement'] ?? ''); ?>" placeholder="e.g. 19/10/2015" required autocomplete="off" />
                            </div>

                            <div class="form-group">
                                <label for="recommendation">Recommendation</label>
                                <input type="text" id="recommendation" name="recommendation" value="<?php echo escapeHtml($latest_claim['recommendation'] ?? 'Referred for procuring Hearing Aid'); ?>" placeholder="Recommendation details" required autocomplete="off" />
                            </div>

                            <!-- Section: Patient Contact and Address -->
                            <div class="section-divider">
                                <h3>3. Patient Contact & Address</h3>
                            </div>

                            <div class="form-group">
                                <label for="patient_mobile">Patient Mobile Number</label>
                                <input type="text" id="patient_mobile" name="patient_mobile" value="<?php echo escapeHtml($latest_claim['patient_mobile'] ?? $employee['contact_number']); ?>" placeholder="Enter 10-digit mobile number" required autocomplete="off" />
                            </div>

                            <div class="form-group form-grid-full">
                                <label for="patient_address">Patient Address</label>
                                <textarea id="patient_address" name="patient_address" rows="3" required><?php echo escapeHtml($latest_claim['patient_address'] ?? $employee['address']); ?></textarea>
                            </div>
                        </div>

                        <div class="action-buttons">
                            <a href="login.php" class="btn-edit" style="line-height: 1.4; text-decoration: none;">Cancel Lookup</a>
                            <button type="submit" class="btn-generate">Generate PCMO PDF Document</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($claim && $error_msg === ''): ?>
            <!-- Stage 2 Review Page: Shows details fetched from the database -->
            <div class="panel">
                <div class="panel-header" style="background-color: var(--ir-green-light); border-bottom: 2px solid var(--ir-green);">
                    <h2 style="color: var(--ir-green);">✓ Official PCMO Recommendation Details Loaded</h2>
                </div>
                <div class="panel-body">
                    
                    <!-- Section 1: Employee Details -->
                    <div class="review-section">
                        <h3>1. Employee Profile Details</h3>
                        <div class="review-grid">
                            <div class="review-item">
                                <span class="review-label">Employee ID</span>
                                <span class="review-value"><?php echo escapeHtml($claim['employee_id']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Employee Name</span>
                                <span class="review-value"><?php echo escapeHtml($claim['employee_name']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Branch / Division</span>
                                <span class="review-value"><?php echo escapeHtml($claim['branch']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">PTA Number</span>
                                <span class="review-value"><?php echo escapeHtml($claim['pta_number']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Basic Pay</span>
                                <span class="review-value">Rs. <?php echo number_format($claim['basic_pay'], 2); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Section 2: Patient & Medical Details -->
                    <div class="review-section">
                        <h3>2. Patient & Recommendation Details</h3>
                        <div class="review-grid">
                            <div class="review-item">
                                <span class="review-label">Patient Name (Gender/Age)</span>
                                <span class="review-value"><?php echo escapeHtml($claim['patient_name']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Relationship to Employee</span>
                                <span class="review-value"><?php echo escapeHtml($claim['patient_relationship']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Out Patient Regn. No</span>
                                <span class="review-value"><?php echo escapeHtml($claim['out_patient_regn_no']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Employee / RELHS Card No.</span>
                                <span class="review-value"><?php echo escapeHtml($claim['relhs_no']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Token No.</span>
                                <span class="review-value"><?php echo escapeHtml($claim['token_no'] !== '' ? $claim['token_no'] : 'N/A'); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Basic Pay</span>
                                <span class="review-value">Rs. <?php echo number_format($claim['basic_pay'], 2); ?></span>
                            </div>
                            <div class="review-item" style="grid-column: 1 / -1;">
                                <span class="review-label">Provisional Diagnosis</span>
                                <span class="review-value"><?php echo escapeHtml($claim['provisional_diagnosis']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">PTA Reports RE (Right Ear)</span>
                                <span class="review-value"><?php echo escapeHtml($claim['pta_reports_re']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">PTA Reports LE (Left Ear)</span>
                                <span class="review-value"><?php echo escapeHtml($claim['pta_reports_le']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Date of Last Procurement</span>
                                <span class="review-value"><?php echo escapeHtml($claim['date_of_last_procurement']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Recommendation</span>
                                <span class="review-value"><?php echo escapeHtml($claim['recommendation']); ?></span>
                            </div>
                            <div class="review-item">
                                <span class="review-label">Patient Mobile Number</span>
                                <span class="review-value"><?php echo escapeHtml($claim['patient_mobile']); ?></span>
                            </div>
                            <div class="review-item" style="grid-column: 1 / -1;">
                                <span class="review-label">Patient Address</span>
                                <span class="review-value"><?php echo escapeHtml($claim['patient_address']); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Section 3: Signature Status -->
                    <div class="review-section">
                        <h3>3. Recommending Officer Signature Status</h3>
                        <?php if ($claim['signature_img_path'] !== ''): ?>
                            <div class="signature-preview-card">
                                <img src="<?php echo escapeHtml($claim['signature_img_path']); ?>" alt="Digital Signature Graphic" class="signature-preview-img" />
                            </div>
                        <?php else: ?>
                            <div style="color: #ef4444; font-weight: 600; font-size: 14px; background-color: #fef2f2; border: 1px solid rgba(239, 68, 68, 0.25); border-radius: 6px; padding: 12px; display: inline-block;">
                                ⚠️ Digital Signature Pending Approval
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Section 4: Declaration Form -->
                    <div class="declaration-box">
                        <strong>Official Referral Conditions</strong>
                        The patient is referred for procuring a Hearing Aid. The charges for the above Machine/Instruments may be collected from the patient, and the bill may be handed over to him/her. This recommendation was dynamically compiled from official system records.
                    </div>

                    <!-- Action buttons -->
                    <div class="action-buttons">
                        <a href="login.php" class="btn-edit" style="background-color: var(--ir-blue); color: white; border: none; text-align: center; text-decoration: none; line-height: 1.4; flex: 1;">Back to Employee Lookup</a>
                        
                        <?php if ($claim['signature_img_path'] !== ''): ?>
                            <a id="btn-download-pdf" href="<?php echo escapeHtml($claim['pdf_path']); ?>" target="_blank" class="btn-generate" style="text-align: center; text-decoration: none; display: inline-block; flex: 2; line-height: 1.4;">Download Signed PCMO PDF</a>
                        <?php else: ?>
                            <a href="<?php echo escapeHtml($claim['pdf_path']); ?>" target="_blank" class="btn-edit" style="text-align: center; text-decoration: none; line-height: 1.4; flex: 1;">Download Draft PDF</a>
                            <a href="reimbursement.php?id=<?php echo escapeHtml($claim['id']); ?>" class="btn-generate" style="text-align: center; text-decoration: none; display: inline-block; flex: 2; line-height: 1.4;">Proceed to Approval Page</a>
                        <?php endif; ?>
                    </div>

                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- Loading Overlay -->
    <div id="loader-overlay" class="loader-overlay">
        <div class="spinner"></div>
        <h3 style="font-weight: 600; font-size: 16px;">Generating Draft PCMO Recommendation PDF...</h3>
        <p style="font-size: 13px; opacity: 0.8;">Creating database record and compiling layout...</p>
    </div>

    <!-- Success Modal Overlay -->
    <div id="success-overlay" class="success-overlay">
        <div class="success-card">
            <div class="success-card-header">
                <div class="success-checkmark-circle">✓</div>
                <h2>Draft PDF Generated</h2>
            </div>
            <div class="success-card-body">
                <p>The recommendation details have been saved to the database. The draft PDF is compiled in the official format. Click below to proceed to the Reimbursement Approval page to sign and authorize.</p>
                <div class="success-actions">
                    <a id="proceed-link" href="#" class="btn-pdf-download" style="background-color: var(--ir-blue); margin-bottom: 8px;">Proceed to Approval Page</a>
                    <a id="download-link" href="#" target="_blank" class="btn-edit" style="text-align: center; text-decoration: none; display: block; border-color: var(--border-color);">Download Draft PDF</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        const recommendationForm = document.getElementById('recommendation-form');
        const loaderOverlay = document.getElementById('loader-overlay');
        const successOverlay = document.getElementById('success-overlay');
        const downloadLink = document.getElementById('download-link');
        const proceedLink = document.getElementById('proceed-link');

        if (recommendationForm) {
            recommendationForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                
                // Show loader overlay
                loaderOverlay.style.display = 'flex';
                
                // Collect form data
                const formData = new FormData(recommendationForm);
                const payload = {};
                formData.forEach((value, key) => {
                    payload[key] = value;
                });
                
                const apiUrl = 'http://127.0.0.1:5000/api/reimbursement/apply';
                
                try {
                    const response = await fetch(apiUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(payload)
                    });
                    
                    const data = await response.json();
                    
                    // Hide loader overlay
                    loaderOverlay.style.display = 'none';
                    
                    if (data.success) {
                        // Set links
                        downloadLink.href = data.pdf_path;
                        proceedLink.href = 'reimbursement.php?id=' + encodeURIComponent(data.id);
                        
                        // Show success overlay
                        successOverlay.style.display = 'flex';
                    } else {
                        alert('Error submitting recommendation: ' + (data.message || 'Unknown backend error'));
                    }
                } catch (err) {
                    loaderOverlay.style.display = 'none';
                    alert('Failed to connect to backend: ' + err.message);
                }
            });
        }
    </script>

    <!-- Footer -->
    <footer class="footer">
        <p>© 2026 Integral Coach Factory, Chennai. All Rights Reserved. Ministry of Railways, Government of India.</p>
        <div class="footer-links">
            <a href="#">Website Policies</a> | 
            <a href="#">Help & Support</a> | 
            <a href="#">Contact Us</a>
        </div>
    </footer>
</body>
</html>
