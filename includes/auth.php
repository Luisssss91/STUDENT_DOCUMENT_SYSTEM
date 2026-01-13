<?php
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'admin';
}

function isStudent() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'student';
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ../login.php');
        exit();
    }
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        header('Location: ../dashboard.php');
        exit();
    }
}

function requireStudent() {
    requireLogin();
    if (!isStudent()) {
        header('Location: ../dashboard.php');
        exit();
    }
}

function generateRequestNumber() {
    $prefix = 'REQ';
    $date = date('Ymd');
    $random = strtoupper(substr(md5(uniqid()), 0, 6));
    return $prefix . $date . $random;
}

function sendEmailNotification($to, $subject, $message) {
    // For development, we'll log emails instead of sending
    $logFile = 'email_logs.txt';
    $logMessage = "[" . date('Y-m-d H:i:s') . "] To: $to\nSubject: $subject\nMessage: $message\n\n";
    file_put_contents($logFile, $logMessage, FILE_APPEND);
    
    // For production, use PHPMailer or similar
    return true;
}
?>