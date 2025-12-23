<?php
// config/database.php

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'online_exam_system');

// Create connection
$conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");

// Authentication functions
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../index.php");
        exit();
    }
}

function requireRole($role) {
    requireLogin();
    if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== $role) {
        // Redirect to appropriate dashboard
        if (isset($_SESSION['user_type'])) {
            header("Location: " . $_SESSION['user_type'] . "/dashboard.php");
        } else {
            header("Location: ../index.php");
        }
        exit();
    }
}

function isAdmin() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] == 'admin';
}

function isTeacher() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] == 'teacher';
}

function isStudent() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] == 'student';
}
?>