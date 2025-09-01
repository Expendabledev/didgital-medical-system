
// api/inventory/update-stock.php
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed', 405);
}

// Allow admin, doctors, and nurses to update stock
$user = requireRole(['admin', 'doctor', 'nurse']);

if (!isset($_GET['id'])) {
    sendError('Drug ID is required', 400);
}

$drugId = sanitizeInput($_GET['id']);
$input = json_decode(file_get_contents('php://input'), true);

$validation_rules = [
    'movement_type' => ['required' => true],
    'quantity' => ['required' => true, 'type' => 'numeric'],
    'reason' => ['required' => true, 'max_length' => 100]
];

$errors = validateInput($input, $validation_rules);
if (!empty($errors)) {
    sendError('Validation failed', 422, $errors);
}

$allowedMovementTypes = ['IN', 'OUT', 'ADJUSTMENT'];
if (!in_array($input['movement_type'], $allowedMovementTypes)) {
    sendError('Invalid movement type', 400);
}

if ($input['quantity'] <= 0) {
    sendError('Quantity must be greater than 0', 400);
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get current drug data
    $drugSql = "SELECT * FROM drug_inventory WHERE drug_id = ? OR id = ?";
    $drugStmt = $db->prepare($drugSql);
    $drugStmt->execute([$drugId, $drugId]);
    
    if ($drugStmt->rowCount() === 0) {
        sendError('Drug not found', 404);
    }
    
    $drugData = $drugStmt->fetch();
    $previousStock = $drugData['current_stock'];
    
    // Calculate new stock based on movement type
    $newStock = $previousStock;
    switch ($input['movement_type']) {
        case 'IN':
            $newStock = $previousStock + $input['quantity'];
            break;
        case 'OUT':
            $newStock = $previousStock - $input['quantity'];
            break;
        case 'ADJUSTMENT':
            // For adjustments, quantity represents the new total stock
            $newStock = $input['quantity'];
            $input['quantity'] = $newStock - $previousStock; // Calculate the difference
            break;
    }
    
    if ($newStock < 0) {
        sendError('Insufficient stock. Current stock: ' . $previousStock, 400);
    }
    
    // Start transaction
    $db->beginTransaction();
    
    try {
        // Update stock
        $updateSql = "UPDATE drug_inventory SET current_stock = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
        $updateStmt = $db->prepare($updateSql);
        $updateStmt->execute([$newStock, $drugData['id']]);
        
        // Log stock movement
        $movementSql = "INSERT INTO stock_movements (
                            drug_id, movement_type, quantity, previous_stock, 
                            new_stock, reason, reference_number, user_id
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        
        $movementStmt = $db->prepare($movementSql);
        $movementStmt->execute([
            $drugData['id'],
            $input['movement_type'],
            abs($input['quantity']),
            $previousStock,
            $newStock,
            sanitizeInput($input['reason']),
            $input['reference_number'] ?? null,
            $user['user_id']
        ]);
        
        $db->commit();
        
        logActivity($db, $user['user_id'], 'Stock updated', 'drug_inventory', $drugData['id'], 
                   ['current_stock' => $previousStock], ['current_stock' => $newStock]);
        
        sendResponse([
            'previous_stock' => $previousStock,
            'new_stock' => $newStock,
            'movement_type' => $input['movement_type'],
            'quantity' => abs($input['quantity'])
        ], 200, 'Stock updated successfully');
        
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
    
} catch (Exception $e) {
    error_log('Stock update error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}
?>