
<?php
require_once "db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

$user = current_user($conn);

if ($user['role'] !== 'admin') {
    api_fail("ERR-FB-AUTH", "Administrator access required.", 403);
}

$data = get_json_input();

$txnId = trim($data['txn_id'] ?? '');
$decision = trim($data['decision'] ?? '');

if ($txnId === '') {
    api_fail("ERR-FB-VAL", "Transaction ID is required.");
}

if (!in_array($decision, ['release', 'refund'], true)) {
    api_fail("ERR-FB-VAL", "Invalid resolution decision.");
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

    if ($txn['status'] !== 'DISPUTED') {
        throw new Exception("This transaction is not disputed.");
    }

    $amount = (float) $txn['amount'];
    $escrowAccount = "ESCROW:" . $txnId;

    if ($decision === 'release') {

        // Release escrow to provider
        add_ledger(
            $conn,
            $escrowAccount,
            $txn['provider_id'],
            $amount,
            $txn['txn_ref'],
            "Admin resolved dispute: FT released to provider"
        );

        $newStatus = 'COMPLETED';
        $message = "Dispute resolved. FT released to provider.";

    } else {

        // Refund escrow to consumer
        add_ledger(
            $conn,
            $escrowAccount,
            $txn['consumer_id'],
            $amount,
            $txn['txn_ref'],
            "Admin resolved dispute: FT refunded to consumer"
        );

        $newStatus = 'REFUNDED';
        $message = "Dispute resolved. FT refunded to consumer.";
    }

    $stmt = $conn->prepare(
        "UPDATE transactions
         SET status = ?
         WHERE txn_id = ?"
    );

    $stmt->bind_param("ss", $newStatus, $txnId);
    $stmt->execute();

    add_audit(
        $conn,
        "DISPUTE_RESOLVED",
        "Transaction " . $txn['txn_ref'] .
        " resolved with decision: " . $decision . ".",
        $user['user_id']
    );

    $conn->commit();

    api_ok(["message" => $message]);

} catch (Throwable $e) {
    $conn->rollback();
    error_log($e->getMessage());

    api_fail("ERR-FB-RESOLVE", $e->getMessage(), 400);
}
?>
