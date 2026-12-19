<?php

require_once __DIR__ . '/../chapa.php';

class PaymentWorkflowException extends RuntimeException {}

class MockChapaStatement {
    private $database;
    private $sql;
    private $row = null;
    private $column = null;
    private $affectedRows = 0;

    public function __construct($database, $sql) {
        $this->database = $database;
        $this->sql = $sql;
    }

    public function execute(array $values) {
        $this->affectedRows = 0;
        if (strpos($this->sql, 'INSERT IGNORE INTO chapa_webhook_events') !== false) {
            $hash = $values[0];
            if (!isset($this->database->webhooks[$hash])) {
                $this->database->webhooks[$hash] = [
                    'merchant_reference' => $values[1],
                    'event_type' => $values[2],
                    'processing_result' => $values[3]
                ];
                $this->affectedRows = 1;
            }
        } elseif (strpos($this->sql, 'SELECT processing_result FROM chapa_webhook_events') !== false) {
            $event = $this->database->webhooks[$values[0]] ?? null;
            $this->column = $event['processing_result'] ?? false;
        } elseif (strpos($this->sql, 'SELECT user_id,payment_status,total_price,payment_method FROM orders') !== false) {
            $this->row = $this->database->orders[(int)$values[0]] ?? null;
        } elseif (strpos($this->sql, 'SELECT * FROM chapa_payment_attempts WHERE id=? FOR UPDATE') !== false) {
            $this->row = $this->database->attempts[(int)$values[0]] ?? null;
        } elseif (strpos($this->sql, 'SELECT id FROM chapa_payment_attempts WHERE order_id=?') !== false) {
            $ids = [];
            foreach ($this->database->attempts as $attempt) {
                if ((int)$attempt['order_id'] === (int)$values[0]) {
                    $ids[] = (int)$attempt['id'];
                }
            }
            $this->column = $ids ? max($ids) : false;
        } elseif (strpos($this->sql, 'UPDATE chapa_payment_attempts') !== false) {
            $id = (int)$values[6];
            $attempt = $this->database->attempts[$id] ?? null;
            if ($attempt && $attempt['status'] !== 'SUCCESS') {
                $attempt['status'] = $values[0];
                $attempt['chapa_reference'] = $values[1];
                $attempt['provider_amount_minor'] = $values[2];
                $attempt['service_fee_minor'] = $values[3];
                $attempt['processor_reference'] = $values[4];
                $attempt['provider_payment_method'] = $values[5];
                $this->database->attempts[$id] = $attempt;
                $this->affectedRows = 1;
            }
        } elseif (strpos($this->sql, "UPDATE orders SET payment_status='Paid'") !== false) {
            $id = (int)$values[1];
            $order = $this->database->orders[$id] ?? null;
            if ($order && $order['payment_method'] === 'Chapa' && $order['payment_status'] !== 'Paid') {
                $this->database->orders[$id]['payment_status'] = 'Paid';
                $this->database->orders[$id]['transaction_reference'] = $values[0];
                $this->affectedRows = 1;
            }
        } elseif (strpos($this->sql, 'UPDATE orders SET payment_status=?') !== false) {
            $id = (int)$values[1];
            $order = $this->database->orders[$id] ?? null;
            if ($order
                && $order['payment_method'] === 'Chapa'
                && !in_array($order['payment_status'], [$values[2], $values[3]], true)
                && $order['payment_status'] !== $values[0]) {
                $this->database->orders[$id]['payment_status'] = $values[0];
                $this->affectedRows = 1;
            }
        } elseif (strpos($this->sql, 'INSERT INTO payment_audit_log') !== false) {
            $this->database->audits[] = [
                'order_id' => $values[0],
                'event_type' => $values[1],
                'previous_status' => $values[2],
                'new_status' => $values[3],
                'metadata' => json_decode($values[8], true)
            ];
            $this->affectedRows = 1;
        } elseif (strpos($this->sql, 'UPDATE chapa_webhook_events SET processing_result=?') !== false) {
            $hash = $values[1];
            if (isset($this->database->webhooks[$hash])) {
                $this->database->webhooks[$hash]['processing_result'] = $values[0];
                $this->affectedRows = 1;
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
        return $this->affectedRows;
    }
}

class MockChapaDatabase {
    public $orders = [];
    public $attempts = [];
    public $audits = [];
    public $webhooks = [];
    private $snapshot = null;

    public function prepare($sql) {
        return new MockChapaStatement($this, $sql);
    }

    public function beginTransaction() {
        $this->snapshot = serialize([$this->orders, $this->attempts, $this->audits, $this->webhooks]);
        return true;
    }

    public function commit() {
        $this->snapshot = null;
        return true;
    }

    public function rollBack() {
        if ($this->snapshot !== null) {
            [$this->orders, $this->attempts, $this->audits, $this->webhooks] = unserialize($this->snapshot);
            $this->snapshot = null;
        }
        return true;
    }

    public function inTransaction() {
        return $this->snapshot !== null;
    }
}

function db() {
    return $GLOBALS['mockChapaDatabase'];
}

function add_payment_audit($orderId, $eventType, $previousStatus, $newStatus, $actorType, $actorId = null, $transactionReference = null, $rejectionReason = null, $metadata = []) {
    db()->audits[] = [
        'order_id' => $orderId,
        'event_type' => $eventType,
        'previous_status' => $previousStatus,
        'new_status' => $newStatus,
        'actor_type' => $actorType,
        'metadata' => $metadata
    ];
}

function assert_chapa_test($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expect_chapa_error($callback, $expectedMessage) {
    try {
        $callback();
    } catch (ChapaException $e) {
        assert_chapa_test($e->getMessage() === $expectedMessage, 'Unexpected Chapa error: ' . $e->getMessage());
        return;
    }
    throw new RuntimeException('Expected Chapa error: ' . $expectedMessage);
}

function make_verification($merchantReference, $status = 'SUCCESS') {
    return [
        'status' => 'success',
        'data' => [
            'chapa_reference' => 'CH-REFERENCE-123',
            'merchant_reference' => $merchantReference,
            'amount' => 12345,
            'currency' => 'ETB',
            'status' => $status
        ]
    ];
}

function make_attempt($id = 51, $status = 'PENDING') {
    return [
        'id' => $id,
        'order_id' => 41,
        'user_id' => 7,
        'merchant_reference' => 'A0123456789ABCDEF01',
        'chapa_reference' => 'CH-REFERENCE-123',
        'idempotency_key' => str_repeat('a', 64),
        'amount_minor' => 12345,
        'provider_amount_minor' => null,
        'service_fee_minor' => 0,
        'processor_reference' => null,
        'provider_payment_method' => null,
        'currency' => 'ETB',
        'mode' => 'test',
        'status' => $status
    ];
}

putenv('APP_ENV=test');
putenv('APP_URL=http://localhost/lumina-cosmetics-php2');
putenv('CHAPA_MODE=test');
putenv('CHAPA_TEST_PRIVATE_KEY=mock_test_private_key');
putenv('CHAPA_LIVE_PRIVATE_KEY=mock_live_private_key');
putenv('CHAPA_WEBHOOK_SECRET=mock_webhook_secret');
putenv('CHAPA_TEST_API_BASE_URL');

assert_chapa_test(chapa_api_base_url() === 'https://api.chapa.global', 'The v2 Chapa API host was not selected.');
assert_chapa_test(chapa_configured(), 'Test Mode private key should enable Chapa.');
assert_chapa_test(chapa_checkout_available(), 'A local development APP_URL should enable checkout.');
assert_chapa_test(chapa_private_key() === 'mock_test_private_key', 'Test mode did not select its private key.');
assert_chapa_test(chapa_amount_minor('100.00') === 10000, 'ETB decimal conversion was not exact.');
assert_chapa_test(chapa_amount_minor('123.45') === 12345, 'ETB minor units were calculated incorrectly.');
assert_chapa_test(chapa_amount_minor('1') === 100, 'Whole ETB amount was not converted correctly.');
assert_chapa_test(chapa_amount_minor('1234567.89') === 123456789, 'Large ETB amount conversion failed.');
foreach ([0, '0.99', '1.001', '-1.00', '1,000.00', 1.25] as $invalidAmount) {
    expect_chapa_error(static function () use ($invalidAmount) {
        chapa_amount_minor($invalidAmount);
    }, is_float($invalidAmount) ? 'The order total is invalid for Chapa.' :
        ($invalidAmount === '0.99' ? 'Chapa payments must be at least ETB 1.00.' :
        ($invalidAmount === 0 ? 'Chapa payments must be at least ETB 1.00.' :
        'The order total is invalid for Chapa.')));
}
assert_chapa_test(strlen(chapa_new_merchant_reference()) <= 20, 'Merchant reference exceeded 20 characters.');
assert_chapa_test(preg_match('/\A[a-f0-9]{64}\z/', chapa_new_idempotency_key()) === 1, 'Idempotency key is not a unique hex operation key.');
assert_chapa_test(chapa_phone_number('+251 91 234 5678') === '+251912345678', 'Customer phone was not safely normalized.');
assert_chapa_test(chapa_phone_number('invalid') === null, 'Invalid phone data should be omitted.');

$merchantReference = 'A0123456789ABCDEF01';
$idempotencyKey = str_repeat('b', 64);
$payload = [
    'amount' => 12345,
    'currency' => 'ETB',
    'merchant_reference' => $merchantReference,
    'customer' => [
        'first_name' => 'Example',
        'last_name' => 'Customer',
        'email' => 'customer@example.com',
        'phone_number' => '+251912345678'
    ],
    'callback_url' => 'https://shop.example/chapa_webhook.php',
    'return_url' => 'https://shop.example/chapa_return.php?ref=' . $merchantReference,
    'meta' => ['order_id' => '41']
];
$captured = [];
$methodResponse = [
    'status' => 'success',
    'data' => [[
        'can_process_payments' => true,
        'supported_currencies' => [
            'ETB' => [
                'default_min' => 100,
                'default_max' => 100000000,
                'countries' => ['ET' => ['is_enabled' => true, 'min_amount' => 100, 'max_amount' => 100000000]]
            ]
        ]
    ]]
];
assert_chapa_test(
    chapa_validate_permitted_amount(100, static function () use ($methodResponse) {
        return ['status' => 200, 'body' => json_encode($methodResponse)];
    }),
    'Minimum amount within an enabled Chapa limit was rejected.'
);
try {
    chapa_validate_permitted_amount(100000001, static function () use ($methodResponse) {
        return ['status' => 200, 'body' => json_encode($methodResponse)];
    });
    throw new RuntimeException('An amount above Chapa method limits was accepted.');
} catch (ChapaException $e) {
    assert_chapa_test(
        $e->getMessage() === 'The order total is outside the enabled Chapa ETB payment limits.',
        'Chapa payment method limits failed without a clear validation error.'
    );
}
$transport = static function ($method, $url, $headers, $body) use (&$captured, $methodResponse) {
    $captured[] = [$method, $url, $headers, $body === null ? null : json_decode($body, true)];
    if ($method === 'GET') {
        return ['status' => 200, 'body' => json_encode($methodResponse)];
    }
    return [
        'status' => 200,
        'body' => json_encode([
            'status' => 'success',
            'data' => ['checkout_url' => 'https://checkout.chapa.global/CH-REFERENCE-123']
        ])
    ];
};
$initializationPhases = [];
$initialized = chapa_initialize_payment($payload, $idempotencyKey, $transport, static function ($phase) use (&$initializationPhases) {
    $initializationPhases[] = $phase;
});
assert_chapa_test(
    $initializationPhases === ['payment_method_validation', 'hosted_checkout_initialization'],
    'Payment initialization did not report the validation and hosted checkout phases.'
);
assert_chapa_test(
    $captured[0][0] === 'GET'
        && $captured[0][1] === 'https://api.chapa.global/v2/payments/methods'
        && $captured[1][0] === 'POST'
        && $captured[1][1] === 'https://api.chapa.global/v2/payments/hosted',
    'Hosted initialization used the wrong v2 endpoint.'
);
assert_chapa_test($captured[1][2]['Authorization'] === 'Bearer mock_test_private_key', 'Initialization did not use the selected private key.');
assert_chapa_test($captured[1][2]['Content-Type'] === 'application/json', 'Initialization did not send JSON.');
assert_chapa_test($captured[1][2]['Idempotency-Key'] === $idempotencyKey, 'Initialization did not send the persisted idempotency key.');
assert_chapa_test(
    $captured[1][3]['amount'] === 12345
        && is_int($captured[1][3]['amount'])
        && $captured[1][3]['currency'] === 'ETB'
        && $captured[1][3]['merchant_reference'] === $merchantReference
        && $captured[1][3]['customer']['email'] === 'customer@example.com',
    'Initialization request fields or integer minor-unit amount were incorrect.'
);
assert_chapa_test(
    $initialized['checkout_url'] === 'https://checkout.chapa.global/CH-REFERENCE-123'
        && $initialized['chapa_reference'] === 'CH-REFERENCE-123',
    'Checkout URL or Chapa reference was not returned from v2 data.'
);

$retryKeys = [];
foreach ([1, 2] as $_retry) {
    chapa_initialize_payment($payload, $idempotencyKey, static function ($method, $url, $headers, $body) use (&$retryKeys, $methodResponse) {
        if ($method === 'GET') {
            return ['status' => 200, 'body' => json_encode($methodResponse)];
        }
        $retryKeys[] = $headers['Idempotency-Key'];
        return [
            'status' => 200,
            'body' => '{"status":"success","data":{"checkout_url":"https://checkout.chapa.global/CH-REFERENCE-123"}}'
        ];
    });
}
assert_chapa_test($retryKeys === [$idempotencyKey, $idempotencyKey], 'An initialization retry did not reuse its operation key.');
assert_chapa_test(chapa_new_idempotency_key() !== $idempotencyKey, 'A new operation reused the old idempotency key.');

foreach ([
    ['status' => 400, 'message' => 'Chapa rejected the payment details.'],
    ['status' => 401, 'message' => 'Chapa rejected the configured private key.'],
    ['status' => 403, 'message' => 'The configured Chapa key does not match CHAPA_MODE.'],
    ['status' => 409, 'message' => 'Chapa reported a duplicate merchant reference. Retry the same payment operation.'],
    ['status' => 429, 'message' => 'Chapa is rate limiting requests. Please retry shortly.'],
    ['status' => 500, 'message' => 'Chapa is temporarily unable to process this payment.']
] as $failure) {
    expect_chapa_error(static function () use ($failure, $idempotencyKey) {
        chapa_api_request('POST', '/v2/payments/hosted', ['amount' => 100, 'currency' => 'ETB'], $idempotencyKey,
            static function () use ($failure) {
                return ['status' => $failure['status'], 'body' => '{"status":"error","message":"private response"}'];
            });
    }, $failure['message']);
}
$diagnosticLog = tempnam(sys_get_temp_dir(), 'chapa_test_');
assert_chapa_test(is_string($diagnosticLog), 'Could not create a temporary Chapa diagnostic log.');
$previousErrorLog = ini_get('error_log');
ini_set('error_log', $diagnosticLog);
try {
    expect_chapa_error(static function () use ($idempotencyKey) {
        chapa_api_request(
            'POST',
            '/v2/payments/hosted',
            ['amount' => 100, 'currency' => 'ETB'],
            $idempotencyKey,
            static function () {
                return [
                    'status' => 400,
                    'body' => '{"status":"error","code":"INVALID_REQUEST","message":"Invalid payment amount"}'
                ];
            }
        );
    }, 'Chapa rejected the payment details.');
    $httpDiagnostic = file_get_contents($diagnosticLog);
    assert_chapa_test(
        strpos($httpDiagnostic, 'method=POST path=/v2/payments/hosted status=400') !== false
            && strpos($httpDiagnostic, 'provider_code=INVALID_REQUEST') !== false
            && strpos($httpDiagnostic, 'provider_message="Invalid payment amount"') !== false,
        'The HTTP failure diagnostic omitted safe request or provider details.'
    );

    file_put_contents($diagnosticLog, '');
    expect_chapa_error(static function () use ($idempotencyKey) {
        chapa_api_request(
            'POST',
            '/v2/payments/hosted',
            ['amount' => 100, 'currency' => 'ETB'],
            $idempotencyKey,
            static function () {
                return [
                    'status' => 400,
                    'body' => '{"status":"error","message":"Alice Example alice@example.com +251912345678 checkout.chapa.global/ref secret_private_key"}'
                ];
            }
        );
    }, 'Chapa rejected the payment details.');
    $unsafeDiagnostic = file_get_contents($diagnosticLog);
    foreach (['Alice Example', 'alice@example.com', '+251912345678', 'checkout.chapa.global/ref', 'secret_private_key'] as $sensitiveValue) {
        assert_chapa_test(strpos($unsafeDiagnostic, $sensitiveValue) === false, 'An unsafe provider message appeared in diagnostics.');
    }

    file_put_contents($diagnosticLog, '');
    try {
        chapa_api_request(
            'GET',
            '/v2/payments/CH-PRIVATE-REFERENCE/verify',
            null,
            null,
            static function () {
                throw new RuntimeException('secret token and customer@example.com');
            }
        );
        throw new RuntimeException('Expected Chapa transport failure.');
    } catch (RuntimeException $e) {
        assert_chapa_test($e->getMessage() === 'secret token and customer@example.com', 'The transport exception behavior changed.');
    }
    $transportDiagnostic = file_get_contents($diagnosticLog);
    assert_chapa_test(
        strpos($transportDiagnostic, 'method=GET path=/v2/payments/{reference}/verify exception=RuntimeException') !== false,
        'The transport diagnostic omitted the safe method, path, or exception class.'
    );
    assert_chapa_test(
        strpos($transportDiagnostic, 'secret token') === false
            && strpos($transportDiagnostic, 'customer@example.com') === false
            && strpos($transportDiagnostic, 'CH-PRIVATE-REFERENCE') === false,
        'The transport diagnostic included sensitive exception or reference data.'
    );
} finally {
    ini_set('error_log', $previousErrorLog);
    unlink($diagnosticLog);
}
expect_chapa_error(static function () use ($idempotencyKey) {
    chapa_api_request('POST', '/v2/payments/hosted', ['amount' => 100, 'currency' => 'ETB'], $idempotencyKey,
        static function () {
            return ['status' => 200, 'body' => '{invalid json'];
        });
}, 'Chapa returned an invalid JSON response.');

$checkoutDiagnosticLog = tempnam(sys_get_temp_dir(), 'chapa_url_test_');
assert_chapa_test(is_string($checkoutDiagnosticLog), 'Could not create a temporary checkout diagnostic log.');
$previousErrorLog = ini_get('error_log');
ini_set('error_log', $checkoutDiagnosticLog);
$nestedReference = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
$nestedPath = '/payment/session/hosted/' . $nestedReference;
$nestedUrl = 'https://checkout.chapa.global' . $nestedPath;
$eightSegmentUrl = 'https://checkout.chapa.global/a/b/c/d/e/f/g/' . $nestedReference;
$maximumLengthUrl = 'https://checkout.chapa.global/' . str_repeat('a', 255) . '/' . str_repeat('b', 255);
$moreThanEightSegmentsPath = '/a/b/c/d/e/f/g/h/i/ref';
$overlongPath = '/' . str_repeat('a', 255) . '/b/' . str_repeat('c', 255);
$overlongReference = str_repeat('r', 256);
try {
    assert_chapa_test(
        chapa_validate_checkout_url('https://checkout.chapa.global/CH0Vn2VASWCi')
            === 'https://checkout.chapa.global/CH0Vn2VASWCi',
        'The documented single-segment Chapa URL was rejected.'
    );
    assert_chapa_test(chapa_validate_checkout_url($nestedUrl) === $nestedUrl, 'A valid four-segment Chapa URL was rejected.');
    assert_chapa_test(chapa_validate_checkout_url($eightSegmentUrl) === $eightSegmentUrl, 'An eight-segment Chapa URL was rejected.');
    assert_chapa_test(
        chapa_validate_checkout_url($maximumLengthUrl) === $maximumLengthUrl,
        'A checkout path at the maximum supported length was rejected.'
    );
    assert_chapa_test(
        chapa_checkout_reference($nestedUrl) === $nestedReference,
        'The final reference was not extracted from a nested checkout path.'
    );

    foreach ([
        'https://unexpected.example/host-token',
        'http://checkout.chapa.global/CH0Vn2VASWCi',
        'https://checkout.chapa.global/path-token?redirect=private-query-value',
        'https://checkout.chapa.global/path-token#private-fragment-value',
        'https://private-user:private-password@checkout.chapa.global/userinfo-token',
        'https://checkout.chapa.global/a//b',
        'https://checkout.chapa.global/a/./ref',
        'https://checkout.chapa.global/a/../ref',
        'https://checkout.chapa.global/encoded%2Fvalue',
        'https://checkout.chapa.global/order/ref.with.dot',
        'https://checkout.chapa.global/' . $overlongReference,
        'https://checkout.chapa.global' . $moreThanEightSegmentsPath,
        'https://checkout.chapa.global' . $overlongPath,
        $nestedUrl . '?source=private-query-value'
    ] as $url) {
        try {
            chapa_validate_checkout_url($url);
            throw new RuntimeException('An invalid checkout URL was accepted.');
        } catch (ChapaException $e) {
            assert_chapa_test(
                $e->getMessage() === 'Chapa returned an invalid checkout address.',
                'An invalid checkout URL failed for an unexpected reason.'
            );
        }
    }
    $checkoutDiagnostics = file_get_contents($checkoutDiagnosticLog);
    assert_chapa_test(
        strpos($checkoutDiagnostics, 'hostname=unexpected.example') !== false
            && strpos($checkoutDiagnostics, 'has_query=true') !== false
            && strpos($checkoutDiagnostics, 'has_fragment=true') !== false
            && strpos($checkoutDiagnostics, 'has_userinfo=true') !== false
            && strpos($checkoutDiagnostics, 'path_matches_allowed_structure=false') !== false,
        'Checkout URL rejection diagnostics omitted parsed validation metadata.'
    );
    assert_chapa_test(
        strpos(
            $checkoutDiagnostics,
            'path_present=true path_length=13 path_segment_count=1 path_has_empty_segment=false'
            . ' path_has_dot_segment=false path_uses_percent_encoding=false'
            . ' path_contains_only_unreserved_characters=true final_segment_length=12'
            . ' final_segment_matches_reference_pattern=true path_matches_allowed_structure=true'
        ) !== false,
        'Single-segment checkout path metadata was incorrect.'
    );
    assert_chapa_test(
        strpos(
            $checkoutDiagnostics,
            'path_present=true path_length=60 path_segment_count=4 path_has_empty_segment=false'
            . ' path_has_dot_segment=false path_uses_percent_encoding=false'
            . ' path_contains_only_unreserved_characters=true final_segment_length=36'
            . ' final_segment_matches_reference_pattern=true path_matches_allowed_structure=true'
        ) !== false,
        'Four-segment checkout path metadata was incorrect.'
    );
    assert_chapa_test(
        strpos(
            $checkoutDiagnostics,
            'path_present=true path_length=8 path_segment_count=3 path_has_empty_segment=false'
            . ' path_has_dot_segment=true path_uses_percent_encoding=false'
            . ' path_contains_only_unreserved_characters=true final_segment_length=3'
            . ' final_segment_matches_reference_pattern=true path_matches_allowed_structure=false'
        ) !== false,
        'Dot-segment checkout path metadata was incorrect.'
    );
    assert_chapa_test(
        strpos(
            $checkoutDiagnostics,
            'path_present=true path_length=5 path_segment_count=3 path_has_empty_segment=true'
            . ' path_has_dot_segment=false path_uses_percent_encoding=false'
            . ' path_contains_only_unreserved_characters=true final_segment_length=1'
            . ' final_segment_matches_reference_pattern=true path_matches_allowed_structure=false'
        ) !== false,
        'Empty-segment checkout path metadata was incorrect.'
    );
    assert_chapa_test(
        strpos(
            $checkoutDiagnostics,
            'path_present=true path_length=16 path_segment_count=1 path_has_empty_segment=false'
            . ' path_has_dot_segment=false path_uses_percent_encoding=true'
            . ' path_contains_only_unreserved_characters=false final_segment_length=15'
            . ' final_segment_matches_reference_pattern=false path_matches_allowed_structure=false'
        ) !== false,
        'Percent-encoded checkout path metadata was incorrect.'
    );
    assert_chapa_test(
        strpos(
            $checkoutDiagnostics,
            'path_present=true path_length=514 path_segment_count=3 path_has_empty_segment=false'
            . ' path_has_dot_segment=false path_uses_percent_encoding=false'
            . ' path_contains_only_unreserved_characters=true final_segment_length=255'
            . ' final_segment_matches_reference_pattern=true path_matches_allowed_structure=false'
        ) !== false,
        'Overlong checkout path metadata was incorrect.'
    );
    assert_chapa_test(
        strpos($checkoutDiagnostics, 'path_segment_count=10') !== false,
        'The excessive path segment count was not logged.'
    );
    assert_chapa_test(
        strpos(
            $checkoutDiagnostics,
            'path_length=257 path_segment_count=1 path_has_empty_segment=false'
            . ' path_has_dot_segment=false path_uses_percent_encoding=false'
            . ' path_contains_only_unreserved_characters=true final_segment_length=256'
            . ' final_segment_matches_reference_pattern=true path_matches_allowed_structure=false'
        ) !== false,
        'The oversized final reference length was not logged.'
    );
    foreach ([
        'CH0Vn2VASWCi', $nestedReference, 'host-token', 'path-token', 'private-query-value',
        'private-fragment-value', 'user-info-token', 'userinfo-token', 'a//b', 'a/./ref',
        'a/../ref', 'encoded%2Fvalue', 'ref.with.dot', $moreThanEightSegmentsPath,
        $overlongPath, $overlongReference, str_repeat('a', 32), str_repeat('c', 32)
    ] as $sensitiveValue) {
        assert_chapa_test(
            strpos($checkoutDiagnostics, $sensitiveValue) === false,
            'Checkout URL diagnostics included a path, query, or userinfo value.'
        );
    }
} finally {
    ini_set('error_log', $previousErrorLog);
    unlink($checkoutDiagnosticLog);
}

$verifyRequest = null;
$verifiedResponse = make_verification($merchantReference);
$result = chapa_verify_payment('CH-REFERENCE-123', static function ($method, $url, $headers, $body) use (&$verifyRequest, $verifiedResponse) {
    $verifyRequest = [$method, $url, $headers, $body];
    return ['status' => 200, 'body' => json_encode($verifiedResponse)];
});
assert_chapa_test(
    $verifyRequest[0] === 'GET'
        && $verifyRequest[1] === 'https://api.chapa.global/v2/payments/CH-REFERENCE-123/verify'
        && $verifyRequest[2]['Authorization'] === 'Bearer mock_test_private_key'
        && $verifyRequest[3] === null,
    'Verification did not use the v2 endpoint and selected Bearer private key.'
);
$attempt = make_attempt();
$attempt['merchant_reference'] = $merchantReference;
$attempt['total_price'] = '123.45';
assert_chapa_test(chapa_validate_verification($result, $attempt)['status'] === 'SUCCESS', 'Valid v2 verification failed.');

$amountFormatAttempt = $attempt;
$amountFormatAttempt['total_price'] = '1737.00';
$amountFormatAttempt['amount_minor'] = 173700;
$integerAmountVerification = make_verification($merchantReference);
$integerAmountVerification['data']['amount'] = 173700;
assert_chapa_test(
    chapa_validate_verification($integerAmountVerification, $amountFormatAttempt)['status'] === 'SUCCESS',
    'The documented integer cents amount was rejected.'
);
$stringAmountVerification = $integerAmountVerification;
$stringAmountVerification['data']['amount'] = '173700';
assert_chapa_test(
    chapa_validate_verification($stringAmountVerification, $amountFormatAttempt)['status'] === 'SUCCESS',
    'A numeric-string cents amount was rejected.'
);
$separateFeeVerification = $integerAmountVerification;
$separateFeeVerification['data']['service_fee'] = 250;
$separateFeeDetails = chapa_validate_verification($separateFeeVerification, $amountFormatAttempt);
assert_chapa_test($separateFeeDetails['provider_amount_minor'] === 173700 && $separateFeeDetails['service_fee_minor'] === 250, 'Chapa fee reported separately from the merchant amount was not preserved.');
$feeInclusiveVerification = $integerAmountVerification;
$feeInclusiveVerification['data']['amount'] = 173950;
$feeInclusiveVerification['data']['service_fee'] = 250;
$feeInclusiveVerification['data']['chapa_reference'] = 'CH-VERIFIED-ACTUAL-REF';
$feeInclusiveVerification['data']['processor_reference'] = 'TB-PROCESSOR-REF-123';
$feeDetails = chapa_validate_verification($feeInclusiveVerification, $amountFormatAttempt);
assert_chapa_test($feeDetails['status'] === 'SUCCESS', 'A Chapa customer-debit amount including the separately reported device/service fee was rejected.');
assert_chapa_test($feeDetails['provider_amount_minor'] === 173950 && $feeDetails['service_fee_minor'] === 250, 'Chapa service fee was not reconciled separately from the merchant amount.');
assert_chapa_test($feeDetails['chapa_reference'] === 'CH-VERIFIED-ACTUAL-REF', 'The verified Chapa reference was not accepted as authoritative.');
$badFeeVerification = $feeInclusiveVerification;
$badFeeVerification['data']['service_fee'] = 249;
try {
    chapa_validate_verification($badFeeVerification, $amountFormatAttempt);
    throw new RuntimeException('An unexplained amount difference was accepted as a Chapa service fee.');
} catch (ChapaVerificationException $e) {
    assert_chapa_test($e->getMessage() === 'amount_mismatch', 'An unexplained amount difference failed for the wrong reason.');
}

$amountDiagnosticLog = tempnam(sys_get_temp_dir(), 'chapa_amount_test_');
assert_chapa_test(is_string($amountDiagnosticLog), 'Could not create a temporary amount diagnostic log.');
$previousErrorLog = ini_get('error_log');
ini_set('error_log', $amountDiagnosticLog);
try {
    $majorUnitAmountVerification = $integerAmountVerification;
    $majorUnitAmountVerification['data']['amount'] = '1737.00';
    $majorUnitAmountVerification['data']['customer'] = [
        'first_name' => 'DO_NOT_LOG_CUSTOMER_NAME',
        'email' => 'do-not-log@example.test',
        'phone_number' => 'DO_NOT_LOG_PHONE'
    ];
    $majorUnitAmountVerification['data']['chapa_reference'] = 'DO_NOT_LOG_PAYMENT_REFERENCE';
    try {
        chapa_validate_verification($majorUnitAmountVerification, $amountFormatAttempt);
        throw new RuntimeException('An undocumented major-unit amount was accepted.');
    } catch (ChapaVerificationException $e) {
        assert_chapa_test($e->getMessage() === 'amount_mismatch', 'A major-unit amount failed for the wrong reason.');
    }
    $amountDiagnostic = file_get_contents($amountDiagnosticLog);
    assert_chapa_test(
        strpos($amountDiagnostic, 'provider_amount=1737.00 provider_amount_type=string') !== false
            && strpos($amountDiagnostic, 'expected_amount_minor=173700') !== false
            && strpos($amountDiagnostic, 'parsed_provider_amount_minor=unparseable') !== false
            && strpos($amountDiagnostic, 'currency=ETB merchant_reference_matches=true') !== false,
        'The amount mismatch diagnostic omitted the requested sanitized fields.'
    );
    foreach (['DO_NOT_LOG_CUSTOMER_NAME', 'do-not-log@example.test', 'DO_NOT_LOG_PHONE', 'DO_NOT_LOG_PAYMENT_REFERENCE'] as $sensitiveValue) {
        assert_chapa_test(
            strpos($amountDiagnostic, $sensitiveValue) === false,
            'The amount mismatch diagnostic included sensitive verification response data.'
        );
    }
} finally {
    ini_set('error_log', $previousErrorLog);
    unlink($amountDiagnosticLog);
}

foreach ([
    ['field' => 'amount', 'value' => 12344, 'error' => 'amount_mismatch'],
    ['field' => 'currency', 'value' => 'USD', 'error' => 'currency_mismatch'],
    ['field' => 'merchant_reference', 'value' => 'AOTHER', 'error' => 'merchant_reference_mismatch'],
    ['field' => 'mode', 'value' => 'live', 'error' => 'mode_mismatch'],
    ['field' => 'status', 'value' => 'NOT_A_STATUS', 'error' => 'invalid_payment_status']
] as $case) {
    $invalid = $verifiedResponse;
    $invalid['data'][$case['field']] = $case['value'];
    try {
        chapa_validate_verification($invalid, $attempt);
        throw new RuntimeException('Invalid verification field was accepted: ' . $case['field']);
    } catch (ChapaVerificationException $e) {
        assert_chapa_test($e->getMessage() === $case['error'], 'Unexpected verification mismatch for ' . $case['field']);
    }
}
$changedTotal = $attempt;
$changedTotal['total_price'] = '123.46';
try {
    chapa_validate_verification($verifiedResponse, $changedTotal);
    throw new RuntimeException('A changed order total was accepted.');
} catch (ChapaVerificationException $e) {
    assert_chapa_test($e->getMessage() === 'amount_mismatch', 'A changed order total failed for the wrong reason.');
}

foreach ([
    'PENDING' => 'Awaiting Payment',
    'FAILED' => 'Failed',
    'CANCELLED' => 'Cancelled',
    'INCOMPLETE' => 'Incomplete',
    'BLOCKED' => 'Failed',
    'AUTH_NEEDED' => 'Awaiting Payment'
] as $providerStatus => $orderStatus) {
    $verification = make_verification($merchantReference, $providerStatus);
    $state = chapa_validate_verification($verification, $attempt);
    assert_chapa_test($state['status'] === $providerStatus, 'Provider status was not preserved.');
    assert_chapa_test(chapa_order_payment_state($providerStatus) === $orderStatus, 'Order status mapping was incorrect.');
}
assert_chapa_test(chapa_attempt_reuses_idempotency_key('INITIALIZATION_FAILED'), 'An uncertain init must reuse its key.');
assert_chapa_test(chapa_attempt_reuses_idempotency_key('PENDING'), 'A pending payment must reuse its attempt.');
assert_chapa_test(!chapa_attempt_reuses_idempotency_key('FAILED'), 'A failed payment should get a fresh attempt.');
assert_chapa_test(chapa_customer_owns_order(7, 7) && !chapa_customer_owns_order(7, 8), 'Order ownership check failed.');

putenv('CHAPA_TEST_PRIVATE_KEY');
assert_chapa_test(!chapa_configured(), 'A missing selected private key must disable Chapa.');
putenv('CHAPA_TEST_PRIVATE_KEY=mock_test_private_key');
putenv('CHAPA_WEBHOOK_SECRET');
assert_chapa_test(!chapa_checkout_available(), 'Checkout must be disabled when webhook signature configuration is missing.');
putenv('CHAPA_WEBHOOK_SECRET=mock_webhook_secret');
putenv('CHAPA_TEST_PRIVATE_KEY');
expect_chapa_error(static function () {
    chapa_api_request('GET', '/v2/payments/ref/verify', null, null, static function () {
        throw new RuntimeException('Transport must not run.');
    });
}, 'Chapa is not configured. Set CHAPA_MODE and its matching private key.');
putenv('CHAPA_MODE=live');
assert_chapa_test(chapa_private_key() === 'mock_live_private_key', 'Live Mode did not select only its private key.');
putenv('CHAPA_LIVE_PRIVATE_KEY');
assert_chapa_test(!chapa_configured(), 'Live Mode fell back to the test key.');
putenv('CHAPA_MODE=invalid');
assert_chapa_test(!chapa_configured(), 'An unsupported mode enabled Chapa.');
putenv('CHAPA_MODE=test');
putenv('CHAPA_TEST_PRIVATE_KEY=mock_test_private_key');

$rawBody = '{"webhook_type":"payment","event":"payment.success","status":"success","mode":"test"}';
$signature = hash_hmac('sha256', $rawBody, 'mock_webhook_secret');
assert_chapa_test(chapa_valid_webhook_signature($rawBody, $signature), 'Valid raw-body webhook signature was rejected.');
assert_chapa_test(
    chapa_valid_webhook_headers($rawBody, ['HTTP_X_CHAPA_SIGNATURE' => $signature]),
    'Valid x-chapa-signature header was rejected.'
);
assert_chapa_test(!chapa_valid_webhook_signature($rawBody . ' ', $signature), 'An altered body passed signature verification.');
assert_chapa_test(!chapa_valid_webhook_signature($rawBody, strtoupper($signature)), 'A non-canonical signature was accepted.');
assert_chapa_test(!chapa_valid_webhook_signature($rawBody, ''), 'A missing signature was accepted.');
assert_chapa_test(!chapa_valid_webhook_headers($rawBody, []), 'An unsigned webhook was accepted.');
$legacySignature = hash_hmac('sha256', 'mock_webhook_secret', 'mock_webhook_secret');
assert_chapa_test(
    !chapa_valid_webhook_headers($rawBody, ['HTTP_CHAPA_SIGNATURE' => $legacySignature]),
    'The optional legacy chapa-signature header was incorrectly accepted as authentication.'
);
foreach ([
    ['event' => 'payment.success', 'status' => 'success'],
    ['event' => 'payment.failed', 'status' => 'failed'],
    ['event' => 'payment.cancelled', 'status' => 'cancelled'],
    ['event' => 'payment.incomplete', 'status' => 'incomplete'],
    ['event' => 'payment.auth_needed', 'status' => 'auth_needed'],
    ['event' => 'payment.blocked', 'status' => 'blocked']
] as $event) {
    assert_chapa_test(
        chapa_webhook_event_status(['webhook_type' => 'payment'] + $event) === $event['event'],
        'A documented payment event was not recognized.'
    );
}
assert_chapa_test(chapa_webhook_event_status(['webhook_type' => 'refund', 'event' => 'refund.success']) === null, 'Unrelated event was not ignored.');
assert_chapa_test(chapa_webhook_event_status(['webhook_type' => 'payment', 'event' => 'payment.success', 'status' => 'failed']) === null, 'Inconsistent event status was accepted.');

$webhookAttempt = make_attempt();
$webhookAttempt['merchant_reference'] = $merchantReference;
$webhookPayload = [
    'webhook_type' => 'payment',
    'event' => 'payment.success',
    'status' => 'success',
    'mode' => 'test',
    'merchant_reference' => $merchantReference,
    'chapa_reference' => 'CH-REFERENCE-123',
    'amount' => '12345',
    'currency' => 'ETB'
];
assert_chapa_test(chapa_validate_webhook_payment($webhookPayload, $webhookAttempt), 'Valid webhook payment did not match its attempt.');
$webhookWithDifferentProviderRef = $webhookPayload;
$webhookWithDifferentProviderRef['chapa_reference'] = 'CH-SESSION-VS-TRANSACTION-REF';
assert_chapa_test(chapa_validate_webhook_payment($webhookWithDifferentProviderRef, $webhookAttempt), 'A valid merchant reference was rejected because the webhook provider reference differed from the provisional checkout reference.');
$webhookWithFeeIncluded = $webhookPayload;
$webhookWithFeeIncluded['amount'] = '12600';
$webhookWithFeeIncluded['service_fee'] = '255';
assert_chapa_test(chapa_validate_webhook_payment($webhookWithFeeIncluded, $webhookAttempt), 'A signed notification amount including device fee blocked the subsequent server-side verification.');
foreach ([
    ['field' => 'merchant_reference', 'value' => 'different'],
    ['field' => 'currency', 'value' => 'USD'],
    ['field' => 'mode', 'value' => 'live']
] as $case) {
    $mismatch = $webhookPayload;
    $mismatch[$case['field']] = $case['value'];
    try {
        chapa_validate_webhook_payment($mismatch, $webhookAttempt);
        throw new RuntimeException('Mismatched webhook field was accepted: ' . $case['field']);
    } catch (ChapaVerificationException $e) {
        assert_chapa_test($e->getMessage() !== '', 'Webhook mismatch had no explicit error.');
    }
}

$GLOBALS['mockChapaDatabase'] = new MockChapaDatabase();
$stateAttempt = make_attempt();
$stateAttempt['merchant_reference'] = $merchantReference;
$GLOBALS['mockChapaDatabase']->attempts[51] = $stateAttempt;
$GLOBALS['mockChapaDatabase']->orders[41] = [
    'user_id' => 7,
    'payment_status' => 'Pending',
    'total_price' => '123.45',
    'payment_method' => 'Chapa'
];
$snapshot = $stateAttempt + [
    'order_user_id' => 7,
    'payment_method' => 'Chapa',
    'order_payment_status' => 'Pending',
    'total_price' => '123.45'
];
$successResult = chapa_apply_verification($snapshot, $verifiedResponse);
assert_chapa_test($successResult['status'] === 'SUCCESS', 'Verified successful payment was not applied.');
assert_chapa_test(db()->attempts[51]['status'] === 'SUCCESS', 'Successful attempt state was not stored.');
assert_chapa_test(db()->attempts[51]['provider_amount_minor'] === 12345 && db()->attempts[51]['service_fee_minor'] === 0, 'Provider amount/service fee reconciliation fields were not persisted.');
assert_chapa_test(db()->orders[41]['payment_status'] === 'Paid', 'Verified order was not marked Paid.');
assert_chapa_test(db()->attempts[51]['chapa_reference'] === 'CH-REFERENCE-123', 'The verified Chapa reference was not stored.');
assert_chapa_test(count(db()->audits) === 1, 'Successful payment did not create one audit record.');
$auditCount = count(db()->audits);
chapa_apply_verification($snapshot, $verifiedResponse);
assert_chapa_test(count(db()->audits) === $auditCount, 'Repeated successful verification duplicated the audit record.');

$feeAttempt = make_attempt(61, 'PENDING');
$feeAttempt['merchant_reference'] = $merchantReference;
$feeAttempt['amount_minor'] = 173700;
$feeAttempt['chapa_reference'] = 'CH-CHECKOUT-SESSION';
$GLOBALS['mockChapaDatabase'] = new MockChapaDatabase();
$GLOBALS['mockChapaDatabase']->attempts[61] = $feeAttempt;
$GLOBALS['mockChapaDatabase']->orders[41] = [
    'user_id' => 7,
    'payment_status' => 'Pending',
    'total_price' => '1737.00',
    'payment_method' => 'Chapa'
];
$feeSnapshot = $feeAttempt + ['total_price' => '1737.00'];
$feeApplied = chapa_apply_verification($feeSnapshot, $feeInclusiveVerification);
assert_chapa_test($feeApplied['status'] === 'SUCCESS', 'A fee-inclusive verified payment did not transition successfully.');
assert_chapa_test(db()->attempts[61]['chapa_reference'] === 'CH-VERIFIED-ACTUAL-REF', 'The authoritative verified reference did not replace the provisional checkout reference.');
assert_chapa_test(db()->attempts[61]['provider_amount_minor'] === 173950 && db()->attempts[61]['service_fee_minor'] === 250, 'Verified service-fee details were not persisted on the attempt.');

$GLOBALS['mockChapaDatabase'] = new MockChapaDatabase();
$stateAttempt = make_attempt();
$stateAttempt['merchant_reference'] = $merchantReference;
$GLOBALS['mockChapaDatabase']->attempts[51] = $stateAttempt;
$GLOBALS['mockChapaDatabase']->orders[41] = [
    'user_id' => 7,
    'payment_status' => 'Pending',
    'total_price' => '123.45',
    'payment_method' => 'Chapa'
];
$snapshot = $stateAttempt + [
    'order_user_id' => 7,
    'payment_method' => 'Chapa',
    'order_payment_status' => 'Pending',
    'total_price' => '123.45'
];
chapa_apply_verification($snapshot, $verifiedResponse);

foreach (['FAILED', 'PENDING', 'CANCELLED', 'INCOMPLETE'] as $laterStatus) {
    chapa_apply_verification($snapshot, make_verification($merchantReference, $laterStatus));
    assert_chapa_test(db()->attempts[51]['status'] === 'SUCCESS', 'A later status downgraded a successful attempt.');
    assert_chapa_test(db()->orders[41]['payment_status'] === 'Paid', 'A later status downgraded a Paid order.');
}
$manuallyApprovedAttempt = make_attempt(71, 'MANUALLY_APPROVED');
$manuallyApprovedAttempt['order_id'] = 42;
$manuallyApprovedAttempt['merchant_reference'] = $merchantReference;
$GLOBALS['mockChapaDatabase']->attempts[71] = $manuallyApprovedAttempt;
$GLOBALS['mockChapaDatabase']->orders[42] = [
    'user_id' => 7,
    'payment_status' => 'Paid',
    'total_price' => '123.45',
    'payment_method' => 'Chapa'
];
$manualSnapshot = $manuallyApprovedAttempt + ['total_price' => '123.45'];
chapa_apply_verification($manualSnapshot, make_verification($merchantReference, 'PENDING'));
assert_chapa_test(db()->attempts[71]['status'] === 'MANUALLY_APPROVED', 'A later Chapa notification downgraded a staff-approved payment attempt.');
assert_chapa_test(db()->orders[42]['payment_status'] === 'Paid', 'A later Chapa notification downgraded a staff-approved order.');

$GLOBALS['mockChapaDatabase'] = new MockChapaDatabase();
$older = make_attempt(51, 'FAILED');
$newer = make_attempt(52, 'SUCCESS');
$newer['merchant_reference'] = 'A111111111111111111';
$GLOBALS['mockChapaDatabase']->attempts[51] = $older;
$GLOBALS['mockChapaDatabase']->attempts[52] = $newer;
$GLOBALS['mockChapaDatabase']->orders[41] = [
    'user_id' => 7,
    'payment_status' => 'Paid',
    'total_price' => '123.45',
    'payment_method' => 'Chapa'
];
$olderSnapshot = $older + ['total_price' => '123.45'];
chapa_apply_verification($olderSnapshot, make_verification($older['merchant_reference'], 'FAILED'));
assert_chapa_test(db()->attempts[52]['status'] === 'SUCCESS', 'A failed attempt altered another successful attempt.');
assert_chapa_test(db()->orders[41]['payment_status'] === 'Paid', 'A failed attempt downgraded an order paid by another attempt.');

$GLOBALS['mockChapaDatabase'] = new MockChapaDatabase();
$webhookAttempt['status'] = 'PENDING';
$GLOBALS['mockChapaDatabase']->attempts[51] = $webhookAttempt;
$GLOBALS['mockChapaDatabase']->orders[41] = [
    'user_id' => 7,
    'payment_status' => 'Pending',
    'total_price' => '123.45',
    'payment_method' => 'Chapa'
];
$webhookSnapshot = $webhookAttempt + ['total_price' => '123.45'];
$webhook = ['body_hash' => hash('sha256', 'duplicate delivery'), 'event_type' => 'payment.success'];
$first = chapa_apply_verification($webhookSnapshot, $verifiedResponse, $webhook);
$afterFirst = count(db()->audits);
assert_chapa_test(chapa_webhook_event_processed($webhook['body_hash']), 'Processed webhook was not durably recorded.');
$duplicate = chapa_apply_verification($webhookSnapshot, $verifiedResponse, $webhook);
assert_chapa_test(!$first['duplicate'] && $duplicate['duplicate'], 'Duplicate webhook was not idempotently recognized.');
assert_chapa_test(count(db()->audits) === $afterFirst, 'Duplicate webhook added audit history.');
assert_chapa_test(db()->orders[41]['payment_status'] === 'Paid', 'Valid webhook verification did not mark payment Paid.');

$GLOBALS['mockChapaDatabase'] = new MockChapaDatabase();
$GLOBALS['mockChapaDatabase']->attempts[51] = $stateAttempt;
$GLOBALS['mockChapaDatabase']->orders[41] = [
    'user_id' => 7,
    'payment_status' => 'Pending',
    'total_price' => '123.45',
    'payment_method' => 'Telebirr'
];
try {
    chapa_apply_verification($snapshot, $verifiedResponse);
    throw new RuntimeException('Chapa changed a manual payment order.');
} catch (PaymentWorkflowException $e) {
    assert_chapa_test(db()->orders[41]['payment_status'] === 'Pending', 'Chapa changed a manual payment status.');
}
assert_chapa_test(!db()->inTransaction(), 'A rejected payment transition left a database transaction open.');

echo "Mock Chapa v2 tests passed.\n";
