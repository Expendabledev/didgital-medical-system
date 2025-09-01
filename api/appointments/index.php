<?php
// api/appointments/index.php - Enhanced Combined Version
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
        error_log('Using demo user for appointments endpoint');
    }
    
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get appointments with advanced filtering, search, and pagination
        $search = $_GET['search'] ?? '';
        $date = $_GET['date'] ?? '';
        $status = $_GET['status'] ?? '';
        $doctor = $_GET['doctor'] ?? '';
        $page = (int)($_GET['page'] ?? 1);
        $limit = (int)($_GET['limit'] ?? 20);
        $offset = ($page - 1) * $limit;
        
        $whereConditions = [];
        $params = [];
        
        if (!empty($search)) {
            $whereConditions[] = "(CONCAT(p.first_name, ' ', p.last_name) LIKE ? OR p.matric_number LIKE ? OR a.appointment_id LIKE ?)";
            $searchTerm = "%{$search}%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        if (!empty($date)) {
            $whereConditions[] = "a.appointment_date = ?";
            $params[] = $date;
        }
        
        if (!empty($status)) {
            $whereConditions[] = "a.status = ?";
            $params[] = $status;
        }
        
        if (!empty($doctor)) {
            $whereConditions[] = "a.doctor_id = ?";
            $params[] = $doctor;
        }
        
        $whereClause = '';
        if (!empty($whereConditions)) {
            $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);
        }
        
        // Get total count
        $countSql = "SELECT COUNT(*) as total 
                     FROM appointments a 
                     LEFT JOIN patients p ON a.patient_id = p.id 
                     LEFT JOIN users u ON a.doctor_id = u.id 
                     {$whereClause}";
        
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $total = $countStmt->fetch()['total'];
        
        // Get appointments with comprehensive data
        $sql = "SELECT a.appointment_id,
                       a.id as db_id,
                       CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                       p.patient_id as patient_code,
                       p.matric_number,
                       p.phone as patient_phone,
                       p.email as patient_email,
                       a.appointment_date,
                       a.appointment_time,
                       a.type,
                       CONCAT(u.first_name, ' ', u.last_name) as doctor_name,
                       u.id as doctor_id,
                       a.status,
                       a.notes,
                       CONCAT(creator.first_name, ' ', creator.last_name) as created_by_name,
                       a.created_at,
                       a.updated_at
                FROM appointments a
                LEFT JOIN patients p ON a.patient_id = p.id
                LEFT JOIN users u ON a.doctor_id = u.id
                LEFT JOIN users creator ON a.created_by = creator.id
                {$whereClause}
                ORDER BY a.appointment_date DESC, a.appointment_time ASC
                LIMIT {$limit} OFFSET {$offset}";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get today's appointments count
        $todayCount = 0;
        if (empty($date)) {
            $todaySql = "SELECT COUNT(*) as count FROM appointments WHERE appointment_date = CURDATE()";
            $todayStmt = $db->prepare($todaySql);
            $todayStmt->execute();
            $todayCount = $todayStmt->fetch()['count'];
        }
        
        // Get status summary
        $statusSql = "SELECT status, COUNT(*) as count FROM appointments GROUP BY status";
        $statusStmt = $db->prepare($statusSql);
        $statusStmt->execute();
        $statusSummary = $statusStmt->fetchAll(PDO::FETCH_ASSOC);
        
        sendResponse([
            'appointments' => $appointments,
            'today_count' => $todayCount,
            'status_summary' => $statusSummary,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'total_pages' => ceil($total / $limit)
            ]
        ], 200, 'Appointments retrieved successfully');
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Add new appointment with comprehensive validation
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            sendError('Invalid JSON input', 400);
        }
        
        // Comprehensive validation rules
        $validation_rules = [
            'patient_id' => ['required' => true],
            'appointment_date' => ['required' => true, 'type' => 'date'],
            'appointment_time' => ['required' => true],
            'type' => ['required' => true],
            'doctor_id' => ['required' => false, 'type' => 'numeric'] // Optional for general appointments
        ];
        
        $errors = validateInput($input, $validation_rules);
        if (!empty($errors)) {
            sendError('Validation failed', 422, $errors);
        }
        
        // Validate appointment type
        $allowedTypes = ['General Consultation', 'Follow-up', 'Emergency', 'Check-up', 'Routine Check', 'Specialist Consultation'];
        if (!in_array($input['type'], $allowedTypes)) {
            sendError('Invalid appointment type', 400);
        }
        
        // Validate appointment time format (HH:MM)
        if (!preg_match('/^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/', $input['appointment_time'])) {
            sendError('Invalid time format. Use HH:MM format', 400);
        }
        
        // Validate appointment date is not in the past
        $appointmentDateTime = $input['appointment_date'] . ' ' . $input['appointment_time'];
        if (strtotime($appointmentDateTime) <= time()) {
            sendError('Appointment date and time must be in the future', 400);
        }
        
        // Check if patient exists (support both patient_id and database id)
        $patientSql = "SELECT id, patient_id, CONCAT(first_name, ' ', last_name) as name FROM patients WHERE patient_id = ? OR id = ?";
        $patientStmt = $db->prepare($patientSql);
        $patientStmt->execute([$input['patient_id'], $input['patient_id']]);
        
        if ($patientStmt->rowCount() === 0) {
            sendError('Patient not found', 404);
        }
        
        $patientData = $patientStmt->fetch(PDO::FETCH_ASSOC);
        $patientDbId = $patientData['id'];
        
        // Check if doctor exists (if provided)
        if (!empty($input['doctor_id'])) {
            $doctorSql = "SELECT id, CONCAT(first_name, ' ', last_name) as name FROM users WHERE id = ? AND role = 'doctor' AND is_active = 1";
            $doctorStmt = $db->prepare($doctorSql);
            $doctorStmt->execute([$input['doctor_id']]);
            
            if ($doctorStmt->rowCount() === 0) {
                sendError('Doctor not found or inactive', 404);
            }
            
            // Check for doctor appointment conflicts
            $conflictSql = "SELECT id FROM appointments 
                            WHERE appointment_date = ? 
                            AND appointment_time = ? 
                            AND doctor_id = ? 
                            AND status IN ('Scheduled', 'Confirmed')";
            
            $conflictStmt = $db->prepare($conflictSql);
            $conflictStmt->execute([$input['appointment_date'], $input['appointment_time'], $input['doctor_id']]);
            
            if ($conflictStmt->rowCount() > 0) {
                sendError('Doctor already has an appointment at this time', 409);
            }
        }
        
        // Check if patient already has appointment at same time
        $patientConflictSql = "SELECT id FROM appointments 
                               WHERE appointment_date = ? 
                               AND appointment_time = ? 
                               AND patient_id = ? 
                               AND status IN ('Scheduled', 'Confirmed')";
        
        $patientConflictStmt = $db->prepare($patientConflictSql);
        $patientConflictStmt->execute([$input['appointment_date'], $input['appointment_time'], $patientDbId]);
        
        if ($patientConflictStmt->rowCount() > 0) {
            sendError('Patient already has an appointment at this time', 409);
        }
        
        // Generate appointment ID
        $appointmentId = generateId('A', 'appointments', $db);
        
        $sql = "INSERT INTO appointments (
                    appointment_id, patient_id, doctor_id, appointment_date, 
                    appointment_time, type, status, notes, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, 'Scheduled', ?, ?)";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $appointmentId,
            $patientDbId,
            $input['doctor_id'] ?? null,
            $input['appointment_date'],
            $input['appointment_time'],
            $input['type'],
            sanitizeInput($input['notes'] ?? ''),
            $user['user_id']
        ]);
        
        $newAppointmentDbId = $db->lastInsertId();
        
        // Log activity with comprehensive data
        logActivity($db, $user['user_id'], 'Added appointment', 'appointments', $newAppointmentDbId, null, [
            'appointment_id' => $appointmentId,
            'patient_name' => $patientData['name'],
            'patient_code' => $patientData['patient_id'],
            'date' => $input['appointment_date'],
            'time' => $input['appointment_time'],
            'type' => $input['type']
        ]);
        
        sendResponse([
            'appointment_id' => $appointmentId,
            'database_id' => $newAppointmentDbId,
            'patient_name' => $patientData['name']
        ], 201, 'Appointment scheduled successfully');
    }
    
} catch (PDOException $e) {
    error_log('Appointments database error: ' . $e->getMessage());
    sendError('Database error occurred', 500);
} catch (Exception $e) {
    error_log('Appointments error: ' . $e->getMessage());
    sendError('Internal server error: ' . $e->getMessage(), 500);
}
?>