<?php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin_login.php');
    exit;
}

// Auto-login helper via query parameter (e.g. ?auto=ICF001)
if (isset($_GET['auto']) && trim($_GET['auto']) !== '') {
    $auto_id = trim($_GET['auto']);
    $url = 'http://127.0.0.1:5000/api/employee/' . urlencode($auto_id);
    $options = array(
        'http' => array(
            'timeout' => 5,
            'ignore_errors' => true
        )
    );
    $context = stream_context_create($options);
    $response_json = @file_get_contents($url, false, $context);
    if ($response_json !== FALSE) {
        $response = json_decode($response_json, true);
        if (isset($response['success']) && $response['success'] === true) {
            $_SESSION['employee_id']   = $response['employee']['employee_id'];
            $_SESSION['employee_name'] = $response['employee']['employee_name'];
            $_SESSION['logged_in']     = true;
            header('Location: generate_pdf.php?employee_id=' . urlencode($response['employee']['employee_id']));
            exit;
        }
    }
}

// Redirect if already logged in as employee
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    header('Location: generate_pdf.php?employee_id=' . urlencode($_SESSION['employee_id']));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id = trim($_POST['employee_id'] ?? '');

    if ($employee_id === '') {
        $error = 'Please enter a valid Employee ID.';
    } else {
        // Query Python Flask API backend directly using employee_id
        $url = 'http://127.0.0.1:5000/api/employee/' . urlencode($employee_id);
        
        $options = array(
            'http' => array(
                'timeout' => 5, // 5 seconds timeout
                'ignore_errors' => true
            )
        );
        
        $context = stream_context_create($options);
        $response_json = @file_get_contents($url, false, $context);
        
        if ($response_json === FALSE) {
            $error = 'Unable to connect to the profile service. Please ensure the Python API backend is running.';
        } else {
            $response = json_decode($response_json, true);
            if (isset($response['success']) && $response['success'] === true && isset($response['employee'])) {
                $_SESSION['employee_id']   = $response['employee']['employee_id'];
                $_SESSION['employee_name'] = $response['employee']['employee_name'];
                $_SESSION['logged_in']     = true;
                header('Location: generate_pdf.php?employee_id=' . urlencode($response['employee']['employee_id']));
                exit;
            } else {
                $error = $response['message'] ?? 'Employee ID not found in system records.';
            }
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
    <title>ICF Employee Reimbursement Portal - Login</title>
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
            --white: #ffffff;
            --bg-gray: #f4f6f9;
            --text-dark: #1f2937;
            --text-muted: #6b7280;
            --border-color: #d1d5db;
            --shadow: 0 10px 30px rgba(10, 84, 144, 0.1);
            --radius: 12px;
        }

        html, body {
            min-height: 100vh;
            font-family: 'Outfit', sans-serif;
            background: linear-gradient(135deg, var(--ir-blue-light) 0%, #f3f4f6 100%);
            color: var(--text-dark);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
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

        /* Main Portal Container */
        .main-container {
            flex-grow: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 24px;
        }

        .login-card {
            width: 100%;
            max-width: 460px;
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            border: 1px solid rgba(10, 84, 144, 0.15);
            position: relative;
        }

        /* Decorative Flag Bar */
        .flag-bar {
            height: 5px;
            display: flex;
            width: 100%;
        }
        .flag-saffron { background-color: var(--ir-saffron); flex: 1; }
        .flag-white { background-color: #ffffff; flex: 1; }
        .flag-green { background-color: var(--ir-green); flex: 1; }

        .login-card-header {
            background: linear-gradient(to right, var(--ir-blue-dark), var(--ir-blue));
            padding: 30px 28px;
            text-align: center;
            color: var(--white);
            position: relative;
        }

        .emblem-wrapper {
            margin-bottom: 12px;
            display: inline-block;
        }

        /* CSS Styled Ashoka Chakra/Badge */
        .emblem-badge {
            width: 54px;
            height: 54px;
            border-radius: 50%;
            background: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid var(--ir-saffron);
            font-weight: 700;
            color: var(--ir-blue);
            font-size: 14px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
        }

        .login-card-header h1 {
            font-family: 'Noto Serif', serif;
            font-size: 21px;
            font-weight: 700;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }
        .login-card-header p {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.8);
            font-weight: 400;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .login-card-body {
            padding: 35px 32px 35px;
        }

        .alert {
            background: #fef2f2;
            border-left: 4px solid #ef4444;
            color: #b91c1c;
            border-radius: 6px;
            padding: 14px 16px;
            font-size: 13.5px;
            font-weight: 500;
            margin-bottom: 24px;
            line-height: 1.4;
        }

        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 13.5px;
            font-weight: 600;
            color: var(--ir-blue-dark);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .input-wrapper {
            position: relative;
        }

        .form-group input[type="text"] {
            width: 100%;
            padding: 12px 16px;
            border: 1.5px solid var(--border-color);
            border-radius: 8px;
            font-size: 14.5px;
            font-family: inherit;
            color: var(--text-dark);
            background-color: #fafafa;
            transition: all 0.25s ease;
        }

        .form-group input[type="text"]:focus {
            border-color: var(--ir-blue);
            background-color: var(--white);
            outline: none;
            box-shadow: 0 0 0 3px rgba(10, 84, 144, 0.15);
        }

        .btn-submit {
            width: 100%;
            padding: 14px;
            background: linear-gradient(to right, var(--ir-blue), var(--ir-blue-dark));
            color: var(--white);
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 1px;
            box-shadow: 0 4px 12px rgba(10, 84, 144, 0.2);
            transition: all 0.2s ease;
        }

        .btn-submit:hover {
            background: linear-gradient(to right, var(--ir-blue-dark), #052642);
            transform: translateY(-1px);
            box-shadow: 0 6px 15px rgba(10, 84, 144, 0.3);
        }

        .btn-submit:active {
            transform: translateY(1px);
        }

        .credentials-card {
            margin-top: 24px;
            padding: 16px;
            background-color: var(--ir-blue-light);
            border: 1px dashed rgba(10, 84, 144, 0.3);
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.5;
            color: var(--ir-blue-dark);
        }
        .credentials-card strong {
            color: var(--ir-blue-dark);
            font-weight: 600;
        }
        
        .credentials-card ul {
            margin-top: 6px;
            margin-left: 18px;
        }

        /* Footer */
        .footer {
            background-color: #111827;
            color: rgba(255, 255, 255, 0.6);
            text-align: center;
            padding: 20px 24px;
            font-size: 12px;
            border-top: 3px solid var(--ir-saffron);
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
        
        .status-msg {
            margin-top: 10px;
            font-size: 13.5px;
            font-weight: 600;
            display: none;
            padding: 8px 12px;
            border-radius: 6px;
            line-height: 1.4;
        }
        .status-msg.loading {
            display: block;
            background-color: var(--ir-blue-light);
            color: var(--ir-blue-dark);
            border: 1px solid rgba(10, 84, 144, 0.2);
        }
        .status-msg.success {
            display: block;
            background-color: var(--ir-green-light);
            color: var(--ir-green);
            border: 1px solid rgba(18, 136, 7, 0.2);
        }
        .status-msg.error {
            display: block;
            background-color: #fef2f2;
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.2);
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

    <!-- Main Container -->
    <main class="main-container">
        <div class="login-card">
            <!-- Tri-color banner -->
            <div class="flag-bar">
                <div class="flag-saffron"></div>
                <div class="flag-white"></div>
                <div class="flag-green"></div>
            </div>
            
            <div class="login-card-header">
                <div class="emblem-wrapper">
                    <!-- Styled ICF Circular Crest -->
                    <div class="emblem-badge">ICF</div>
                </div>
                <h1>INTEGRAL COACH FACTORY</h1>
                <p>Employee Reimbursement Portal</p>
            </div>
            
            <div class="login-card-body">
                <?php if ($error !== ''): ?>
                    <div class="alert"><?php echo escapeHtml($error); ?></div>
                <?php endif; ?>
                
                <form id="login-form" method="post" action="login.php">
                    <div class="form-group">
                        <label for="employee_id">Employee ID (Staff No.)</label>
                        <div class="input-wrapper">
                            <input id="employee_id" name="employee_id" type="text" placeholder="Type Employee ID (e.g. ICF001)" value="<?php echo escapeHtml($_POST['employee_id'] ?? ''); ?>" required autocomplete="off" style="text-transform: uppercase;" />
                        </div>
                    </div>
                    
                    <input type="hidden" id="employee_name" name="employee_name" value="" />
                    
                    <div id="status-message" class="status-msg"></div>
                </form>
                
                <div class="credentials-card" style="margin-top: 28px;">
                    <strong>Demo Service Accounts for Evaluation:</strong>
                    <ul style="margin-top: 8px; margin-left: 18px; line-height: 1.6;">
                        <li>ID: <strong style="cursor: pointer; color: var(--ir-blue); text-decoration: underline;" onclick="autofill('ICF001')">ICF001</strong> / Name: Test Employee</li>
                        <li>ID: <strong style="cursor: pointer; color: var(--ir-blue); text-decoration: underline;" onclick="autofill('ICF002')">ICF002</strong> / Name: Aravind Swamy</li>
                        <li>ID: <strong style="cursor: pointer; color: var(--ir-blue); text-decoration: underline;" onclick="autofill('ICF003')">ICF003</strong> / Name: Meera Nair</li>
                    </ul>
                </div>
            </div>
        </div>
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

    <script>
        let lookupTimeout = null;
        const employeeInput = document.getElementById('employee_id');
        const statusMessage = document.getElementById('status-message');
        const nameInput = document.getElementById('employee_name');
        const loginForm = document.getElementById('login-form');

        function autofill(id) {
            employeeInput.value = id;
            triggerLookup(id);
        }

        employeeInput.addEventListener('input', function() {
            clearTimeout(lookupTimeout);
            const empId = this.value.trim().toUpperCase();
            
            if (empId.length === 0) {
                hideStatus();
                return;
            }

            showStatus('loading', 'Searching employee record...');
            
            lookupTimeout = setTimeout(() => {
                triggerLookup(empId);
            }, 500);
        });

        loginForm.addEventListener('submit', function(e) {
            e.preventDefault();
            clearTimeout(lookupTimeout);
            const empId = employeeInput.value.trim().toUpperCase();
            if (empId.length > 0) {
                triggerLookup(empId);
            }
        });

        function triggerLookup(empId) {
            fetch('http://127.0.0.1:5000/api/employee/' + encodeURIComponent(empId))
            .then(response => {
                if (response.ok) {
                    return response.json();
                }
                throw new Error('Employee ID not found in system records');
            })
            .then(data => {
                if (data.success && data.employee) {
                    showStatus('success', 'Employee found: ' + data.employee.employee_name + '. Redirecting to recommendation form...');
                    nameInput.value = data.employee.employee_name;
                    setTimeout(() => {
                        loginForm.submit();
                    }, 800);
                } else {
                    showStatus('error', 'Employee not found. Please check the ID.');
                }
            })
            .catch(err => {
                showStatus('error', err.message || 'Error communicating with profile service');
            });
        }

        function showStatus(type, text) {
            statusMessage.className = 'status-msg ' + type;
            statusMessage.textContent = text;
        }

        function hideStatus() {
            statusMessage.className = 'status-msg';
            statusMessage.style.display = 'none';
            statusMessage.textContent = '';
        }
    </script>
</body>
</html>
