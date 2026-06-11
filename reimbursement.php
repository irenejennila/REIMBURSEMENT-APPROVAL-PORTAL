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

$claim_id = trim($_GET['id'] ?? '');
if ($claim_id === '') {
    header('Location: login.php');
    exit;
}

$claim = null;
$error_msg = '';

// Fetch claim details from API
$url = 'http://127.0.0.1:5000/api/reimbursement/' . urlencode($claim_id);
$options = array(
    'http' => array(
        'timeout' => 5,
        'ignore_errors' => true
    )
);
$context = stream_context_create($options);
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

function escapeHtml($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>ICF - Reimbursement Approval & Signing</title>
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

        /* Review sections */
        .review-section {
            border-bottom: 1.5px solid #e5e7eb;
            padding-bottom: 20px;
            margin-bottom: 20px;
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

        /* Signature Canvas Pad */
        .signature-container {
            border: 1.5px solid var(--border-color);
            background-color: #fcfcfc;
            border-radius: 8px;
            position: relative;
            margin-top: 8px;
            overflow: hidden;
            display: inline-block;
            width: 100%;
        }
        .signature-canvas {
            display: block;
            width: 100%;
            height: 120px;
            cursor: crosshair;
        }
        .signature-controls {
            display: flex;
            justify-content: space-between;
            background-color: #f3f4f6;
            padding: 8px 12px;
            border-top: 1px solid var(--border-color);
        }
        .signature-help {
            font-size: 11.5px;
            color: var(--text-muted);
            align-self: center;
        }
        .btn-clear {
            background-color: #e5e7eb;
            color: var(--text-dark);
            border: 1px solid var(--border-color);
            padding: 4px 12px;
            border-radius: 4px;
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-clear:hover {
            background-color: #d1d5db;
        }

        /* Buttons */
        .action-buttons {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            margin-top: 24px;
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
        .btn-submit {
            flex: 2;
            min-width: 250px;
            padding: 14px;
            background: linear-gradient(to right, var(--ir-blue), var(--ir-blue-dark));
            color: var(--white);
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 4px 10px rgba(10, 84, 144, 0.2);
            transition: all 0.2s;
        }
        .btn-submit:hover {
            background: linear-gradient(to right, var(--ir-blue-dark), #052642);
            box-shadow: 0 6px 14px rgba(10, 84, 144, 0.3);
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
                <span><?php echo escapeHtml($claim['employee_name'] ?? ''); ?></span>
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

        <?php if ($claim && $error_msg === ''): ?>
            <div class="panel">
                <div class="panel-header">
                    <h2>4. Recommending Officer Approval (Signature Verification Page)</h2>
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
                                <span class="review-label">PTA Reports RE / LE</span>
                                <span class="review-value">RE: <?php echo escapeHtml($claim['pta_reports_re']); ?> / LE: <?php echo escapeHtml($claim['pta_reports_le']); ?></span>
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
                                <span class="review-label">Patient Contact Mobile</span>
                                <span class="review-value"><?php echo escapeHtml($claim['patient_mobile']); ?></span>
                            </div>
                            <div class="review-item" style="grid-column: 1 / -1;">
                                <span class="review-label">Patient address</span>
                                <span class="review-value"><?php echo escapeHtml($claim['patient_address']); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Stage 4 Form: Digital Signature Canvas -->
                    <form id="approval-form">
                        <input type="hidden" id="signature_data" name="signature_data" value="" />
                        
                        <div class="review-section" style="border-bottom: none; margin-bottom: 0;">
                            <h3>3. Medical Officer Digital Signature Verification</h3>
                            <div class="form-group" style="margin-top: 10px;">
                                <label>Draw Recommending Medical Officer Digital Signature below to Approve:</label>
                                <div class="signature-container">
                                    <canvas id="signature-pad" class="signature-canvas" width="500" height="120"></canvas>
                                    <div class="signature-controls">
                                        <span class="signature-help">Draw inside the white box above.</span>
                                        <button type="button" class="btn-clear" onclick="clearSignature()">Clear Signature</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="action-buttons">
                            <a href="generate_pdf.php?id=<?php echo escapeHtml($claim['id']); ?>" class="btn-edit" style="line-height: 1.4; text-decoration: none;">Back to PDF Page</a>
                            <button type="submit" class="btn-submit">Approve & Sign Reimbursement</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- Loading Overlay -->
    <div id="loader-overlay" class="loader-overlay">
        <div class="spinner"></div>
        <h3 style="font-weight: 600; font-size: 16px;">Finalizing Recommendation & Stamping Signature...</h3>
        <p style="font-size: 13px; opacity: 0.8;">Saving signature image and building finalized PCMO PDF...</p>
    </div>

    <!-- Success Modal Overlay -->
    <div id="success-overlay" class="success-overlay">
        <div class="success-card">
            <div class="success-card-header">
                <div class="success-checkmark-circle">✓</div>
                <h2>Approved & Signed Successfully</h2>
            </div>
            <div class="success-card-body">
                <p>The recommendation form has been signed, authorized, and finalized. The official PDF containing the Indian Railways emblem header, database audits, and recommending officer signature is ready.</p>
                <div class="success-actions">
                    <a id="download-link" href="#" target="_blank" class="btn-pdf-download" style="margin-bottom: 8px;">Download Final PCMO PDF</a>
                    <a href="employee_logout.php" class="btn-back-dashboard">Lookup New Employee ID</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <p>© 2026 Integral Coach Factory, Chennai. All Rights Reserved. Ministry of Railways, Government of India.</p>
    </footer>

    <!-- Canvas drawing scripts -->
    <script>
        const canvas = document.getElementById('signature-pad');
        const ctx = canvas?.getContext('2d');
        let drawing = false;

        function resizeCanvas() {
            if (!canvas) return;
            const rect = canvas.getBoundingClientRect();
            const width = rect.width || canvas.parentElement.clientWidth || 500;
            const height = rect.height || 120;
            
            if (width > 0 && height > 0) {
                const tempCanvas = document.createElement('canvas');
                tempCanvas.width = canvas.width;
                tempCanvas.height = canvas.height;
                const tempCtx = tempCanvas.getContext('2d');
                tempCtx.drawImage(canvas, 0, 0);

                canvas.width = width;
                canvas.height = height;

                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(tempCanvas, 0, 0);
            }
        }
        
        if (canvas) {
            window.addEventListener('resize', resizeCanvas);
            window.addEventListener('load', resizeCanvas);
            setTimeout(resizeCanvas, 100);

            function getCoordinates(e) {
                const rect = canvas.getBoundingClientRect();
                let clientX, clientY;
                if (e.touches && e.touches.length > 0) {
                    clientX = e.touches[0].clientX;
                    clientY = e.touches[0].clientY;
                } else {
                    clientX = e.clientX;
                    clientY = e.clientY;
                }
                return { x: clientX - rect.left, y: clientY - rect.top };
            }

            canvas.addEventListener('mousedown', startDrawing);
            canvas.addEventListener('mousemove', draw);
            canvas.addEventListener('mouseup', stopDrawing);
            canvas.addEventListener('mouseleave', stopDrawing);

            canvas.addEventListener('touchstart', function(e) { e.preventDefault(); startDrawing(e); });
            canvas.addEventListener('touchmove', function(e) { e.preventDefault(); draw(e); });
            canvas.addEventListener('touchend', function(e) { e.preventDefault(); stopDrawing(); });

            function startDrawing(e) {
                drawing = true;
                const pos = getCoordinates(e);
                ctx.beginPath();
                ctx.moveTo(pos.x, pos.y);
            }

            function draw(e) {
                if (!drawing) return;
                const pos = getCoordinates(e);
                ctx.lineTo(pos.x, pos.y);
                ctx.strokeStyle = '#073b66';
                ctx.lineWidth = 3.5;
                ctx.lineCap = 'round';
                ctx.lineJoin = 'round';
                ctx.stroke();
            }

            function stopDrawing() { drawing = false; }
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
        }

        function clearSignature() {
            if (!canvas) return;
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            document.getElementById('signature_data').value = '';
        }

        function isCanvasBlank() {
            if (!canvas) return true;
            const blank = document.createElement('canvas');
            blank.width = canvas.width;
            blank.height = canvas.height;
            const blankCtx = blank.getContext('2d');
            blankCtx.fillStyle = '#ffffff';
            blankCtx.fillRect(0, 0, blank.width, blank.height);
            return canvas.toDataURL() === blank.toDataURL();
        }

        // Submitting Approval & Signature
        const approvalForm = document.getElementById('approval-form');
        const loaderOverlay = document.getElementById('loader-overlay');
        const successOverlay = document.getElementById('success-overlay');
        const downloadLink = document.getElementById('download-link');

        if (approvalForm) {
            approvalForm.addEventListener('submit', async function(e) {
                e.preventDefault();

                if (isCanvasBlank()) {
                    alert('Please draw the Recommending Medical Officer digital signature before approving.');
                    return;
                }

                // Show loader overlay
                loaderOverlay.style.display = 'flex';

                const sigData = canvas.toDataURL('image/png');
                const claimId = <?php echo json_encode($claim_id); ?>;
                const apiUrl = `http://127.0.0.1:5000/api/reimbursement/approve/${encodeURIComponent(claimId)}`;

                try {
                    const response = await fetch(apiUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({ signature_data: sigData })
                    });

                    const data = await response.json();
                    loaderOverlay.style.display = 'none';

                    if (data.success) {
                        downloadLink.href = data.pdf_path;
                        successOverlay.style.display = 'flex';
                    } else {
                        alert('Error approving recommendation: ' + (data.message || 'Unknown error'));
                    }
                } catch (err) {
                    loaderOverlay.style.display = 'none';
                    alert('Failed to connect to backend: ' + err.message);
                }
            });
        }
    </script>
</body>
</html>
