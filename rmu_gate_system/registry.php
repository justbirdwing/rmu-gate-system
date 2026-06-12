<?php
include("includes/auth_check.php");
include("db_connect.php");

// Filters
$filter_role = isset($_GET['role']) ? trim($_GET['role']) : 'all';
$filter_faculty = isset($_GET['faculty']) ? trim($_GET['faculty']) : 'all';
$filter_period = isset($_GET['period']) ? trim($_GET['period']) : 'all';
$reg_date_from = isset($_GET['reg_date_from']) ? trim($_GET['reg_date_from']) : '';
$reg_date_to = isset($_GET['reg_date_to']) ? trim($_GET['reg_date_to']) : '';

$where_clauses = [];

if ($filter_role !== 'all') {
    $where_clauses[] = "u.Role = '" . mysqli_real_escape_string($conn, $filter_role) . "'";
}

if ($filter_faculty !== 'all') {
    $where_clauses[] = "u.Faculty = '" . mysqli_real_escape_string($conn, $filter_faculty) . "'";
}

if ($filter_period === 'today') {
    $where_clauses[] = "DATE(u.Created_At) = CURDATE()";
} elseif ($filter_period === 'week') {
    $where_clauses[] = "u.Created_At >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
} elseif ($filter_period === 'month') {
    $where_clauses[] = "u.Created_At >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
} elseif ($filter_period === 'year') {
    $where_clauses[] = "u.Created_At >= DATE_SUB(NOW(), INTERVAL 365 DAY)";
} elseif ($filter_period === 'custom') {
    if (!empty($reg_date_from)) {
        $where_clauses[] = "u.Created_At >= '" . mysqli_real_escape_string($conn, $reg_date_from) . " 00:00:00'";
    }
    if (!empty($reg_date_to)) {
        $where_clauses[] = "u.Created_At <= '" . mysqli_real_escape_string($conn, $reg_date_to) . " 23:59:59'";
    }
} elseif (is_numeric($filter_period)) {
    $year_val = intval($filter_period);
    $where_clauses[] = "YEAR(u.Created_At) = $year_val";
}

$where_sql = "";
if (count($where_clauses) > 0) {
    $where_sql = "WHERE " . implode(" AND ", $where_clauses);
}

// Fetch dynamic faculties list from DB for filters
$faculties_list = [];
$fac_res = mysqli_query($conn, "SELECT DISTINCT Faculty FROM Users ORDER BY Faculty ASC");
if ($fac_res) {
    while ($row = mysqli_fetch_assoc($fac_res)) {
        if (!empty($row['Faculty'])) {
            $faculties_list[] = $row['Faculty'];
        }
    }
}

// Fetch dynamic registration years for filters
$reg_years = [];
$y_res = mysqli_query($conn, "SELECT DISTINCT YEAR(Created_At) as yr FROM Users ORDER BY yr DESC");
if ($y_res) {
    while ($row = mysqli_fetch_assoc($y_res)) {
        if (!empty($row['yr'])) {
            $reg_years[] = $row['yr'];
        }
    }
}

// Fetch dynamic summary metrics
$metrics_users = 0;
$metrics_vehicles = 0;

$metrics_sql = "
    SELECT 
        COUNT(DISTINCT u.User_ID) as total_users,
        COUNT(v.Plate_Number) as total_vehicles
    FROM Users u
    LEFT JOIN Vehicles v ON u.User_ID = v.User_ID
    $where_sql
";
$metrics_res = mysqli_query($conn, $metrics_sql);
if ($metrics_res && $row = mysqli_fetch_assoc($metrics_res)) {
    $metrics_users = intval($row['total_users']);
    $metrics_vehicles = intval($row['total_vehicles']);
}

$avg_vehicles = ($metrics_users > 0) ? round($metrics_vehicles / $metrics_users, 2) : 0;

// Fetch filtered registered users (including Created_At attribute for frontend date filtering)
$sql = "
    SELECT 
        u.User_ID, 
        u.Full_Name, 
        u.Email, 
        u.Role, 
        u.Faculty, 
        u.Created_At,
        GROUP_CONCAT(v.Plate_Number ORDER BY v.Plate_Number ASC SEPARATOR ', ') as Plates,
        COUNT(v.Plate_Number) as Vehicle_Count
    FROM Users u
    LEFT JOIN Vehicles v ON u.User_ID = v.User_ID
    $where_sql
    GROUP BY u.User_ID, u.Full_Name, u.Email, u.Role, u.Faculty, u.Created_At
    ORDER BY u.Full_Name ASC
";
$result = mysqli_query($conn, $sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="User & Vehicle Registry for the RMU Automated Digital Gate System.">
    <title>Registry Directory | RMU Digital Gate System</title>
    <link rel="stylesheet" href="css/style.css?v=1.1">
    <style>
        .filter-panel {
            background-color: var(--card-bg, #ffffff);
            border: 1.5px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 25px;
        }
        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }
        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        .mini-card {
            background: var(--bg-color);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 15px;
            text-align: center;
        }
        .mini-card .val {
            font-size: 24px;
            font-weight: 700;
            color: var(--accent-color);
            display: block;
        }
        .mini-card .lbl {
            font-size: 12px;
            color: var(--text-secondary);
            margin-top: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .search-container {
            margin-bottom: 25px;
            position: relative;
            max-width: 450px;
        }
        .search-input {
            width: 100%;
            padding: 12px 20px;
            font-size: 14px;
            border-radius: 8px;
            border: 1.5px solid var(--border-color);
            background-color: var(--bg-color);
            color: var(--text-primary);
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .search-input:focus {
            border-color: var(--accent-color);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }
        .plate-chip {
            font-family: monospace;
            font-size: 13px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 6px;
            background-color: var(--hover-color);
            color: var(--text-primary);
            border: 1.5px solid var(--border-color);
            display: inline-block;
            margin-right: 5px;
            margin-bottom: 3px;
            letter-spacing: 0.5px;
        }
        .no-vehicles-text {
            color: var(--text-secondary);
            font-style: italic;
            font-size: 13px;
        }
        .reset-filter-btn {
            font-size: 13px;
            color: var(--text-secondary);
            text-decoration: none;
            cursor: pointer;
            padding: 8px 16px;
            border-radius: 6px;
            border: 1.5px solid transparent;
            transition: all 0.2s ease;
        }
        .reset-filter-btn:hover {
            background-color: var(--hover-color);
            border-color: var(--border-color);
            color: var(--text-primary);
        }
    </style>
</head>
<body>

<header>
    <?php include("includes/navbar.php"); ?>
</header>

<main class="container">
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 15px;">
            <div>
                <h1>User & Vehicle Registry</h1>
                <p style="margin-bottom: 0;">Alphabetical directory of all registered system users and their linked vehicle permissions.</p>
            </div>
        </div>

        <!-- Filter Panel -->
        <form method="GET" action="registry.php" class="filter-panel" id="filter-form">
            <div class="filter-grid">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="period" style="font-size: 13px; font-weight: 600;">Registration Period</label>
                    <select name="period" id="period" style="padding: 8px 12px; font-size: 13px;">
                        <option value="all" <?= $filter_period === 'all' ? 'selected' : ''; ?>>All Time</option>
                        <option value="today" <?= $filter_period === 'today' ? 'selected' : ''; ?>>Registered Today</option>
                        <option value="week" <?= $filter_period === 'week' ? 'selected' : ''; ?>>Registered This Week</option>
                        <option value="month" <?= $filter_period === 'month' ? 'selected' : ''; ?>>Registered This Month</option>
                        <option value="year" <?= $filter_period === 'year' ? 'selected' : ''; ?>>Registered This Year</option>
                        <option value="custom" <?= $filter_period === 'custom' ? 'selected' : ''; ?>>Custom Date Range...</option>
                        <?php foreach ($reg_years as $yr): ?>
                            <option value="<?= $yr; ?>" <?= $filter_period == $yr ? 'selected' : ''; ?>>Year: <?= $yr; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="role" style="font-size: 13px; font-weight: 600;">Role / Status</label>
                    <select name="role" id="role" style="padding: 8px 12px; font-size: 13px;">
                        <option value="all" <?= $filter_role === 'all' ? 'selected' : ''; ?>>All Roles</option>
                        <option value="Student" <?= $filter_role === 'Student' ? 'selected' : ''; ?>>Student</option>
                        <option value="Academic Staff" <?= $filter_role === 'Academic Staff' ? 'selected' : ''; ?>>Academic Staff</option>
                        <option value="Administrative and Support Staff" <?= $filter_role === 'Administrative and Support Staff' ? 'selected' : ''; ?>>Administrative and Support Staff</option>
                        <option value="Affiliate" <?= $filter_role === 'Affiliate' ? 'selected' : ''; ?>>Affiliate</option>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="faculty" style="font-size: 13px; font-weight: 600;">Faculty / Department / Office</label>
                    <select name="faculty" id="faculty" style="padding: 8px 12px; font-size: 13px;">
                        <option value="all" <?= $filter_faculty === 'all' ? 'selected' : ''; ?>>All Faculties/Offices</option>
                        <?php foreach ($faculties_list as $fac): ?>
                            <option value="<?= htmlspecialchars($fac); ?>" <?= $filter_faculty === $fac ? 'selected' : ''; ?>><?= htmlspecialchars($fac); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Custom Registration Date Range inputs -->
                <div id="custom-date-container" style="display: <?= $filter_period === 'custom' ? 'flex' : 'none'; ?>; gap: 15px; flex-wrap: wrap; grid-column: span 3; width: 100%; border-top: 1.5px solid var(--border-color); padding-top: 15px; margin-top: 5px;">
                    <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 180px;">
                        <label for="reg_date_from" style="font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--text-secondary);">Start Registration Date</label>
                        <input type="date" name="reg_date_from" id="reg_date_from" value="<?= htmlspecialchars($reg_date_from); ?>" style="padding: 8px 12px; font-size: 13px; width: 100%;">
                    </div>
                    <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 180px;">
                        <label for="reg_date_to" style="font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--text-secondary);">End Registration Date</label>
                        <input type="date" name="reg_date_to" id="reg_date_to" value="<?= htmlspecialchars($reg_date_to); ?>" style="padding: 8px 12px; font-size: 13px; width: 100%;">
                    </div>
                </div>
            </div>
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <input type="submit" value="Apply Filters" class="btn" style="padding: 8px 20px; font-size: 13px; margin: 0;">
                <button type="button" class="reset-filter-btn" id="reset-filters-btn">Reset Filters</button>
            </div>
        </form>

        <!-- Registry Metrics -->
        <div class="metrics-grid">
            <div class="mini-card">
                <span class="val" id="metric-users"><?= $metrics_users; ?></span>
                <span class="lbl">Registered Users</span>
            </div>
            <div class="mini-card">
                <span class="val" id="metric-vehicles" style="color: var(--success-color);"><?= $metrics_vehicles; ?></span>
                <span class="lbl">Registered Vehicles</span>
            </div>
            <div class="mini-card">
                <span class="val" id="metric-avg" style="color: var(--accent-color);"><?= $avg_vehicles; ?></span>
                <span class="lbl">Vehicles per User</span>
            </div>
        </div>

        <!-- Real-Time Search Box -->
        <div class="search-container">
            <input type="text" id="search-input" class="search-input" placeholder="Search by name, email, role, or plate number..." autocomplete="off">
        </div>

        <!-- Dynamic Container for "No Users found" Warning -->
        <div class="alert alert-danger" id="no-registry-alert" style="display: <?= (!$result || mysqli_num_rows($result) == 0) ? 'block' : 'none'; ?>; margin-top: 20px;">
            No registered users match the selected filters.
        </div>

        <!-- Table Display -->
        <div class="table-container" style="display: ($result && mysqli_num_rows($result) > 0) ? 'block' : 'none';">
            <table id="registry-table">
                <thead>
                    <tr>
                        <th>User ID</th>
                        <th>Full Name</th>
                        <th>Role / Status</th>
                        <th>RMU Email</th>
                        <th>Faculty / Office / Affiliation</th>
                        <th>Registered Vehicle(s)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && mysqli_num_rows($result) > 0): ?>
                        <?php while ($row = mysqli_fetch_assoc($result)): ?>
                            <?php 
                            $plates_list = !empty($row['Plates']) ? $row['Plates'] : "";
                            ?>
                            <tr data-name="<?= htmlspecialchars($row['Full_Name']); ?>" 
                                data-email="<?= htmlspecialchars($row['Email'] ?? ''); ?>" 
                                data-role="<?= htmlspecialchars($row['Role']); ?>" 
                                data-faculty="<?= htmlspecialchars($row['Faculty']); ?>" 
                                data-plates="<?= htmlspecialchars($plates_list); ?>"
                                data-regtime="<?= htmlspecialchars($row['Created_At']); ?>">
                                <td><?= htmlspecialchars($row['User_ID']); ?></td>
                                <td><strong><?= htmlspecialchars($row['Full_Name']); ?></strong></td>
                                <td><?= htmlspecialchars($row['Role']); ?></td>
                                <td><?= !empty($row['Email']) ? htmlspecialchars($row['Email']) : '-'; ?></td>
                                <td><?= htmlspecialchars($row['Faculty']); ?></td>
                                <td>
                                    <?php if (!empty($plates_list)): ?>
                                        <?php 
                                        $individual_plates = explode(', ', $plates_list);
                                        foreach ($individual_plates as $plate): 
                                        ?>
                                            <span class="plate-chip"><?= htmlspecialchars($plate); ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="no-vehicles-text">No vehicles bound</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<footer class="text-center" style="margin-top: 40px; color: var(--text-secondary); font-size: 14px;">
    <p>&copy; <?= date("Y"); ?> Regional Maritime University. Automated Gate System Project.</p>
</footer>

<script>
    // Elements
    const periodSelect = document.getElementById('period');
    const roleSelect = document.getElementById('role');
    const facultySelect = document.getElementById('faculty');
    const regDateFromInput = document.getElementById('reg_date_from');
    const regDateToInput = document.getElementById('reg_date_to');
    const customDateContainer = document.getElementById('custom-date-container');
    const searchInput = document.getElementById('search-input');
    const resetFiltersBtn = document.getElementById('reset-filters-btn');
    const tableContainer = document.querySelector('.table-container');
    const noRegistryAlert = document.getElementById('no-registry-alert');

    // Toggle Custom Date range view
    function toggleCustomDate() {
        if (periodSelect.value === 'custom') {
            customDateContainer.style.display = 'flex';
        } else {
            customDateContainer.style.display = 'none';
        }
    }
    
    periodSelect.addEventListener('change', toggleCustomDate);

    // Instant Filter Logic (composables with text query search)
    function applyInstantRegistryFilters() {
        const period = periodSelect.value;
        const role = roleSelect.value;
        const faculty = facultySelect.value;
        const regDateFrom = regDateFromInput ? regDateFromInput.value : '';
        const regDateTo = regDateToInput ? regDateToInput.value : '';
        const query = searchInput.value.toLowerCase().trim();

        const rows = document.querySelectorAll('#registry-table tbody tr');
        let totalUsers = 0;
        let totalVehicles = 0;

        rows.forEach(row => {
            const rowRegTimeStr = row.getAttribute('data-regtime');
            const rowRole = row.getAttribute('data-role');
            const rowFaculty = row.getAttribute('data-faculty');
            const rowPlatesStr = row.getAttribute('data-plates') || '';
            const name = row.getAttribute('data-name').toLowerCase();
            const email = row.getAttribute('data-email').toLowerCase();

            let matchRole = (role === 'all' || rowRole === role);
            let matchFaculty = (faculty === 'all' || rowFaculty === faculty);
            let matchPeriod = true;
            let matchSearch = true;

            // 1. Time Period match
            if (rowRegTimeStr) {
                const rowRegTime = new Date(rowRegTimeStr.replace(/-/g, '/'));

                if (period === 'today') {
                    const today = new Date();
                    matchPeriod = (rowRegTime.toDateString() === today.toDateString());
                } else if (period === 'week') {
                    const oneWeekAgo = new Date();
                    oneWeekAgo.setDate(oneWeekAgo.getDate() - 7);
                    matchPeriod = (rowRegTime >= oneWeekAgo);
                } else if (period === 'month') {
                    const oneMonthAgo = new Date();
                    oneMonthAgo.setDate(oneMonthAgo.getDate() - 30);
                    matchPeriod = (rowRegTime >= oneMonthAgo);
                } else if (period === 'year') {
                    const oneYearAgo = new Date();
                    oneYearAgo.setDate(oneYearAgo.getDate() - 365);
                    matchPeriod = (rowRegTime >= oneYearAgo);
                } else if (period === 'custom') {
                    if (regDateFrom) {
                        const fromTime = new Date(regDateFrom + ' 00:00:00');
                        if (rowRegTime < fromTime) matchPeriod = false;
                    }
                    if (regDateTo) {
                        const toTime = new Date(regDateTo + ' 23:59:59');
                        if (rowRegTime > toTime) matchPeriod = false;
                    }
                } else if (!isNaN(period) && period !== 'all') {
                    const filterYear = parseInt(period);
                    matchPeriod = (rowRegTime.getFullYear() === filterYear);
                }
            }

            // 2. Text Search Match
            if (query.length > 0) {
                matchSearch = (
                    name.includes(query) || 
                    email.includes(query) || 
                    rowRole.toLowerCase().includes(query) || 
                    rowFaculty.toLowerCase().includes(query) || 
                    rowPlatesStr.toLowerCase().includes(query)
                );
            }

            if (matchRole && matchFaculty && matchPeriod && matchSearch) {
                row.style.display = '';
                totalUsers++;
                const platesArray = rowPlatesStr ? rowPlatesStr.split(', ') : [];
                totalVehicles += platesArray.length;
            } else {
                row.style.display = 'none';
            }
        });

        // Update Registry metrics counters
        document.getElementById('metric-users').textContent = totalUsers;
        document.getElementById('metric-vehicles').textContent = totalVehicles;
        document.getElementById('metric-avg').textContent = (totalUsers > 0) ? (totalVehicles / totalUsers).toFixed(2) : '0';

        // Handle Alert Display
        if (totalUsers === 0) {
            noRegistryAlert.style.display = 'block';
            tableContainer.style.display = 'none';
        } else {
            noRegistryAlert.style.display = 'none';
            tableContainer.style.display = 'block';
        }
    }

    // Attach filters listeners
    periodSelect.addEventListener('change', applyInstantRegistryFilters);
    roleSelect.addEventListener('change', applyInstantRegistryFilters);
    facultySelect.addEventListener('change', applyInstantRegistryFilters);
    if (regDateFromInput) regDateFromInput.addEventListener('input', applyInstantRegistryFilters);
    if (regDateToInput) regDateToInput.addEventListener('input', applyInstantRegistryFilters);
    searchInput.addEventListener('input', applyInstantRegistryFilters);

    // Reset Filters Listener
    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function() {
            periodSelect.value = 'all';
            roleSelect.value = 'all';
            facultySelect.value = 'all';
            searchInput.value = '';
            if (regDateFromInput) regDateFromInput.value = '';
            if (regDateToInput) regDateToInput.value = '';
            toggleCustomDate();
            applyInstantRegistryFilters();

            // Clear query parameters from URL
            if (window.history.pushState) {
                window.history.pushState({}, document.title, window.location.pathname);
            }
        });
    }

    // Initial check on page load
    applyInstantRegistryFilters();
</script>

</body>
</html>
