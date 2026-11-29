
<?php
require_once "db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

$user = current_user($conn);
$userId = $user['user_id'];

if ($user['role'] === 'admin') {

    $stmt = $conn->prepare(
        "SELECT
            s.entry_id,
            s.created_at,
            s.txn_ref,
            s.debit_acc,
            s.credit_acc,
            s.amount,
            s.note,
            debit_user.name AS debit_name,
            credit_user.name AS credit_name
         FROM system_ledgers s
         LEFT JOIN users debit_user
            ON s.debit_acc = debit_user.user_id
         LEFT JOIN users credit_user
            ON s.credit_acc = credit_user.user_id
         ORDER BY s.created_at DESC, s.entry_id DESC"
    );

} else {

    $stmt = $conn->prepare(
        "SELECT
            s.entry_id,
            s.created_at,
            s.txn_ref,
            s.debit_acc,
            s.credit_acc,
            s.amount,
            s.note,
            debit_user.name AS debit_name,
            credit_user.name AS credit_name
         FROM system_ledgers s
         LEFT JOIN users debit_user
            ON s.debit_acc = debit_user.user_id
         LEFT JOIN users credit_user
            ON s.credit_acc = credit_user.user_id
         WHERE
            s.debit_acc = ?
            OR s.credit_acc = ?
            OR EXISTS (
                SELECT 1
                FROM transactions t
                WHERE t.txn_ref = s.txn_ref
                  AND (
                    t.consumer_id = ?
                    OR t.provider_id = ?
                  )
            )
         ORDER BY s.created_at DESC, s.entry_id DESC"
    );

    $stmt->bind_param(
        "ssss",
        $userId,
        $userId,
        $userId,
        $userId
    );
}

$stmt->execute();

$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$ledger = [];

foreach ($rows as $row) {

    $debit = $row['debit_acc'];
    $credit = $row['credit_acc'];

    // Convert account identifiers into readable labels
    if ($debit === 'SYSTEM_BONUS') {
        $debitLabel = 'FavorBank bonus';
    } elseif (strpos($debit, 'ESCROW:') === 0) {
        $debitLabel = 'Escrow';
    } else {
        $debitLabel = $row['debit_name'] ?? $debit;
    }

    if ($credit === 'SYSTEM_BONUS') {
        $creditLabel = 'FavorBank bonus';
    } elseif (strpos($credit, 'ESCROW:') === 0) {
        $creditLabel = 'Escrow';
    } else {
        $creditLabel = $row['credit_name'] ?? $credit;
    }

    $ledger[] = [
        "entry_id" => (int) $row['entry_id'],
        "created_at" => $row['created_at'],
        "txn_ref" => $row['txn_ref'],
        "debit" => $debitLabel,
        "credit" => $creditLabel,
        "amount" => (float) $row['amount'],
        "note" => $row['note']
    ];
}

api_ok($ledger);
?>
