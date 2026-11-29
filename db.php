
<?php

// ==================================================
// FAVORBANK DATABASE CONNECTION
// File: php/db.php
// PHP Version: 8.0
// ==================================================

// JSON response headers
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Start PHP session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==================================================
// DATABASE CONFIGURATION
// ==================================================

$host = "localhost";
$username = "root";
$password = "";
$database = "favorbank";

// Enable MySQL error reporting
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// ==================================================
// CONNECT TO MYSQL DATABASE
// ==================================================

try {

    $conn = new mysqli(
        $host,
        $username,
        $password,
        $database
    );

    $conn->set_charset("utf8mb4");

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        "status" => "FAILED",
        "error_code" => "ERR-FB-103",
        "message" => "Database connection failed."
    ]);

    exit;
}

// ==================================================
// READ JSON INPUT FROM JAVASCRIPT
// ==================================================

function get_json_input(): array {

    $data = json_decode(
        file_get_contents("php://input"),
        true
    );

    return is_array($data) ? $data : [];
}

// ==================================================
// SUCCESS RESPONSE
// ==================================================

function api_ok($data = null): void {

    echo json_encode([
        "status" => "OK",
        "data" => $data
    ]);

    exit;
}

// ==================================================
// ERROR RESPONSE
// ==================================================

function api_fail(
    string $code,
    string $message,
    int $httpStatus = 400
): void {

    http_response_code($httpStatus);

    echo json_encode([
        "status" => "FAILED",
        "error_code" => $code,
        "message" => $message
    ]);

    exit;
}

// ==================================================
// GET CURRENT LOGGED-IN USER
// ==================================================

function current_user(mysqli $conn): array {

    if (empty($_SESSION['user_id'])) {

        api_fail(
            "ERR-FB-102",
            "Please sign in first.",
            401
        );

    }

    $stmt = $conn->prepare(
        "SELECT user_id, name, email, role, rating_score
         FROM users
         WHERE user_id = ?"
    );

    $stmt->bind_param(
        "s",
        $_SESSION['user_id']
    );

    $stmt->execute();

    $user = $stmt->get_result()->fetch_assoc();

    if (!$user) {

        session_destroy();

        api_fail(
            "ERR-FB-102",
            "User session is invalid.",
            401
        );

    }

    return $user;
}

// ==================================================
// RECORD SYSTEM ACTIVITY / AUDIT LOG
// ==================================================

function add_audit(
    mysqli $conn,
    string $event,
    string $detail,
    ?string $userId = null
): void {

    $stmt = $conn->prepare(
        "INSERT INTO audit_logs
         (event_type, detail, user_id)
         VALUES (?, ?, ?)"
    );

    $stmt->bind_param(
        "sss",
        $event,
        $detail,
        $userId
    );

    $stmt->execute();
}

// ==================================================
// RECORD WALLET / ESCROW MOVEMENT
// ==================================================

function add_ledger(
    mysqli $conn,
    string $debit,
    string $credit,
    float $amount,
    string $reference,
    string $note
): void {

    if (
        $amount <= 0 ||
        empty($debit) ||
        empty($credit) ||
        $debit === $credit
    ) {

        api_fail(
            "ERR-FB-103",
            "Invalid ledger transaction."
        );

    }

    $stmt = $conn->prepare(
        "INSERT INTO system_ledgers
         (debit_acc, credit_acc, amount, txn_ref, note)
         VALUES (?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "ssdss",
        $debit,
        $credit,
        $amount,
        $reference,
        $note
    );

    $stmt->execute();
}

// ==================================================
// CALCULATE USER WALLET BALANCE
// ==================================================

function get_balance(
    mysqli $conn,
    string $userId
): float {

    $stmt = $conn->prepare(
        "SELECT
            COALESCE(SUM(
                CASE
                    WHEN credit_acc = ? THEN amount
                    ELSE 0
                END
            ), 0)
            -
            COALESCE(SUM(
                CASE
                    WHEN debit_acc = ? THEN amount
                    ELSE 0
                END
            ), 0) AS balance
         FROM system_ledgers"
    );

    $stmt->bind_param(
        "ss",
        $userId,
        $userId
    );

    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();

    return (float) $result['balance'];
}

// ==================================================
// CALCULATE USER ESCROW BALANCE
// ==================================================

function get_escrow_balance(
    mysqli $conn,
    string $userId
): float {

    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(amount), 0) AS escrow
         FROM transactions
         WHERE consumer_id = ?
         AND status IN ('ESCROW_LOCKED', 'DISPUTED')"
    );

    $stmt->bind_param("s", $userId);

    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();

    return (float) $result['escrow'];
}

// ==================================================
// END OF DATABASE CONNECTION FILE
// ==================================================


?>