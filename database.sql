
-- ============================================================
-- VIVEK ENTERPRISES - COMBINED DATABASE SETUP
-- Fresh installation + Version 1 database upgrade
-- Database: vivek_enterprises
-- ============================================================

CREATE DATABASE IF NOT EXISTS vivek_enterprises
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE vivek_enterprises;

-- ============================================================
-- 1. COMPANY SETTINGS
-- ============================================================

CREATE TABLE IF NOT EXISTS company_settings (
    id TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
    business_name VARCHAR(180) NOT NULL,
    address VARCHAR(255) NOT NULL,
    gstin VARCHAR(20) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    dealer_line VARCHAR(255) DEFAULT NULL,
    state_code VARCHAR(5) NOT NULL DEFAULT '09',
    invoice_prefix VARCHAR(12) NOT NULL DEFAULT 'VE',
    public_base_url VARCHAR(255) DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO company_settings (
    id,
    business_name,
    address,
    gstin,
    phone,
    dealer_line,
    state_code,
    invoice_prefix
)
VALUES (
    1,
    'VIVEK ENTERPRISES',
    '27 Kaithal Gate, Chandausi (Sambhal)',
    '09ABXPC8485D1Z3',
    '8630362448',
    'Authorised Exclusive Dealers : Triveni Almirah',
    '09',
    'VE'
);

-- ============================================================
-- 2. CUSTOMERS
-- ============================================================

CREATE TABLE IF NOT EXISTS customers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    gstin VARCHAR(20) DEFAULT NULL,
    address VARCHAR(255) DEFAULT NULL,
    opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_customer_name (name),
    INDEX idx_customer_phone (phone)
) ENGINE=InnoDB;

-- ============================================================
-- 3. INVOICES
-- ============================================================

CREATE TABLE IF NOT EXISTS invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bill_no VARCHAR(50) NOT NULL UNIQUE,
    customer_id BIGINT UNSIGNED DEFAULT NULL,
    bill_to VARCHAR(180) NOT NULL,
    customer_phone VARCHAR(30) DEFAULT NULL,
    customer_gstin VARCHAR(20) DEFAULT NULL,
    customer_address VARCHAR(255) DEFAULT NULL,
    invoice_date DATE NOT NULL,
    place_of_supply VARCHAR(120) DEFAULT NULL,
    tax_type ENUM('intra','inter') NOT NULL DEFAULT 'intra',
    gst_rate DECIMAL(5,2) NOT NULL DEFAULT 18,
    tax_mode ENUM('exclusive','inclusive') NOT NULL DEFAULT 'exclusive',
    rounding_mode ENUM('up','nearest','paise') NOT NULL DEFAULT 'up',
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0,
    taxable DECIMAL(12,2) NOT NULL DEFAULT 0,
    cgst DECIMAL(12,2) NOT NULL DEFAULT 0,
    sgst DECIMAL(12,2) NOT NULL DEFAULT 0,
    igst DECIMAL(12,2) NOT NULL DEFAULT 0,
    grand_total DECIMAL(12,2) NOT NULL DEFAULT 0,
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_invoice_date (invoice_date),
    INDEX idx_invoice_customer (customer_id)
) ENGINE=InnoDB;

-- ============================================================
-- 4. INVOICE ITEMS
-- ============================================================

CREATE TABLE IF NOT EXISTS invoice_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    description VARCHAR(255) NOT NULL,
    unit VARCHAR(40) DEFAULT NULL,
    qty DECIMAL(12,3) NOT NULL DEFAULT 1,
    rate DECIMAL(12,2) NOT NULL DEFAULT 0,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_invoice_items_invoice
        FOREIGN KEY (invoice_id)
        REFERENCES invoices(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 5. PAYMENTS
-- ============================================================

CREATE TABLE IF NOT EXISTS payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED DEFAULT NULL,
    payment_date DATE NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    method ENUM(
        'Cash',
        'UPI',
        'Bank Transfer',
        'Cheque',
        'Other'
    ) NOT NULL DEFAULT 'Cash',
    reference_no VARCHAR(100) DEFAULT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_payment_customer
        FOREIGN KEY (customer_id)
        REFERENCES customers(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_payment_invoice
        FOREIGN KEY (invoice_id)
        REFERENCES invoices(id)
        ON DELETE SET NULL,

    INDEX idx_payment_date (payment_date),
    INDEX idx_payment_customer (customer_id),
    INDEX idx_payment_invoice (invoice_id)
) ENGINE=InnoDB;

-- ============================================================
-- 6. ADD MISSING COLUMNS TO EXISTING V1 INVOICES
-- ============================================================

DROP PROCEDURE IF EXISTS add_column_if_missing;

DELIMITER $$

CREATE PROCEDURE add_column_if_missing(
    IN p_table VARCHAR(64),
    IN p_column VARCHAR(64),
    IN p_definition TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = p_table
          AND column_name = p_column
    ) THEN
        SET @sql = CONCAT(
            'ALTER TABLE `',
            p_table,
            '` ADD COLUMN `',
            p_column,
            '` ',
            p_definition
        );

        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

DELIMITER ;

CALL add_column_if_missing(
    'invoices',
    'customer_id',
    'BIGINT UNSIGNED DEFAULT NULL'
);

CALL add_column_if_missing(
    'invoices',
    'customer_phone',
    'VARCHAR(30) DEFAULT NULL'
);

CALL add_column_if_missing(
    'invoices',
    'customer_address',
    'VARCHAR(255) DEFAULT NULL'
);

CALL add_column_if_missing(
    'invoices',
    'tax_type',
    "ENUM('intra','inter') NOT NULL DEFAULT 'intra'"
);

CALL add_column_if_missing(
    'invoices',
    'updated_at',
    'TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
);

DROP PROCEDURE IF EXISTS add_column_if_missing;

-- ============================================================
-- 7. ADD MISSING INVOICE INDEXES
-- ============================================================

DROP PROCEDURE IF EXISTS add_index_if_missing;

DELIMITER $$

CREATE PROCEDURE add_index_if_missing(
    IN p_table VARCHAR(64),
    IN p_index VARCHAR(64),
    IN p_definition TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = p_table
          AND index_name = p_index
    ) THEN
        SET @sql = CONCAT(
            'ALTER TABLE `',
            p_table,
            '` ADD ',
            p_definition
        );

        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

DELIMITER ;

CALL add_index_if_missing(
    'invoices',
    'idx_invoice_date',
    'INDEX idx_invoice_date (invoice_date)'
);

CALL add_index_if_missing(
    'invoices',
    'idx_invoice_customer',
    'INDEX idx_invoice_customer (customer_id)'
);

CALL add_index_if_missing(
    'invoices',
    'uq_invoices_bill_no',
    'UNIQUE INDEX uq_invoices_bill_no (bill_no)'
);

DROP PROCEDURE IF EXISTS add_index_if_missing;

-- ============================================================
-- 8. MIGRATE EXISTING V1 INVOICES INTO CUSTOMERS
-- ============================================================

INSERT INTO customers (name, gstin)
SELECT
    i.bill_to,
    MAX(NULLIF(i.customer_gstin, ''))
FROM invoices i
WHERE NOT EXISTS (
    SELECT 1
    FROM customers c
    WHERE c.name = i.bill_to
)
GROUP BY i.bill_to;

-- Link invoices with matching customers

UPDATE invoices i
INNER JOIN customers c
    ON c.name = i.bill_to
SET i.customer_id = c.id
WHERE i.customer_id IS NULL;

-- ============================================================
-- 9. ADD FOREIGN KEY TO EXISTING INVOICES
-- ============================================================

DROP PROCEDURE IF EXISTS add_fk_if_missing;

DELIMITER $$

CREATE PROCEDURE add_fk_if_missing(
    IN p_table VARCHAR(64),
    IN p_constraint VARCHAR(64),
    IN p_definition TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE()
          AND table_name = p_table
          AND constraint_name = p_constraint
          AND constraint_type = 'FOREIGN KEY'
    ) THEN
        SET @sql = CONCAT(
            'ALTER TABLE `',
            p_table,
            '` ADD CONSTRAINT `',
            p_constraint,
            '` ',
            p_definition
        );

        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

DELIMITER ;

CALL add_fk_if_missing(
    'invoices',
    'fk_invoice_customer',
    'FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL'
);

DROP PROCEDURE IF EXISTS add_fk_if_missing;

-- ============================================================
-- 10. INVOICE NUMBER SEQUENCE
-- ============================================================

CREATE TABLE IF NOT EXISTS invoice_sequences (
    id TINYINT UNSIGNED PRIMARY KEY,
    last_number BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- Preserve existing invoice numbers.
-- Initialize sequence using the highest numeric bill number.

INSERT IGNORE INTO invoice_sequences (id, last_number)
SELECT
    1,
    COALESCE(MAX(
        CASE
            WHEN bill_no REGEXP '^[0-9]+$'
            THEN CAST(bill_no AS UNSIGNED)
            ELSE 0
        END
    ), 0)
FROM invoices;

-- Also correct the sequence if invoices already exist
UPDATE invoice_sequences
SET last_number = GREATEST(
    last_number,
    (
        SELECT COALESCE(
            MAX(
                CASE
                    WHEN bill_no REGEXP '^[0-9]+$'
                    THEN CAST(bill_no AS UNSIGNED)
                    ELSE 0
                END
            ),
            0
        )
        FROM invoices
    )
)
WHERE id = 1;


CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin') NOT NULL DEFAULT 'admin',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ============================================================
-- 11. FINAL VERIFICATION
-- ============================================================

SELECT 'Company Settings' AS table_name, COUNT(*) AS total
FROM company_settings

UNION ALL

SELECT 'Customers', COUNT(*)
FROM customers

UNION ALL

SELECT 'Invoices', COUNT(*)
FROM invoices

UNION ALL

SELECT 'Invoice Items', COUNT(*)
FROM invoice_items

UNION ALL

SELECT 'Payments', COUNT(*)
FROM payments;

SELECT * FROM invoice_sequences;

-- ============================================================
-- SETUP COMPLETE
-- ============================================================
