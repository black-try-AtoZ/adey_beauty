# Adey Beauty Ethiopia — PHP & MySQL version

This folder is a PHP/MySQL conversion of the uploaded Lumina Cosmetics repository. The supplied source uses React, Node.js/Express and MongoDB; this version uses PHP, MySQL, HTML, CSS and vanilla JavaScript while retaining the source catalogue, Ethiopian skincare content, product imagery, checkout flow and administration features.

The original interface source uses the storefront name **Adey Beauty**. That branding is retained here.

## Main features

- Home page with rotating hero slides, featured products, product catalogue, search and skin-type filters.
- Product details, stock availability and customer reviews.
- Session-based shopping cart.
- Customer registration, sign-in, profile editing and order history.
- Checkout with delivery address, phone and delivery zone.
- Ethiopian payment options: Telebirr, CBE Birr and Cash on Delivery.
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

- XAMPP (Apache, PHP 8+, MySQL/MariaDB)
- A web browser

## Installation using XAMPP

1. Extract this folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`.
4. Select the **Import** tab and import `database/schema.sql`.
5. Open `config.php` and check the MySQL host, database name, username and password. The default XAMPP values are:
   - Host: `localhost`
   - Database: `adey_beauty`
   - Username: `root`
   - Password: empty
6. Run the seed script once by opening:

   `http://localhost/lumina-cosmetics-php/database/seed.php`

7. Open the website:

   `http://localhost/lumina-cosmetics-php/`

If you extracted the folder under a different name, replace `lumina-cosmetics-php` in the URLs with that folder name.

## Demo administrator

- Email: `admin@email.com`
- Password: `123456`

Sign in and open **Admin** to manage products, orders and customers. Change the demo password before putting the site online.

## Payment note

The original project offers Telebirr, CBE Birr and Cash on Delivery. This PHP version keeps those payment choices and lets a customer submit a transaction reference. It does **not** connect to the live Telebirr or CBE Birr payment APIs. The order remains pending until an administrator verifies the transaction and marks it as paid. Do not treat a typed transaction reference as proof of payment.

## Pricing and delivery

- VAT: 15% of the items subtotal.
- Addis Ababa Core delivery: 150 ETB.
- Addis outskirts delivery: 250 ETB.
- Regional cities delivery: 400 ETB.
- Delivery is free when the items subtotal is at least 3,000 ETB.

## Security and production notes

This is a learning/demo conversion. Before production use, configure HTTPS, change the demo administrator password, use a dedicated database account, review PHP error display settings, add rate limiting and email verification, and integrate official payment provider APIs. Upload handling is intentionally not included in this version; product image paths can be edited in the admin product form using the existing project images.
