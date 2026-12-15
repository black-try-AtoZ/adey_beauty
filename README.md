# Adey Beauty Ethiopia — PHP & MySQL version

This folder is a PHP/MySQL conversion of the uploaded Lumina Cosmetics repository. The supplied source uses React, Node.js/Express and MongoDB; this version uses PHP, MySQL, HTML, CSS and vanilla JavaScript while retaining the source catalogue, Ethiopian skincare content, product imagery, checkout flow and administration features.

The original interface source uses the storefront name **Adey Beauty**. That branding is retained here.

## Main features

- Home page with rotating hero slides, featured products, product catalogue, search and skin-type filters.
- Product details, stock availability and customer reviews.
- Session-based shopping cart.
- Customer registration, sign-in, profile editing and order history.
- Checkout with delivery address, phone and delivery zone.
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
6. Run the seed script once by opening:

   `http://localhost/lumina-cosmetics-php/database/seed.php`

7. Open the website:

   `http://localhost/lumina-cosmetics-php/`

If you extracted the folder under a different name, replace `lumina-cosmetics-php` in the URLs with that folder name.

The application reads configuration from process environment variables; PHP does not load `.env` files automatically. `.env.example` documents the supported names and safe local defaults. The existing local defaults remain available when `APP_ENV` is not `production`. To override them in a local shell before starting PHP or Apache, set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` in that process environment. Never commit a real `.env` file.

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

The existing `003_chapa_payments.sql` schema already stores multiple attempts
per order, merchant and Chapa references, idempotency keys, amounts, modes,
statuses, and checkout URLs. No migration 004 is required. Do not edit or
re-run migrations 001, 002, or 003 as part of this application update.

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
- Password: `123456`

Sign in and open **Admin** to manage products, orders and customers. Change the demo password before putting the site online.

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

This is a learning/demo conversion. Before production use, configure HTTPS, change the demo administrator password, use a dedicated database account, review PHP error display settings, and add rate limiting and email verification. Verify Chapa Test Mode end-to-end before enabling Live Mode. Upload handling is intentionally not included in this version; product image paths can be edited in the admin product form using the existing project images.
