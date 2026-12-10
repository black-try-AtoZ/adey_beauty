# Adey Beauty Ethiopia — PHP & MySQL version

This folder is a PHP/MySQL conversion of the uploaded Lumina Cosmetics repository. The supplied source uses React, Node.js/Express and MongoDB; this version uses PHP, MySQL, HTML, CSS and vanilla JavaScript while retaining the source catalogue, Ethiopian skincare content, product imagery, checkout flow and administration features.

The original interface source uses the storefront name **Adey Beauty**. That branding is retained here.

## Main features

- Home page with rotating hero slides, featured products, product catalogue, search and skin-type filters.
- Product details, stock availability and customer reviews.
- Session-based shopping cart.
- Customer registration, sign-in, profile editing and order history.
- Checkout with delivery address, phone and delivery zone.
- Ethiopian payment options: Chapa Hosted Checkout (Test Mode), Telebirr, CBE Birr and Cash on Delivery.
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

Render supplies `PORT` at runtime (default `10000`). Apache binds to `0.0.0.0` on that port. The production container requires all five `DB_*` connection values and does not fall back to local MySQL defaults.

## TiDB Cloud connection and TLS

In the TiDB Cloud console, open the target MySQL-compatible cluster and use **Connect** to obtain its host, port, username, and password. Shared Starter/Essential usernames may include an account prefix; use the complete username shown by TiDB Cloud. Configure the cluster's public endpoint and restrict its IP access list to the Render service's current outbound IP addresses rather than allowing unrestricted access.

TiDB Cloud Starter and Essential public connections require TLS 1.2 or 1.3. The application enables server-certificate verification for non-local and production connections, using the system OpenSSL root store by default. If your cluster requires a downloaded/custom CA certificate (for example, a Dedicated cluster), add it in Render as a **Secret File** and set `DB_SSL_CA` to its runtime path, such as `/etc/secrets/tidb-ca.pem`. Do not add CA certificate contents to the repository. Localhost development remains unencrypted for compatibility with the local MySQL/MariaDB setup.

## Chapa Hosted Checkout (Test Mode)

Chapa integration is restricted to Test Mode. Configure `CHAPA_MODE=test`,
`CHAPA_TEST_SECRET_KEY`, `CHAPA_WEBHOOK_SECRET`, and `APP_URL` in the server
environment. Copy `CHAPA_TEST_SECRET_KEY` from the Chapa Dashboard while
Test Mode is selected. Chapa is disabled if either required secret is missing.
The application does not fall back to a generic or Live Mode secret and does
not infer key mode from the key's string format. Never place these values in
HTML, JavaScript, URLs, logs, or source control.

Apply `database/migrations/003_chapa_payments.sql` after migrations 001 and
002. Customers select Chapa at checkout, then continue to the hosted checkout.
The integration uses Chapa's v1 transaction initialize and verify endpoints.
Amounts stay in integer minor units in the database and are sent to Chapa as
ordinary ETB amounts (for example, `123.45`), not as minor-unit values. The
return page and signed webhook both verify payment server-side before the
order can become Paid. The webhook validates either documented Chapa signature
header before parsing an event, including the raw-body HMAC in
`x-chapa-signature`. Pending and failed attempts
remain visible in order history, and only verified terminal failures can be
retried. Chapa payment verification does not deduct stock again; stock is
reserved once by the existing transactional order-creation flow.

Administrators can review Chapa attempt references and payment audit history
from the order page and explicitly re-check an attempt with Chapa. They cannot
manually approve a Chapa payment; only a verified server response can mark it
Paid.

For local development, set `APP_URL` to the actual local application URL, for
example `http://localhost/lumina-cosmetics-php2`. A deployed application must
use its HTTPS base URL. Configure the Chapa webhook URL in the Chapa Test Mode
dashboard as `https://your-host/chapa_webhook.php` and select Chapa Signature
authentication. Test using mocked responses before configuring Chapa's
credentials. This repository change does not constitute a real Chapa payment
test.

## Demo administrator

- Email: `admin@email.com`
- Password: `123456`

Sign in and open **Admin** to manage products, orders and customers. Change the demo password before putting the site online.

## Payment note

Telebirr and CBE Birr remain manual receipt-based workflows; they do not
connect to their payment APIs. Cash on Delivery remains available. A Chapa
order is marked Paid only after server-side Test Mode verification matches its
merchant reference, expected amount, ETB currency, and environment.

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

This is a learning/demo conversion. Before production use, configure HTTPS, change the demo administrator password, use a dedicated database account, review PHP error display settings, add rate limiting and email verification, and integrate official payment provider APIs. Upload handling is intentionally not included in this version; product image paths can be edited in the admin product form using the existing project images.
