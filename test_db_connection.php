<?php
// test-api.php - Create this file in your root directory to test your API
require_once 'config/config.php';
require_once 'config/database.php';

// Set content type for proper HTML rendering
header('Content-Type: text/html; charset=UTF-8');

?>
<!DOCTYPE html>
<html>
<head>
    <title>LAUTECH API Test</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { 
            font-family: Arial, sans-serif; 
            margin: 20px; 
            background-color: #f8f9fa;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        .test-section { 
            margin: 20px 0; 
            padding: 15px; 
            border: 1px solid #ddd; 
            border-radius: 5px; 
            background-color: white;
        }
        .success { 
            background-color: #d4edda; 
            border-color: #c3e6cb; 
            color: #155724; 
        }
        .error { 
            background-color: #f8d7da; 
            border-color: #f5c6cb; 
            color: #721c24; 
        }
        .info { 
            background-color: #d1ecf1; 
            border-color: #bee5eb; 
            color: #0c5460; 
        }
        .warning {
            background-color: #fff3cd;
            border-color: #ffeaa7;
            color: #856404;
        }
        pre { 
            background: #f8f9fa; 
            padding: 10px; 
            border-radius: 3px; 
            overflow-x: auto; 
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        button { 
            padding: 8px 16px; 
            margin: 5px; 
            cursor: pointer; 
            border: 1px solid #007bff;
            background-color: #007bff;
            color: white;
            border-radius: 4px;
        }
        button:hover {
            background-color: #0056b3;
        }
        .status-200 { color: #28a745; }
        .status-400 { color: #ffc107; }
        .status-500 { color: #dc3545; }
        h1 {
            text-align: center;
            color: #333;
            margin-bottom: 30px;
        }
        .loading {
            color: #6c757d;
            font-style: italic;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🏥 LAUTECH Health Centre API Test</h1>
        
        <div class='test-section info'>
            <h3>📊 Server Information</h3>
            <p><strong>PHP Version:</strong> <?php echo PHP_VERSION; ?></p>
            <p><strong>Server Time:</strong> <?php echo date('Y-m-d H:i:s'); ?></p>
            <p><strong>Document Root:</strong> <?php echo $_SERVER['DOCUMENT_ROOT']; ?></p>
            <p><strong>Current Script:</strong> <?php echo $_SERVER['SCRIPT_NAME']; ?></p>
            <p><strong>Server:</strong> <?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'; ?></p>
        </div>

        <?php
        // Test database connection
        echo "<div class='test-section'>";
        echo "<h3>🗄️ Database Connection Test</h3>";

        try {
            $database = new Database();
            $db = $database->getConnection();
            
            if ($db) {
                echo "<p class='success'>✅ Database connection successful!</p>";
                
                // Test if tables exist
                $tables = ['users', 'patients', 'appointments', 'drug_inventory', 'referrals'];
                echo "<h4>Table Checks:</h4>";
                
                foreach ($tables as $table) {
                    try {
                        $stmt = $db->prepare("SELECT COUNT(*) as count FROM `$table`");
                        $stmt->execute();
                        $result = $stmt->fetch(PDO::FETCH_ASSOC);
                        $count = $result['count'];
                        echo "<p class='success'>✅ Table '$table': $count records</p>";
                    } catch (Exception $e) {
                        echo "<p class='error'>❌ Table '$table': " . htmlspecialchars($e->getMessage()) . "</p>";
                    }
                }
                
                // Test database version
                try {
                    $stmt = $db->query("SELECT VERSION() as version");
                    $version = $stmt->fetch(PDO::FETCH_ASSOC)['version'];
                    echo "<p class='info'>ℹ️ Database Version: " . htmlspecialchars($version) . "</p>";
                } catch (Exception $e) {
                    echo "<p class='warning'>⚠️ Could not get database version</p>";
                }
                
            } else {
                echo "<p class='error'>❌ Database connection returned null</p>";
            }
            
        } catch (Exception $e) {
            echo "<p class='error'>❌ Database connection failed: " . htmlspecialchars($e->getMessage()) . "</p>";
        }
        echo "</div>";

        // Test API endpoints
        echo "<div class='test-section'>";
        echo "<h3>📁 File System Check</h3>";

        $endpoints = [
            'Dashboard' => '/api/dashboard/index.php',
            'Patients' => '/api/patients/index.php',
            'Appointments' => '/api/appointments/index.php',
            'Inventory' => '/api/inventory/index.php',
            'Referrals' => '/api/referrals/index.php',
            'Doctors' => '/api/users/doctors.php',
            'Login' => '/api/auth/login.php',
            'Register' => '/api/auth/register.php'
        ];

        echo "<p>Testing if API files exist and are accessible:</p>";

        foreach ($endpoints as $name => $endpoint) {
            $fullPath = $_SERVER['DOCUMENT_ROOT'] . '/swepgroup2' . $endpoint;
            if (file_exists($fullPath)) {
                $filesize = filesize($fullPath);
                $readable = is_readable($fullPath) ? 'readable' : 'not readable';
                echo "<p class='success'>✅ $name endpoint exists: $endpoint ($filesize bytes, $readable)</p>";
            } else {
                echo "<p class='error'>❌ $name endpoint missing: " . htmlspecialchars($fullPath) . "</p>";
            }
        }

        // Check config files
        echo "<h4>Configuration Files:</h4>";
        $configFiles = [
            'Database Config' => 'config/database.php',
            'Main Config' => 'config/config.php'
        ];

        foreach ($configFiles as $name => $file) {
            $fullPath = $_SERVER['DOCUMENT_ROOT'] . '/swepgroup2/' . $file;
            if (file_exists($fullPath)) {
                echo "<p class='success'>✅ $name exists: $file</p>";
            } else {
                echo "<p class='error'>❌ $name missing: " . htmlspecialchars($fullPath) . "</p>";
            }
        }

        echo "</div>";
        ?>

        <!-- JavaScript to test API calls -->
        <div class='test-section'>
            <h3>🧪 Live API Test</h3>
            <p>Click the buttons below to test your API endpoints:</p>
            
            <div style="margin: 15px 0;">
                <button onclick='testEndpoint("/swepgroup2/api/dashboard/index.php", "Dashboard")'>Test Dashboard</button>
                <button onclick='testEndpoint("/swepgroup2/api/patients/index.php", "Patients")'>Test Patients</button>
                <button onclick='testEndpoint("/swepgroup2/api/appointments/index.php", "Appointments")'>Test Appointments</button>
                <button onclick='testEndpoint("/swepgroup2/api/inventory/index.php", "Inventory")'>Test Inventory</button>
                <button onclick='testEndpoint("/swepgroup2/api/referrals/index.php", "Referrals")'>Test Referrals</button>
                <button onclick='testEndpoint("/swepgroup2/api/users/doctors.php", "Doctors")'>Test Doctors</button>
            </div>
            
            <button onclick='clearResults()' style='background-color: #6c757d; border-color: #6c757d;'>Clear Results</button>
            
            <div id='testResults'></div>
        </div>

        <div class='test-section info'>
            <h3>📝 Usage Notes</h3>
            <ul>
                <li><strong>Status 200:</strong> Request successful</li>
                <li><strong>Status 401:</strong> Authentication required</li>
                <li><strong>Status 403:</strong> Access forbidden</li>
                <li><strong>Status 404:</strong> Endpoint not found</li>
                <li><strong>Status 500:</strong> Server error</li>
            </ul>
            <p><strong>Note:</strong> Some endpoints may require authentication. A 401 response is normal for protected endpoints.</p>
        </div>
    </div>

    <script>
        async function testEndpoint(endpoint, name) {
            const resultsDiv = document.getElementById('testResults');
            resultsDiv.innerHTML += '<p class="loading">🔄 Testing ' + name + '...</p>';
            
            try {
                const startTime = Date.now();
                const response = await fetch(endpoint, {
                    method: 'GET',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    credentials: 'include'
                });
                
                const endTime = Date.now();
                const responseTime = endTime - startTime;
                const status = response.status;
                const contentType = response.headers.get('content-type');
                
                let result = `Status: ${status}\nResponse Time: ${responseTime}ms\nContent-Type: ${contentType}\n\n`;
                
                try {
                    const data = await response.json();
                    result += 'JSON Response:\n' + JSON.stringify(data, null, 2);
                } catch (e) {
                    const text = await response.text();
                    result += 'Raw Response:\n' + text.substring(0, 500);
                    if (text.length > 500) result += '\n... (truncated)';
                }
                
                let statusClass = 'info';
                let statusIcon = 'ℹ️';
                
                if (status === 200) {
                    statusClass = 'success';
                    statusIcon = '✅';
                } else if (status === 401) {
                    statusClass = 'warning';
                    statusIcon = '🔐';
                } else if (status >= 400) {
                    statusClass = 'error';
                    statusIcon = '❌';
                }
                
                resultsDiv.innerHTML += `
                    <div class="${statusClass}">
                        <h4>${statusIcon} ${name} (${status})</h4>
                        <pre>${result}</pre>
                    </div>
                `;
                
            } catch (error) {
                resultsDiv.innerHTML += `
                    <div class="error">
                        <h4>❌ ${name} (Network Error)</h4>
                        <p>Error: ${error.message}</p>
                        <p>This could indicate the endpoint doesn't exist or there's a network issue.</p>
                    </div>
                `;
            }
        }

        function clearResults() {
            document.getElementById('testResults').innerHTML = '';
        }

        // Auto-scroll to results when testing
        function scrollToResults() {
            const results = document.getElementById('testResults');
            if (results.children.length > 0) {
                results.scrollIntoView({ behavior: 'smooth' });
            }
        }

        // Add scroll behavior to all test buttons
        document.querySelectorAll('button').forEach(button => {
            if (button.onclick && button.textContent.startsWith('Test')) {
                const originalOnClick = button.onclick;
                button.onclick = function() {
                    originalOnClick.call(this);
                    setTimeout(scrollToResults, 100);
                };
            }
        });
    </script>
</body>
</html>