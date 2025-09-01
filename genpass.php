<?php
// generate_passwords.php - Run this once to generate fresh password hashes

$passwords = [
    'admin123',
    'doctor123', 
    'nurse123'
];

foreach ($passwords as $password) {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    echo "Password: $password<br>";
    echo "Hash: $hash<br>";
    echo "Length: " . strlen($hash) . " characters<br><br>";
}

// Test verification
$testHash = password_hash('admin123', PASSWORD_DEFAULT);
$isValid = password_verify('admin123', $testHash);
echo "Test verification: " . ($isValid ? "✅ Success" : "❌ Failed") . "<br>";
?>

<!-- Update SQL for your database -->
<hr>
<h3>SQL to update your database:</h3>
<?php
$adminHash = password_hash('admin123', PASSWORD_DEFAULT);
$doctorHash = password_hash('admin123', PASSWORD_DEFAULT);
$nurseHash = password_hash('admin123', PASSWORD_DEFAULT);

echo "<pre>";
echo "UPDATE users SET password_hash = '$adminHash' WHERE username = 'admin';\n";
echo "UPDATE users SET password_hash = '$doctorHash' WHERE username = 'doctor1';\n";
echo "UPDATE users SET password_hash = '$nurseHash' WHERE username = 'nurse1';\n";
echo "</pre>";
?>