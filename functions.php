<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/order_numbers.php';

class PaymentWorkflowException extends RuntimeException {}

function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function money($amount) { return 'ETB ' . number_format((float)$amount, 2); }
function redirect($url) { header('Location: ' . $url); exit; }
/**
 * Resolve the authenticated user from the database once per request.
 * auth_version invalidates old sessions after role changes or password resets.
 */
function current_user() {
    static $loaded = false;
    static $resolvedUser = null;
    if ($loaded) return $resolvedUser;
    $loaded = true;

    $sessionUser = $_SESSION['user'] ?? null;
    if (!is_array($sessionUser) || !isset($sessionUser['id']) || !is_numeric($sessionUser['id'])) return null;

    $stmt = db()->prepare(
        'SELECT id,name,email,role,must_change_password,auth_version FROM users WHERE id=? LIMIT 1'
    );
    $stmt->execute([(int)$sessionUser['id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user']);
        return null;
    }

    // Sessions created before the role migration are required to sign in again.
    if (!isset($sessionUser['auth_version']) || (int)$sessionUser['auth_version'] !== (int)$user['auth_version']) {
        unset($_SESSION['user']);
        return null;
    }
    if (!in_array($user['role'], ['administrator', 'cashier', 'customer'], true)) {
        unset($_SESSION['user']);
        return null;
    }

    $resolvedUser = [
        'id' => (int)$user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'is_admin' => $user['role'] === 'administrator' ? 1 : 0,
        'must_change_password' => (int)$user['must_change_password'],
        'auth_version' => (int)$user['auth_version'],
    ];
    $_SESSION['user'] = $resolvedUser;
    return $resolvedUser;
}
function is_admin() { $user = current_user(); return $user !== null && $user['role'] === 'administrator'; }
function is_cashier() { $user = current_user(); return $user !== null && $user['role'] === 'cashier'; }
function is_customer() { $user = current_user(); return $user !== null && $user['role'] === 'customer'; }
function is_staff() { return is_admin() || is_cashier(); }
function can_review_manual_payments() { return is_staff(); }
function staff_actor_type() { return is_cashier() ? 'cashier' : 'administrator'; }
function require_login() { if (!current_user()) redirect('login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? 'profile.php')); }
function require_customer() { require_login(); if (is_admin()) redirect('admin/index.php'); if (is_cashier()) redirect('admin/payment-approvals.php'); if (!is_customer()) { http_response_code(403); exit('Access denied. Customer account required.'); } }
function require_admin() { require_login(); if (!is_admin()) { http_response_code(403); exit('Access denied. Administrator account required.'); } }
function require_staff() { require_login(); if (!is_staff()) { http_response_code(403); exit('Access denied. Staff account required.'); } }
function require_payment_reviewer() { require_login(); if (!can_review_manual_payments()) { http_response_code(403); exit('Access denied. Payment reviewer account required.'); } }
function csrf_token() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf($json = false) {
    $sessionToken = $_SESSION['csrf'] ?? '';
    $submittedToken = $_POST['csrf'] ?? '';
    $validToken = is_string($sessionToken) && is_string($submittedToken) && hash_equals($sessionToken, $submittedToken);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$validToken) {
        http_response_code(419);
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
        } else {
            exit('Invalid form token. Please go back and try again.');
        }
        exit;
    }
}
function flash($message, $type='success') { $_SESSION['flash'] = ['message'=>$message,'type'=>$type]; }
function show_flash() {
    if (!empty($_SESSION['flash'])) {
        $f=$_SESSION['flash']; unset($_SESSION['flash']);
        echo '<div class="alert alert-'.e($f['type']).'">'.e($f['message']).'</div>';
    }
}
function cart_count() { return array_sum(array_column($_SESSION['cart'] ?? [], 'qty')); }

/** Restore a customer's persistent cart after authentication. Guest carts are merged once. */
function cart_restore_for_user($userId) {
    $userId = (int)$userId;
    if ($userId < 1) return;
    $sessionCart = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
    $cartOwner = isset($_SESSION['cart_owner_user_id']) ? (int)$_SESSION['cart_owner_user_id'] : 0;

    $stmt = db()->prepare('SELECT product_id, quantity FROM customer_cart_items WHERE user_id=?');
    $stmt->execute([$userId]);
    $saved = [];
    foreach ($stmt->fetchAll() as $row) {
        $saved[(int)$row['product_id']] = ['qty' => (int)$row['quantity']];
    }

    // Only merge a guest cart. A cart belonging to a different signed-in account
    // must never leak into the account being opened now.
    if ($cartOwner === 0) {
        foreach ($sessionCart as $productId => $item) {
            $id = filter_var($productId, FILTER_VALIDATE_INT);
            $qty = is_array($item) ? filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT) : false;
            if ($id !== false && $id > 0 && $qty !== false && $qty > 0) {
                $saved[$id]['qty'] = max((int)($saved[$id]['qty'] ?? 0), $qty);
            }
        }
    }

    $_SESSION['cart'] = $saved;
    $_SESSION['cart_owner_user_id'] = $userId;
    cart_persist_for_user_id($userId);
}

/** Persist a cart for a known customer ID. */
function cart_persist_for_user_id($userId) {
    $userId = (int)$userId;
    if ($userId < 1) return;
    $cart = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
    $normalizedCart = [];
    $stockQuery = db()->prepare('SELECT stock FROM products WHERE id=?');
    foreach ($cart as $productId => $item) {
        $id = filter_var($productId, FILTER_VALIDATE_INT);
        $qty = is_array($item) ? filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT) : false;
        if ($id === false || $id < 1 || $qty === false || $qty < 1) continue;
        $stockQuery->execute([$id]);
        $stock = $stockQuery->fetchColumn();
        if ($stock === false || (int)$stock < 1) continue;
        $normalizedCart[$id] = ['qty' => min($qty, (int)$stock, 99)];
    }
    $_SESSION['cart'] = $normalizedCart;
    $cart = $normalizedCart;
    db()->beginTransaction();
    try {
        $delete = db()->prepare('DELETE FROM customer_cart_items WHERE user_id=?');
        $delete->execute([$userId]);
        if ($cart) {
            $insert = db()->prepare('INSERT INTO customer_cart_items(user_id,product_id,quantity) VALUES(?,?,?)');
            foreach ($cart as $productId => $item) {
                $insert->execute([$userId, $productId, $item['qty']]);
            }
        }
        db()->commit();
        $_SESSION['cart_owner_user_id'] = $userId;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

/** Persist the cart for the currently authenticated customer. */
function cart_persist_for_current_user() {
    $user = current_user();
    if (!$user || $user['role'] !== 'customer') return;
    cart_persist_for_user_id((int)$user['id']);
}

function cart_clear_for_current_user() {
    $user = current_user();
    if ($user && $user['role'] === 'customer') {
        $stmt = db()->prepare('DELETE FROM customer_cart_items WHERE user_id=?');
        $stmt->execute([(int)$user['id']]);
    }
    unset($_SESSION['cart']);
}

function cart_items() {
    $cart=$_SESSION['cart'] ?? []; if (!$cart) return [];
    $ids=array_keys($cart); $marks=implode(',',array_fill(0,count($ids),'?'));
    $stmt=db()->prepare("SELECT * FROM products WHERE id IN ($marks)");
    $stmt->execute($ids); $rows=$stmt->fetchAll(); $out=[];
    foreach($rows as $p) { $p['qty']=$cart[$p['id']]['qty']; $out[]=$p; }
    return $out;
}
function db() { global $pdo; return $pdo; }

/** Resolve the client address from the reverse-proxy forwarding header when present. */
function login_client_ip() {
    $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if (is_string($forwarded) && $forwarded !== '') {
        $candidates = explode(',', $forwarded);
        $candidate = trim($candidates[0]);
        if (filter_var($candidate, FILTER_VALIDATE_IP)) return $candidate;
    }
    $remote = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : 'unknown';
}

/** Return stable, privacy-preserving login throttle bucket identifiers. */
function login_rate_limit_keys($email, $ip) {
    $normalizedEmail = strtolower(trim((string)$email));
    $ip = filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    return [
        ['key' => hash('sha256', 'email:' . $normalizedEmail), 'limit' => 10],
        ['key' => hash('sha256', 'ip:' . $ip), 'limit' => 30],
    ];
}

/** Check whether either the account or source IP is temporarily throttled. */
function login_rate_limit_status(array $buckets) {
    $stmt = db()->prepare('SELECT attempt_count, blocked_until, window_started_at FROM auth_login_attempts WHERE bucket_key=? LIMIT 1');
    foreach ($buckets as $bucket) {
        $stmt->execute([$bucket['key']]);
        $row = $stmt->fetch();
        if (!$row) continue;
        if (!empty($row['blocked_until']) && strtotime($row['blocked_until'] . ' UTC') > time()) {
            return max(1, strtotime($row['blocked_until'] . ' UTC') - time());
        }
    }
    return 0;
}

/** Record a failed login in both the email and IP buckets. */
function login_rate_limit_failure(array $buckets) {
    // Bound table growth from arbitrary email/IP combinations.
    db()->exec('DELETE FROM auth_login_attempts WHERE window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)');
    $stmt = db()->prepare(
        'INSERT INTO auth_login_attempts (bucket_key, attempt_count, window_started_at, blocked_until)\n' .
        'VALUES (?, 1, UTC_TIMESTAMP(), NULL)\n' .
        'ON DUPLICATE KEY UPDATE\n' .
        'attempt_count = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), 1, attempt_count + 1),\n' .
        'blocked_until = IF(\n' .
        '  IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), 1, attempt_count + 1) >= ?,\n' .
        '  DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), NULL\n' .
        '),\n' .
        'window_started_at = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), UTC_TIMESTAMP(), window_started_at)'
    );
    foreach ($buckets as $bucket) $stmt->execute([$bucket['key'], $bucket['limit']]);
}

/** Clear both throttle buckets after a successful authentication. */
function login_rate_limit_clear(array $buckets) {
    $stmt = db()->prepare('DELETE FROM auth_login_attempts WHERE bucket_key=?');
    foreach ($buckets as $bucket) $stmt->execute([$bucket['key']]);
}

/** Send a Contact Us notification through Resend; customer submission is retained if mail is unavailable. */
function send_contact_notification(array $message) {
    $apiKey = trim((string)getenv('RESEND_API_KEY'));
    $to = trim((string)getenv('CONTACT_NOTIFICATION_EMAIL'));
    $from = trim((string)getenv('CONTACT_FROM_EMAIL'));
    $fromAddress = $from;
    if (preg_match('/<([^<>]+)>$/', $from, $fromMatch)) $fromAddress = trim($fromMatch[1]);
    if ($apiKey === '' || $to === '' || $from === '' || !filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
        error_log('Contact notification not sent: Resend or contact email configuration is incomplete.');
        return false;
    }
    if (!function_exists('curl_init')) {
        error_log('Contact notification not sent: PHP cURL extension is unavailable.');
        return false;
    }
    $subject = 'Adey Beauty contact: ' . $message['subject'];
    $body = "A customer submitted a message through the Adey Beauty website.\n\n" .
        "Name: {$message['name']}\nEmail: {$message['email']}\nPhone: " . ($message['phone'] ?: 'Not provided') .
        "\nSubject: {$message['subject']}\n\nMessage:\n{$message['message']}\n";
    $payload = [
        'from' => $from,
        'to' => [$to],
        'reply_to' => $message['email'],
        'subject' => $subject,
        'text' => $body,
    ];
    $ch = curl_init('https://api.resend.com/emails');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($response === false || $status < 200 || $status >= 300) {
        error_log('Contact notification delivery failed. HTTP ' . $status . ($error !== '' ? '; transport error.' : '.'));
        return false;
    }
    return true;
}
function order_totals($items,$zone) {
    $subtotal=0; foreach($items as $item) $subtotal += $item['price']*$item['qty'];
    $fees=['addis_core'=>150,'addis_outskirts'=>250,'regional'=>400];
    $shipping=$subtotal>=3000?0:($fees[$zone]??150);
    $tax=round($subtotal*.15,2);
    return ['items'=>$subtotal,'shipping'=>$shipping,'tax'=>$tax,'total'=>$subtotal+$shipping+$tax];
}
function product_image($image) {
    $image = trim((string)$image);
    // Only accept HTTPS Cloudinary URLs as remote product images; local paths
    // continue to resolve through the existing assets directory.
    if ($image !== '' && filter_var($image, FILTER_VALIDATE_URL)) {
        $parts = parse_url($image);
        if (($parts['scheme'] ?? '') === 'https'
            && preg_match('/(^|\.)res\.cloudinary\.com$/i', $parts['host'] ?? '')) {
            return $image;
        }
        return 'assets/images/product-1.jpg';
    }
    return 'assets/' . ltrim($image, '/');
}

function validate_text_input($value, $label, $minLength = 0, $maxLength = 255) {
    if (!is_string($value)) return $label . ' must be text.';
    $value = trim($value);
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if ($length < $minLength) return $label . ' is required.';
    if ($length > $maxLength) return $label . ' must be ' . $maxLength . ' characters or fewer.';
    return null;
}

function validate_product_image_upload($file) {
    if (!is_array($file)) return 'Select a valid product image.';
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) return null; // Existing image can be retained on edit.
    if ($error !== UPLOAD_ERR_OK) return 'Select a valid product image.';
    $tmp = $file['tmp_name'] ?? '';
    $sizeRaw = $file['size'] ?? 0;
    if (!is_string($tmp) || !is_numeric($sizeRaw)) return 'Select a valid product image.';
    $size = (int)$sizeRaw;
    if (!is_uploaded_file($tmp)) return 'Upload the product image from your device.';
    if ($size < 1 || $size > 8 * 1024 * 1024) return 'Product image must be between 1 byte and 8 MB.';
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmp) : false;
    if ($finfo) finfo_close($finfo);
    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    $info = @getimagesize($tmp);
    if (!in_array($mime, $allowed, true) || !$info || ($info['mime'] ?? '') !== $mime) {
        return 'Only valid JPEG, PNG or WebP images are allowed.';
    }
    if (($info[0] ?? 0) < 200 || ($info[1] ?? 0) < 200 || ($info[0] ?? 0) > 8000 || ($info[1] ?? 0) > 8000) {
        return 'Product images must be between 200 and 8000 pixels in each dimension.';
    }
    return ['mime' => $mime];
}

function cloudinary_upload_product_image($tmpFile, $mimeType) {
    if (!cloudinary_configured()) throw new RuntimeException('Product image storage is not configured.');
    $apiKey = trim((string)getenv('CLOUDINARY_API_KEY'));
    $apiSecret = trim((string)getenv('CLOUDINARY_API_SECRET'));
    $timestamp = time();
    $publicId = 'adey-beauty/products/' . bin2hex(random_bytes(16));
    $params = ['public_id' => $publicId, 'timestamp' => $timestamp, 'type' => 'upload'];
    $signature = cloudinary_signature($params, $apiSecret);
    $boundary = '----AdeyProduct' . bin2hex(random_bytes(16));
    $body = '';
    foreach (['api_key' => $apiKey, 'timestamp' => $timestamp, 'public_id' => $publicId, 'type' => 'upload', 'signature' => $signature] as $key => $value) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$key}\"\r\n\r\n{$value}\r\n";
    }
    $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"product-image\"\r\nContent-Type: {$mimeType}\r\n\r\n" . file_get_contents($tmpFile) . "\r\n--{$boundary}--\r\n";
    $context = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: multipart/form-data; boundary={$boundary}\r\n", 'content' => $body, 'timeout' => 35, 'ignore_errors' => true]]);
    $response = @file_get_contents(cloudinary_api_url('image/upload'), false, $context);
    $payload = json_decode((string)$response, true);
    if (!is_array($payload) || empty($payload['secure_url']) || empty($payload['public_id']) || ($payload['resource_type'] ?? '') !== 'image') {
        error_log('Cloudinary product image upload failed: ' . cloudinary_error_summary((string)$response));
        throw new RuntimeException('Product image upload failed. Please try again.');
    }
    return ['url' => (string)$payload['secure_url'], 'public_id' => (string)$payload['public_id']];
}

function cloudinary_delete_product_image($publicId) {
    if (!$publicId || !cloudinary_configured()) return false;
    $timestamp = time();
    $params = ['public_id' => $publicId, 'timestamp' => $timestamp];
    $params['signature'] = cloudinary_signature($params);
    $params['api_key'] = trim((string)getenv('CLOUDINARY_API_KEY'));
    $context = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => http_build_query($params, '', '&', PHP_QUERY_RFC3986), 'timeout' => 15, 'ignore_errors' => true]]);
    $response = @file_get_contents(cloudinary_api_url('image/destroy'), false, $context);
    return (json_decode((string)$response, true)['result'] ?? '') === 'ok';
}
function user_order_access($order) {
    if (is_admin()) return true;
    if (is_cashier()) {
        $orderId = filter_var($order['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($orderId === false) return false;
        if (($order['payment_method'] ?? '') === 'Chapa') {
            if (($order['payment_status'] ?? '') === 'Paid') return false;
            $chapaAttempt = db()->prepare('SELECT id FROM chapa_payment_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1');
            $chapaAttempt->execute([(int)$orderId]);
            return (bool)$chapaAttempt->fetchColumn();
        }
        if (!in_array($order['payment_method'] ?? '', ['Telebirr', 'CBE Birr'], true)
            || ($order['payment_status'] ?? '') !== 'Pending') {
            return false;
        }
        $pendingReceipt = db()->prepare(
            "SELECT id FROM payment_receipts WHERE order_id=? AND review_status='Pending' LIMIT 1"
        );
        $pendingReceipt->execute([(int)$orderId]);
        return (bool)$pendingReceipt->fetchColumn();
    }
    $user = current_user();
    return $user !== null && (int)($order['user_id'] ?? 0) === (int)$user['id'];
}

function payment_settings() {
    $stmt = db()->query('SELECT * FROM payment_settings WHERE id=1');
    return $stmt->fetch() ?: null;
}

function add_payment_audit($orderId, $eventType, $previousStatus, $newStatus, $actorType, $actorId = null, $transactionReference = null, $rejectionReason = null, $metadata = []) {
    $stmt = db()->prepare(
        'INSERT INTO payment_audit_log
         (order_id,event_type,previous_payment_status,new_payment_status,actor_type,actor_id,transaction_reference_id,rejection_reason,metadata_json,event_at)
         VALUES(?,?,?,?,?,?,?,?,?,NOW())'
    );
    $stmt->execute([
        $orderId,
        $eventType,
        $previousStatus,
        $newStatus,
        $actorType,
        $actorId,
        $transactionReference,
        $rejectionReason,
        json_encode($metadata, JSON_UNESCAPED_SLASHES)
    ]);
}

require_once __DIR__ . '/payment_actions.php';

function safe_upload_filename($filename) {
    $filename = basename(str_replace(['\\', "\0"], '/', (string)$filename));
    $filename = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename);
    $filename = trim((string)$filename, '._');
    if ($filename === '') $filename = 'receipt';
    return substr($filename, 0, 255);
}

function validate_receipt_upload($file) {
    if (!is_array($file)) return 'Please select a valid receipt image.';
    $error = filter_var($file['error'] ?? UPLOAD_ERR_NO_FILE, FILTER_VALIDATE_INT);
    if ($error === false) return 'Please select a valid receipt image.';
    if ($error !== UPLOAD_ERR_OK) {
        return 'Please select a valid receipt image.';
    }
    $tmp = $file['tmp_name'] ?? '';
    $sizeRaw = $file['size'] ?? 0;
    if (!is_string($tmp) || !is_numeric($sizeRaw)) return 'Please select a valid receipt image.';
    $size = (int)$sizeRaw;
    $limit = 5 * 1024 * 1024;
    if (!is_uploaded_file($tmp)) return 'Please upload a receipt file from your device.';
    if ($size < 1 || $size > $limit) return 'Receipt image must be between 1 byte and 5 MB.';

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $actualMime = $finfo ? finfo_file($finfo, $tmp) : false;
    if ($finfo) finfo_close($finfo);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];
    if (!is_string($actualMime) || !isset($allowed[$actualMime])) {
        return 'Only JPEG, PNG, and WebP receipt images are allowed.';
    }
    $info = @getimagesize($tmp);
    if ($info === false || !isset($allowed[$info['mime']]) || $actualMime !== $info['mime']) {
        return 'The uploaded file is not a valid receipt image.';
    }
    return [
        'mime' => $actualMime,
        'extension' => $allowed[$actualMime],
        'filename' => safe_upload_filename($file['name'] ?? 'receipt')
    ];
}

function cloudinary_configured() {
    foreach (['CLOUDINARY_CLOUD_NAME', 'CLOUDINARY_API_KEY', 'CLOUDINARY_API_SECRET'] as $name) {
        $value = getenv($name);
        if ($value === false || trim($value) === '') return false;
    }
    return true;
}

function cloudinary_api_url($path) {
    $base = 'https://api.cloudinary.com/v1_1/' . rawurlencode(trim((string)getenv('CLOUDINARY_CLOUD_NAME')));
    if (getenv('APP_ENV') === 'test') {
        $testBase = getenv('CLOUDINARY_TEST_API_BASE_URL');
        if ($testBase !== false && $testBase !== '') {
            $parts = parse_url($testBase);
            if (!is_array($parts)
                || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                || !in_array(strtolower($parts['host'] ?? ''), ['127.0.0.1', 'localhost', '::1'], true)) {
                throw new RuntimeException('Test Cloudinary endpoint must use loopback.');
            }
            $base = rtrim($testBase, '/');
        }
    }
    return $base . '/' . ltrim($path, '/');
}

function cloudinary_upload_receipt($tmpFile, $mimeType, $orderId) {
    if (!cloudinary_configured()) {
        throw new PaymentWorkflowException('Receipt upload service is not configured. Please contact the store.');
    }

    $apiKey = trim((string)getenv('CLOUDINARY_API_KEY'));
    $apiSecret = trim((string)getenv('CLOUDINARY_API_SECRET'));
    $timestamp = time();
    $publicId = 'adey-beauty/receipts/order-' . $orderId . '-' . bin2hex(random_bytes(12));

    $signedParams = [
        'public_id' => $publicId,
        'timestamp' => $timestamp,
        'type' => 'authenticated'
    ];
    $signature = cloudinary_signature($signedParams, $apiSecret);

    $boundary = '----AdEy' . bin2hex(random_bytes(16));
    $body = '';
    $body .= "--{$boundary}\r\n";
    $body .= 'Content-Disposition: form-data; name="api_key"' . "\r\n\r\n" . $apiKey . "\r\n";
    $body .= "--{$boundary}\r\n";
    $body .= 'Content-Disposition: form-data; name="timestamp"' . "\r\n\r\n" . $timestamp . "\r\n";
    $body .= "--{$boundary}\r\n";
    $body .= 'Content-Disposition: form-data; name="public_id"' . "\r\n\r\n" . $publicId . "\r\n";
    $body .= "--{$boundary}\r\n";
    $body .= 'Content-Disposition: form-data; name="type"' . "\r\n\r\n" . 'authenticated' . "\r\n";
    $body .= "--{$boundary}\r\n";
    $body .= 'Content-Disposition: form-data; name="signature"' . "\r\n\r\n" . $signature . "\r\n";
    $body .= "--{$boundary}\r\n";
    $body .= 'Content-Disposition: form-data; name="file"; filename="receipt"' . "\r\n";
    $body .= 'Content-Type: ' . $mimeType . "\r\n\r\n";
    $body .= file_get_contents($tmpFile);
    $body .= "\r\n--{$boundary}--\r\n";

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: multipart/form-data; boundary={$boundary}\r\n",
            'content' => $body,
            'timeout' => 30,
            'ignore_errors' => true
        ]
    ]);
    $response = @file_get_contents(
        cloudinary_api_url('image/upload'),
        false,
        $context
    );
    if ($response === false) throw new PaymentWorkflowException('Receipt upload could not be completed. Please try again.');

    $payload = json_decode($response, true);
    if (!is_array($payload) || empty($payload['public_id']) || empty($payload['secure_url'])) {
        error_log('Cloudinary receipt upload failed: ' . cloudinary_error_summary($response));
        throw new PaymentWorkflowException('Receipt upload could not be completed. Please try again.');
    }
    return [
        'public_id' => (string)$payload['public_id'],
        'secure_url' => (string)$payload['secure_url']
    ];
}

function cloudinary_signature(array $params, $apiSecret = null) {
    $apiSecret = $apiSecret ?? trim((string)getenv('CLOUDINARY_API_SECRET'));
    ksort($params, SORT_STRING);
    $serialized = [];
    foreach ($params as $key => $value) {
        if ($value === null || $value === '') continue;
        $serialized[] = $key . '=' . str_replace('&', '%26', (string)$value);
    }
    return sha1(implode('&', $serialized) . $apiSecret);
}

function cloudinary_error_summary($response) {
    $payload = json_decode((string)$response, true);
    $message = is_array($payload) ? (string)($payload['error']['message'] ?? 'unexpected response') : 'invalid response';
    return substr(preg_replace('/[\r\n\x00-\x1F]+/', ' ', $message), 0, 300);
}

function cloudinary_private_download_url($publicId, $mimeType) {
    if (!cloudinary_configured()) {
        throw new PaymentWorkflowException('Receipt service is unavailable.');
    }
    $formats = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($formats[$mimeType])) throw new PaymentWorkflowException('Receipt format is unsupported.');

    $timestamp = time();
    $params = [
        'expires_at' => $timestamp + 60,
        'format' => $formats[$mimeType],
        'public_id' => $publicId,
        'timestamp' => $timestamp,
        'type' => 'authenticated'
    ];
    $params['signature'] = cloudinary_signature($params);
    $params['api_key'] = trim((string)getenv('CLOUDINARY_API_KEY'));
    return cloudinary_api_url('image/download') . '?'
        . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function cloudinary_delete_receipt($publicId) {
    if (!cloudinary_configured()) return false;
    $timestamp = time();
    $params = [
        'public_id' => $publicId,
        'timestamp' => $timestamp
    ];
    $params['signature'] = cloudinary_signature($params);
    $params['api_key'] = trim((string)getenv('CLOUDINARY_API_KEY'));
    $body = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $body,
            'timeout' => 15,
            'ignore_errors' => true
        ]
    ]);
    $url = cloudinary_api_url('image/authenticated/destroy');
    $response = @file_get_contents($url, false, $context);
    if ($response === false || (json_decode($response, true)['result'] ?? '') !== 'ok') {
        error_log('Cloudinary receipt cleanup failed.');
        return false;
    }
    return true;
}

function cloudinary_change_receipt_type($publicId, $fromType = 'upload') {
    if (!cloudinary_configured()) {
        throw new PaymentWorkflowException('Cloudinary is not configured.');
    }
    $timestamp = time();
    $params = [
        'from_public_id' => $publicId,
        'to_public_id' => $publicId,
        'to_type' => 'authenticated',
        'timestamp' => $timestamp,
        'invalidate' => '1'
    ];
    $params['signature'] = cloudinary_signature($params);
    $params['api_key'] = trim((string)getenv('CLOUDINARY_API_KEY'));
    $body = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $body,
            'timeout' => 30,
            'ignore_errors' => true
        ]
    ]);
    $typePath = $fromType === 'upload' ? '' : '/' . rawurlencode($fromType);
    $url = cloudinary_api_url('image' . $typePath . '/rename');
    $response = @file_get_contents($url, false, $context);
    $payload = json_decode((string)$response, true);
    if (!is_array($payload)
        || ($payload['public_id'] ?? null) !== $publicId
        || ($payload['resource_type'] ?? null) !== 'image') {
        $reason = is_array($payload)
            ? 'Cloudinary did not confirm the expected public ID and image resource type.'
            : cloudinary_error_summary((string)$response);
        throw new PaymentWorkflowException('Cloudinary receipt type change was not confirmed: ' . $reason);
    }
    return $payload;
}

function cloudinary_receipt_resource($publicId, $type) {
    if (!cloudinary_configured()) {
        throw new PaymentWorkflowException('Cloudinary is not configured.');
    }
    if (!in_array($type, ['upload', 'authenticated'], true)) {
        throw new InvalidArgumentException('Unsupported Cloudinary receipt delivery type.');
    }

    $encodedPublicId = implode('/', array_map('rawurlencode', explode('/', $publicId)));
    $url = cloudinary_api_url(
        'resources/image/' . rawurlencode($type) . '/' . $encodedPublicId
    );
    $apiKey = trim((string)getenv('CLOUDINARY_API_KEY'));
    $apiSecret = trim((string)getenv('CLOUDINARY_API_SECRET'));
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => "Authorization: Basic " . base64_encode($apiKey . ':' . $apiSecret) . "\r\n",
            'timeout' => 20,
            'ignore_errors' => true
        ]
    ]);
    $response = @file_get_contents($url, false, $context);
    $status = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $match)) {
            $status = (int)$match[1];
        }
    }

    if ($status === 404) return null;
    if ($response === false || $status < 200 || $status >= 300) {
        throw new PaymentWorkflowException(
            'Cloudinary Admin API receipt verification failed: ' . cloudinary_error_summary((string)$response)
        );
    }

    $payload = json_decode($response, true);
    if (!is_array($payload)) {
        throw new PaymentWorkflowException('Cloudinary Admin API returned invalid receipt verification JSON.');
    }
    return $payload;
}


// Enforce first-login password changes on every PHP route, not just the dashboard.
// Password change and sign-out are the two permitted authenticated exceptions.
if (PHP_SAPI !== 'cli' && isset($_SESSION['user']['id'])) {
    $currentScript = basename(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: '');
    if (!in_array($currentScript, ['change_password.php', 'logout.php'], true)) {
        $authenticatedUser = current_user();
        if ($authenticatedUser && !empty($authenticatedUser['must_change_password'])) {
            redirect('change_password.php');
        }
    }
}
