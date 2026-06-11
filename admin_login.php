<?php
session_start();

// Redirect if already logged in as admin
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: login.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter both Admin Username and Password.';
    } else {
        // Query Python Flask API backend
        $url = 'http://127.0.0.1:5000/api/admin/login';
        $data = array('username' => $username, 'password' => $password);
        
        $options = array(
            'http' => array(
                'header'  => "Content-Type: application/json\r\n",
                'method'  => 'POST',
                'content' => json_encode($data),
                'timeout' => 5,
                'ignore_errors' => true
            )
        );
        
        $context = stream_context_create($options);
        $response_json = @file_get_contents($url, false, $context);
        
        if ($response_json === FALSE) {
            $error = 'Unable to connect to the authentication service. Please ensure the Python API backend is running.';
        } else {
            $response = json_decode($response_json, true);
            if (isset($response['success']) && $response['success'] === true) {
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_username']  = $response['admin']['username'];
                header('Location: login.php');
                exit;
            } else {
                $error = $response['message'] ?? 'Invalid Admin Username or Password. Please try again.';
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
    <title>ICF Portal - Admin Login</title>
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
            max-width: 440px;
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
            background: linear-gradient(to right, #1f2937, #111827);
            padding: 30px 28px;
            text-align: center;
            color: var(--white);
            border-bottom: 2px solid var(--ir-saffron);
        }

        .emblem-badge {
            width: 54px;
            height: 54px;
            border-radius: 50%;
            background: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2.5px solid var(--ir-saffron);
            font-weight: 800;
            color: #111827;
            font-size: 13px;
            margin: 0 auto 12px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.15);
        }

        .login-card-header h1 {
            font-family: 'Noto Serif', serif;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }
        .login-card-header p {
            font-size: 11.5px;
            color: var(--ir-saffron);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-top: 4px;
        }

        .login-card-body {
            padding: 35px 32px;
        }

        .alert {
            background: #fef2f2;
            border-left: 4px solid #ef4444;
            color: #b91c1c;
            border-radius: 6px;
            padding: 12px 14px;
            font-size: 13px;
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
            font-size: 12.5px;
            font-weight: 600;
            color: #374151;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-group input {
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

        .form-group input:focus {
            border-color: var(--ir-blue);
            background-color: var(--white);
            outline: none;
            box-shadow: 0 0 0 3px rgba(10, 84, 144, 0.15);
        }

        .btn-submit {
            width: 100%;
            padding: 14px;
            background: linear-gradient(to right, #1f2937, #111827);
            color: var(--white);
            border: none;
            border-radius: 8px;
            font-size: 14.5px;
            font-weight: 700;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 1px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            transition: all 0.2s ease;
            margin-top: 10px;
        }

        .btn-submit:hover {
            background: #1f2937;
            transform: translateY(-1px);
        }

        .credentials-card {
            margin-top: 24px;
            padding: 14px;
            background-color: #f3f4f6;
            border: 1px dashed #d1d5db;
            border-radius: 8px;
            font-size: 12.5px;
            color: #4b5563;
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
        .footer p { margin-bottom: 6px; }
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
            <span>ADMINISTRATIVE PORTAL</span>
        </div>
    </div>

    <!-- Main Container -->
    <main class="main-container">
        <div class="login-card">
            <div class="flag-bar">
                <div class="flag-saffron"></div>
                <div class="flag-white"></div>
                <div class="flag-green"></div>
            </div>
            
            <div class="login-card-header">
                <div class="emblem-badge">ADMIN</div>
                <h1>INTEGRAL COACH FACTORY</h1>
                <p>Administrative Gateway</p>
            </div>
            
            <div class="login-card-body">
                <?php if ($error !== ''): ?>
                    <div class="alert"><?php echo escapeHtml($error); ?></div>
                <?php endif; ?>
                
                <form method="post" action="admin_login.php">
                    <div class="form-group">
                        <label for="username">Admin Username</label>
                        <input id="username" name="username" type="text" placeholder="e.g. admin" value="<?php echo escapeHtml($_POST['username'] ?? ''); ?>" required autocomplete="off" />
                    </div>
                    
                    <div class="form-group">
                        <label for="password">Password</label>
                        <input id="password" name="password" type="password" placeholder="••••••••" required />
                    </div>
                    
                    <button type="submit" class="btn-submit">Authenticate Admin</button>
                </form>
                
                <div class="credentials-card">
                    <strong>Evaluation Admin Credentials:</strong><br/>
                    Username: <strong>admin</strong><br/>
                    Password: <strong>admin123</strong>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="footer">
        <p>© 2026 Integral Coach Factory, Chennai. All Rights Reserved. Ministry of Railways, Government of India.</p>
    </footer>
</body>
</html>
