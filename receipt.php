<?php
require_once 'functions.php';
require_login();

$receiptId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($receiptId === false) {
    http_response_code(404);
    exit('Receipt not found.');
}

try {
    $stmt = db()->prepare(
        'SELECT r.cloudinary_public_id,r.mime_type,r.file_size_bytes,o.id,o.user_id,o.payment_method,o.payment_status
         FROM payment_receipts r
         JOIN orders o ON o.id=r.order_id
         WHERE r.id=?'
    );
    $stmt->execute([$receiptId]);
    $receipt = $stmt->fetch();
} catch (Throwable $e) {
    error_log('Receipt lookup failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Receipt is temporarily unavailable.');
}

if (!$receipt || !user_order_access($receipt)) {
    http_response_code(404);
    exit('Receipt not found.');
}

$allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
if (!in_array($receipt['mime_type'], $allowedTypes, true) || (int)$receipt['file_size_bytes'] > 5 * 1024 * 1024) {
    http_response_code(404);
    exit('Receipt not found.');
}

try {
    $url = cloudinary_private_download_url($receipt['cloudinary_public_id'], $receipt['mime_type']);
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 30,
            'ignore_errors' => true,
            'header' => "Accept: image/jpeg,image/png,image/webp\r\n"
        ]
    ]);
    $content = @file_get_contents($url, false, $context);
    $status = 0;
    foreach ($http_response_header ?? [] as $responseHeader) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $responseHeader, $match)) {
            $status = (int)$match[1];
        }
    }
    if ($content === false || $status !== 200 || strlen($content) > 5 * 1024 * 1024) {
        throw new RuntimeException('Cloudinary returned an unavailable receipt.');
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $actualMime = $finfo ? finfo_buffer($finfo, $content) : false;
    if ($finfo) finfo_close($finfo);
    $imageInfo = @getimagesizefromstring($content);
    if ($actualMime !== $receipt['mime_type'] || $imageInfo === false || $imageInfo['mime'] !== $actualMime) {
        throw new RuntimeException('Cloudinary returned unexpected receipt content.');
    }
} catch (Throwable $e) {
    error_log('Receipt delivery failed: ' . $e->getMessage());
    http_response_code(502);
    exit('Receipt is temporarily unavailable.');
}

$extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$actualMime];
header('Content-Type: ' . $actualMime);
header('Content-Length: ' . strlen($content));
header('Content-Disposition: inline; filename="receipt.' . $extension . '"');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; sandbox");
echo $content;
