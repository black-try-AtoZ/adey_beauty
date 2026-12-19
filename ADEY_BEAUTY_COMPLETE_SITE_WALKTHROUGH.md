# Adey Beauty — Complete Website Walkthrough

**Purpose:** A practical guide to using and managing the Adey Beauty online store. It explains the customer journey, administrator workspace, cashier workspace, payments, delivery, content management, security, and deployment requirements in plain language.

**Project type:** PHP e-commerce application with MySQL-compatible database (TiDB Cloud supported), deployed on Render.

---

## 1. Understanding the website

Adey Beauty has three main account types:

| Account | Main purpose | Where the account goes after sign-in |
|---|---|---|
| Customer | Browse products, manage a cart, place orders, submit payment evidence, and view their own orders | Customer account/profile |
| Cashier | Review manual payment submissions and assist with payment approval | Payment Approvals workspace |
| Administrator | Manage the store, products, orders, payments, staff, blog posts, and contact messages | Admin Dashboard |

A staff member is not a customer account. Staff accounts cannot use customer checkout or see a customer's order history. The application redirects administrators and cashiers to their own workspaces when they open customer-only account or checkout pages.

## 2. Public website: what visitors and customers can do

### 2.1 Home page

The home page is the store's main entry point. Visitors can:

1. Browse the product catalogue.
2. Open a product to read its details.
3. Add products to the shopping cart.
4. Navigate to the About, Journal, and Contact pages.
5. Create a customer account or sign in.

Adding an item updates the cart count and displays a confirmation without requiring the visitor to leave the product listing.

### 2.2 Product details

A product page provides the product information maintained by the administrator, including its name, image, description, brand/category information, price, stock availability, and customer review information.

Customers can add available products to their cart. The server checks stock; customers cannot successfully order more units than are available.

### 2.3 Shopping cart

The cart displays selected products, quantities, item prices, and the current subtotal. Customers can:

- Change a product quantity.
- Remove a product.
- Continue shopping.
- Proceed to delivery information.

**Cart persistence:** Guest carts are held in the browser's PHP session. After the customer signs in or registers, the cart is associated with their account. With migration 010 applied, the account cart is saved in the database and restored when that customer signs in again, including from another browser. A successful order clears the cart. A different account must not receive another customer's saved cart.

### 2.4 Customer registration and sign-in

A customer registers with a name, email address, and password. The application validates the submitted information and stores a password hash, not the plain-text password.

On sign-in, the application checks the credentials and the account role. Customers are sent to their customer account. Administrators and cashiers are sent directly to their staff workspaces. Staff members with a forced password-change flag are sent to the password-change screen first.

### 2.5 Customer account

A customer can update their name, email, and password, and see their own order history. Each order can be opened to see its details and current payment/delivery status.

Customers cannot view another customer's orders by changing an order ID in the address bar; order access is checked against the signed-in customer's account.

### 2.6 Delivery information and remembered details

At checkout, the customer enters:

- Delivery address.
- Contact phone number.
- Delivery zone.

The available delivery zones are:

| Zone | Delivery charge |
|---|---:|
| Addis Ababa Core | ETB 150 |
| Addis Ababa Outskirts | ETB 250 |
| Regional Cities | ETB 400 |

Delivery is free when the item subtotal is at least ETB 3,000. VAT is calculated at 15% according to the checkout calculation.

**Remembered delivery details:** After migration 010 is applied, the latest valid delivery address, phone number, and zone submitted by a customer are saved to that customer's delivery profile. The next checkout pre-fills those details. The customer can edit any field before continuing. Saving new details does not rewrite old orders; each order keeps the delivery information that was submitted for that order.

### 2.7 Payment selection

The application supports the following payment paths:

**Telebirr and CBE Birr — manual payment**

1. The customer selects the enabled payment method.
2. The website shows the configured payment instructions/account details.
3. The customer transfers the amount using the external payment application/bank process.
4. The customer uploads a payment receipt or screenshot.
5. The payment remains pending until an authorized staff member reviews it.
6. Staff approve or reject it. A rejection should include a reason; the customer can correct the issue and submit again where allowed.

These are receipt-based workflows; they are not direct Telebirr or CBE Birr API integrations.

**Chapa — hosted checkout**

1. The customer selects Chapa.
2. The application creates a payment attempt and redirects the customer to Chapa's hosted checkout.
3. Chapa processes the payment.
4. The application verifies the payment server-side and uses the merchant reference to reconcile the attempt.
5. A verified successful payment becomes Paid. A redirect by itself is not proof of payment.

The application separately records a reported Chapa service/device fee when it can reconcile that fee with the verified amount. The fee is not added to the store's order revenue. If the amount difference cannot be explained by the reported fee, verification is rejected rather than silently accepting the mismatch.

An administrator or cashier can manually approve an unpaid Chapa attempt only after checking the successful transaction in the Chapa merchant dashboard. The staff member must enter the actual Chapa reference and a confirmation note. This is an audited staff override; it does not perform automatic Chapa verification.

**Cash on Delivery**

The customer places the order and pays on delivery. Staff must confirm collection through the order/payment workflow. The order must not be marked paid merely because it was placed.

### 2.8 Order confirmation and order history

After order placement, the website creates an order with a public reference such as `ADY-000001`. The internal database order ID remains separate. The order stores the delivery details, line items, quantities, price snapshot, VAT, delivery charge, total, payment method, payment status, and delivery status.

Stock is reduced as part of order creation. The checkout flow uses an idempotency record to reduce the risk of creating duplicate orders when a customer retries a submission.

### 2.9 Product reviews

A review is linked to the customer and product. The verified-purchase logic checks for a qualifying paid and delivered order containing that product. Customers should not be able to claim a verified purchase without the corresponding order history.

### 2.10 About, Journal, and Contact pages

- **About:** explains the store and its identity.
- **Journal:** displays published blog posts.
- **Contact:** accepts visitor messages and stores them for staff review. Optional email notification can be enabled with Resend configuration. A notification failure should not discard a message that has already been stored.

---

## 3. Administrator workspace

### 3.1 Entering the Admin Dashboard

An administrator signs in with the administrator account. After any required first-login password change, the application redirects directly to `admin/index.php`. The administrator does not need to visit the customer profile and click an Admin button.

The dashboard provides a high-level view of store activity, including product/order/customer counts, paid revenue, pending payments, recent contact messages, and sales/order charts where data exists.

### 3.2 Product management

From **Admin → Products**, an administrator can manage the store catalogue. This includes maintaining product information, price, stock, and product images. Cloudinary must be configured for the hosted image-upload workflow. Keep Cloudinary credentials in the hosting environment, never in source control.

Before reducing stock or deleting a product, consider existing order history and the product references held by order items and reviews.

### 3.3 Order management

From **Admin → Orders**, the administrator can inspect customer orders and manage the order/delivery workflow. Payment status and delivery status are separate concepts:

- Payment status answers whether the customer has paid.
- Delivery status answers whether the order has been delivered.

Do not mark an order delivered merely because its payment was approved, or mark it paid merely because it was delivered.

### 3.4 Payment settings

From **Admin → Payment settings**, the administrator configures whether Telebirr and CBE Birr are enabled and maintains the customer-facing payment instructions/account details. Use the correct business payment details. Do not hard-code real payment numbers in PHP source code.

Chapa configuration is supplied through Render environment variables and the Chapa merchant dashboard, not through the manual Telebirr/CBE account fields.

### 3.5 Customer management

From **Admin → Customers**, the administrator can review customer accounts. Customer account management must not expose customer passwords; passwords are stored as hashes.

### 3.6 Staff and role management

From **Admin → Staff & roles**, the administrator can create staff accounts and manage their roles.

**Create a cashier account:**

1. Sign in as an administrator.
2. Open **Staff & roles**.
3. Under **Create a staff account**, enter the cashier's full name and email address.
4. Select **Cashier** as the role.
5. Submit the form.
6. Copy the generated temporary password from the one-time confirmation panel and share it with the cashier securely. It is not displayed again after leaving the page.
7. The cashier signs in with the supplied email and temporary password.
8. The cashier is required to choose a new password before accessing the payment-approval workspace.

**Cashier permissions:** A cashier can access the payment-approval workflow. The cashier does not receive the full administrator dashboard or product/staff management permissions.

**Change a staff role:** Select the new role for the staff member and save it. The staff member's existing sessions are invalidated and the person must sign in again and change their password.

**Reset a staff password:** Use the Reset password action. A new temporary password is generated and displayed once. The staff member must change it at the next sign-in.

The system prevents an administrator from demoting the final remaining administrator. An administrator cannot change their own role from the staff list.

### 3.7 Blog management

From **Admin → Blog**, administrators can create and manage journal posts and control whether a post is a draft or published. Only published posts should appear in the public Journal.

### 3.8 Contact inbox

From **Admin → Contact inbox**, administrators can read and update the status of messages submitted through the public Contact page. Messages are stored even if optional email notification is not configured or temporarily fails.

---

## 4. Cashier workspace

A cashier signs in and, after changing the temporary password if required, is redirected directly to **Payment Approvals**.

The cashier's work is to review payment submissions and make a decision based on the evidence and the configured workflow:

1. Open the relevant order/payment submission.
2. Check the order amount and payment method.
3. For Telebirr/CBE Birr, inspect the uploaded receipt and confirm the transfer using the appropriate business channel before approval.
4. Approve or reject the submission. Include a reason when rejecting.
5. For a Chapa manual override, first verify the transaction in the Chapa merchant dashboard, then enter the actual Chapa reference and a confirmation note.
6. Do not approve a payment based only on a customer's claim, a browser redirect, or an unverified screenshot.

Payment decisions are recorded in the payment audit history with the staff actor and event details. Cashiers do not manage products, staff roles, blog posts, or general store settings.

---

## 5. Payment and order statuses explained

The exact available statuses depend on the payment method and workflow. The important principles are:

- **Awaiting Payment:** the order is waiting for the customer to submit a manual payment.
- **Pending:** payment evidence or an attempt is awaiting confirmation.
- **Paid:** the payment has been verified or approved through an authorized workflow.
- **Rejected:** a manual submission was rejected; the reason should be recorded.
- **Failed/Cancelled:** a provider attempt did not complete successfully or was cancelled.
- **Processing/Delivered:** delivery progress, independent of payment state.

Uploading a receipt does not automatically mean the order is paid. A Chapa return-page visit does not automatically mean the order is paid. Payment state should change only through the verified or authorized workflow.

---

## 6. Security and account rules

- Passwords are stored using PHP password hashing.
- Staff accounts are created by administrators, not by public customer registration.
- Staff roles are checked on the server for protected pages and actions.
- New/reset staff passwords require a change at next sign-in.
- Role changes and password resets invalidate prior sessions through an account version value.
- State-changing forms use POST and CSRF protection.
- Login attempts are rate-limited after migration 008.
- Payment approvals and Chapa reconciliation are audited.
- Receipt files are validated and stored through configured Cloudinary workflows; do not make private receipts publicly accessible.
- Keep database passwords, Chapa private keys, webhook secrets, Cloudinary secrets, and email API keys out of Git and public documentation.
- Use HTTPS for the production website and secure database TLS.

---

## 7. Production configuration checklist

Set the following in the Render service's environment/secrets. Never paste real secret values into chat or commit them to Git.

### Required database/application settings

- `APP_ENV=production`
- `APP_URL=https://adey-beauty.onrender.com` (or the final production domain)
- `DB_HOST`
- `DB_PORT`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`
- `DB_SSL_CA` only when the selected TiDB connection requires a custom CA file; otherwise the runtime system CA store may be used.

### Chapa settings

- `CHAPA_MODE=test` or `live`
- `CHAPA_TEST_PRIVATE_KEY` for Test Mode, or `CHAPA_LIVE_PRIVATE_KEY` for Live Mode
- `CHAPA_WEBHOOK_SECRET`

Use the private key matching the selected mode. Do not use a public key as the server-side private key. Configure the Chapa webhook to call:

`https://adey-beauty.onrender.com/chapa_webhook.php`

Use Chapa's `CHAPA_SIGNATURE` webhook authentication setting as described in the project README. Test the complete checkout in Test Mode before enabling Live Mode.

### Cloudinary settings

- `CLOUDINARY_CLOUD_NAME`
- `CLOUDINARY_API_KEY`
- `CLOUDINARY_API_SECRET`

These are needed for hosted product-image and payment-receipt workflows.

### Optional email and social settings

- `RESEND_API_KEY`
- `CONTACT_NOTIFICATION_EMAIL`
- `CONTACT_FROM_EMAIL`
- `SOCIAL_INSTAGRAM_URL`
- `SOCIAL_FACEBOOK_URL`
- `SOCIAL_TIKTOK_URL`
- `SOCIAL_YOUTUBE_URL`

Email sender/domain verification must be completed with Resend before relying on production email delivery. Social links are optional; unset links are not displayed.

---

## 8. Database migration and deployment sequence

This application package contains new migrations numbered 001–010. They are not the same thing as the original baseline database setup.

If the original `database/schema.sql` (or the original baseline schema migration) has already been run against your TiDB database, **do not run that baseline schema again**. It may create the initial tables, but it does not mean that the new feature migrations have been applied.

Before applying any new migration:

1. Confirm the exact database/cluster used by Render.
2. Take a complete database backup and confirm it can be restored.
3. Inspect the existing tables and columns in TiDB Cloud SQL Editor.
4. Confirm whether any of migrations 001–010 have already been applied by checking `payment_workflow_migrations` and the actual table definitions.
5. Test the new migrations against a disposable copy of the production database first.
6. Apply only missing migrations in order, following `database/migrations/README.md`.

The intended new-migration order is:

1. `001_payment_workflow.sql`
2. `002_payment_method_settings.sql`
3. `003_chapa_payments.sql`
4. `004_order_numbers.sql`
5. Run `php scripts/backfill_order_numbers.php` (dry run), inspect the output, then run `php scripts/backfill_order_numbers.php --apply`.
6. `005_staff_roles_and_password_policy.sql`
7. `006_product_images_and_verified_reviews.sql`
8. `007_contact_blog.sql`
9. `008_login_rate_limits.sql`
10. `009_chapa_fee_and_reference_reconciliation.sql`
11. `010_customer_cart_and_delivery_profiles.sql`

Migration 004 requires pausing new order creation during the order-number backfill and deployment window. Do not run a migration twice just because it appears in the ZIP. In particular, migration 009 adds columns and must be checked before re-running. If any SQL statement fails, stop and inspect the actual schema; do not blindly drop tables or columns.

`database/schema.sql` is for a fresh installation. It now includes the customer cart and delivery-profile tables for fresh installs. It is not a replacement for incremental migrations on an existing production database.

---

## 9. Recommended acceptance tests before going live

Run these on a staging copy or with test accounts and Chapa Test Mode:

### Customer tests

- [ ] Register a new customer and sign in.
- [ ] Add two products to the cart and change a quantity.
- [ ] Sign out and sign in again; confirm the same customer's cart returns.
- [ ] Sign in as a different customer; confirm the first customer's cart is not shown.
- [ ] Use another browser, sign in as the original customer, and confirm the account cart is restored.
- [ ] Enter delivery details, proceed, then start a later checkout; confirm the saved details are prefilled.
- [ ] Edit the address/phone/zone and confirm the new values are used for the next order.
- [ ] Place an order and confirm the cart clears only after successful order creation.
- [ ] Confirm a customer can see only their own orders.
- [ ] Confirm a customer cannot submit a review without the qualifying paid/delivered purchase.

### Administrator tests

- [ ] Sign in as administrator; confirm automatic redirect to the Admin Dashboard.
- [ ] Open `/profile.php`, `/cart.php`, and `/shipping.php` as administrator; confirm redirect to the Admin Dashboard rather than customer order history or checkout.
- [ ] Create a cashier account and securely copy the one-time temporary password.
- [ ] Sign in as the cashier; confirm forced password change before the payment workspace appears.
- [ ] Confirm cashier access is limited to payment approvals.
- [ ] Reset the cashier password and confirm the next sign-in requires a password change.
- [ ] Change a staff role and confirm old sessions are invalidated.
- [ ] Confirm at least one administrator remains.
- [ ] Add/edit a product and verify stock and image behavior.
- [ ] Review an order and confirm payment and delivery statuses remain independent.
- [ ] Create and publish a blog post; confirm it appears on the public Journal.
- [ ] Submit a Contact form message; confirm it appears in Contact inbox.

### Payment tests

- [ ] Submit a Telebirr/CBE Birr receipt and confirm it remains pending until staff approval.
- [ ] Reject a manual payment with a reason and confirm the audit record.
- [ ] Resubmit a corrected receipt if the workflow allows it.
- [ ] Complete a Chapa Test Mode payment and confirm the server-side verification changes the order to Paid.
- [ ] Test Chapa failure/cancellation and confirm the order remains unpaid.
- [ ] Test a Chapa service-fee response and confirm the fee is recorded separately.
- [ ] Confirm an incorrect amount/reference is rejected.
- [ ] Test the Chapa manual approval only after verifying a test transaction in the merchant dashboard.
- [ ] Confirm Cash on Delivery is marked collected only after staff confirmation.

---

## 10. What has and has not been verified in this package

The updated source has been checked for PHP syntax across 47 PHP files and JavaScript syntax across the JavaScript files. The existing automated suites for Chapa mock behavior, COD collection, order-number sequence behavior, and legacy receipt conversion pass in the available runtime.

The available runtime does not have a PDO MySQL driver, so this work has **not** been tested against your live TiDB database. The new migration 010 has not been applied to your database. A real Chapa checkout, real Cloudinary upload, and live Render end-to-end test also remain to be performed in your own configured environment.

Treat the package as the updated source to review and stage—not as proof that the live database or Render deployment has already been updated.
