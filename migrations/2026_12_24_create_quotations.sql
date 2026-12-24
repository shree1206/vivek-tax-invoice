-- Additive quotation module. Does not alter invoices, invoice_items or inventory tables.
CREATE TABLE IF NOT EXISTS quotation_sequences (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  last_number BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO quotation_sequences (id, last_number) VALUES (1, 0);

CREATE TABLE IF NOT EXISTS quotations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  quotation_no VARCHAR(50) NOT NULL,
  customer_id BIGINT UNSIGNED NULL,
  bill_to VARCHAR(180) NOT NULL,
  customer_phone VARCHAR(30) NULL,
  customer_gstin VARCHAR(20) NULL,
  customer_address VARCHAR(255) NULL,
  quotation_date DATE NOT NULL,
  valid_until DATE NULL,
  place_of_supply VARCHAR(120) NULL,
  gst_rate DECIMAL(5,2) NOT NULL DEFAULT 18.00,
  tax_mode ENUM('exclusive','inclusive') NOT NULL DEFAULT 'exclusive',
  rounding_mode ENUM('up','nearest','paise') NOT NULL DEFAULT 'up',
  tax_type ENUM('intra','inter') NOT NULL DEFAULT 'intra',
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  taxable DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cgst DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  sgst DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  igst DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  grand_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  notes TEXT NULL,
  status ENUM('draft','sent','accepted','rejected','converted','expired') NOT NULL DEFAULT 'draft',
  converted_invoice_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_quotation_no (quotation_no),
  KEY idx_quotation_date (quotation_date),
  KEY idx_quotation_customer (customer_id),
  KEY idx_quotation_status (status),
  CONSTRAINT fk_quotation_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  CONSTRAINT fk_quotation_invoice FOREIGN KEY (converted_invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quotation_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  quotation_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  unit VARCHAR(40) NULL,
  qty DECIMAL(12,3) NOT NULL DEFAULT 1.000,
  rate DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  KEY idx_quotation_items_quote (quotation_id),
  KEY idx_quotation_items_product (product_id),
  CONSTRAINT fk_quotation_items_quote FOREIGN KEY (quotation_id) REFERENCES quotations(id) ON DELETE CASCADE,
  CONSTRAINT fk_quotation_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
