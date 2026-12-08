-- ============================================================
-- VIVEK ENTERPRISES: PRODUCT MASTER & PURCHASE MANAGEMENT
-- Run after taking a full backup. Safe to run more than once.
-- ============================================================
USE vivek_enterprises;

CREATE TABLE IF NOT EXISTS products (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_date DATE NOT NULL,
    product_name VARCHAR(180) NOT NULL,
    net_rate DECIMAL(15,4) NOT NULL,
    deduction_pct DECIMAL(6,3) NOT NULL DEFAULT 0,
    deduction_amount DECIMAL(15,4) NOT NULL DEFAULT 0,
    calculation_mode ENUM('deduction','addition') NOT NULL DEFAULT 'deduction',
    gst_rate DECIMAL(5,2) NOT NULL DEFAULT 18,
    divisor DECIMAL(12,8) NOT NULL,
    adjusted_rate DECIMAL(15,4) NOT NULL,
    final_rate DECIMAL(15,4) NOT NULL,
    product_quantity DECIMAL(15,3) NOT NULL DEFAULT 1.000,
    total_final_rate DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_products_name (product_name),
    INDEX idx_products_date (product_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_purchases (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id BIGINT UNSIGNED NOT NULL,
    purchase_date DATE NOT NULL,
    product_name_snapshot VARCHAR(180) NOT NULL,
    quantity DECIMAL(12,3) NOT NULL,
    net_rate DECIMAL(15,4) NOT NULL,
    deduction_pct DECIMAL(6,3) NOT NULL,
    deduction_amount DECIMAL(15,4) NOT NULL DEFAULT 0,
    calculation_mode ENUM('deduction','addition') NOT NULL DEFAULT 'deduction',
    divisor DECIMAL(12,8) NOT NULL,
    adjusted_rate DECIMAL(15,4) NOT NULL,
    gst_rate DECIMAL(5,2) NOT NULL,
    final_rate DECIMAL(15,4) NOT NULL,
    total_amount DECIMAL(15,2) NOT NULL,
    amount_paid DECIMAL(15,2) NOT NULL DEFAULT 0,
    payment_method ENUM('Cash','UPI','Bank Transfer','Cheque','Other') NOT NULL DEFAULT 'Cash',
    reference_no VARCHAR(100) DEFAULT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_product_purchase_product
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    INDEX idx_product_purchase_date (purchase_date),
    INDEX idx_product_purchase_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Upgrade existing installations: preserve 4 decimal places for unit rates.
ALTER TABLE products MODIFY adjusted_rate DECIMAL(15,4) NOT NULL, MODIFY final_rate DECIMAL(15,4) NOT NULL;
ALTER TABLE product_purchases MODIFY adjusted_rate DECIMAL(15,4) NOT NULL, MODIFY final_rate DECIMAL(15,4) NOT NULL;
