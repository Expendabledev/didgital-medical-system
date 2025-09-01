
<?php
// api/users/doctors.php - NEW FILE
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

// Set headers
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, OPTIONS");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get all doctors
    $stmt = $db->query("
        SELECT 
            id,
            CONCAT('Dr. ', first_name, ' ', last_name) as full_name,
            first_name,
            last_name,
            email,
            phone,
            'General Medicine' as specialization,
            role
        FROM users 
        WHERE role = 'doctor' AND is_active = 1
        ORDER BY first_name, last_name
    ");
    
    $doctors = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    sendResponse($doctors, 200, 'Doctors retrieved successfully');
    
} catch (PDOException $e) {
    error_log('Doctors database error: ' . $e->getMessage());
    sendError('Database error occurred', 500);
} catch (Exception $e) {
    error_log('Doctors error: ' . $e->getMessage());
    sendError('Internal server error: ' . $e->getMessage(), 500);
}
?>
