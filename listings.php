
<?php

require_once "db.php";

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

// Confirm user is logged in
$user = current_user($conn);

// Get all available listings
$sql = "
    SELECT
        l.listing_id,
        l.owner_id,
        u.name AS owner_name,
        l.category,
        l.hours,
        l.title,
        l.description,
        l.price
    FROM listings l
    INNER JOIN users u ON l.owner_id = u.user_id
    ORDER BY l.created_at DESC
";

$result = $conn->query($sql);

if (!$result) {
    api_fail("ERR-FB-DB", "Unable to load marketplace listings.", 500);
}

$listings = [];

while ($row = $result->fetch_assoc()) {
    $listings[] = [
        "listing_id" => $row["listing_id"],
        "owner_id" => $row["owner_id"],
        "owner_name" => $row["owner_name"],
        "category" => $row["category"],
        "hours" => (float) $row["hours"],
        "title" => $row["title"],
        "description" => $row["description"],
        "price" => (float) $row["price"]
    ];
}

api_ok($listings);

?>
