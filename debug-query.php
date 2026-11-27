<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';

$db = Database::getInstance();
$conn = $db->getConnection();

echo "<h1>Debug: Users Table</h1>";

// Check all users
$stmt = $conn->prepare("SELECT id, first_name, last_name, email FROM users ORDER BY id");
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h2>Total users in database: " . count($users) . "</h2>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>ID</th><th>First Name</th><th>Last Name</th><th>Email</th></tr>";
foreach ($users as $user) {
    echo "<tr>";
    echo "<td>{$user['id']}</td>";
    echo "<td>{$user['first_name']}</td>";
    echo "<td>{$user['last_name']}</td>";
    echo "<td>{$user['email']}</td>";
    echo "</tr>";
}
echo "</table>";

// Check if there are users with ID = 0
$stmt = $conn->prepare("SELECT * FROM users WHERE id = 0");
$stmt->execute();
$zeroUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h2>Users with ID = 0: " . count($zeroUsers) . "</h2>";
if (count($zeroUsers) > 0) {
    echo "<pre>";
    print_r($zeroUsers);
    echo "</pre>";
}

// Test the exact JOIN that's causing problems
echo "<h2>Test JOIN with uploaded_by = 0</h2>";
$stmt = $conn->prepare("
    SELECT pf.id, pf.original_filename, pf.uploaded_by, u.id as user_id, u.first_name, u.last_name
    FROM project_files pf
    LEFT JOIN users u ON pf.uploaded_by = u.id
    WHERE pf.order_id = 20
    AND pf.id = 1
");
$stmt->execute();
$joinTest = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<p>Rows returned for file ID 1: " . count($joinTest) . "</p>";
echo "<pre>";
print_r($joinTest);
echo "</pre>";

// Check uploaded_by values in project_files
echo "<h2>uploaded_by values in project_files</h2>";
$stmt = $conn->prepare("
    SELECT uploaded_by, COUNT(*) as count
    FROM project_files
    WHERE order_id = 20
    GROUP BY uploaded_by
");
$stmt->execute();
$uploadedByValues = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>uploaded_by</th><th>Count</th></tr>";
foreach ($uploadedByValues as $row) {
    echo "<tr>";
    echo "<td>{$row['uploaded_by']}</td>";
    echo "<td>{$row['count']}</td>";
    echo "</tr>";
}
echo "</table>";

echo "<h2>Conclusion</h2>";
if (count($users) == 5) {
    echo "<p style='color: red;'>⚠️ There are exactly 5 users in the database!</p>";
    echo "<p>This suggests the JOIN condition might be wrong or there's a database corruption.</p>";
}
?>