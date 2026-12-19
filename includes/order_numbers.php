<?php

/**
 * Allocate a customer-facing order number while the checkout transaction is open.
 * The singleton counter row is locked until the surrounding order transaction
 * commits or rolls back, so concurrent checkouts cannot receive the same number.
 */
function allocate_order_number() {
    $database = db();
    if (!$database->inTransaction()) {
        throw new LogicException('Order numbers must be allocated inside the order creation transaction.');
    }

    $lock = $database->prepare(
        'SELECT last_number FROM order_number_sequences WHERE id=1 FOR UPDATE'
    );
    $lock->execute();
    $lastNumber = $lock->fetchColumn();
    if ($lastNumber === false) {
        throw new RuntimeException('The order number sequence is not initialized. Apply migration 004_order_numbers.sql.');
    }

    $nextNumber = (int)$lastNumber + 1;
    if ($nextNumber < 1) {
        throw new RuntimeException('The order number sequence is invalid.');
    }

    $update = $database->prepare(
        'UPDATE order_number_sequences SET last_number=? WHERE id=1 AND last_number=?'
    );
    $update->execute([$nextNumber, (int)$lastNumber]);
    if ($update->rowCount() !== 1) {
        throw new RuntimeException('The order number sequence could not be advanced safely.');
    }

    return 'ADY-' . str_pad((string)$nextNumber, 6, '0', STR_PAD_LEFT);
}

/** Return a stable label even during a controlled migration/backfill window. */
function order_number_label($order) {
    if (is_array($order) && isset($order['order_number']) && is_string($order['order_number']) && $order['order_number'] !== '') {
        return $order['order_number'];
    }
    $id = is_array($order) ? (int)($order['id'] ?? 0) : 0;
    return 'ADY-LEGACY-' . str_pad((string)max(0, $id), 8, '0', STR_PAD_LEFT);
}
