
<?php

require_once "db.php";

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

// Get registration data
$data = get_json_input();

$name = trim($data['name'] ?? '');
$email = trim($data['email'] ?? '');
$password = $data['password'] ?? '';

// Validate inputs
if (
    $name === '' ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($password) < 6
) {
    api_fail(
        "ERR-FB-VAL",
        "Enter your name, a valid email and a password of 6+ characters."
    );
}

if (strlen($name) > 80 || strlen($email) > 120) {
    api_fail("ERR-FB-VAL", "Name or email is too long.");
}

try {

    // Generate unique user ID
    $userId = 'usr-' . bin2hex(random_bytes(6));

    // Securely hash password
    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    // Start database transaction
    $conn->begin_transaction();

    // Create user account
    $stmt = $conn->prepare(
        "INSERT INTO users
         (user_id, name, email, password_hash, role)
         VALUES (?, ?, ?, ?, 'user')"
    );

    $stmt->bind_param(
        "ssss",
        $userId,
        $name,
        $email,
        $passwordHash
    );

    $stmt->execute();

    // Give exactly 3 Favor Tokens
    add_ledger(
        $conn,
        "SYSTEM_BONUS",
        $userId,
        3.00,
        "SIGNUP",
        "Sign-up bonus"
    );

    // Start user session
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;

    // Commit changes
    $conn->commit();

    api_ok([
        "user_id" => $userId,
        "name" => $name,
        "email" => $email,
        "role" => "user"
    ]);

} catch (mysqli_sql_exception $e) {

    $conn->rollback();

    if ($e->getCode() == 1062) {
        api_fail(
            "ERR-FB-VAL",
            "An account with this email already exists."
        );
    }

    error_log($e->getMessage());

    api_fail(
        "ERR-FB-103",
        "Registration could not be completed.",
        500
    );

} catch (Throwable $e) {

    $conn->rollback();
    error_log($e->getMessage());

    api_fail(
        "ERR-FB-103",
        "Registration could not be completed.",
        500
    );
}

?>