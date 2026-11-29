
<?php

require_once "db.php";

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

// Check whether a user is logged in
if (empty($_SESSION['user_id'])) {
    api_ok(null);
}

// Get current user
$user = current_user($conn);

// Return user information
api_ok([
    "user_id" => $user['user_id'],
    "name" => $user['name'],
    "email" => $user['email'],
    "role" => $user['role']
]);
?>