-- Separate table export from vivek_enterprises.sql
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET NAMES utf8mb4;

DROP TABLE IF EXISTS `product_purchases`;
CREATE TABLE IF NOT EXISTS `product_purchases` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` bigint UNSIGNED NOT NULL,
  `purchase_date` date NOT NULL,
  `product_name_snapshot` varchar(180) NOT NULL,
  `quantity` decimal(12,3) NOT NULL,
  `net_rate` decimal(15,4) NOT NULL,
  `deduction_pct` decimal(6,3) NOT NULL,
  `deduction_amount` decimal(15,4) NOT NULL DEFAULT '0.0000',
  `calculation_mode` enum('deduction','addition') NOT NULL DEFAULT 'deduction',
  `divisor` decimal(12,8) NOT NULL,
  `adjusted_rate` decimal(15,4) NOT NULL,
  `gst_rate` decimal(5,2) NOT NULL,
  `final_rate` decimal(15,4) NOT NULL,
  `total_amount` decimal(15,2) NOT NULL,
  `amount_paid` decimal(15,2) NOT NULL DEFAULT '0.00',
  `payment_method` enum('Cash','UPI','Bank Transfer','Cheque','Other') NOT NULL DEFAULT 'Cash',
  `reference_no` varchar(100) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_product_purchase_date` (`purchase_date`),
  KEY `idx_product_purchase_product` (`product_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Foreign key constraints
ALTER TABLE `product_purchases`
  ADD CONSTRAINT `fk_product_purchase_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT;

COMMIT;
