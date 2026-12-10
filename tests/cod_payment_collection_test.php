<?php

class MockCodCollectionStatement {
    private $database;
    private $sql;
    private $row = null;
    private $affectedRows = 0;

    public function __construct($database, $sql) {
        $this->database = $database;
        $this->sql = $sql;
    }

    public function execute(array $values) {
        $this->affectedRows = 0;
        if (strpos($this->sql, 'SELECT payment_method,payment_status FROM orders') !== false) {
            $this->row = $this->database->orders[(int)$values[0]] ?? null;
            return true;
        }

        if (strpos($this->sql, "UPDATE orders SET payment_status='Paid'") !== false) {
            $orderId = (int)$values[0];
            $order = $this->database->orders[$orderId] ?? null;
            if ($order
                && $order['payment_method'] === 'Cash on Delivery'
                && $order['payment_status'] === 'Pending') {
                $this->database->orders[$orderId]['payment_status'] = 'Paid';
                $this->database->orders[$orderId]['paid_at'] = 'recorded';
                $this->affectedRows = 1;
            }
            return true;
        }

        throw new RuntimeException('Unexpected COD collection SQL: ' . $this->sql);
    }

    public function fetch() {
        return $this->row;
    }

    public function rowCount() {
        return $this->affectedRows;
    }
}

class MockCodCollectionDatabase {
    public $orders = [];
    public $audits = [];
    public $queries = [];
    private $snapshot = null;

    public function prepare($sql) {
        $this->queries[] = $sql;
        return new MockCodCollectionStatement($this, $sql);
    }

    public function beginTransaction() {
        $this->snapshot = serialize([$this->orders, $this->audits]);
        return true;
    }

    public function commit() {
        $this->snapshot = null;
        return true;
    }

    public function rollBack() {
        if ($this->snapshot !== null) {
            [$this->orders, $this->audits] = unserialize($this->snapshot);
            $this->snapshot = null;
        }
        return true;
    }

    public function inTransaction() {
        return $this->snapshot !== null;
    }
}

$GLOBALS['codCollectionDatabase'] = new MockCodCollectionDatabase();
$GLOBALS['codCollectionIsAdmin'] = true;
$GLOBALS['codCollectionUser'] = ['id' => 27];
$_SERVER['REQUEST_METHOD'] = 'POST';
$GLOBALS['codCollectionCsrfValid'] = true;

function db() {
    return $GLOBALS['codCollectionDatabase'];
}

function require_admin() {
    if (!$GLOBALS['codCollectionIsAdmin']) {
        throw new RuntimeException('Administrator access required.');
    }
}

function current_user() {
    return $GLOBALS['codCollectionUser'];
}

function verify_csrf() {
    if (!$GLOBALS['codCollectionCsrfValid']) {
        throw new RuntimeException('Invalid CSRF token.');
    }
}

function add_payment_audit($orderId, $eventType, $previousStatus, $newStatus, $actorType, $actorId = null, $transactionReference = null, $rejectionReason = null, $metadata = []) {
    db()->audits[] = [
        'order_id' => $orderId,
        'event_type' => $eventType,
        'previous_status' => $previousStatus,
        'new_status' => $newStatus,
        'actor_type' => $actorType,
        'actor_id' => $actorId,
        'transaction_reference' => $transactionReference,
        'rejection_reason' => $rejectionReason,
        'metadata' => $metadata
    ];
}

require_once __DIR__ . '/../payment_actions.php';

function assert_cod_collection_test($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expect_cod_collection_failure($callback, $message) {
    try {
        $callback();
    } catch (Throwable $e) {
        return $e;
    }
    throw new RuntimeException($message);
}

$database = db();
$database->orders[101] = [
    'payment_method' => 'Cash on Delivery',
    'payment_status' => 'Pending',
    'delivery_status' => 'Processing',
    'paid_at' => null
];
record_cod_payment_collection(101);
assert_cod_collection_test($database->orders[101]['payment_status'] === 'Paid', 'COD order was not marked Paid.');
assert_cod_collection_test($database->orders[101]['paid_at'] === 'recorded', 'Payment collection timestamp was not recorded.');
assert_cod_collection_test($database->orders[101]['delivery_status'] === 'Processing', 'Payment collection changed delivery status.');
assert_cod_collection_test(count($database->audits) === 1, 'Successful collection did not create exactly one audit row.');
assert_cod_collection_test(
    $database->audits[0]['event_type'] === 'cod_payment_collected'
        && $database->audits[0]['previous_status'] === 'Pending'
        && $database->audits[0]['new_status'] === 'Paid'
        && $database->audits[0]['actor_type'] === 'administrator'
        && $database->audits[0]['actor_id'] === 27
        && $database->audits[0]['metadata']['action'] === 'cod_payment_collection',
    'Collection audit did not record the action, statuses, or administrator.'
);
assert_cod_collection_test(
    strpos($database->queries[0], 'FOR UPDATE') !== false
        && strpos($database->queries[1], "payment_method='Cash on Delivery'") !== false
        && strpos($database->queries[1], "payment_status='Pending'") !== false,
    'Collection did not lock and conditionally update the eligible COD order.'
);

$auditCount = count($database->audits);
expect_cod_collection_failure(
    static function () {
        record_cod_payment_collection(101);
    },
    'Duplicate collection unexpectedly succeeded.'
);
assert_cod_collection_test(count($database->audits) === $auditCount, 'Duplicate collection added another audit row.');

$database->orders[102] = [
    'payment_method' => 'Telebirr',
    'payment_status' => 'Pending',
    'delivery_status' => 'Processing',
    'paid_at' => null
];
expect_cod_collection_failure(
    static function () {
        record_cod_payment_collection(102);
    },
    'A non-COD payment was collected through the COD action.'
);
assert_cod_collection_test($database->orders[102]['payment_status'] === 'Pending', 'Invalid payment method changed payment status.');

$GLOBALS['codCollectionIsAdmin'] = false;
expect_cod_collection_failure(
    static function () {
        record_cod_payment_collection(102);
    },
    'Unauthorized user reached COD collection.'
);
$GLOBALS['codCollectionIsAdmin'] = true;

$_SERVER['REQUEST_METHOD'] = 'GET';
expect_cod_collection_failure(
    static function () {
        record_cod_payment_collection(102);
    },
    'COD collection accepted a non-POST request.'
);
$_SERVER['REQUEST_METHOD'] = 'POST';

$GLOBALS['codCollectionCsrfValid'] = false;
expect_cod_collection_failure(
    static function () {
        record_cod_payment_collection(102);
    },
    'COD collection accepted an invalid CSRF token.'
);
$GLOBALS['codCollectionCsrfValid'] = true;

assert_cod_collection_test(!$database->inTransaction(), 'A failed collection left a transaction open.');
echo "COD payment collection tests passed.\n";
