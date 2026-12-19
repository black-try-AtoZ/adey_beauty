<?php
require_once 'functions.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Sign out requires a POST request.');
}
verify_csrf();
$cartOwner = $_SESSION['cart_owner_user_id'] ?? null;
$_SESSION = [];
if (is_numeric($cartOwner) && (int)$cartOwner > 0) {
    // The cart remains in the database and is restored when this customer signs in again.
    $_SESSION['cart_owner_user_id'] = (int)$cartOwner;
}
session_regenerate_id(true);
flash('You have signed out.');
redirect('index.php');
