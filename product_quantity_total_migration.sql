-- Run once on the existing database after taking a backup.
USE vivek_enterprises;

ALTER TABLE products
  ADD COLUMN product_quantity DECIMAL(15,3) NOT NULL DEFAULT 1.000 AFTER final_rate,
  ADD COLUMN total_final_rate DECIMAL(15,4) NOT NULL DEFAULT 0.0000 AFTER product_quantity;

-- Existing products retain their per-unit final rate as their total.
UPDATE products SET total_final_rate = final_rate WHERE total_final_rate = 0.0000;
