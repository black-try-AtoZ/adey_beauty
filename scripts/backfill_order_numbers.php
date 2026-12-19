<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../functions.php';

$apply = in_array('--apply', $argv, true);

try {
    if (!$apply) {
        $count = (int)db()->query("SELECT COUNT(*) FROM orders WHERE order_number IS NULL OR order_number=''")->fetchColumn();
        $assigned = (int)db()->query("SELECT COUNT(*) FROM orders WHERE order_number IS NOT NULL AND order_number<>''")->fetchColumn();
        $last = (int)db()->query('SELECT last_number FROM order_number_sequences WHERE id=1')->fetchColumn();
        echo "Dry run only. No database changes were made.\n";
        echo "Orders requiring a public number: {$count}\n";
        echo "Orders already numbered: {$assigned}\n";
        echo 'Current sequence value: ' . $last . "\n";
        if ($count > 0) {
            echo 'Planned range: ADY-' . str_pad((string)($last + 1), 6, '0', STR_PAD_LEFT)
                . ' through ADY-' . str_pad((string)($last + $count), 6, '0', STR_PAD_LEFT) . "\n";
        }
        echo "Run with --apply after taking a verified database backup and pausing order creation.\n";
        exit(0);
    }

    db()->beginTransaction();
    $sequence = db()->prepare('SELECT last_number FROM order_number_sequences WHERE id=1 FOR UPDATE');
    $sequence->execute();
    $lastNumber = $sequence->fetchColumn();
    if ($lastNumber === false) {
        throw new RuntimeException('Order number sequence row is missing. Apply migration 004_order_numbers.sql first.');
    }

    $assignedCount = (int)db()->query("SELECT COUNT(*) FROM orders WHERE order_number IS NOT NULL AND order_number<>''")->fetchColumn();
    $unassignedCount = (int)db()->query("SELECT COUNT(*) FROM orders WHERE order_number IS NULL OR order_number=''")->fetchColumn();
    if ($assignedCount > 0 && $unassignedCount > 0) {
        throw new RuntimeException('Some orders already have public numbers while others do not. Run the backfill before deploying code that creates new public order numbers.');
    }

    $orders = db()->query(
        "SELECT id FROM orders
         WHERE order_number IS NULL OR order_number=''
         ORDER BY created_at ASC, id ASC
         FOR UPDATE"
    )->fetchAll(PDO::FETCH_COLUMN);

    $nextNumber = (int)$lastNumber;
    $updateOrder = db()->prepare('UPDATE orders SET order_number=? WHERE id=? AND (order_number IS NULL OR order_number=\'\')');
    foreach ($orders as $orderId) {
        $nextNumber++;
        $number = 'ADY-' . str_pad((string)$nextNumber, 6, '0', STR_PAD_LEFT);
        $updateOrder->execute([$number, (int)$orderId]);
        if ($updateOrder->rowCount() !== 1) {
            throw new RuntimeException('Could not safely backfill order #' . (int)$orderId . '.');
        }
    }

    $updateSequence = db()->prepare('UPDATE order_number_sequences SET last_number=? WHERE id=1');
    $updateSequence->execute([$nextNumber]);
    db()->commit();

    echo 'Backfilled ' . count($orders) . " order(s).\n";
    echo 'Next order will be ADY-' . str_pad((string)($nextNumber + 1), 6, '0', STR_PAD_LEFT) . ".\n";
} catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    fwrite(STDERR, 'Order number backfill failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
