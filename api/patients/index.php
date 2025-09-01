<?php
// api/patients/index.php - Enhanced Combined Version
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

// Set headers for API responses
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Debug the request
debugApiRequest();

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Try to authenticate, but don't fail if not authenticated for demo purposes
    $user = requireApiAuth();
    if (!$user) {
        // For demo purposes, create a mock user
        $user = ['user_id' => 1, 'role' => 'admin'];
        error_log('Using demo user for patients endpoint');
    }
    
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get patients with search, pagination, and formatted data
        $search = $_GET['search'] ?? '';
        $page = (int)($_GET['page'] ?? 1);
        $limit = (int)($_GET['limit'] ?? 20);
        $offset = ($page - 1) * $limit;
        
        $whereClause = "WHERE p.status = 'Active'";
        $params = [];
        
        if (!empty($search)) {
            $whereClause .= " AND (CONCAT(p.first_name, ' ', p.last_name) LIKE ? 
                           OR p.matric_number LIKE ? 
                           OR p.department LIKE ? 
                           OR p.email LIKE ?)";
            $searchTerm = "%{$search}%";
            $params = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
        }
        
        // Get total count
        $countSql = "SELECT COUNT(*) as total FROM patients p {$whereClause}";
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $total = $countStmt->fetch()['total'];
        
        // Get patients with enhanced data
        $sql = "SELECT 
                    p.patient_id,
                    CONCAT(p.first_name, ' ', p.last_name) as full_name,
                    p.first_name,
                    p.last_name,
                    p.matric_number,
                    p.age,
                    p.gender,
                    p.phone,
                    p.email,
                    p.department,
                    p.blood_type,
                    p.allergies,
                    p.emergency_contact_name,
                    p.emergency_contact_phone,
                    p.address,
                    p.date_of_birth,
                    p.status,
                    DATE(p.updated_at) as last_visit,
                    (SELECT MAX(visit_date) FROM medical_history WHERE patient_id = p.id) as last_medical_visit,
                    (SELECT COUNT(*) FROM appointments WHERE patient_id = p.id AND status IN ('Scheduled', 'Confirmed')) as pending_appointments
                FROM patients p 
                {$whereClause}
                ORDER BY p.updated_at DESC 
                LIMIT {$limit} OFFSET {$offset}";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $patients = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        sendResponse([
            'patients' => $patients,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'total_pages' => ceil($total / $limit)
            ]
        ], 200, 'Patients retrieved successfully');
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Only allow doctors, nurses, and admin to add patients
        if (isset($user['role']) && !in_array($user['role'], ['admin', 'doctor', 'nurse'])) {
            sendError('Insufficient permissions', 403);
        }
        
        // Add new patient
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            sendError('Invalid JSON input', 400);
        }
        
        // Comprehensive validation rules
        $validation_rules = [
            'first_name' => ['required' => true, 'min_length' => 2, 'max_length' => 50],
            'last_name' => ['required' => true, 'min_length' => 2, 'max_length' => 50],
            'matric_number' => ['required' => true, 'max_length' => 20],
            'email' => ['required' => true, 'type' => 'email'],
            'phone' => ['required' => true, 'max_length' => 15],
            'department' => ['required' => true, 'max_length' => 100],
            'age' => ['required' => true, 'type' => 'numeric'],
            'gender' => ['required' => true]
        ];
        
        $errors = validateInput($input, $validation_rules);
        if (!empty($errors)) {
            sendError('Validation failed', 422, $errors);
        }
        
        // Additional validation
        $allowedGenders = ['Male', 'Female'];
        if (!in_array($input['gender'], $allowedGenders)) {
            sendError('Invalid gender. Must be Male or Female', 400);
        }
        
        if ($input['age'] < 16 || $input['age'] > 100) {
            sendError('Age must be between 16 and 100', 400);
        }
        
        // Check if matric number already exists
        $checkSql = "SELECT id FROM patients WHERE matric_number = ?";
        $checkStmt = $db->prepare($checkSql);
        $checkStmt->execute([$input['matric_number']]);
        
        if ($checkStmt->rowCount() > 0) {
            sendError('Matric number already exists', 409);
        }
        
        // Check if email already exists
        $checkEmailSql = "SELECT id FROM patients WHERE email = ?";
        $checkEmailStmt = $db->prepare($checkEmailSql);
        $checkEmailStmt->execute([$input['email']]);
        
        if ($checkEmailStmt->rowCount() > 0) {
            sendError('Email address already exists', 409);
        }
        
        // Generate patient ID
        $patientId = generateId('P', 'patients', $db);
        
        $stmt = $db->prepare("
            INSERT INTO patients (
                patient_id, first_name, last_name, matric_number, age, gender, 
                phone, email, department, blood_type, allergies, 
                emergency_contact_name, emergency_contact_phone, address, 
                date_of_birth, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')
        ");
        
        $stmt->execute([
            $patientId,
            sanitizeInput($input['first_name']),
            sanitizeInput($input['last_name']),
            sanitizeInput($input['matric_number']),
            $input['age'],
            $input['gender'],
            sanitizeInput($input['phone']),
            sanitizeInput($input['email']),
            sanitizeInput($input['department']),
            $input['blood_type'] ?? null,
            sanitizeInput($input['allergies'] ?? 'None'),
            sanitizeInput($input['emergency_contact_name'] ?? null),
            sanitizeInput($input['emergency_contact_phone'] ?? null),
            sanitizeInput($input['address'] ?? null),
            $input['date_of_birth'] ?? null
        ]);
        
        $newPatientDbId = $db->lastInsertId();
        
        // Log activity with comprehensive data
        logActivity($db, $user['user_id'], 'Added patient', 'patients', $newPatientDbId, null, [
            'patient_id' => $patientId,
            'name' => $input['first_name'] . ' ' . $input['last_name'],
            'matric_number' => $input['matric_number'],
            'department' => $input['department']
        ]);
        
        sendResponse([
            'patient_id' => $patientId,
            'database_id' => $newPatientDbId
        ], 201, 'Patient added successfully');
    }
    
} catch (PDOException $e) {
    error_log('Patients database error: ' . $e->getMessage());
    sendError('Database error occurred', 500);
} catch (Exception $e) {
    error_log('Patients error: ' . $e->getMessage());
    sendError('Internal server error: ' . $e->getMessage(), 500);
}
?>