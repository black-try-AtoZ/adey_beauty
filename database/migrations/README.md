# Payment workflow database migration

After applying `001_payment_workflow.sql`, apply
`002_payment_method_settings.sql` to add separate Telebirr and CBE Birr enable
flags and customer-facing instructions. It checks each column independently,
records its own marker, and can be safely rerun after completion or a partial
run. It only adds columns with defaults and does not rewrite payment settings
or seed account details.

After applying `002_payment_method_settings.sql`, apply
`003_chapa_payments.sql` to add Chapa payment-attempt tracking and webhook
delivery deduplication. The migration creates new tables only and can be
rerun; it does not rewrite orders, receipts, or payment audit history. Back up
and test against a disposable database before applying it to any shared
environment.

Run it only after confirming that `001_payment_workflow` and
`002_payment_method_settings` are applied:

```sh
mysql -h DB_HOST -P DB_PORT -u DB_USER -p adey_beauty \
  < database/migrations/003_chapa_payments.sql
```

The Chapa tables store each merchant reference, provider reference,
idempotency key, expected integer ETB amount, hosted checkout URL, payment
state, and signed-webhook payload hash. Do not populate them manually or
delete their rows as part of normal order management. The application adds
verification events to the existing append-style `payment_audit_log`.

The Chapa API v2 application update does not require migration 004:
`chapa_payment_attempts` already supports multiple rows per order and has
unique merchant references, Chapa references, and idempotency keys, plus mode,
status, checkout URL, and timestamps. No migration is part of the local code
update, and this migration guide does not instruct production operators to
re-run migration 003.

To confirm the migration without changing data:

```sql
SHOW CREATE TABLE chapa_payment_attempts;
SHOW CREATE TABLE chapa_webhook_events;
SELECT COUNT(*) FROM chapa_payment_attempts;
SELECT COUNT(*) FROM chapa_webhook_events;
```

`001_payment_workflow.sql` prepares the existing schema for a future payment
workflow. It changes no application code and does not migrate or reinterpret
existing order records. Do not run it against a live database until it has been
reviewed and tested against a disposable copy.

## Before running

1. **Back up the complete target database.** For MySQL, use a protected backup
   location and a database account with the necessary read privileges:

   ```sh
   mysqldump --single-transaction --triggers --routines -h DB_HOST -P DB_PORT \
     -u DB_USER -p adey_beauty > adey_beauty-before-payment-workflow.sql
   ```

   `-p` prompts for the password. Protect the backup because it contains
   customer and order data. For TiDB Cloud, also use the cluster's supported
   export/backup workflow and confirm the backup can be restored.

2. **Inspect the actual target schema**; do not rely only on `schema.sql`.
   Connect to the intended database and check:

   ```sql
   SELECT VERSION(), DATABASE();
   SHOW CREATE TABLE users;
   SHOW CREATE TABLE products;
   SHOW CREATE TABLE orders;
   SHOW CREATE TABLE order_items;

   SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
   FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME IN ('users', 'products', 'orders', 'order_items');

   SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
   FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME IN ('orders', 'order_items')
   ORDER BY TABLE_NAME, ORDINAL_POSITION;

   SELECT TABLE_NAME, INDEX_NAME, COLUMN_NAME, NON_UNIQUE
   FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME IN ('orders', 'order_items')
   ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

   SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME,
          REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
   FROM information_schema.KEY_COLUMN_USAGE
   WHERE TABLE_SCHEMA = DATABASE()
     AND REFERENCED_TABLE_NAME IS NOT NULL
   ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;
   ```

   The migration was based on `database/schema.sql`: `users.id`,
   `orders.id`, and the related IDs are signed `INT`; `orders.payment_method`
   is an ENUM containing `Telebirr`, `CBE Birr`, and `Cash on Delivery`;
   `orders.payment_status` is an ENUM containing `Pending` and `Paid`; and the
   tables use InnoDB. Confirm that the target has these required tables and
   compatible ID types, and inspect any local additions before proceeding.
   The two payment columns are widened to `VARCHAR(255)` so their existing
   values are retained and `Chapa`, `Awaiting Payment`, `Rejected`, `Failed`,
   and `Cancelled` can be stored. `delivery_status` is not changed.

   The migration table names must be unused before first application. If a
   table already exists, inspect its definition and data rather than relying
   on `CREATE TABLE IF NOT EXISTS` to reconcile it.

## Test against a disposable database

1. Restore a recent backup or a sanitized schema-and-data copy into an isolated
   local MySQL-compatible instance. Do not use the application configuration
   or the existing local database as the test target.
2. Record baseline row counts for `users`, `products`, `orders`, and
   `order_items`, and keep a copy of the pre-migration `SHOW CREATE TABLE
   orders` output.
3. Execute the migration while connected to the disposable target:

   ```sh
   mysql -h DB_HOST -P DB_PORT -u DB_USER -p adey_beauty \
     < database/migrations/001_payment_workflow.sql
   ```

4. Confirm the command exits successfully. DDL may auto-commit; if any
   statement fails, stop and inspect the database before retrying.

## Verify the result

Run the inspection queries above again, then verify the following:

```sql
SHOW CREATE TABLE orders;
SHOW CREATE TABLE checkout_idempotency;
SHOW CREATE TABLE payment_receipts;
SHOW CREATE TABLE payment_settings;
SHOW CREATE TABLE payment_audit_log;

SELECT migration_id, applied_at
FROM payment_workflow_migrations
WHERE migration_id = '001_payment_workflow';

SELECT TABLE_NAME, INDEX_NAME, COLUMN_NAME, NON_UNIQUE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('checkout_idempotency', 'payment_receipts',
                     'payment_settings', 'payment_audit_log')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('checkout_idempotency', 'payment_receipts',
                     'payment_settings', 'payment_audit_log')
  AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;

SELECT payment_method, payment_status, COUNT(*) AS order_count
FROM orders
GROUP BY payment_method, payment_status;
```

Compare the four baseline row counts with the post-migration counts. Existing
orders should remain readable with their original payment method, payment
status, and delivery status. New methods/statuses are represented by strings;
the database does not automatically change any existing status.

The unique `(user_id, idempotency_token)` key scopes a token to a customer;
`order_id` is also unique. Future checkout code must generate a high-entropy
token per checkout attempt and claim/use it in the same database transaction
as order creation. A unique constraint prevents the same customer/attempt
token from being associated with multiple orders; this migration alone does
not add checkout behavior.

`payment_receipts` intentionally has no unique constraint on `order_id`, so
resubmissions create new rows. Store `original_filename` as a sanitized
filename only; future upload code must not treat it as a local path.
`payment_settings` is not seeded, so no real payment account information is
inserted.

`payment_audit_log.event_type` is a string for extensibility. Use stable
identifiers such as `payment_initiated`, `receipt_submitted`,
`receipt_resubmitted`, `payment_approved`, `payment_rejected`,
`chapa_payment_initiated`, `chapa_retry_started`, `chapa_initialized`,
`chapa_initialization_failed`, `chapa_verification_succeeded`,
`chapa_verification_pending`, `chapa_verification_failed`,
`chapa_verification_mismatch`, `chapa_additional_success`,
`cod_collection_confirmed`, and `order_payment_cancelled`. The table is an
append-history structure; this
migration does not add application update/delete operations. To enforce
append-only behavior operationally, use a database account for audit writers
with `SELECT` and `INSERT` privileges but without `UPDATE` or `DELETE`.

## Failure and recovery

MySQL-compatible DDL is not generally transactional, and TiDB may commit DDL
operations separately. Do not assume a rollback command can undo a partially
applied migration. If execution fails:

1. Stop; do not drop tables or remove columns.
2. Inspect `SHOW CREATE TABLE` and `payment_workflow_migrations` to identify
   the completed statements.
3. If the schema is the expected partial result, this migration is designed
   to be safely re-run: the payment-column modifications preserve values,
   table creation uses `IF NOT EXISTS`, and the tracking insert is idempotent.
4. If an object has an unexpected definition or incompatible data, restore
   the verified backup to a separate database and resolve the difference
   before continuing. Do not overwrite the original database as a recovery
   shortcut.
5. After recovery, repeat all verification steps and retain the backup until
   the application has been separately validated.

The migration marker is inserted only at the end. Its absence indicates that
the migration did not complete successfully, but its presence is not a
substitute for checking the actual schema.

`002_payment_method_settings.sql` requires `001_payment_workflow.sql` to have
created `payment_settings` and `payment_workflow_migrations`. It adds each
missing column through a separately prepared `ALTER TABLE` and adds marker
`002_payment_method_settings` only after all column checks complete. It does
not modify existing account values. As with all MySQL-compatible DDL, a failed
statement can leave earlier columns applied; rerun only after inspecting the
resulting schema.

## Securing legacy Cloudinary receipt assets

New receipt uploads use Cloudinary's `authenticated` delivery type. The
application serves them through `receipt.php`, which checks the signed-in
customer's order ownership (or administrator access) and proxies a
time-limited private download without returning a Cloudinary URL to the
browser.

Receipts uploaded by earlier Phase 4 code may still use public Cloudinary
delivery. After setting Cloudinary credentials and taking a database backup,
inspect the target and use the explicit CLI backfill only after approval:

```sh
APP_ENV=production php scripts/secure_legacy_payment_receipts.php
```

The dry run reports the number of legacy public receipts and their IDs. It
does not make Cloudinary requests or modify the database. For production, the
future apply command is:

```sh
APP_ENV=production php scripts/secure_legacy_payment_receipts.php --apply --confirm-cloudinary-changes --confirm-production
```

The apply operation uses Cloudinary's [Upload API `rename` operation](https://cloudinary.com/documentation/image_upload_api_reference_rename_public_id)
with `to_type=authenticated`, preserving the existing public ID. It verifies
the delivery type and asset identity through the [Admin API resource endpoint](https://cloudinary.com/documentation/admin_api_resources_get_details_of_a_single_resource_by_public_id)
before updating the matching receipt row. It does not download or delete the
original, create a new public ID, or change the receipt/order relationship.
If Cloudinary converts an asset but the process fails before updating the
database, a rerun detects the already-authenticated asset and safely finalizes
its URL. Failed rows are reported with their receipt IDs and left eligible for
retry.

The rename request asks Cloudinary to invalidate cached copies; that request
is not proof that invalidation has propagated. After waiting for Cloudinary's
documented propagation interval, test the exact old public URL from an
unauthenticated client (for example, `curl -sS -o /dev/null -w '%{http_code}\n' 'OLD_PUBLIC_URL'`).
Verify it no longer returns the receipt content, and separately verify
`receipt.php?id=RECEIPT_ID` still works for an authorized user. Do not report
the old URL as revoked until those checks have been performed. Do not run the
apply command until Cloudinary credentials, the database backup, target
database, and intended changes have been reviewed.

## Applying to TiDB Cloud later

Use the TiDB Cloud connection details and TLS settings from the cluster's
Connect instructions, and ensure the migration account has `ALTER`, `CREATE`,
`INDEX`, `REFERENCES`, `INSERT`, and metadata-inspection privileges. First
restore/test on an isolated TiDB-compatible cluster, then take/verify a
production backup and schedule the change for an approved maintenance window.
Run the same `mysql` client command over the TLS connection, with credentials
prompted rather than embedded in shell history. Use the exact database selected
for the application and verify it with `SELECT DATABASE()` before execution.

The SQL avoids stored procedures, triggers, and MySQL-only conditional
`ALTER TABLE` clauses. It uses standard MySQL-compatible `CREATE TABLE`,
`ALTER TABLE ... MODIFY COLUMN`, indexes, and foreign keys. TiDB supports
foreign keys starting in v6.6.0 (generally available from v8.5.0); verify the
target cluster version and test FK enforcement/performance before applying,
especially for foreign-key-bearing tables. No receipt binaries or real payment
account details are inserted by this migration.
