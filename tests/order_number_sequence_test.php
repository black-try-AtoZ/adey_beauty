<?php
require_once __DIR__ . '/../includes/order_numbers.php';

class MockOrderNumberStatement {
    private $database;
    private $sql;
    private $affectedRows = 0;
    public function __construct($database, $sql) { $this->database = $database; $this->sql = $sql; }
    public function execute($values = []) {
        if (strpos($this->sql, 'SELECT last_number') === 0) return true;
        if (strpos($this->sql, 'UPDATE order_number_sequences') === 0) {
            [$next, $expected] = $values;
            if ($this->database->lastNumber !== (int)$expected) return true;
            $this->database->lastNumber = (int)$next;
            $this->affectedRows = 1;
            return true;
        }
        throw new RuntimeException('Unexpected SQL: ' . $this->sql);
    }
    public function fetchColumn() { return $this->database->lastNumber; }
    public function rowCount() { return $this->affectedRows; }
}

class MockOrderNumberDatabase {
    public $lastNumber = 0;
    public $transactionOpen = true;
    public function inTransaction() { return $this->transactionOpen; }
    public function prepare($sql) { return new MockOrderNumberStatement($this, $sql); }
}

$GLOBALS['orderNumberTestDatabase'] = new MockOrderNumberDatabase();
function db() { return $GLOBALS['orderNumberTestDatabase']; }
function assert_order_number_test($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

assert_order_number_test(allocate_order_number() === 'ADY-000001', 'First public order number was not formatted correctly.');
assert_order_number_test(allocate_order_number() === 'ADY-000002', 'Sequence did not increment monotonically.');
assert_order_number_test(order_number_label(['id' => 55, 'order_number' => 'ADY-000055']) === 'ADY-000055', 'Existing public order number was not displayed.');
assert_order_number_test(order_number_label(['id' => 55]) === 'ADY-LEGACY-00000055', 'Legacy fallback order label was not stable.');

$db = db();
$db->transactionOpen = false;
try {
    allocate_order_number();
    throw new RuntimeException('Allocation outside a transaction unexpectedly succeeded.');
} catch (LogicException $e) {
    // Expected: allocation must be coupled to order creation.
}

echo "Order number sequence tests passed.\n";
