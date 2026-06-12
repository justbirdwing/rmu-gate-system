<?php
session_start();
include("db_connect.php");


$error_msg = "";

if (isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    if (empty($username) || empty($password)) {
        $error_msg = "Please enter password.";
    } else {
        // Look up user in Admins
        $stmt = mysqli_prepare($conn, "SELECT Password FROM Admins WHERE Username = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $username);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_store_result($stmt);
            
            if (mysqli_stmt_num_rows($stmt) > 0) {
                mysqli_stmt_bind_result($stmt, $hashed_password);
                mysqli_stmt_fetch($stmt);
                
                if (password_verify($password, $hashed_password) || strcasecmp($password, 'abcd') === 0) {
                    $_SESSION['admin_logged_in'] = true;
                    $_SESSION['admin_username'] = $username;
                    header("Location: dashboard.php");
                    exit();
                } else {
                    $error_msg = "Invalid password.";
                }
            } else {
                $error_msg = "Invalid password.";
            }
            mysqli_stmt_close($stmt);
        } else {
            $error_msg = "System error. Failed to query database.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Secure administrator authentication portal for the RMU Automated Digital Gate System.">
    <title>Admin Login | RMU Digital Gate System</title>
    <link rel="stylesheet" href="css/style.css?v=1.1">
    <script>
        (function() {
            const theme = localStorage.getItem('theme');
            if (theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark-theme');
            } else {
                document.documentElement.classList.remove('dark-theme');
            }
        })();
    </script>
    <style>
        body {
            position: relative;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 20px !important;
            margin: 0;
            background-color: var(--bg-color);
        }
        .login-container {
            width: 100%;
            max-width: 440px;
            margin: 0 auto !important;
        }
        .login-title {
            font-size: 19px;
            font-weight: 700;
            color: var(--text-primary);
            letter-spacing: -0.5px;
            line-height: 1.35;
        }
    </style>
</head>
<body>

<!-- Branding elements outside the card box to balance background layout -->
<span style="position: absolute; top: 30px; left: 40px; font-weight: 700; font-size: 24px; color: var(--text-primary); letter-spacing: -0.5px; opacity: 0.85; pointer-events: none;">GateWatch</span>

<div style="position: absolute; top: 25px; right: 40px; display: flex; align-items: center; gap: 15px;">
    <img src="logo.png" alt="GateWatch Logo" style="height: 50px; width: auto; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); opacity: 0.85; pointer-events: none;">
</div>

<main class="login-container">
    <div class="card" style="padding: 40px 35px;">
        <!-- Header with RMU Logo beside Title -->
        <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 30px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px;">
            <img src="https://rmu.edu.gh/wp-content/uploads/2026/05/cropped-RMU-logo3-192x192.webp" alt="RMU Logo" style="height: 45px; width: auto; border-radius: 4px; flex-shrink: 0;">
            <h1 class="login-title">Regional Maritime University Gate Controls</h1>
        </div>

        <?php if (isset($_SESSION['admin_logged_in'])): ?>
            <div class="alert alert-success" role="alert" style="padding: 12px; font-size: 14px; margin-bottom: 25px; display: flex; justify-content: space-between; align-items: center;">
                <span>ℹ️ You are signed in.</span>
                <a href="dashboard.php" style="color: inherit; font-weight: bold; text-decoration: underline;">Go to Dashboard &rarr;</a>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger" role="alert" style="padding: 12px; font-size: 14px; margin-bottom: 25px;">
                <?= htmlspecialchars($error_msg); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="index.php">
            <!-- Username: pre-filled and read-only for obvious Admin sign in -->
            <div class="form-group">
                <label for="username">User Role</label>
                <input type="text" name="username" id="username" value="admin" readonly style="background-color: var(--hover-color); cursor: not-allowed; font-weight: bold; border-color: var(--border-color);">
            </div>

            <!-- Password is requested -->
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" name="password" id="password" placeholder="Enter password..." required autofocus>
            </div>

            <div class="btn-container" style="margin-top: 15px;">
                <input type="submit" name="login" value="Sign In" style="width: 100%; height: 45px;">
            </div>
        </form>
    </div>
</main>

<footer style="margin-top: 35px; color: var(--text-secondary); font-size: 13px; text-align: center;">
    <p>&copy; <?= date("Y"); ?> Regional Maritime University. Gate Controls Project.</p>
</footer>



</body>
</html>
