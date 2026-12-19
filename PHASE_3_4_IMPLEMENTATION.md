# Adey Beauty — Phase 3 and Phase 4 implementation notes

This package builds on the Phase 1–2 version. It includes manual payment workflow hardening, verified-purchase reviews, product image uploads, and stricter request validation.

## Phase 3 — manual payment workflow

- The payment approval queue now displays the submitted amount and receipt submission time alongside the order total.
- The approval transaction locks the order and pending receipt, and verifies that the receipt's payment method and submitted amount match the order before marking it Paid.
- Rejection remains transactional, records the staff actor and reason, and leaves the customer able to submit a replacement receipt.
- Cashiers can open receipt images while the order has a pending manual-payment receipt. The receipt authorization query now includes the order fields required by the role-aware access check.
- Cashier approval/rejection remains limited to Telebirr and CBE Birr. COD collection and delivery actions remain administrator-only.

## Phase 4 — validation, reviews and product images

- Review submissions require a valid product, rating 1–5, a 10–2,000 character comment, and a paid + delivered purchase of that product.
- Duplicate review errors are handled separately from other database errors. Other failures are logged without misleading the customer.
- Product create/edit supports JPEG, PNG and WebP uploads up to 8 MB, validates the actual image content and dimensions, and uploads images to Cloudinary.
- Product images use a dedicated Cloudinary public ID column. Existing local image paths continue to work. Replaced/deleted Cloudinary product images are cleaned up best-effort.
- Delivery details, checkout session data, product fields, review fields, receipt amount/reference, payment settings, search filters and several IDs receive stricter server-side type/range checks.

## Database migration

After migrations 001–005 are already applied, take a verified backup and apply migration 006:

```sh
mysql -h DB_HOST -P DB_PORT -u DB_USER -p adey_beauty \
  < database/migrations/006_product_images_and_verified_reviews.sql
```

Do not deploy the new code before migration 006 has completed. Migration 006 widens `products.image` and `order_items.image` to hold Cloudinary HTTPS URLs, adds `products.image_public_id`, and adds `reviews.verified_purchase`. Existing images and reviews are retained. Existing reviews are marked verified only when matching paid and delivered order history exists.

## Cloudinary configuration

Product uploads use the existing Cloudinary environment variables:

- `CLOUDINARY_CLOUD_NAME`
- `CLOUDINARY_API_KEY`
- `CLOUDINARY_API_SECRET`

Do not put these values in source code or commit `.env`. Product images are public delivery assets under `adey-beauty/products/`; payment receipts continue to use the existing authenticated/private receipt flow.

## Verification performed

- PHP syntax checks across all PHP files: passed.
- JavaScript syntax checks across `assets/*.js`: passed.
- Existing Chapa mock tests: passed.
- Existing COD collection tests: passed.
- Existing order-number sequence tests: passed.
- Existing secure legacy receipt conversion tests: passed.
- Source whitespace checks: passed.

## Not verified in this environment

The runtime does not have the MySQL PDO driver or a MySQL client. Therefore migration 006, actual TiDB queries/locking, Cloudinary network upload/delete, real browser upload behavior, and an end-to-end payment approval with a live database have not been executed here. Test on a disposable TiDB database and staging Cloudinary account before production deployment.
