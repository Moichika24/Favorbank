
<?php
require_once "db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

$user = current_user($conn);
$data = get_json_input();

$listingId = trim($data['listing_id'] ?? '');

if ($listingId === '') {
    api_fail("ERR-FB-VAL", "A listing is required.");
}

try {
    $conn->begin_transaction();

    // Lock the consumer's user row to prevent simultaneous bookings
    $stmt = $conn->prepare(
        "SELECT user_id FROM users WHERE user_id = ? FOR UPDATE"
    );
    $stmt->bind_param("s", $user['user_id']);
    $stmt->execute();

    if (!$stmt->get_result()->fetch_assoc()) {
        throw new Exception("User account not found.");
    }

    // Get and lock the selected listing
    $stmt = $conn->prepare(
        "SELECT listing_id, owner_id, title, hours, price
         FROM listings
         WHERE listing_id = ?
         FOR UPDATE"
    );
    $stmt->bind_param("s", $listingId);
    $stmt->execute();

    $listing = $stmt->get_result()->fetch_assoc();

    if (!$listing) {
        throw new Exception("The selected offer no longer exists.");
    }

    if ($listing['owner_id'] === $user['user_id']) {
        throw new Exception("You cannot book your own offer.");
    }

    $amount = (float) $listing['price'];
    $hours = (float) $listing['hours'];

    if ($amount <= 0 || $hours <= 0) {
        throw new Exception("This offer has an invalid price.");
    }

    // Check the consumer's available balance
    $balance = get_balance($conn, $user['user_id']);

    if ($balance < $amount) {
        throw new Exception("Insufficient FT balance.");
    }

    $txnId = 'txn-' . bin2hex(random_bytes(6));
    $txnRef = 'FB-' . strtoupper(bin2hex(random_bytes(5)));

    // Create transaction
    $stmt = $conn->prepare(
        "INSERT INTO transactions
         (txn_id, txn_ref, listing_id, consumer_id, provider_id,
          amount, hours, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'ESCROW_LOCKED')"
    );

    $stmt->bind_param(
        "sssssdd",
        $txnId,
        $txnRef,
        $listing['listing_id'],
        $user['user_id'],
        $listing['owner_id'],
        $amount,
        $hours
    );

    $stmt->execute();

    // Lock the consumer's FT in escrow
    add_ledger(
        $conn,
        $user['user_id'],
        "ESCROW:" . $txnId,
        $amount,
        $txnRef,
        "Booking payment locked in escrow"
    );

    add_audit(
        $conn,
        "BOOKING_CREATED",
        "Booking " . $txnRef . " created.",
        $user['user_id']
    );

    $conn->commit();

    api_ok([
        "transaction_ref" => $txnRef,
        "escrow_amount" => $amount
    ]);

} catch (Throwable $e) {
    $conn->rollback();
    error_log($e->getMessage());

    api_fail(
        "ERR-FB-BOOK",
        $e->getMessage(),
        400
    );
}

?>
