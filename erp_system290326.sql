-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Mar 29, 2026 at 11:46 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `erp_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `clients`
--

CREATE TABLE `clients` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `vat` varchar(50) DEFAULT NULL COMMENT 'ДДС номер',
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `clients`
--

INSERT INTO `clients` (`id`, `name`, `vat`, `phone`, `email`, `address`, `notes`, `created_at`) VALUES
(1, 'Беремед ООД', '', NULL, NULL, NULL, NULL, '2026-03-07 18:08:34'),
(2, 'Старт Лейбъл', '', NULL, NULL, NULL, NULL, '2026-03-22 10:00:50');

-- --------------------------------------------------------

--
-- Table structure for table `client_prices`
--

CREATE TABLE `client_prices` (
  `id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `template_id` int(11) NOT NULL COMMENT 'За кой етикет е цената',
  `price_per_1000` decimal(10,2) NOT NULL COMMENT 'Цена €/1000 бр.',
  `valid_from` date NOT NULL COMMENT 'Валидна от',
  `valid_to` date DEFAULT NULL COMMENT 'Валидна до (NULL = текуща)',
  `notes` text DEFAULT NULL COMMENT 'Бележки за промяната',
  `created_by` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `client_prices`
--

INSERT INTO `client_prices` (`id`, `client_id`, `template_id`, `price_per_1000`, `valid_from`, `valid_to`, `notes`, `created_by`, `created_at`) VALUES
(1, 1, 6, 1.45, '2026-03-18', '2026-03-18', '', 1, '2026-03-18 21:10:00'),
(2, 1, 6, 1.40, '2026-03-18', '2026-03-21', '', 1, '2026-03-18 22:16:28'),
(3, 1, 6, 1.38, '2026-03-22', NULL, '', 1, '2026-03-18 22:20:18');

-- --------------------------------------------------------

--
-- Table structure for table `cores`
--

CREATE TABLE `cores` (
  `id` int(11) NOT NULL,
  `diameter` int(11) NOT NULL COMMENT '25, 40, 76 мм',
  `price_per_meter` decimal(10,4) NOT NULL COMMENT 'Цена €/метър',
  `quantity` int(11) DEFAULT 0 COMMENT 'Налично количество',
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `cores`
--

INSERT INTO `cores` (`id`, `diameter`, `price_per_meter`, `quantity`, `notes`) VALUES
(1, 25, 0.2500, 500, NULL),
(2, 40, 0.3500, 500, NULL),
(3, 76, 0.4500, 500, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `dies`
--

CREATE TABLE `dies` (
  `id` int(11) NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `width` decimal(10,2) NOT NULL COMMENT 'Широчина етикет мм',
  `height` decimal(10,2) NOT NULL COMMENT 'Височина етикет мм',
  `gap_rows` decimal(10,4) NOT NULL COMMENT 'Разстояние между редове мм',
  `gap_cols` decimal(10,4) NOT NULL COMMENT 'Разстояние между колони мм',
  `num_rows` int(11) DEFAULT 1 COMMENT 'Брой редове',
  `num_cols` int(11) DEFAULT 1 COMMENT 'Брой колони',
  `shaft_number` varchar(50) DEFAULT NULL COMMENT 'Номер на ВАЛ',
  `spec_file` varchar(255) DEFAULT NULL,
  `total_meters_used` decimal(15,2) DEFAULT 0.00 COMMENT 'Общо метри изработени',
  `first_used_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `dies`
--

INSERT INTO `dies` (`id`, `name`, `width`, `height`, `gap_rows`, `gap_cols`, `num_rows`, `num_cols`, `shaft_number`, `spec_file`, `total_meters_used`, `first_used_date`, `notes`, `created_at`) VALUES
(1, '100_72', 100.00, 72.00, 2.6125, 3.0000, 4, 2, '94', NULL, 0.00, NULL, '', '2026-03-07 19:30:29'),
(2, '148 / 210', 148.00, 210.00, 2.7250, 2.0000, 1, 1, '67', NULL, 0.00, NULL, '', '2026-03-16 18:34:45'),
(3, '110 / 156', 110.00, 156.00, 2.7500, 3.0000, 2, 2, '100', NULL, 0.00, NULL, '', '2026-03-16 18:35:39'),
(4, '110 / 29', 110.00, 29.00, 2.0440, 3.0000, 9, 2, '88', NULL, 0.00, NULL, '', '2026-03-16 18:37:35'),
(5, '100 / 90', 100.00, 90.00, 3.1333, 3.0000, 3, 2, '88', NULL, 0.00, NULL, '', '2026-03-16 18:39:02'),
(6, '58 / 43', 58.00, 43.00, 2.3571, 3.0000, 7, 3, '100', NULL, 0.00, NULL, '', '2026-03-18 20:27:24');

-- --------------------------------------------------------

--
-- Table structure for table `employees`
--

CREATE TABLE `employees` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `pin` char(4) DEFAULT NULL COMMENT '4-цифрен PIN за бърз login',
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `role` enum('admin','office','operator','sales') NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `employees`
--

INSERT INTO `employees` (`id`, `username`, `password`, `pin`, `first_name`, `last_name`, `role`, `phone`, `email`, `is_active`, `created_at`) VALUES
(1, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '1234', 'Администратор', 'Системен', 'admin', NULL, NULL, 1, '2026-03-07 17:47:40');

-- --------------------------------------------------------

--
-- Table structure for table `labels`
--

CREATE TABLE `labels` (
  `id` int(11) NOT NULL,
  `template_id` int(11) DEFAULT NULL COMMENT 'FK към label_templates',
  `material_id` int(11) DEFAULT NULL COMMENT 'FK към raw_materials',
  `work_order_id` int(11) DEFAULT NULL COMMENT 'NULL за купени етикети',
  `code` varchar(50) DEFAULT NULL,
  `name` varchar(255) DEFAULT NULL,
  `material_category_id` int(11) DEFAULT NULL COMMENT 'За купени',
  `die_id` int(11) DEFAULT NULL,
  `core_diameter` int(11) NOT NULL,
  `labels_per_roll` int(11) NOT NULL,
  `quantity` int(11) DEFAULT 0 COMMENT 'Брой етикети',
  `price_per_1000` decimal(10,2) DEFAULT NULL COMMENT 'Цена €/1000 бр.',
  `production_date` date DEFAULT NULL COMMENT 'Дата производство/доставка',
  `supplier` varchar(100) DEFAULT NULL COMMENT 'Доставчик (за купени етикети)',
  `status` enum('available','reserved','sold') DEFAULT 'available' COMMENT 'Статус',
  `stock_rolls` int(11) DEFAULT 0,
  `cost_per_label` decimal(10,6) DEFAULT NULL,
  `min_stock_rolls` int(11) DEFAULT 0,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `labels`
--

INSERT INTO `labels` (`id`, `template_id`, `material_id`, `work_order_id`, `code`, `name`, `material_category_id`, `die_id`, `core_diameter`, `labels_per_roll`, `quantity`, `price_per_1000`, `production_date`, `supplier`, `status`, `stock_rolls`, `cost_per_label`, `min_stock_rolls`, `notes`, `created_at`) VALUES
(5, 4, 1, NULL, 'L-20260309-5756', NULL, NULL, NULL, 0, 0, 40000, 2.50, '2026-03-09', 'Дилком', 'available', 0, NULL, 0, '', '2026-03-09 22:57:59'),
(7, 1, 1, 6, 'L-20260316-0001', '100/72/пг/1/76/2000', 1, 1, 76, 2000, 90000, 2.45, '2026-03-16', NULL, 'available', 50, NULL, 0, NULL, '2026-03-16 22:24:54'),
(8, 6, 2, NULL, 'L-20260318-2593', NULL, NULL, NULL, 0, 0, 50000, 0.94, '2026-03-18', '', 'available', 0, NULL, 0, '', '2026-03-18 20:23:06'),
(9, 6, 3, 7, 'L-20260318-1.844674407371E+19', '58/43/тд/40/1000', 2, 6, 40, 1000, 201000, 0.94, '2026-03-18', NULL, 'available', 201, 0.000937, 0, NULL, '2026-03-18 20:52:22'),
(10, 6, 3, 8, 'L-20260318-1.844674407371E+19', '58/43/тд/40/1000', 2, 6, 40, 1000, 90000, 0.94, '2026-03-18', NULL, 'available', 90, 0.000943, 0, NULL, '2026-03-18 21:36:26'),
(11, 1, 5, 11, 'L-20260318-1.844674407371E+19', '100/72/пг/1/76/2000', 1, 1, 76, 2000, 40000, 2.43, '2026-03-18', NULL, 'available', 20, 0.002429, 0, NULL, '2026-03-18 23:12:18'),
(12, 6, 3, 12, 'L-20260318-1.844674407371E+19', '58/43/тд/40/1000', 2, 6, 40, 1000, 30000, 0.95, '2026-03-18', NULL, 'available', 30, 0.000946, 0, NULL, '2026-03-18 23:24:39'),
(13, 6, 3, 13, 'L-20260318-1.844674407371E+19', '58/43/тд/40/1000', 2, 6, 40, 1000, 60000, 0.95, '2026-03-19', NULL, 'available', 60, 0.000946, 0, NULL, '2026-03-19 00:38:26'),
(14, 7, 3, 14, 'L-20260319-0001', '100/90/тд/40/700', 2, 5, 40, 700, 70000, 3.24, '2026-03-20', NULL, 'available', 100, 0.003241, 0, NULL, '2026-03-20 00:11:43'),
(16, 8, 1, 15, 'L-20260321-0001', '148/210/пг/76/500', 1, 2, 76, 500, 10000, 10.80, '2026-03-21', NULL, 'available', 20, 0.010797, 0, NULL, '2026-03-21 13:02:43');

-- --------------------------------------------------------

--
-- Table structure for table `label_templates`
--

CREATE TABLE `label_templates` (
  `id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `material_category_id` int(11) NOT NULL COMMENT 'Категория материал',
  `name` varchar(255) NOT NULL COMMENT 'Име на етикет',
  `width` decimal(10,4) DEFAULT NULL COMMENT 'Широчина в мм',
  `height` decimal(10,4) DEFAULT NULL COMMENT 'Височина в мм',
  `gap` decimal(10,4) DEFAULT NULL COMMENT 'Gap редове в мм',
  `has_print` tinyint(1) DEFAULT 0 COMMENT 'Има ли transfer печат',
  `die_id` int(11) DEFAULT NULL COMMENT 'Щанца',
  `core_diameter` int(11) NOT NULL COMMENT '25/40/76',
  `labels_per_row` int(11) DEFAULT 1,
  `labels_per_roll` int(11) NOT NULL,
  `last_price` decimal(10,2) DEFAULT NULL COMMENT 'Последна цена',
  `last_price_unit` enum('per_roll','per_1000','per_piece') DEFAULT NULL,
  `spec_file` varchar(255) DEFAULT NULL COMMENT 'Визуализация/схема',
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `label_templates`
--

INSERT INTO `label_templates` (`id`, `client_id`, `material_category_id`, `name`, `width`, `height`, `gap`, `has_print`, `die_id`, `core_diameter`, `labels_per_row`, `labels_per_roll`, `last_price`, `last_price_unit`, `spec_file`, `notes`, `created_at`, `updated_at`) VALUES
(1, 1, 1, '100/72/пг/1/76/2000', 100.0000, 72.0000, 2.6125, 0, 1, 76, 1, 2000, 10.20, 'per_1000', NULL, NULL, '2026-03-07 19:42:08', '2026-03-08 12:24:59'),
(2, 1, 1, '100/58', 100.0000, 58.0000, 2.3250, 0, NULL, 76, 1, 2500, NULL, NULL, NULL, NULL, '2026-03-08 12:47:38', '2026-03-08 12:47:38'),
(3, 1, 1, '50/30/пг/2/76/10000', 50.0000, 30.0000, 3.1300, 0, NULL, 76, 2, 10000, NULL, NULL, NULL, NULL, '2026-03-09 20:17:30', '2026-03-09 20:17:30'),
(4, 1, 1, '100/40/1/пг/76/4000', 100.0000, 40.0000, 2.3333, 0, NULL, 76, 1, 4000, NULL, NULL, NULL, NULL, '2026-03-09 21:25:11', '2026-03-09 22:59:30'),
(5, 1, 2, '100/72/ТД/40/500', NULL, NULL, NULL, 0, 1, 40, 1, 500, 3.20, 'per_roll', NULL, NULL, '2026-03-15 19:07:10', '2026-03-15 19:07:10'),
(6, 1, 2, '58/43/тд/40/1000', 58.0000, 43.0000, 2.3571, 0, NULL, 40, 1, 1000, NULL, NULL, NULL, NULL, '2026-03-18 20:23:06', '2026-03-18 20:23:06'),
(7, 1, 2, '100/90/тд/40/700', NULL, NULL, NULL, 0, 5, 40, 1, 700, 3.45, 'per_roll', NULL, NULL, '2026-03-20 00:03:10', '2026-03-20 00:03:10'),
(8, 1, 1, '148/210/пг/76/500', NULL, NULL, NULL, 0, 2, 76, 1, 500, 16.00, 'per_roll', NULL, NULL, '2026-03-21 12:38:59', '2026-03-21 12:38:59'),
(9, 1, 1, '148/210/пг/76/500', NULL, NULL, NULL, 0, 2, 76, 1, 500, 16.00, 'per_1000', NULL, NULL, '2026-03-29 11:29:55', '2026-03-29 11:29:55');

-- --------------------------------------------------------

--
-- Table structure for table `label_templates_backup_20260322`
--

CREATE TABLE `label_templates_backup_20260322` (
  `id` int(11) NOT NULL DEFAULT 0,
  `client_id` int(11) NOT NULL,
  `material_category_id` int(11) NOT NULL COMMENT 'Категория материал',
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Име на етикет',
  `width` decimal(10,4) DEFAULT NULL COMMENT 'Широчина в мм',
  `height` decimal(10,4) DEFAULT NULL COMMENT 'Височина в мм',
  `gap` decimal(10,4) DEFAULT NULL COMMENT 'Gap редове в мм',
  `across` int(11) DEFAULT 1 COMMENT 'Етикети на ред (1,2,3,4,5)',
  `has_print` tinyint(1) DEFAULT 0 COMMENT 'Има ли transfer печат',
  `die_id` int(11) DEFAULT NULL COMMENT 'Щанца',
  `core_diameter` int(11) NOT NULL COMMENT '25/40/76',
  `labels_per_row` int(11) DEFAULT 1,
  `labels_per_roll` int(11) NOT NULL,
  `last_price` decimal(10,2) DEFAULT NULL COMMENT 'Последна цена',
  `last_price_unit` enum('per_roll','per_1000','per_piece') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `spec_file` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Визуализация/схема',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `label_templates_backup_20260322`
--

INSERT INTO `label_templates_backup_20260322` (`id`, `client_id`, `material_category_id`, `name`, `width`, `height`, `gap`, `across`, `has_print`, `die_id`, `core_diameter`, `labels_per_row`, `labels_per_roll`, `last_price`, `last_price_unit`, `spec_file`, `notes`, `created_at`, `updated_at`) VALUES
(1, 1, 1, '100/72/пг/1/76/2000', 100.0000, 72.0000, 2.6125, 1, 0, 1, 76, 1, 2000, 10.20, 'per_1000', NULL, NULL, '2026-03-07 19:42:08', '2026-03-08 12:24:59'),
(2, 1, 1, '100/58', 100.0000, 58.0000, 2.3250, 1, 0, NULL, 76, 1, 2500, NULL, NULL, NULL, NULL, '2026-03-08 12:47:38', '2026-03-08 12:47:38'),
(3, 1, 1, '50/30/пг/2/76/10000', 50.0000, 30.0000, 3.1300, 2, 0, NULL, 76, 2, 10000, NULL, NULL, NULL, NULL, '2026-03-09 20:17:30', '2026-03-09 20:17:30'),
(4, 1, 1, '100/40/1/пг/76/4000', 100.0000, 40.0000, 2.3333, 1, 0, NULL, 76, 1, 4000, NULL, NULL, NULL, NULL, '2026-03-09 21:25:11', '2026-03-09 22:59:30'),
(5, 1, 2, '100/72/ТД/40/500', NULL, NULL, NULL, 1, 0, 1, 40, 1, 500, 3.20, 'per_roll', NULL, NULL, '2026-03-15 19:07:10', '2026-03-15 19:07:10'),
(6, 1, 2, '58/43/тд/40/1000', 58.0000, 43.0000, 2.3571, 1, 0, NULL, 40, 1, 1000, NULL, NULL, NULL, NULL, '2026-03-18 20:23:06', '2026-03-18 20:23:06'),
(7, 1, 2, '100/90/тд/40/700', NULL, NULL, NULL, 1, 0, 5, 40, 1, 700, 3.45, 'per_roll', NULL, NULL, '2026-03-20 00:03:10', '2026-03-20 00:03:10'),
(8, 1, 1, '148/210/пг/76/500', NULL, NULL, NULL, 1, 0, 2, 76, 1, 500, 16.00, 'per_roll', NULL, NULL, '2026-03-21 12:38:59', '2026-03-21 12:38:59');

-- --------------------------------------------------------

--
-- Table structure for table `material_categories`
--

CREATE TABLE `material_categories` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL COMMENT 'Име на категория (напр. Полугланц)',
  `description` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `material_categories`
--

INSERT INTO `material_categories` (`id`, `name`, `description`, `created_at`) VALUES
(1, 'Полугланц', '', '2026-03-07 17:48:15'),
(2, 'Термо Еко', '', '2026-03-07 17:48:31'),
(3, 'Термо ТОП', '', '2026-03-07 17:48:40'),
(4, 'Полипропилен', '', '2026-03-07 17:48:52'),
(5, 'Сигнална хартия', '', '2026-03-10 20:47:36');

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL COMMENT 'Създал поръчката',
  `label_template_id` int(11) DEFAULT NULL COMMENT 'Ако използва шаблон',
  `material_category_id` int(11) NOT NULL,
  `label_name` varchar(255) NOT NULL,
  `die_id` int(11) DEFAULT NULL,
  `core_diameter` int(11) NOT NULL,
  `labels_per_row` int(11) DEFAULT 1,
  `labels_per_roll` int(11) NOT NULL,
  `total_rolls` int(11) NOT NULL,
  `completed_rolls` int(11) DEFAULT 0,
  `price` decimal(10,2) DEFAULT NULL,
  `price_unit` enum('за ролка','за 1000 бр.','за бр.') DEFAULT NULL,
  `deadline` date DEFAULT NULL,
  `status` enum('new','pending','in_production','completed') DEFAULT 'new',
  `has_print` tinyint(1) DEFAULT 0 COMMENT 'С печат или чист',
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `client_id`, `employee_id`, `label_template_id`, `material_category_id`, `label_name`, `die_id`, `core_diameter`, `labels_per_row`, `labels_per_roll`, `total_rolls`, `completed_rolls`, `price`, `price_unit`, `deadline`, `status`, `has_print`, `notes`, `created_at`, `completed_at`) VALUES
(5, 1, 1, 1, 1, '100/72/пг/1/76/2000', 1, 76, 1, 2000, 50, 0, 10.20, 'за ролка', '2026-03-23', 'completed', 0, '', '2026-03-16 21:23:41', NULL),
(6, 1, 1, 1, 1, '100/72/пг/1/76/2000', 1, 76, 1, 2000, 50, 0, 10.20, 'за ролка', '2026-03-24', 'completed', 0, '', '2026-03-16 22:22:59', NULL),
(7, 1, 1, 6, 2, '58/43/тд/40/1000', 6, 40, 1, 1000, 200, 0, 1.40, 'за ролка', NULL, 'completed', 0, '', '2026-03-18 20:36:39', '2026-03-18 20:52:22'),
(9, 1, 1, NULL, 2, '58/43/тд/40/1000', 6, 40, 1, 1000, 90, 0, 1.48, 'за ролка', '2026-03-30', 'completed', 0, '', '2026-03-18 21:33:10', '2026-03-18 21:36:26'),
(11, 1, 1, NULL, 1, '100/72/пг/1/76/2000', 1, 76, 1, 2000, 20, 20, 10.20, 'за ролка', NULL, 'completed', 0, '', '2026-03-18 22:54:08', '2026-03-18 23:12:18'),
(12, 1, 1, 6, 2, '58/43/тд/40/1000', 6, 40, 1, 1000, 30, 30, 1.42, 'за ролка', '2026-03-23', 'completed', 0, '', '2026-03-18 23:16:34', '2026-03-18 23:24:39'),
(13, 1, 1, 6, 2, '58/43/тд/40/1000', 6, 40, 1, 1000, 60, 60, 1.44, 'за ролка', '2026-03-25', 'completed', 0, '', '2026-03-19 00:17:09', '2026-03-19 00:38:26'),
(14, 1, 1, NULL, 2, '100/90/тд/40/700', 5, 40, 1, 700, 100, 100, 3.45, 'за ролка', NULL, 'completed', 0, '', '2026-03-20 00:03:10', '2026-03-20 00:11:43'),
(15, 1, 1, NULL, 1, '148/210/пг/76/500', 2, 76, 1, 500, 20, 20, 16.00, 'за ролка', '2026-03-24', 'completed', 0, '', '2026-03-21 12:38:59', '2026-03-21 13:02:43'),
(16, 1, 1, 9, 1, '148/210/пг/76/500', 2, 76, 1, 500, 20, 0, 16.00, '', '2026-03-31', 'new', 1, 'Ориентация 2 от файла!', '2026-03-27 23:20:00', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `order_files`
--

CREATE TABLE `order_files` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `filename` varchar(255) NOT NULL,
  `filepath` varchar(500) NOT NULL,
  `file_type` varchar(50) DEFAULT NULL COMMENT 'визуализация, схема, документация',
  `uploaded_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `order_files`
--

INSERT INTO `order_files` (`id`, `order_id`, `filename`, `filepath`, `file_type`, `uploaded_at`) VALUES
(1, 16, 'print_01.pdf', 'orders/69c6f480971ae.pdf', 'spec', '2026-03-27 23:20:00');

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `code` varchar(50) DEFAULT NULL COMMENT 'Код на продукт',
  `category_id` int(11) DEFAULT NULL COMMENT 'Категория',
  `serial_number` varchar(100) DEFAULT NULL,
  `quantity` int(11) DEFAULT 0,
  `price_per_unit` decimal(10,2) DEFAULT 0.00,
  `cost_price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Себестойност',
  `stock_quantity` int(11) NOT NULL DEFAULT 0 COMMENT 'Наличност',
  `min_stock` int(11) NOT NULL DEFAULT 0 COMMENT 'Минимален праг',
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `raw_materials`
--

CREATE TABLE `raw_materials` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL COMMENT 'Категория',
  `code` varchar(50) NOT NULL COMMENT 'Продуктов код',
  `name` varchar(100) NOT NULL COMMENT 'Име артикул (напр. Полугланц FE)',
  `manufacturer` varchar(100) DEFAULT NULL COMMENT 'Производител',
  `adhesive` varchar(50) DEFAULT NULL COMMENT 'Лепило',
  `liner` varchar(50) DEFAULT NULL COMMENT 'Глазина/подложка',
  `spec_file` varchar(255) DEFAULT NULL COMMENT 'PDF спецификация',
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `raw_materials`
--

INSERT INTO `raw_materials` (`id`, `category_id`, `code`, `name`, `manufacturer`, `adhesive`, `liner`, `spec_file`, `notes`, `created_at`) VALUES
(1, 1, 'COATED-FE', 'ПГ FE', 'FEDRIGONI', '', '', NULL, '', '2026-03-07 18:09:54'),
(2, 2, 'ECO-F', 'Т. ЕКО F', 'FRIMPEX', '', '', NULL, '', '2026-03-10 20:37:25'),
(3, 2, 'ECO-FE', 'Т. ЕКО FE', 'FEDRIGONI', '', '', NULL, '', '2026-03-10 20:38:34'),
(4, 3, 'TOP-FE', 'Т.ТОП FE', 'FEDRIGONI', '', '', NULL, '', '2026-03-10 20:39:16'),
(5, 1, 'COATED-F', 'ПГ F', 'FRIMPEX', '', '', NULL, '', '2026-03-10 20:45:32'),
(8, 5, 'YELLOW-A', 'ЖЪЛТ ПГ', 'ARCOTRADE', '', '', NULL, '', '2026-03-10 20:51:45');

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `roll_id` int(11) NOT NULL,
  `reserved_length` decimal(10,2) NOT NULL COMMENT 'Резервирани метри',
  `status` enum('active','used','released') DEFAULT 'active',
  `created_at` datetime DEFAULT current_timestamp(),
  `created_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reservations`
--

INSERT INTO `reservations` (`id`, `order_id`, `roll_id`, `reserved_length`, `status`, `created_at`, `created_by`) VALUES
(5, 5, 18, 3750.00, 'active', '2026-03-16 21:23:41', 1),
(6, 6, 18, 3750.00, 'active', '2026-03-16 22:22:59', 1),
(7, 7, 19, 3050.00, 'active', '2026-03-18 20:36:39', 1),
(15, 6, 18, 1000.00, 'active', '2026-03-19 00:32:57', 1),
(18, 16, 22, 2100.00, 'active', '2026-03-29 11:29:55', 1);

-- --------------------------------------------------------

--
-- Table structure for table `ribbons`
--

CREATE TABLE `ribbons` (
  `id` int(11) NOT NULL,
  `code` varchar(50) NOT NULL COMMENT 'КОД',
  `ribbon_type_id` int(11) NOT NULL COMMENT 'Артикул лента',
  `width` decimal(10,2) NOT NULL COMMENT 'Широчина мм',
  `total_length` decimal(10,2) NOT NULL COMMENT 'Дължина м',
  `remaining_length` decimal(10,2) NOT NULL,
  `length_per_piece` int(11) NOT NULL DEFAULT 0 COMMENT 'Дължина на 1 лента (м)',
  `reserved_length` decimal(10,2) DEFAULT 0.00,
  `quantity` int(11) DEFAULT 1 COMMENT 'Брой ленти',
  `core_diameter` varchar(20) DEFAULT NULL COMMENT 'Размер шпула (1 inch, 0.5 inch)',
  `unwind` enum('IN','OUT') DEFAULT NULL,
  `price_per_sqm` decimal(10,4) NOT NULL COMMENT 'Цена €/кв.м',
  `delivery_date` date DEFAULT NULL,
  `status` enum('available','reserved','used') DEFAULT 'available',
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ribbons`
--

INSERT INTO `ribbons` (`id`, `code`, `ribbon_type_id`, `width`, `total_length`, `remaining_length`, `length_per_piece`, `reserved_length`, `quantity`, `core_diameter`, `unwind`, `price_per_sqm`, `delivery_date`, `status`, `notes`, `created_at`) VALUES
(4, '80_360_AG7', 1, 80.00, 7200.00, 7200.00, 360, 0.00, 20, '1 inch', 'OUT', 0.0550, '2026-03-09', 'available', '', '2026-03-09 22:56:44'),
(5, '110_360_AG7', 1, 110.00, 18000.00, 17253.88, 360, 0.00, 45, '1 inch', 'OUT', 0.0550, '2026-03-24', 'available', '', '2026-03-29 12:20:37');

-- --------------------------------------------------------

--
-- Table structure for table `ribbon_categories`
--

CREATE TABLE `ribbon_categories` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL COMMENT 'Wax, Resin и т.н.',
  `description` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ribbon_categories`
--

INSERT INTO `ribbon_categories` (`id`, `name`, `description`, `created_at`) VALUES
(1, 'WAX', '', '2026-03-07 17:49:00'),
(2, 'WAX-RESIN', '', '2026-03-07 17:49:07'),
(3, 'RESIN', '', '2026-03-07 17:49:18');

-- --------------------------------------------------------

--
-- Table structure for table `ribbon_types`
--

CREATE TABLE `ribbon_types` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `code` varchar(50) NOT NULL COMMENT 'Продуктов код',
  `name` varchar(100) NOT NULL COMMENT 'Име артикул (напр. Wax AG)',
  `manufacturer` varchar(100) DEFAULT NULL,
  `spec_file` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ribbon_types`
--

INSERT INTO `ribbon_types` (`id`, `category_id`, `code`, `name`, `manufacturer`, `spec_file`, `notes`, `created_at`) VALUES
(1, 1, 'WAX-AG7', 'AG7', 'AGFOIL', NULL, '', '2026-03-07 17:54:51');

-- --------------------------------------------------------

--
-- Table structure for table `rolls`
--

CREATE TABLE `rolls` (
  `id` int(11) NOT NULL,
  `code` varchar(50) NOT NULL COMMENT 'Идентификационен номер',
  `material_id` int(11) NOT NULL COMMENT 'Артикул материал',
  `width` int(11) NOT NULL COMMENT 'Ширина в мм',
  `total_length` decimal(10,2) NOT NULL COMMENT 'Обща дължина метри',
  `remaining_length` decimal(10,2) NOT NULL COMMENT 'Оставащи метри',
  `reserved_length` decimal(10,2) DEFAULT 0.00 COMMENT 'Резервирани метри',
  `grouped_quantity` int(11) DEFAULT 1 COMMENT 'Брой рулони в групата',
  `price_per_sqm` decimal(10,4) NOT NULL COMMENT 'Цена €/кв.м',
  `delivery_date` date DEFAULT NULL,
  `supplier` varchar(100) DEFAULT NULL,
  `status` enum('available','reserved','used','split') DEFAULT 'available',
  `parent_id` int(11) DEFAULT NULL COMMENT 'За разрязани рулони - ID на родител',
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rolls`
--

INSERT INTO `rolls` (`id`, `code`, `material_id`, `width`, `total_length`, `remaining_length`, `reserved_length`, `grouped_quantity`, `price_per_sqm`, `delivery_date`, `supplier`, `status`, `parent_id`, `notes`, `created_at`) VALUES
(9, 'COATED-FE-122-030926', 1, 122, 30000.00, 30000.00, 0.00, 1, 0.3150, '2026-03-09', 'FEDRIGONI', 'available', NULL, '', '2026-03-09 22:55:23'),
(10, 'COATED-FE-106-030926', 1, 106, 20000.00, 20000.00, 0.00, 1, 0.3150, '2026-03-09', 'FEDRIGONI', 'available', NULL, '', '2026-03-10 20:32:07'),
(11, 'COATED-FE-100-030926', 1, 100, 8000.00, 8000.00, 0.00, 1, 0.3150, '2026-03-09', '', 'available', NULL, '', '2026-03-10 20:32:46'),
(12, 'COATED-FE-142-030926', 1, 142, 30000.00, 30000.00, 0.00, 1, 0.3150, '2026-03-09', 'FEDRIGONI', 'available', NULL, '', '2026-03-10 20:33:34'),
(13, 'COATED-FE-157-030926', 1, 157, 40000.00, 40000.00, 0.00, 1, 0.3150, '0000-00-00', '', 'available', NULL, '', '2026-03-10 20:34:40'),
(14, 'COATED-FE-183-030926', 1, 183, 16000.00, 16000.00, 0.00, 1, 0.3150, '2026-03-09', '', 'available', NULL, '', '2026-03-10 20:35:56'),
(16, 'TOP-FE', 4, 122, 40000.00, 40000.00, 0.00, 1, 0.4450, '2026-03-09', '', 'available', NULL, '', '2026-03-10 20:43:22'),
(17, 'YELLOW-A-210', 8, 210, 4000.00, 4000.00, 0.00, 1, 0.6600, '2026-03-10', '', 'available', NULL, '', '2026-03-10 20:52:45'),
(18, 'COATED-FE-207-030926', 1, 207, 50000.00, 42500.00, 7500.00, 1, 0.3150, '2026-03-09', 'FEDRIGONI', 'available', NULL, '', '2026-03-16 19:35:10'),
(19, 'ECO-FE-183', 3, 183, 30000.00, 24195.00, 4430.00, 1, 0.3300, '2026-03-18', 'FEDRIGONI', 'available', NULL, '', '2026-03-18 20:33:24'),
(20, 'COATED-F-207', 5, 207, 40000.00, 38500.00, 0.00, 1, 0.3100, '2026-03-10', 'FRIMPEX', 'available', NULL, '', '2026-03-18 23:03:44'),
(21, 'ECO-FE-207', 3, 207, 40000.00, 36730.00, 0.00, 1, 0.3300, '2026-03-19', 'FEDRIGONI', 'available', NULL, '', '2026-03-19 23:56:20'),
(22, 'COATED-FE-155-032026', 1, 155, 20000.00, 17850.00, 2100.00, 1, 0.3200, '2026-03-20', 'FEDRIGONI', 'available', NULL, '', '2026-03-21 12:34:12');

-- --------------------------------------------------------

--
-- Table structure for table `sales`
--

CREATE TABLE `sales` (
  `id` int(11) NOT NULL,
  `sale_number` varchar(50) NOT NULL COMMENT 'S-YYYYMMDD-XXXX',
  `client_id` int(11) NOT NULL,
  `total_cost` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Обща себестойност',
  `total_price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Обща продажна цена',
  `total_profit` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Обща печалба',
  `profit_percent` decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT 'Процент печалба',
  `status` enum('draft','confirmed','invoiced','cancelled') DEFAULT 'confirmed',
  `notes` text DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `invoiced_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sales`
--

INSERT INTO `sales` (`id`, `sale_number`, `client_id`, `total_cost`, `total_price`, `total_profit`, `profit_percent`, `status`, `notes`, `created_by`, `created_at`, `invoiced_at`) VALUES
(7, '#1', 1, 25.00, 34.00, 9.00, 36.00, 'confirmed', '', 1, '2026-03-09 23:01:43', NULL),
(8, '#2', 1, 29.01, 68.00, 38.99, 134.37, 'confirmed', '', 1, '2026-03-29 12:24:10', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `sale_items`
--

CREATE TABLE `sale_items` (
  `id` int(11) NOT NULL,
  `sale_id` int(11) NOT NULL,
  `position` int(11) NOT NULL DEFAULT 1 COMMENT 'Позиция във фактурата',
  `item_type` enum('labels','ribbon','product','roll') NOT NULL COMMENT 'Тип продукт',
  `description` varchar(255) NOT NULL COMMENT 'Описание на позицията',
  `quantity` decimal(10,2) NOT NULL COMMENT 'Количество (бр/метри)',
  `unit` varchar(20) DEFAULT 'бр.' COMMENT 'Мерна единица',
  `cost_price` decimal(10,4) NOT NULL COMMENT 'Себестойност за 1 единица',
  `sale_price` decimal(10,4) NOT NULL COMMENT 'Продажна цена за 1 единица',
  `subtotal_cost` decimal(10,2) NOT NULL COMMENT 'Обща себестойност на позицията',
  `subtotal_price` decimal(10,2) NOT NULL COMMENT 'Обща продажна цена на позицията',
  `subtotal_profit` decimal(10,2) NOT NULL COMMENT 'Печалба на позицията',
  `has_print` tinyint(1) DEFAULT 0 COMMENT 'Има ли transfer печат (за етикети)',
  `ribbon_id` int(11) DEFAULT NULL COMMENT 'Ribbon (за етикети с печат)',
  `ribbon_meters` decimal(10,2) DEFAULT NULL COMMENT 'Метри ribbon',
  `ribbon_cost` decimal(10,2) DEFAULT 0.00 COMMENT 'Себестойност ribbon',
  `roll_meters` decimal(10,2) DEFAULT NULL COMMENT 'Метри за рулони (за rollback)',
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sale_items`
--

INSERT INTO `sale_items` (`id`, `sale_id`, `position`, `item_type`, `description`, `quantity`, `unit`, `cost_price`, `sale_price`, `subtotal_cost`, `subtotal_price`, `subtotal_profit`, `has_print`, `ribbon_id`, `ribbon_meters`, `ribbon_cost`, `roll_meters`, `created_at`) VALUES
(7, 7, 1, 'labels', '100/40/1/пг/76/4000', 10000.00, 'бр.', 0.0025, 0.0034, 25.00, 34.00, 9.00, 0, NULL, NULL, NULL, NULL, '2026-03-09 23:01:43'),
(8, 8, 1, 'labels', '100/72/пг/1/76/2000', 10000.00, 'бр.', 0.0029, 0.0068, 29.01, 68.00, 38.99, 1, 5, 746.13, 4.51, NULL, '2026-03-29 12:24:10');

-- --------------------------------------------------------

--
-- Table structure for table `sale_item_batches`
--

CREATE TABLE `sale_item_batches` (
  `id` int(11) NOT NULL,
  `sale_item_id` int(11) NOT NULL,
  `label_id` int(11) NOT NULL COMMENT 'Партида етикети',
  `quantity` int(11) NOT NULL COMMENT 'Брой от партидата',
  `cost_per_1000` decimal(10,2) NOT NULL COMMENT 'Себестойност партида',
  `subtotal_cost` decimal(10,2) NOT NULL COMMENT 'Себестойност от партидата'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sale_item_batches`
--

INSERT INTO `sale_item_batches` (`id`, `sale_item_id`, `label_id`, `quantity`, `cost_per_1000`, `subtotal_cost`) VALUES
(4, 7, 5, 10000, 2.50, 25.00),
(5, 8, 7, 10000, 2.45, 24.50);

-- --------------------------------------------------------

--
-- Table structure for table `sale_item_details`
--

CREATE TABLE `sale_item_details` (
  `id` int(11) NOT NULL,
  `sale_item_id` int(11) NOT NULL,
  `ribbon_id` int(11) DEFAULT NULL COMMENT 'Ribbon (когато продаваме лента)',
  `product_id` int(11) DEFAULT NULL COMMENT 'Product (принтер/част)',
  `roll_id` int(11) DEFAULT NULL COMMENT 'Roll (рулон материал)',
  `template_id` int(11) DEFAULT NULL COMMENT 'Template (за етикети)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sale_item_details`
--

INSERT INTO `sale_item_details` (`id`, `sale_item_id`, `ribbon_id`, `product_id`, `roll_id`, `template_id`) VALUES
(7, 7, NULL, NULL, NULL, 4),
(8, 8, NULL, NULL, NULL, 1);

-- --------------------------------------------------------

--
-- Table structure for table `stock_thresholds`
--

CREATE TABLE `stock_thresholds` (
  `id` int(11) NOT NULL,
  `item_type` enum('roll','ribbon','label') NOT NULL,
  `material_category_id` int(11) DEFAULT NULL COMMENT 'За roll/ribbon',
  `width` decimal(10,2) DEFAULT NULL,
  `manufacturer` varchar(100) DEFAULT NULL,
  `label_template_id` int(11) DEFAULT NULL COMMENT 'За label',
  `min_quantity` decimal(10,2) NOT NULL,
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_orders`
--

CREATE TABLE `work_orders` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `production_batch_id` int(11) DEFAULT NULL COMMENT 'Номер на производствения вал (VAL)',
  `status` enum('new','working','paused','completed','cancelled') DEFAULT 'new' COMMENT 'new=Нова, working=Работи се, paused=Пауза, completed=Приключена, cancelled=Отказана',
  `produced_rolls` int(11) NOT NULL DEFAULT 0 COMMENT 'Брой произведени ролки',
  `created_by` int(11) NOT NULL COMMENT 'Създал работната карта',
  `created_at` datetime DEFAULT current_timestamp(),
  `first_opened_at` datetime DEFAULT NULL COMMENT 'Кога е отворена за първи път',
  `first_opened_by` int(11) DEFAULT NULL COMMENT 'Кой оператор я е отворил',
  `completed_at` datetime DEFAULT NULL,
  `completed_by` int(11) DEFAULT NULL COMMENT 'Приключил работната карта'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `work_orders`
--

INSERT INTO `work_orders` (`id`, `order_id`, `production_batch_id`, `status`, `produced_rolls`, `created_by`, `created_at`, `first_opened_at`, `first_opened_by`, `completed_at`, `completed_by`) VALUES
(5, 5, 94, 'completed', 50, 1, '2026-03-16 21:24:34', NULL, NULL, NULL, NULL),
(6, 6, 94, 'completed', 50, 1, '2026-03-16 22:23:13', NULL, NULL, NULL, NULL),
(7, 7, 100, 'completed', 201, 1, '2026-03-18 20:38:10', NULL, NULL, '2026-03-18 20:52:22', 1),
(8, 9, 100, 'completed', 90, 1, '2026-03-18 21:35:03', NULL, NULL, '2026-03-18 21:36:26', 1),
(11, 11, 94, 'completed', 20, 1, '2026-03-18 22:54:08', NULL, NULL, '2026-03-18 23:12:18', 1),
(12, 12, 100, 'completed', 30, 1, '2026-03-18 23:16:34', NULL, NULL, '2026-03-18 23:24:39', 1),
(13, 13, 100, 'completed', 60, 1, '2026-03-19 00:17:09', NULL, NULL, '2026-03-19 00:38:26', 1),
(14, 14, 88, 'completed', 100, 1, '2026-03-20 00:03:10', NULL, NULL, '2026-03-20 00:11:43', 1),
(15, 15, 67, 'completed', 20, 1, '2026-03-21 12:38:59', NULL, NULL, '2026-03-21 13:02:43', 1),
(16, 16, 67, 'new', 0, 1, '2026-03-27 23:20:00', NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `work_order_history`
--

CREATE TABLE `work_order_history` (
  `id` int(11) NOT NULL,
  `work_order_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `action` varchar(255) NOT NULL COMMENT 'Добавил рулон, променил количество и т.н.',
  `details` text DEFAULT NULL COMMENT 'JSON със старо/ново',
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `work_order_history`
--

INSERT INTO `work_order_history` (`id`, `work_order_id`, `employee_id`, `action`, `details`, `created_at`) VALUES
(11, 5, 1, 'material_added', '{\"roll_code\":\"COATED-FE-207-030926\",\"material\":\"ПолугланцFE\",\"category\":\"Полугланц\",\"meters\":3750,\"width\":207}', '2026-03-16 21:25:07'),
(12, 6, 1, 'material_added', '{\"roll_code\":\"COATED-FE-207-030926\",\"material\":\"ПолугланцFE\",\"category\":\"Полугланц\",\"meters\":3750,\"width\":207}', '2026-03-16 22:24:33'),
(13, 7, 1, 'material_added', '{\"roll_code\":\"ECO-FE-183\",\"material\":\"Т. ЕКО FE\",\"category\":\"Термо Еко\",\"meters\":3050,\"width\":183}', '2026-03-18 20:40:35'),
(14, 8, 1, 'material_added', '{\"roll_code\":\"ECO-FE-183\",\"material\":\"Т. ЕКО FE\",\"category\":\"Термо Еко\",\"meters\":1375,\"width\":183}', '2026-03-18 21:35:47'),
(15, 11, 1, 'material_added', '{\"roll_code\":\"COATED-FE-207-030926\",\"material\":\"ПГ FE\",\"category\":\"Полугланц\",\"meters\":1480,\"width\":207}', '2026-03-18 22:55:58'),
(16, 11, 1, 'material_removed', '{\"roll_code\":\"COATED-FE-207-030926\",\"meters\":\"1480.00\",\"reason\":\"Премахнат от оператор\"}', '2026-03-18 22:56:36'),
(17, 11, 1, 'material_added', '{\"roll_code\":\"COATED-FE-207-030926\",\"material\":\"ПГ FE\",\"category\":\"Полугланц\",\"meters\":750,\"width\":207}', '2026-03-18 22:57:57'),
(18, 11, 1, 'material_removed', '{\"roll_code\":\"COATED-FE-207-030926\",\"meters\":\"750.00\",\"reason\":\"Премахнат от оператор\"}', '2026-03-18 22:59:00'),
(19, 11, 1, 'material_added', '{\"roll_code\":\"COATED-FE-207-030926\",\"material\":\"ПГ FE\",\"category\":\"Полугланц\",\"meters\":750,\"width\":207}', '2026-03-18 23:01:38'),
(20, 11, 1, 'material_removed', '{\"roll_code\":\"COATED-FE-207-030926\",\"meters\":\"750.00\",\"reason\":\"Премахнат от оператор\"}', '2026-03-18 23:02:06'),
(21, 11, 1, 'material_added', '{\"roll_code\":\"COATED-F-207\",\"material\":\"ПГ F\",\"category\":\"Полугланц\",\"meters\":750,\"width\":207}', '2026-03-18 23:07:19'),
(22, 11, 1, 'material_removed', '{\"roll_code\":\"COATED-F-207\",\"meters\":\"750.00\",\"reason\":\"Премахнат от оператор\"}', '2026-03-18 23:08:08'),
(23, 11, 1, 'material_added', '{\"roll_code\":\"COATED-F-207\",\"material\":\"ПГ F\",\"category\":\"Полугланц\",\"meters\":1500,\"width\":207}', '2026-03-18 23:09:10'),
(24, 11, 1, 'material_removed', '{\"roll_code\":\"COATED-F-207\",\"meters\":\"1500.00\",\"reason\":\"Премахнат от оператор\"}', '2026-03-18 23:11:21'),
(25, 11, 1, 'material_added', '{\"roll_code\":\"COATED-F-207\",\"material\":\"ПГ F\",\"category\":\"Полугланц\",\"meters\":1500,\"width\":207}', '2026-03-18 23:11:57'),
(26, 12, 1, 'material_added', '{\"roll_code\":\"ECO-FE-183\",\"material\":\"Т. ЕКО FE\",\"category\":\"Термо Еко\",\"meters\":460,\"width\":183}', '2026-03-18 23:20:08'),
(27, 13, 1, 'material_added', '{\"roll_code\":\"ECO-FE-183\",\"material\":\"Т. ЕКО FE\",\"category\":\"Термо Еко\",\"meters\":920,\"width\":183}', '2026-03-19 00:37:53'),
(28, 14, 1, 'material_added', '{\"roll_code\":\"ECO-FE-207\",\"material\":\"Т. ЕКО FE\",\"category\":\"Термо Еко\",\"meters\":3270,\"width\":207}', '2026-03-20 00:08:28'),
(29, 15, 1, 'material_added', '{\"roll_code\":\"COATED-FE-155-032026\",\"material\":\"ПГ FE\",\"category\":\"Полугланц\",\"meters\":2150,\"width\":155}', '2026-03-21 13:02:10');

-- --------------------------------------------------------

--
-- Table structure for table `work_order_materials`
--

CREATE TABLE `work_order_materials` (
  `id` int(11) NOT NULL,
  `work_order_id` int(11) NOT NULL,
  `roll_id` int(11) NOT NULL,
  `meters_used` decimal(10,2) NOT NULL COMMENT 'Използвани метри',
  `added_by` int(11) NOT NULL COMMENT 'Оператор който добави',
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `work_order_materials`
--

INSERT INTO `work_order_materials` (`id`, `work_order_id`, `roll_id`, `meters_used`, `added_by`, `created_at`) VALUES
(7, 5, 18, 3750.00, 1, '2026-03-16 21:25:07'),
(8, 6, 18, 3750.00, 1, '2026-03-16 22:24:33'),
(9, 7, 19, 3050.00, 1, '2026-03-18 20:40:35'),
(10, 8, 19, 1375.00, 1, '2026-03-18 21:35:47'),
(16, 11, 20, 1500.00, 1, '2026-03-18 23:11:57'),
(17, 12, 19, 460.00, 1, '2026-03-18 23:20:08'),
(18, 13, 19, 920.00, 1, '2026-03-19 00:37:53'),
(19, 14, 21, 3270.00, 1, '2026-03-20 00:08:28'),
(20, 15, 22, 2150.00, 1, '2026-03-21 13:02:10');

-- --------------------------------------------------------

--
-- Table structure for table `work_order_operators`
--

CREATE TABLE `work_order_operators` (
  `work_order_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `added_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `work_order_operators`
--

INSERT INTO `work_order_operators` (`work_order_id`, `employee_id`, `added_at`) VALUES
(5, 1, '2026-03-16 21:25:07'),
(6, 1, '2026-03-16 22:24:33'),
(7, 1, '2026-03-18 20:40:35'),
(8, 1, '2026-03-18 21:35:47'),
(11, 1, '2026-03-18 22:55:58'),
(12, 1, '2026-03-18 23:20:08'),
(13, 1, '2026-03-19 00:37:53'),
(14, 1, '2026-03-20 00:08:28'),
(15, 1, '2026-03-21 13:02:10');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `clients`
--
ALTER TABLE `clients`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_name` (`name`);

--
-- Indexes for table `client_prices`
--
ALTER TABLE `client_prices`
  ADD PRIMARY KEY (`id`),
  ADD KEY `template_id` (`template_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_client_template` (`client_id`,`template_id`),
  ADD KEY `idx_valid_dates` (`valid_from`,`valid_to`),
  ADD KEY `idx_current` (`valid_to`);

--
-- Indexes for table `cores`
--
ALTER TABLE `cores`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_diameter` (`diameter`);

--
-- Indexes for table `dies`
--
ALTER TABLE `dies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_size` (`width`,`height`),
  ADD KEY `idx_shaft` (`shaft_number`);

--
-- Indexes for table `employees`
--
ALTER TABLE `employees`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `idx_pin` (`pin`);

--
-- Indexes for table `labels`
--
ALTER TABLE `labels`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_work_order` (`work_order_id`),
  ADD KEY `idx_stock` (`stock_rolls`),
  ADD KEY `material_category_id` (`material_category_id`),
  ADD KEY `die_id` (`die_id`),
  ADD KEY `idx_template` (`template_id`),
  ADD KEY `idx_material` (`material_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_production_date` (`production_date`);

--
-- Indexes for table `label_templates`
--
ALTER TABLE `label_templates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_client` (`client_id`),
  ADD KEY `idx_category` (`material_category_id`),
  ADD KEY `idx_name` (`name`),
  ADD KEY `die_id` (`die_id`);

--
-- Indexes for table `material_categories`
--
ALTER TABLE `material_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_name` (`name`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_client` (`client_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_deadline` (`deadline`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `label_template_id` (`label_template_id`),
  ADD KEY `material_category_id` (`material_category_id`),
  ADD KEY `die_id` (`die_id`);

--
-- Indexes for table `order_files`
--
ALTER TABLE `order_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_order` (`order_id`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_name` (`name`);

--
-- Indexes for table `raw_materials`
--
ALTER TABLE `raw_materials`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_code` (`code`),
  ADD KEY `idx_category` (`category_id`),
  ADD KEY `idx_name` (`name`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_order` (`order_id`),
  ADD KEY `idx_roll` (`roll_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `ribbons`
--
ALTER TABLE `ribbons`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_code` (`code`),
  ADD KEY `idx_type` (`ribbon_type_id`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `ribbon_categories`
--
ALTER TABLE `ribbon_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_name` (`name`);

--
-- Indexes for table `ribbon_types`
--
ALTER TABLE `ribbon_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_code` (`code`),
  ADD KEY `idx_category` (`category_id`);

--
-- Indexes for table `rolls`
--
ALTER TABLE `rolls`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_code` (`code`),
  ADD KEY `idx_material` (`material_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_parent` (`parent_id`);

--
-- Indexes for table `sales`
--
ALTER TABLE `sales`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sale_number` (`sale_number`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_client` (`client_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_sale_number` (`sale_number`);

--
-- Indexes for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ribbon_id` (`ribbon_id`),
  ADD KEY `idx_sale` (`sale_id`),
  ADD KEY `idx_type` (`item_type`);

--
-- Indexes for table `sale_item_batches`
--
ALTER TABLE `sale_item_batches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `label_id` (`label_id`),
  ADD KEY `idx_sale_item` (`sale_item_id`);

--
-- Indexes for table `sale_item_details`
--
ALTER TABLE `sale_item_details`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ribbon_id` (`ribbon_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `roll_id` (`roll_id`),
  ADD KEY `template_id` (`template_id`),
  ADD KEY `idx_sale_item` (`sale_item_id`);

--
-- Indexes for table `stock_thresholds`
--
ALTER TABLE `stock_thresholds`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_type` (`item_type`),
  ADD KEY `idx_category` (`material_category_id`),
  ADD KEY `label_template_id` (`label_template_id`);

--
-- Indexes for table `work_orders`
--
ALTER TABLE `work_orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_order` (`order_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `completed_by` (`completed_by`);

--
-- Indexes for table `work_order_history`
--
ALTER TABLE `work_order_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_work_order` (`work_order_id`),
  ADD KEY `idx_employee` (`employee_id`);

--
-- Indexes for table `work_order_materials`
--
ALTER TABLE `work_order_materials`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_work_order` (`work_order_id`),
  ADD KEY `idx_roll` (`roll_id`),
  ADD KEY `added_by` (`added_by`);

--
-- Indexes for table `work_order_operators`
--
ALTER TABLE `work_order_operators`
  ADD PRIMARY KEY (`work_order_id`,`employee_id`),
  ADD KEY `employee_id` (`employee_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `clients`
--
ALTER TABLE `clients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `client_prices`
--
ALTER TABLE `client_prices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `cores`
--
ALTER TABLE `cores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `dies`
--
ALTER TABLE `dies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `employees`
--
ALTER TABLE `employees`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `labels`
--
ALTER TABLE `labels`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `label_templates`
--
ALTER TABLE `label_templates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `material_categories`
--
ALTER TABLE `material_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `order_files`
--
ALTER TABLE `order_files`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `raw_materials`
--
ALTER TABLE `raw_materials`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `ribbons`
--
ALTER TABLE `ribbons`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `ribbon_categories`
--
ALTER TABLE `ribbon_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `ribbon_types`
--
ALTER TABLE `ribbon_types`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `rolls`
--
ALTER TABLE `rolls`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `sales`
--
ALTER TABLE `sales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `sale_items`
--
ALTER TABLE `sale_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `sale_item_batches`
--
ALTER TABLE `sale_item_batches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `sale_item_details`
--
ALTER TABLE `sale_item_details`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `stock_thresholds`
--
ALTER TABLE `stock_thresholds`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_orders`
--
ALTER TABLE `work_orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `work_order_history`
--
ALTER TABLE `work_order_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `work_order_materials`
--
ALTER TABLE `work_order_materials`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `client_prices`
--
ALTER TABLE `client_prices`
  ADD CONSTRAINT `client_prices_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `client_prices_ibfk_2` FOREIGN KEY (`template_id`) REFERENCES `label_templates` (`id`),
  ADD CONSTRAINT `client_prices_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `employees` (`id`);

--
-- Constraints for table `labels`
--
ALTER TABLE `labels`
  ADD CONSTRAINT `fk_labels_material` FOREIGN KEY (`material_id`) REFERENCES `raw_materials` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_labels_template` FOREIGN KEY (`template_id`) REFERENCES `label_templates` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `labels_ibfk_1` FOREIGN KEY (`work_order_id`) REFERENCES `work_orders` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `labels_ibfk_2` FOREIGN KEY (`material_category_id`) REFERENCES `material_categories` (`id`),
  ADD CONSTRAINT `labels_ibfk_3` FOREIGN KEY (`die_id`) REFERENCES `dies` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `label_templates`
--
ALTER TABLE `label_templates`
  ADD CONSTRAINT `label_templates_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`),
  ADD CONSTRAINT `label_templates_ibfk_2` FOREIGN KEY (`material_category_id`) REFERENCES `material_categories` (`id`),
  ADD CONSTRAINT `label_templates_ibfk_3` FOREIGN KEY (`die_id`) REFERENCES `dies` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`),
  ADD CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`),
  ADD CONSTRAINT `orders_ibfk_3` FOREIGN KEY (`label_template_id`) REFERENCES `label_templates` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `orders_ibfk_4` FOREIGN KEY (`material_category_id`) REFERENCES `material_categories` (`id`),
  ADD CONSTRAINT `orders_ibfk_5` FOREIGN KEY (`die_id`) REFERENCES `dies` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `order_files`
--
ALTER TABLE `order_files`
  ADD CONSTRAINT `order_files_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `raw_materials`
--
ALTER TABLE `raw_materials`
  ADD CONSTRAINT `raw_materials_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `material_categories` (`id`);

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`roll_id`) REFERENCES `rolls` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `reservations_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `employees` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `ribbons`
--
ALTER TABLE `ribbons`
  ADD CONSTRAINT `ribbons_ibfk_1` FOREIGN KEY (`ribbon_type_id`) REFERENCES `ribbon_types` (`id`);

--
-- Constraints for table `ribbon_types`
--
ALTER TABLE `ribbon_types`
  ADD CONSTRAINT `ribbon_types_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `ribbon_categories` (`id`);

--
-- Constraints for table `rolls`
--
ALTER TABLE `rolls`
  ADD CONSTRAINT `rolls_ibfk_1` FOREIGN KEY (`material_id`) REFERENCES `raw_materials` (`id`),
  ADD CONSTRAINT `rolls_ibfk_2` FOREIGN KEY (`parent_id`) REFERENCES `rolls` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `sales`
--
ALTER TABLE `sales`
  ADD CONSTRAINT `sales_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`),
  ADD CONSTRAINT `sales_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `employees` (`id`);

--
-- Constraints for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD CONSTRAINT `sale_items_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `sale_items_ibfk_2` FOREIGN KEY (`ribbon_id`) REFERENCES `ribbons` (`id`);

--
-- Constraints for table `sale_item_batches`
--
ALTER TABLE `sale_item_batches`
  ADD CONSTRAINT `sale_item_batches_ibfk_1` FOREIGN KEY (`sale_item_id`) REFERENCES `sale_items` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `sale_item_batches_ibfk_2` FOREIGN KEY (`label_id`) REFERENCES `labels` (`id`);

--
-- Constraints for table `sale_item_details`
--
ALTER TABLE `sale_item_details`
  ADD CONSTRAINT `sale_item_details_ibfk_1` FOREIGN KEY (`sale_item_id`) REFERENCES `sale_items` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `sale_item_details_ibfk_2` FOREIGN KEY (`ribbon_id`) REFERENCES `ribbons` (`id`),
  ADD CONSTRAINT `sale_item_details_ibfk_3` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  ADD CONSTRAINT `sale_item_details_ibfk_4` FOREIGN KEY (`roll_id`) REFERENCES `rolls` (`id`),
  ADD CONSTRAINT `sale_item_details_ibfk_5` FOREIGN KEY (`template_id`) REFERENCES `label_templates` (`id`);

--
-- Constraints for table `stock_thresholds`
--
ALTER TABLE `stock_thresholds`
  ADD CONSTRAINT `stock_thresholds_ibfk_1` FOREIGN KEY (`material_category_id`) REFERENCES `material_categories` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `stock_thresholds_ibfk_2` FOREIGN KEY (`label_template_id`) REFERENCES `label_templates` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `work_orders`
--
ALTER TABLE `work_orders`
  ADD CONSTRAINT `work_orders_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `work_orders_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `employees` (`id`),
  ADD CONSTRAINT `work_orders_ibfk_3` FOREIGN KEY (`completed_by`) REFERENCES `employees` (`id`);

--
-- Constraints for table `work_order_history`
--
ALTER TABLE `work_order_history`
  ADD CONSTRAINT `work_order_history_ibfk_1` FOREIGN KEY (`work_order_id`) REFERENCES `work_orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `work_order_history_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`);

--
-- Constraints for table `work_order_materials`
--
ALTER TABLE `work_order_materials`
  ADD CONSTRAINT `work_order_materials_ibfk_1` FOREIGN KEY (`work_order_id`) REFERENCES `work_orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `work_order_materials_ibfk_2` FOREIGN KEY (`roll_id`) REFERENCES `rolls` (`id`),
  ADD CONSTRAINT `work_order_materials_ibfk_3` FOREIGN KEY (`added_by`) REFERENCES `employees` (`id`);

--
-- Constraints for table `work_order_operators`
--
ALTER TABLE `work_order_operators`
  ADD CONSTRAINT `work_order_operators_ibfk_1` FOREIGN KEY (`work_order_id`) REFERENCES `work_orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `work_order_operators_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
