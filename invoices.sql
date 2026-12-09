-- Separate table export from vivek_enterprises.sql
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET NAMES utf8mb4;

DROP TABLE IF EXISTS `invoices`;
CREATE TABLE IF NOT EXISTS `invoices` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `bill_no` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `bill_to` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_gstin` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `invoice_date` date NOT NULL,
  `place_of_supply` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gst_rate` decimal(5,2) NOT NULL DEFAULT '18.00',
  `tax_mode` enum('exclusive','inclusive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'exclusive',
  `rounding_mode` enum('up','nearest','paise') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'up',
  `subtotal` decimal(12,2) NOT NULL DEFAULT '0.00',
  `taxable` decimal(12,2) NOT NULL DEFAULT '0.00',
  `cgst` decimal(12,2) NOT NULL DEFAULT '0.00',
  `sgst` decimal(12,2) NOT NULL DEFAULT '0.00',
  `igst` decimal(12,2) NOT NULL DEFAULT '0.00',
  `grand_total` decimal(12,2) NOT NULL DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `customer_id` bigint UNSIGNED DEFAULT NULL,
  `customer_phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tax_type` enum('intra','inter') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'intra',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bill_no` (`bill_no`),
  KEY `fk_invoice_customer` (`customer_id`)
) ENGINE=InnoDB AUTO_INCREMENT=158 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Foreign key constraints
ALTER TABLE `invoices`
  ADD CONSTRAINT `fk_invoice_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL;

COMMIT;
