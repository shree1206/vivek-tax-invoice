-- Run once before deploying the updated application.
ALTER TABLE invoice_items
  ADD COLUMN item_type ENUM('product','accessory') NOT NULL DEFAULT 'product' AFTER amount;
