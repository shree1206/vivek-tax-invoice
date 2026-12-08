-- Run once on an existing database after backup.
USE vivek_enterprises;
ALTER TABLE products
  ADD COLUMN deduction_amount DECIMAL(15,4) NOT NULL DEFAULT 0 AFTER deduction_pct,
  ADD COLUMN calculation_mode ENUM('deduction','addition') NOT NULL DEFAULT 'deduction' AFTER deduction_amount;
ALTER TABLE product_purchases
  ADD COLUMN deduction_amount DECIMAL(15,4) NOT NULL DEFAULT 0 AFTER deduction_pct,
  ADD COLUMN calculation_mode ENUM('deduction','addition') NOT NULL DEFAULT 'deduction' AFTER deduction_amount;
