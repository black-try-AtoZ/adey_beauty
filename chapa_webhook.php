<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/chapa.php';

function chapa_webhook_response($status, $message) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['received' => $status === 200, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !chapa_test_mode()) {
    chapa_webhook_response(405, 'Method not allowed.');
}
$rawBody = file_get_contents('php://input');
$signatureHeaders = $_SERVER;
if (function_exists('getallheaders')) {
    $signatureHeaders = array_merge($signatureHeaders, getallheaders());
}
if (!is_string($rawBody) || $rawBody === '' || !chapa_valid_webhook_headers($rawBody, $signatureHeaders)) {
    chapa_webhook_response(401, 'Invalid webhook signature.');
}
$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    chapa_webhook_response(400, 'Invalid webhook payload.');
}
if (isset($payload['mode'])
    && (!is_string($payload['mode']) || strtolower($payload['mode']) !== 'test')) {
    chapa_webhook_response(400, 'Webhook environment mismatch.');
}
$bodyHash = hash('sha256', $rawBody);
$eventType = is_string($payload['event'] ?? null) ? substr($payload['event'], 0, 100) : 'unknown';
$eventCategory = $payload['type'] ?? $payload['webhook_type'] ?? 'transaction';
$merchantReference = is_string($payload['tx_ref'] ?? null)
    ? $payload['tx_ref']
    : (is_string($payload['merchant_reference'] ?? null) ? $payload['merchant_reference'] : '');

if (!in_array($eventCategory, ['transaction', 'payment'], true)) {
    try {
        db()->beginTransaction();
        chapa_record_webhook_event($bodyHash, $merchantReference, $eventType, 'ignored_non_payment');
        db()->commit();
        chapa_webhook_response(200, 'Webhook received.');
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('Chapa webhook receipt could not be recorded.');
        chapa_webhook_response(503, 'Webhook could not be recorded.');
    }
}

$attempt = null;
if ($merchantReference !== '') {
    $stmt = db()->prepare(
        'SELECT a.*,o.user_id AS order_user_id,o.payment_method,o.payment_status AS order_payment_status,o.total_price
         FROM chapa_payment_attempts a JOIN orders o ON o.id=a.order_id
         WHERE a.merchant_reference=?'
    );
    $stmt->execute([$merchantReference]);
    $attempt = $stmt->fetch() ?: null;
}
$providerReference = is_string($payload['reference'] ?? null)
    ? $payload['reference']
    : ($payload['chapa_reference'] ?? null);
if (!$attempt && is_string($providerReference) && $providerReference !== '') {
    $stmt = db()->prepare(
        'SELECT a.*,o.user_id AS order_user_id,o.payment_method,o.payment_status AS order_payment_status,o.total_price
         FROM chapa_payment_attempts a JOIN orders o ON o.id=a.order_id
         WHERE a.chapa_reference=?'
    );
    $stmt->execute([$providerReference]);
    $attempt = $stmt->fetch() ?: null;
}
if (!$attempt) {
    try {
        db()->beginTransaction();
        chapa_record_webhook_event($bodyHash, $merchantReference, $eventType, 'unmatched');
        db()->commit();
        chapa_webhook_response(200, 'Webhook received.');
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('Unmatched Chapa webhook receipt could not be recorded.');
        chapa_webhook_response(503, 'Webhook could not be recorded.');
    }
}
if ($attempt['payment_method'] !== 'Chapa'
    || $attempt['mode'] !== 'test'
    || ($merchantReference !== '' && !hash_equals($attempt['merchant_reference'], $merchantReference))) {
    chapa_webhook_response(400, 'Webhook payment reference mismatch.');
}

try {
    $verification = chapa_verify_payment($attempt['merchant_reference']);
    $result = chapa_apply_verification($attempt, $verification, [
        'body_hash' => $bodyHash,
        'event_type' => $eventType
    ]);
    chapa_webhook_response(200, $result['duplicate'] ? 'Duplicate webhook acknowledged.' : 'Webhook received.');
} catch (Throwable $e) {
    error_log('Chapa webhook verification could not be completed.');
    chapa_webhook_response(503, 'Payment verification is temporarily unavailable.');
}
