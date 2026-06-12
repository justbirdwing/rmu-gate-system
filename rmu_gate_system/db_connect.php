<?php

$conn = mysqli_connect(
    "localhost",
    "root",
    "",
    "rmu_automatedgate_system"
);

if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

// Auto-migration: Ensure new columns exist in Access_Logs table
$check_gate_name = mysqli_query($conn, "SHOW COLUMNS FROM `Access_Logs` LIKE 'Gate_Name'");
if ($check_gate_name && mysqli_num_rows($check_gate_name) == 0) {
    mysqli_query($conn, "ALTER TABLE `Access_Logs` ADD COLUMN `Gate_Name` VARCHAR(50) NOT NULL DEFAULT 'Main Gate'");
}

$check_status = mysqli_query($conn, "SHOW COLUMNS FROM `Access_Logs` LIKE 'Status'");
if ($check_status && mysqli_num_rows($check_status) == 0) {
    mysqli_query($conn, "ALTER TABLE `Access_Logs` ADD COLUMN `Status` ENUM('Access Granted', 'Access Denied / Flagged') NOT NULL DEFAULT 'Access Granted'");
}

// Auto-migration: Ensure Created_At column exists in Users table to support daily metrics
$check_user_created = mysqli_query($conn, "SHOW COLUMNS FROM `Users` LIKE 'Created_At'");
if ($check_user_created && mysqli_num_rows($check_user_created) == 0) {
    mysqli_query($conn, "ALTER TABLE `Users` ADD COLUMN `Created_At` TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
}

// Auto-migration: Ensure Created_At column exists in Vehicles table to support daily metrics
$check_vehicle_created = mysqli_query($conn, "SHOW COLUMNS FROM `Vehicles` LIKE 'Created_At'");
if ($check_vehicle_created && mysqli_num_rows($check_vehicle_created) == 0) {
    mysqli_query($conn, "ALTER TABLE `Vehicles` ADD COLUMN `Created_At` TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
}

// Auto-migration: Ensure Users table exists before running migrations
$check_users_table = mysqli_query($conn, "SHOW TABLES LIKE 'Users'");
if ($check_users_table && mysqli_num_rows($check_users_table) > 0) {
    // Ensure Email column exists in Users table for email authentication hypothesis
    $check_user_email = mysqli_query($conn, "SHOW COLUMNS FROM `Users` LIKE 'Email'");
    if ($check_user_email && mysqli_num_rows($check_user_email) == 0) {
        // We add it as nullable so Support Staff can have NULL (allowing multiple NULL values in a UNIQUE column in MySQL)
        mysqli_query($conn, "ALTER TABLE `Users` ADD COLUMN `Email` VARCHAR(100) NULL");
        mysqli_query($conn, "ALTER TABLE `Users` ADD UNIQUE (`Email`)");
    } else {
        // If it was previously NOT NULL, make sure it is nullable now
        mysqli_query($conn, "ALTER TABLE `Users` MODIFY COLUMN `Email` VARCHAR(100) NULL");
    }

    // Ensure Phone_Number column exists in Users table
    $check_user_phone = mysqli_query($conn, "SHOW COLUMNS FROM `Users` LIKE 'Phone_Number'");
    if ($check_user_phone && mysqli_num_rows($check_user_phone) == 0) {
        mysqli_query($conn, "ALTER TABLE `Users` ADD COLUMN `Phone_Number` VARCHAR(20) NULL");
    }

    // Ensure Faculty column exists in Users table (renamed from Department if present)
    $check_user_faculty = mysqli_query($conn, "SHOW COLUMNS FROM `Users` LIKE 'Faculty'");
    if ($check_user_faculty && mysqli_num_rows($check_user_faculty) == 0) {
        $check_user_dept = mysqli_query($conn, "SHOW COLUMNS FROM `Users` LIKE 'Department'");
        if ($check_user_dept && mysqli_num_rows($check_user_dept) > 0) {
            mysqli_query($conn, "ALTER TABLE `Users` CHANGE COLUMN `Department` `Faculty` VARCHAR(100) NOT NULL");
        } else {
            mysqli_query($conn, "ALTER TABLE `Users` ADD COLUMN `Faculty` VARCHAR(100) NOT NULL AFTER `Role`");
        }
    }

    // Enforce updated Role ENUM definitions in Users table
    mysqli_query($conn, "ALTER TABLE `Users` MODIFY COLUMN `Role` VARCHAR(100) NOT NULL");
    mysqli_query($conn, "UPDATE `Users` SET `Role` = 'Academic Staff' WHERE `Role` = 'Academic and Administrative Staff' OR `Role` = 'Teaching Staff'");
    mysqli_query($conn, "UPDATE `Users` SET `Role` = 'Administrative and Support Staff' WHERE `Role` = 'Support Staff' OR `Role` = 'Non-Teaching Staff'");
    mysqli_query($conn, "ALTER TABLE `Users` MODIFY COLUMN `Role` ENUM('Student', 'Academic Staff', 'Administrative and Support Staff', 'Affiliate') NOT NULL");
}

// Auto-migration: Create RMU_Valid_Emails table and seed it
mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS `RMU_Valid_Emails` (
        `Email` VARCHAR(100) PRIMARY KEY,
        `Full_Name` VARCHAR(100) NOT NULL,
        `Role` ENUM('Student', 'Academic Staff') NOT NULL,
        `Faculty` VARCHAR(100) NOT NULL,
        `Department` VARCHAR(100) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$check_institutional_emails = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM RMU_Valid_Emails");
if ($check_institutional_emails) {
    $row = mysqli_fetch_assoc($check_institutional_emails);
    if ($row['cnt'] == 0) {
        $seeds = [
            ['annalisa.ntiamoah@st.rmu.edu.gh', 'Annalisa Ntiamoah', 'Student', 'Faculty of Engineering and Applied Sciences', 'ICT Department'],
            ['princess.geraldo@st.rmu.edu.gh', 'Princess Geraldo', 'Student', 'Faculty of Engineering and Applied Sciences', 'ICT Department'],
            ['dennis.fiati@st.rmu.edu.gh', 'Dennis Kofi Fiati', 'Student', 'Faculty of Engineering and Applied Sciences', 'ICT Department'],
            ['harry-johnson.agyeman@rmu.edu.gh', 'Harry-Johnson Agyeman', 'Academic Staff', 'Faculty of Engineering and Applied Sciences', 'ICT Department'],
            ['francis.anlimah@rmu.edu.gh', 'Francis Anoman Anlimah', 'Academic Staff', 'Faculty of Engineering and Applied Sciences', 'ICT Department'],
            ['eric.edwards@rmu.edu.gh', 'Eric Edwards', 'Academic Staff', 'Faculty of Engineering and Applied Sciences', 'ICT Department']
        ];
        foreach ($seeds as $seed) {
            $stmt = mysqli_prepare($conn, "INSERT INTO RMU_Valid_Emails (Email, Full_Name, Role, Faculty, Department) VALUES (?, ?, ?, ?, ?)");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "sssss", $seed[0], $seed[1], $seed[2], $seed[3], $seed[4]);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
    }
}

// Auto-migration: Ensure Ownership_Type column exists in Vehicles table
$check_vehicles_table = mysqli_query($conn, "SHOW TABLES LIKE 'Vehicles'");
if ($check_vehicles_table && mysqli_num_rows($check_vehicles_table) > 0) {
    $check_vehicle_ownership = mysqli_query($conn, "SHOW COLUMNS FROM `Vehicles` LIKE 'Ownership_Type'");
    if ($check_vehicle_ownership && mysqli_num_rows($check_vehicle_ownership) == 0) {
        mysqli_query($conn, "ALTER TABLE `Vehicles` ADD COLUMN `Ownership_Type` ENUM('Personal', 'University-Owned', 'Organizational') NOT NULL DEFAULT 'Personal'");
    }
}


// Auto-migration: Create Admins table and seed a default admin if empty
mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS `Admins` (
        `Admin_ID` INT AUTO_INCREMENT PRIMARY KEY,
        `Username` VARCHAR(50) UNIQUE NOT NULL,
        `Password` VARCHAR(255) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$check_admin = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM Admins");
if ($check_admin) {
    $row = mysqli_fetch_assoc($check_admin);
    $hashed_password = password_hash('5678', PASSWORD_DEFAULT);
    if ($row['cnt'] == 0) {
        $stmt = mysqli_prepare($conn, "INSERT INTO Admins (Username, Password) VALUES ('admin', ?)");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $hashed_password);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    } else {
        $stmt = mysqli_prepare($conn, "UPDATE Admins SET Password = ? WHERE Username = 'admin'");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $hashed_password);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }
}

// Auto-cleanup: Purge any user who has no vehicles and was created more than 5 minutes ago
mysqli_query($conn, "
    DELETE u FROM Users u
    LEFT JOIN Vehicles v ON u.User_ID = v.User_ID
    WHERE v.Plate_Number IS NULL
      AND u.Created_At < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
");
?>