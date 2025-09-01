<?php
// api/auth/profile.php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

$user = requireAuth();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $sql = "SELECT id, username, email, role, first_name, last_name, phone, created_at FROM users WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->execute([$user['user_id']]);
        
        if ($stmt->rowCount() === 0) {
            sendError('User not found', 404);
        }
        
        $userData = $stmt->fetch();
        sendResponse($userData);
        
    } catch (Exception $e) {
        error_log('Profile fetch error: ' . $e->getMessage());
        sendError('Internal server error', 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendError('Invalid JSON data', 400);
    }
    
    $validation_rules = [
        'first_name' => ['required' => true, 'max_length' => 50],
        'last_name' => ['required' => true, 'max_length' => 50],
        'phone' => ['max_length' => 15]
    ];
    
    $errors = validateInput($input, $validation_rules);
    if (!empty($errors)) {
        sendError('Validation failed', 422, $errors);
    }
    
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $sql = "UPDATE users SET first_name = ?, last_name = ?, phone = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            sanitizeInput($input['first_name']),
            sanitizeInput($input['last_name']),
            sanitizeInput($input['phone'] ?? null),
            $user['user_id']
        ]);
        
        if ($stmt->rowCount() === 0) {
            sendError('No changes made or user not found', 400);
        }
        
        logActivity($db, $user['user_id'], 'Profile updated', 'users', $user['user_id']);
        sendResponse(null, 200, 'Profile updated successfully');
        
    } catch (Exception $e) {
        error_log('Profile update error: ' . $e->getMessage());
        sendError('Internal server error', 500);
    }
}

// Handle unsupported HTTP methods
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'PUT'])) {
    sendError('Method not allowed', 405);
}
?>