<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// Only admin can register new users
$currentUser = requireRole(['admin']);

$input = json_decode(file_get_contents('php://input'), true);

$validation_rules = [
    'username' => ['required' => true, 'min_length' => 3, 'max_length' => 50],
    'email' => ['required' => true, 'type' => 'email', 'max_length' => 100],
    'password' => ['required' => true, 'min_length' => 6],
    'role' => ['required' => true],
    'first_name' => ['required' => true, 'max_length' => 50],
    'last_name' => ['required' => true, 'max_length' => 50]
];

$errors = validateInput($input, $validation_rules);
if (!empty($errors)) {
    sendError('Validation failed', 422, $errors);
}

$allowedRoles = ['admin', 'doctor', 'nurse', 'receptionist'];
if (!in_array($input['role'], $allowedRoles)) {
    sendError('Invalid role', 400);
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Check if username or email already exists
    $checkSql = "SELECT id FROM users WHERE username = ? OR email = ?";
    $checkStmt = $db->prepare($checkSql);
    $checkStmt->execute([$input['username'], $input['email']]);
    
    if ($checkStmt->rowCount() > 0) {
        sendError('Username or email already exists', 409);
    }
    
    $passwordHash = hashPassword($input['password']);
    
    $sql = "INSERT INTO users (username, email, password_hash, role, first_name, last_name, phone) 
            VALUES (?, ?, ?, ?, ?, ?, ?)";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([
        sanitizeInput($input['username']),
        sanitizeInput($input['email']),
        $passwordHash,
        $input['role'],
        sanitizeInput($input['first_name']),
        sanitizeInput($input['last_name']),
        sanitizeInput($input['phone'] ?? null)
    ]);
    
    $userId = $db->lastInsertId();
    
    logActivity($db, $currentUser['user_id'], 'User created', 'users', $userId, null, [
        'username' => $input['username'],
        'role' => $input['role']
    ]);
    
    sendResponse(['user_id' => $userId], 201, 'User registered successfully');
    
} catch (Exception $e) {
    error_log('Registration error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}
?>