
<?php

require_once "db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

// Get logged-in user
$user = current_user($conn);

// Get submitted offer information
$data = get_json_input();

$title = trim($data['title'] ?? '');
$description = trim($data['description'] ?? '');
$category = trim($data['category'] ?? '');
$hours = filter_var($data['hours'] ?? null, FILTER_VALIDATE_FLOAT);

// Allowed categories from your app.js
$allowedCategories = [
    'Tutoring',
    'Home',
    'Tech',
    'Creative',
    'Care',
    'Other'
];

// Validate information
if (
    $title === '' ||
    strlen($title) > 120 ||
    $description === '' ||
    !in_array($category, $allowedCategories, true) ||
    $hours === false ||
    $hours <= 0 ||
    $hours > 1000
) {
    api_fail(
        "ERR-FB-VAL",
        "Please provide a valid title, description, category and number of hours."
    );
}

// Generate listing ID
$listingId = 'lst-' . bin2hex(random_bytes(6));

// One hour of labor equals one Favor Token
$price = round((float) $hours, 2);

try {

    $stmt = $conn->prepare(
        "INSERT INTO listings
         (listing_id, owner_id, title, description,
          category, hours, price)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "sssssdd",
        $listingId,
        $user['user_id'],
        $title,
        $description,
        $category,
        $hours,
        $price
    );

    $stmt->execute();

    api_ok([
        "listing_id" => $listingId,
        "title" => $title,
        "description" => $description,
        "category" => $category,
        "hours" => (float) $hours,
        "price" => $price,
        "message" => "Offer published successfully."
    ]);

} catch (Throwable $e) {

    error_log($e->getMessage());

    api_fail(
        "ERR-FB-103",
        "Your offer could not be published.",
        500
    );
}

?>