// api/inventory/stock-movements.php
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

$user = requireAuth();

if (!isset($_GET['drug_id'])) {
    sendError('Drug ID is required', 400);
}

$drugId = sanitizeInput($_GET['drug_id']);
$page = (int)($_GET['page'] ?? 1);
$limit = (int)($_GET['limit'] ?? 20);
$offset = ($page - 1) * $limit;

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get drug info
    $drugSql = "SELECT * FROM drug_inventory WHERE drug_id = ? OR id = ?";
    $drugStmt = $db->prepare($drugSql);
    $drugStmt->execute([$drugId, $drugId]);
    
    if ($drugStmt->rowCount() === 0) {
        sendError('Drug not found', 404);
    }
    
    $drugData = $drugStmt->fetch();
    
    // Get total count of movements
    $countSql = "SELECT COUNT(*) as total FROM stock_movements WHERE drug_id = ?";
    $countStmt = $db->prepare($countSql);
    $countStmt->execute([$drugData['id']]);
    $total = $countStmt->fetch()['total'];
    
    // Get stock movements with pagination
    $sql = "SELECT sm.*, 
                   CONCAT(u.first_name, ' ', u.last_name) as user_name
            FROM stock_movements sm
            LEFT JOIN users u ON sm.user_id = u.id
            WHERE sm.drug_id = ?
            ORDER BY sm.created_at DESC
            LIMIT {$limit} OFFSET {$offset}";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([$drugData['id']]);
    $movements = $stmt->fetchAll();
    
    sendResponse([
        'drug' => [
            'id' => $drugData['drug_id'],
            'name' => $drugData['name'],
            'current_stock' => $drugData['current_stock']
        ],
        'movements' => $movements,
        'pagination' => [
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => ceil($total / $limit)
        ]
    ]);
    
} catch (Exception $e) {
    error_log('Stock movements error: ' . $e->getMessage());
    sendError('Internal server error', 500);
}
?>