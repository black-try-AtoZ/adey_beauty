<?php

class CodPaymentCollectionException extends RuntimeException {}

function record_cod_payment_collection($orderId) {
    require_admin();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new CodPaymentCollectionException('COD payment collection requires a POST request.');
    }
    verify_csrf();

    $adminId = (int)(current_user()['id'] ?? 0);
    if ($adminId < 1) {
        throw new CodPaymentCollectionException('The administrator session is invalid.');
    }
    if ($orderId < 1) {
        throw new CodPaymentCollectionException('The requested order is invalid.');
    }

    try {
        db()->beginTransaction();
        $lock = db()->prepare('SELECT payment_method,payment_status FROM orders WHERE id=? FOR UPDATE');
        $lock->execute([$orderId]);
        $order = $lock->fetch();
        if (!$order
            || $order['payment_method'] !== 'Cash on Delivery'
            || $order['payment_status'] !== 'Pending') {
            throw new CodPaymentCollectionException('This COD payment is not eligible for collection.');
        }

        $update = db()->prepare(
            "UPDATE orders SET payment_status='Paid',paid_at=NOW()
             WHERE id=? AND payment_method='Cash on Delivery' AND payment_status='Pending'"
        );
        $update->execute([$orderId]);
        if ($update->rowCount() !== 1) {
            throw new CodPaymentCollectionException('This COD payment is no longer eligible for collection.');
        }

        add_payment_audit(
            $orderId,
            'cod_payment_collected',
            $order['payment_status'],
            'Paid',
            'administrator',
            $adminId,
            null,
            null,
            ['action' => 'cod_payment_collection']
        );
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}
