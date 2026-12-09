
<?php

require_once __DIR__ . '/../../config/config.php';

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: no-store');

$success = !empty($_SESSION['reset_success']);

unset($_SESSION['reset_success']);

echo json_encode([
    'success' => $success
]);
