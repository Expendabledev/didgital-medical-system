
// api/appointments/available-slots.php
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = requireAuth();

if (!isset($_GET['doctor_id']) || !isset($_GET['date'])) {
    sendError('Doctor ID and date are required', 400);
}

$doctorId = (int)$_GET['doctor_id'];
$date = sanitizeInput($_GET['date']);

if (!DateTime::createFromFormat('Y-m-d', $date)) {
    sendError('Invalid date format (YYYY-MM-DD)', 400);
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Check if doctor exists
    $doctorSql = "SELECT id, first_name, last_name FROM users WHERE id = ? AND role = 'doctor' AND is_active = 1";
    $doctorStmt = $db->prepare($doctorSql);
    $doctorStmt->execute([$doctorId]);
    
    if ($doctorStmt->rowCount() === 0) {
        sendError('Doctor not found', 404);
    }
    
    // Get booked appointments for the date
    $bookedSql = "SELECT appointment_time FROM appointments 
                  WHERE doctor_id = ? AND appointment_date = ? 
                  AND status IN ('Scheduled', 'Confirmed')";
    
    $bookedStmt = $db->prepare($bookedSql);
    $bookedStmt->execute([$doctorId, $date]);
    $bookedSlots = $bookedStmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Generate available time slots (8:00 AM to 5:00 PM, 30-minute intervals)
    $availableSlots = [];
    $startTime = new DateTime('08:00');
    $endTime = new DateTime('17:00');
    
    while ($startTime < $endTime) {
        $timeSlot = $startTime->format('H:i');
        
        if (!in_array($timeSlot, $bookedSlots)) {
            $availableSlots[] = [
                'time' => $timeSlot,
                'formatted' => $startTime->format('g:i A')
            ];
        }
        
        $startTime->add(new DateInterval('PT30M'));
    }
    
    sendResponse([
        'date' => $date,
        'doctor_id' => $doctorId,
        'available_slots' => $availableSlots,
        'booked_count' => count($bookedSlots)
    ]);
    
} catch (Exception $e) {
    error_log('Available slots error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}
?>