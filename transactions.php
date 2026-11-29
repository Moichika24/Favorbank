
<?php
require_once "db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

$user = current_user($conn);
$userId = $user['user_id'];

$stmt = $conn->prepare(
    "SELECT
        t.txn_id,
        t.txn_ref,
        t.created_at,
        t.consumer_confirmed,
        t.provider_confirmed,
        t.status,
        t.amount,
        t.hours,
        l.title,
        consumer.name AS consumer_name,
        provider.name AS provider_name,
        t.consumer_id,
        t.provider_id
     FROM transactions t
     LEFT JOIN listings l
        ON t.listing_id = l.listing_id
     INNER JOIN users consumer
        ON t.consumer_id = consumer.user_id
     INNER JOIN users provider
        ON t.provider_id = provider.user_id
     WHERE t.consumer_id = ?
        OR t.provider_id = ?
     ORDER BY t.created_at DESC"
);

$stmt->bind_param("ss", $userId, $userId);
$stmt->execute();

$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$transactions = [];

foreach ($rows as $row) {
    $transactions[] = [
        "txn_id" => $row['txn_id'],
        "txn_ref" => $row['txn_ref'],
        "title" => $row['title'] ?? 'Removed offer',
        "created_at" => $row['created_at'],

        "my_role" => $row['consumer_id'] === $userId
            ? "Consumer"
            : "Provider",

        "consumer_confirmed" =>
            (bool) $row['consumer_confirmed'],

        "provider_confirmed" =>
            (bool) $row['provider_confirmed'],

        "status" => $row['status'],

        "consumer_name" => $row['consumer_name'],
        "provider_name" => $row['provider_name'],

        "amount" => (float) $row['amount'],
        "hours" => (float) $row['hours']
    ];
}

api_ok($transactions);
?>
