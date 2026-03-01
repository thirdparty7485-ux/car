<?php
// db.php
// Database configuration
$host = 'localhost';
$user = 'root'; // default XAMPP user
$pass = '';     // default XAMPP password
$dbname = 'profix_db';

// Disable default warning output so we can handle it with JSON
mysqli_report(MYSQLI_REPORT_OFF);

// Create connection to MySQL server
$conn = @new mysqli($host, $user, $pass);

// Check connection
if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(["status" => "error", "message" => "Database Connection Failed: " . $conn->connect_error]);
    exit;
}

// Create database if it does not exist
$sql = "CREATE DATABASE IF NOT EXISTS $dbname";
if ($conn->query($sql) === TRUE) {
    // Select the database
    $conn->select_db($dbname);
} else {
    header('Content-Type: application/json');
    echo json_encode(["status" => "error", "message" => "Error creating database: " . $conn->error]);
    exit;
}

/**
 * Function to make table when needed
 * 
 * @param mysqli $conn Database connection object
 * @param string $tableName Name of the table to create
 * @param string $schema SQL schema for the table columns
 */
function makeTableWhenNeed($conn, $tableName, $schema) {
    $sql = "CREATE TABLE IF NOT EXISTS $tableName ($schema)";
    if ($conn->query($sql) !== TRUE) {
        die("Error creating table $tableName: " . $conn->error);
    }
}

// ==========================================
// Define Schemas & Make Tables When Needed
// ==========================================

// 1. Make 'cars' table based on frontend needs
$carsSchema = "
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    plate VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(50) NOT NULL,
    model VARCHAR(50) NOT NULL,
    owner_name VARCHAR(50) NOT NULL,
    phone VARCHAR(20),
    entry_date DATE,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
";
makeTableWhenNeed($conn, 'cars', $carsSchema);

// 2. Make 'history' table based on frontend needs
$historySchema = "
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    car_plate VARCHAR(30) NOT NULL,
    car_name VARCHAR(100) NOT NULL,
    owner_name VARCHAR(50) NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    service_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
";
makeTableWhenNeed($conn, 'service_history', $historySchema);

// If table was already created previously, add the missing columns
$checkCols = $conn->query("SHOW COLUMNS FROM service_history LIKE 'car_name'");
if ($checkCols && $checkCols->num_rows == 0) {
    $conn->query("ALTER TABLE service_history ADD COLUMN car_name VARCHAR(100) NOT NULL AFTER car_plate");
    $conn->query("ALTER TABLE service_history ADD COLUMN owner_name VARCHAR(50) NOT NULL AFTER car_name");
}

// 3. Make 'bill_items' table based on frontend needs
$billItemsSchema = "
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    history_id INT(6) UNSIGNED NOT NULL,
    owner_name VARCHAR(50) NOT NULL,
    car_plate VARCHAR(30) NOT NULL,
    car_name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (history_id) REFERENCES service_history(id) ON DELETE CASCADE
";
makeTableWhenNeed($conn, 'bill_items', $billItemsSchema);

// If table was already created previously, add the missing columns
$checkBillCols = $conn->query("SHOW COLUMNS FROM bill_items LIKE 'owner_name'");
if ($checkBillCols && $checkBillCols->num_rows == 0) {
    $conn->query("ALTER TABLE bill_items ADD COLUMN owner_name VARCHAR(50) NOT NULL AFTER history_id");
    $conn->query("ALTER TABLE bill_items ADD COLUMN car_plate VARCHAR(30) NOT NULL AFTER owner_name");
    $conn->query("ALTER TABLE bill_items ADD COLUMN car_name VARCHAR(100) NOT NULL AFTER car_plate");
}

?>
