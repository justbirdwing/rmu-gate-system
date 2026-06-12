-- Database creation script for RMU Digital Gate System
CREATE DATABASE IF NOT EXISTS `rmu_automatedgate_system`;
USE `rmu_automatedgate_system`;

-- 1. Create Users Table
CREATE TABLE IF NOT EXISTS `Users` (
    `User_ID` INT AUTO_INCREMENT PRIMARY KEY,
    `Full_Name` VARCHAR(100) NOT NULL,
    `Email` VARCHAR(100) UNIQUE NULL,
    `Role` ENUM('Student', 'Academic Staff', 'Administrative and Support Staff', 'Affiliate') NOT NULL,
    `Faculty` VARCHAR(100) NOT NULL,
    `Phone_Number` VARCHAR(20) NULL,
    `Created_At` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 1.5. Create RMU Valid Emails Table (Dummy Directory)
CREATE TABLE IF NOT EXISTS `RMU_Valid_Emails` (
    `Email` VARCHAR(100) PRIMARY KEY,
    `Full_Name` VARCHAR(100) NOT NULL,
    `Role` ENUM('Student', 'Academic Staff') NOT NULL,
    `Faculty` VARCHAR(100) NOT NULL,
    `Department` VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Create Vehicles Table
CREATE TABLE IF NOT EXISTS `Vehicles` (
    `Plate_Number` VARCHAR(20) PRIMARY KEY,
    `User_ID` INT NOT NULL,
    `Ownership_Type` ENUM('Personal', 'University-Owned', 'Organizational') NOT NULL DEFAULT 'Personal',
    `Created_At` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`User_ID`) REFERENCES `Users` (`User_ID`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Create Access Logs Table
CREATE TABLE IF NOT EXISTS `Access_Logs` (
    `Log_ID` INT AUTO_INCREMENT PRIMARY KEY,
    `Plate_Number` VARCHAR(20) NOT NULL,
    `Gate_Name` VARCHAR(50) NOT NULL,
    `Status` ENUM('Access Granted', 'Access Denied / Flagged') NOT NULL,
    `Entry_Time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Database initialized in a clean state (No sample data seeds)
