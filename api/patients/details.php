
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

$user = requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

if (!isset($_GET['id'])) {
    sendError('Patient ID is required', 400);
}

$patientId = sanitizeInput($_GET['id']);

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get patient details
    $sql = "SELECT p.*, 
                   CONCAT(p.first_name, ' ', p.last_name) as full_name,
                   TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE()) as calculated_age
            FROM patients p 
            WHERE p.patient_id = ? OR p.id = ?";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([$patientId, $patientId]);
    
    if ($stmt->rowCount() === 0) {
        sendError('Patient not found', 404);
    }
    
    $patient = $stmt->fetch();
    $dbPatientId = $patient['id'];
    
    // Get medical history
    $historySql = "SELECT mh.*, 
                          CONCAT(u.first_name, ' ', u.last_name) as doctor_name
                   FROM medical_history mh
                   LEFT JOIN users u ON mh.doctor_id = u.id
                   WHERE mh.patient_id = ?
                   ORDER BY mh.visit_date DESC
                   LIMIT 10";
    
    $historyStmt = $db->prepare($historySql);
    $historyStmt->execute([$dbPatientId]);
    $medicalHistory = $historyStmt->fetchAll();
    
    // Get upcoming appointments
    $appointmentsSql = "SELECT a.*, 
                               CONCAT(u.first_name, ' ', u.last_name) as doctor_name
                        FROM appointments a
                        LEFT JOIN users u ON a.doctor_id = u.id
                        WHERE a.patient_id = ? 
                        AND a.appointment_date >= CURDATE()
                        ORDER BY a.appointment_date ASC, a.appointment_time ASC
                        LIMIT 5";
    
    $appointmentsStmt = $db->prepare($appointmentsSql);
    $appointmentsStmt->execute([$dbPatientId]);
    $upcomingAppointments = $appointmentsStmt->fetchAll();
    
    // Get active prescriptions
    $prescriptionsSql = "SELECT p.*, 
                                CONCAT(u.first_name, ' ', u.last_name) as doctor_name
                         FROM prescriptions p
                         LEFT JOIN users u ON p.doctor_id = u.id
                         WHERE p.patient_id = ? 
                         AND p.status = 'Active'
                         ORDER BY p.prescription_date DESC
                         LIMIT 5";
    
    $prescriptionsStmt = $db->prepare($prescriptionsSql);
    $prescriptionsStmt->execute([$dbPatientId]);
    $activePrescriptions = $prescriptionsStmt->fetchAll();
    
    // Get pending referrals
    $referralsSql = "SELECT r.*, 
                            CONCAT(u.first_name, ' ', u.last_name) as referring_doctor_name
                     FROM referrals r
                     LEFT JOIN users u ON r.referring_doctor_id = u.id
                     WHERE r.patient_id = ? 
                     AND r.status IN ('Pending', 'Scheduled')
                     ORDER BY r.referral_date DESC";
    
    $referralsStmt = $db->prepare($referralsSql);
    $referralsStmt->execute([$dbPatientId]);
    $pendingReferrals = $referralsStmt->fetchAll();
    
    sendResponse([
        'patient' => $patient,
        'medical_history' => $medicalHistory,
        'upcoming_appointments' => $upcomingAppointments,
        'active_prescriptions' => $activePrescriptions,
        'pending_referrals' => $pendingReferrals
    ]);
    
} catch (Exception $e) {
    error_log('Patient details error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}
?>
