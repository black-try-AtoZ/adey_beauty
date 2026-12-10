<?php

require_once __DIR__ . '/../chapa.php';

class MockWebhookStatement {
    private $database;
    private $sql;
    private $row = null;
    private $column = null;

    public function __construct($database, $sql) {
        $this->database = $database;
        $this->sql = $sql;
    }

    public function execute(array $values) {
        $this->database->lastRowCount = 0;
        if (strpos($this->sql, 'INSERT IGNORE INTO chapa_webhook_events') !== false) {
            $hash = $values[0];
            $this->database->inserted = !isset($this->database->hashes[$hash]);
            if ($this->database->inserted) {
                $this->database->hashes[$hash] = [
                    'merchant_reference' => $values[1],
                    'event_type' => $values[2],
                    'processing_result' => $values[3]
                ];
                $this->database->lastRowCount = 1;
            }
        } elseif (strpos($this->sql, 'SELECT user_id,payment_status,total_price,payment_method FROM orders') !== false) {
            $this->row = $this->database->orders[$values[0]] ?? null;
        } elseif (strpos($this->sql, 'SELECT * FROM chapa_payment_attempts WHERE id=? FOR UPDATE') !== false) {
            $this->row = $this->database->attempts[$values[0]] ?? null;
        } elseif (strpos($this->sql, 'SELECT id FROM chapa_payment_attempts WHERE order_id=?') !== false) {
            $ids = [];
            foreach ($this->database->attempts as $attempt) {
                if ((int)$attempt['order_id'] === (int)$values[0]) $ids[] = (int)$attempt['id'];
            }
            $this->column = $ids ? max($ids) : false;
        } elseif (strpos($this->sql, 'UPDATE chapa_payment_attempts') !== false) {
            $attemptId = (int)$values[2];
            $attempt = $this->database->attempts[$attemptId] ?? null;
            if ($attempt && $attempt['status'] !== 'SUCCESS') {
                $attempt['status'] = $values[0];
                if ($values[1] !== null) $attempt['chapa_reference'] = $values[1];
                $this->database->attempts[$attemptId] = $attempt;
                $this->database->lastRowCount = 1;
            }
        } elseif (strpos($this->sql, "UPDATE orders SET payment_status='Paid'") !== false) {
            $orderId = (int)$values[1];
            if (isset($this->database->orders[$orderId])
                && $this->database->orders[$orderId]['payment_status'] !== 'Paid') {
                $this->database->orders[$orderId]['payment_status'] = 'Paid';
                $this->database->orders[$orderId]['transaction_reference'] = $values[0];
                $this->database->lastRowCount = 1;
            }
        } elseif (strpos($this->sql, 'UPDATE orders SET payment_status=?') !== false) {
            $orderId = (int)$values[1];
            if (isset($this->database->orders[$orderId])
                && $this->database->orders[$orderId]['payment_status'] !== 'Paid'
                && $this->database->orders[$orderId]['payment_status'] !== $values[0]) {
                $this->database->orders[$orderId]['payment_status'] = $values[0];
                $this->database->lastRowCount = 1;
            }
        } elseif (strpos($this->sql, 'INSERT INTO payment_audit_log') !== false) {
            $this->database->audits[] = [
                'order_id' => $values[0],
                'event_type' => $values[1],
                'previous_status' => $values[2],
                'new_status' => $values[3],
                'metadata' => json_decode($values[8], true)
            ];
            $this->database->lastRowCount = 1;
        } elseif (strpos($this->sql, 'UPDATE chapa_webhook_events SET processing_result=?') !== false) {
            $hash = $values[1];
            if (isset($this->database->hashes[$hash])) {
                $this->database->hashes[$hash]['processing_result'] = $values[0];
                $this->database->lastRowCount = 1;
            }
        } else {
            throw new RuntimeException('Unexpected mock SQL: ' . $this->sql);
        }
    }

    public function fetch() {
        return $this->row;
    }

    public function fetchColumn() {
        return $this->column;
    }

    public function rowCount() {
        return $this->database->lastRowCount;
    }
}

class MockWebhookDatabase {
    public $hashes = [];
    public $inserted = false;
    public $orders = [];
    public $attempts = [];
    public $audits = [];
    public $lockQueries = [];
    public $transactionCount = 0;
    public $commitCount = 0;
    public $lastRowCount = 0;
    private $transactionSnapshot = null;

    public function prepare($sql) {
        if (strpos($sql, 'FOR UPDATE') !== false) $this->lockQueries[] = $sql;
        return new MockWebhookStatement($this, $sql);
    }

    public function beginTransaction() {
        $this->transactionSnapshot = serialize([
            $this->hashes,
            $this->orders,
            $this->attempts,
            $this->audits
        ]);
        $this->transactionCount++;
        return true;
    }

    public function commit() {
        $this->transactionSnapshot = null;
        $this->commitCount++;
        return true;
    }

    public function rollBack() {
        if ($this->transactionSnapshot !== null) {
            [$this->hashes, $this->orders, $this->attempts, $this->audits] = unserialize($this->transactionSnapshot);
            $this->transactionSnapshot = null;
        }
        return true;
    }

    public function inTransaction() {
        return $this->transactionSnapshot !== null;
    }
}

function db() {
    global $mockWebhookDatabase;
    return $mockWebhookDatabase;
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

function assert_chapa_test($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expect_chapa_verification_error($response, $attempt, $expectedCode) {
    try {
        chapa_validate_verification($response, $attempt);
    } catch (ChapaVerificationException $e) {
        assert_chapa_test($e->getMessage() === $expectedCode, 'Unexpected verification failure: ' . $e->getMessage());
        return;
    }
    throw new RuntimeException('Expected verification failure: ' . $expectedCode);
}

putenv('APP_ENV=test');
putenv('CHAPA_MODE=test');
putenv('CHAPA_TEST_SECRET_KEY=mock_test_key_not_a_credential');
putenv('CHAPA_SECRET_KEY=mock_live_key_must_not_be_used');
putenv('CHAPA_WEBHOOK_SECRET=mock_webhook_secret_not_a_credential');
putenv('CHAPA_TEST_API_BASE_URL=http://127.0.0.1:8765');
putenv('APP_URL=http://localhost/lumina-cosmetics-php2');

putenv('CHAPA_TEST_API_BASE_URL');
assert_chapa_test(chapa_api_base_url() === 'https://api.chapa.co', 'The documented Chapa API host was not selected.');
putenv('CHAPA_TEST_API_BASE_URL=http://127.0.0.1:8765');
assert_chapa_test(chapa_configured(), 'Mock Test Mode configuration should be accepted.');
assert_chapa_test(chapa_checkout_available(), 'A valid local callback URL should enable checkout.');
assert_chapa_test(chapa_amount_minor('123.45') === 12345, 'ETB was not converted to integer cents.');
assert_chapa_test(chapa_amount_minor('1') === 100, 'Whole ETB amount was not converted correctly.');
assert_chapa_test(chapa_amount_minor('100') === 10000, 'ETB 100 was not converted to integer cents.');
assert_chapa_test(chapa_amount_minor('1234567.89') === 123456789, 'Large ETB amount was not converted to integer cents.');
assert_chapa_test(chapa_amount_minor(123.45) === 12345, 'A JSON decimal amount was not converted exactly.');
assert_chapa_test(chapa_amount_api_value(100) === 1, 'ETB 1 was not represented in ordinary units.');
assert_chapa_test(chapa_amount_api_value(10000) === 100, 'ETB 100 was represented in minor units.');
assert_chapa_test(chapa_amount_api_value(12345) === '123.45', 'A decimal ETB amount was not represented exactly.');
assert_chapa_test(chapa_amount_api_value(123456789) === '1234567.89', 'A large ETB amount was not represented in ordinary units.');
assert_chapa_test(chapa_phone_number('0912345678') === '0912345678', 'Local Ethiopian mobile number was changed.');
assert_chapa_test(chapa_phone_number('0712345678') === '0712345678', 'A local 07 phone number was rejected.');
assert_chapa_test(chapa_phone_number('+251 91 234 5678') === '0912345678', 'An international Ethiopian number was not normalized to the documented format.');
assert_chapa_test(chapa_phone_number('invalid') === null, 'An invalid phone number should not be sent to Chapa.');
foreach (['0.99', '1.001', '-1.00', '1,000.00'] as $invalidAmount) {
    try {
        chapa_amount_minor($invalidAmount);
        throw new RuntimeException('Invalid amount was accepted: ' . $invalidAmount);
    } catch (ChapaException $e) {
        assert_chapa_test($e->getMessage() !== '', 'Invalid amount error must be explicit.');
    }
}

$merchantReference = chapa_new_merchant_reference();
$idempotencyKey = chapa_new_idempotency_key();
$payload = [
    'amount' => '123.45',
    'currency' => 'ETB',
    'email' => 'customer@example.com',
    'first_name' => 'Example',
    'last_name' => 'Customer',
    'phone_number' => '0912345678',
    'tx_ref' => $merchantReference,
    'callback_url' => 'http://localhost/lumina-cosmetics-php2/chapa_webhook.php',
    'return_url' => 'http://localhost/lumina-cosmetics-php2/chapa_return.php?ref=' . $merchantReference
];
$capturedRequest = null;
$initialized = chapa_initialize_payment(
    $payload,
    $idempotencyKey,
    static function ($method, $url, $headers, $body) use (&$capturedRequest) {
        $capturedRequest = [$method, $url, $headers, json_decode($body, true)];
        return [
            'status' => 200,
            'body' => json_encode([
                'status' => 'success',
                'data' => [
                    'checkout_url' => 'https://checkout.chapa.co/checkout/payment/mock-reference',
                    'reference' => 'mock-reference'
                ]
            ])
        ];
    }
);
assert_chapa_test($capturedRequest[0] === 'POST', 'Hosted initialization must use POST.');
assert_chapa_test($capturedRequest[1] === 'http://127.0.0.1:8765/v1/transaction/initialize', 'Initialization used the wrong endpoint.');
assert_chapa_test($capturedRequest[2]['Idempotency-Key'] === $idempotencyKey, 'Initialization did not send its idempotency key.');
assert_chapa_test(
    $capturedRequest[2]['Authorization'] === 'Bearer ' . getenv('CHAPA_TEST_SECRET_KEY'),
    'Initialization did not use the Test Mode Bearer secret.'
);
assert_chapa_test($capturedRequest[2]['Content-Type'] === 'application/json', 'Initialization did not send JSON.');
assert_chapa_test($capturedRequest[2]['Authorization'] === 'Bearer mock_test_key_not_a_credential', 'Mock authorization header was not sent server-side.');
assert_chapa_test(
    $capturedRequest[3]['amount'] === '123.45'
        && $capturedRequest[3]['currency'] === 'ETB'
        && $capturedRequest[3]['email'] === 'customer@example.com'
        && $capturedRequest[3]['first_name'] === 'Example'
        && $capturedRequest[3]['last_name'] === 'Customer'
        && $capturedRequest[3]['phone_number'] === '0912345678'
        && $capturedRequest[3]['tx_ref'] === $merchantReference
        && $capturedRequest[3]['callback_url'] === $payload['callback_url']
        && $capturedRequest[3]['return_url'] === $payload['return_url'],
    'Initialization did not send the documented customer, amount, reference, or callback fields.'
);
assert_chapa_test($initialized['checkout_url'] === 'https://checkout.chapa.co/checkout/payment/mock-reference', 'Hosted checkout URL was not returned.');
assert_chapa_test($initialized['chapa_reference'] === 'mock-reference', 'Provider payment reference was not returned.');
$testSecret = substr($capturedRequest[2]['Authorization'], strlen('Bearer '));
assert_chapa_test(
    strpos($capturedRequest[1], $testSecret) === false
        && strpos(json_encode($capturedRequest[3]), $testSecret) === false
        && strpos($initialized['checkout_url'], $testSecret) === false,
    'The Test Mode secret was exposed outside the server-side authorization header.'
);

foreach ([
    ['status' => 'success', 'data' => []],
    [
        'status' => 'success',
        'data' => ['checkout_url' => 'https://attacker.example/checkout']
    ]
] as $invalidInitializationResponse) {
    try {
        chapa_initialize_payment(
            $payload,
            chapa_new_idempotency_key(),
            static function () use ($invalidInitializationResponse) {
                return ['status' => 200, 'body' => json_encode($invalidInitializationResponse)];
            }
        );
        throw new RuntimeException('An invalid Chapa checkout response was accepted.');
    } catch (ChapaException $e) {
        assert_chapa_test($e->getMessage() !== '', 'Invalid checkout response failed without an explicit error.');
    }
}

$verifiedResponse = [
    'status' => 'success',
    'data' => [
        'tx_ref' => $merchantReference,
        'reference' => 'mock-reference',
        'amount' => 123.45,
        'currency' => 'ETB',
        'status' => 'success',
        'mode' => 'test'
    ]
];
$attempt = [
    'merchant_reference' => $merchantReference,
    'chapa_reference' => 'mock-reference',
    'amount_minor' => 12345,
    'total_price' => '123.45',
    'currency' => 'ETB',
    'mode' => 'test'
];
$normalized = chapa_validate_verification($verifiedResponse, $attempt);
assert_chapa_test($normalized['status'] === 'SUCCESS', 'A successful verification was not accepted.');
$verificationWithoutMode = $verifiedResponse;
unset($verificationWithoutMode['data']['mode']);
assert_chapa_test(
    chapa_validate_verification($verificationWithoutMode, $attempt)['status'] === 'SUCCESS',
    'A response without the optional mode field was rejected.'
);

$verifyRequest = null;
chapa_verify_payment(
    $merchantReference,
    static function ($method, $url, $headers, $body) use (&$verifyRequest) {
        $verifyRequest = [$method, $url, $headers, $body];
        return ['status' => 200, 'body' => json_encode(['status' => 'success', 'data' => []])];
    }
);
assert_chapa_test($verifyRequest[0] === 'GET', 'Payment verification must use GET.');
assert_chapa_test(
    $verifyRequest[1] === 'http://127.0.0.1:8765/v1/transaction/verify/' . rawurlencode($merchantReference),
    'Payment verification used the wrong endpoint.'
);
assert_chapa_test(
    $verifyRequest[2]['Authorization'] === 'Bearer ' . getenv('CHAPA_TEST_SECRET_KEY')
        && $verifyRequest[3] === null,
    'Verification did not use the Test Mode Bearer secret with an empty GET body.'
);

$wrongAmount = $verifiedResponse;
$wrongAmount['data']['amount'] = 123.44;
expect_chapa_verification_error($wrongAmount, $attempt, 'amount_mismatch');
$wrongCurrency = $verifiedResponse;
$wrongCurrency['data']['currency'] = 'USD';
expect_chapa_verification_error($wrongCurrency, $attempt, 'currency_mismatch');
$wrongMerchantReference = $verifiedResponse;
$wrongMerchantReference['data']['tx_ref'] = 'another-reference';
expect_chapa_verification_error($wrongMerchantReference, $attempt, 'merchant_reference_mismatch');
$wrongMode = $verifiedResponse;
$wrongMode['data']['mode'] = 'live';
expect_chapa_verification_error($wrongMode, $attempt, 'mode_mismatch');
$changedOrderTotal = $attempt;
$changedOrderTotal['total_price'] = '123.46';
expect_chapa_verification_error($verifiedResponse, $changedOrderTotal, 'expected_amount_mismatch');
$wrongProviderReference = $verifiedResponse;
$wrongProviderReference['data']['reference'] = 'another-provider-reference';
expect_chapa_verification_error($wrongProviderReference, $attempt, 'payment_reference_mismatch');
$missingProviderReference = $verifiedResponse;
unset($missingProviderReference['data']['reference']);
expect_chapa_verification_error($missingProviderReference, $attempt, 'payment_reference_mismatch');
$failedTopLevelResponse = $verifiedResponse;
$failedTopLevelResponse['status'] = 'failed';
expect_chapa_verification_error($failedTopLevelResponse, $attempt, 'invalid_response');

foreach ([
    'pending' => 'Pending',
    'failed' => 'Failed',
    'cancelled' => 'Cancelled',
    'incomplete' => 'Incomplete'
] as $providerStatus => $orderStatus) {
    $response = $verifiedResponse;
    $response['data']['status'] = $providerStatus;
    $state = chapa_validate_verification($response, $attempt);
    assert_chapa_test($state['status'] === strtoupper($providerStatus), 'Provider status was not preserved: ' . $providerStatus);
    assert_chapa_test(chapa_order_payment_state($state['status']) === $orderStatus, 'Order status mapping was incorrect: ' . $providerStatus);
}
assert_chapa_test(chapa_retryable_attempt_status('FAILED'), 'A failed attempt should allow retry.');
assert_chapa_test(!chapa_retryable_attempt_status('PENDING'), 'A pending attempt must not create another attempt.');
assert_chapa_test(!chapa_retryable_attempt_status('SUCCESS'), 'A successful attempt must not allow retry.');
assert_chapa_test(chapa_attempt_reuses_idempotency_key('PENDING'), 'An active payment must reuse its existing attempt.');
assert_chapa_test(chapa_attempt_reuses_idempotency_key('INITIALIZATION_FAILED'), 'An uncertain initialization must reuse its idempotency key.');
assert_chapa_test(!chapa_attempt_reuses_idempotency_key('FAILED'), 'A verified failed payment should use a new attempt on retry.');
assert_chapa_test(chapa_customer_owns_order(12, 12), 'The owner was not recognized.');
assert_chapa_test(!chapa_customer_owns_order(12, 13), 'A different customer was incorrectly authorized.');

$rawBody = '{"type":"transaction","event":"charge.success","tx_ref":"' . $merchantReference . '"}';
$signature = hash_hmac('sha256', $rawBody, 'mock_webhook_secret_not_a_credential');
assert_chapa_test(chapa_valid_webhook_signature($rawBody, $signature), 'A correct raw-body webhook signature was rejected.');
assert_chapa_test(!chapa_valid_webhook_signature($rawBody, strtoupper($signature)), 'A non-canonical webhook signature was accepted.');
assert_chapa_test(!chapa_valid_webhook_signature($rawBody, ''), 'A missing webhook signature was accepted.');
assert_chapa_test(
    chapa_valid_webhook_headers($rawBody, ['HTTP_X_CHAPA_SIGNATURE' => $signature]),
    'A valid normalized x-chapa-signature header was rejected.'
);
assert_chapa_test(
    chapa_valid_webhook_headers($rawBody, ['x-chapa-signature' => $signature]),
    'A valid raw x-chapa-signature header name was rejected.'
);
$chapaSignature = hash_hmac(
    'sha256',
    'mock_webhook_secret_not_a_credential',
    'mock_webhook_secret_not_a_credential'
);
assert_chapa_test(
    chapa_valid_webhook_headers($rawBody, ['HTTP_CHAPA_SIGNATURE' => $chapaSignature]),
    'A valid normalized chapa-signature header was rejected.'
);
assert_chapa_test(
    chapa_valid_webhook_headers($rawBody, [
        'HTTP_CHAPA_SIGNATURE' => $chapaSignature,
        'HTTP_X_CHAPA_SIGNATURE' => 'invalid'
    ]),
    'A valid chapa-signature was rejected when the other signature header was invalid.'
);
assert_chapa_test(
    !chapa_valid_webhook_headers($rawBody, ['HTTP_X_CHAPA_SIGNATURE' => 'invalid']),
    'An invalid webhook signature was accepted.'
);
assert_chapa_test(
    !chapa_valid_webhook_headers($rawBody, []),
    'An unsigned webhook was accepted.'
);
$mockWebhookDatabase = new MockWebhookDatabase();
$bodyHash = hash('sha256', $rawBody);
assert_chapa_test(
    chapa_record_webhook_event($bodyHash, $merchantReference, 'payment.success', 'verified'),
    'The first signed webhook delivery should be recorded.'
);
assert_chapa_test(
    !chapa_record_webhook_event($bodyHash, $merchantReference, 'payment.success', 'verified'),
    'A duplicate signed webhook delivery should not be processed again.'
);

putenv('CHAPA_TEST_SECRET_KEY');
assert_chapa_test(!chapa_configured(), 'Missing Test Mode credentials must disable Chapa.');
assert_chapa_test(!chapa_checkout_available(), 'Missing Test Mode credentials must disable checkout.');
try {
    chapa_verify_payment($merchantReference, static function () {
        throw new RuntimeException('The transport must not run without credentials.');
    });
    throw new RuntimeException('A payment request was allowed without credentials.');
} catch (ChapaException $e) {
    assert_chapa_test($e->getMessage() === 'Chapa Test Mode is not configured.', 'Missing credentials did not fail safely.');
}

putenv('CHAPA_MODE=TEST');
putenv('CHAPA_TEST_SECRET_KEY=mock_test_key_not_a_credential');
assert_chapa_test(!chapa_configured(), 'Only exact CHAPA_MODE=test must enable Test Mode.');
putenv('CHAPA_MODE=test');

$mockWebhookDatabase = new MockWebhookDatabase();
$stateAttempt = [
    'id' => 51,
    'order_id' => 41,
    'user_id' => 7,
    'merchant_reference' => $merchantReference,
    'chapa_reference' => 'mock-reference',
    'idempotency_key' => str_repeat('a', 64),
    'amount_minor' => 12345,
    'currency' => 'ETB',
    'mode' => 'test',
    'status' => 'PENDING'
];
$mockWebhookDatabase->orders[41] = [
    'user_id' => 7,
    'payment_status' => 'Pending',
    'total_price' => '123.45',
    'payment_method' => 'Chapa'
];
$mockWebhookDatabase->attempts[51] = $stateAttempt;
$attemptSnapshot = $stateAttempt + [
    'order_user_id' => 7,
    'payment_method' => 'Chapa',
    'order_payment_status' => 'Pending',
    'total_price' => '123.45'
];
$successResult = chapa_apply_verification($attemptSnapshot, $verifiedResponse);
assert_chapa_test($successResult['status'] === 'SUCCESS', 'Verified successful payment was not applied.');
assert_chapa_test($mockWebhookDatabase->attempts[51]['status'] === 'SUCCESS', 'Successful attempt state was not stored.');
assert_chapa_test($mockWebhookDatabase->orders[41]['payment_status'] === 'Paid', 'Verified order was not marked Paid.');
assert_chapa_test(
    $mockWebhookDatabase->audits[0]['event_type'] === 'chapa_verification_succeeded'
        && $mockWebhookDatabase->audits[0]['previous_status'] === 'Pending'
        && $mockWebhookDatabase->audits[0]['new_status'] === 'Paid',
    'Successful payment audit history was not recorded.'
);

$auditsAfterSuccess = count($mockWebhookDatabase->audits);
foreach (['FAILED', 'PENDING', 'CANCELLED'] as $laterStatus) {
    $laterVerification = $verifiedResponse;
    $laterVerification['data']['status'] = $laterStatus;
    $result = chapa_apply_verification($attemptSnapshot, $laterVerification);
    assert_chapa_test($result['status'] === 'SUCCESS', 'A later ' . $laterStatus . ' result regressed a successful attempt.');
    assert_chapa_test($mockWebhookDatabase->attempts[51]['status'] === 'SUCCESS', 'Successful attempt status was downgraded.');
    assert_chapa_test($mockWebhookDatabase->orders[41]['payment_status'] === 'Paid', 'A Paid order was downgraded.');
}
assert_chapa_test(
    count($mockWebhookDatabase->audits) === $auditsAfterSuccess + 3,
    'Ignored later verification results were not retained in payment audit history.'
);
foreach (array_slice($mockWebhookDatabase->audits, $auditsAfterSuccess) as $audit) {
    assert_chapa_test(
        $audit['event_type'] === 'chapa_terminal_success_preserved'
            && $audit['previous_status'] === 'Paid'
            && $audit['new_status'] === 'Paid'
            && $audit['metadata']['attempt_status'] === 'SUCCESS',
        'The immutable-success audit record was incomplete.'
    );
}
assert_chapa_test(
    count($mockWebhookDatabase->lockQueries) >= 8
        && strpos($mockWebhookDatabase->lockQueries[0], 'orders WHERE id=? FOR UPDATE') !== false
        && strpos($mockWebhookDatabase->lockQueries[1], 'chapa_payment_attempts WHERE id=? FOR UPDATE') !== false
        && $mockWebhookDatabase->transactionCount === $mockWebhookDatabase->commitCount,
    'Concurrent verification did not use transactions and ordered row locks.'
);

$mockWebhookDatabase = new MockWebhookDatabase();
$mockWebhookDatabase->orders[41] = [
    'user_id' => 7,
    'payment_status' => 'Pending',
    'total_price' => '123.45',
    'payment_method' => 'Chapa'
];
$mockWebhookDatabase->attempts[51] = $stateAttempt;
$webhook = ['body_hash' => hash('sha256', 'mock duplicate delivery'), 'event_type' => 'payment.success'];
$firstWebhookResult = chapa_apply_verification($attemptSnapshot, $verifiedResponse, $webhook);
$auditCountAfterWebhook = count($mockWebhookDatabase->audits);
$duplicateWebhookResult = chapa_apply_verification($attemptSnapshot, $verifiedResponse, $webhook);
assert_chapa_test(!$firstWebhookResult['duplicate'], 'The first webhook delivery was incorrectly treated as a duplicate.');
assert_chapa_test($duplicateWebhookResult['duplicate'], 'Duplicate webhook delivery was processed twice.');
assert_chapa_test($mockWebhookDatabase->attempts[51]['status'] === 'SUCCESS', 'Duplicate delivery changed successful attempt state.');
assert_chapa_test($mockWebhookDatabase->orders[41]['payment_status'] === 'Paid', 'Duplicate delivery changed paid order state.');
assert_chapa_test(count($mockWebhookDatabase->audits) === $auditCountAfterWebhook, 'Duplicate delivery added duplicate audit history.');

echo "Mock Chapa tests passed.\n";
