# Chapa payment reconciliation fix

## Problems addressed

1. Chapa may report a device/service fee separately from the merchant amount, or expose a customer-debit amount that includes that fee. The app now compares the order amount against the verified merchant amount and accepts an inclusive amount only when the provider-reported `service_fee` exactly accounts for the difference. It never accepts an arbitrary overpayment/difference.
2. The app now uses the attempt's unique merchant reference for server-side verification. The verified Chapa reference returned by the verification endpoint is stored as the authoritative provider reference. This avoids rejecting a successful payment because the checkout URL/session reference and verified transaction reference are represented differently.
3. A staff manual-approval path is available for Chapa, similar to Telebirr/CBE Birr. Administrators and cashiers can enter the Chapa transaction reference and a required confirmation note after checking the Chapa merchant dashboard. The override is audited and marks the attempt `MANUALLY_APPROVED`.

## Files changed

- `chapa.php`: fee-aware amount reconciliation, provider reference handling, provider metadata persistence, webhook notification handling.
- `chapa_return.php`, `chapa_webhook.php`: verify by merchant reference.
- `order.php`: audited manual Chapa approval form/action.
- `admin/payment-approvals.php`: Chapa attention queue.
- `functions.php`: cashier access to unpaid Chapa orders with attempts.
- `database/migrations/009_chapa_fee_and_reference_reconciliation.sql`: provider reconciliation columns.
- `tests/chapa_mock_test.php`: fee/reference regression tests.

## Deployment

1. Back up TiDB and inspect `SHOW CREATE TABLE chapa_payment_attempts`.
2. Apply migration 009 after migration 003.
3. Deploy the PHP changes.
4. In Chapa test mode, complete a payment where Chapa reports a non-zero service fee. Confirm the order becomes Paid only after server-side verification and the fee is stored separately.
5. Test a verification response whose `chapa_reference` differs from the provisional checkout URL reference but whose `merchant_reference` matches. Confirm the provider reference is updated and the order is paid.
6. Test pending/failed/abandoned transactions; they must not become Paid automatically.
7. Test cashier and administrator manual approval after confirming a successful payment in the Chapa Dashboard. Confirm the order, attempt status, transaction reference, and audit log.

Manual approval is an explicit staff override and must only be used after independent confirmation in Chapa. It does not contact or verify with Chapa itself.

## Verification limitation

Automated PHP mock tests can run locally. A real TiDB migration and live Chapa transaction cannot be executed in this environment unless the database and Chapa test credentials are configured.
