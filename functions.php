<?php
require_once __DIR__ . '/config.php';

class PaymentWorkflowException extends RuntimeException {}

function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function money($amount) { return 'ETB ' . number_format((float)$amount, 2); }
function redirect($url) { header('Location: ' . $url); exit; }
function current_user() { return $_SESSION['user'] ?? null; }
function is_admin() { return !empty($_SESSION['user']['is_admin']); }
function require_login() { if (!current_user()) redirect('login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? 'profile.php')); }
function require_admin() { require_login(); if (!is_admin()) { http_response_code(403); exit('Access denied. Administrator account required.'); } }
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
function cart_items() {
    $cart=$_SESSION['cart'] ?? []; if (!$cart) return [];
    $ids=array_keys($cart); $marks=implode(',',array_fill(0,count($ids),'?'));
    $stmt=db()->prepare("SELECT * FROM products WHERE id IN ($marks)");
    $stmt->execute($ids); $rows=$stmt->fetchAll(); $out=[];
    foreach($rows as $p) { $p['qty']=$cart[$p['id']]['qty']; $out[]=$p; }
    return $out;
}
function db() { global $pdo; return $pdo; }
function order_totals($items,$zone) {
    $subtotal=0; foreach($items as $item) $subtotal += $item['price']*$item['qty'];
    $fees=['addis_core'=>150,'addis_outskirts'=>250,'regional'=>400];
    $shipping=$subtotal>=3000?0:($fees[$zone]??150);
    $tax=round($subtotal*.15,2);
    return ['items'=>$subtotal,'shipping'=>$shipping,'tax'=>$tax,'total'=>$subtotal+$shipping+$tax];
}
function product_image($image) {
    $image=ltrim((string)$image,'/');
    return 'assets/'.$image;
}
function user_order_access($order) {
    return is_admin() || ((int)$order['user_id'] === (int)(current_user()['id'] ?? 0));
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
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        return 'Please select a valid receipt image.';
    }
    $tmp = $file['tmp_name'] ?? '';
    $size = (int)($file['size'] ?? 0);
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
