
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
        throw new Exception("This transaction cannot be confirmed.");
    }

    // Update the confirmation belonging to the logged-in user
    if ($txn['consumer_id'] === $userId) {
        $stmt = $conn->prepare(
            "UPDATE transactions
             SET consumer_confirmed = 1
             WHERE txn_id = ?"
        );
    } else {
        $stmt = $conn->prepare(
            "UPDATE transactions
             SET provider_confirmed = 1
             WHERE txn_id = ?"
        );
    }

    $stmt->bind_param("s", $txnId);
    $stmt->execute();

    $consumerConfirmed =
        $txn['consumer_id'] === $userId
            ? true
            : (bool) $txn['consumer_confirmed'];

    $providerConfirmed =
        $txn['provider_id'] === $userId
            ? true
            : (bool) $txn['provider_confirmed'];

    // Release escrow only after both parties confirm
    if ($consumerConfirmed && $providerConfirmed) {

        $stmt = $conn->prepare(
            "UPDATE transactions
             SET status = 'COMPLETED'
             WHERE txn_id = ?"
        );
        $stmt->bind_param("s", $txnId);
        $stmt->execute();

        add_ledger(
            $conn,
            "ESCROW:" . $txnId,
            $txn['provider_id'],
            (float) $txn['amount'],
            $txn['txn_ref'],
            "Escrow released to provider"
        );

        add_audit(
            $conn,
            "TRANSACTION_COMPLETED",
            "Transaction " . $txn['txn_ref'] . " completed.",
            $userId
        );

        $message = "Both parties confirmed. Escrow released successfully.";

    } else {
        $message = "Your confirmation was recorded. Waiting for the other party.";
    }

    $conn->commit();

    api_ok(["message" => $message]);

} catch (Throwable $e) {
    $conn->rollback();
    error_log($e->getMessage());

    api_fail("ERR-FB-CONFIRM", $e->getMessage(), 400);
}

?>
