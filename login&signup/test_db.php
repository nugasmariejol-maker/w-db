<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "bh_db";

try {
    // Try to connect to MySQL
    $conn = new mysqli($servername, $username, $password);
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    echo "Connected to MySQL successfully!\n";

    // Try to create database
    if ($conn->query("CREATE DATABASE IF NOT EXISTS $dbname")) {
        echo "Database '$dbname' exists or was created successfully!\n";
    } else {
        throw new Exception("Error creating database: " . $conn->error);
    }
    $conn->close();

    // Try to connect to the specific database
    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        throw new Exception("Connection to database failed: " . $conn->connect_error);
    }
    echo "Connected to database '$dbname' successfully!\n";

    // Try to create table
    $create_table_sql = "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        firstname VARCHAR(50),
        lastname VARCHAR(50),
        phone VARCHAR(20),
        birthdate DATE,
        suffix VARCHAR(10),
        gender VARCHAR(10),
        email VARCHAR(100) UNIQUE,
        password VARCHAR(255),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";

    if ($conn->query($create_table_sql)) {
        echo "Table 'users' exists or was created successfully!\n";
    } else {
        throw new Exception("Error creating table: " . $conn->error);
    }

    // Test if we can insert a record
    $test_email = "test_" . time() . "@test.com";
    $test_password = password_hash("test123", PASSWORD_DEFAULT);
    
    $stmt = $conn->prepare("INSERT INTO users (firstname, lastname, email, password) VALUES (?, ?, ?, ?)");
    $firstname = "Test";
    $lastname = "User";
    $stmt->bind_param("ssss", $firstname, $lastname, $test_email, $test_password);
    
    if ($stmt->execute()) {
        echo "Test insert successful!\n";
        // Clean up test data
        $conn->query("DELETE FROM users WHERE email = '$test_email'");
    } else {
        throw new Exception("Test insert failed: " . $stmt->error);
    }

    echo "\nAll database tests passed successfully!";

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage();
}
?>