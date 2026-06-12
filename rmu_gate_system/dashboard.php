<?php
include("includes/auth_check.php");
include("db_connect.php");

// Handle database reset
if (isset($_GET['reset_db'])) {
    mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 0");
    mysqli_query($conn, "TRUNCATE TABLE `Access_Logs`");
    mysqli_query($conn, "TRUNCATE TABLE `Vehicles`");
    mysqli_query($conn, "TRUNCATE TABLE `Users`");
    mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 1");
    $_SESSION['success_msg'] = "System database has been successfully reset.";
    header("Location: dashboard.php");
    exit();
}

// Read and handle gate statuses
$status_file = __DIR__ . '/gate_status.json';
$gate_status = ['Main Gate' => 'Active', 'Back Gate' => 'Active'];
clearstatcache();
if (file_exists($status_file)) {
    $decoded = json_decode(file_get_contents($status_file), true);
    if (is_array($decoded)) {
        foreach ($decoded as $k => $v) {
            $normalized_k = ($k === 'Main Gate' || $k === 'Back Gate') ? $k : (($k === 'Main Gate Cam' || strpos($k, 'Main') !== false) ? 'Main Gate' : 'Back Gate');
            $normalized_v = (strcasecmp($v, 'Active') === 0) ? 'Active' : 'Offline';
            $gate_status[$normalized_k] = $normalized_v;
        }
    }
}

if (isset($_GET['toggle_gate'])) {
    $gate = trim($_GET['toggle_gate']);
    if ($gate === 'Main Gate' || $gate === 'Back Gate') {
        $current = isset($gate_status[$gate]) ? $gate_status[$gate] : 'Active';
        $gate_status[$gate] = (strcasecmp($current, 'Active') === 0) ? 'Offline' : 'Active';
        file_put_contents($status_file, json_encode($gate_status, JSON_PRETTY_PRINT));
    }
    header("Location: dashboard.php");
    exit();
}

// Handle User Deletion
if (isset($_GET['delete_user'])) {
    $delete_id = intval($_GET['delete_user']);
    $stmt = mysqli_prepare($conn, "DELETE FROM Users WHERE User_ID = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $delete_id);
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success_msg'] = "User and their associated vehicles deleted successfully.";
        } else {
            $_SESSION['error_msg'] = "Failed to delete user.";
        }
        mysqli_stmt_close($stmt);
    }
    header("Location: dashboard.php");
    exit();
}

// Handle Vehicle Deletion
if (isset($_GET['delete_vehicle'])) {
    $delete_plate = trim($_GET['delete_vehicle']);
    
    // 1. Find the owner's User_ID
    $user_id = 0;
    $find_stmt = mysqli_prepare($conn, "SELECT User_ID FROM Vehicles WHERE Plate_Number = ?");
    if ($find_stmt) {
        mysqli_stmt_bind_param($find_stmt, "s", $delete_plate);
        mysqli_stmt_execute($find_stmt);
        mysqli_stmt_bind_result($find_stmt, $user_id);
        mysqli_stmt_fetch($find_stmt);
        mysqli_stmt_close($find_stmt);
    }

    // 2. Delete the vehicle
    $stmt = mysqli_prepare($conn, "DELETE FROM Vehicles WHERE Plate_Number = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $delete_plate);
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success_msg'] = "Vehicle <strong>" . htmlspecialchars($delete_plate) . "</strong> deleted successfully.";
            
            // 3. If a valid owner was found, check if they have any other vehicles left
            if ($user_id > 0) {
                $check_stmt = mysqli_prepare($conn, "SELECT COUNT(*) FROM Vehicles WHERE User_ID = ?");
                if ($check_stmt) {
                    mysqli_stmt_bind_param($check_stmt, "i", $user_id);
                    mysqli_stmt_execute($check_stmt);
                    mysqli_stmt_bind_result($check_stmt, $veh_count);
                    mysqli_stmt_fetch($check_stmt);
                    mysqli_stmt_close($check_stmt);
                    
                    if ($veh_count == 0) {
                        // Delete the user as they are now vehicle-less
                        $del_user_stmt = mysqli_prepare($conn, "DELETE FROM Users WHERE User_ID = ?");
                        if ($del_user_stmt) {
                            mysqli_stmt_bind_param($del_user_stmt, "i", $user_id);
                            mysqli_stmt_execute($del_user_stmt);
                            mysqli_stmt_close($del_user_stmt);
                            $_SESSION['success_msg'] .= " Their owner profile has also been deleted since they have no other registered vehicles.";
                        }
                    }
                }
            }
        } else {
            $_SESSION['error_msg'] = "Failed to delete vehicle.";
        }
        mysqli_stmt_close($stmt);
    }
    header("Location: dashboard.php");
    exit();
}

// 1. Fetch counts for TODAY (Daily)
$user_count_today = 0;
$vehicle_count_today = 0;
$log_count_today = 0;
$alert_count_today = 0;

$res_users_today = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM Users WHERE DATE(Created_At) = CURDATE()");
if ($res_users_today) {
    $row = mysqli_fetch_assoc($res_users_today);
    $user_count_today = $row['cnt'];
}

$res_vehicles_today = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM Vehicles WHERE DATE(Created_At) = CURDATE()");
if ($res_vehicles_today) {
    $row = mysqli_fetch_assoc($res_vehicles_today);
    $vehicle_count_today = $row['cnt'];
}

$res_logs_today = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM Access_Logs WHERE DATE(Entry_Time) = CURDATE()");
if ($res_logs_today) {
    $row = mysqli_fetch_assoc($res_logs_today);
    $log_count_today = $row['cnt'];
}

$res_alerts_today = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM Access_Logs WHERE Status = 'Access Denied / Flagged' AND DATE(Entry_Time) = CURDATE()");
if ($res_alerts_today) {
    $row = mysqli_fetch_assoc($res_alerts_today);
    $alert_count_today = $row['cnt'];
}

// 2. Fetch User Registries lists (Daily vs All)
$users_today = mysqli_query($conn, "SELECT * FROM Users WHERE DATE(Created_At) = CURDATE() ORDER BY User_ID DESC");
$users_all = mysqli_query($conn, "SELECT * FROM Users ORDER BY Full_Name ASC");

// 3. Fetch Vehicle Registries lists (Daily vs All)
$vehicles_today = mysqli_query($conn, "
    SELECT v.Plate_Number, v.Ownership_Type, IFNULL(u.Full_Name, 'Unassigned / Deleted') as Full_Name, IFNULL(u.Email, '-') as Email, IFNULL(u.Role, '-') as Role, IFNULL(u.Faculty, '-') as Faculty 
    FROM Vehicles v 
    LEFT JOIN Users u ON v.User_ID = u.User_ID 
    WHERE DATE(v.Created_At) = CURDATE()
    ORDER BY v.Plate_Number ASC
");
$vehicles_all = mysqli_query($conn, "
    SELECT v.Plate_Number, v.Ownership_Type, IFNULL(u.Full_Name, 'Unassigned / Deleted') as Full_Name, IFNULL(u.Email, '-') as Email, IFNULL(u.Role, '-') as Role, IFNULL(u.Faculty, '-') as Faculty 
    FROM Vehicles v 
    LEFT JOIN Users u ON v.User_ID = u.User_ID 
    ORDER BY v.Plate_Number ASC
");

// 4. Fetch Logs list (Daily only, no "All" option because of dedicated page)
$logs_today = mysqli_query($conn, "
    SELECT l.Log_ID, l.Plate_Number, l.Gate_Name, l.Status, l.Entry_Time, u.Full_Name, u.Email, u.Role, u.Faculty 
    FROM Access_Logs l
    LEFT JOIN Vehicles v ON l.Plate_Number = v.Plate_Number
    LEFT JOIN Users u ON v.User_ID = u.User_ID
    WHERE DATE(l.Entry_Time) = CURDATE()
    ORDER BY l.Entry_Time DESC
");

// 5. Fetch Security Alerts lists (Daily vs All)
$alerts_today = mysqli_query($conn, "
    SELECT l.Log_ID, l.Plate_Number, l.Gate_Name, l.Entry_Time 
    FROM Access_Logs l
    WHERE l.Status = 'Access Denied / Flagged' AND DATE(l.Entry_Time) = CURDATE()
    ORDER BY l.Entry_Time DESC
");
$alerts_all = mysqli_query($conn, "
    SELECT l.Log_ID, l.Plate_Number, l.Gate_Name, l.Entry_Time 
    FROM Access_Logs l
    WHERE l.Status = 'Access Denied / Flagged'
    ORDER BY l.Entry_Time DESC
");


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Dashboard for the RMU Automated Digital Gate System. Manage and monitor vehicle access control, user registrations, and security alerts.">
    <title>Dashboard | RMU Digital Gate System</title>
    <link rel="stylesheet" href="css/style.css?v=1.1">
</head>
<body>

<header>
    <?php include("includes/navbar.php"); ?>
</header>

<main class="container">
    <div class="card">
        <h1 id="dashboard-title">RMU DIGITAL GATE SYSTEM</h1>
        <p>Welcome to the administration dashboard. Below is the status of the automated gates, users, and security logs for today (<?= date("F d, Y"); ?>).</p>

        <!-- Feedback Messages -->
        <?php
        $success_msg = isset($_SESSION['success_msg']) ? $_SESSION['success_msg'] : "";
        $error_msg = isset($_SESSION['error_msg']) ? $_SESSION['error_msg'] : "";
        unset($_SESSION['success_msg']);
        unset($_SESSION['error_msg']);
        ?>
        <?php if (!empty($success_msg)): ?>
            <div class="alert alert-success" role="alert" style="margin-top: 15px; margin-bottom: 15px;">
                <?= $success_msg; ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger" role="alert" style="margin-top: 15px; margin-bottom: 15px;">
                <?= $error_msg; ?>
            </div>
        <?php endif; ?>
        
        <!-- Stats Grid (All Clickable Cards) -->
        <section class="stats-grid" aria-label="System Statistics">
            <div class="stat-card clickable" id="stat-users" title="Click to view users registered today">
                <span class="stat-num"><?= $user_count_today; ?></span>
                <span class="stat-label">Users Registered Today</span>
                <span style="font-size: 11px; color: var(--text-secondary); margin-top: 5px;">View daily list &darr;</span>
            </div>
            
            <div class="stat-card clickable" id="stat-vehicles" title="Click to view vehicles registered today">
                <span class="stat-num"><?= $vehicle_count_today; ?></span>
                <span class="stat-label">Vehicles Added Today</span>
                <span style="font-size: 11px; color: var(--text-secondary); margin-top: 5px;">View daily list &darr;</span>
            </div>
            
            <div class="stat-card clickable" id="stat-logs" title="Click to view logs recorded today">
                <span class="stat-num"><?= $log_count_today; ?></span>
                <span class="stat-label">Logs Recorded Today</span>
                <span style="font-size: 11px; color: var(--text-secondary); margin-top: 5px;">View daily list &darr;</span>
            </div>
            
            <div class="stat-card clickable" id="stat-alerts" style="border-left: 4px solid <?= $alert_count_today > 0 ? 'var(--danger-color)' : 'var(--border-color)'; ?>" title="Click to view security alerts today">
                <span class="stat-num" style="color: <?= $alert_count_today > 0 ? 'var(--danger-color)' : 'var(--accent-color)'; ?>"><?= $alert_count_today; ?></span>
                <span class="stat-label">Alerts Triggered Today</span>
                <span style="font-size: 11px; color: var(--text-secondary); margin-top: 5px;">View daily list &darr;</span>
            </div>
        </section>

        <!-- Toggleable Registries Details Panel -->
        <section id="registries-panel" style="margin-top: 30px; display: none;">
            <div class="card" style="margin-top: 0; background-color: #fafbfd; border: 1.5px dashed var(--border-color); padding: 25px;">
                
                <!-- 1. Users Listing Section -->
                <div id="users-list-section" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 8px;">
                        <h2 id="users-header" style="margin: 0; font-size: 18px;">Daily Users Registered Today</h2>
                        <button onclick="closePanel()" style="padding: 5px 12px; font-size: 12px; background-color: var(--text-secondary);">Close List</button>
                    </div>

                    <!-- Daily Table -->
                    <div id="users-daily-div">
                        <?php if (!$users_today || mysqli_num_rows($users_today) == 0): ?>
                            <p style="font-style: italic; font-size: 14px;">No users registered today.</p>
                        <?php else: ?>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Name</th>
                                            <th>Contact Details</th>
                                            <th>Role</th>
                                            <th>Faculty / Office / Affiliation</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($u = mysqli_fetch_assoc($users_today)): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($u['User_ID']); ?></td>
                                                <td><strong><?= htmlspecialchars($u['Full_Name']); ?></strong></td>
                                                <td>
                                                    <?= htmlspecialchars($u['Email']); ?>
                                                    <?php if (!empty($u['Phone_Number'])): ?>
                                                        <br><small style="color: var(--text-secondary);"><?= htmlspecialchars($u['Phone_Number']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars($u['Role']); ?></td>
                                                <td><?= htmlspecialchars($u['Faculty']); ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- All Table (Hidden) -->
                    <div id="users-all-div" style="display: none;">
                        <?php if (!$users_all || mysqli_num_rows($users_all) == 0): ?>
                            <p style="font-style: italic; font-size: 14px;">No user records in database.</p>
                        <?php else: ?>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Name</th>
                                            <th>Contact Details</th>
                                            <th>Role</th>
                                            <th>Faculty / Office / Affiliation</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($u = mysqli_fetch_assoc($users_all)): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($u['User_ID']); ?></td>
                                                <td><strong><?= htmlspecialchars($u['Full_Name']); ?></strong></td>
                                                <td>
                                                    <?= htmlspecialchars($u['Email']); ?>
                                                    <?php if (!empty($u['Phone_Number'])): ?>
                                                        <br><small style="color: var(--text-secondary);"><?= htmlspecialchars($u['Phone_Number']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars($u['Role']); ?></td>
                                                <td><?= htmlspecialchars($u['Faculty']); ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Toggle Button -->
                    <div style="margin-top: 15px;">
                        <button id="users-toggle-btn" class="btn" style="font-size: 13px; padding: 6px 16px;">Show All Users</button>
                    </div>
                </div>

                <!-- 2. Vehicles Listing Section -->
                <div id="vehicles-list-section" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 8px;">
                        <h2 id="vehicles-header" style="margin: 0; font-size: 18px;">Vehicles Registered Today</h2>
                        <button onclick="closePanel()" style="padding: 5px 12px; font-size: 12px; background-color: var(--text-secondary);">Close List</button>
                    </div>

                    <!-- Daily Table -->
                    <div id="vehicles-daily-div">
                        <?php if (!$vehicles_today || mysqli_num_rows($vehicles_today) == 0): ?>
                            <p style="font-style: italic; font-size: 14px;">No vehicles registered today.</p>
                        <?php else: ?>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Plate Number</th>
                                            <th>Owner Name</th>
                                            <th>Email</th>
                                            <th>Role</th>
                                            <th>Faculty / Office / Affiliation</th>
                                            <th>Ownership</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($v = mysqli_fetch_assoc($vehicles_today)): ?>
                                            <tr>
                                                <td style="font-family: monospace; font-weight: bold;"><?= htmlspecialchars($v['Plate_Number']); ?></td>
                                                <td><strong><?= htmlspecialchars($v['Full_Name']); ?></strong></td>
                                                <td><?= htmlspecialchars($v['Email']); ?></td>
                                                <td><?= htmlspecialchars($v['Role']); ?></td>
                                                <td><?= htmlspecialchars($v['Faculty']); ?></td>
                                                <td>
                                                    <span class="badge" style="background-color: var(--hover-color); color: var(--text-primary); border: 1px solid var(--border-color); font-size: 11px;">
                                                        <?= htmlspecialchars($v['Ownership_Type']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- All Table (Hidden) -->
                    <div id="vehicles-all-div" style="display: none;">
                        <?php if (!$vehicles_all || mysqli_num_rows($vehicles_all) == 0): ?>
                            <p style="font-style: italic; font-size: 14px;">No vehicles in database.</p>
                        <?php else: ?>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Plate Number</th>
                                            <th>Owner Name</th>
                                            <th>Email</th>
                                            <th>Role</th>
                                            <th>Faculty / Office / Affiliation</th>
                                            <th>Ownership</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($v = mysqli_fetch_assoc($vehicles_all)): ?>
                                            <tr>
                                                <td style="font-family: monospace; font-weight: bold;"><?= htmlspecialchars($v['Plate_Number']); ?></td>
                                                <td><strong><?= htmlspecialchars($v['Full_Name']); ?></strong></td>
                                                <td><?= htmlspecialchars($v['Email']); ?></td>
                                                <td><?= htmlspecialchars($v['Role']); ?></td>
                                                <td><?= htmlspecialchars($v['Faculty']); ?></td>
                                                <td>
                                                    <span class="badge" style="background-color: var(--hover-color); color: var(--text-primary); border: 1px solid var(--border-color); font-size: 11px;">
                                                        <?= htmlspecialchars($v['Ownership_Type']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Toggle Button -->
                    <div style="margin-top: 15px;">
                        <button id="vehicles-toggle-btn" class="btn" style="font-size: 13px; padding: 6px 16px;">Show All Vehicles</button>
                    </div>
                </div>

                <!-- 3. Logs Listing Section (Daily Only) -->
                <div id="logs-list-section" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 8px;">
                        <h2 style="margin: 0; font-size: 18px;">Logs Recorded Today</h2>
                        <button onclick="closePanel()" style="padding: 5px 12px; font-size: 12px; background-color: var(--text-secondary);">Close List</button>
                    </div>

                    <div>
                        <?php if (!$logs_today || mysqli_num_rows($logs_today) == 0): ?>
                            <p style="font-style: italic; font-size: 14px;">No logs recorded today.</p>
                        <?php else: ?>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Log ID</th>
                                            <th>Plate Number</th>
                                            <th>Gate</th>
                                            <th>Driver Name</th>
                                            <th>Email</th>
                                            <th>Captured Time</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($l = mysqli_fetch_assoc($logs_today)): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($l['Log_ID']); ?></td>
                                                <td style="font-family: monospace; font-weight: bold;"><?= htmlspecialchars($l['Plate_Number']); ?></td>
                                                <td><?= htmlspecialchars($l['Gate_Name']); ?></td>
                                                <td><?= !empty($l['Full_Name']) ? htmlspecialchars($l['Full_Name']) : '<span style="color: var(--danger-color); font-style: italic;">Unknown</span>'; ?></td>
                                                <td><?= !empty($l['Email']) ? htmlspecialchars($l['Email']) : '-'; ?></td>
                                                <td><?= htmlspecialchars($l['Entry_Time']); ?></td>
                                                <td>
                                                    <?php if ($l['Status'] === 'Access Granted'): ?>
                                                        <span class="badge badge-granted">Access Granted</span>
                                                    <?php else: ?>
                                                        <span class="badge badge-denied">Flagged / Denied</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                        
                        <div style="background-color: var(--bg-color); padding: 12px; border-radius: 8px; margin-top: 15px; font-size: 13px; color: var(--text-secondary);">
                            ℹ️ <em>Showing daily logs only. To view historical entries, visit the dedicated <a href="logs.php" style="color: var(--accent-color); font-weight: bold;">Logs Page</a>.</em>
                        </div>
                    </div>
                </div>

                <!-- 4. Security Alerts Listing Section -->
                <div id="alerts-list-section" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid var(--border-color); padding-bottom: 8px;">
                        <h2 id="alerts-header" style="margin: 0; font-size: 18px;">Security Alerts Today</h2>
                        <button onclick="closePanel()" style="padding: 5px 12px; font-size: 12px; background-color: var(--text-secondary);">Close List</button>
                    </div>

                    <!-- Daily Table -->
                    <div id="alerts-daily-div">
                        <?php if (!$alerts_today || mysqli_num_rows($alerts_today) == 0): ?>
                            <p style="font-style: italic; font-size: 14px;">No alerts triggered today.</p>
                        <?php else: ?>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Log ID</th>
                                            <th>Plate Number</th>
                                            <th>Gate</th>
                                            <th>Time Flagged</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($a = mysqli_fetch_assoc($alerts_today)): ?>
                                            <tr style="background-color: var(--danger-bg); color: #991b1b;">
                                                <td><?= htmlspecialchars($a['Log_ID']); ?></td>
                                                <td style="font-family: monospace; font-weight: bold;"><?= htmlspecialchars($a['Plate_Number']); ?></td>
                                                <td><?= htmlspecialchars($a['Gate_Name']); ?></td>
                                                <td><?= htmlspecialchars($a['Entry_Time']); ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- All Table (Hidden) -->
                    <div id="alerts-all-div" style="display: none;">
                        <?php if (!$alerts_all || mysqli_num_rows($alerts_all) == 0): ?>
                            <p style="font-style: italic; font-size: 14px;">No alerts in database logs.</p>
                        <?php else: ?>
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Log ID</th>
                                            <th>Plate Number</th>
                                            <th>Gate</th>
                                            <th>Time Flagged</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($a = mysqli_fetch_assoc($alerts_all)): ?>
                                            <tr style="background-color: var(--danger-bg); color: #991b1b;">
                                                <td><?= htmlspecialchars($a['Log_ID']); ?></td>
                                                <td style="font-family: monospace; font-weight: bold;"><?= htmlspecialchars($a['Plate_Number']); ?></td>
                                                <td><?= htmlspecialchars($a['Gate_Name']); ?></td>
                                                <td><?= htmlspecialchars($a['Entry_Time']); ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Toggle Button -->
                    <div style="margin-top: 15px;">
                        <button id="alerts-toggle-btn" class="btn" style="font-size: 13px; padding: 6px 16px;">Show All Security Alerts</button>
                    </div>
                </div>

            </div>
        </section>

        <!-- Gate Status Monitor Section -->
        <section style="margin-top: 40px;" aria-label="Gate Hardware Status">
            <h2>Gate Status Monitor</h2>
            <p style="font-size: 14px; color: var(--text-secondary); margin-bottom: 20px;">
                Monitor active gates and barrier connections in real time. Toggling a gate to **Offline** will suspend camera scanning and abort license plate verification attempts for that location.
            </p>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px;">
                <!-- Main Gate Card -->
                <div class="card" style="margin-top: 0; padding: 25px; border-top: 4px solid <?= $gate_status['Main Gate'] === 'Active' ? 'var(--success-color)' : 'var(--danger-color)'; ?>; display: flex; flex-direction: column; justify-content: space-between; gap: 15px;">
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <h3 style="font-size: 16px; font-weight: 700; margin: 0;">Main Gate</h3>
                            <span class="badge <?= $gate_status['Main Gate'] === 'Active' ? 'badge-granted' : 'badge-denied'; ?>">
                                <?= $gate_status['Main Gate'] === 'Active' ? 'ACTIVE 🟢' : 'OFFLINE 🔴'; ?>
                            </span>
                        </div>
                        <p style="font-size: 13px; color: var(--text-secondary); margin: 0;">
                            <?= $gate_status['Main Gate'] === 'Active' 
                                ? 'Gate is online and verifying license plates.' 
                                : 'Suspended. Connection issue, system down, or officer not at hand.'; ?>
                        </p>
                    </div>
                    <div style="display: flex; justify-content: flex-end;">
                        <a href="dashboard.php?toggle_gate=Main Gate" class="btn" style="font-size: 12px; padding: 6px 14px; text-decoration: none; background-color: <?= $gate_status['Main Gate'] === 'Active' ? 'var(--danger-color)' : 'var(--success-color)'; ?>;">
                            Toggle <?= $gate_status['Main Gate'] === 'Active' ? 'Offline 🛑' : 'Active 🟢'; ?>
                        </a>
                    </div>
                </div>

                <!-- Back Gate Card -->
                <div class="card" style="margin-top: 0; padding: 25px; border-top: 4px solid <?= $gate_status['Back Gate'] === 'Active' ? 'var(--success-color)' : 'var(--danger-color)'; ?>; display: flex; flex-direction: column; justify-content: space-between; gap: 15px;">
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <h3 style="font-size: 16px; font-weight: 700; margin: 0;">Back Gate</h3>
                            <span class="badge <?= $gate_status['Back Gate'] === 'Active' ? 'badge-granted' : 'badge-denied'; ?>">
                                <?= $gate_status['Back Gate'] === 'Active' ? 'ACTIVE 🟢' : 'OFFLINE 🔴'; ?>
                            </span>
                        </div>
                        <p style="font-size: 13px; color: var(--text-secondary); margin: 0;">
                            <?= $gate_status['Back Gate'] === 'Active' 
                                ? 'Gate is online and verifying license plates.' 
                                : 'Suspended. Connection issue, system down, or officer not at hand.'; ?>
                        </p>
                    </div>
                    <div style="display: flex; justify-content: flex-end;">
                        <a href="dashboard.php?toggle_gate=Back Gate" class="btn" style="font-size: 12px; padding: 6px 14px; text-decoration: none; background-color: <?= $gate_status['Back Gate'] === 'Active' ? 'var(--danger-color)' : 'var(--success-color)'; ?>;">
                            Toggle <?= $gate_status['Back Gate'] === 'Active' ? 'Offline 🛑' : 'Active 🟢'; ?>
                        </a>
                    </div>
                </div>
            </div>
        </section>
    </div>
</main>

<footer class="text-center" style="margin-top: 40px; color: var(--text-secondary); font-size: 14px;">
    <p>&copy; <?= date("Y"); ?> Regional Maritime University. Automated Gate System Project. | <a href="dashboard.php?reset_db=1" style="color: var(--text-secondary); text-decoration: none; border-bottom: 1px dotted var(--text-secondary);" onclick="return confirm('Are you sure you want to clear all registered users, vehicles, and access logs? This will reset the system database.');">Reset Database</a></p>
</footer>

<script>
    const panel = document.getElementById('registries-panel');
    
    // List containers
    const usersSec = document.getElementById('users-list-section');
    const vehiclesSec = document.getElementById('vehicles-list-section');
    const logsSec = document.getElementById('logs-list-section');
    const alertsSec = document.getElementById('alerts-list-section');

    // User sub-tables & buttons
    const uDaily = document.getElementById('users-daily-div');
    const uAll = document.getElementById('users-all-div');
    const uBtn = document.getElementById('users-toggle-btn');
    const uHeader = document.getElementById('users-header');
    let usersShowAll = false;

    // Vehicle sub-tables & buttons
    const vDaily = document.getElementById('vehicles-daily-div');
    const vAll = document.getElementById('vehicles-all-div');
    const vBtn = document.getElementById('vehicles-toggle-btn');
    const vHeader = document.getElementById('vehicles-header');
    let vehiclesShowAll = false;

    // Alert sub-tables & buttons
    const aDaily = document.getElementById('alerts-daily-div');
    const aAll = document.getElementById('alerts-all-div');
    const aBtn = document.getElementById('alerts-toggle-btn');
    const aHeader = document.getElementById('alerts-header');
    let alertsShowAll = false;

    // Toggle handlers
    function toggleUsers() {
        if (panel.style.display === 'block' && usersSec.style.display === 'block') {
            closePanel();
        } else {
            panel.style.display = 'block';
            usersSec.style.display = 'block';
            vehiclesSec.style.display = 'none';
            logsSec.style.display = 'none';
            alertsSec.style.display = 'none';
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function toggleVehicles() {
        if (panel.style.display === 'block' && vehiclesSec.style.display === 'block') {
            closePanel();
        } else {
            panel.style.display = 'block';
            usersSec.style.display = 'none';
            vehiclesSec.style.display = 'block';
            logsSec.style.display = 'none';
            alertsSec.style.display = 'none';
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function toggleLogs() {
        if (panel.style.display === 'block' && logsSec.style.display === 'block') {
            closePanel();
        } else {
            panel.style.display = 'block';
            usersSec.style.display = 'none';
            vehiclesSec.style.display = 'none';
            logsSec.style.display = 'block';
            alertsSec.style.display = 'none';
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function toggleAlerts() {
        if (panel.style.display === 'block' && alertsSec.style.display === 'block') {
            closePanel();
        } else {
            panel.style.display = 'block';
            usersSec.style.display = 'none';
            vehiclesSec.style.display = 'none';
            logsSec.style.display = 'none';
            alertsSec.style.display = 'block';
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function closePanel() {
        panel.style.display = 'none';
        usersSec.style.display = 'none';
        vehiclesSec.style.display = 'none';
        logsSec.style.display = 'none';
        alertsSec.style.display = 'none';
    }

    // Toggle All vs Daily functions
    uBtn.addEventListener('click', () => {
        if (!usersShowAll) {
            uDaily.style.display = 'none';
            uAll.style.display = 'block';
            uBtn.textContent = 'Show Daily Users Only';
            uHeader.textContent = 'All Registered Users';
            usersShowAll = true;
        } else {
            uDaily.style.display = 'block';
            uAll.style.display = 'none';
            uBtn.textContent = 'Show All Users';
            uHeader.textContent = 'Daily Users Registered Today';
            usersShowAll = false;
        }
    });

    vBtn.addEventListener('click', () => {
        if (!vehiclesShowAll) {
            vDaily.style.display = 'none';
            vAll.style.display = 'block';
            vBtn.textContent = 'Show Daily Vehicles Only';
            vHeader.textContent = 'All Registered Vehicles';
            vehiclesShowAll = true;
        } else {
            vDaily.style.display = 'block';
            vAll.style.display = 'none';
            vBtn.textContent = 'Show All Vehicles';
            vHeader.textContent = 'Vehicles Registered Today';
            vehiclesShowAll = false;
        }
    });

    aBtn.addEventListener('click', () => {
        if (!alertsShowAll) {
            aDaily.style.display = 'none';
            aAll.style.display = 'block';
            aBtn.textContent = 'Show Daily Alerts Only';
            aHeader.textContent = 'All Security Alerts (Historical)';
            alertsShowAll = true;
        } else {
            aDaily.style.display = 'block';
            aAll.style.display = 'none';
            aBtn.textContent = 'Show All Security Alerts';
            aHeader.textContent = 'Security Alerts Today';
            alertsShowAll = false;
        }
    });

    // Wire up events
    document.getElementById('stat-users').addEventListener('click', toggleUsers);
    document.getElementById('stat-vehicles').addEventListener('click', toggleVehicles);
    document.getElementById('stat-logs').addEventListener('click', toggleLogs);
    document.getElementById('stat-alerts').addEventListener('click', toggleAlerts);
</script>

</body>
</html>
