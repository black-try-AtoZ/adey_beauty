CREATE DATABASE IF NOT EXISTS adey_beauty CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE adey_beauty;

CREATE TABLE IF NOT EXISTS users (
 id INT AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL,
 is_admin TINYINT(1) NOT NULL DEFAULT 0,
 role ENUM('administrator','cashier','customer') NOT NULL DEFAULT 'customer',
 must_change_password TINYINT(1) NOT NULL DEFAULT 0,
 password_changed_at DATETIME DEFAULT NULL,
 auth_version INT UNSIGNED NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
 id INT AUTO_INCREMENT PRIMARY KEY,
 product_code INT UNIQUE,
 name VARCHAR(190) NOT NULL,
 image VARCHAR(2048) NOT NULL,
 image_public_id VARCHAR(255) DEFAULT NULL,
 description TEXT NOT NULL,
 brand VARCHAR(120) NOT NULL,
 category VARCHAR(100) NOT NULL,
 skin_type VARCHAR(120) NOT NULL DEFAULT 'All Skin Types',
 price DECIMAL(10,2) NOT NULL DEFAULT 0,
 stock INT NOT NULL DEFAULT 0,
 rating DECIMAL(3,2) NOT NULL DEFAULT 0,
 num_reviews INT NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reviews (
 id INT AUTO_INCREMENT PRIMARY KEY,
 product_id INT NOT NULL,
 user_id INT NOT NULL,
 rating TINYINT NOT NULL,
 comment TEXT NOT NULL,
 verified_purchase TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY one_review_per_user (product_id,user_id),
 FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
 id INT AUTO_INCREMENT PRIMARY KEY,
 order_number VARCHAR(32) DEFAULT NULL,
 user_id INT NOT NULL,
 address VARCHAR(255) NOT NULL,
 phone VARCHAR(40) NOT NULL,
 delivery_zone ENUM('addis_core','addis_outskirts','regional') NOT NULL DEFAULT 'addis_core',
 payment_method ENUM('Telebirr','CBE Birr','Cash on Delivery') NOT NULL,
 transaction_reference VARCHAR(120) DEFAULT NULL,
 payment_status ENUM('Pending','Paid') NOT NULL DEFAULT 'Pending',
 delivery_status ENUM('Processing','Delivered') NOT NULL DEFAULT 'Processing',
 items_price DECIMAL(10,2) NOT NULL,
 tax_price DECIMAL(10,2) NOT NULL,
 shipping_price DECIMAL(10,2) NOT NULL,
 total_price DECIMAL(10,2) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 paid_at DATETIME NULL,
 delivered_at DATETIME NULL,
 UNIQUE KEY uq_orders_order_number (order_number),
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
 id INT AUTO_INCREMENT PRIMARY KEY,
 order_id INT NOT NULL,
 product_id INT NOT NULL,
 product_name VARCHAR(190) NOT NULL,
 image VARCHAR(2048) NOT NULL,
 price DECIMAL(10,2) NOT NULL,
 qty INT NOT NULL,
 FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
 FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_number_sequences (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 last_number BIGINT UNSIGNED NOT NULL DEFAULT 0,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO order_number_sequences (id,last_number) VALUES (1,0);

-- Contact and editorial tables (also available as migration 007).
CREATE TABLE IF NOT EXISTS contact_messages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL,
 phone VARCHAR(40) DEFAULT NULL,
 subject VARCHAR(180) NOT NULL,
 message TEXT NOT NULL,
 status ENUM('new','read','replied','archived') NOT NULL DEFAULT 'new',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_contact_status_created (status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blog_posts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(190) NOT NULL,
 slug VARCHAR(220) NOT NULL,
 excerpt VARCHAR(500) NOT NULL,
 content MEDIUMTEXT NOT NULL,
 cover_image VARCHAR(2048) DEFAULT NULL,
 author_id INT NOT NULL,
 status ENUM('draft','published') NOT NULL DEFAULT 'draft',
 published_at DATETIME DEFAULT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_blog_slug (slug),
 KEY idx_blog_status_published (status,published_at),
 CONSTRAINT fk_blog_author FOREIGN KEY (author_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Login rate-limit buckets (also available as migration 008).
CREATE TABLE IF NOT EXISTS auth_login_attempts (
 bucket_key CHAR(64) NOT NULL PRIMARY KEY,
 attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
 window_started_at DATETIME NOT NULL,
 blocked_until DATETIME DEFAULT NULL,
 KEY idx_auth_login_blocked_until (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Persistent customer carts and last-used delivery details (also migration 010).
CREATE TABLE IF NOT EXISTS customer_cart_items (
 user_id INT NOT NULL,
 product_id INT NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (user_id, product_id),
 KEY idx_customer_cart_product (product_id),
 CONSTRAINT fk_customer_cart_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_customer_cart_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_delivery_profiles (
 user_id INT NOT NULL,
 address VARCHAR(255) NOT NULL,
 phone VARCHAR(25) NOT NULL,
 delivery_zone VARCHAR(32) NOT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (user_id),
 CONSTRAINT fk_customer_delivery_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
