-- Separate table export from vivek_enterprises.sql
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET NAMES utf8mb4;

DROP TABLE IF EXISTS `company_settings`;
CREATE TABLE IF NOT EXISTS `company_settings` (
  `id` tinyint UNSIGNED NOT NULL DEFAULT '1',
  `business_name` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `address` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `gstin` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dealer_line` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `state_code` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '09',
  `invoice_prefix` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'VE',
  `public_base_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preserved data (requested: company_settings and users)
INSERT INTO `company_settings` (`id`, `business_name`, `address`, `gstin`, `phone`, `dealer_line`, `state_code`, `invoice_prefix`, `public_base_url`, `updated_at`) VALUES
(1, 'VIVEK ENTERPRISES', '27 Kaithal Gate, Chandausi (Sambhal)', '09ABXPC8485D1Z3', '8630362448', 'Authorised Dealers : R C Plasto Tank & Pipes Pvt Ltd', '09', 'VE', '', '2026-12-08 03:28:44');

COMMIT;
