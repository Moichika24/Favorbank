
<?php

require_once "db.php";

// ==========================================
// FAVORBANK USER PROFILE
// ==========================================

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail(
        "ERR-FB-VAL",
        "Invalid request method.",
        405
    );
}

// Get logged-in user
$user = current_user($conn);

$userId = $user['user_id'];

// ==========================================
// 1. GET WALLET BALANCE
// ==========================================

$balance = get_balance($conn, $userId);
$escrow = get_escrow_balance($conn, $userId);

// ==========================================
// 2. GET USER SKILLS
// ==========================================

$stmt = $conn->prepare(
    "SELECT skill
     FROM user_skills
     WHERE user_id = ?
     ORDER BY skill ASC"
);

$stmt->bind_param("s", $userId);
$stmt->execute();

$skillRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$skills = array_column($skillRows, 'skill');

// ==========================================
// 3. GET COMPLETED FAVOR HISTORY
// ==========================================

$stmt = $conn->prepare(
    "SELECT
        t.txn_id,
        t.txn_ref,
        t.consumer_id,
        t.provider_id,
        t.amount,
        t.created_at,
        l.title
     FROM transactions t
     LEFT JOIN listings l
        ON t.listing_id = l.listing_id
     WHERE t.status = 'COMPLETED'
       AND (
            t.consumer_id = ?
            OR t.provider_id = ?
       )
     ORDER BY t.created_at DESC"
);

$stmt->bind_param("ss", $userId, $userId);
$stmt->execute();

$historyRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$history = [];

foreach ($historyRows as $row) {

    $history[] = [
        "txn_id" => $row['txn_id'],
        "txn_ref" => $row['txn_ref'],

        "title" => $row['title'] ?? 'Removed offer',

        "my_role" => $row['consumer_id'] === $userId
            ? "Consumer"
            : "Provider",

        "amount" => (float) $row['amount'],

        "created_at" => $row['created_at']
    ];
}

// ==========================================
// 4. CALCULATE USER BADGES
// ==========================================

$completedCount = count($history);

$badges = ['Early member'];

if ($completedCount >= 1) {
    $badges[] = 'First favor';
}

$gaveCount = 0;

foreach ($history as $item) {

    if ($item['my_role'] === 'Provider') {
        $gaveCount++;
    }

}

if ($gaveCount >= 1) {
    $badges[] = 'Helping hand';
}

if ($completedCount >= 3) {
    $badges[] = 'Trusted neighbor';
}

// ==========================================
// 5. RETURN PROFILE INFORMATION
// ==========================================

api_ok([

    "user_id" => $userId,

    "name" => $user['name'],

    "email" => $user['email'],

    "role" => $user['role'],

    "rating_score" => $user['rating_score'] !== null
        ? (float) $user['rating_score']
        : null,

    "balance" => $balance,

    "escrow" => $escrow,

    "skills" => $skills,

    "badges" => $badges,

    "history" => $history

]);

?>
