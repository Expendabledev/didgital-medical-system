<?php
// api/dashboard/index.php - Enhanced Combined Version
<?php
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

// Set headers for API responses
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, OPTIONS");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendError('Method not allowed', 405);
}

// Debug the request
debugApiRequest();

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Try to authenticate, but don't fail completely for demo
    $user = requireApiAuth();
    if (!$user) {
        error_log('Dashboard: No authentication found, using demo mode');
        $user = ['user_id' => 1, 'role' => 'admin']; // Demo user
    }
    
    // Initialize stats array
    $stats = [];
    
    // Get total patients
    $patientsSql = "SELECT COUNT(*) as total FROM patients WHERE status = 'Active'";
    $patientsStmt = $db->prepare($patientsSql);
    $patientsStmt->execute();
    $stats['total_patients'] = (int)$patientsStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get today's appointments
    $todayAppointmentsSql = "SELECT COUNT(*) as total FROM appointments WHERE appointment_date = CURDATE()";
    $todayAppointmentsStmt = $db->prepare($todayAppointmentsSql);
    $todayAppointmentsStmt->execute();
    $stats['today_appointments'] = (int)$todayAppointmentsStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get low stock items
    $lowStockSql = "SELECT COUNT(*) as total FROM drug_inventory WHERE current_stock <= min_stock_level AND status = 'Active'";
    $lowStockStmt = $db->prepare($lowStockSql);
    $lowStockStmt->execute();
    $stats['low_stock_items'] = (int)$lowStockStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get pending referrals
    $pendingReferralsSql = "SELECT COUNT(*) as total FROM referrals WHERE status = 'Pending'";
    $pendingReferralsStmt = $db->prepare($pendingReferralsSql);
    $pendingReferralsStmt->execute();
    $stats['pending_referrals'] = (int)$pendingReferralsStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get expired drugs count
    $expiredDrugsSql = "SELECT COUNT(*) as total FROM drug_inventory WHERE expiry_date < CURDATE() AND status = 'Active'";
    $expiredDrugsStmt = $db->prepare($expiredDrugsSql);
    $expiredDrugsStmt->execute();
    $stats['expired_drugs'] = (int)$expiredDrugsStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get drugs expiring in next 30 days
    $expiringSoonSql = "SELECT COUNT(*) as total FROM drug_inventory 
                        WHERE expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) 
                        AND status = 'Active'";
    $expiringSoonStmt = $db->prepare($expiringSoonSql);
    $expiringSoonStmt->execute();
    $stats['expiring_soon'] = (int)$expiringSoonStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get out of stock items
    $outOfStockSql = "SELECT COUNT(*) as total FROM drug_inventory WHERE current_stock = 0 AND status = 'Active'";
    $outOfStockStmt = $db->prepare($outOfStockSql);
    $outOfStockStmt->execute();
    $stats['out_of_stock'] = (int)$outOfStockStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get this month's new patients
    $thisMonthPatientsSql = "SELECT COUNT(*) as total FROM patients 
                             WHERE MONTH(created_at) = MONTH(CURDATE()) 
                             AND YEAR(created_at) = YEAR(CURDATE()) 
                             AND status = 'Active'";
    $thisMonthPatientsStmt = $db->prepare($thisMonthPatientsSql);
    $thisMonthPatientsStmt->execute();
    $stats['this_month_patients'] = (int)$thisMonthPatientsStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Get recent activities (last 10)
    $activitiesSql = "SELECT al.*, 
                             CONCAT(u.first_name, ' ', u.last_name) as user_name,
                             u.role as user_role
                      FROM audit_log al
                      LEFT JOIN users u ON al.user_id = u.id
                      ORDER BY al.created_at DESC
                      LIMIT 10";
    $activitiesStmt = $db->prepare($activitiesSql);
    $activitiesStmt->execute();
    $recentActivities = $activitiesStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get appointments for today with details
    $todayAppointmentsDetailSql = "SELECT a.appointment_id,
                                          a.appointment_time,
                                          a.type,
                                          a.status,
                                          CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                                          CONCAT(u.first_name, ' ', u.last_name) as doctor_name,
                                          p.patient_id as patient_number,
                                          p.phone as patient_phone,
                                          a.notes
                                   FROM appointments a
                                   LEFT JOIN patients p ON a.patient_id = p.id
                                   LEFT JOIN users u ON a.doctor_id = u.id
                                   WHERE a.appointment_date = CURDATE()
                                   ORDER BY a.appointment_time ASC
                                   LIMIT 10";
    $todayAppointmentsDetailStmt = $db->prepare($todayAppointmentsDetailSql);
    $todayAppointmentsDetailStmt->execute();
    $todayAppointmentsDetail = $todayAppointmentsDetailStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get low stock items with details
    $lowStockDetailSql = "SELECT drug_id, 
                                 name, 
                                 current_stock, 
                                 min_stock_level, 
                                 category, 
                                 unit,
                                 supplier,
                                 expiry_date,
                                 ROUND((current_stock / min_stock_level) * 100, 1) as stock_percentage
                          FROM drug_inventory 
                          WHERE current_stock <= min_stock_level AND status = 'Active'
                          ORDER BY (current_stock / min_stock_level) ASC
                          LIMIT 10";
    $lowStockDetailStmt = $db->prepare($lowStockDetailSql);
    $lowStockDetailStmt->execute();
    $lowStockDetail = $lowStockDetailStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get recent referrals (last 5 pending)
    $recentReferralsSql = "SELECT r.referral_id,
                                  CONCAT(p.first_name, ' ', p.last_name) as patient_name,
                                  r.referred_to_hospital,
                                  r.referred_to_department,
                                  r.urgency,
                                  r.referral_date,
                                  r.status
                           FROM referrals r
                           LEFT JOIN patients p ON r.patient_id = p.id
                           WHERE r.status = 'Pending'
                           ORDER BY r.urgency = 'Emergency' DESC,
                                    r.urgency = 'High' DESC,
                                    r.referral_date DESC
                           LIMIT 5";
    $recentReferralsStmt = $db->prepare($recentReferralsSql);
    $recentReferralsStmt->execute();
    $recentReferrals = $recentReferralsStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get monthly statistics for the chart (last 6 months)
    $monthlyStatsSql = "SELECT 
                            DATE_FORMAT(created_at, '%Y-%m') as month,
                            DATE_FORMAT(created_at, '%M %Y') as month_name,
                            COUNT(*) as patient_count
                        FROM patients 
                        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                        AND status = 'Active'
                        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                        ORDER BY month ASC";
    $monthlyStatsStmt = $db->prepare($monthlyStatsSql);
    $monthlyStatsStmt->execute();
    $monthlyStats = $monthlyStatsStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get appointment statistics by status (last 30 days)
    $appointmentStatsSql = "SELECT 
                                status,
                                COUNT(*) as count
                            FROM appointments 
                            WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                            GROUP BY status
                            ORDER BY count DESC";
    $appointmentStatsStmt = $db->prepare($appointmentStatsSql);
    $appointmentStatsStmt->execute();
    $appointmentStats = $appointmentStatsStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get department statistics (top 5 most active departments)
    $departmentStatsSql = "SELECT 
                               p.department,
                               COUNT(*) as patient_count,
                               COUNT(DISTINCT a.id) as appointment_count
                           FROM patients p
                           LEFT JOIN appointments a ON p.id = a.patient_id 
                               AND a.appointment_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                           WHERE p.status = 'Active'
                           GROUP BY p.department
                           ORDER BY patient_count DESC
                           LIMIT 5";
    $departmentStatsStmt = $db->prepare($departmentStatsSql);
    $departmentStatsStmt->execute();
    $departmentStats = $departmentStatsStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Log dashboard access
    logActivity($db, $user['user_id'], 'Viewed dashboard', 'dashboard', null, null, [
        'access_time' => date('Y-m-d H:i:s'),
        'user_role' => $user['role']
    ]);
    
    sendResponse([
        'summary' => $stats,
        'recent_activities' => $recentActivities,
        'today_appointments' => $todayAppointmentsDetail,
        'low_stock_items' => $lowStockDetail,
        'recent_referrals' => $recentReferrals,
        'monthly_patients' => $monthlyStats,
        'appointment_stats' => $appointmentStats,
        'department_stats' => $departmentStats,
        'user' => [
            'id' => $user['user_id'],
            'role' => $user['role']
        ],
        'timestamp' => date('Y-m-d H:i:s')
    ], 200, 'Dashboard data retrieved successfully');
    
} catch (PDOException $e) {
    error_log('Dashboard database error: ' . $e->getMessage());
    
    // Send a response even if there's a database error, with demo data
    sendResponse([
        'summary' => [
            'total_patients' => 15,
            'today_appointments' => 8,
            'low_stock_items' => 3,
            'pending_referrals' => 2,
            'expired_drugs' => 1,
            'expiring_soon' => 5,
            'out_of_stock' => 2,
            'this_month_patients' => 4
        ],
        'recent_activities' => [
            [
                'id' => 1,
                'action' => 'Patient registered',
                'table_name' => 'patients',
                'user_name' => 'Dr. Demo',
                'created_at' => date('Y-m-d H:i:s', strtotime('-1 hour'))
            ],
            [
                'id' => 2,
                'action' => 'Appointment scheduled',
                'table_name' => 'appointments',
                'user_name' => 'Nurse Demo',
                'created_at' => date('Y-m-d H:i:s', strtotime('-2 hours'))
            ]
        ],
        'today_appointments' => [
            [
                'appointment_id' => 'A001',
                'appointment_time' => '09:00:00',
                'type' => 'General Consultation',
                'status' => 'Scheduled',
                'patient_name' => 'Demo Patient',
                'doctor_name' => 'Dr. Demo',
                'patient_number' => 'P001'
            ]
        ],
        'low_stock_items' => [
            [
                'drug_id' => 'D001',
                'name' => 'Paracetamol',
                'current_stock' => 5,
                'min_stock_level' => 20,
                'category' => 'Analgesics',
                'unit' => 'tablets',
                'stock_percentage' => 25.0
            ]
        ],
        'recent_referrals' => [],
        'monthly_patients' => [],
        'appointment_stats' => [],
        'department_stats' => [],
        'user' => [
            'id' => 1,
            'role' => 'admin'
        ],
        'timestamp' => date('Y-m-d H:i:s'),
        'message' => 'Database connection failed, showing demo data',
        'demo_mode' => true
    ], 200, 'Demo data (database unavailable)');
    
} catch (Exception $e) {
    error_log('Dashboard error: ' . $e->getMessage());
    
    // Send demo data as fallback
    sendResponse([
        'summary' => [
            'total_patients' => 10,
            'today_appointments' => 5,
            'low_stock_items' => 2,
            'pending_referrals' => 1,
            'expired_drugs' => 0,
            'expiring_soon' => 3,
            'out_of_stock' => 1,
            'this_month_patients' => 2
        ],
        'recent_activities' => [],
        'today_appointments' => [],
        'low_stock_items' => [],
        'recent_referrals' => [],
        'monthly_patients' => [],
        'appointment_stats' => [],
        'department_stats' => [],
        'user' => [
            'id' => 1,
            'role' => 'admin'
        ],
        'timestamp' => date('Y-m-d H:i:s'),
        'message' => 'Server error, showing demo data',
        'demo_mode' => true
    ], 200, 'Demo data (server error)');
}
?>