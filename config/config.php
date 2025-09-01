<?php
// config/config.php - Add these constants to your existing config file

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'lautech_centre');
define('DB_USER', 'root');
define('DB_PASS', '');

// JWT Configuration - ADD THESE LINES
define('JWT_SECRET', 'lautech_health_centre_secret_key_2024_very_secure');
define('JWT_EXPIRY', 24 * 60 * 60); // 24 hours in seconds

// Application settings
define('APP_NAME', 'LAUTECH Health Centre');
define('APP_VERSION', '1.0.0');

// Error reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Timezone
date_default_timezone_set('Africa/Lagos');

// CORS headers (if needed)
if (isset($_SERVER['HTTP_ORIGIN'])) {
    header("Access-Control-Allow-Origin: {$_SERVER['HTTP_ORIGIN']}");
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Max-Age: 86400');
}

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'])) {
        header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
    }
    if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'])) {
        header("Access-Control-Allow-Headers: {$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']}");
    }
    exit(0);
}
?>