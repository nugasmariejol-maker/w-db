<?php
session_start();
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set error log file
ini_set('log_errors', 1);
ini_set('error_log', 'php_errors.log');

header('Content-Type: text/plain');

// Include database connection
require_once 'db_connect.php';

// Define admin email constant (must match seeded admin in db_connect.php)
define('ADMIN_EMAIL', 'admin@admin.com');

// Log the request
error_log("=== New Request ===");
error_log("Method: " . $_SERVER['REQUEST_METHOD']);
error_log("Action: " . ($_GET['action'] ?? 'none'));
error_log("POST data: " . print_r($_POST, true));

if (!isset($_GET['action'])) {
    echo "no_action";
    exit;
}

$action = $_GET['action'];

// SIGNUP
if ($action === 'signup') {
    error_log("Processing signup request");

    // Get POST data
    $firstname = trim($_POST['firstname'] ?? '');
    $lastname = trim($_POST['lastname'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $birthdate = trim($_POST['birthdate'] ?? '');
    $suffix = trim($_POST['suffix'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    error_log("Validating data...");

    // Basic validation
    if (empty($firstname) || empty($lastname) || empty($email) || empty($password)) {
        echo json_encode(['status' => 'error', 'message' => 'Please fill in all required fields (first name, last name, email, password).']);
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid email format.']);
        exit;
    }

    // check if email already exists
    try {
        $check = $conn->prepare("SELECT email FROM users WHERE email = ?");
        if (!$check) {
            error_log("Prepare failed: " . $conn->error);
            echo json_encode(['status' => 'error', 'message' => 'Database prepare failed.']);
            exit;
        }

        $check->bind_param("s", $email);
        if (!$check->execute()) {
            error_log("Execute failed: " . $check->error);
            echo json_encode(['status' => 'error', 'message' => 'Database execute failed.']);
            exit;
        }
        $result = $check->get_result();

        if ($result && $result->num_rows > 0) {
            error_log("Email already exists: " . $email);
            echo "exists";
            $check->close();
            exit;
        }
        $check->close();
    } catch (Exception $e) {
        error_log("Error checking email: " . $e->getMessage());
        echo json_encode(['status' => 'error', 'message' => 'Error checking email.']);
        exit;
    }

    // hash password
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    // insert new user
    $stmt = $conn->prepare("INSERT INTO users (firstname, lastname, phone, birthdate, suffix, gender, email, password)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        error_log("Prepare insert failed: " . $conn->error);
        echo json_encode(['status' => 'error', 'message' => 'Database prepare failed for insert.']);
        exit;
    }
    $stmt->bind_param("ssssssss", $firstname, $lastname, $phone, $birthdate, $suffix, $gender, $email, $hashedPassword);

    if ($stmt->execute()) {
        // on success set session for the new user
        $new_user_id = $conn->insert_id;
        $_SESSION['user_id'] = $new_user_id;
        $_SESSION['user_email'] = $email;
        error_log("User registration successful. user_id={" . $new_user_id . "}");
        echo "success";
    } else {
        error_log("Registration failed: " . $stmt->error);
        echo json_encode(['status' => 'error', 'message' => 'Registration failed. ' . $stmt->error]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

// --- Additional API endpoints: place_order, get_orders, profile management ---
// Helper: ensure users table has an address column (best-effort)
try {
    $conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS address TEXT DEFAULT ''");
} catch (Exception $e) {
    // ignore; ALTER TABLE IF NOT EXISTS may not be supported on some MySQL versions
    error_log('Could not auto-add users.address: ' . $e->getMessage());
}

// PLACE ORDER
if ($action === 'place_order') {
    // expect POST: customer_name, contact, address, items (json), total
    $customer_name = trim($_POST['customer_name'] ?? '');
    $contact = trim($_POST['contact'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $items = $_POST['items'] ?? '[]';
    $total = $_POST['total'] ?? 0;

    // Debug: log incoming order and session info to help diagnose NULL user_id
    error_log('place_order called. customer_name=' . $customer_name . ' contact=' . $contact . ' total=' . $total);
    error_log('SESSION at place_order: ' . print_r($_SESSION, true));

    // create orders table if not exists
    $create_orders_sql = "CREATE TABLE IF NOT EXISTS orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT DEFAULT NULL,
        customer_name VARCHAR(255),
        contact VARCHAR(100),
        address TEXT,
        items TEXT,
        total DECIMAL(10,2) DEFAULT 0.00,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    if (!$conn->query($create_orders_sql)) {
        error_log('Failed creating orders table: ' . $conn->error);
        echo json_encode(['status' => 'error', 'message' => 'Database error creating orders table.']);
        exit;
    }

    $user_id = $_SESSION['user_id'] ?? null;

    $stmt = $conn->prepare("INSERT INTO orders (user_id, customer_name, contact, address, items, total) VALUES (?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        error_log('Prepare place_order failed: ' . $conn->error);
        echo json_encode(['status' => 'error', 'message' => 'Database prepare failed.']);
        exit;
    }

    // ensure items is a JSON string
    if (!is_string($items)) {
        $items = json_encode($items);
    }

    // bind (user_id may be null)
    if ($user_id === null) {
        // bind as null (i)
        $null = null;
        $stmt->bind_param('issssd', $null, $customer_name, $contact, $address, $items, $total);
    } else {
        $stmt->bind_param('issssd', $user_id, $customer_name, $contact, $address, $items, $total);
    }

    if ($stmt->execute()) {
        $order_id = $conn->insert_id;
        error_log('Order inserted id=' . $order_id . ' user_id=' . var_export($user_id, true));
        echo json_encode(['status' => 'success', 'order_id' => $order_id]);
    } else {
        error_log('Place order execute failed: ' . $stmt->error);
        echo json_encode(['status' => 'error', 'message' => 'Failed to place order.']);
    }

    $stmt->close();
    $conn->close();
    exit;
}

// GET ORDERS
if ($action === 'get_orders') {
    // If logged in, return orders for that user. If admin, return all orders. If contact provided, filter by contact.
    $response = [];

    // Admin: return all
    $session_email = $_SESSION['user_email'] ?? '';
    $is_admin = ($session_email === ADMIN_EMAIL);

    if (isset($_SESSION['user_id'])) {
        $uid = $_SESSION['user_id'];
        $stmt = $conn->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->bind_param('i', $uid);
    } elseif ($is_admin) {
        $stmt = $conn->prepare("SELECT * FROM orders ORDER BY created_at DESC");
    } elseif (isset($_GET['contact'])) {
        $contact = $_GET['contact'];
        $stmt = $conn->prepare("SELECT * FROM orders WHERE contact = ? ORDER BY created_at DESC");
        $stmt->bind_param('s', $contact);
    } else {
        // no session and no contact - return empty
        echo json_encode([]);
        $conn->close();
        exit;
    }

    if (!$stmt->execute()) {
        error_log('get_orders execute failed: ' . $stmt->error);
        echo json_encode(['status' => 'error']);
        exit;
    }
    $res = $stmt->get_result();
    $orders = [];
    while ($row = $res->fetch_assoc()) {
        // decode items if stored as json
        $row['items'] = json_decode($row['items'], true) ?: [];
        $orders[] = $row;
    }
    echo json_encode($orders);
    $stmt->close();
    $conn->close();
    exit;
}

// UPDATE PROFILE
if ($action === 'update_profile') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'Not logged in']);
        exit;
    }
    $uid = $_SESSION['user_id'];

    $firstname = trim($_POST['firstname'] ?? '');
    $lastname = trim($_POST['lastname'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $birthdate = trim($_POST['birthdate'] ?? '');
    $suffix = trim($_POST['suffix'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $address = trim($_POST['address'] ?? '');

    $stmt = $conn->prepare("UPDATE users SET firstname = ?, lastname = ?, phone = ?, birthdate = ?, suffix = ?, gender = ?, address = ? WHERE id = ?");
    if (!$stmt) {
        error_log('Prepare update_profile failed: ' . $conn->error);
        echo json_encode(['status' => 'error']);
        exit;
    }
    $stmt->bind_param('sssssssi', $firstname, $lastname, $phone, $birthdate, $suffix, $gender, $address, $uid);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success']);
    } else {
        error_log('update_profile execute failed: ' . $stmt->error);
        echo json_encode(['status' => 'error']);
    }
    $stmt->close();
    $conn->close();
    exit;
}

// GET PROFILE
if ($action === 'get_profile') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'Not logged in']);
        exit;
    }
    $uid = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT id, firstname, lastname, phone, birthdate, suffix, gender, email, address FROM users WHERE id = ?");
    $stmt->bind_param('i', $uid);
    if (!$stmt->execute()) {
        error_log('get_profile execute failed: ' . $stmt->error);
        echo json_encode(['status' => 'error']);
        exit;
    }
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    echo json_encode($row ?: []);
    $stmt->close();
    $conn->close();
    exit;
}

// SESSION INFO (debug)
if ($action === 'session_info') {
    // Return basic session info useful for debugging whether the user is logged in
    $info = [
        'session_id' => session_id(),
        'session' => $_SESSION
    ];
    echo json_encode($info);
    $conn->close();
    exit;
}

//  LOGIN
elseif ($action === 'login') {
    // Trim and validate incoming credentials
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    error_log("Login attempt for: " . $email);

    if (empty($email) || empty($password)) {
        error_log("Login failed: empty email or password");
        echo "invalid";
        exit;
    }

    // Prepare statement and check for errors
    $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
    if (!$stmt) {
        error_log("Prepare failed in login: " . $conn->error);
        echo "invalid";
        exit;
    }

    $stmt->bind_param("s", $email);
    if (!$stmt->execute()) {
        error_log("Execute failed in login: " . $stmt->error);
        echo "invalid";
        $stmt->close();
        exit;
    }

    $result = $stmt->get_result();
    if (!$result) {
        error_log("Get result failed in login: " . $stmt->error);
        echo "invalid";
        $stmt->close();
        exit;
    }

    error_log("Login query returned rows: " . $result->num_rows);

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        $hash = $user['password'] ?? '';
        // Log hash length (not the hash itself) for debugging
        error_log("Stored password hash length: " . strlen($hash));

        if (password_verify($password, $hash)) {
            // set session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_email'] = $user['email'];
            // If this is the preconfigured admin account, return 'admin' so frontend can redirect to dashboard
            if (isset($user['email']) && $user['email'] === ADMIN_EMAIL) {
                echo "admin";
            } else {
                echo "success";
            }
        } else {
            error_log("Password verify failed for: " . $email);
            echo "invalid";
        }
    } else {
        error_log("No user found for: " . $email);
        echo "invalid";
    }

    $stmt->close();
    $conn->close();
    exit;
}

