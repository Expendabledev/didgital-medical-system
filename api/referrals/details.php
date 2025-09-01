// api/referrals/details.php
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = requireAuth();

if (!isset($_GET['id'])) {
    sendError('Referral ID is required', 400);
}

$referralId = sanitizeInput($_GET['id']);

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get referral details
    $sql = "SELECT r.*, 
                   CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                   p.matric_number,
                   p.phone as patient_phone,
                   p.email as patient_email,
                   p.age,
                   p.gender,
                   p.blood_type,
                   p.allergies,
                   CONCAT(doctor.first_name, ' ', doctor.last_name) as referring_doctor_name,
                   doctor.phone as doctor_phone,
                   CONCAT(creator.first_name, ' ', creator.last_name) as created_by_name
            FROM referrals r
            JOIN patients p ON r.patient_id = p.id
            LEFT JOIN users doctor ON r.referring_doctor_id = doctor.id
            LEFT JOIN users creator ON r.created_by = creator.id
            WHERE r.referral_id = ? OR r.id = ?";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([$referralId, $referralId]);
    
    if ($stmt->rowCount() === 0) {
        sendError('Referral not found', 404);
    }
    
    $referral = $stmt->fetch();
    
    // Get patient's recent medical history for context
    $historySql = "SELECT mh.*, 
                          CONCAT(u.first_name, ' ', u.last_name) as doctor_name
                   FROM medical_history mh
                   LEFT JOIN users u ON mh.doctor_id = u.id
                   WHERE mh.patient_id = ?
                   ORDER BY mh.visit_date DESC
                   LIMIT 5";
    
    $historyStmt = $db->prepare($historySql);
    $historyStmt->execute([$referral['patient_id']]);
    $medicalHistory = $historyStmt->fetchAll();
    
    sendResponse([
        'referral' => $referral,
        'medical_history' => $medicalHistory
    ]);
    
} catch (Exception $e) {
    error_log('Referral details error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}
?>