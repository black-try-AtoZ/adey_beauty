<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/chapa.php';

function chapa_webhook_response($status, $message) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['received' => $status === 200, 'message' => $message]);
    exit;
}

function chapa_store_ignored_webhook($bodyHash, $merchantReference, $eventType, $result) {
    db()->beginTransaction();
    try {
        $inserted = chapa_record_webhook_event($bodyHash, $merchantReference, $eventType, $result);
        db()->commit();
        return !$inserted;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    chapa_webhook_response(405, 'Method not allowed.');
}

$rawBody = file_get_contents('php://input');
$signatureHeaders = $_SERVER;
if (function_exists('getallheaders')) {
    $signatureHeaders = array_merge($signatureHeaders, getallheaders());
}
if (!is_string($rawBody) || $rawBody === ''
    || !chapa_valid_webhook_headers($rawBody, $signatureHeaders)) {
    chapa_webhook_response(401, 'Invalid webhook signature.');
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    chapa_webhook_response(400, 'Invalid webhook payload.');
}
$mode = chapa_mode();
if ($mode === null
    || (isset($payload['mode']) && (!is_string($payload['mode']) || $payload['mode'] !== $mode))) {
    chapa_webhook_response(400, 'Webhook environment mismatch.');
}

$bodyHash = hash('sha256', $rawBody);
try {
    if (chapa_webhook_event_processed($bodyHash)) {
        chapa_webhook_response(200, 'Duplicate webhook acknowledged.');
    }
} catch (Throwable $e) {
    error_log('Chapa webhook deduplication check failed.');
    chapa_webhook_response(503, 'Webhook could not be processed.');
}
$eventType = is_string($payload['event'] ?? null)
    ? substr($payload['event'], 0, 100)
    : 'unknown';
$webhookType = $payload['webhook_type'] ?? null;
$merchantReference = is_string($payload['merchant_reference'] ?? null)
    ? $payload['merchant_reference']
    : '';
$chapaReference = is_string($payload['chapa_reference'] ?? null)
    ? $payload['chapa_reference']
    : '';

if ($webhookType !== 'payment') {
    try {
        chapa_store_ignored_webhook($bodyHash, $merchantReference, $eventType, 'ignored_non_payment');
        chapa_webhook_response(200, 'Webhook received.');
    } catch (Throwable $e) {
        error_log('Chapa webhook receipt could not be recorded.');
        chapa_webhook_response(503, 'Webhook could not be recorded.');
    }
}

if (chapa_webhook_event_status($payload) === null) {
    chapa_webhook_response(400, 'Unsupported or inconsistent payment event.');
}
if ($merchantReference === '' && $chapaReference === '') {
    chapa_webhook_response(400, 'Payment reference is missing.');
}
$attempt = $merchantReference !== '' ? chapa_attempt_by_reference($merchantReference) : null;
if (!$attempt && $chapaReference !== '') {
    $attempt = chapa_attempt_by_reference($chapaReference, 'chapa_reference');
}
if (!$attempt) {
    try {
        chapa_store_ignored_webhook($bodyHash, $merchantReference, $eventType, 'unmatched');
        chapa_webhook_response(200, 'Webhook received.');
    } catch (Throwable $e) {
        error_log('Unmatched Chapa webhook receipt could not be recorded.');
        chapa_webhook_response(503, 'Webhook could not be recorded.');
    }
}
if ($attempt['payment_method'] !== 'Chapa' || $attempt['mode'] !== $mode) {
    chapa_webhook_response(400, 'Webhook payment details do not match this attempt.');
}
try {
    chapa_validate_webhook_payment($payload, $attempt);
} catch (ChapaVerificationException $e) {
    chapa_webhook_response(400, 'Webhook payment details do not match this attempt.');
}

$verifyReference = $attempt['chapa_reference'] ?: $attempt['merchant_reference'];
try {
    $rawVerificationResponse = chapa_verify_payment($verifyReference);
    $result = chapa_apply_verification($attempt, $rawVerificationResponse, [
        'body_hash' => $bodyHash,
        'event_type' => $eventType
    ]);
    chapa_webhook_response(200, $result['duplicate'] ? 'Duplicate webhook acknowledged.' : 'Webhook received.');
} catch (Throwable $e) {
    error_log('Chapa webhook verification could not be completed.');
    chapa_webhook_response(503, 'Payment verification is temporarily unavailable.');
}
