-- NORDHAVEN admin: schema check + adjustments (XAMPP / MariaDB)
-- Back up the database first (phpMyAdmin > Export).

-- STEP 1: inspect what you already have (safe, read-only). Select your database, then run:
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('users','rooms','products','product_variants','orders','order_items')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT image FROM products LIMIT 3;   -- expected format: products/filename.jpg
SELECT DISTINCT status FROM orders;   -- expected: lowercase values

-- STEP 2: run ONLY the lines for columns that are truly missing.
-- If a column exists under another name (e.g. `total` instead of `total_amount`),
-- do NOT add a second one: rename it in the PHP instead.

-- ALTER TABLE users ADD COLUMN IF NOT EXISTS role VARCHAR(20) NOT NULL DEFAULT 'customer';
-- (an existing is_admin TINYINT column also works; role is then unnecessary)
-- UPDATE users SET role = 'admin' WHERE email = 'you@example.com';

-- ALTER TABLE orders ADD COLUMN IF NOT EXISTS customer_name VARCHAR(150) NULL;
-- ALTER TABLE orders ADD COLUMN IF NOT EXISTS customer_email VARCHAR(190) NULL;
-- ALTER TABLE orders ADD COLUMN IF NOT EXISTS shipping_address TEXT NULL;
-- ALTER TABLE orders ADD COLUMN IF NOT EXISTS total_amount DECIMAL(10,2) NOT NULL DEFAULT 0;
-- ALTER TABLE orders ADD COLUMN IF NOT EXISTS status VARCHAR(20) NOT NULL DEFAULT 'pending';
-- ALTER TABLE orders ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- If orders.status is an ENUM lacking any of the five values, widen it
-- (first make sure every existing value is in this list):
-- ALTER TABLE orders MODIFY status ENUM('pending','processing','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending';

-- ALTER TABLE order_items ADD COLUMN IF NOT EXISTS variant_id INT NULL;
-- ALTER TABLE order_items ADD COLUMN IF NOT EXISTS product_name VARCHAR(190) NULL;
-- ALTER TABLE order_items ADD COLUMN IF NOT EXISTS color_name VARCHAR(100) NULL;
-- ALTER TABLE order_items ADD COLUMN IF NOT EXISTS quantity INT NOT NULL DEFAULT 1;
-- ALTER TABLE order_items ADD COLUMN IF NOT EXISTS unit_price DECIMAL(10,2) NOT NULL DEFAULT 0;
