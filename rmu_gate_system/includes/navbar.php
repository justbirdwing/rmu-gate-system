<?php
$current_page = basename($_SERVER['PHP_SELF']);
?>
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
<div class="navbar">
    <a href="dashboard.php" class="navbar-brand">
        <img src="https://rmu.edu.gh/wp-content/uploads/2026/05/cropped-RMU-logo3-192x192.webp" alt="RMU Logo" style="height: 35px; width: auto; border-radius: 4px;">
        RMU <span>Gate System</span>
    </a>
    <div class="navbar-links">
        <a href="dashboard.php" class="nav-item <?= $current_page == 'dashboard.php' ? 'active' : '' ?>">Home</a>
        <a href="register_user.php" class="nav-item <?= $current_page == 'register_user.php' ? 'active' : '' ?>">Register User</a>
        <a href="register_vehicle.php" class="nav-item <?= $current_page == 'register_vehicle.php' ? 'active' : '' ?>">Register Vehicle</a>
        <a href="verify_plate.php" class="nav-item <?= $current_page == 'verify_plate.php' ? 'active' : '' ?>">Verify Plate</a>
        <a href="logs.php" class="nav-item <?= $current_page == 'logs.php' ? 'active' : '' ?>">Logs</a>
        <a href="registry.php" class="nav-item <?= $current_page == 'registry.php' ? 'active' : '' ?>">Registry</a>
        <a href="logout.php" class="nav-item" style="color: var(--danger-color); font-weight: 600;">Logout</a>
        
        <!-- Dark Mode Toggle Button -->
        <button id="theme-toggle" class="theme-toggle-btn" aria-label="Toggle Dark Mode" title="Toggle Light/Dark Theme">
            <svg class="sun-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="5"></circle>
                <line x1="12" y1="1" x2="12" y2="3"></line>
                <line x1="12" y1="21" x2="12" y2="23"></line>
                <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
                <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
                <line x1="1" y1="12" x2="3" y2="12"></line>
                <line x1="21" y1="12" x2="23" y2="12"></line>
                <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
                <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
            </svg>
            <svg class="moon-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
            </svg>
        </button>
    </div>
</div>
<script>
    document.getElementById('theme-toggle').addEventListener('click', function() {
        const isDark = document.documentElement.classList.toggle('dark-theme');
        localStorage.setItem('theme', isDark ? 'dark' : 'light');
    });
</script>