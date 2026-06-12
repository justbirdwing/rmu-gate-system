<?php
include("includes/auth_check.php");
include("db_connect.php");

$order = isset($_GET['order']) && $_GET['order'] === 'asc' ? 'asc' : 'desc';
$next_order = $order === 'desc' ? 'asc' : 'desc';
$order_btn_text = $order === 'desc' ? 'Sort: Oldest First' : 'Sort: Newest First';

// Filters
$filter_period = isset($_GET['period']) ? trim($_GET['period']) : 'all';
$filter_gate = isset($_GET['gate']) ? trim($_GET['gate']) : 'all';
$filter_status = isset($_GET['status']) ? trim($_GET['status']) : 'all';
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';

$where_clauses = [];

// Period filter
if ($filter_period === 'today') {
    $where_clauses[] = "DATE(l.Entry_Time) = CURDATE()";
} elseif ($filter_period === 'week') {
    $where_clauses[] = "l.Entry_Time >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
} elseif ($filter_period === 'month') {
    $where_clauses[] = "l.Entry_Time >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
} elseif ($filter_period === 'year') {
    $where_clauses[] = "l.Entry_Time >= DATE_SUB(NOW(), INTERVAL 365 DAY)";
} elseif ($filter_period === 'custom') {
    if (!empty($date_from)) {
        $where_clauses[] = "l.Entry_Time >= '" . mysqli_real_escape_string($conn, $date_from) . " 00:00:00'";
    }
    if (!empty($date_to)) {
        $where_clauses[] = "l.Entry_Time <= '" . mysqli_real_escape_string($conn, $date_to) . " 23:59:59'";
    }
} elseif (is_numeric($filter_period)) {
    $year_val = intval($filter_period);
    $where_clauses[] = "YEAR(l.Entry_Time) = $year_val";
}

// Gate filter
if ($filter_gate !== 'all') {
    $where_clauses[] = "l.Gate_Name = '" . mysqli_real_escape_string($conn, $filter_gate) . "'";
}

// Status filter
if ($filter_status !== 'all') {
    $status_db = ($filter_status === 'granted') ? 'Access Granted' : 'Access Denied / Flagged';
    $where_clauses[] = "l.Status = '$status_db'";
}

$where_sql = "";
if (count($where_clauses) > 0) {
    $where_sql = "WHERE " . implode(" AND ", $where_clauses);
}

// Fetch dynamic log years
$years = [];
$years_res = mysqli_query($conn, "SELECT DISTINCT YEAR(Entry_Time) as yr FROM Access_Logs ORDER BY yr DESC");
if ($years_res) {
    while ($row = mysqli_fetch_assoc($years_res)) {
        if (!empty($row['yr'])) {
            $years[] = $row['yr'];
        }
    }
}

// Fetch metrics counts based on filters
$metrics_total = 0;
$metrics_granted = 0;
$metrics_denied = 0;
$metrics_main_gate = 0;
$metrics_back_gate = 0;

$count_sql = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN l.Status = 'Access Granted' THEN 1 ELSE 0 END) as granted,
        SUM(CASE WHEN l.Status = 'Access Denied / Flagged' THEN 1 ELSE 0 END) as denied,
        SUM(CASE WHEN l.Gate_Name = 'Main Gate' THEN 1 ELSE 0 END) as main_gate,
        SUM(CASE WHEN l.Gate_Name = 'Back Gate' THEN 1 ELSE 0 END) as back_gate
    FROM Access_Logs l
    $where_sql
";
$count_res = mysqli_query($conn, $count_sql);
if ($count_res && $row = mysqli_fetch_assoc($count_res)) {
    $metrics_total = intval($row['total']);
    $metrics_granted = intval($row['granted']);
    $metrics_denied = intval($row['denied']);
    $metrics_main_gate = intval($row['main_gate']);
    $metrics_back_gate = intval($row['back_gate']);
}

// Main Logs Query
$sql = "
    SELECT 
        l.Log_ID, 
        l.Plate_Number, 
        l.Gate_Name, 
        l.Status, 
        l.Entry_Time, 
        u.Full_Name, 
        u.Email, 
        u.Phone_Number, 
        u.Role, 
        u.Faculty,
        v.Ownership_Type
    FROM Access_Logs l
    LEFT JOIN Vehicles v ON l.Plate_Number = v.Plate_Number
    LEFT JOIN Users u ON v.User_ID = u.User_ID
    $where_sql
    ORDER BY l.Entry_Time " . ($order === 'asc' ? 'ASC' : 'DESC') . "
";
$result = mysqli_query($conn, $sql);

// Interactive Vehicle Analytics Lookup
$analyze_plate = isset($_GET['analyze_plate']) ? strtoupper(trim($_GET['analyze_plate'])) : '';
$analysis = null;

if (!empty($analyze_plate)) {
    $analysis_sql = "
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN Status = 'Access Granted' THEN 1 ELSE 0 END) as granted,
            SUM(CASE WHEN Status = 'Access Denied / Flagged' THEN 1 ELSE 0 END) as denied,
            SUM(CASE WHEN Gate_Name = 'Main Gate' THEN 1 ELSE 0 END) as main_gate,
            SUM(CASE WHEN Gate_Name = 'Back Gate' THEN 1 ELSE 0 END) as back_gate,
            MAX(Entry_Time) as last_seen
        FROM Access_Logs
        WHERE Plate_Number = ?
    ";
    $analysis_stmt = mysqli_prepare($conn, $analysis_sql);
    if ($analysis_stmt) {
        mysqli_stmt_bind_param($analysis_stmt, "s", $analyze_plate);
        mysqli_stmt_execute($analysis_stmt);
        $res = mysqli_stmt_get_result($analysis_stmt);
        if ($row = mysqli_fetch_assoc($res)) {
            if ($row['total'] > 0) {
                // Fetch driver details if registered
                $driver_stmt = mysqli_prepare($conn, "
                    SELECT u.Full_Name, u.Role, u.Faculty, v.Ownership_Type 
                    FROM Vehicles v
                    JOIN Users u ON v.User_ID = u.User_ID
                    WHERE v.Plate_Number = ?
                ");
                $driver_details = null;
                if ($driver_stmt) {
                    mysqli_stmt_bind_param($driver_stmt, "s", $analyze_plate);
                    mysqli_stmt_execute($driver_stmt);
                    $driver_res = mysqli_stmt_get_result($driver_stmt);
                    if ($d_row = mysqli_fetch_assoc($driver_res)) {
                        $driver_details = $d_row;
                    }
                    mysqli_stmt_close($driver_stmt);
                }
                
                $analysis = [
                    'plate' => $analyze_plate,
                    'total' => $row['total'],
                    'granted' => $row['granted'],
                    'denied' => $row['denied'],
                    'main_gate' => $row['main_gate'],
                    'back_gate' => $row['back_gate'],
                    'last_seen' => $row['last_seen'],
                    'driver' => $driver_details
                ];
            } else {
                $analysis = ['error' => "No pass history found for plate number <strong>" . htmlspecialchars($analyze_plate) . "</strong>."];
            }
        }
        mysqli_stmt_close($analysis_stmt);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="View security access logs for the RMU Digital Gate System. Filter by period, gate and access statuses.">
    <title>Access Logs | RMU Digital Gate System</title>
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
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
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
        .analysis-card {
            background-color: #f0f4ff;
            border: 1.5px solid #bfdbfe;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 25px;
            color: #1e3a8a;
        }
        .analysis-card h3 {
            margin-top: 0;
            margin-bottom: 15px;
            font-size: 16px;
            border-bottom: 1px solid #93c5fd;
            padding-bottom: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .analysis-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap: 10px;
        }
        .btn-sort {
            background-color: var(--hover-color);
            color: var(--text-primary);
            border: 1.5px solid var(--border-color);
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s ease;
        }
        .btn-sort:hover {
            border-color: var(--accent-color);
            background-color: var(--accent-glow);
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
                <h1>Gate Access Logs</h1>
                <p style="margin-bottom: 0;">Monitor, filter, and inspect vehicle gate crossings captured by RMU Gate system cameras.</p>
            </div>
            <div>
                <a href="logs.php?order=<?= $next_order; ?>&period=<?= $filter_period; ?>&gate=<?= $filter_gate; ?>&status=<?= $filter_status; ?>&date_from=<?= urlencode($date_from); ?>&date_to=<?= urlencode($date_to); ?>" class="btn-sort" id="sort-order-btn">
                    <?= $order_btn_text; ?>
                </a>
            </div>
        </div>

        <!-- Filter Form Panel -->
        <form method="GET" action="logs.php" class="filter-panel" id="filter-form">
            <input type="hidden" name="order" value="<?= $order; ?>">
            <div class="filter-grid">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="period" style="font-size: 13px; font-weight: 600;">Time Period</label>
                    <select name="period" id="period" style="padding: 8px 12px; font-size: 13px;">
                        <option value="all" <?= $filter_period === 'all' ? 'selected' : ''; ?>>All Time</option>
                        <option value="today" <?= $filter_period === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="week" <?= $filter_period === 'week' ? 'selected' : ''; ?>>This Week (Last 7 Days)</option>
                        <option value="month" <?= $filter_period === 'month' ? 'selected' : ''; ?>>This Month (Last 30 Days)</option>
                        <option value="year" <?= $filter_period === 'year' ? 'selected' : ''; ?>>This Year (Last 365 Days)</option>
                        <option value="custom" <?= $filter_period === 'custom' ? 'selected' : ''; ?>>Custom Date Range...</option>
                        <?php foreach ($years as $yr): ?>
                            <option value="<?= $yr; ?>" <?= $filter_period == $yr ? 'selected' : ''; ?>>Year: <?= $yr; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="gate" style="font-size: 13px; font-weight: 600;">Gate Location</label>
                    <select name="gate" id="gate" style="padding: 8px 12px; font-size: 13px;">
                        <option value="all" <?= $filter_gate === 'all' ? 'selected' : ''; ?>>All Gates</option>
                        <option value="Main Gate" <?= $filter_gate === 'Main Gate' ? 'selected' : ''; ?>>Main Gate</option>
                        <option value="Back Gate" <?= $filter_gate === 'Back Gate' ? 'selected' : ''; ?>>Back Gate</option>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="status" style="font-size: 13px; font-weight: 600;">Access Status</label>
                    <select name="status" id="status" style="padding: 8px 12px; font-size: 13px;">
                        <option value="all" <?= $filter_status === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                        <option value="granted" <?= $filter_status === 'granted' ? 'selected' : ''; ?>>Access Granted</option>
                        <option value="denied" <?= $filter_status === 'denied' ? 'selected' : ''; ?>>Flagged / Denied</option>
                    </select>
                </div>

                <!-- Custom Date Range Picker Container -->
                <div id="custom-date-container" style="display: <?= $filter_period === 'custom' ? 'flex' : 'none'; ?>; gap: 15px; flex-wrap: wrap; grid-column: span 3; width: 100%; border-top: 1.5px solid var(--border-color); padding-top: 15px; margin-top: 5px;">
                    <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 180px;">
                        <label for="date_from" style="font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--text-secondary);">Start Date</label>
                        <input type="date" name="date_from" id="date_from" value="<?= htmlspecialchars($date_from); ?>" style="padding: 8px 12px; font-size: 13px; width: 100%;">
                    </div>
                    <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 180px;">
                        <label for="date_to" style="font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--text-secondary);">End Date</label>
                        <input type="date" name="date_to" id="date_to" value="<?= htmlspecialchars($date_to); ?>" style="padding: 8px 12px; font-size: 13px; width: 100%;">
                    </div>
                </div>
            </div>
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <input type="submit" value="Apply Filters" class="btn" style="padding: 8px 20px; font-size: 13px; margin: 0;">
                <button type="button" class="reset-filter-btn" id="reset-filters-btn">Reset Filters</button>
            </div>
        </form>

        <!-- Metrics Display Grid -->
        <div class="metrics-grid">
            <div class="mini-card">
                <span class="val" id="metric-total"><?= $metrics_total; ?></span>
                <span class="lbl">Total Logs</span>
            </div>
            <div class="mini-card" style="border-left: 3.5px solid var(--success-color);">
                <span class="val" id="metric-granted" style="color: var(--success-color);"><?= $metrics_granted; ?></span>
                <span class="lbl">Access Granted</span>
            </div>
            <div class="mini-card" style="border-left: 3.5px solid var(--danger-color);">
                <span class="val" id="metric-denied" style="color: var(--danger-color);"><?= $metrics_denied; ?></span>
                <span class="lbl">Flagged / Denied</span>
            </div>
            <div class="mini-card">
                <span class="val" id="metric-distribution" style="font-size: 15px; font-family: monospace; height: 36px; display: flex; align-items: center; justify-content: center; font-weight: bold;">
                    M: <?= $metrics_main_gate; ?> | B: <?= $metrics_back_gate; ?>
                </span>
                <span class="lbl">Gate distribution</span>
            </div>
        </div>

        <!-- Vehicle Search/Analytics Lookup Widget -->
        <div style="background-color: var(--hover-color); border: 1.5px solid var(--border-color); border-radius: 12px; padding: 20px; margin-bottom: 25px;">
            <h3 style="margin-top: 0; margin-bottom: 8px; font-size: 15px;">🚗 Vehicle Pass History & Analytics</h3>
            <p style="font-size: 12px; color: var(--text-secondary); margin-bottom: 15px;">Type a plate number below to view dynamic history and access records for that specific vehicle.</p>
            <form method="GET" action="logs.php" style="display: flex; gap: 10px; flex-wrap: wrap;">
                <input type="hidden" name="period" value="<?= $filter_period; ?>">
                <input type="hidden" name="gate" value="<?= $filter_gate; ?>">
                <input type="hidden" name="status" value="<?= $filter_status; ?>">
                <input type="hidden" name="date_from" value="<?= htmlspecialchars($date_from); ?>">
                <input type="hidden" name="date_to" value="<?= htmlspecialchars($date_to); ?>">
                <input type="text" name="analyze_plate" placeholder="e.g. GS-1234-23" value="<?= htmlspecialchars($analyze_plate); ?>" style="flex: 1; min-width: 150px; padding: 8px 12px; font-size: 13px; border-radius: 6px; border: 1.5px solid var(--border-color);" required>
                <input type="submit" value="Analyze Plate" class="btn" style="padding: 8px 16px; font-size: 13px; margin: 0; background-color: var(--accent-color);">
                <?php if (!empty($analyze_plate)): ?>
                    <a href="logs.php?period=<?= $filter_period; ?>&gate=<?= $filter_gate; ?>&status=<?= $filter_status; ?>&date_from=<?= urlencode($date_from); ?>&date_to=<?= urlencode($date_to); ?>" class="btn" style="padding: 8px 16px; font-size: 13px; background-color: var(--text-secondary); text-decoration: none; display: inline-flex; align-items: center; justify-content: center; height: auto;">Clear Analytics</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Vehicle Analysis Card Output -->
        <?php if (!empty($analyze_plate) && $analysis): ?>
            <div class="analysis-card">
                <?php if (isset($analysis['error'])): ?>
                    <p style="margin: 0; font-weight: 600;"><?= $analysis['error']; ?></p>
                <?php else: ?>
                    <h3>
                        <span>Pass History Analysis for <strong><?= htmlspecialchars($analysis['plate']); ?></strong></span>
                        <?php if ($analysis['driver']): ?>
                            <span style="font-size: 12px; background: #bfdbfe; color: #1e40af; padding: 3px 8px; border-radius: 4px; font-weight: normal;">
                                Registered Owner: <?= htmlspecialchars($analysis['driver']['Full_Name']); ?> (<?= htmlspecialchars($analysis['driver']['Role']); ?>)
                            </span>
                        <?php else: ?>
                            <span style="font-size: 12px; background: #fecaca; color: #991b1b; padding: 3px 8px; border-radius: 4px; font-weight: normal;">Unregistered Vehicle</span>
                        <?php endif; ?>
                    </h3>
                    <div class="analysis-stats">
                        <div><strong>Total Crossings:</strong> <?= $analysis['total']; ?></div>
                        <div><strong>Access Granted:</strong> <span style="color: #16a34a; font-weight: bold;"><?= $analysis['granted']; ?></span></div>
                        <div><strong>Access Denied:</strong> <span style="color: #dc2626; font-weight: bold;"><?= $analysis['denied']; ?></span></div>
                        <div><strong>Main Gate Logs:</strong> <?= $analysis['main_gate']; ?></div>
                        <div><strong>Back Gate Logs:</strong> <?= $analysis['back_gate']; ?></div>
                        <div><strong>Last Seen:</strong> <span style="font-size: 12px;"><?= $analysis['last_seen']; ?></span></div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Dynamic Container for "No Logs found" Warning -->
        <div class="alert alert-danger" id="no-logs-alert" style="display: <?= (!$result || mysqli_num_rows($result) == 0) ? 'block' : 'none'; ?>; margin-top: 20px;">
            No access logs match the selected filters.
        </div>

        <!-- Table Display -->
        <div class="table-container" style="display: ($result && mysqli_num_rows($result) > 0) ? 'block' : 'none';">
            <table id="logs-table">
                <thead>
                    <tr>
                        <th>Log ID</th>
                        <th>Plate Number</th>
                        <th>Gate Location</th>
                        <th>Driver Name</th>
                        <th>Contact Details</th>
                        <th>Role</th>
                        <th>Faculty / Office / Affiliation</th>
                        <th>Captured Time</th>
                        <th>Access Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && mysqli_num_rows($result) > 0): ?>
                        <?php while ($row = mysqli_fetch_assoc($result)): ?>
                            <tr data-time="<?= htmlspecialchars($row['Entry_Time']); ?>" 
                                data-gate="<?= htmlspecialchars($row['Gate_Name']); ?>" 
                                data-status="<?= $row['Status'] === 'Access Granted' ? 'granted' : 'denied'; ?>">
                                <td><?= htmlspecialchars($row['Log_ID']); ?></td>
                                <td style="font-family: monospace; font-weight: bold; font-size: 15px; letter-spacing: 0.5px;">
                                    <?= htmlspecialchars($row['Plate_Number']); ?>
                                    <?php if (!empty($row['Ownership_Type'])): ?>
                                        <br><span style="font-size: 10px; font-weight: normal; color: var(--text-secondary); text-transform: uppercase; font-family: 'Outfit', sans-serif;"><?= htmlspecialchars($row['Ownership_Type']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($row['Gate_Name']); ?></td>
                                <td>
                                    <?= !empty($row['Full_Name']) ? htmlspecialchars($row['Full_Name']) : '<span style="color: var(--danger-color); font-style: italic;">Unknown Vehicle</span>'; ?>
                                </td>
                                <td>
                                    <?= !empty($row['Email']) ? htmlspecialchars($row['Email']) : '-'; ?>
                                    <?php if (!empty($row['Phone_Number'])): ?>
                                        <br><small style="color: var(--text-secondary);"><?= htmlspecialchars($row['Phone_Number']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= !empty($row['Role']) ? htmlspecialchars($row['Role']) : '-'; ?></td>
                                <td><?= !empty($row['Faculty']) ? htmlspecialchars($row['Faculty']) : '-'; ?></td>
                                <td><?= htmlspecialchars($row['Entry_Time']); ?></td>
                                <td>
                                    <?php if ($row['Status'] === 'Access Granted'): ?>
                                        <span class="badge badge-granted">Access Granted</span>
                                    <?php else: ?>
                                        <span class="badge badge-denied">Flagged / Denied</span>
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
    const gateSelect = document.getElementById('gate');
    const statusSelect = document.getElementById('status');
    const dateFromInput = document.getElementById('date_from');
    const dateToInput = document.getElementById('date_to');
    const customDateContainer = document.getElementById('custom-date-container');
    const resetFiltersBtn = document.getElementById('reset-filters-btn');
    const tableContainer = document.querySelector('.table-container');
    const noLogsAlert = document.getElementById('no-logs-alert');

    // Toggle Custom Date range view
    function toggleCustomDate() {
        if (periodSelect.value === 'custom') {
            customDateContainer.style.display = 'flex';
        } else {
            customDateContainer.style.display = 'none';
        }
    }
    
    periodSelect.addEventListener('change', toggleCustomDate);

    // Instant Filter Logic
    function applyInstantFilters() {
        const period = periodSelect.value;
        const gate = gateSelect.value;
        const status = statusSelect.value;
        const dateFrom = dateFromInput ? dateFromInput.value : '';
        const dateTo = dateToInput ? dateToInput.value : '';

        const rows = document.querySelectorAll('#logs-table tbody tr');
        let total = 0;
        let granted = 0;
        let denied = 0;
        let mainGate = 0;
        let backGate = 0;

        rows.forEach(row => {
            const rowTimeStr = row.getAttribute('data-time');
            const rowGate = row.getAttribute('data-gate');
            const rowStatus = row.getAttribute('data-status');

            let matchGate = (gate === 'all' || rowGate === gate);
            let matchStatus = (status === 'all' || rowStatus === status);
            let matchPeriod = true;

            if (rowTimeStr) {
                // Replace hyphens with slashes for cross-browser Date parsing support
                const rowTime = new Date(rowTimeStr.replace(/-/g, '/'));

                if (period === 'today') {
                    const today = new Date();
                    matchPeriod = (rowTime.toDateString() === today.toDateString());
                } else if (period === 'week') {
                    const oneWeekAgo = new Date();
                    oneWeekAgo.setDate(oneWeekAgo.getDate() - 7);
                    matchPeriod = (rowTime >= oneWeekAgo);
                } else if (period === 'month') {
                    const oneMonthAgo = new Date();
                    oneMonthAgo.setDate(oneMonthAgo.getDate() - 30);
                    matchPeriod = (rowTime >= oneMonthAgo);
                } else if (period === 'year') {
                    const oneYearAgo = new Date();
                    oneYearAgo.setDate(oneYearAgo.getDate() - 365);
                    matchPeriod = (rowTime >= oneYearAgo);
                } else if (period === 'custom') {
                    if (dateFrom) {
                        const fromTime = new Date(dateFrom + ' 00:00:00');
                        if (rowTime < fromTime) matchPeriod = false;
                    }
                    if (dateTo) {
                        const toTime = new Date(dateTo + ' 23:59:59');
                        if (rowTime > toTime) matchPeriod = false;
                    }
                } else if (!isNaN(period) && period !== 'all') {
                    // Filter by specific year
                    const filterYear = parseInt(period);
                    matchPeriod = (rowTime.getFullYear() === filterYear);
                }
            }

            if (matchGate && matchStatus && matchPeriod) {
                row.style.display = '';
                total++;
                if (rowStatus === 'granted') {
                    granted++;
                } else {
                    denied++;
                }

                if (rowGate === 'Main Gate') {
                    mainGate++;
                } else if (rowGate === 'Back Gate') {
                    backGate++;
                }
            } else {
                row.style.display = 'none';
            }
        });

        // Update counters in Metrics Grid
        document.getElementById('metric-total').textContent = total;
        document.getElementById('metric-granted').textContent = granted;
        document.getElementById('metric-denied').textContent = denied;
        document.getElementById('metric-distribution').textContent = `M: ${mainGate} | B: ${backGate}`;

        // Handle alert display
        if (total === 0) {
            noLogsAlert.style.display = 'block';
            tableContainer.style.display = 'none';
        } else {
            noLogsAlert.style.display = 'none';
            tableContainer.style.display = 'block';
        }
    }

    // Attach listeners for Instant Filtering
    periodSelect.addEventListener('change', applyInstantFilters);
    gateSelect.addEventListener('change', applyInstantFilters);
    statusSelect.addEventListener('change', applyInstantFilters);
    if (dateFromInput) dateFromInput.addEventListener('input', applyInstantFilters);
    if (dateToInput) dateToInput.addEventListener('input', applyInstantFilters);

    // Reset Filters Listener
    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function() {
            periodSelect.value = 'all';
            gateSelect.value = 'all';
            statusSelect.value = 'all';
            if (dateFromInput) dateFromInput.value = '';
            if (dateToInput) dateToInput.value = '';
            toggleCustomDate();
            applyInstantFilters();

            // Clean query parameters from URL without reloading page
            if (window.history.pushState) {
                window.history.pushState({}, document.title, window.location.pathname);
            }
        });
    }

    // Initial check on load
    applyInstantFilters();
</script>

</body>
</html>