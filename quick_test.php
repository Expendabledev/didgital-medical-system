<?php
// quick_test.php - Place this in your root directory and run it
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

echo "<h2>Quick Login Test</h2>\n";
echo "<pre>\n";

try {
    // Test 1: Database connection
    echo "1. Testing database connection...\n";
    $database = new Database();
    $db = $database->getConnection();
    echo "✓ Database connected\n\n";
    
    // Test 2: Check constants
    echo "2. Checking JWT constants...\n";
    if (defined('JWT_SECRET')) {
        echo "✓ JWT_SECRET defined\n";
    } else {
        echo "❌ JWT_SECRET not defined - add to config.php\n";
    }
    
    if (defined('JWT_EXPIRY')) {
        echo "✓ JWT_EXPIRY defined\n";
    } else {
        echo "❌ JWT_EXPIRY not defined - add to config.php\n";
    }
    echo "\n";
    
    // Test 3: Check users
    echo "3. Checking users in database...\n";
    $sql = "SELECT username, is_active FROM users WHERE username IN ('admin', 'dr.adeoye')";
    $stmt = $db->prepare($sql);
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($users as $user) {
        echo "User: {$user['username']}, Active: " . ($user['is_active'] ? 'Yes' : 'No') . "\n";
    }
    echo "\n";
    
    // Test 4: Test login simulation
    echo "4. Simulating login for 'admin' with password 'admin123'...\n";
    $username = 'admin';
    $password = 'admin123';
    
    // Sanitize input
    $username = sanitizeInput($username);
    echo "✓ Input sanitized\n";
    
    // Validate input
    $validation_rules = [
        'username' => ['required' => true, 'min_length' => 3],
        'password' => ['required' => true, 'min_length' => 6]
    ];
    
    $input = ['username' => $username, 'password' => $password];
    $errors = validateInput($input, $validation_rules);
    
    if (empty($errors)) {
        echo "✓ Input validation passed\n";
    } else {
        echo "❌ Validation errors: " . json_encode($errors) . "\n";
        echo "</pre>";
        exit;
    }
    
    // Database query
    $sql = "SELECT id, username, email, password_hash, role, first_name, last_name, is_active
            FROM users WHERE (username = :username OR email = :email) AND is_active = 1";
    
    $stmt = $db->prepare($sql);
    $stmt->bindParam(':username', $username);
    $stmt->bindParam(':email', $username);
    $stmt->execute();
    
    if ($stmt->rowCount() === 0) {
        echo "❌ No active user found\n";
    } else {
        echo "✓ User found in database\n";
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Test password
        if (password_verify($password, $user['password_hash'])) {
            echo "✓ Password verified successfully\n";
            
            // Test JWT generation
            try {
                $token = generateJWT($user['id'], $user['role']);
                echo "✓ JWT token generated successfully\n";
                echo "Token: " . substr($token, 0, 50) . "...\n";
                
                // Test JWT verification
                $payload = verifyJWT($token);
                if ($payload) {
                    echo "✓ JWT token verified successfully\n";
                    echo "🎉 ALL TESTS PASSED! Login should work.\n";
                } else {
                    echo "❌ JWT token verification failed\n";
                }
                
            } catch (Exception $e) {
                echo "❌ JWT generation failed: " . $e->getMessage() . "\n";
            }
            
        } else {
            echo "❌ Password verification failed\n";
            echo "Hash from DB: " . substr($user['password_hash'], 0, 30) . "...\n";
        }
    }
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}

echo "</pre>\n";

// Test the actual login endpoint
echo "<h3>Test Actual Login Endpoint</h3>";
echo "<button onclick='testLogin()'>Test Login API</button>";
echo "<div id='result'></div>";

echo "<script>
async function testLogin() {
    try {
        const response = await fetch('/swepgroup2/api/auth/login', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                username: 'admin',
                password: 'admin123'
            })
        });
        
        const text = await response.text();
        console.log('Response:', text);
        
        document.getElementById('result').innerHTML = '<pre>' + text + '</pre>';
        
    } catch (error) {
        document.getElementById('result').innerHTML = '<pre>Error: ' + error.message + '</pre>';
    }
}
</script>";
?>