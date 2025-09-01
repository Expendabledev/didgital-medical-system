<?php
// api/auth/login.php
// This file works both as standalone and when included by router

// Only include files if they haven't been included yet
if (!defined('DB_HOST')) {
    require_once '../../config/config.php';
}
if (!class_exists('Database')) {
    require_once '../../config/database.php';
}
if (!function_exists('validateInput')) {
    require_once '../../includes/functions.php';
}

// Only set headers if not already set (when called directly)
if (!headers_sent()) {
    header('Content-Type: application/json');
    header("Access-Control-Allow-Origin: *");
    header("Access-Control-Allow-Headers: Content-Type, Authorization");
    header("Access-Control-Allow-Methods: POST");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // Use sendError if function exists, otherwise manual response
    if (function_exists('sendError')) {
        sendError('Method not allowed', 405);
    } else {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        exit;
    }
}

try {
    // Get and validate input
    $input = json_decode(file_get_contents('php://input'), true);
   
    if (json_last_error() !== JSON_ERROR_NONE || !$input) {
        if (function_exists('sendError')) {
            sendError('Invalid JSON input', 400);
        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid JSON input']);
            exit;
        }
    }
    
    $validation_rules = [
        'username' => ['required' => true, 'min_length' => 3],
        'password' => ['required' => true, 'min_length' => 6]
    ];
    
    $errors = validateInput($input, $validation_rules);
    if (!empty($errors)) {
        if (function_exists('sendError')) {
            sendError('Validation failed', 422, $errors);
        } else {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Validation failed', 'errors' => $errors]);
            exit;
        }
    }
    
    $username = sanitizeInput($input['username']);
    $password = $input['password'];
    
    // Database operations
    $database = new Database();
    $db = $database->getConnection();
   
    $sql = "SELECT id, username, email, password_hash, role, first_name, last_name, is_active
            FROM users WHERE (username = :username OR email = :email) AND is_active = 1";
   
    $stmt = $db->prepare($sql);
    $stmt->bindParam(':username', $username);
    $stmt->bindParam(':email', $username);
    $stmt->execute();
   
    if ($stmt->rowCount() === 0) {
        logActivity($db, null, 'Failed login attempt', null, null, null, ['username' => $username]);
        if (function_exists('sendError')) {
            sendError('Invalid credentials', 401);
        } else {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
            exit;
        }
    }
   
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
   
    if (!password_verify($password, $user['password_hash'])) {
        logActivity($db, $user['id'], 'Failed login attempt', null, null, null, ['username' => $username]);
        if (function_exists('sendError')) {
            sendError('Invalid credentials', 401);
        } else {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
            exit;
        }
    }
   
    // Generate token
    $token = generateJWT($user['id'], $user['role']);
   
    // Update last login
    $updateSql = "UPDATE users SET updated_at = CURRENT_TIMESTAMP WHERE id = :id";
    $updateStmt = $db->prepare($updateSql);
    $updateStmt->bindParam(':id', $user['id']);
    $updateStmt->execute();
   
    logActivity($db, $user['id'], 'User login', 'users', $user['id']);
   
    // Send response
    $responseData = [
        'token' => $token,
        'user' => [
            'id' => $user['id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'role' => $user['role'],
            'first_name' => $user['first_name'],
            'last_name' => $user['last_name']
        ]
    ];
    
    if (function_exists('sendResponse')) {
        sendResponse($responseData, 200, 'Login successful');
    } else {
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Login successful',
            'data' => $responseData
        ]);
        exit;
    }
    
} catch (PDOException $e) {
    error_log('Database error in login: ' . $e->getMessage());
    if (function_exists('sendError')) {
        sendError('Database error', 500);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Database error']);
        exit;
    }
} catch (Exception $e) {
    error_log('Login error: ' . $e->getMessage());
    if (function_exists('sendError')) {
        sendError('Internal server error', 500);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Internal server error']);
        exit;
    }
}
?>