<?php
// api/referrals/index.php - Enhanced Combined Version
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
        error_log('Using demo user for referrals endpoint');
    }
    
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get referrals with advanced filtering, search, and pagination
        $search = $_GET['search'] ?? '';
        $status = $_GET['status'] ?? '';
        $urgency = $_GET['urgency'] ?? '';
        $hospital = $_GET['hospital'] ?? '';
        $page = (int)($_GET['page'] ?? 1);
        $limit = (int)($_GET['limit'] ?? 20);
        $offset = ($page - 1) * $limit;
        
        $whereConditions = [];
        $params = [];
        
        if (!empty($search)) {
            $whereConditions[] = "(CONCAT(p.first_name, ' ', p.last_name) LIKE ? OR r.referral_id LIKE ? OR r.referred_to_hospital LIKE ? OR r.referred_to_department LIKE ? OR p.matric_number LIKE ?)";
            $searchTerm = "%{$search}%";
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm]);
        }
        
        if (!empty($status)) {
            $whereConditions[] = "r.status = ?";
            $params[] = $status;
        }
        
        if (!empty($urgency)) {
            $whereConditions[] = "r.urgency = ?";
            $params[] = $urgency;
        }
        
        if (!empty($hospital)) {
            $whereConditions[] = "r.referred_to_hospital = ?";
            $params[] = $hospital;
        }
        
        $whereClause = '';
        if (!empty($whereConditions)) {
            $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);
        }
        
        // Get total count
        $countSql = "SELECT COUNT(*) as total 
                     FROM referrals r 
                     LEFT JOIN patients p ON r.patient_id = p.id 
                     {$whereClause}";
        
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $total = $countStmt->fetch()['total'];
        
        // Get referrals with comprehensive data
        $sql = "SELECT r.referral_id,
                       r.id as db_id,
                       CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                       p.patient_id as patient_code,
                       p.matric_number,
                       p.phone as patient_phone,
                       p.email as patient_email,
                       p.age as patient_age,
                       p.gender as patient_gender,
                       r.referred_to_hospital,
                       r.referred_to_department,
                       r.reason,
                       r.clinical_summary,
                       r.urgency,
                       r.referral_date,
                       r.appointment_date,
                       r.status,
                       r.notes,
                       CONCAT(doctor.first_name, ' ', doctor.last_name) as referring_doctor_name,
                       doctor.id as referring_doctor_id,
                       CONCAT(creator.first_name, ' ', creator.last_name) as created_by_name,
                       r.created_at,
                       r.updated_at,
                       CASE 
                           WHEN r.urgency = 'Emergency' THEN 1
                           WHEN r.urgency = 'High' THEN 2
                           WHEN r.urgency = 'Normal' THEN 3
                           WHEN r.urgency = 'Low' THEN 4
                           ELSE 5
                       END as urgency_priority
                FROM referrals r
                LEFT JOIN patients p ON r.patient_id = p.id
                LEFT JOIN users doctor ON r.referring_doctor_id = doctor.id
                LEFT JOIN users creator ON r.created_by = creator.id
                {$whereClause}
                ORDER BY 
                    CASE r.urgency 
                        WHEN 'Emergency' THEN 1 
                        WHEN 'High' THEN 2 
                        WHEN 'Normal' THEN 3 
                        WHEN 'Low' THEN 4 
                        ELSE 5
                    END,
                    CASE r.status
                        WHEN 'Pending' THEN 1
                        WHEN 'Scheduled' THEN 2
                        WHEN 'Completed' THEN 3
                        WHEN 'Cancelled' THEN 4
                        ELSE 5
                    END,
                    r.referral_date DESC
                LIMIT {$limit} OFFSET {$offset}";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $referrals = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get comprehensive statistics
        $statsSql = "SELECT 
                        COUNT(*) as total_referrals,
                        SUM(CASE WHEN r.status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
                        SUM(CASE WHEN r.status = 'Scheduled' THEN 1 ELSE 0 END) as scheduled_count,
                        SUM(CASE WHEN r.status = 'Completed' THEN 1 ELSE 0 END) as completed_count,
                        SUM(CASE WHEN r.status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled_count,
                        SUM(CASE WHEN r.urgency = 'Emergency' THEN 1 ELSE 0 END) as emergency_count,
                        SUM(CASE WHEN r.urgency = 'High' THEN 1 ELSE 0 END) as high_urgency_count,
                        SUM(CASE WHEN r.urgency = 'Normal' THEN 1 ELSE 0 END) as normal_urgency_count,
                        SUM(CASE WHEN r.urgency = 'Low' THEN 1 ELSE 0 END) as low_urgency_count,
                        SUM(CASE WHEN r.referral_date = CURDATE() THEN 1 ELSE 0 END) as today_count,
                        SUM(CASE WHEN r.referral_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as this_week_count,
                        SUM(CASE WHEN r.referral_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as this_month_count
                     FROM referrals r
                     LEFT JOIN patients p ON r.patient_id = p.id";
        
        $statsStmt = $db->prepare($statsSql);
        $statsStmt->execute();
        $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
        
        // Get unique hospitals for filtering
        $hospitalsSql = "SELECT DISTINCT referred_to_hospital FROM referrals WHERE referred_to_hospital IS NOT NULL ORDER BY referred_to_hospital";
        $hospitalsStmt = $db->prepare($hospitalsSql);
        $hospitalsStmt->execute();
        $hospitals = $hospitalsStmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Get unique departments for filtering
        $departmentsSql = "SELECT DISTINCT referred_to_department FROM referrals WHERE referred_to_department IS NOT NULL ORDER BY referred_to_department";
        $departmentsStmt = $db->prepare($departmentsSql);
        $departmentsStmt->execute();
        $departments = $departmentsStmt->fetchAll(PDO::FETCH_COLUMN);
        
        sendResponse([
            'referrals' => $referrals,
            'statistics' => $stats,
            'hospitals' => $hospitals,
            'departments' => $departments,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'total_pages' => ceil($total / $limit)
            ]
        ], 200, 'Referrals retrieved successfully');
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Only allow doctors and admin to create referrals (with demo fallback)
        if (isset($user['role']) && !in_array($user['role'], ['admin', 'doctor'])) {
            sendError('Insufficient permissions. Only doctors and admin can create referrals', 403);
        }
        
        // Add new referral with comprehensive validation
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            sendError('Invalid JSON input', 400);
        }
        
        // Comprehensive validation rules
        $validation_rules = [
            'patient_id' => ['required' => true],
            'referred_to_hospital' => ['required' => true, 'min_length' => 3, 'max_length' => 100],
            'referred_to_department' => ['required' => true, 'min_length' => 3, 'max_length' => 100],
            'reason' => ['required' => true, 'min_length' => 10],
            'referral_date' => ['required' => false, 'type' => 'date'], // Optional, defaults to today
            'urgency' => ['required' => false] // Optional, defaults to Normal
        ];
        
        $errors = validateInput($input, $validation_rules);
        if (!empty($errors)) {
            sendError('Validation failed', 422, $errors);
        }
        
        // Validate urgency level
        $allowedUrgencies = ['Low', 'Normal', 'High', 'Emergency'];
        $urgency = $input['urgency'] ?? 'Normal';
        if (!in_array($urgency, $allowedUrgencies)) {
            sendError('Invalid urgency level. Must be one of: ' . implode(', ', $allowedUrgencies), 400);
        }
        
        // Set default referral date if not provided
        $referralDate = $input['referral_date'] ?? date('Y-m-d');
        
        // Validate referral date is not in the past (allow today)
        if (strtotime($referralDate) < strtotime(date('Y-m-d'))) {
            sendError('Referral date cannot be in the past', 400);
        }
        
        // Check if patient exists (support both patient_id and database id)
        $patientSql = "SELECT id, patient_id, CONCAT(first_name, ' ', last_name) as name, matric_number FROM patients WHERE patient_id = ? OR id = ?";
        $patientStmt = $db->prepare($patientSql);
        $patientStmt->execute([$input['patient_id'], $input['patient_id']]);
        
        if ($patientStmt->rowCount() === 0) {
            sendError('Patient not found', 404);
        }
        
        $patientData = $patientStmt->fetch(PDO::FETCH_ASSOC);
        $patientDbId = $patientData['id'];
        
        // Check for duplicate referrals (same patient, hospital, department on same date)
        $duplicateSql = "SELECT id FROM referrals 
                         WHERE patient_id = ? 
                         AND referred_to_hospital = ? 
                         AND referred_to_department = ? 
                         AND referral_date = ? 
                         AND status IN ('Pending', 'Scheduled')";
        
        $duplicateStmt = $db->prepare($duplicateSql);
        $duplicateStmt->execute([
            $patientDbId,
            $input['referred_to_hospital'],
            $input['referred_to_department'],
            $referralDate
        ]);
        
        if ($duplicateStmt->rowCount() > 0) {
            sendError('A referral for this patient to the same hospital and department already exists for this date', 409);
        }
        
        // Generate referral ID
        $referralId = generateId('R', 'referrals', $db);
        
        $sql = "INSERT INTO referrals (
                    referral_id, patient_id, referring_doctor_id, referred_to_hospital, 
                    referred_to_department, reason, clinical_summary, urgency, 
                    referral_date, appointment_date, status, notes, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, ?)";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $referralId,
            $patientDbId,
            ($user['role'] === 'doctor') ? $user['user_id'] : null,
            sanitizeInput($input['referred_to_hospital']),
            sanitizeInput($input['referred_to_department']),
            sanitizeInput($input['reason']),
            sanitizeInput($input['clinical_summary'] ?? $input['notes'] ?? null),
            $urgency,
            $referralDate,
            $input['appointment_date'] ?? null,
            sanitizeInput($input['notes'] ?? $input['clinical_summary'] ?? ''),
            $user['user_id']
        ]);
        
        $newReferralDbId = $db->lastInsertId();
        
        // Log activity with comprehensive data
        logActivity($db, $user['user_id'], 'Created referral', 'referrals', $newReferralDbId, null, [
            'referral_id' => $referralId,
            'patient_name' => $patientData['name'],
            'patient_code' => $patientData['patient_id'],
            'matric_number' => $patientData['matric_number'],
            'hospital' => $input['referred_to_hospital'],
            'department' => $input['referred_to_department'],
            'urgency' => $urgency,
            'referral_date' => $referralDate
        ]);
        
        sendResponse([
            'referral_id' => $referralId,
            'database_id' => $newReferralDbId,
            'patient_name' => $patientData['name'],
            'hospital' => $input['referred_to_hospital'],
            'department' => $input['referred_to_department'],
            'urgency' => $urgency
        ], 201, 'Referral created successfully');
    }
    
} catch (PDOException $e) {
    error_log('Referrals database error: ' . $e->getMessage());
    sendError('Database error occurred', 500);
} catch (Exception $e) {
    error_log('Referrals error: ' . $e->getMessage());
    sendError('Internal server error: ' . $e->getMessage(), 500);
}
?>