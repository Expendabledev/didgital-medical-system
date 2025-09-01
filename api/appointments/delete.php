
// api/appointments/delete.php
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    sendError('Method not allowed', 405);
}

// Only admin and doctors can delete appointments
$user = requireRole(['admin', 'doctor']);

if (!isset($_GET['id'])) {
    sendError('Appointment ID is required', 400);
}

$appointmentId = sanitizeInput($_GET['id']);

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get appointment data before deletion
    $sql = "SELECT * FROM appointments WHERE appointment_id = ? OR id = ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$appointmentId, $appointmentId]);
    
    if ($stmt->rowCount() === 0) {
        sendError('Appointment not found', 404);
    }
    
    $appointmentData = $stmt->fetch();
    
    // Don't allow deletion of completed appointments
    if ($appointmentData['status'] === 'Completed') {
        sendError('Cannot delete completed appointments', 400);
    }
    
    $deleteSql = "DELETE FROM appointments WHERE id = ?";
    $deleteStmt = $db->prepare($deleteSql);
    $deleteStmt->execute([$appointmentData['id']]);
    
    logActivity($db, $user['user_id'], 'Appointment deleted', 'appointments', $appointmentData['id'], $appointmentData);
    
    sendResponse(null, 200, 'Appointment deleted successfully');
    
} catch (Exception $e) {
    error_log('Appointment deletion error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}
?>