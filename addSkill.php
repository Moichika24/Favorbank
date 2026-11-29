
<?php

require_once "db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_fail("ERR-FB-VAL", "Invalid request method.", 405);
}

// Check logged-in user
$user = current_user($conn);

// Get skill
$data = get_json_input();
$skill = trim($data['skill'] ?? '');

if ($skill === '' || strlen($skill) > 30) {
    api_fail(
        "ERR-FB-VAL",
        "Enter a skill with a maximum of 30 characters."
    );
}

// Insert skill without creating duplicates
$stmt = $conn->prepare(
    "INSERT IGNORE INTO user_skills (user_id, skill)
     VALUES (?, ?)"
);

$stmt->bind_param(
    "ss",
    $user['user_id'],
    $skill
);

$stmt->execute();

api_ok([
    "message" => "Skill added successfully.",
    "skill" => $skill
]);

?>