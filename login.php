
<?php

require_once "db.php";

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

// Get login data
$data = get_json_input();

$email = trim($data['email'] ?? '');
$password = $data['password'] ?? '';

// Validate inputs
if ($email === '' || $password === '') {
    api_fail(
        "ERR-FB-VAL",
        "Please enter your email and password."
    );
}

// Find account
$stmt = $conn->prepare(
    "SELECT user_id, name, email, password_hash, role
     FROM users
     WHERE email = ?
     LIMIT 1"
);

$stmt->bind_param("s", $email);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();

// Verify account
if (!$user) {
    api_fail(
        "ERR-FB-VAL",
        "Email or password is incorrect."
    );
}

// Support existing bcrypt hashes beginning with $2b$
$hash = $user['password_hash'];

if (strpos($hash, '$2b$') === 0) {
    $hash = '$2y$' . substr($hash, 4);
}

if (!password_verify($password, $hash)) {
    api_fail(
        "ERR-FB-VAL",
        "Email or password is incorrect."
    );
}

// Regenerate session ID
session_regenerate_id(true);

// Save logged-in user
$_SESSION['user_id'] = $user['user_id'];

// Return account information
api_ok([
    "user_id" => $user['user_id'],
    "name" => $user['name'],
    "email" => $user['email'],
    "role" => $user['role']
]);

?>