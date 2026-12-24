<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

// Redirect authenticated admins straight to the dashboard
if (!empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$errorMessage   = '';
$successMessage = '';
$usernameInput  = '';

if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    $successMessage = 'You have been securely signed out.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;
    $usernameInput  = trim((string)($_POST['username'] ?? ''));
    $passwordInput  = (string)($_POST['password'] ?? '');

    if (!verifyCsrf($submittedToken)) {
        $errorMessage = 'Invalid security token. Please refresh the page and try again.';
    } elseif ($usernameInput === '' || $passwordInput === '') {
        $errorMessage = 'Please enter both username and password.';
    } else {
        $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = :username LIMIT 1');
        $stmt->execute([':username' => $usernameInput]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($passwordInput, $admin['password_hash'])) {
            session_regenerate_id(true);

            $_SESSION['admin_id']       = (int)$admin['id'];
            $_SESSION['admin_username'] = $admin['username'];
            $_SESSION['login_time']     = time();
            $_SESSION['csrf_token']     = bin2hex(random_bytes(32));

            header('Location: dashboard.php');
            exit;
        }

        $errorMessage = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login — <?= e(PHARMACY_NAME) ?></title>
    <style>
        :root {
            --primary: #0d9488;
            --primary-dark: #0f766e;
            --accent: #0284c7;
            --bg-gradient: linear-gradient(135deg, #f0fdfa 0%, #e0f2fe 100%);
            --surface: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border: #cbd5e1;
            --danger-bg: #fef2f2;
            --danger-text: #b91c1c;
            --danger-border: #fecaca;
            --success-bg: #f0fdf4;
            --success-text: #15803d;
            --success-border: #bbf7d0;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: var(--bg-gradient);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }

        .login-card {
            width: 100%;
            max-width: 420px;
            background: var(--surface);
            border-radius: 16px;
            box-shadow: 0 20px 40px -15px rgba(15, 23, 42, 0.12);
            border: 1px solid rgba(13, 148, 136, 0.15);
            overflow: hidden;
        }

        .login-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
            color: #ffffff;
            padding: 2rem 1.75rem;
            text-align: center;
        }

        .brand-icon {
            width: 54px;
            height: 54px;
            background: rgba(255, 255, 255, 0.18);
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 0.85rem;
            backdrop-filter: blur(4px);
        }

        .login-header h1 { font-size: 1.35rem; font-weight: 700; letter-spacing: -0.01em; }
        .login-header p { font-size: 0.88rem; opacity: 0.92; margin-top: 0.3rem; }
        .login-body { padding: 2rem 1.75rem 1.75rem; }

        .alert {
            padding: 0.75rem 1rem;
            border-radius: 8px;
            font-size: 0.88rem;
            margin-bottom: 1.25rem;
            line-height: 1.4;
            border: 1px solid transparent;
        }

        .alert-error { background: var(--danger-bg); color: var(--danger-text); border-color: var(--danger-border); }
        .alert-success { background: var(--success-bg); color: var(--success-text); border-color: var(--success-border); }
        .form-group { margin-bottom: 1.15rem; }
        .form-group label { display: block; font-size: 0.85rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.4rem; }
        .input-wrapper { position: relative; }

        .form-control {
            width: 100%;
            padding: 0.72rem 0.9rem;
            font-size: 0.95rem;
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text-main);
            background: #f8fafc;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
        }

        .form-control:focus {
            outline: none;
            background: #ffffff;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.18);
        }

        .toggle-password {
            position: absolute;
            right: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-muted);
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            padding: 0.25rem 0.4rem;
        }

        .toggle-password:hover { color: var(--primary-dark); }

        .btn-submit {
            width: 100%;
            margin-top: 0.5rem;
            padding: 0.8rem 1rem;
            font-size: 0.96rem;
            font-weight: 600;
            color: #ffffff;
            background: var(--primary);
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s;
        }

        .btn-submit:hover { background: var(--primary-dark); }
        .btn-submit:active { transform: translateY(1px); }

        .security-note {
            margin-top: 1.4rem;
            padding-top: 1rem;
            border-top: 1px solid #e2e8f0;
            text-align: center;
            font-size: 0.78rem;
            color: var(--text-muted);
        }
    </style>
</head>
<body>
    <main class="login-card">
        <div class="login-header">
            <div class="brand-icon" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 5v14M5 12h14"/>
                </svg>
            </div>
            <h1><?= e(PHARMACY_NAME) ?></h1>
            <p>Authorized Administrator Portal</p>
        </div>

        <div class="login-body">
            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php" autocomplete="off" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

                <div class="form-group">
                    <label for="username">Admin Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="form-control"
                        value="<?= e($usernameInput) ?>"
                        placeholder="Enter username"
                        required
                        autofocus
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-wrapper">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            style="padding-right: 4rem;"
                            placeholder="Enter password"
                            required
                        >
                        <button type="button" class="toggle-password" id="togglePassword" aria-label="Show password">
                            Show
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-submit">Sign In to Dashboard</button>
            </form>

            <div class="security-note">
                Restricted System &bull; Public registration is disabled.
            </div>
        </div>
    </main>

    <script>
        (function () {
            const toggleBtn = document.getElementById('togglePassword');
            const passwordField = document.getElementById('password');

            toggleBtn.addEventListener('click', function () {
                const isHidden = passwordField.type === 'password';
                passwordField.type = isHidden ? 'text' : 'password';
                toggleBtn.textContent = isHidden ? 'Hide' : 'Show';
                toggleBtn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
            });
        })();
    </script>
</body>
</html>
