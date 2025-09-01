
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    sendError('Method not allowed', 405);
}

$user = requireAuth();

if (!isset($_GET['id'])) {
    sendError('Appointment ID is required', 400);
}

$appointmentId = sanitizeInput($_GET['id']);
$input = json_decode(file_get_contents('php://input'), true);

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get current appointment data
    $currentSql = "SELECT * FROM appointments WHERE appointment_id = ? OR id = ?";
    $currentStmt = $db->prepare($currentSql);
    $currentStmt->execute([$appointmentId, $appointmentId]);
    
    if ($currentStmt->rowCount() === 0) {
        sendError('Appointment not found', 404);
    }
    
    $currentData = $currentStmt->fetch();
    
    // Update status
    if (isset($input['status'])) {
        $allowedStatuses = ['Scheduled', 'Confirmed', 'Completed', 'Cancelled', 'No Show'];
        if (!in_array($input['status'], $allowedStatuses)) {
            sendError('Invalid appointment status', 400);
        }
        
        $statusSql = "UPDATE appointments SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
        $statusStmt = $db->prepare($statusSql);
        $statusStmt->execute([$input['status'], $currentData['id']]);
        
        logActivity($db, $user['user_id'], 'Appointment status updated', 'appointments', $currentData['id'], 
                   ['status' => $currentData['status']], ['status' => $input['status']]);
        
        sendResponse(null, 200, 'Appointment status updated successfully');
    }
    
    // Update appointment details
    if (isset($input['appointment_date']) || isset($input['appointment_time']) || isset($input['notes'])) {
        $updateFields = [];
        $updateParams = [];
        
        if (isset($input['appointment_date'])) {
            if (!DateTime::createFromFormat('Y-m-d', $input['appointment_date'])) {
                sendError('Invalid date format (YYYY-MM-DD)', 400);
            }
            $updateFields[] = 'appointment_date = ?';
            $updateParams[] = $input['appointment_date'];
        }
        
        if (isset($input['appointment_time'])) {
            if (!preg_match('/^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/', $input['appointment_time'])) {
                sendError('Invalid time format. Use HH:MM format', 400);
            }
            $updateFields[] = 'appointment_time = ?';
            $updateParams[] = $input['appointment_time'];
        }
        
        if (isset($input['notes'])) {
            $updateFields[] = 'notes = ?';
            $updateParams[] = sanitizeInput($input['notes']);
        }
        
        $updateFields[] = 'updated_at = CURRENT_TIMESTAMP';
        $updateParams[] = $currentData['id'];
        
        if (!empty($updateFields)) {
            $sql = "UPDATE appointments SET " . implode(', ', $updateFields) . " WHERE id = ?";
            $stmt = $db->prepare($sql);
            $stmt->execute($updateParams);
            
            logActivity($db, $user['user_id'], 'Appointment updated', 'appointments', $currentData['id'], $currentData, $input);
            
            sendResponse(null, 200, 'Appointment updated successfully');
        }
    }
    
} catch (Exception $e) {
    error_log('Appointment update error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}
?>