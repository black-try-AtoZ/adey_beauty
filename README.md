# Adey Beauty Ethiopia — PHP & MySQL version

This folder is a PHP/MySQL conversion of the uploaded Lumina Cosmetics repository. The supplied source uses React, Node.js/Express and MongoDB; this version uses PHP, MySQL, HTML, CSS and vanilla JavaScript while retaining the source catalogue, Ethiopian skincare content, product imagery, checkout flow and administration features.

The original interface source uses the storefront name **Adey Beauty**. That branding is retained here.

## Main features

- Home page with rotating hero slides, featured products, product catalogue, search and skin-type filters.
- Product details, stock availability and customer reviews.
- Shopping cart with session support for guests and account-based persistence for signed-in customers, restored after login.
- Customer registration, sign-in, profile editing and order history.
- Checkout with saved last-used delivery address, phone and delivery zone; customers can edit these details before each order.
- Ethiopian payment options: Chapa API v2 Hosted Checkout, Telebirr, CBE Birr and Cash on Delivery.
- Order records with VAT (15%), delivery fee calculation and stock updates.
- Admin dashboard, product management, order management, payment status and delivery status.
- The original product image assets and 100-product seed catalogue are included.

## Folder structure

```text
lumina-cosmetics-php/
├── admin/
│   ├── _header.php
│   ├── index.php
│   ├── products.php
│   ├── orders.php
│   └── users.php
├── assets/
│   ├── css/          # Global and page-specific stylesheets
│   ├── js/           # Global and page-specific JavaScript
│   ├── images/       # Images from the supplied project
│   ├── adey-logo.svg
│   └── favicon.svg
├── database/
│   ├── schema.sql
│   ├── seed.php
│   └── products_seed.json
├── includes/
│   ├── header.php
│   ├── footer.php
│   └── product-card.php
├── config.php
├── functions.php
├── index.php
├── product.php
├── cart.php
├── login.php
├── register.php
├── profile.php
├── shipping.php
├── payment.php
├── placeorder.php
├── order.php
├── review.php
├── about.php
└── logout.php
```

## Requirements

- PHP 8.3 or later with PDO MySQL and OpenSSL
- MySQL or MariaDB for local development; TiDB Cloud is supported for production
- Docker for Render deployment
- A web browser

## Local setup using XAMPP

1. Extract this folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`.
4. Select the **Import** tab and import `database/schema.sql`.
5. The default local settings are `localhost:3306`, database `adey_beauty`, user `root`, and an empty password. No configuration edit is needed for a standard XAMPP install.
6. Run the seed script once from a terminal in the project directory:

   ```sh
   php database/seed.php
   ```

   The seed script is CLI-only and intentionally cannot be run through a public browser URL.

7. Open the website:

   `http://localhost/lumina-cosmetics-php/`

If you extracted the folder under a different name, replace `lumina-cosmetics-php` in the URLs with that folder name.

The application reads configuration from process environment variables; PHP does not load `.env` files automatically. `.env.example` documents the supported names and safe local defaults; it is a reference template, not an automatically loaded configuration file. The existing local defaults remain available when `APP_ENV` is not `production`. To override them in a local shell before starting PHP or Apache, set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` in that process environment. Never commit a real `.env` file.

## Render deployment configuration

Create a **Web Service** from the connected GitHub repository, select the `main` branch, and choose **Docker** so Render builds the repository's `Dockerfile`. In the service settings, set **Auto-Deploy** to **On Commit**. Render will build and deploy after each push or merge to the linked branch. This repository has not been deployed as part of these setup instructions.

Set these variables in the Render service's **Environment** settings. Do not put credential values in Git, the Dockerfile, or build arguments.

| Variable | Required value |
| --- | --- |
| `APP_ENV` | `production` |
| `DB_HOST` | TiDB Cloud hostname from its connection dialog |
| `DB_PORT` | TiDB Cloud port from its connection dialog, commonly `4000` |
| `DB_NAME` | Application database name |
| `DB_USER` | TiDB Cloud username exactly as shown in its connection dialog |
| `DB_PASS` | TiDB Cloud password |
| `DB_SSL_CA` | Optional path to a custom CA file; see TiDB TLS below |
| `APP_URL` | Public HTTPS base URL of this application |
| `CHAPA_MODE` | Exactly `test` or `live`; selects the matching private key |
| `CHAPA_TEST_PRIVATE_KEY` | Chapa Test Mode private key; never use a public key |
| `CHAPA_LIVE_PRIVATE_KEY` | Chapa Live Mode private key; keep empty unless Live Mode is selected |
| `CHAPA_WEBHOOK_SECRET` | Secret configured for Chapa Signature webhook authentication |

Render supplies `PORT` at runtime (default `10000`). Apache binds to `0.0.0.0` on that port. The production container requires all five `DB_*` connection values and does not fall back to local MySQL defaults.

## TiDB Cloud connection and TLS

In the TiDB Cloud console, open the target MySQL-compatible cluster and use **Connect** to obtain its host, port, username, and password. Shared Starter/Essential usernames may include an account prefix; use the complete username shown by TiDB Cloud. Configure the cluster's public endpoint and restrict its IP access list to the Render service's current outbound IP addresses rather than allowing unrestricted access.

TiDB Cloud Starter and Essential public connections require TLS 1.2 or 1.3. The application enables server-certificate verification for non-local and production connections, using the system OpenSSL root store by default. If your cluster requires a downloaded/custom CA certificate (for example, a Dedicated cluster), add it in Render as a **Secret File** and set `DB_SSL_CA` to its runtime path, such as `/etc/secrets/tidb-ca.pem`. Do not add CA certificate contents to the repository. Localhost development remains unencrypted for compatibility with the local MySQL/MariaDB setup.

## Order numbers and staff accounts (migrations 004 and 005)

The customer-facing order reference is now separate from the internal `orders.id` primary key. New references use the format `ADY-000001`; internal IDs and foreign keys remain unchanged. The number is allocated from a single transactional counter row while the checkout transaction is open.

Before deploying the updated PHP code:

1. Back up the complete production database and verify the backup can be restored.
2. Pause order creation briefly so new orders cannot be placed during the schema/backfill window.
3. Apply `database/migrations/004_order_numbers.sql` once. It adds a nullable unique `orders.order_number` column and initializes the counter table without changing existing order IDs.
4. Run the backfill in dry-run mode against the same database used by the application:

   ```sh
   php scripts/backfill_order_numbers.php
   ```

5. Review the number of rows and planned `ADY-...` range, then apply it:

   ```sh
   php scripts/backfill_order_numbers.php --apply
   ```

   The backfill orders historical rows by `created_at ASC, id ASC`. It is transactional and refuses to run when both already-numbered and unnumbered orders exist, preventing a late backfill from placing old orders after new ones.
6. Apply `database/migrations/005_staff_roles_and_password_policy.sql` once. It maps existing `is_admin=1` accounts to `administrator`, maps other existing accounts to `customer`, adds the cashier role and password/session-version fields, and permits `cashier` in payment audit actors.
7. Deploy the updated application only after both migrations and the backfill have completed successfully. Then restore order creation.

For TiDB, the application detects the server and verifies `SELECT @@tidb_txn_mode` is `pessimistic`; it does not try to change the setting. This is intentional because TiDB Cloud Starter and Essential expose this variable as read-only. New TiDB clusters default to pessimistic mode, but upgraded older clusters may retain optimistic mode. Resolve an optimistic-mode cluster before deploying this version: the order-number allocator and payment review workflows depend on locking reads. See the official [TiDB transaction-mode documentation](https://docs.pingcap.com/tidb/stable/pessimistic-transaction/) and [system-variable reference](https://docs.pingcap.com/tidb/dev/system-variables/).

The roles are:

- **Administrator:** full administration, including products, orders, payment configuration, customer list and staff/role management.
- **Cashier:** access to the manual payment approval queue and the Telebirr/CBE Birr order review action only.
- **Customer:** shopping and access to their own account and orders.

New staff accounts are created by an administrator from Admin → Staff & roles. The administrator assigns Cashier or Administrator, and the system generates a cryptographically secure temporary password shown once. The staff member must change it at first login. Role changes and password resets increment `auth_version`, invalidating old sessions. The application retains `is_admin` for compatibility but uses `role` as its authorization source of truth. Never grant roles through a customer-facing form.

## Chapa Hosted Checkout (API v2)

The application uses Chapa's v2 hosted checkout, server-side verification, and
authenticated payment webhooks. Set `CHAPA_MODE` to exactly `test` or `live`;
the application uses only `CHAPA_TEST_PRIVATE_KEY` in Test Mode or only
`CHAPA_LIVE_PRIVATE_KEY` in Live Mode. It never falls back between keys. Use a
private key, not a public key, and keep both private keys and
`CHAPA_WEBHOOK_SECRET` server-side. `APP_URL` must be the application's
absolute HTTPS URL in deployment. Chapa checkout is unavailable when the
selected private key, `CHAPA_WEBHOOK_SECRET`, or `APP_URL` is missing.

Initialization sends an integer ETB minor-unit amount (for example, `10000`
means ETB 100), a persisted per-attempt idempotency key, a unique merchant
reference, customer fields available from the saved order and account, and
absolute callback and return URLs. A new payment attempt gets a new merchant
reference and idempotency key; retrying an uncertain initialization reuses
the persisted key. The checkout redirect uses the HTTPS URL returned by Chapa
and is never constructed by the application. Before initialization, the
backend checks the enabled ETB payment methods and their country-specific
minimum/maximum amounts through Chapa's v2 payment-methods endpoint.

The existing `003_chapa_payments.sql` schema stores multiple Chapa attempts per order. Apply migrations `004_order_numbers.sql` through `008_login_rate_limits.sql` as described in `database/migrations/README.md`. The Chapa fee/reference reconciliation update additionally requires `009_chapa_fee_and_reference_reconciliation.sql` before deploying the corresponding code.

### Device/service fee and transaction-reference reconciliation

The app compares the order's merchant amount against Chapa's verified amount. If Chapa reports a customer-debit amount that includes a device/service fee, the app accepts it only when the separately reported `service_fee` exactly explains the difference. The fee is stored separately and is not added to store revenue. Server-side verification uses the unique merchant reference, then stores Chapa's verified transaction reference rather than rejecting it because it differs from a provisional checkout URL path reference.

Administrators and cashiers can also manually approve an unpaid Chapa attempt from the order page after confirming the exact successful transaction in the Chapa merchant dashboard. The staff member must enter the Chapa reference and a confirmation note. This override is audited and does not itself contact Chapa; never use it based only on a customer redirect or screenshot. See `CHAPA_PAYMENT_FIX.md`.

Configure the Chapa dashboard webhook authentication as **CHAPA_SIGNATURE**
and set `CHAPA_WEBHOOK_SECRET` to the corresponding secret in Render. The
production webhook URL is:

`https://adey-beauty.onrender.com/chapa_webhook.php`

The webhook validates the lowercase-hex `x-chapa-signature` HMAC-SHA256
against the exact raw request body before JSON parsing. It verifies payment
events directly with Chapa before changing local payment status. Repeated
deliveries are deduplicated. Payment verification never re-creates orders,
deducts stock, or changes delivery status; the existing order flow handles
stock once.

For local development, `APP_URL=http://localhost/lumina-cosmetics-php2` is
allowed only for local development/test. Use mocked API responses with
`php tests/chapa_mock_test.php`; automated tests make no Chapa API calls and
do not charge money. For a real flow, use Test Mode credentials and run a
genuine Test Mode checkout: create a Chapa order, complete one checkout using
Chapa's Test Mode success simulation, and confirm the order shows Paid only
after verification. Repeat with Chapa's Test Mode failure/cancellation
simulation and confirm the order remains unpaid and can be retried. Use only
the test scenarios and payment details supplied by Chapa; then confirm the
attempt and audit history before enabling Live Mode.

Troubleshooting:

- **401:** confirm the selected mode's matching private key is valid and has
  not been replaced by a public key.
- **403:** ensure `CHAPA_MODE` matches the environment of the selected private
  key; there is no automatic test/live fallback.
- **409:** the merchant reference was already used; retry the same persisted
  operation rather than generating a fresh idempotency key for an HTTP retry.
- **Invalid webhook signature:** verify the Chapa dashboard uses
  **CHAPA_SIGNATURE** and that `CHAPA_WEBHOOK_SECRET` matches the configured
  secret. The request body must remain unmodified before checking.
- **Missing credentials:** set `CHAPA_MODE` and only the corresponding
  `CHAPA_TEST_PRIVATE_KEY` or `CHAPA_LIVE_PRIVATE_KEY` in Render.

## Demo administrator

- Email: `admin@email.com`
- Temporary password: `123456`

The seed script marks the demo administrator as requiring a password change at first login. Replace this demo credential before putting the site online. Do not reuse it for a production administrator.

## Payment note

Telebirr and CBE Birr remain manual receipt-based workflows; they do not
connect to their payment APIs. Cash on Delivery remains available. A Chapa
order is marked Paid only after server-side v2 verification matches its
merchant reference, expected integer amount, ETB currency, and environment.

Manual Telebirr and CBE Birr payments support Cloudinary receipt uploads with
a 5 MB per-file limit. Configure `CLOUDINARY_CLOUD_NAME`,
`CLOUDINARY_API_KEY`, and `CLOUDINARY_API_SECRET` in the deployment
environment. New receipts use authenticated Cloudinary delivery and are
proxied through an ownership-checked application endpoint. A real Cloudinary
upload and private-delivery test must be completed before production use.
Receipts uploaded by the earlier public-delivery implementation require the
reviewed CLI conversion documented in `database/migrations/README.md`.

## Pricing and delivery

- VAT: 15% of the items subtotal.
- Addis Ababa Core delivery: 150 ETB.
- Addis outskirts delivery: 250 ETB.
- Regional cities delivery: 400 ETB.
- Delivery is free when the items subtotal is at least 3,000 ETB.

## Security and production notes

Before production use, configure HTTPS, replace the demo administrator credential, use a dedicated database account, review PHP error display settings, and add login rate limiting and email verification. Verify Chapa Test Mode end-to-end before enabling Live Mode. Product image upload remains a separate planned feature; product image paths can be edited in the admin product form using the existing project images.

## Phase 5 & 6 additions

- Apply `database/migrations/007_contact_blog.sql` after migrations 001–006.
- Public contact page: `contact.php`; administrator inbox: `admin/contact-messages.php`.
- Public journal: `blog.php`; article page: `blog-post.php`; administrator publishing: `admin/blog.php`.
- Configure official social URLs with `SOCIAL_INSTAGRAM_URL`, `SOCIAL_FACEBOOK_URL`, `SOCIAL_TIKTOK_URL`, and `SOCIAL_YOUTUBE_URL` in the deployment environment. Values must be HTTPS URLs; unset values are not displayed.
- Dashboard analytics are database-driven and available at `admin/index.php`.
- See `PHASE_5_6_IMPLEMENTATION.md` for migration and operational notes.


### Contact notifications and login protection

- Apply database migration `008_login_rate_limits.sql` after migrations 001–007.
- Login throttling uses hashed email and IP buckets (10 failed attempts per email and 30 per IP per 15-minute window; 15-minute temporary block).
- Configure `RESEND_API_KEY`, `CONTACT_NOTIFICATION_EMAIL`, and `CONTACT_FROM_EMAIL` to enable Contact Us email notifications. The contact message is persisted before notification delivery is attempted.
- The Docker image installs PHP cURL for the Resend API request.


## Customer cart and delivery details (migration 010)

Migration `010_customer_cart_and_delivery_profiles.sql` adds two customer-owned tables. `customer_cart_items` stores each signed-in customer's current product quantities, so the cart is restored after signing out and signing back in (and on another browser after signing in). Guest carts remain session-based and are merged into the account cart at registration or login. When an order is successfully placed, its cart rows are cleared. `customer_delivery_profiles` remembers the customer's most recently submitted delivery address, phone number, and delivery zone. These values are prefilled on the next checkout and remain editable. Apply migration 010 after migrations 001–009 and before deploying the matching PHP code. Existing order delivery details are not changed.

## Staff sign-in behavior

After a staff member signs in, the application sends them directly to the required password-change screen if their account is marked for a password change. Once the password is updated, an administrator goes directly to the Admin Dashboard and a cashier goes directly to Payment Approvals. Staff are redirected away from customer-only account, cart, and checkout pages to their staff workspace; staff accounts do not display customer order history.
