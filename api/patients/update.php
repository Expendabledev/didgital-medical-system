
// api/patients/update.php
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    sendError('Method not allowed', 405);
}

// Only allow doctors, nurses, and admin to update patients
$user = requireRole(['admin', 'doctor', 'nurse']);

if (!isset($_GET['id'])) {
    sendError('Patient ID is required', 400);
}

$patientId = sanitizeInput($_GET['id']);
$input = json_decode(file_get_contents('php://input'), true);

$validation_rules = [
    'first_name' => ['required' => true, 'max_length' => 50],
    'last_name' => ['required' => true, 'max_length' => 50],
    'phone' => ['required' => true, 'max_length' => 15],
    'email' => ['required' => true, 'type' => 'email'],
    'department' => ['required' => true, 'max_length' => 100]
];

$errors = validateInput($input, $validation_rules);
if (!empty($errors)) {
    sendError('Validation failed', 422, $errors);
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get current patient data
    $currentSql = "SELECT * FROM patients WHERE patient_id = ? OR id = ?";
    $currentStmt = $db->prepare($currentSql);
    $currentStmt->execute([$patientId, $patientId]);
    
    if ($currentStmt->rowCount() === 0) {
        sendError('Patient not found', 404);
    }
    
    $currentData = $currentStmt->fetch();
    
    $sql = "UPDATE patients SET 
                first_name = ?, last_name = ?, phone = ?, email = ?, 
                department = ?, blood_type = ?, allergies = ?,
                emergency_contact_name = ?, emergency_contact_phone = ?,
                address = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([
        sanitizeInput($input['first_name']),
        sanitizeInput($input['last_name']),
        sanitizeInput($input['phone']),
        sanitizeInput($input['email']),
        sanitizeInput($input['department']),
        $input['blood_type'] ?? null,
        sanitizeInput($input['allergies'] ?? null),
        sanitizeInput($input['emergency_contact_name'] ?? null),
        sanitizeInput($input['emergency_contact_phone'] ?? null),
        sanitizeInput($input['address'] ?? null),
        $currentData['id']
    ]);
    
    logActivity($db, $user['user_id'], 'Patient updated', 'patients', $currentData['id'], $currentData, $input);
    
    sendResponse(null, 200, 'Patient updated successfully');
    
} catch (Exception $e) {
    error_log('Patient update error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}
?>