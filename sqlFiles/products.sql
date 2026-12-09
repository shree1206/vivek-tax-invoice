-- Separate table export from vivek_enterprises.sql
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET NAMES utf8mb4;

DROP TABLE IF EXISTS `products`;
CREATE TABLE IF NOT EXISTS `products` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_date` date NOT NULL,
  `product_name` varchar(180) NOT NULL,
  `net_rate` decimal(15,4) NOT NULL,
  `deduction_pct` decimal(6,3) NOT NULL DEFAULT '0.000',
  `deduction_amount` decimal(15,4) NOT NULL DEFAULT '0.0000',
  `calculation_mode` enum('deduction','addition') NOT NULL DEFAULT 'deduction',
  `gst_rate` decimal(5,2) NOT NULL DEFAULT '18.00',
  `divisor` decimal(12,8) NOT NULL,
  `adjusted_rate` decimal(15,4) NOT NULL,
  `final_rate` decimal(15,4) NOT NULL,
  `is_tank_only` tinyint(1) NOT NULL DEFAULT '0',
  `product_quantity` decimal(15,3) NOT NULL DEFAULT '1.000',
  `total_final_rate` decimal(15,4) NOT NULL DEFAULT '0.0000',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_products_name` (`product_name`),
  KEY `idx_products_date` (`product_date`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

COMMIT;
