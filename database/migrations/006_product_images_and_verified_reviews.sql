-- Phase 4: Cloudinary product image references and verified-purchase reviews.
-- Back up the database before applying. Existing local image paths and reviews are preserved.
CREATE TABLE IF NOT EXISTS payment_workflow_migrations (
    migration_id VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @products_image_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='products' AND COLUMN_NAME='image_public_id'),
    'SELECT 1',
    'ALTER TABLE products ADD COLUMN image_public_id VARCHAR(255) DEFAULT NULL AFTER image'
);
PREPARE products_image_stmt FROM @products_image_sql;
EXECUTE products_image_stmt;
DEALLOCATE PREPARE products_image_stmt;

ALTER TABLE products MODIFY COLUMN image VARCHAR(2048) NOT NULL;
ALTER TABLE order_items MODIFY COLUMN image VARCHAR(2048) NOT NULL;

SET @reviews_verified_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reviews' AND COLUMN_NAME='verified_purchase'),
    'SELECT 1',
    'ALTER TABLE reviews ADD COLUMN verified_purchase TINYINT(1) NOT NULL DEFAULT 0 AFTER comment'
);
PREPARE reviews_verified_stmt FROM @reviews_verified_sql;
EXECUTE reviews_verified_stmt;
DEALLOCATE PREPARE reviews_verified_stmt;

-- Existing reviews are marked verified only where the customer has a paid,
-- delivered order containing the reviewed product. Other historical reviews remain visible but unverified.
UPDATE reviews r
SET verified_purchase=1
WHERE EXISTS (
    SELECT 1 FROM orders o
    JOIN order_items oi ON oi.order_id=o.id
    WHERE o.user_id=r.user_id AND oi.product_id=r.product_id
      AND o.payment_status='Paid' AND o.delivery_status='Delivered'
);

SET @reviews_verified_index_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reviews' AND INDEX_NAME='idx_reviews_verified_product'),
    'SELECT 1',
    'ALTER TABLE reviews ADD KEY idx_reviews_verified_product (product_id,verified_purchase,created_at)'
);
PREPARE reviews_verified_index_stmt FROM @reviews_verified_index_sql;
EXECUTE reviews_verified_index_stmt;
DEALLOCATE PREPARE reviews_verified_index_stmt;

INSERT IGNORE INTO payment_workflow_migrations (migration_id)
VALUES ('006_product_images_and_verified_reviews');
