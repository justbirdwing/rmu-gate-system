<?php
include("includes/auth_check.php");
include("db_connect.php");

$success_msg = "";
$error_msg = "";

$prefill_owner = "";
if (isset($_SESSION['prefill_owner'])) {
    $prefill_owner = $_SESSION['prefill_owner'];
    unset($_SESSION['prefill_owner']);
}

// Handle form submission
if (isset($_POST['submit'])) {
    $plate_number = strtoupper(trim($_POST['plate_number']));
    $owner_search = trim($_POST['owner_search']);

    if (empty($plate_number) || empty($owner_search)) {
        $_SESSION['error_msg'] = "Please provide a valid plate number and select an owner.";
    } else {
        // Validation check for Ghanaian/realistic plate format
        $standardRegex = '/^[A-Z]{2}-\d{1,4}-\d{2}$/i';
        $dvRegex = '/^DV-\d{1,4}(-\d{2})?$/i';
        $gvRegex = '/^GV-\d{1,4}(-\d{2})?$/i';
        $fallbackRegex = '/^[A-Z0-9-]{4,15}$/i';

        if (!preg_match($standardRegex, $plate_number) && 
            !preg_match($dvRegex, $plate_number) && 
            !preg_match($gvRegex, $plate_number) && 
            !preg_match($fallbackRegex, $plate_number)) {
            
            $_SESSION['error_msg'] = "Error: Invalid plate number format. Use realistic formats like GS-1234-23, DV-1234, or GV-1234.";
            header("Location: register_vehicle.php");
            exit();
        }
        // Parse user identifier from the search input format: "Name (email)" or "Name (Support - ID: id)"
        $user_id = 0;
        $user_role = '';
        if (preg_match('/\(([^)]+)\)/', $owner_search, $matches)) {
            $identifier = trim($matches[1]);
            
            if (strpos($identifier, 'ID:') !== false) {
                // Parse the ID directly
                $parts = explode('ID:', $identifier);
                $user_id = intval(trim(end($parts)));
                
                $stmt = mysqli_prepare($conn, "SELECT Role FROM Users WHERE User_ID = ?");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "i", $user_id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_bind_result($stmt, $user_role);
                    mysqli_stmt_fetch($stmt);
                    mysqli_stmt_close($stmt);
                }
            } else {
                // Look up User_ID by Email
                $stmt = mysqli_prepare($conn, "SELECT User_ID, Role FROM Users WHERE Email = ?");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "s", $identifier);
                    mysqli_stmt_execute($stmt);
                    $res = mysqli_stmt_get_result($stmt);
                    if ($row = mysqli_fetch_assoc($res)) {
                        $user_id = intval($row['User_ID']);
                        $user_role = $row['Role'];
                    }
                    mysqli_stmt_close($stmt);
                }
            }
        }

        $user_exists = ($user_id > 0);
        $ownership_type = isset($_POST['ownership_type']) ? trim($_POST['ownership_type']) : '';

        if (!$user_exists) {
            $_SESSION['error_msg'] = "Invalid owner selected. Please search and select a user from the matching list.";
        } elseif (empty($ownership_type)) {
            $_SESSION['error_msg'] = "Please select vehicle ownership type.";
        } else {
            // Validate ownership type based on role
            $valid_ownership = false;
            if ($user_role === 'Student' || $user_role === 'Academic Staff' || $user_role === 'Administrative and Support Staff') {
                if ($ownership_type === 'Personal' || $ownership_type === 'University-Owned') {
                    $valid_ownership = true;
                }
            } elseif ($user_role === 'Affiliate') {
                if ($ownership_type === 'Personal' || $ownership_type === 'Organizational') {
                    $valid_ownership = true;
                }
            }

            if (!$valid_ownership) {
                $_SESSION['error_msg'] = "Error: Invalid vehicle ownership selection for the owner's role.";
            } else {
                // Check if vehicle plate number is already registered
                $check_plate = mysqli_prepare($conn, "
                    SELECT u.Full_Name 
                    FROM Vehicles v 
                    JOIN Users u ON v.User_ID = u.User_ID 
                    WHERE v.Plate_Number = ?
                ");
                $plate_already_exists = false;
                if ($check_plate) {
                    mysqli_stmt_bind_param($check_plate, "s", $plate_number);
                    mysqli_stmt_execute($check_plate);
                    mysqli_stmt_store_result($check_plate);
                    if (mysqli_stmt_num_rows($check_plate) > 0) {
                        $plate_already_exists = true;
                        mysqli_stmt_bind_result($check_plate, $existing_owner);
                        mysqli_stmt_fetch($check_plate);
                        $_SESSION['error_msg'] = "Error: Plate number <strong>" . htmlspecialchars($plate_number) . "</strong> is already registered to <strong>" . htmlspecialchars($existing_owner) . "</strong>.";
                    }
                    mysqli_stmt_close($check_plate);
                }

                if (!$plate_already_exists) {
                    // Use prepared statements for secure database inserts including ownership type
                    $stmt = mysqli_prepare($conn, "INSERT INTO Vehicles (Plate_Number, User_ID, Ownership_Type) VALUES (?, ?, ?)");
                    if ($stmt) {
                        mysqli_stmt_bind_param($stmt, "sis", $plate_number, $user_id, $ownership_type);
                        if (mysqli_stmt_execute($stmt)) {
                            $_SESSION['success_msg'] = "Vehicle <strong>" . htmlspecialchars($plate_number) . "</strong> registered successfully!";
                            mysqli_stmt_close($stmt);
                            header("Location: register_user.php");
                            exit();
                        } else {
                            if (mysqli_errno($conn) == 1062) {
                                $_SESSION['error_msg'] = "Error: Plate number <strong>" . htmlspecialchars($plate_number) . "</strong> is already registered.";
                            } else {
                                $_SESSION['error_msg'] = "Database Error: Failed to register vehicle.";
                            }
                        }
                        mysqli_stmt_close($stmt);
                    } else {
                        $_SESSION['error_msg'] = "System Error: Failed to prepare statement.";
                    }
                }
            }
        }
    }
    header("Location: register_vehicle.php");
    exit();
}

if (isset($_SESSION['success_msg'])) {
    $success_msg = $_SESSION['success_msg'];
    unset($_SESSION['success_msg']);
}
if (isset($_SESSION['error_msg'])) {
    $error_msg = $_SESSION['error_msg'];
    unset($_SESSION['error_msg']);
}

// Fetch registered users for the datalist search autocomplete
$users = [];
$res_users = mysqli_query($conn, "SELECT User_ID, Full_Name, Email, Role, Faculty FROM Users ORDER BY Full_Name ASC");
if ($res_users) {
    while ($row = mysqli_fetch_assoc($res_users)) {
        $users[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Register a vehicle and bind it to a registered user inside the RMU Digital Gate System.">
    <title>Register Vehicle | RMU Digital Gate System</title>
    <link rel="stylesheet" href="css/style.css?v=1.1">
</head>
<body>

<header>
    <?php include("includes/navbar.php"); ?>
</header>

<main class="container">
    <div class="card">
        <h1>Register New Vehicle</h1>
        <p>Register a vehicle's license plate number and associate it with a verified student or staff member by searching their name/email.</p>

        <!-- Feedback Messages -->
        <?php if (!empty($success_msg)): ?>
            <div class="alert alert-success" role="alert" id="success-alert">
                <?= $success_msg; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger" role="alert" id="error-alert">
                <?= $error_msg; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($users)): ?>
            <div class="alert alert-danger" role="alert">
                No users found in the database. You must <a href="register_user.php" style="color: inherit; font-weight: bold;">register a user first</a> before adding a vehicle.
            </div>
        <?php else: ?>
            <!-- Form inside card container -->
            <form method="POST" action="register_vehicle.php" id="register-vehicle-form">
                <div class="form-group">
                    <label for="plate_number">Plate Number</label>
                    <input type="text" name="plate_number" id="plate_number" placeholder="e.g. GW-2405-23" required>
                </div>

                <div class="form-group">
                    <label for="owner_search">Search Vehicle Owner</label>
                    <!-- Input with datalist autocomplete matching -->
                    <input type="text" name="owner_search" id="owner_search" list="users-datalist" placeholder="Start typing owner's name or email to search..." autocomplete="off" value="<?= htmlspecialchars($prefill_owner); ?>" required>
                    
                    <datalist id="users-datalist">
                        <?php foreach ($users as $user): ?>
                            <?php 
                            $opt_val = $user['Full_Name'];
                            if (!empty($user['Email'])) {
                                $opt_val .= ' (' . $user['Email'] . ')';
                            } else {
                                $opt_val .= ' (Support - ID: ' . $user['User_ID'] . ')';
                            }
                            ?>
                            <option value="<?= htmlspecialchars($opt_val); ?>">
                                <?= htmlspecialchars($user['Role']) . ' - ' . htmlspecialchars($user['Faculty']); ?>
                            </option>
                        <?php endforeach; ?>
                    </datalist>
                <div class="form-group" id="ownership-group">
                    <label for="ownership_type">Vehicle Ownership</label>
                    <select name="ownership_type" id="ownership_type" required disabled>
                        <option value="" disabled selected>Please select vehicle owner first...</option>
                    </select>
                </div>

                <div class="btn-container">
                    <input type="submit" name="submit" value="Register Vehicle" id="submit-btn">
                </div>
            </form>
        <?php endif; ?>
    </div>
</main>

<footer class="text-center" style="margin-top: 40px; color: var(--text-secondary); font-size: 14px;">
    <p>&copy; <?= date("Y"); ?> Regional Maritime University. Automated Gate System Project.</p>
</footer>

<script>
    const plateInput = document.getElementById('plate_number');
    if (plateInput) {
        plateInput.addEventListener('input', function(e) {
            let val = e.target.value.toUpperCase();
            val = val.replace(/[^A-Z0-9-]/g, '');
            
            // If the user has manually typed a second hyphen, do not auto-format to avoid messing up manual formats
            let hyphenCount = (val.match(/-/g) || []).length;
            if (hyphenCount < 2) {
                let clean = val.replace(/-/g, '');
                if (clean.length > 2) {
                    let prefix = clean.substring(0, 2);
                    let rest = clean.substring(2);
                    
                    if (/^[A-Z]{2}$/.test(prefix)) {
                        let numMatch = rest.match(/^\d+/);
                        if (numMatch) {
                            let num = numMatch[0];
                            let year = "";
                            if (num.length > 4) {
                                year = num.substring(4, 6);
                                num = num.substring(0, 4);
                            }
                            
                            let formatted = prefix + '-' + num;
                            if (year.length > 0) {
                                formatted += '-' + year;
                            }
                            val = formatted;
                        }
                    }
                }
            }
            e.target.value = val;
        });

        plateInput.addEventListener('change', function(e) {
            let val = e.target.value;
            if (val.length === 0) return;
            
            const standardRegex = /^[A-Z]{2}-\d{1,4}-\d{2}$/;
            const dvRegex = /^DV-\d{1,4}(-\d{2})?$/;
            const gvRegex = /^GV-\d{1,4}(-\d{2})?$/;
            const fallbackRegex = /^[A-Z0-9-]{4,15}$/;
            
            const isValid = standardRegex.test(val) || dvRegex.test(val) || gvRegex.test(val) || fallbackRegex.test(val);
            if (!isValid) {
                alert("Warning: Plate number format may be invalid.\nRealistic Ghanaian formats: XX-1234-23 (Standard), DV-1234 (Trade), or GV-1234 (Government).");
            }
        });
    }

    // Dynamic Vehicle Ownership based on owner role
    const users = <?= json_encode($users); ?>;
    const ownerSearchInput = document.getElementById('owner_search');
    const ownershipSelect = document.getElementById('ownership_type');

    function updateOwnershipOptions() {
        const val = ownerSearchInput.value.trim();
        
        // Find matching user by formatting "Full_Name (Email)"
        const matchedUser = users.find(u => {
            let label = u.Full_Name;
            if (u.Email && u.Email.length > 0) {
                label += ' (' + u.Email + ')';
            } else {
                label += ' (Support - ID: ' + u.User_ID + ')';
            }
            return label === val;
        });

        if (matchedUser) {
            ownershipSelect.disabled = false;
            ownershipSelect.innerHTML = '';
            
            const role = matchedUser.Role;
            if (role === 'Student' || role === 'Academic Staff' || role === 'Administrative and Support Staff') {
                ownershipSelect.innerHTML = `
                    <option value="" disabled selected>Select ownership type...</option>
                    <option value="Personal">Personal Vehicle</option>
                    <option value="University-Owned">University-Owned Vehicle</option>
                `;
            } else if (role === 'Affiliate') {
                ownershipSelect.innerHTML = `
                    <option value="" disabled selected>Select ownership type...</option>
                    <option value="Personal">Personal Vehicle</option>
                    <option value="Organizational">Organizational Vehicle</option>
                `;
            }
        } else {
            ownershipSelect.disabled = true;
            ownershipSelect.innerHTML = '<option value="" disabled selected>Please select a valid vehicle owner first...</option>';
        }
    }

    if (ownerSearchInput) {
        ownerSearchInput.addEventListener('input', updateOwnershipOptions);
        ownerSearchInput.addEventListener('change', updateOwnershipOptions);
        
        // Trigger on load if pre-filled
        if (ownerSearchInput.value) {
            updateOwnershipOptions();
        }
    }
</script>

</body>
</html>