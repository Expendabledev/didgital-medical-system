<?php
// includes/functions.php - FIXED VERSION
// Remove the duplicate opening PHP tag and fix all issues

function generateId($prefix, $table, $db) {
    try {
        $sql = "SELECT COUNT(*) as count FROM `{$table}`";
        $stmt = $db->prepare($sql);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $nextNumber = $result['count'] + 1;
        return $prefix . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    } catch (Exception $e) {
        error_log("Error generating ID: " . $e->getMessage());
        return $prefix . '001'; // Fallback
    }
}

function logActivity($db, $userId, $action, $tableName = null, $recordId = null, $oldValues = null, $newValues = null) {
    try {
        // Check if audit_log table exists, if not create it
        $createTable = "CREATE TABLE IF NOT EXISTS audit_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            action VARCHAR(50) NOT NULL,
            table_name VARCHAR(50),
            record_id VARCHAR(20),
            old_values JSON,
            new_values JSON,
            ip_address VARCHAR(45),
            user_agent TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_id (user_id),
            INDEX idx_action (action),
            INDEX idx_created_at (created_at)
        )";
        $db->exec($createTable);
        
        $sql = "INSERT INTO audit_log (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $userId,
            $action,
            $tableName,
            $recordId,
            $oldValues ? json_encode($oldValues) : null,
            $newValues ? json_encode($newValues) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (Exception $e) {
        error_log("Error logging activity: " . $e->getMessage());
    }
}

function validateInput($data, $rules) {
    $errors = [];
    
    foreach ($rules as $field => $rule) {
        $value = $data[$field] ?? null;
        
        if (isset($rule['required']) && $rule['required'] && empty($value)) {
            $errors[$field] = ucfirst($field) . ' is required';
            continue;
        }
        
        if (!empty($value)) {
            if (isset($rule['min_length']) && strlen($value) < $rule['min_length']) {
                $errors[$field] = ucfirst($field) . ' must be at least ' . $rule['min_length'] . ' characters';
            }
            
            if (isset($rule['max_length']) && strlen($value) > $rule['max_length']) {
                $errors[$field] = ucfirst($field) . ' must be less than ' . $rule['max_length'] . ' characters';
            }
            
            if (isset($rule['type'])) {
                switch ($rule['type']) {
                    case 'email':
                        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                            $errors[$field] = 'Invalid email format';
                        }
                        break;
                    case 'numeric':
                        if (!is_numeric($value)) {
                            $errors[$field] = ucfirst($field) . ' must be numeric';
                        }
                        break;
                    case 'date':
                        if (!DateTime::createFromFormat('Y-m-d', $value)) {
                            $errors[$field] = 'Invalid date format (YYYY-MM-DD)';
                        }
                        break;
                    case 'phone':
                        if (!preg_match('/^[+]?[0-9\s\-\(\)]{10,}$/', $value)) {
                            $errors[$field] = 'Invalid phone number format';
                        }
                        break;
                }
            }
            
            if (isset($rule['pattern']) && !preg_match($rule['pattern'], $value)) {
                $errors[$field] = isset($rule['pattern_message']) ? $rule['pattern_message'] : ucfirst($field) . ' format is invalid';
            }
        }
    }
    
    return $errors;
}

function sendResponse($data, $statusCode = 200, $message = null) {
    // Ensure we haven't sent headers yet
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($statusCode);
    }
    
    $response = [
        'success' => $statusCode >= 200 && $statusCode < 300,
        'timestamp' => date('c'),
        'data' => $data
    ];
    
    if ($message) {
        $response['message'] = $message;
    }
    
    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

function sendError($message, $statusCode = 400, $errors = null) {
    // Ensure we haven't sent headers yet
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($statusCode);
    }
    
    $response = [
        'success' => false,
        'timestamp' => date('c'),
        'message' => $message
    ];
    
    if ($errors) {
        $response['errors'] = $errors;
    }
    
    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

function hashPassword($password) {
    return password_hash($password, PASSWORD_ARGON2ID);
}

function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

function generateJWT($userId, $role, $email = null) {
    // Ensure JWT constants are defined
    if (!defined('JWT_SECRET')) {
        define('JWT_SECRET', 'your-super-secret-jwt-key-change-this-in-production');
    }
    if (!defined('JWT_EXPIRY')) {
        define('JWT_EXPIRY', 86400); // 24 hours
    }
    
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    $payload = json_encode([
        'user_id' => $userId,
        'role' => $role,
        'email' => $email,
        'iat' => time(),
        'exp' => time() + JWT_EXPIRY,
        'iss' => 'lautech-health-centre'
    ]);
    
    $headerEncoded = base64url_encode($header);
    $payloadEncoded = base64url_encode($payload);
    
    $signature = hash_hmac('sha256', $headerEncoded . "." . $payloadEncoded, JWT_SECRET, true);
    $signatureEncoded = base64url_encode($signature);
    
    return $headerEncoded . "." . $payloadEncoded . "." . $signatureEncoded;
}

function verifyJWT($token) {
    if (!defined('JWT_SECRET')) {
        define('JWT_SECRET', 'your-super-secret-jwt-key-change-this-in-production');
    }
    
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return false;
    }
    
    try {
        $header = base64url_decode($parts[0]);
        $payload = base64url_decode($parts[1]);
        $signatureProvided = $parts[2];
        
        $expectedSignature = base64url_encode(hash_hmac('sha256', $parts[0] . "." . $parts[1], JWT_SECRET, true));
        
        if (!hash_equals($signatureProvided, $expectedSignature)) {
            return false;
        }
        
        $payloadData = json_decode($payload, true);
        if (!$payloadData || $payloadData['exp'] < time()) {
            return false;
        }
        
        return $payloadData;
    } catch (Exception $e) {
        error_log("JWT verification error: " . $e->getMessage());
        return false;
    }
}

function base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode($data) {
    return base64_decode(str_pad(strtr($data, '-_', '+/'), strlen($data) % 4, '=', STR_PAD_RIGHT));
}

function getAuthorizationHeader() {
    $headers = null;
    
    if (isset($_SERVER['Authorization'])) {
        $headers = trim($_SERVER["Authorization"]);
    } elseif (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $headers = trim($_SERVER["HTTP_AUTHORIZATION"]);
    } elseif (function_exists('apache_request_headers')) {
        $requestHeaders = apache_request_headers();
        $requestHeaders = array_combine(array_map('ucwords', array_keys($requestHeaders)), array_values($requestHeaders));
        if (isset($requestHeaders['Authorization'])) {
            $headers = trim($requestHeaders['Authorization']);
        }
    }
    
    return $headers;
}

function requireApiAuth() {
    // Start session if not started
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    $user = null;
    
    // First, try JWT authentication
    $authHeader = getAuthorizationHeader();
    if ($authHeader && preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $token = $matches[1];
        $payload = verifyJWT($token);
        if ($payload) {
            return $payload; // Return JWT payload with user_id and role
        }
    }
    
    // Try session authentication as fallback
    if (isset($_SESSION['user_id'])) {
        return [
            'user_id' => $_SESSION['user_id'],
            'role' => $_SESSION['role'] ?? 'user',
            'email' => $_SESSION['email'] ?? ''
        ];
    }
    
    // If no authentication found, send error and exit
    sendError('Authentication required', 401);
}

function requireAuth() {
    // Check if this is an API request
    $isApiRequest = strpos($_SERVER['REQUEST_URI'], '/api/') !== false || 
                   (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
                   (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false);
    
    // Start session if not already started
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // First, try JWT authentication
    $authHeader = getAuthorizationHeader();
    if ($authHeader && preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $token = $matches[1];
        $payload = verifyJWT($token);
        if ($payload) {
            return $payload; // Return JWT payload
        }
    }
    
    // If JWT failed or not provided, try session authentication
    if (isset($_SESSION['user_id'])) {
        return [
            'user_id' => $_SESSION['user_id'],
            'role' => $_SESSION['role'] ?? null,
            'email' => $_SESSION['email'] ?? null
        ];
    }
    
    // If this is an API request and no valid authentication found
    if ($isApiRequest) {
        sendError('Authentication required', 401);
    }
    
    // For regular web requests, redirect to login
    header('Location: /swepgroup2/login.html');
    exit;
}

function requireRole($allowedRoles) {
    $user = requireAuth();
    
    if (!is_array($allowedRoles)) {
        $allowedRoles = [$allowedRoles];
    }
    
    if (!in_array($user['role'], $allowedRoles)) {
        // Check if this is an API request
        $isApiRequest = strpos($_SERVER['REQUEST_URI'], '/api/') !== false;
        
        if ($isApiRequest) {
            sendError('Insufficient permissions. Required roles: ' . implode(', ', $allowedRoles), 403);
        } else {
            header('Location: /swepgroup2/unauthorized.html');
            exit;
        }
    }
    
    return $user;
}

function sanitizeInput($data) {
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

function formatDate($date, $format = 'Y-m-d') {
    if (!$date) return null;
    
    try {
        $dateTime = new DateTime($date);
        return $dateTime->format($format);
    } catch (Exception $e) {
        return null;
    }
}

function formatDateTime($date, $format = 'Y-m-d H:i:s') {
    return formatDate($date, $format);
}

function calculateAge($birthDate) {
    try {
        $today = new DateTime();
        $birthDate = new DateTime($birthDate);
        return $today->diff($birthDate)->y;
    } catch (Exception $e) {
        return 0;
    }
}

function checkDrugExpiry($expiryDate, $warningDays = 30) {
    try {
        $today = new DateTime();
        $expiry = new DateTime($expiryDate);
        $interval = $today->diff($expiry);
        
        if ($expiry < $today) {
            return ['status' => 'expired', 'days' => -$interval->days];
        } elseif ($interval->days <= $warningDays) {
            return ['status' => 'warning', 'days' => $interval->days];
        }
        
        return ['status' => 'good', 'days' => $interval->days];
    } catch (Exception $e) {
        return ['status' => 'error', 'days' => 0];
    }
}

function isAuthenticated() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // Check session
    if (isset($_SESSION['user_id'])) {
        return true;
    }
    
    // Check JWT
    $authHeader = getAuthorizationHeader();
    if ($authHeader && preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $token = $matches[1];
        $payload = verifyJWT($token);
        return $payload !== false;
    }
    
    return false;
}

function getCurrentUser() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // Try JWT first
    $authHeader = getAuthorizationHeader();
    if ($authHeader && preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $token = $matches[1];
        $payload = verifyJWT($token);
        if ($payload) {
            return $payload;
        }
    }
    
    // Try session
    if (isset($_SESSION['user_id'])) {
        return [
            'user_id' => $_SESSION['user_id'],
            'role' => $_SESSION['role'] ?? null,
            'email' => $_SESSION['email'] ?? null,
            'name' => $_SESSION['name'] ?? null
        ];
    }
    
    return null;
}

function generateRandomString($length = 32) {
    return bin2hex(random_bytes($length / 2));
}

function debugApiRequest() {
    if (!defined('DEBUG_MODE') || !DEBUG_MODE) {
        return; // Only debug if DEBUG_MODE is enabled
    }
    
    error_log('=== API DEBUG INFO ===');
    error_log('REQUEST_URI: ' . ($_SERVER['REQUEST_URI'] ?? 'not set'));
    error_log('REQUEST_METHOD: ' . ($_SERVER['REQUEST_METHOD'] ?? 'not set'));
    error_log('CONTENT_TYPE: ' . ($_SERVER['CONTENT_TYPE'] ?? 'not set'));
    error_log('Session ID: ' . (session_id() ?? 'no session'));
    error_log('Session data: ' . print_r($_SESSION ?? [], true));
    
    $authHeader = getAuthorizationHeader();
    if ($authHeader) {
        error_log('Authorization header found: ' . substr($authHeader, 0, 20) . '...');
    } else {
        error_log('No Authorization header found');
    }
    
    error_log('Request body: ' . file_get_contents('php://input'));
    error_log('=== END API DEBUG ===');
}

// Helper function to validate required fields
function validateRequiredFields($data, $requiredFields) {
    $missing = [];
    foreach ($requiredFields as $field) {
        if (!isset($data[$field]) || empty($data[$field])) {
            $missing[] = $field;
        }
    }
    return $missing;
}

// Helper function to paginate results
function paginate($totalCount, $page = 1, $limit = 10) {
    $page = max(1, intval($page));
    $limit = min(100, max(1, intval($limit))); // Max 100 items per page
    $offset = ($page - 1) * $limit;
    $totalPages = ceil($totalCount / $limit);
    
    return [
        'page' => $page,
        'limit' => $limit,
        'offset' => $offset,
        'total_pages' => $totalPages,
        'total_count' => $totalCount,
        'has_next' => $page < $totalPages,
        'has_prev' => $page > 1
    ];
}

// Helper function to build SQL WHERE clause from filters
function buildWhereClause($filters, $allowedColumns = []) {
    $where = [];
    $params = [];
    
    foreach ($filters as $column => $value) {
        if (!empty($allowedColumns) && !in_array($column, $allowedColumns)) {
            continue; // Skip disallowed columns
        }
        
        if (is_array($value)) {
            $placeholders = str_repeat('?,', count($value) - 1) . '?';
            $where[] = "`{$column}` IN ({$placeholders})";
            $params = array_merge($params, $value);
        } else {
            $where[] = "`{$column}` = ?";
            $params[] = $value;
        }
    }
    
    return [
        'where' => empty($where) ? '' : 'WHERE ' . implode(' AND ', $where),
        'params' => $params
    ];
}
?>