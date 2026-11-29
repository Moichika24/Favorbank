
<?php
require_once "db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

$user = current_user($conn);
$data = get_json_input();

$txnId = trim($data['txn_id'] ?? '');

if ($txnId === '') {
    api_fail("ERR-FB-VAL", "Transaction ID is required.");
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare(
        "SELECT *
         FROM transactions
         WHERE txn_id = ?
         FOR UPDATE"
    );

    $stmt->bind_param("s", $txnId);
    $stmt->execute();

    $txn = $stmt->get_result()->fetch_assoc();

    if (!$txn) {
        throw new Exception("Transaction not found.");
    }

    $userId = $user['user_id'];

    if (
        $txn['consumer_id'] !== $userId &&
        $txn['provider_id'] !== $userId
    ) {
        throw new Exception("You are not part of this transaction.");
    }

    if ($txn['status'] !== 'ESCROW_LOCKED') {
        throw new Exception("This transaction cannot be disputed.");
    }

    $stmt = $conn->prepare(
        "UPDATE transactions
         SET status = 'DISPUTED'
         WHERE txn_id = ?"
    );

    $stmt->bind_param("s", $txnId);
    $stmt->execute();

    add_audit(
        $conn,
        "DISPUTE_FILED",
        "A dispute was filed for transaction " . $txn['txn_ref'] . ".",
        $userId
    );

    $conn->commit();

    api_ok([
        "message" => "Dispute submitted successfully. The escrowed FT remains locked."
    ]);

} catch (Throwable $e) {
    $conn->rollback();
    error_log($e->getMessage());

    api_fail("ERR-FB-DISPUTE", $e->getMessage(), 400);
}
?>
