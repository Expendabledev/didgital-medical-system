<?php
// api/auth/change-password.php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

// Ensure user is authenticated
$user = requireAuth();

// Only allow POST method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (json_last_error() !== JSON_ERROR_NONE) {
    sendError('Invalid JSON data', 400);
}

// Validation rules
$validation_rules = [
    'current_password' => ['required' => true, 'min_length' => 1],
    'new_password' => ['required' => true, 'min_length' => 8, 'max_length' => 255],
    'confirm_password' => ['required' => true, 'min_length' => 1]
];

// Validate input
$errors = validateInput($input, $validation_rules);

// Check if new password and confirm password match
if (isset($input['new_password']) && isset($input['confirm_password'])) {
    if ($input['new_password'] !== $input['confirm_password']) {
        $errors['confirm_password'] = 'Passwords do not match';
    }
}

// Check password strength
if (isset($input['new_password'])) {
    $password_errors = validatePasswordStrength($input['new_password']);
    if (!empty($password_errors)) {
        $errors['new_password'] = $password_errors;
    }
}

// Return validation errors if any
if (!empty($errors)) {
    sendError('Validation failed', 422, $errors);
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get current user data including password hash
    $sql = "SELECT id, username, password FROM users WHERE id = ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$user['user_id']]);
    
    if ($stmt->rowCount() === 0) {
        sendError('User not found', 404);
    }
    
    $userData = $stmt->fetch();
    
    // Verify current password
    if (!password_verify($input['current_password'], $userData['password'])) {
        sendError('Current password is incorrect', 400, ['current_password' => 'Current password is incorrect']);
    }
    
    // Check if new password is different from current password
    if (password_verify($input['new_password'], $userData['password'])) {
        sendError('New password must be different from current password', 400, ['new_password' => 'New password must be different from current password']);
    }
    
    // Hash the new password
    $hashedPassword = password_hash($input['new_password'], PASSWORD_DEFAULT);
    
    // Update password in database
    $updateSql = "UPDATE users SET password = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
    $updateStmt = $db->prepare($updateSql);
    $updateStmt->execute([$hashedPassword, $user['user_id']]);
    
    if ($updateStmt->rowCount() === 0) {
        sendError('Failed to update password', 500);
    }
    
    // Log the password change activity
    logActivity($db, $user['user_id'], 'Password changed', 'users', $user['user_id']);
    
    // Optional: Log security event with more details
    $securityLog = [
        'event_type' => 'password_change',
        'user_id' => $user['user_id'],
        'username' => $userData['username'],
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    error_log('Security Event - Password Change: ' . json_encode($securityLog));
    
    // Send success response
    sendResponse([
        'message' => 'Password changed successfully',
        'timestamp' => date('Y-m-d H:i:s')
    ], 200, 'Password changed successfully');
    
} catch (Exception $e) {
    error_log('Password change error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}

/**
 * Validate password strength
 * 
 * @param string $password
 * @return array Array of validation errors
 */
function validatePasswordStrength($password) {
    $errors = [];
    
    // Check minimum length
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long';
    }
    
    // Check for at least one uppercase letter
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least one uppercase letter';
    }
    
    // Check for at least one lowercase letter
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least one lowercase letter';
    }
    
    // Check for at least one number
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number';
    }
    
    // Check for at least one special character
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password must contain at least one special character';
    }
    
    // Check for common weak passwords
    $weakPasswords = [
        'password', '12345678', 'qwerty123', 'admin123', 
        'letmein', 'welcome123', 'password123', '123456789'
    ];
    
    if (in_array(strtolower($password), $weakPasswords)) {
        $errors[] = 'Password is too common. Please choose a stronger password';
    }
    
    return $errors;
}
?>