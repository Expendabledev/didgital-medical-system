<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Debug logging function
function debugLog($message) {
    error_log("API DEBUG: " . $message);
}

// Parse the request URI
$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
debugLog("Original URI: " . $_SERVER['REQUEST_URI']);
debugLog("Parsed path: " . $requestUri);

// Remove the base path - adjust this based on your setup
$basePath = '/swepgroup2/api';
$requestUri = str_replace($basePath, '', $requestUri);
debugLog("After removing base path: " . $requestUri);

$segments = explode('/', trim($requestUri, '/'));
debugLog("Segments: " . json_encode($segments));
debugLog("First segment: " . ($segments[0] ?? 'empty'));
debugLog("Second segment: " . ($segments[1] ?? 'empty'));
debugLog("Request method: " . $_SERVER['REQUEST_METHOD']);

// Route the request
try {
    switch ($segments[0]) {
        case '':
            // Handle empty first segment (like when accessing /api/ directly)
            sendResponse([
                'message' => 'LAUTECH Health Centre API is working', 
                'version' => '1.0',
                'endpoints' => [
                    'auth' => ['login', 'register', 'profile', 'change-password'],
                    'patients' => ['index', 'details', 'update'],
                    'appointments' => ['index', 'update', 'delete', 'available-slots'],
                    'inventory' => ['index', 'update-stock', 'stock-movements'],
                    'referrals' => ['index', 'update', 'details'],
                    'dashboard' => ['index'],
                    'users' => ['doctors']
                ]
            ]);
            break;
        case 'auth':
            debugLog("Routing to auth with segments: " . json_encode($segments));
            handleAuthRoutes($segments);
            break;
        case 'patients':
            handlePatientsRoutes($segments);
            break;
        case 'appointments':
            handleAppointmentsRoutes($segments);
            break;
        case 'inventory':
            handleInventoryRoutes($segments);
            break;
        case 'referrals':
            handleReferralsRoutes($segments);
            break;
        case 'dashboard':
            handleDashboardRoutes($segments);
            break;
        case 'users':
            handleUsersRoutes($segments);
            break;
        default:
            debugLog("No route found for segment: " . ($segments[0] ?? 'empty'));
            sendError('Endpoint not found', 404);
    }
} catch (Exception $e) {
    error_log('API Router error: ' . $e->getMessage() . ' in ' . $e->getFile() . ' line ' . $e->getLine());
    sendError('Internal server error', 500);
}

function handleAuthRoutes($segments) {
    debugLog("handleAuthRoutes called with: " . json_encode($segments));
    switch ($segments[1] ?? '') {
        case '':
            sendResponse([
                'message' => 'Auth endpoint working', 
                'available' => ['login', 'register', 'profile', 'change-password']
            ]);
            break;
        case 'login':
            debugLog("Including login.php");
            $loginFile = __DIR__ . '/auth/login.php';
            if (file_exists($loginFile)) {
                debugLog("Found login.php at: " . $loginFile);
                include $loginFile;
            } else {
                debugLog("login.php file not found at: " . $loginFile);
                sendError('Login endpoint file not found', 500);
            }
            break;
        case 'register':
            include __DIR__ . '/auth/register.php';
            break;
        case 'profile':
            include __DIR__ . '/auth/profile.php';
            break;
        case 'change-password':
            include __DIR__ . '/auth/change-password.php';
            break;
        default:
            debugLog("Auth endpoint not found: " . ($segments[1] ?? 'empty'));
            sendError('Auth endpoint not found', 404);
    }
}

function handlePatientsRoutes($segments) {
    switch ($segments[1] ?? '') {
        case '':
        case 'index':
            include __DIR__ . '/patients/index.php';
            break;
        case 'details':
            include __DIR__ . '/patients/details.php';
            break;
        case 'update':
            include __DIR__ . '/patients/update.php';
            break;
        default:
            sendError('Patients endpoint not found', 404);
    }
}

function handleAppointmentsRoutes($segments) {
    switch ($segments[1] ?? '') {
        case '':
        case 'index':
            include __DIR__ . '/appointments/index.php';
            break;
        case 'update':
            include __DIR__ . '/appointments/update.php';
            break;
        case 'delete':
            include __DIR__ . '/appointments/delete.php';
            break;
        case 'available-slots':
            include __DIR__ . '/appointments/available-slots.php';
            break;
        default:
            sendError('Appointments endpoint not found', 404);
    }
}

function handleInventoryRoutes($segments) {
    switch ($segments[1] ?? '') {
        case '':
        case 'index':
            include __DIR__ . '/inventory/index.php';
            break;
        case 'update-stock':
            include __DIR__ . '/inventory/update-stock.php';
            break;
        case 'stock-movements':
            include __DIR__ . '/inventory/stock-movements.php';
            break;
        default:
            sendError('Inventory endpoint not found', 404);
    }
}

function handleReferralsRoutes($segments) {
    switch ($segments[1] ?? '') {
        case '':
        case 'index':
            include __DIR__ . '/referrals/index.php';
            break;
        case 'update':
            include __DIR__ . '/referrals/update.php';
            break;
        case 'details':
            include __DIR__ . '/referrals/details.php';
            break;
        default:
            sendError('Referrals endpoint not found', 404);
    }
}

function handleDashboardRoutes($segments) {
    switch ($segments[1] ?? '') {
        case '':
        case 'index':
            include __DIR__ . '/dashboard/index.php';
            break;
        default:
            sendError('Dashboard endpoint not found', 404);
    }
}

function handleUsersRoutes($segments) {
    switch ($segments[1] ?? '') {
        case 'doctors':
            handleDoctorsEndpoint();
            break;
        default:
            sendError('Users endpoint not found', 404);
    }
}

function handleDoctorsEndpoint() {
    $user = requireAuth();
    
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $sql = "SELECT id, first_name, last_name, 
                       CONCAT(first_name, ' ', last_name) as full_name,
                       phone, email
                FROM users 
                WHERE role = 'doctor' AND is_active = 1
                ORDER BY first_name ASC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute();
        $doctors = $stmt->fetchAll();
        
        sendResponse($doctors);
        
    } catch (Exception $e) {
        error_log('Doctors fetch error: ' . $e->getMessage());
        sendError('Internal server error', 500);
    }
}
?>