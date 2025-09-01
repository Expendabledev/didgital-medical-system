<?php
// api/inventory/index.php - Enhanced Combined Version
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
        error_log('Using demo user for inventory endpoint');
    }
    
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get inventory with advanced filtering, search, and pagination
        $search = $_GET['search'] ?? '';
        $category = $_GET['category'] ?? '';
        $status = $_GET['status'] ?? '';
        $lowStock = isset($_GET['low_stock']) && $_GET['low_stock'] === 'true';
        $page = (int)($_GET['page'] ?? 1);
        $limit = (int)($_GET['limit'] ?? 20);
        $offset = ($page - 1) * $limit;
        
        $whereConditions = ['di.status != "Discontinued"'];
        $params = [];
        
        if (!empty($search)) {
            $whereConditions[] = "(di.name LIKE ? OR di.generic_name LIKE ? OR di.supplier LIKE ? OR di.drug_id LIKE ?)";
            $searchTerm = "%{$search}%";
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
        }
        
        if (!empty($category)) {
            $whereConditions[] = "di.category = ?";
            $params[] = $category;
        }
        
        if (!empty($status)) {
            $whereConditions[] = "di.status = ?";
            $params[] = $status;
        }
        
        if ($lowStock) {
            $whereConditions[] = "di.current_stock <= di.min_stock_level";
        }
        
        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);
        
        // Get total count
        $countSql = "SELECT COUNT(*) as total FROM drug_inventory di {$whereClause}";
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $total = $countStmt->fetch()['total'];
        
        // Get inventory with comprehensive data and status calculations
        $sql = "SELECT di.drug_id,
                       di.id as db_id,
                       di.name,
                       di.generic_name,
                       di.category,
                       di.dosage,
                       di.unit,
                       di.current_stock,
                       di.min_stock_level,
                       di.max_stock_level,
                       di.unit_price,
                       di.supplier,
                       di.batch_number,
                       di.manufacturing_date,
                       di.expiry_date,
                       di.location,
                       di.description,
                       di.status,
                       di.created_at,
                       di.updated_at,
                       CASE 
                           WHEN di.current_stock = 0 THEN 'Out of Stock'
                           WHEN di.current_stock <= di.min_stock_level THEN 'Low Stock'
                           WHEN di.current_stock >= di.max_stock_level THEN 'Overstock'
                           ELSE 'In Stock'
                       END as stock_status,
                       CASE 
                           WHEN di.expiry_date < CURDATE() THEN 'Expired'
                           WHEN di.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'Expiring Soon'
                           WHEN di.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY) THEN 'Expires Soon'
                           ELSE 'Good'
                       END as expiry_status,
                       DATEDIFF(di.expiry_date, CURDATE()) as days_to_expiry,
                       (SELECT SUM(sm.quantity) FROM stock_movements sm WHERE sm.drug_id = di.id AND sm.movement_type = 'IN') as total_received,
                       (SELECT SUM(sm.quantity) FROM stock_movements sm WHERE sm.drug_id = di.id AND sm.movement_type = 'OUT') as total_dispensed
                FROM drug_inventory di
                {$whereClause}
                ORDER BY 
                    CASE WHEN di.current_stock = 0 THEN 0
                         WHEN di.current_stock <= di.min_stock_level THEN 1
                         WHEN di.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 2
                         ELSE 3 END,
                    di.name ASC
                LIMIT {$limit} OFFSET {$offset}";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $inventory = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get comprehensive summary statistics
        $statsSql = "SELECT 
                        COUNT(*) as total_items,
                        SUM(CASE WHEN di.status = 'Active' THEN 1 ELSE 0 END) as active_items,
                        SUM(CASE WHEN di.current_stock = 0 THEN 1 ELSE 0 END) as out_of_stock_count,
                        SUM(CASE WHEN di.current_stock <= di.min_stock_level AND di.current_stock > 0 THEN 1 ELSE 0 END) as low_stock_count,
                        SUM(CASE WHEN di.current_stock >= di.max_stock_level THEN 1 ELSE 0 END) as overstock_count,
                        SUM(CASE WHEN di.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND di.expiry_date >= CURDATE() THEN 1 ELSE 0 END) as expiring_soon_count,
                        SUM(CASE WHEN di.expiry_date < CURDATE() THEN 1 ELSE 0 END) as expired_count,
                        SUM(di.current_stock * COALESCE(di.unit_price, 0)) as total_inventory_value
                     FROM drug_inventory di 
                     WHERE di.status != 'Discontinued'";
        
        $statsStmt = $db->prepare($statsSql);
        $statsStmt->execute();
        $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
        
        // Get categories
        $categorySql = "SELECT DISTINCT category FROM drug_inventory WHERE status != 'Discontinued' ORDER BY category";
        $categoryStmt = $db->prepare($categorySql);
        $categoryStmt->execute();
        $categories = $categoryStmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Get suppliers
        $supplierSql = "SELECT DISTINCT supplier FROM drug_inventory WHERE status != 'Discontinued' AND supplier IS NOT NULL ORDER BY supplier";
        $supplierStmt = $db->prepare($supplierSql);
        $supplierStmt->execute();
        $suppliers = $supplierStmt->fetchAll(PDO::FETCH_COLUMN);
        
        sendResponse([
            'inventory' => $inventory,
            'statistics' => $stats,
            'categories' => $categories,
            'suppliers' => $suppliers,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'total_pages' => ceil($total / $limit)
            ]
        ], 200, 'Inventory retrieved successfully');
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Only allow admin and doctors to add new drugs (with demo fallback)
        if (isset($user['role']) && !in_array($user['role'], ['admin', 'doctor'])) {
            sendError('Insufficient permissions. Only admin and doctors can add inventory items', 403);
        }
        
        // Add new drug with comprehensive validation
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            sendError('Invalid JSON input', 400);
        }
        
        // Comprehensive validation rules
        $validation_rules = [
            'name' => ['required' => true, 'min_length' => 2, 'max_length' => 100],
            'category' => ['required' => true, 'max_length' => 50],
            'current_stock' => ['required' => true, 'type' => 'numeric'],
            'min_stock_level' => ['required' => true, 'type' => 'numeric'],
            'unit' => ['required' => true, 'max_length' => 20],
            'expiry_date' => ['required' => true, 'type' => 'date'],
            'supplier' => ['required' => true, 'max_length' => 100]
        ];
        
        $errors = validateInput($input, $validation_rules);
        if (!empty($errors)) {
            sendError('Validation failed', 422, $errors);
        }
        
        // Additional business validation
        if ($input['current_stock'] < 0) {
            sendError('Current stock cannot be negative', 400);
        }
        
        if ($input['min_stock_level'] < 0) {
            sendError('Minimum stock level cannot be negative', 400);
        }
        
        if (isset($input['max_stock_level']) && $input['max_stock_level'] < $input['min_stock_level']) {
            sendError('Maximum stock level cannot be less than minimum stock level', 400);
        }
        
        if (isset($input['unit_price']) && $input['unit_price'] < 0) {
            sendError('Unit price cannot be negative', 400);
        }
        
        // Validate expiry date is not in the past
        if (strtotime($input['expiry_date']) <= time()) {
            sendError('Expiry date cannot be in the past', 400);
        }
        
        // Check if drug with same name already exists
        $checkSql = "SELECT id FROM drug_inventory WHERE name = ? AND status != 'Discontinued'";
        $checkStmt = $db->prepare($checkSql);
        $checkStmt->execute([$input['name']]);
        
        if ($checkStmt->rowCount() > 0) {
            sendError('Drug with this name already exists in inventory', 409);
        }
        
        // Generate drug ID
        $drugId = generateId('D', 'drug_inventory', $db);
        
        $sql = "INSERT INTO drug_inventory (
                    drug_id, name, generic_name, category, dosage, unit, 
                    current_stock, min_stock_level, max_stock_level, 
                    unit_price, supplier, batch_number, manufacturing_date, 
                    expiry_date, location, description, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $drugId,
            sanitizeInput($input['name']),
            sanitizeInput($input['generic_name'] ?? null),
            sanitizeInput($input['category']),
            sanitizeInput($input['dosage'] ?? null),
            sanitizeInput($input['unit']),
            $input['current_stock'],
            $input['min_stock_level'],
            $input['max_stock_level'] ?? ($input['min_stock_level'] * 10), // Default max stock
            $input['unit_price'] ?? null,
            sanitizeInput($input['supplier']),
            sanitizeInput($input['batch_number'] ?? null),
            $input['manufacturing_date'] ?? null,
            $input['expiry_date'],
            sanitizeInput($input['location'] ?? null),
            sanitizeInput($input['description'] ?? '')
        ]);
        
        $newDrugDbId = $db->lastInsertId();
        
        // Log initial stock movement
        $movementSql = "INSERT INTO stock_movements (
                            drug_id, movement_type, quantity, previous_stock, 
                            new_stock, reason, user_id, notes
                        ) VALUES (?, 'IN', ?, 0, ?, 'Initial stock', ?, ?)";
        
        $movementStmt = $db->prepare($movementSql);
        $movementStmt->execute([
            $newDrugDbId,
            $input['current_stock'],
            $input['current_stock'],
            $user['user_id'],
            'Initial inventory setup for ' . $input['name']
        ]);
        
        // Log activity with comprehensive data
        logActivity($db, $user['user_id'], 'Added drug to inventory', 'drug_inventory', $newDrugDbId, null, [
            'drug_id' => $drugId,
            'name' => $input['name'],
            'category' => $input['category'],
            'initial_stock' => $input['current_stock'],
            'supplier' => $input['supplier'],
            'expiry_date' => $input['expiry_date']
        ]);
        
        sendResponse([
            'drug_id' => $drugId,
            'database_id' => $newDrugDbId,
            'name' => $input['name'],
            'initial_stock' => $input['current_stock']
        ], 201, 'Drug added to inventory successfully');
    }
    
} catch (PDOException $e) {
    error_log('Inventory database error: ' . $e->getMessage());
    sendError('Database error occurred', 500);
} catch (Exception $e) {
    error_log('Inventory error: ' . $e->getMessage());
    sendError('Internal server error: ' . $e->getMessage(), 500);
}
?>