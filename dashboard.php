<?php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin_login.php');
    exit;
}

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout'])) {
    unset($_SESSION['logged_in']);
    unset($_SESSION['employee_id']);
    unset($_SESSION['employee_name']);
    header('Location: login.php');
    exit;
}

$employee_id = $_SESSION['employee_id'] ?? '';
$employee_name = $_SESSION['employee_name'] ?? '';

$employee = null;
$history = array();
$error_msg = '';
$is_eligible = false;
$eligibility_info = null;

// 1. Fetch Employee Details and History from Python API
$url = 'http://127.0.0.1:5000/api/employee/' . urlencode($employee_id);
$options = array(
    'http' => array(
        'timeout' => 5,
        'ignore_errors' => true
    )
);
$context = stream_context_create($options);
$response_json = @file_get_contents($url, false, $context);

if ($response_json === FALSE) {
    $error_msg = 'Unable to connect to the profile service. Ensure the Python API is running.';
} else {
    $data = json_decode($response_json, true);
    if (isset($data['success']) && $data['success'] === true) {
        $employee = $data['employee'];
        $history = $data['history'];
    } else {
        $error_msg = $data['message'] ?? 'Error fetching employee details.';
    }
}

// 2. Fetch Eligibility Check from Python API
if ($employee) {
    $check_url = 'http://127.0.0.1:5000/api/reimbursement/check/' . urlencode($employee_id);
    $check_json = @file_get_contents($check_url, false, $context);
    if ($check_json !== FALSE) {
        $eligibility_info = json_decode($check_json, true);
        $is_eligible = $eligibility_info['allowed'] ?? false;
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
    <title>ICF Employee Portal - Dashboard</title>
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

        /* Official Header */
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
        
        .btn-logout {
            background: rgba(255, 255, 255, 0.15);
            color: var(--white);
            border: 1px solid rgba(255, 255, 255, 0.3);
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-logout:hover {
            background: rgba(255, 255, 255, 0.25);
            border-color: var(--white);
        }

        /* Main Workspace */
        .workspace {
            max-width: 1200px;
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

        /* Dashboard Grid Layout */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 28px;
        }
        @media(min-width: 768px) {
            .dashboard-grid {
                grid-template-columns: 3fr 2fr;
            }
        }

        /* Profile Card */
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
            align-items: center;
            justify-content: space-between;
        }
        .panel-header h2 {
            font-size: 16px;
            font-weight: 700;
            color: var(--ir-blue-dark);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .panel-body {
            padding: 24px;
        }

        /* Details Grid */
        .details-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 18px;
        }
        @media(min-width: 520px) {
            .details-grid {
                grid-template-columns: 1fr 1fr;
            }
        }
        .details-grid-full {
            grid-column: 1 / -1;
        }

        .detail-item {
            border-bottom: 1px solid #f3f4f6;
            padding-bottom: 10px;
        }
        .detail-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }
        .detail-value {
            font-size: 15px;
            font-weight: 500;
            color: var(--text-dark);
        }

        /* Action/Eligibility Portal */
        .eligibility-box {
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 24px;
            text-align: center;
        }
        .eligibility-box.eligible {
            background-color: var(--ir-green-light);
            border: 1px solid rgba(18, 136, 7, 0.2);
            color: var(--ir-green);
        }
        .eligibility-box.ineligible {
            background-color: #fef3c7;
            border: 1px solid #f59e0b;
            color: #b45309;
        }

        .eligibility-title {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 6px;
        }
        .eligibility-desc {
            font-size: 13.5px;
            line-height: 1.4;
            margin-bottom: 16px;
        }

        .btn-apply {
            display: inline-block;
            background: linear-gradient(to right, var(--ir-saffron), #e07b1a);
            color: var(--white);
            text-decoration: none;
            padding: 12px 24px;
            border-radius: 8px;
            font-size: 14.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 4px 10px rgba(255, 153, 51, 0.3);
            transition: all 0.2s;
        }
        .btn-apply:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 14px rgba(255, 153, 51, 0.45);
        }
        .btn-disabled {
            display: inline-block;
            background-color: #d1d5db;
            color: #9ca3af;
            padding: 12px 24px;
            border-radius: 8px;
            font-size: 14.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            cursor: not-allowed;
            pointer-events: none;
        }

        /* History Table */
        .history-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 13.5px;
        }
        .history-table th {
            background-color: #f3f4f6;
            color: var(--ir-blue-dark);
            font-weight: 700;
            padding: 12px;
            border-bottom: 1.5px solid #e5e7eb;
            text-transform: uppercase;
            font-size: 11.5px;
            letter-spacing: 0.5px;
        }
        .history-table td {
            padding: 12px;
            border-bottom: 1px solid #f3f4f6;
        }
        .history-table tr:hover {
            background-color: #fafafa;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .status-approved {
            background-color: var(--ir-green-light);
            color: var(--ir-green);
        }
        .btn-download {
            color: var(--ir-blue);
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-download:hover {
            text-decoration: underline;
            color: var(--ir-blue-dark);
        }

        .no-data {
            text-align: center;
            color: var(--text-muted);
            padding: 24px 0;
            font-size: 14px;
            font-style: italic;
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
            <span style="color: rgba(255,255,255,0.7); margin-right: 15px;">Admin Session: <strong><?php echo escapeHtml($_SESSION['admin_username'] ?? 'admin'); ?></strong></span>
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
                <span><?php echo escapeHtml($employee_name); ?></span>
            </div>
            <form method="post" action="dashboard.php">
                <button type="submit" name="logout" class="btn-logout">Logout</button>
            </form>
        </div>
    </header>

    <!-- Main Workspace -->
    <main class="workspace">
        <?php if ($error_msg !== ''): ?>
            <div class="alert-error"><?php echo escapeHtml($error_msg); ?></div>
        <?php endif; ?>

        <?php if ($employee): ?>
            <div class="dashboard-grid">
                
                <!-- Left Side: Profile Details -->
                <div>
                    <div class="panel">
                        <div class="panel-header">
                            <h2>1. Employee Profile Summary</h2>
                        </div>
                        <div class="panel-body">
                            <div class="details-grid">
                                <div class="detail-item">
                                    <div class="detail-label">Employee ID (Staff No.)</div>
                                    <div class="detail-value"><?php echo escapeHtml($employee['employee_id']); ?></div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">Employee Name</div>
                                    <div class="detail-value"><?php echo escapeHtml($employee['employee_name']); ?></div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">Branch / Workshop Division</div>
                                    <div class="detail-value"><?php echo escapeHtml($employee['branch']); ?></div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">Years of Experience</div>
                                    <div class="detail-value"><?php echo escapeHtml($employee['years_of_experience']); ?> Years</div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">Basic Pay</div>
                                    <div class="detail-value">Rs. <?php echo number_format($employee['basic_pay'], 2); ?></div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">PTA Number</div>
                                    <div class="detail-value"><?php echo escapeHtml($employee['pta_number']); ?></div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">Contact Number</div>
                                    <div class="detail-value"><?php echo escapeHtml($employee['contact_number']); ?></div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">Relationship Status</div>
                                    <div class="detail-value"><?php echo escapeHtml($employee['relationship']); ?></div>
                                </div>
                                <div class="detail-item details-grid-full">
                                    <div class="detail-label">Residential Address (Service Records)</div>
                                    <div class="detail-value"><?php echo escapeHtml($employee['address']); ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Side: Reimbursement Portal Status -->
                <div>
                    <div class="panel">
                        <div class="panel-header">
                            <h2>2. Hearing Aid Reimbursement</h2>
                        </div>
                        <div class="panel-body">
                            <?php if ($is_eligible): ?>
                                <div class="eligibility-box eligible">
                                    <div class="eligibility-title">ELIGIBLE TO APPLY</div>
                                    <p class="eligibility-desc">You currently meet the requirement of applying for the hearing aid reimbursement (minimum 5-year gap since last claim).</p>
                                    <a href="reimbursement.php" class="btn-apply">Apply For Reimbursement</a>
                                </div>
                            <?php else: ?>
                                <div class="eligibility-box ineligible">
                                    <div class="eligibility-title">INELIGIBLE TO APPLY</div>
                                    <p class="eligibility-desc">
                                        You have already claimed a hearing aid reimbursement within the last 5 years.
                                        <?php if (isset($eligibility_info['last_applied'])): ?>
                                            <br/><br/>
                                            Last Claimed Date: <strong><?php echo date('d-M-Y', strtotime($eligibility_info['last_applied'])); ?></strong><br/>
                                            Next Eligible Date: <strong><?php echo date('d-M-Y', strtotime($eligibility_info['next_eligible'])); ?></strong>
                                            (Remaining: ~<?php echo $eligibility_info['years_remaining']; ?> Years)
                                        <?php endif; ?>
                                    </p>
                                    <span class="btn-disabled">Portal Locked</span>
                                </div>
                            <?php endif; ?>

                            <!-- Policy Guidelines Notice -->
                            <div style="font-size: 13px; color: var(--text-muted); line-height: 1.5; background-color: #fafafa; border: 1px solid #e5e7eb; border-radius: 6px; padding: 14px;">
                                <strong style="color: var(--ir-blue-dark); font-weight: 600; display: block; margin-bottom: 6px;">ICF Hearing Aid Claim Rules:</strong>
                                1. Claims can be made for self or verified dependent family members.<br/>
                                2. Periodicity: Only **once in five years** per employee.<br/>
                                3. Sanction requires recommendation from an authorized Railway Medical Officer and approval by a competent sanctioning authority.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Full Width Section: Application History -->
            <div class="panel" style="margin-top: 12px;">
                <div class="panel-header">
                    <h2>3. Reimbursement Applications History</h2>
                </div>
                <div class="panel-body" style="padding: 0;">
                    <?php if (count($history) > 0): ?>
                        <table class="history-table">
                            <thead>
                                <tr>
                                    <th>Ref ID</th>
                                    <th>Submission Date</th>
                                    <th>Patient Name</th>
                                    <th>Relationship</th>
                                    <th>Status</th>
                                    <th>Document Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($history as $claim): ?>
                                    <tr>
                                        <td><strong>#HA-<?php echo escapeHtml($claim['id']); ?></strong></td>
                                        <td><?php echo date('d-M-Y', strtotime($claim['apply_date'])); ?></td>
                                        <td><?php echo escapeHtml($claim['patient_name']); ?></td>
                                        <td><?php echo escapeHtml($claim['patient_relationship']); ?></td>
                                        <td><span class="status-badge status-approved">Approved / Signed</span></td>
                                        <td>
                                            <a href="<?php echo escapeHtml($claim['pdf_path']); ?>" target="_blank" class="btn-download">
                                                Download Claim PDF (Signed)
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="no-data">No previous hearing aid reimbursement claims found in this service record.</div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </main>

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
