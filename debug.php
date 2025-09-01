
<?php
// api/debug.php - NEW FILE for debugging API issues
<?php
require_once '../config/config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, OPTIONS");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Collect debug information
$debug = [
    'timestamp' => date('Y-m-d H:i:s'),
    'php_version' => PHP_VERSION,
    'request_method' => $_SERVER['REQUEST_METHOD'],
    'request_uri' => $_SERVER['REQUEST_URI'],
    'script_name' => $_SERVER['SCRIPT_NAME'],
    'document_root' => $_SERVER['DOCUMENT_ROOT'],
    'server_name' => $_SERVER['SERVER_NAME'],
    'headers' => getallheaders(),
    'session_started' => session_status() === PHP_SESSION_ACTIVE,
    'session_id' => session_id(),
    'post_data' => file_get_contents('php://input'),
    'get_params' => $_GET,
    'constants' => [
        'DB_HOST' => defined('DB_HOST') ? DB_HOST : 'not defined',
        'DB_NAME' => defined('DB_NAME') ? DB_NAME : 'not defined',
        'JWT_SECRET' => defined('JWT_SECRET') ? 'defined' : 'not defined',
    ],
    'files_exist' => [
        'config.php' => file_exists('../config/config.php'),
        'database.php' => file_exists('../config/database.php'),
        'functions.php' => file_exists('../includes/functions.php'),
    ]
];

// Test database connection
try {
    require_once '../config/database.php';
    $database = new Database();
    $db = $database->getConnection();
    $debug['database'] = [
        'connection' => 'success',
        'tables_exist' => []
    ];
    
    $tables = ['users', 'patients', 'appointments', 'drug_inventory', 'referrals'];
    foreach ($tables as $table) {
        try {
            $stmt = $db->query("SELECT COUNT(*) as count FROM $table");
            $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
            $debug['database']['tables_exist'][$table] = $count . ' records';
        } catch (Exception $e) {
            $debug['database']['tables_exist'][$table] = 'error: ' . $e->getMessage();
        }
    }
    
} catch (Exception $e) {
    $debug['database'] = [
        'connection' => 'failed',
        'error' => $e->getMessage()
    ];
}

echo json_encode($debug, JSON_PRETTY_PRINT);
?>

<?php
// setup-demo-session.php - Create this to test without authentication
<?php
session_start();

// Set up demo session for testing
$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'admin';
$_SESSION['email'] = 'admin@lautech.edu.ng';
$_SESSION['first_name'] = 'System';
$_SESSION['last_name'] = 'Administrator';

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'message' => 'Demo session created',
    'session_data' => $_SESSION
]);
?>