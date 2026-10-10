-- VendorSync: import once into a fresh MySQL / MariaDB database.
-- Existing tables are not dropped. Prices are in MYR; application timestamps use UTC.
CREATE DATABASE IF NOT EXISTS vendorsync CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE vendorsync;
CREATE TABLE migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(255) NOT NULL, batch INT NOT NULL) ENGINE=InnoDB;
CREATE TABLE users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL,
 email VARCHAR(255) NOT NULL UNIQUE, email_verified_at TIMESTAMP NULL,
 password VARCHAR(255) NOT NULL, remember_token VARCHAR(100) NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;
CREATE TABLE password_reset_tokens (email VARCHAR(255) PRIMARY KEY, token VARCHAR(255) NOT NULL, created_at TIMESTAMP NULL) ENGINE=InnoDB;
CREATE TABLE sessions (
 id VARCHAR(255) PRIMARY KEY, user_id BIGINT UNSIGNED NULL, ip_address VARCHAR(45) NULL,
 user_agent TEXT NULL, payload LONGTEXT NOT NULL, last_activity INT NOT NULL,
 INDEX sessions_user_index(user_id), INDEX sessions_activity_index(last_activity)
) ENGINE=InnoDB;
CREATE TABLE suppliers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL,
 contact_person VARCHAR(255) NULL, email VARCHAR(255) NULL, phone VARCHAR(40) NULL,
 address TEXT NULL, status ENUM('active','inactive') NOT NULL DEFAULT 'active', notes TEXT NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, INDEX suppliers_name_index(name)
) ENGINE=InnoDB;
CREATE TABLE products (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL,
 sku VARCHAR(100) NOT NULL UNIQUE, category VARCHAR(100) NOT NULL, description TEXT NULL,
 selling_price DECIMAL(12,2) NOT NULL DEFAULT 0.00, image_path VARCHAR(255) NULL,
 status ENUM('active','inactive') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 CONSTRAINT products_price_check CHECK(selling_price >= 0), INDEX products_category_index(category)
) ENGINE=InnoDB;
-- Multiple suppliers can supply each product.
CREATE TABLE product_supplier (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL, supplier_id BIGINT UNSIGNED NOT NULL,
 supplier_sku VARCHAR(100) NULL, unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
 minimum_order_quantity INT UNSIGNED NOT NULL DEFAULT 1, lead_time_days INT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 UNIQUE KEY product_supplier_unique(product_id,supplier_id),
 FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT,
 FOREIGN KEY(supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
 CHECK(unit_cost >= 0), CHECK(minimum_order_quantity > 0)
) ENGINE=InnoDB;
-- One stock balance per product. Derive status from quantity and reorder_level.
CREATE TABLE stocks (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id BIGINT UNSIGNED NOT NULL UNIQUE,
 quantity INT UNSIGNED NOT NULL DEFAULT 0, reorder_level INT UNSIGNED NOT NULL DEFAULT 10,
 target_stock INT UNSIGNED NOT NULL DEFAULT 30, location VARCHAR(255) NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT,
 CHECK(target_stock > 0 AND target_stock >= reorder_level)
) ENGINE=InnoDB;
CREATE TABLE supplier_orders (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_number VARCHAR(50) NOT NULL UNIQUE,
 supplier_id BIGINT UNSIGNED NOT NULL, created_by BIGINT UNSIGNED NULL,
 order_date DATE NOT NULL, expected_delivery_date DATE NULL, received_at TIMESTAMP NULL,
 status ENUM('draft','ordered','partially_received','received','cancelled') NOT NULL DEFAULT 'draft',
 notes TEXT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY(supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
 FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CHECK(expected_delivery_date IS NULL OR expected_delivery_date >= order_date),
 INDEX supplier_orders_status_index(status)
) ENGINE=InnoDB;
CREATE TABLE supplier_order_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 supplier_order_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL, received_quantity INT UNSIGNED NOT NULL DEFAULT 0,
 unit_cost DECIMAL(12,2) NOT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 UNIQUE KEY supplier_order_product_unique(supplier_order_id,product_id),
 FOREIGN KEY(supplier_order_id) REFERENCES supplier_orders(id) ON DELETE RESTRICT,
 FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE RESTRICT,
 CHECK(quantity > 0 AND received_quantity <= quantity), CHECK(unit_cost >= 0)
) ENGINE=InnoDB;
-- Application writes audit movement and balance together in a transaction.
CREATE TABLE stock_movements (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, stock_id BIGINT UNSIGNED NOT NULL,
 supplier_order_item_id BIGINT UNSIGNED NULL, created_by BIGINT UNSIGNED NULL,
 type ENUM('opening','stock_in','stock_out','adjustment','order_received') NOT NULL,
 quantity_change BIGINT NOT NULL, quantity_before INT UNSIGNED NOT NULL, quantity_after INT UNSIGNED NOT NULL,
 reason VARCHAR(255) NOT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 FOREIGN KEY(stock_id) REFERENCES stocks(id) ON DELETE RESTRICT,
 FOREIGN KEY(supplier_order_item_id) REFERENCES supplier_order_items(id) ON DELETE RESTRICT,
 FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CHECK(quantity_after = CAST(quantity_before AS SIGNED) + quantity_change),
 CHECK((type='opening' AND quantity_before=0 AND quantity_change>=0)
 OR (type IN ('stock_in','order_received') AND quantity_change>0)
 OR (type='stock_out' AND quantity_change<0) OR (type='adjustment' AND quantity_change<>0)),
 CHECK(type<>'order_received' OR supplier_order_item_id IS NOT NULL),
 INDEX stock_movements_date_index(stock_id,created_at)
) ENGINE=InnoDB;
CREATE TABLE cache (`key` VARCHAR(255) PRIMARY KEY, value MEDIUMTEXT NOT NULL, expiration INT NOT NULL, INDEX cache_expiration_index(expiration)) ENGINE=InnoDB;
CREATE TABLE cache_locks (`key` VARCHAR(255) PRIMARY KEY, owner VARCHAR(255) NOT NULL, expiration INT NOT NULL, INDEX cache_locks_expiration_index(expiration)) ENGINE=InnoDB;
CREATE TABLE jobs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, queue VARCHAR(255) NOT NULL, payload LONGTEXT NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL, reserved_at INT UNSIGNED NULL, available_at INT UNSIGNED NOT NULL,
 created_at INT UNSIGNED NOT NULL, INDEX jobs_queue_index(queue)
) ENGINE=InnoDB;
CREATE TABLE job_batches (
 id VARCHAR(255) PRIMARY KEY, name VARCHAR(255) NOT NULL, total_jobs INT NOT NULL,
 pending_jobs INT NOT NULL, failed_jobs INT NOT NULL, failed_job_ids LONGTEXT NOT NULL,
 options MEDIUMTEXT NULL, cancelled_at INT NULL, created_at INT NOT NULL, finished_at INT NULL
) ENGINE=InnoDB;
CREATE TABLE failed_jobs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, uuid VARCHAR(255) NOT NULL UNIQUE,
 connection TEXT NOT NULL, queue TEXT NOT NULL, payload LONGTEXT NOT NULL, exception LONGTEXT NOT NULL,
 failed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
-- Mark only the existing Laravel baseline migrations as applied.
INSERT INTO migrations(migration,batch) VALUES
 ('0001_01_01_000000_create_users_table',1),
 ('0001_01_01_000001_create_cache_table',1),
 ('0001_01_01_000002_create_jobs_table',1);
