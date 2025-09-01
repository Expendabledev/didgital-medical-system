
// api/referrals/update.php
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    sendError('Method not allowed', 405);
}

$user = requireAuth();

if (!isset($_GET['id'])) {
    sendError('Referral ID is required', 400);
}

$referralId = sanitizeInput($_GET['id']);
$input = json_decode(file_get_contents('php://input'), true);

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get current referral data
    $currentSql = "SELECT * FROM referrals WHERE referral_id = ? OR id = ?";
    $currentStmt = $db->prepare($currentSql);
    $currentStmt->execute([$referralId, $referralId]);
    
    if ($currentStmt->rowCount() === 0) {
        sendError('Referral not found', 404);
    }
    
    $currentData = $currentStmt->fetch();
    
    // Update status
    if (isset($input['status'])) {
        $allowedStatuses = ['Pending', 'Scheduled', 'Completed', 'Cancelled'];
        if (!in_array($input['status'], $allowedStatuses)) {
            sendError('Invalid referral status', 400);
        }
        
        $statusSql = "UPDATE referrals SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
        $statusStmt = $db->prepare($statusSql);
        $statusStmt->execute([$input['status'], $currentData['id']]);
        
        logActivity($db, $user['user_id'], 'Referral status updated', 'referrals', $currentData['id'], 
                   ['status' => $currentData['status']], ['status' => $input['status']]);
        
        sendResponse(null, 200, 'Referral status updated successfully');
    }
    
    // Update other referral details
    if (isset($input['appointment_date']) || isset($input['feedback'])) {
        $updateFields = [];
        $updateParams = [];
        
        if (isset($input['appointment_date'])) {
            if (!empty($input['appointment_date']) && !DateTime::createFromFormat('Y-m-d', $input['appointment_date'])) {
                sendError('Invalid date format (YYYY-MM-DD)', 400);
            }
            $updateFields[] = 'appointment_date = ?';
            $updateParams[] = $input['appointment_date'] ?: null;
        }
        
        if (isset($input['feedback'])) {
            $updateFields[] = 'feedback = ?';
            $updateParams[] = sanitizeInput($input['feedback']);
        }
        
        if (!empty($updateFields)) {
            $updateFields[] = 'updated_at = CURRENT_TIMESTAMP';
            $updateParams[] = $currentData['id'];
            
            $sql = "UPDATE referrals SET " . implode(', ', $updateFields) . " WHERE id = ?";
            $stmt = $db->prepare($sql);
            $stmt->execute($updateParams);
            
            logActivity($db, $user['user_id'], 'Referral updated', 'referrals', $currentData['id'], $currentData, $input);
            
            sendResponse(null, 200, 'Referral updated successfully');
        }
    }
    
} catch (Exception $e) {
    error_log('Referral update error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}
?>