# Adey Beauty cumulative update notes

This package contains the cumulative application source from the earlier Adey Beauty phase packages and Chapa reconciliation update, plus the customer account persistence fixes below.

## Newly added in this package

- Migration `010_customer_cart_and_delivery_profiles.sql`.
- Signed-in customer carts are saved in `customer_cart_items`, restored on login, and cleared from persistent storage only after a successful order.
- Guest cart items are merged into the customer's saved cart at login/registration; carts are not shared between different customer accounts.
- Last-used delivery address, phone, and delivery zone are stored in `customer_delivery_profiles`, prefilled at checkout, and remain editable.
- Administrator and cashier links route to their staff workspaces; staff are redirected away from customer-only pages.
- `ADEY_BEAUTY_COMPLETE_SITE_WALKTHROUGH.md` explains the public website, customer checkout, administrator functions, cashier workflow, payment methods, configuration, migrations, and acceptance tests.
- `.env.example` documents configuration names only. PHP does not automatically load it. It contains no credentials.

## Existing features retained

The package retains the PHP application, product catalogue, customer accounts, order management, admin dashboard, staff/role management, forced first-login staff password change, manual Telebirr/CBE Birr receipts and approval workflow, Chapa hosted checkout/verification/webhook handling, Chapa fee/reference reconciliation, COD collection, Cloudinary image/receipt handling, verified reviews, Contact page/inbox, Journal/blog management, optional Resend notifications, login rate limiting, and existing automated tests.

## Database requirement

The new PHP code for persistent carts and delivery details requires migration 010. The staff-role workflow requires migration 005. Apply only the missing new migrations after backing up and inspecting the actual database. If the original baseline `database/schema.sql` was already run, do not run it again on the production database.

## Verification performed for this package

- PHP syntax check: 47 PHP files passed.
- JavaScript syntax checks: passed.
- Existing automated tests passed: Chapa mock tests, COD payment collection tests, order-number sequence tests, and legacy receipt conversion tests.
- Live TiDB integration, live Render deployment, real Cloudinary uploads, and real Chapa transactions were not performed in this runtime. The runtime has no PDO MySQL driver.
