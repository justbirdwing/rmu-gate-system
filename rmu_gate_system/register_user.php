<?php
include("includes/auth_check.php");
include("db_connect.php");

$success_msg = "";
$error_msg = "";

// Handle form submission
if (isset($_POST['submit'])) {
    $fullname = trim($_POST['fullname']);
    $role = trim($_POST['role']);
    $faculty = trim($_POST['faculty']);
    $email = strtolower(trim($_POST['email']));
    
    $phone = null;
    if ($role === 'Administrative and Support Staff' || $role === 'Affiliate') {
        $phone = trim($_POST['phone']);
    }

    if (empty($fullname) || empty($role) || empty($faculty) || empty($email)) {
        $_SESSION['error_msg'] = "All fields are required.";
    } elseif (($role === 'Student' || $role === 'Academic Staff') && !preg_match('/^[a-zA-Z0-9._%+-]+@(st\.)?rmu\.edu\.gh$/i', $email)) {
        $_SESSION['error_msg'] = "Must be a valid RMU email ending with @st.rmu.edu.gh or @rmu.edu.gh.";
    } elseif (($role === 'Administrative and Support Staff' || $role === 'Affiliate') && !preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/i', $email)) {
        $_SESSION['error_msg'] = "Must be a valid personal email address.";
    } elseif (($role === 'Administrative and Support Staff' || $role === 'Affiliate') && empty($phone)) {
        $_SESSION['error_msg'] = "Phone number is required for Administrative and Support Staff and Affiliates.";
    } elseif (($role === 'Administrative and Support Staff' || $role === 'Affiliate') && !preg_match('/^\+?[0-9\s\-]{9,15}$/', $phone)) {
        $_SESSION['error_msg'] = "Please enter a valid phone number (9 to 15 digits).";
    } else {
        // Clean phone number format for database
        if ($phone !== null) {
            $phone = preg_replace('/[^\d+]/', '', $phone);
        }

        // Server-side verification for Student and Academic Staff against Institutional Directory
        $is_valid_inst_email = true;
        if ($role === 'Student' || $role === 'Academic Staff') {
            $inst_stmt = mysqli_prepare($conn, "SELECT Full_Name, Faculty, Role FROM RMU_Valid_Emails WHERE Email = ?");
            if ($inst_stmt) {
                mysqli_stmt_bind_param($inst_stmt, "s", $email);
                mysqli_stmt_execute($inst_stmt);
                mysqli_stmt_store_result($inst_stmt);
                if (mysqli_stmt_num_rows($inst_stmt) === 0) {
                    $is_valid_inst_email = false;
                    $_SESSION['error_msg'] = "Error: The email <strong>" . htmlspecialchars($email) . "</strong> is not registered in the RMU institutional directory.";
                } else {
                    mysqli_stmt_bind_result($inst_stmt, $inst_name, $inst_faculty, $inst_role);
                    mysqli_stmt_fetch($inst_stmt);
                    if ($inst_role !== $role) {
                        $is_valid_inst_email = false;
                        $_SESSION['error_msg'] = "Error: The email <strong>" . htmlspecialchars($email) . "</strong> is registered as a " . htmlspecialchars($inst_role) . " in the directory, not " . htmlspecialchars($role) . ".";
                    }
                }
                mysqli_stmt_close($inst_stmt);
            }
        }

        if ($is_valid_inst_email) {
            // Check if user already exists by Email in the Users table
            $already_registered = false;
            $check_stmt = mysqli_prepare($conn, "SELECT Full_Name, Role FROM Users WHERE Email = ?");
            if ($check_stmt) {
                mysqli_stmt_bind_param($check_stmt, "s", $email);
                mysqli_stmt_execute($check_stmt);
                mysqli_stmt_store_result($check_stmt);
                if (mysqli_stmt_num_rows($check_stmt) > 0) {
                    $already_registered = true;
                    mysqli_stmt_bind_result($check_stmt, $existing_name, $existing_role);
                    mysqli_stmt_fetch($check_stmt);
                    $_SESSION['error_msg'] = "Error: A user with email <strong>" . htmlspecialchars($email) . "</strong> is already registered as <strong>" . htmlspecialchars($existing_name) . "</strong> (" . htmlspecialchars($existing_role) . ").";
                }
                mysqli_stmt_close($check_stmt);
            }

            if (!$already_registered) {
                // Use prepared statement to insert user securely
                $stmt = mysqli_prepare($conn, "INSERT INTO Users (Full_Name, Email, Role, Faculty, Phone_Number) VALUES (?, ?, ?, ?, ?)");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "sssss", $fullname, $email, $role, $faculty, $phone);
                    if (mysqli_stmt_execute($stmt)) {
                        $_SESSION['success_msg'] = "User <strong>" . htmlspecialchars($fullname) . "</strong> registered successfully! Please register their vehicle details below.";
                        
                        // Set session variables to prefill the vehicle registration form
                        $_SESSION['prefill_owner'] = $fullname . ' (' . $email . ')';
                        
                        mysqli_stmt_close($stmt);
                        header("Location: register_vehicle.php");
                        exit();
                    } else {
                        if (mysqli_errno($conn) == 1062) {
                            $_SESSION['error_msg'] = "Error: Email <strong>" . htmlspecialchars($email) . "</strong> is already registered.";
                        } else {
                            $_SESSION['error_msg'] = "Database Error: Failed to register user.";
                        }
                    }
                    mysqli_stmt_close($stmt);
                } else {
                    $_SESSION['error_msg'] = "System Error: Failed to prepare statement.";
                }
            }
        }
    }
    header("Location: register_user.php");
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

// Fetch all institutional emails for JavaScript autocomplete autofill
$inst_emails = [];
$res_inst = mysqli_query($conn, "SELECT Email, Full_Name, Role, Faculty FROM RMU_Valid_Emails ORDER BY Email ASC");
if ($res_inst) {
    while ($row = mysqli_fetch_assoc($res_inst)) {
        $inst_emails[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Register a student, academic staff, or administrative & support staff member in the RMU Digital Gate System.">
    <title>Register User | RMU Digital Gate System</title>
    <link rel="stylesheet" href="css/style.css?v=1.1">
</head>
<body>

<header>
    <?php include("includes/navbar.php"); ?>
</header>

<main class="container">
    <div class="card">
        <h1>Register New User</h1>
        <p>Enter the student or staff details below to grant them database access permissions for the gate system.</p>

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

        <!-- Form inside the card layout -->
        <form method="POST" action="register_user.php" id="register-user-form">
            <div class="form-group">
                <label for="fullname">Full Name</label>
                <input type="text" name="fullname" id="fullname" placeholder="Firstname Lastname (e.g. Sarah Mensah)" pattern="^[A-Za-z]+([-']?[A-Za-z]+)?(?:\s+[A-Za-z]+([-']?[A-Za-z]+)?)+$" title="Please enter at least a First name and a Last name (e.g., John Doe), letters only." required>
            </div>

            <div class="form-group">
                <label for="role">Role / Status</label>
                <select name="role" id="role" required>
                    <option value="" disabled selected>Select user role...</option>
                    <option value="Student">Student</option>
                    <option value="Academic Staff">Academic Staff</option>
                    <option value="Administrative and Support Staff">Administrative and Support Staff</option>
                    <option value="Affiliate">Affiliate</option>
                </select>
            </div>

            <!-- Email: conditional display based on Role selection -->
            <div class="form-group" id="email-group" style="display: none;">
                <label for="email" id="email-label">RMU Institutional Email</label>
                <input type="text" name="email" id="email" list="inst-emails-datalist" placeholder="e.g. sarah.mensah@student.rmu.edu.gh" pattern="[a-zA-Z0-9._%+-]+@(st\.)?rmu\.edu\.gh" title="Must be a valid RMU email ending with @st.rmu.edu.gh or @rmu.edu.gh" style="text-transform: lowercase;" autocomplete="off">
                <datalist id="inst-emails-datalist"></datalist>
            </div>

            <!-- Phone Number: conditional display for Support Staff and Affiliate -->
            <div class="form-group" id="phone-group" style="display: none;">
                <label for="phone">Phone Number</label>
                <input type="text" name="phone" id="phone" placeholder="e.g. +233 24 123 4567" pattern="^\+?[0-9\s\-]{9,15}$" title="Please enter a valid phone number (9 to 15 digits).">
            </div>

            <div class="form-group">
                <label for="faculty" id="dept-label">Faculty</label>
                <select name="faculty" id="faculty" required>
                    <option value="" disabled selected>Select user role first...</option>
                </select>
            </div>

            <div class="btn-container">
                <input type="submit" name="submit" value="Register User" id="submit-btn">
            </div>
        </form>
    </div>
</main>

<footer class="text-center" style="margin-top: 40px; color: var(--text-secondary); font-size: 14px;">
    <p>&copy; <?= date("Y"); ?> Regional Maritime University. Automated Gate System Project.</p>
</footer>

<script>
    const roleSelect = document.getElementById('role');
    const deptLabel = document.getElementById('dept-label');
    const deptSelect = document.getElementById('faculty');
    const emailGroup = document.getElementById('email-group');
    const emailLabel = document.getElementById('email-label');
    const emailInput = document.getElementById('email');
    const fullnameInput = document.getElementById('fullname');
    const phoneGroup = document.getElementById('phone-group');
    const phoneInput = document.getElementById('phone');
    const datalist = document.getElementById('inst-emails-datalist');

    const institutionalEmails = <?= json_encode($inst_emails); ?>;

    const faculties = [
        'Faculty of Maritime Studies',
        'Faculty of Engineering and Applied Sciences',
        'Faculty of International Business and Humanities'
    ];

    const supportUnits = [
        'Administration / Registry',
        'Finance Department',
        'Security Unit',
        'Transport Section',
        'Maintenance / Works Section',
        'Clinic / Medical Services',
        'IT Services / Library',
        'Other Support Units'
    ];

    const visitorCategories = [
        'Contractor / Vendor',
        'University Partner / Official',
        'Board Member / External Advisor',
        'Guest Lecturer / Researcher',
        'Service Provider / Maintenance Partner',
        'Other Affiliate / Guest'
    ];

    function updateDatalist() {
        const role = roleSelect.value;
        datalist.innerHTML = '';
        
        if (role === 'Student' || role === 'Academic Staff') {
            const filtered = institutionalEmails.filter(x => x.Role === role);
            filtered.forEach(x => {
                const opt = document.createElement('option');
                opt.value = x.Email;
                datalist.appendChild(opt);
            });
        }
    }

    function handleEmailAutofill() {
        const emailVal = emailInput.value.toLowerCase().trim();
        const matched = institutionalEmails.find(x => x.Email === emailVal);
        if (matched) {
            // Instant autofill of matching details
            fullnameInput.value = matched.Full_Name;
            
            // Set Faculty
            updateFacultyDropdown();
            deptSelect.value = matched.Faculty;
        }
    }

    function updateFacultyDropdown() {
        deptSelect.innerHTML = '<option value="" disabled selected>Select option...</option>';
        const role = roleSelect.value;
        let options = [];
        
        if (role === 'Administrative and Support Staff') {
            deptLabel.textContent = 'Office / Unit / Section';
            options = supportUnits;
            
            // Email setup for Support Staff (Personal Email)
            emailLabel.textContent = 'Personal Email';
            emailInput.placeholder = 'e.g. sarah.mensah@gmail.com';
            emailInput.pattern = '[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,}';
            emailInput.title = 'Must be a valid personal email address.';
            emailGroup.style.display = 'block';
            emailInput.required = true;
            emailInput.setAttribute('list', ''); // Clear autocomplete
            
            // Phone setup
            phoneGroup.style.display = 'block';
            phoneInput.required = true;
        } else if (role === 'Affiliate') {
            deptLabel.textContent = 'Affiliation / Purpose';
            options = visitorCategories;
            
            // Email setup for Affiliate (Personal Email)
            emailLabel.textContent = 'Personal Email';
            emailInput.placeholder = 'e.g. guest@example.com';
            emailInput.pattern = '[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,}';
            emailInput.title = 'Must be a valid personal email address.';
            emailGroup.style.display = 'block';
            emailInput.required = true;
            emailInput.setAttribute('list', ''); // Clear autocomplete
            
            // Phone setup
            phoneGroup.style.display = 'block';
            phoneInput.required = true;
        } else { // Student or Academic Staff
            deptLabel.textContent = 'Faculty';
            options = faculties;
            
            // Email setup (Institutional)
            emailLabel.textContent = 'RMU Institutional Email';
            emailInput.placeholder = 'e.g. sarah.mensah@student.rmu.edu.gh';
            emailInput.pattern = '[a-zA-Z0-9._%+-]+@(st\\.)?rmu\\.edu\\.gh';
            emailInput.title = 'Must be a valid RMU email ending with @st.rmu.edu.gh or @rmu.edu.gh';
            emailGroup.style.display = 'block';
            emailInput.required = true;
            emailInput.setAttribute('list', 'inst-emails-datalist');
            
            // Hide phone
            phoneGroup.style.display = 'none';
            phoneInput.required = false;
            phoneInput.value = '';
        }
        
        options.forEach(opt => {
            const el = document.createElement('option');
            el.value = opt;
            el.textContent = opt;
            deptSelect.appendChild(el);
        });

        updateDatalist();
    }

    roleSelect.addEventListener('change', updateFacultyDropdown);
    emailInput.addEventListener('input', handleEmailAutofill);
    emailInput.addEventListener('change', handleEmailAutofill);

    // Formatter to strip numbers/symbols and auto-capitalize Full Name words as typed
    if (fullnameInput) {
        fullnameInput.addEventListener('input', function(e) {
            let val = e.target.value.replace(/[^A-Za-z\s\-']/g, '');
            let words = val.split(' ');
            for (let i = 0; i < words.length; i++) {
                if (words[i].length > 0) {
                    words[i] = words[i].charAt(0).toUpperCase() + words[i].slice(1);
                }
            }
            e.target.value = words.join(' ');
        });
    }

    // Formatter for Phone Input
    if (phoneInput) {
        phoneInput.addEventListener('input', function(e) {
            let val = e.target.value;
            let hasPlus = val.startsWith('+');
            let clean = val.replace(/[^0-9\s\-]/g, '');
            if (hasPlus && !clean.startsWith('+')) {
                clean = '+' + clean.replace(/\+/g, '');
            }
            e.target.value = clean;
        });
    }
</script>

</body>
</html>