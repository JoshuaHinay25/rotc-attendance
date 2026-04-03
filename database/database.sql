-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 03, 2026 at 11:43 AM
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
-- Database: `rotc_attendance1`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `role` enum('admin') DEFAULT 'admin',
  `account_status` enum('pending','approved','denied') DEFAULT 'pending',
  `status_reason` text DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `username`, `email`, `password`, `full_name`, `profile_picture`, `role`, `account_status`, `status_reason`, `profile_image`, `last_login`, `created_at`, `updated_at`) VALUES
(34, 'Sotil', 'HUHUHUJI@gmail.com', '$2y$10$MY19XfBC7V4etJfCuTfphe/Haxu21Me/FO0OlElHO3.fI/RDALyju', 'HCFTH,L', 'uploads/profile_images/admin_69ce198f423b1_1775114639.jpeg', 'admin', 'approved', '', NULL, '2026-04-03 12:10:18', '2026-03-05 20:15:42', '2026-04-03 04:12:21'),
(38, 'Luspoc', 'luspoc@gmail.com', '$2y$10$aqba/Q2ajdr/GthbEZ9ah.FzJRISQahRB/SsmWrW88e.XQQGfeX5K', 'Luspoc Glenn', NULL, 'admin', 'approved', '', NULL, '2026-03-06 04:15:54', '2026-03-25 06:36:02', '2026-03-31 18:27:42'),
(39, 'Hinay', 'joshua@gmail.com', '$2y$10$S5ZKotABIzCkuyilGbA3KOqEAhXlQr3Jb4Pk9CHH/DlLu27GaeWDi', 'Joshua Hinay', NULL, 'admin', 'approved', '', NULL, '2026-02-02 10:29:20', '2026-03-25 06:36:02', '2026-03-31 18:28:13'),
(43, 'ecec', 'joshua.hinayw@bisu.edu.ph', '$2y$10$clrD5E2B.ky2mEvs5TJuSuVZYcMbqRZbNmEV0We7bMBi.sI7epeOO', 'eceece', NULL, 'admin', 'pending', 'Restored from archive - requires re-approval', NULL, NULL, '2026-03-25 06:36:02', '2026-03-25 06:36:02'),
(46, 'wswdw', 'hinayjoshua2004@gmail.com', '$2y$10$Q8hNcbHnAq/kD3Vh.wFmbOLO.hfZQy/UkrxDVt41tDeiQsaZGwRLG', 'sxmsx', NULL, 'admin', 'approved', '', NULL, NULL, '2026-04-01 09:21:50', '2026-04-02 07:08:19'),
(47, 'Luspocs', 'luspocs@gmail.com', '$2y$10$PhmauGj84fz51znVkJv5Jul0EX7ONg8nihJ/lRThoawkHWyOMFG6C', 'Sotil Hinay', NULL, 'admin', 'pending', 'Restored from archive - requires re-approval', NULL, NULL, '2026-04-02 09:31:17', '2026-04-02 09:31:17'),
(48, 'dffdfdbdfb', 'sfdfewf@gmail.com', '$2y$10$DKnvpYt8viG61wL23nxM8u7G25f5RYJamtNUT9ulaxktP1tnk0F1W', 'fdbdfbdfb', NULL, 'admin', 'pending', 'Restored from archive - requires re-approval', NULL, NULL, '2026-04-02 11:50:15', '2026-04-02 11:50:15'),
(49, 'admin', 'admin@rotc.system', 'Hinay123', 'Super Admin', NULL, 'admin', 'pending', 'Restored from archive - requires re-approval', NULL, NULL, '2026-04-02 11:50:15', '2026-04-02 11:50:15');

-- --------------------------------------------------------

--
-- Table structure for table `admin_activity_logs`
--

CREATE TABLE `admin_activity_logs` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin_activity_logs`
--

INSERT INTO `admin_activity_logs` (`id`, `admin_id`, `action`, `details`, `ip_address`, `user_agent`, `created_at`) VALUES
(1, 2, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 02:29:20'),
(2, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 02:31:59'),
(3, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 02:34:17'),
(4, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 02:35:59'),
(5, 18, 'cadet_deleted', 'Deleted cadet: dede (ID: 31)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 02:37:14'),
(6, 18, 'cadet_deleted', 'Deleted cadet: dede (ID: 35)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 02:37:39'),
(7, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 03:00:34'),
(8, 18, 'mp_deleted', 'Deleted MP: mike.johnson03 (ID: 56)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 03:06:27'),
(9, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 09:33:20'),
(10, 18, 'mp_deleted', 'Deleted MP: amanda.taylor10 (ID: 63)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 09:41:44'),
(11, 18, 'cadet_deleted', 'Deleted cadet: maria.reyes (ID: 2)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 09:41:53'),
(12, 18, 'admin_deleted', 'Deleted admin: Luspocs (ID: 19)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:00:01'),
(13, 18, 'admin_deleted', 'Deleted admin: fbgbgb (ID: 17)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:02:40'),
(14, 18, 'admin_deleted', 'Deleted admin: wswdw (ID: 1)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:02:48'),
(15, 18, 'admin_deleted', 'Deleted admin: Hinay (ID: 2)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:03:04'),
(16, 18, 'admin_deleted', 'Deleted admin: admin (ID: 11)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:03:09'),
(17, 18, 'cadet_deleted', 'Deleted cadet: x c  dsdde (ID: 34)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:30:39'),
(18, 18, 'mp_deleted', 'Deleted MP: emily.davis06 (ID: 59)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:30:43'),
(19, 18, 'admin_deleted', 'Deleted admin: wswdw (ID: 1)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:30:49'),
(20, 18, 'admin_permanently_deleted', 'Permanently deleted admin: wswdw', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:37:05'),
(21, 18, 'admin_restored', 'Restored admin: admin (pending approval)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:37:12'),
(22, 18, 'admin_restored', 'Restored admin: fbgbgb (pending approval)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:37:19'),
(23, 18, 'admin_restored', 'Restored admin: Luspocs (pending approval)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:37:19'),
(24, 18, 'cadet_restored', 'Restored cadet: x c  dsdde', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 10:39:01'),
(25, 18, 'mp_deleted', 'Deleted MP: lisa.wilson08 (ID: 61)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 11:20:31'),
(26, 18, 'cadet_deleted', 'Deleted cadet: x c  dsdde (ID: 37)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 11:20:42'),
(27, 18, 'cadet_restored', 'Restored cadet: x c  dsdde', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 11:20:49'),
(28, 18, 'admin_deleted', 'Deleted admin: fbgbgb (ID: 21)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 12:02:05'),
(29, 18, 'mp_deleted', 'Deleted MP: john.doe01 (ID: 54)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 12:02:12'),
(30, 18, 'cadet_deleted', 'Deleted cadet: maria.reyes (ID: 36)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 12:02:16'),
(31, 18, 'cadet_deleted', 'Deleted cadet: x c  dsdde (ID: 38)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 13:05:12'),
(32, 18, 'mp_deleted', 'Deleted MP: robert.moore09 (ID: 62)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 13:05:20'),
(33, 18, 'admin_deleted', 'Deleted admin: admin (ID: 20)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 13:05:30'),
(34, 18, 'admin_restored', 'Restored admin: admin (pending approval)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 13:05:40'),
(35, 18, 'admin_restored', 'Restored admin: fbgbgb (pending approval)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 13:05:46'),
(36, 18, 'cadet_restored', 'Restored cadet: x c  dsdde', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 13:06:01'),
(37, 18, 'cadet_restored', 'Restored cadet: maria.reyes', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 13:06:04'),
(38, 18, 'mp_restored', 'Restored MP: robert.moore09', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 14:56:12'),
(39, 18, 'cadet_deleted', 'Deleted cadet: maria.reyes (ID: 40)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 14:57:08'),
(40, 18, 'mp_deleted', 'Deleted MP: robert.moore09 (ID: 64)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 14:57:15'),
(41, 18, 'mp_deleted', 'Deleted MP: alex.brown05 (ID: 58)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 14:57:20'),
(42, 18, 'cadet_deleted', 'Deleted cadet: cdcd (ID: 12)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 14:57:25'),
(43, 18, 'cadet_deleted', 'Deleted cadet: x c  dsdde (ID: 39)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:05:59'),
(44, 18, 'mp_deleted', 'Deleted MP: jane.smith02 (ID: 55)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:07'),
(45, 18, 'mp_restored', 'Restored MP: jane.smith02', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:21'),
(46, 18, 'cadet_restored', 'Restored cadet: x c  dsdde', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:21'),
(47, 18, 'cadet_restored', 'Restored cadet: cdcd', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:21'),
(48, 18, 'mp_restored', 'Restored MP: alex.brown05', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:21'),
(49, 18, 'mp_restored', 'Restored MP: robert.moore09', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:21'),
(50, 18, 'cadet_restored', 'Restored cadet: maria.reyes', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:21'),
(51, 18, 'mp_restored', 'Restored MP: john.doe01', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:21'),
(52, 18, 'mp_restored', 'Restored MP: lisa.wilson08', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:21'),
(53, 18, 'mp_restored', 'Restored MP: emily.davis06', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:21'),
(54, 18, 'mp_restored', 'Restored MP: amanda.taylor10', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:06:21'),
(55, 18, 'cadet_deleted', 'Deleted cadet: x c  dsdde (ID: 41)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:17:01'),
(56, 18, 'mp_deleted', 'Deleted MP: robert.moore09 (ID: 67)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:17:12'),
(57, 18, 'mp_restored', 'Restored MP: robert.moore09', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:17:32'),
(58, 18, 'cadet_restored', 'Restored cadet: x c  dsdde', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:17:32'),
(59, 18, 'admin_deleted', 'Archived admin: fbgbgb (ID: 24)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:41:58'),
(60, 18, 'admin_restored', 'Restored admin: fbgbgb (ID: 24)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:42:06'),
(61, 18, 'admin_permanently_deleted', 'Permanently deleted admin: Hinay', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:42:13'),
(62, 18, 'admin_permanently_deleted', 'Permanently deleted admin: wswdw', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:42:13'),
(63, 18, 'admin_deleted', 'Archived admin: fbgbgb (ID: 25)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:42:21'),
(64, 18, 'admin_restored', 'Restored admin: fbgbgb (ID: 25)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:42:29'),
(65, 18, 'mp_deleted', 'Deleted MP: robert.moore09 (ID: 72)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:42:45'),
(66, 18, 'cadet_deleted', 'Deleted cadet: x c  dsdde (ID: 44)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:42:54'),
(67, 18, 'mp_deleted', 'Deleted MP: emily.davis06 (ID: 70)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:43:04'),
(70, 18, 'admin_deleted', 'Archived admin: Luspocs (ID: 22)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:43:43'),
(71, 18, 'admin_restored', 'Restored admin: Luspocs (ID: 22)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:43:50'),
(72, 18, 'mp_restored', 'Restored MP: emily.davis06', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:43:50'),
(73, 18, 'cadet_restored', 'Restored cadet: x c  dsdde', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:43:50'),
(74, 18, 'mp_restored', 'Restored MP: robert.moore09', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 15:43:50'),
(75, 18, 'cadet_deleted', 'Archived cadet: x c  dsdde (ID: 45)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 16:27:38'),
(76, 18, 'cadet_restored', 'Restored cadet: x c  dsdde - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 16:27:50'),
(77, 18, 'mp_deleted', 'Archived MP: emily.davis06 (ID: 73)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 16:28:38'),
(78, 18, 'admin_deleted', 'Archived admin: Luspocs (ID: 27)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 16:28:46'),
(79, 18, 'admin_restored', 'Restored admin: Luspocs (ID: 27) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 16:28:58'),
(80, 18, 'mp_restored', 'Restored MP: emily.davis06 - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 16:28:58'),
(81, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 16:30:52'),
(82, 18, 'cadet_deleted', 'Archived cadet: x c  dsdde (ID: 46)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 16:46:42'),
(83, 18, 'cadet_restored', 'Restored cadet: x c  dsdde - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 16:47:18'),
(84, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 17:51:11'),
(85, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 18:21:28'),
(86, 18, 'cadet_deleted', 'Archived cadet: x c  dsdde (ID: 47)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 18:27:51'),
(87, 18, 'mp_deleted', 'Archived MP: emily.davis06 (ID: 75)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 18:27:56'),
(88, 18, 'admin_deleted', 'Archived admin: Luspocs (ID: 28)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 18:28:01'),
(89, 18, 'admin_restored', 'Restored admin: Luspocs (ID: 28) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 18:28:10'),
(90, 18, 'mp_restored', 'Restored MP: emily.davis06 - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 18:28:10'),
(91, 18, 'cadet_restored', 'Restored cadet: x c  dsdde - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-02 18:28:10'),
(92, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-03 00:19:02'),
(93, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-03 01:13:59'),
(94, 18, 'mp_deleted', 'Archived MP: fvfvfvfv (ID: 77)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-03 01:38:48'),
(95, 18, 'mp_permanently_deleted', 'Permanently deleted MP: fvfvfvfv', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-03 01:38:56'),
(96, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 00:21:24'),
(97, 18, 'cadet_deleted', 'Archived cadet: x c  dsdde (ID: 48)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 00:21:49'),
(98, 18, 'mp_deleted', 'Archived MP: emily.davis06 (ID: 76)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 00:21:57'),
(99, 18, 'admin_deleted', 'Archived admin: Luspocs (ID: 29)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 00:22:05'),
(100, 18, 'admin_restored', 'Restored admin: Luspocs (ID: 29) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 00:22:28'),
(101, 18, 'mp_restored', 'Restored MP: emily.davis06 - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 00:22:28'),
(102, 18, 'cadet_restored', 'Restored cadet: x c  dsdde - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 00:22:28'),
(103, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 04:41:40'),
(104, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 06:36:43'),
(105, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 07:11:38'),
(106, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 08:22:20'),
(107, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 08:52:38'),
(108, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 11:18:40'),
(109, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 11:40:04'),
(110, 18, 'event_created', 'Event: dcdc', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 11:40:40'),
(111, 18, 'event_deleted', 'Event ID: 1', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 11:51:11'),
(112, 18, 'event_created', 'Event: dcdsvd', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 11:52:07'),
(113, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 12:11:41'),
(114, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 12:59:35'),
(115, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 13:32:38'),
(116, 18, 'event_deleted', 'Event ID: 2', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 13:56:35'),
(117, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 14:02:58'),
(118, 18, 'event_created', 'Event: sxsx', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 14:31:04'),
(119, 18, 'qr_regenerated', 'Event ID: 3', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 14:31:15'),
(120, 18, 'qr_regenerated', 'Event ID: 3', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 14:31:20'),
(121, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 14:45:22'),
(122, 18, 'event_deleted', 'Event ID: 3', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 14:45:34'),
(123, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 15:57:15'),
(124, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-06 23:33:52'),
(125, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-07 00:12:59'),
(126, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-07 00:43:59'),
(127, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-07 02:03:14'),
(128, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-07 03:04:57'),
(129, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-07 04:51:42'),
(130, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-07 06:09:30'),
(131, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-07 21:22:17'),
(132, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 00:08:50'),
(133, 18, 'mp_deleted', 'Archived MP: emily.davis06 (ID: 78)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 00:10:40'),
(134, 18, 'mp_restored', 'Restored MP: emily.davis06 - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 00:10:47'),
(135, 18, 'mp_deleted', 'Archived MP: emily.davis06 (ID: 79)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 01:09:21'),
(136, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 01:32:22'),
(137, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 02:15:09'),
(138, 18, 'cadet_deleted', 'Archived cadet: x c  dsdde (ID: 49)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 02:15:18'),
(139, 18, 'cadet_restored', 'Restored cadet: x c  dsdde - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 02:15:28'),
(140, 18, 'mp_restored', 'Restored MP: emily.davis06 - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 02:15:28'),
(141, 18, 'mp_deleted', 'Archived MP: emily.davis06 (ID: 81)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 04:15:07'),
(142, 18, 'mp_deleted', 'Archived MP: efrfr (ID: 80)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 04:30:42'),
(143, 18, 'mp_deleted', 'Archived MP: amanda.taylor10 (ID: 71)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 04:30:46'),
(144, 18, 'admin_deleted', 'Archived admin: Luspocs (ID: 30)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 04:56:43'),
(145, 18, 'admin_restored', 'Restored admin: Luspocs (ID: 30) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 04:57:07'),
(146, 18, 'mp_restored', 'Restored MP: amanda.taylor10 - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 04:57:07'),
(147, 18, 'mp_restored', 'Restored MP: efrfr - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 04:57:07'),
(148, 18, 'mp_restored', 'Restored MP: emily.davis06 - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 04:57:07'),
(149, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 05:40:09'),
(150, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 07:06:16'),
(151, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 08:15:56'),
(152, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 08:47:24'),
(153, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 10:15:03'),
(154, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 10:45:16'),
(155, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 11:19:19'),
(156, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 11:50:50'),
(157, 18, 'cadet_deleted', 'Archived cadet: x c  dsdde (ID: 50)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 11:55:47'),
(158, 18, 'cadet_restored', 'Restored cadet: x c  dsdde - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-08 11:56:11'),
(159, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-11 03:41:11'),
(160, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-11 05:04:38'),
(161, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-11 05:19:32'),
(162, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-11 05:29:27'),
(163, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-11 10:49:30'),
(164, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-12 06:35:54'),
(165, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-12 07:11:17'),
(166, 18, 'admin_deleted', 'Archived admin: ecec (ID: 32)', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-12 07:17:44'),
(167, 18, 'admin_restored', 'Restored admin: ecec (ID: 32) - Status: pending', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-12 07:17:55'),
(168, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-12 11:56:11'),
(169, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-12 13:15:45'),
(170, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-12 14:32:32'),
(171, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-14 06:23:41'),
(172, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-14 15:26:05'),
(173, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36 Edg/144.0.0.0', '2026-02-14 21:25:46'),
(174, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-16 12:54:24'),
(175, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-16 23:33:06'),
(176, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-17 07:23:02'),
(177, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-17 08:38:21'),
(178, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-17 08:40:11'),
(179, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-17 09:34:13'),
(180, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-17 10:51:27'),
(181, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-17 12:46:24'),
(182, 18, 'login', 'User logged in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-18 04:03:10'),
(183, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-25 22:22:00'),
(184, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-26 10:54:55'),
(185, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-26 11:47:35'),
(186, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-26 12:22:48'),
(187, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-27 10:40:54'),
(188, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-02-27 17:36:30'),
(189, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-01 00:28:18'),
(190, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-01 02:09:37'),
(191, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-01 18:07:39'),
(192, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-02 02:40:50'),
(193, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-02 02:44:46'),
(194, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-02 09:33:19'),
(195, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-02 11:11:00'),
(196, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-02 14:52:31'),
(197, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-02 21:49:42'),
(198, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-03 14:01:13'),
(199, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-03 18:28:38'),
(200, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-04 01:08:44'),
(201, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-04 03:12:39'),
(202, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-04 08:35:48'),
(203, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-04 09:36:16'),
(204, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-04 19:08:28'),
(205, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-04 19:48:34'),
(206, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-04 20:24:15'),
(207, 18, 'login', 'User logged in', '192.168.1.34', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Mobile Safari/537.36', '2026-03-04 22:03:31'),
(208, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-05 12:24:17'),
(209, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-05 12:25:33'),
(210, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-05 14:08:16'),
(211, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-05 14:13:44'),
(212, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-05 14:25:12'),
(213, 18, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-05 20:15:54'),
(214, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-05 20:16:32'),
(215, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-05 21:02:18'),
(216, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 05:44:15'),
(217, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 12:49:02'),
(218, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 13:27:47'),
(219, 35, 'admin_registered', 'New admin registered: dffdfdbdfb (ID: 35)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 14:27:22'),
(220, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 14:27:50'),
(221, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 14:33:44'),
(222, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 14:44:06'),
(223, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 14:52:56'),
(224, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 16:25:36'),
(225, 34, 'logout', 'User logged out', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 16:27:23'),
(226, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 16:27:37'),
(227, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-06 17:15:30'),
(228, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 00:37:18'),
(229, 34, 'cadet_deleted', 'Archived cadet: jsejejjs (ID: 64)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 02:01:49'),
(230, 34, 'admin_deleted', 'Archived admin: dffdfdbdfb (ID: 35)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 02:12:44'),
(231, 34, 'admin_restored', 'Restored admin: dffdfdbdfb (ID: 35) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 02:22:03'),
(232, 34, 'cadet_restored', 'Restored cadet: jsejejjs - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 02:22:03'),
(233, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 02:22:19'),
(234, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 03:10:38'),
(235, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 03:40:58'),
(236, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 04:25:01'),
(237, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 06:39:08'),
(238, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 07:11:03'),
(239, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 07:46:01'),
(240, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 08:20:42'),
(241, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 08:51:43');
INSERT INTO `admin_activity_logs` (`id`, `admin_id`, `action`, `details`, `ip_address`, `user_agent`, `created_at`) VALUES
(242, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 09:38:06'),
(243, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 10:22:29'),
(244, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 14:21:59'),
(245, 34, 'settings_updated', 'Updated admin preferences for notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 14:49:20'),
(246, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 15:43:48'),
(247, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 18:45:58'),
(248, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 23:33:19'),
(249, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-07 23:34:21'),
(250, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-08 00:34:30'),
(251, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-08 06:31:16'),
(252, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-08 11:24:47'),
(253, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-08 23:11:22'),
(254, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-09 04:42:07'),
(255, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-09 05:38:22'),
(256, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-09 10:23:49'),
(257, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-10 05:04:51'),
(258, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-10 13:08:34'),
(259, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-11 08:30:44'),
(260, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-11 11:52:01'),
(261, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-11 22:23:43'),
(262, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-12 07:41:40'),
(263, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-12 13:02:17'),
(264, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-13 01:35:18'),
(265, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-13 09:57:50'),
(266, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-14 00:42:41'),
(268, 34, 'admin_deleted', 'Archived admin: fbgbgb (ID: 26)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-14 00:43:28'),
(269, 34, 'logout', 'User logged out', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-14 03:43:03'),
(270, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-14 04:25:47'),
(271, 34, 'logout', 'User logged out', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-14 05:47:17'),
(272, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36', '2026-03-14 10:58:30'),
(273, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-14 13:54:25'),
(274, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-15 00:36:53'),
(275, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-15 03:30:17'),
(276, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-15 03:31:11'),
(277, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-15 03:42:10'),
(278, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-15 03:42:38'),
(279, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-15 03:43:01'),
(280, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-15 03:43:07'),
(281, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-15 03:43:34'),
(282, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-15 03:43:39'),
(283, 34, 'settings_updated', 'Updated admin preferences for appearance, notifications, workspace defaults, and session timeout.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 Edg/145.0.0.0', '2026-03-15 03:44:12'),
(284, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-17 15:17:47'),
(285, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-18 10:19:05'),
(286, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-19 00:31:43'),
(287, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-19 05:22:28'),
(288, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-19 11:08:19'),
(291, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-19 16:30:03'),
(292, 34, 'admin_restored', 'Restored admin: fbgbgb (ID: 26) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-19 16:39:03'),
(293, 34, 'cadet_deleted', 'Archived cadet: jshgss (ID: 67)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-19 16:39:33'),
(294, 34, 'cadet_permanently_deleted', 'Permanently deleted cadet: jshgss', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-19 17:24:14'),
(295, 34, 'cadet_deleted', 'Archived cadet: jsejejjs (ID: 65)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-19 17:24:29'),
(296, 34, 'cadet_restored', 'Restored cadet: jsejejjs - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-19 17:24:42'),
(297, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-19 23:44:20'),
(298, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-20 11:40:28'),
(299, 34, 'logout', 'User logged out', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-20 15:16:53'),
(300, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-20 15:35:13'),
(301, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-20 23:08:18'),
(302, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-21 00:39:32'),
(303, 34, 'cadet_deleted', 'Archived cadet: hsjsus (ID: 58)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-21 06:26:22'),
(304, 34, 'cadet_deleted', 'Archived cadet: john.santos (ID: 22)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-21 07:13:20'),
(305, 34, 'cadet_deleted', 'Archived cadet: carlos.delacruz (ID: 26)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-21 07:13:27'),
(306, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-21 08:27:27'),
(307, 34, 'cadet_restored', 'Restored cadet: carlos.delacruz - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-21 09:08:14'),
(308, 34, 'cadet_restored', 'Restored cadet: john.santos - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-21 09:08:14'),
(309, 34, 'cadet_restored', 'Restored cadet: hsjsus - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-21 09:08:14'),
(311, 34, 'admin_deleted', 'Archived admin: dffdfdbdfb (ID: 36)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-21 09:48:01'),
(312, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-21 23:37:15'),
(313, 34, 'logout', 'User logged out', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-22 03:34:57'),
(314, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-22 03:34:59'),
(315, 34, 'profile_updated', 'Updated account profile details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-22 04:07:03'),
(316, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-22 10:28:24'),
(317, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-23 11:48:13'),
(318, 34, 'logout', 'User logged out', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-23 13:13:25'),
(319, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 01:29:56'),
(326, 34, 'admin_deleted', 'Archived admin: fbgbgb (ID: 37)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 01:52:47'),
(327, 34, 'admin_deleted', 'Archived admin: ecec (ID: 33)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 01:52:53'),
(328, 34, 'admin_deleted', 'Archived admin: Luspocs (ID: 31)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 01:52:59'),
(329, 34, 'admin_deleted', 'Archived admin: admin (ID: 23)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 01:53:02'),
(331, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:23:47'),
(332, 34, 'admin_deleted', 'Archived admin: wswdw (ID: 1) and reassigned dependent records to admin ID 34', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:34:00'),
(333, 34, 'admin_deleted', 'Archived admin: Hinay (ID: 2) and reassigned dependent records to admin ID 34', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:34:08'),
(334, 34, 'admin_deleted', 'Archived admin: Luspoc (ID: 18) and reassigned dependent records to admin ID 34', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:34:12'),
(335, 34, 'cadet_deleted', 'Archived cadet: maria.reyes (ID: 43)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:34:33'),
(336, 34, 'cadet_deleted', 'Archived cadet: cdcd (ID: 42)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:34:37'),
(337, 34, 'cadet_deleted', 'Archived cadet: x c  dsdde (ID: 51)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:34:42'),
(338, 34, 'cadet_deleted', 'Archived cadet: hinay (ID: 52)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:34:45'),
(339, 34, 'cadet_deleted', 'Archived cadet: hajjaha (ID: 53)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:34:50'),
(340, 34, 'cadet_deleted', 'Archived cadet: whahah (ID: 54)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:34:53'),
(341, 34, 'cadet_deleted', 'Archived cadet: matt (ID: 55)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:34:59'),
(342, 34, 'cadet_deleted', 'Archived cadet: jwhwu (ID: 56)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:03'),
(343, 34, 'cadet_deleted', 'Archived cadet: hshahw (ID: 57)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:07'),
(344, 34, 'cadet_deleted', 'Archived cadet: jajajaaha (ID: 66)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:11'),
(345, 34, 'cadet_deleted', 'Archived cadet: carlos.delacruz (ID: 69)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:14'),
(346, 34, 'cadet_deleted', 'Archived cadet: john.santos (ID: 70)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:16'),
(347, 34, 'cadet_deleted', 'Archived cadet: hsjsus (ID: 71)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:18'),
(348, 34, 'cadet_deleted', 'Archived cadet: jsejejjs (ID: 68)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:21'),
(349, 34, 'cadet_deleted', 'Archived cadet: usususi (ID: 63)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:24'),
(350, 34, 'cadet_deleted', 'Archived cadet: jhonjay (ID: 62)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:27'),
(351, 34, 'cadet_deleted', 'Archived cadet: Genen (ID: 61)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:30'),
(352, 34, 'cadet_deleted', 'Archived cadet: ajajjssj (ID: 60)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:33'),
(353, 34, 'cadet_deleted', 'Archived cadet: joshua (ID: 59)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:35:36'),
(354, 34, 'cadet_restored', 'Restored cadet: joshua - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(355, 34, 'cadet_restored', 'Restored cadet: ajajjssj - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(356, 34, 'cadet_restored', 'Restored cadet: Genen - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(357, 34, 'cadet_restored', 'Restored cadet: jhonjay - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(358, 34, 'cadet_restored', 'Restored cadet: usususi - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(359, 34, 'cadet_restored', 'Restored cadet: jsejejjs - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(360, 34, 'cadet_restored', 'Restored cadet: hsjsus - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(361, 34, 'cadet_restored', 'Restored cadet: john.santos - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(362, 34, 'cadet_restored', 'Restored cadet: carlos.delacruz - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(363, 34, 'cadet_restored', 'Restored cadet: jajajaaha - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(364, 34, 'cadet_restored', 'Restored cadet: hshahw - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(365, 34, 'cadet_restored', 'Restored cadet: jwhwu - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(366, 34, 'cadet_restored', 'Restored cadet: matt - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(367, 34, 'cadet_restored', 'Restored cadet: whahah - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(368, 34, 'cadet_restored', 'Restored cadet: hajjaha - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(369, 34, 'cadet_restored', 'Restored cadet: hinay - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(370, 34, 'cadet_restored', 'Restored cadet: x c  dsdde - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(371, 34, 'cadet_restored', 'Restored cadet: cdcd - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(372, 34, 'cadet_restored', 'Restored cadet: maria.reyes - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(373, 34, 'admin_restored', 'Restored admin: Luspoc (ID: 18) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(374, 34, 'admin_restored', 'Restored admin: Hinay (ID: 2) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(375, 34, 'admin_restored', 'Restored admin: wswdw (ID: 1) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(376, 34, 'admin_restored', 'Restored admin: admin (ID: 23) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(377, 34, 'admin_restored', 'Restored admin: Luspocs (ID: 31) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(378, 34, 'admin_restored', 'Restored admin: ecec (ID: 33) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(379, 34, 'admin_restored', 'Restored admin: fbgbgb (ID: 37) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(380, 34, 'admin_restored', 'Restored admin: dffdfdbdfb (ID: 36) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-25 06:36:02'),
(381, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-28 17:00:09'),
(382, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-30 12:20:41'),
(383, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-30 23:04:33'),
(384, 34, 'logout', 'User logged out', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-30 23:05:41'),
(385, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-30 23:49:50'),
(386, 34, 'profile_updated', 'Updated account profile details.', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-30 23:51:07'),
(387, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-31 07:16:19'),
(388, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-31 18:25:59'),
(389, 34, 'logout', 'User logged out', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-31 20:15:34'),
(390, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-03-31 20:15:38'),
(391, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-01 01:31:58'),
(392, 34, 'cadet_deleted', 'Archived cadet: joshua.hinay@bisu.edu.ph (ID: 101)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-01 09:16:04'),
(393, 34, 'admin_deleted', 'Archived admin: wswdw (ID: 40) and reassigned dependent records to admin ID 34', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-01 09:21:39'),
(394, 34, 'admin_restored', 'Restored admin: wswdw (ID: 40) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-01 09:21:50'),
(395, 34, 'cadet_restored', 'Restored cadet: joshua.hinay@bisu.edu.ph - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-01 09:21:50'),
(396, 34, 'admin_deleted', 'Archived admin: fbgbgb (ID: 44) and reassigned dependent records to admin ID 34', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-01 09:21:58'),
(397, 34, 'cadet_deleted', 'Archived cadet: mark.torres@bisu.edu.ph (ID: 97)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-01 09:22:04'),
(398, 34, 'cadet_permanently_deleted', 'Permanently deleted cadet: mark.torres@bisu.edu.ph', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-01 09:22:30'),
(399, 34, 'admin_permanently_deleted', 'Permanently deleted admin: fbgbgb', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-01 09:22:30'),
(400, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-01 09:23:09'),
(401, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-02 07:02:47'),
(402, 34, 'admin_deleted', 'Archived admin: Luspocs (ID: 42) and reassigned dependent records to admin ID 34', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-02 09:31:06'),
(403, 34, 'admin_restored', 'Restored admin: Luspocs (ID: 42) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-02 09:31:17'),
(404, 34, 'admin_deleted', 'Archived admin: admin (ID: 41) and reassigned dependent records to admin ID 34', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-02 09:31:42'),
(405, 34, 'admin_deleted', 'Archived admin: dffdfdbdfb (ID: 45) and reassigned dependent records to admin ID 34', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-02 10:58:13'),
(406, 34, 'admin_restored', 'Restored admin: dffdfdbdfb (ID: 45) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-02 11:50:15'),
(407, 34, 'admin_restored', 'Restored admin: admin (ID: 41) - Status: pending', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-02 11:50:15'),
(408, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-02 12:10:28'),
(409, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-03 02:06:29'),
(410, 34, 'cadet_deleted', 'Archived cadet: codex_test_fullpayload@example.com (ID: 104)', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-03 02:07:12'),
(411, 34, 'logout', 'User logged out', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-03 03:33:40'),
(412, 34, 'login', 'User logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36 Edg/146.0.0.0', '2026-04-03 04:10:18');

-- --------------------------------------------------------

--
-- Table structure for table `admin_archives`
--

CREATE TABLE `admin_archives` (
  `id` int(11) NOT NULL,
  `original_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `role` enum('admin') DEFAULT 'admin',
  `account_status` enum('pending','approved','denied') DEFAULT 'pending',
  `profile_image` varchar(255) DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `deleted_by` int(11) NOT NULL,
  `deleted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reason` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `admin_settings`
--

CREATE TABLE `admin_settings` (
  `admin_id` int(11) NOT NULL,
  `landing_page` varchar(100) NOT NULL DEFAULT 'dashboard.php',
  `sidebar_collapsed` tinyint(1) NOT NULL DEFAULT 0,
  `dark_mode_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `session_timeout_minutes` smallint(5) UNSIGNED NOT NULL DEFAULT 30,
  `notify_pending_admins` tinyint(1) NOT NULL DEFAULT 1,
  `notify_pending_cadets` tinyint(1) NOT NULL DEFAULT 1,
  `notify_pending_excuses` tinyint(1) NOT NULL DEFAULT 1,
  `notify_events` tinyint(1) NOT NULL DEFAULT 1,
  `notify_announcements` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin_settings`
--

INSERT INTO `admin_settings` (`admin_id`, `landing_page`, `sidebar_collapsed`, `dark_mode_enabled`, `session_timeout_minutes`, `notify_pending_admins`, `notify_pending_cadets`, `notify_pending_excuses`, `notify_events`, `notify_announcements`, `created_at`, `updated_at`) VALUES
(34, 'dashboard.php', 0, 0, 240, 1, 1, 1, 1, 1, '2026-03-07 14:49:20', '2026-03-15 03:44:12');

-- --------------------------------------------------------

--
-- Table structure for table `admin_status_logs`
--

CREATE TABLE `admin_status_logs` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `previous_status` enum('pending','approved','denied') DEFAULT NULL,
  `new_status` enum('pending','approved','denied') DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `changed_by_admin_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin_status_logs`
--

INSERT INTO `admin_status_logs` (`id`, `admin_id`, `previous_status`, `new_status`, `reason`, `changed_by_admin_id`, `created_at`) VALUES
(2, 34, 'approved', 'approved', '', 34, '2026-02-01 13:06:38'),
(14, 34, 'pending', 'pending', '', 34, '2026-02-02 02:32:39'),
(15, 34, 'approved', 'approved', '', 34, '2026-02-02 03:06:07'),
(28, 34, 'approved', 'approved', '', 34, '2026-03-05 20:16:11'),
(32, 38, 'approved', 'approved', '', 34, '2026-03-31 18:26:29'),
(33, 39, 'approved', 'approved', '', 34, '2026-03-31 18:26:52'),
(34, 46, 'approved', 'approved', '', 34, '2026-04-02 07:08:19');

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `content` text NOT NULL,
  `announcement_date` date NOT NULL,
  `announcement_time` time NOT NULL,
  `end_time` time NOT NULL,
  `location` varchar(255) NOT NULL,
  `dress_code` varchar(255) NOT NULL,
  `notes` text DEFAULT NULL,
  `target_audience` enum('all','cadets','mp','both') DEFAULT 'all',
  `priority` enum('low','medium','high','urgent') DEFAULT 'medium',
  `status` enum('draft','published','expired','cancelled','archived') DEFAULT 'draft',
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `published_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`id`, `title`, `content`, `announcement_date`, `announcement_time`, `end_time`, `location`, `dress_code`, `notes`, `target_audience`, `priority`, `status`, `created_by`, `created_at`, `updated_at`, `published_at`, `expires_at`) VALUES
(30, 'dewfwesf (Copy)', 'edfewfew', '2026-03-13', '07:00:00', '17:00:00', 'ewfewfew', 'ewfwef', 'wefwefef', 'all', 'medium', 'expired', 34, '2026-03-13 04:23:15', '2026-03-20 09:02:56', '2026-03-13 12:23:15', '2026-03-20 17:00:00'),
(31, 'wqdqwdwq', 'dwqdwqdwq', '2026-03-13', '05:20:00', '17:00:00', 'qwdqwdwq', 'wqdqwd', 'qwdqwdqqw', 'all', 'medium', 'expired', 34, '2026-03-13 05:10:47', '2026-03-21 02:01:42', '2026-03-21 10:01:42', '2026-03-20 17:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `announcement_read_logs`
--

CREATE TABLE `announcement_read_logs` (
  `id` int(11) NOT NULL,
  `announcement_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `user_type` enum('cadet','mp') NOT NULL,
  `read_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `device_info` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `attendance_settings`
--

CREATE TABLE `attendance_settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `attendance_settings`
--

INSERT INTO `attendance_settings` (`id`, `setting_key`, `setting_value`, `description`, `updated_by`, `updated_at`) VALUES
(1, 'late_threshold_minutes', '15', 'Minutes after start time considered late', NULL, '2026-02-25 22:25:19'),
(2, 'grace_period_minutes', '5', 'Grace period for check-in before start time', NULL, '2026-02-25 22:25:19'),
(3, 'auto_mark_absent_hours', '24', 'Hours after event to auto-mark absent', NULL, '2026-02-25 22:25:19'),
(4, 'checkout_grace_days', '7', 'Days after event to allow check-out', NULL, '2026-02-25 22:25:19'),
(5, 'allow_scan_before_event', '30', 'Minutes before event to allow scanning', NULL, '2026-02-25 22:25:19');

-- --------------------------------------------------------

--
-- Table structure for table `cadet_accounts`
--

CREATE TABLE `cadet_accounts` (
  `id` int(11) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `gender` enum('Male','Female') DEFAULT NULL,
  `middle_name` varchar(50) DEFAULT NULL,
  `course` varchar(100) NOT NULL,
  `platoon` enum('1','2','3') NOT NULL,
  `company` enum('Alpha','Bravo','Charlie','Delta','Echo','Foxtrot','HQ','SPONSORS','MEDICS','MP') NOT NULL,
  `dob` date NOT NULL,
  `place_of_birth` varchar(150) DEFAULT NULL,
  `cp_number` varchar(20) DEFAULT NULL,
  `present_address` text DEFAULT NULL,
  `permanent_address` text DEFAULT NULL,
  `mothers_name` varchar(100) DEFAULT NULL,
  `fathers_name` varchar(100) DEFAULT NULL,
  `emergency_name` varchar(100) DEFAULT NULL,
  `emergency_address` text DEFAULT NULL,
  `emergency_cp` varchar(20) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','denied') DEFAULT 'pending',
  `last_login` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_archived` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `cadet_accounts`
--

INSERT INTO `cadet_accounts` (`id`, `email`, `password`, `first_name`, `last_name`, `gender`, `middle_name`, `course`, `platoon`, `company`, `dob`, `place_of_birth`, `cp_number`, `present_address`, `permanent_address`, `mothers_name`, `fathers_name`, `emergency_name`, `emergency_address`, `emergency_cp`, `profile_image`, `status`, `last_login`, `created_by`, `created_at`, `updated_at`, `is_archived`) VALUES
(91, 'juan.delacruz@bisu.edu.ph', '123456', 'Juan', 'Dela Cruz', 'Male', 'Santos', 'BSIT', '1', 'Alpha', '2003-05-12', 'Tagbilaran City', '09123456701', 'Tagbilaran City, Bohol', 'Tagbilaran City, Bohol', 'Maria Dela Cruz', 'Pedro Dela Cruz', 'Maria Dela Cruz', 'Tagbilaran City, Bohol', '09123456711', NULL, 'approved', NULL, NULL, '2026-03-31 20:22:12', '2026-03-31 20:22:12', 0),
(92, 'maria.santos@bisu.edu.ph', '123456', 'Maria', 'Santos', 'Female', 'Lopez', 'BSCS', '2', 'Bravo', '2004-03-22', 'Tubigon', '09123456702', 'Tubigon, Bohol', 'Tubigon, Bohol', 'Ana Santos', 'Jose Santos', 'Ana Santos', 'Tubigon, Bohol', '09123456712', NULL, 'approved', NULL, NULL, '2026-03-31 20:22:12', '2026-03-31 20:22:12', 0),
(93, 'pedro.reyes@bisu.edu.ph', '123456', 'Pedro', 'Reyes', 'Male', 'Garcia', 'BSIT', '3', 'Charlie', '2002-11-08', 'Calape', '09123456703', 'Calape, Bohol', 'Calape, Bohol', 'Luz Reyes', 'Mario Reyes', 'Luz Reyes', 'Calape, Bohol', '09123456713', NULL, 'approved', NULL, NULL, '2026-03-31 20:22:12', '2026-03-31 23:51:58', 0),
(94, 'ana.garcia@bisu.edu.ph', '123456', 'Ana', 'Garcia', 'Female', 'Perez', 'BSBA', '1', 'Delta', '2003-07-15', 'Loon', '09123456704', 'Loon, Bohol', 'Loon, Bohol', 'Rosa Garcia', 'Juan Garcia', 'Rosa Garcia', 'Loon, Bohol', '09123456714', NULL, 'approved', NULL, NULL, '2026-03-31 20:22:12', '2026-03-31 20:22:12', 0),
(95, 'jose.lopez@bisu.edu.ph', '123456', 'Jose', 'Lopez', 'Male', 'Torres', 'BSIT', '2', 'Echo', '2004-01-30', 'Ubay', '09123456705', 'Ubay, Bohol', 'Ubay, Bohol', 'Elena Lopez', 'Carlos Lopez', 'Elena Lopez', 'Ubay, Bohol', '09123456715', NULL, 'approved', NULL, NULL, '2026-03-31 20:22:12', '2026-03-31 23:51:58', 0),
(96, 'lisa.perez@bisu.edu.ph', '123456', 'Lisa', 'Perez', 'Female', 'Diaz', 'BSED', '3', 'Foxtrot', '2003-09-18', 'Talibon', '09123456706', 'Talibon, Bohol', 'Talibon, Bohol', 'Nina Perez', 'Ramon Perez', 'Nina Perez', 'Talibon, Bohol', '09123456716', NULL, 'approved', NULL, NULL, '2026-03-31 20:22:12', '2026-03-31 20:22:12', 0),
(98, 'jenny.diaz@bisu.edu.ph', '123456', 'Jenny', 'Diaz', 'Female', 'Morales', 'BSHM', '2', 'SPONSORS', '2003-06-10', 'Dauis', '09123456708', 'Dauis, Bohol', 'Dauis, Bohol', 'Lorna Diaz', 'Miguel Diaz', 'Lorna Diaz', 'Dauis, Bohol', '09123456718', NULL, 'approved', NULL, NULL, '2026-03-31 20:22:12', '2026-03-31 20:22:12', 0),
(99, 'carlo.villanueva@bisu.edu.ph', '123456', 'Carlo', 'Villanueva', 'Male', 'Ramos', 'BSCS', '3', 'MEDICS', '2004-02-14', 'Anda', '09123456709', 'Anda, Bohol', 'Anda, Bohol', 'Teresa Villanueva', 'Eduardo Villanueva', 'Teresa Villanueva', 'Anda, Bohol', '09123456719', NULL, 'approved', NULL, NULL, '2026-03-31 20:22:12', '2026-03-31 20:22:12', 0),
(100, 'sarah.morales@bisu.edu.ph', '123456', 'Sarah', 'Morales', 'Female', 'Cruz', 'BSIT', '1', 'MP', '2003-08-05', 'Jagna', '09123456710', 'Jagna, Bohol', 'Jagna, Bohol', 'Gloria Morales', 'Daniel Morales', 'Gloria Morales', 'Jagna, Bohol', '09123456720', NULL, 'approved', NULL, NULL, '2026-03-31 20:22:12', '2026-03-31 23:51:58', 0),
(102, 'joshua.hinay@bisu.edu.ph', '$2y$10$3QGaMfJd43rMCEE.XwEOZ.wVno5l23jckkz/evyU6mNnEou1Es6fi', 'babaha', 'ga', 'Male', 'HHHH', 'BS Criminology', '1', 'Bravo', '2008-04-05', 'hsshahaha', '76776767676', 'GgGgzz', 'GGGG', 'vGGgghH', 'GGGGGG', 'gGggGGzg', 'GGGGG', '9632573649488', NULL, 'pending', NULL, NULL, '2026-04-01 09:21:50', '2026-04-01 09:21:50', 0),
(103, 'codex_test_500@example.com', '$2y$10$QWOBfT9ADnTtazcA6R9TO.lRGgiN0rgvzI/PqZe6KpC57.5kedqG6', 'Test', 'User', NULL, NULL, 'BS Computer Science', '1', 'Alpha', '2000-01-01', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', NULL, NULL, '2026-04-01 09:50:22', '2026-04-01 09:50:22', 0),
(105, 'dscvsdvcsd@bisu.edu.ph', '$2y$10$YcgioVEX/vFOFDTcslR2P.86jdneP7akPy1WDHl05x1ph8sxARvt.', 'sdvgsd', 'rf', 'Male', 'sdvsdv', 'BS in Industrial Technology - FPSM', '1', 'MEDICS', '2026-04-03', 'sdafsf', '87876565', 'asdascaswdqw', 'qwdqwdqwd', 'ascdasa111', '2111w', 'qwdqwd', 'qwdqwdqw', 'qwdqwdqw', NULL, 'pending', NULL, 34, '2026-04-03 02:57:37', '2026-04-03 02:57:37', 0),
(106, 'dcdaswcd@bisu.edu.ph', '$2y$10$5yv5xkIRHICf091KWZWAke7hB6jlspi1QcNnVwznbgvnEVbYjyVua', 'eqdfeq', 'bhnghnfgh', 'Male', 'dscvsdvd', 'BS in Electrical Technology', '2', 'SPONSORS', '2026-04-09', 'casdcdascd', '1233333', 'wqdwqdqwd', 'qwdqwd', '1111', '12222', 'qwdqwd', 'wedwe', 'sdqqw11', NULL, 'pending', NULL, 34, '2026-04-03 03:06:52', '2026-04-03 03:06:52', 0);

-- --------------------------------------------------------

--
-- Table structure for table `cadet_archives`
--

CREATE TABLE `cadet_archives` (
  `id` int(11) NOT NULL,
  `original_id` int(11) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `middle_name` varchar(50) DEFAULT NULL,
  `last_name` varchar(50) NOT NULL,
  `gender` enum('Male','Female') DEFAULT NULL,
  `dob` date NOT NULL,
  `place_of_birth` varchar(150) DEFAULT NULL,
  `cp_number` varchar(20) DEFAULT NULL,
  `present_address` text DEFAULT NULL,
  `permanent_address` text DEFAULT NULL,
  `course` varchar(100) NOT NULL,
  `company` enum('Alpha','Bravo','Charlie','Delta','Echo','Foxtrot','HQ','SPONSORS','MEDICS','MP') NOT NULL,
  `platoon` enum('1','2','3') NOT NULL,
  `mothers_name` varchar(100) DEFAULT NULL,
  `fathers_name` varchar(100) DEFAULT NULL,
  `emergency_name` varchar(100) DEFAULT NULL,
  `emergency_address` text DEFAULT NULL,
  `emergency_cp` varchar(20) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','denied') DEFAULT 'pending',
  `last_login` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `deleted_by` int(11) NOT NULL,
  `deleted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reason` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `cadet_archives`
--

INSERT INTO `cadet_archives` (`id`, `original_id`, `email`, `password`, `first_name`, `middle_name`, `last_name`, `gender`, `dob`, `place_of_birth`, `cp_number`, `present_address`, `permanent_address`, `course`, `company`, `platoon`, `mothers_name`, `fathers_name`, `emergency_name`, `emergency_address`, `emergency_cp`, `profile_image`, `status`, `last_login`, `created_by`, `deleted_by`, `deleted_at`, `reason`) VALUES
(3, 104, 'codex_test_fullpayload@example.com', '$2y$10$n8mnWAjQqT/IQC0LuzoqsOQSFRwnYaQAuVDHPvZR/QOEqMcpLSUFK', 'Full', '', 'Payload', NULL, '2000-01-01', NULL, NULL, NULL, NULL, 'BS Computer Science', 'Alpha', '1', '', '', NULL, NULL, NULL, NULL, 'pending', NULL, NULL, 34, '2026-04-03 02:07:12', '');

-- --------------------------------------------------------

--
-- Table structure for table `cadet_excuses`
--

CREATE TABLE `cadet_excuses` (
  `id` int(11) NOT NULL,
  `cadet_id` int(11) NOT NULL,
  `excuse_type` varchar(50) NOT NULL,
  `reason` text NOT NULL,
  `event_id` int(11) DEFAULT NULL,
  `attachment_path` text DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `attachments_json` text DEFAULT NULL,
  `status` enum('pending','approved','denied') DEFAULT 'pending',
  `remarks` text DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_archived` tinyint(1) DEFAULT 0,
  `archived_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `cadet_status_logs`
--

CREATE TABLE `cadet_status_logs` (
  `id` int(11) NOT NULL,
  `cadet_id` int(11) NOT NULL,
  `previous_status` enum('pending','approved','denied') DEFAULT NULL,
  `new_status` enum('pending','approved','denied') DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `changed_by_admin_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `cadet_status_logs`
--

INSERT INTO `cadet_status_logs` (`id`, `cadet_id`, `previous_status`, `new_status`, `reason`, `changed_by_admin_id`, `created_at`) VALUES
(215, 93, 'pending', 'approved', '', 34, '2026-03-31 23:51:58'),
(217, 100, 'pending', 'approved', '', 34, '2026-03-31 23:51:58'),
(218, 95, 'denied', 'approved', '', 34, '2026-03-31 23:51:58');

-- --------------------------------------------------------

--
-- Table structure for table `events`
--

CREATE TABLE `events` (
  `id` int(11) NOT NULL,
  `event_name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `event_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `location` varchar(255) DEFAULT NULL,
  `qr_in_data` text DEFAULT NULL,
  `qr_out_data` text DEFAULT NULL,
  `qr_code_path` varchar(255) DEFAULT NULL,
  `qr_in_path` varchar(255) DEFAULT NULL,
  `qr_in_expires_at` datetime DEFAULT NULL,
  `qr_out_path` varchar(255) DEFAULT NULL,
  `qr_out_expires_at` datetime DEFAULT NULL,
  `qr_settings` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`qr_settings`)),
  `status` enum('scheduled','ongoing','completed','cancelled') DEFAULT 'scheduled',
  `check_out_enabled` tinyint(1) DEFAULT 1,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(11) DEFAULT NULL,
  `late_threshold` int(11) DEFAULT 30 COMMENT 'Minutes after start time to be considered late',
  `early_checkin_minutes` int(11) DEFAULT 60 COMMENT 'Minutes before event start allowed for check-in'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `events`
--

INSERT INTO `events` (`id`, `event_name`, `description`, `event_date`, `start_time`, `end_time`, `location`, `qr_in_data`, `qr_out_data`, `qr_code_path`, `qr_in_path`, `qr_in_expires_at`, `qr_out_path`, `qr_out_expires_at`, `qr_settings`, `status`, `check_out_enabled`, `created_by`, `created_at`, `updated_at`, `deleted_at`, `deleted_by`, `late_threshold`, `early_checkin_minutes`) VALUES
(21, 'dwecec', 'ewcewcew', '2026-03-07', '08:00:00', '17:00:00', 'ewcewc', '{\"event_id\":\"21\",\"event_name\":\"dwecec\",\"date\":\"2026-03-07\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"3abb5e8f35cbd27621b26cdd9b3dd3ad\",\"expires\":\"2026-03-07 17:00:00\"}', '{\"event_id\":\"21\",\"event_name\":\"dwecec\",\"date\":\"2026-03-07\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"59e9e93351a7df9a0451b8bd8aded6d2\",\"expires\":\"2026-03-14 17:00:00\"}', NULL, 'event_21_in_1772107310.png', NULL, 'event_21_out_1772107311.png', NULL, NULL, 'completed', 1, 34, '2026-02-26 12:01:50', '2026-03-25 06:34:12', NULL, NULL, 30, 60),
(25, 'wevwerfvreg', 'ergtregtrgtr', '2026-03-05', '03:47:00', '17:00:00', 'erbtrtr', '{\"event_id\":\"25\",\"event_name\":\"wevwerfvreg\",\"date\":\"2026-03-14\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"32c52b6402006606bd89feed4736acdc\",\"expires\":\"2026-03-14 17:00:00\"}', '{\"event_id\":\"25\",\"event_name\":\"wevwerfvreg\",\"date\":\"2026-03-14\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"1e2e512ee42449b12b387de00816a8bc\",\"expires\":\"2026-03-21 17:00:00\"}', NULL, 'event_25_in_1772418435.png', NULL, 'event_25_out_1772418435.png', NULL, NULL, 'completed', 1, 34, '2026-03-02 02:27:15', '2026-03-25 06:34:12', NULL, NULL, 30, 60),
(26, 'test2', 'gghghvvhvbnbnbnb', '2026-03-04', '17:34:00', '22:05:00', 'cgfhghvvhbhvvbh', '{\"event_id\":\"26\",\"event_name\":\"test2\",\"date\":\"2026-03-04\",\"time\":\"17:34:00\",\"qr_type\":\"in\",\"hash\":\"3f59105f399ddc834c9220fb5513fbdd\",\"expires\":\"2026-03-04 22:05:00\"}', '{\"event_id\":\"26\",\"event_name\":\"test2\",\"date\":\"2026-03-04\",\"time\":\"17:34:00\",\"qr_type\":\"out\",\"hash\":\"18bae91fb98cc6f0fd2acf9d330139ae\",\"expires\":\"2026-03-11 22:05:00\"}', NULL, 'event_26_in_1772616699.png', NULL, 'event_26_out_1772616699.png', NULL, NULL, 'completed', 1, 34, '2026-03-04 09:31:39', '2026-03-25 06:34:12', NULL, NULL, 30, 60),
(28, 'test 4', 'ghfhgfgh', '2026-03-08', '08:00:00', '17:00:00', 'ghvhjj', '{\"event_id\":\"28\",\"event_name\":\"test 4\",\"date\":\"2026-03-08\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"3940ecd2cb07f0577b25e9ae09e48742\",\"expires\":\"2026-03-08 17:00:00\"}', '{\"event_id\":\"28\",\"event_name\":\"test 4\",\"date\":\"2026-03-08\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"5d483ce2dad35b8f296add5fd4fe440d\",\"expires\":\"2026-03-15 17:00:00\"}', NULL, 'event_28_in_1772877552.png', NULL, 'event_28_out_1772877552.png', NULL, NULL, 'completed', 1, 34, '2026-03-07 09:59:12', '2026-04-01 04:26:18', NULL, NULL, 30, 60),
(32, 'fdbvdfvdfv', 'fdvdfvdf', '2026-03-08', '23:00:00', '05:00:00', 'fvfdvf', '{\"event_id\":\"32\",\"event_name\":\"fdbvdfvdfv\",\"date\":\"2026-03-08\",\"time\":\"23:00:00\",\"qr_type\":\"in\",\"hash\":\"cfb2c7fcec357052be99d4b9dec38192\",\"expires\":\"2026-03-09 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"32\",\"event_name\":\"fdbvdfvdfv\",\"date\":\"2026-03-08\",\"time\":\"23:00:00\",\"qr_type\":\"out\",\"hash\":\"c6c4cf1145e278475ce75498202dbdf6\",\"expires\":\"2026-03-16 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_32_in_1772980507.png', NULL, 'event_32_out_1772980507.png', NULL, NULL, 'completed', 1, 34, '2026-03-08 14:35:07', '2026-03-08 23:11:02', NULL, NULL, 30, 60),
(33, 'hjhjhjhjhhjhjhjhj', 'tgygyguhuhhub', '2026-03-11', '21:14:00', '05:00:00', 'gyfgfgyfgghy', '{\"event_id\":\"33\",\"event_name\":\"hjhjhjhjhhjhjhjhj\",\"date\":\"2026-03-11\",\"time\":\"21:14:00\",\"qr_type\":\"in\",\"hash\":\"dbcec56d97f5f17a14daef6d8898ee9d\",\"expires\":\"2026-03-12 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"33\",\"event_name\":\"hjhjhjhjhhjhjhjhj\",\"date\":\"2026-03-11\",\"time\":\"21:14:00\",\"qr_type\":\"out\",\"hash\":\"1cefa1fae2601d929a19dc42744077fb\",\"expires\":\"2026-03-19 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_33_in_1773234160.png', NULL, 'event_33_out_1773234160.png', NULL, NULL, 'completed', 1, 34, '2026-03-11 13:02:40', '2026-03-11 22:23:35', NULL, NULL, 30, 60),
(40, '4wet43t', '45y45y54y45', '2026-03-13', '18:30:00', '05:00:00', '54y45y4y4', '{\"event_id\":\"40\",\"event_name\":\"4wet43t\",\"date\":\"2026-03-13\",\"time\":\"18:30:00\",\"qr_type\":\"in\",\"hash\":\"1656ee35af2767e0ee3d3e7e3d920b93\",\"expires\":\"2026-03-14 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"40\",\"event_name\":\"4wet43t\",\"date\":\"2026-03-13\",\"time\":\"18:30:00\",\"qr_type\":\"out\",\"hash\":\"19e98aa3b84269cad7e4bc3ecc482249\",\"expires\":\"2026-03-21 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_40_in_1773396159.png', NULL, 'event_40_out_1773396160.png', NULL, NULL, 'completed', 1, 34, '2026-03-13 10:02:39', '2026-03-14 00:41:48', NULL, NULL, 30, 60),
(41, 'gybuhhj', 'oikpllk;omlk', '2026-03-15', '09:00:00', '17:00:00', 'pokopk,ppo,lp,ol', '{\"event_id\":\"41\",\"event_name\":\"gybuhhj\",\"date\":\"2026-03-15\",\"time\":\"09:00:00\",\"qr_type\":\"in\",\"hash\":\"3931713d6979140c6d6c35c26d7e69b5\",\"expires\":\"2026-03-15 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"41\",\"event_name\":\"gybuhhj\",\"date\":\"2026-03-15\",\"time\":\"09:00:00\",\"qr_type\":\"out\",\"hash\":\"66a726090d80d5571f2258f118c47ac8\",\"expires\":\"2026-03-22 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_41_in_1773535511.png', NULL, 'event_41_out_1773535511.png', NULL, NULL, 'completed', 1, 34, '2026-03-15 00:45:11', '2026-03-17 15:17:44', NULL, NULL, 30, 60),
(43, 'ghvbn n bn b', 'bhjjbbnmn', '2026-03-19', '14:01:00', '17:00:00', 'jknkmnmnk,', '{\"event_id\":\"43\",\"event_name\":\"ghvbn n bn b\",\"date\":\"2026-03-19\",\"time\":\"14:01:00\",\"qr_type\":\"in\",\"hash\":\"01263b8cbf7d35753b23458de0978378\",\"expires\":\"2026-03-19 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"43\",\"event_name\":\"ghvbn n bn b\",\"date\":\"2026-03-19\",\"time\":\"14:01:00\",\"qr_type\":\"out\",\"hash\":\"77dc6b69b321270277e2b4e94dcc4b47\",\"expires\":\"2026-03-26 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_43_in_1773899007.png', NULL, 'event_43_out_1773899007.png', NULL, NULL, 'completed', 1, 34, '2026-03-19 05:43:27', '2026-03-19 18:31:39', NULL, NULL, 30, 60),
(47, 'azxax', 'sccscs', '2026-03-30', '08:00:00', '17:00:00', 'sxsxx', '{\"event_id\":\"47\",\"event_name\":\"azxax\",\"date\":\"2026-03-30\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"53839fcffb284e2901e7e7ea683ba078\",\"expires\":\"2026-03-30 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"47\",\"event_name\":\"azxax\",\"date\":\"2026-03-30\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"3ba8eabfce9f9c5fdca934782897b98a\",\"expires\":\"2026-04-06 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_47_in_1773947623.png', NULL, 'event_47_out_1773947623.png', NULL, NULL, 'completed', 1, 34, '2026-03-19 19:13:43', '2026-03-30 12:20:08', NULL, NULL, 30, 60),
(48, 'qwdqwdqwd', 'qwdqwdwq', '2026-03-20', '02:00:00', '17:00:00', 'qwdqwd', '{\"event_id\":\"48\",\"event_name\":\"qwdqwdqwd\",\"date\":\"2026-03-20\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"2bc53291d68c0642325f00ab6805811a\",\"expires\":\"2026-03-20 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"48\",\"event_name\":\"qwdqwdqwd\",\"date\":\"2026-03-20\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"a941336a34e998026d4bd25f6544a7ac\",\"expires\":\"2026-03-27 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_48_in_1773948716.png', NULL, 'event_48_out_1773948716.png', NULL, NULL, 'completed', 1, 34, '2026-03-19 19:31:56', '2026-03-20 09:02:21', NULL, NULL, 30, 60),
(50, 'First Military Instructions', 'ty5hyhy6', '2026-03-21', '08:00:00', '17:00:00', 'BISU BALILIHAN gymnassium', '{\"event_id\":\"50\",\"event_name\":\"First Military Instructions\",\"date\":\"2026-03-21\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"a4d9d11fa8ffea7dc6e02b4fee02df53\",\"expires\":\"2026-03-21 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"50\",\"event_name\":\"First Military Instructions\",\"date\":\"2026-03-21\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"1b5bb0a56254b93cc1e30f43e71c95f1\",\"expires\":\"2026-03-28 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_50_in_1773965967.png', NULL, 'event_50_out_1773965967.png', NULL, NULL, 'completed', 1, 34, '2026-03-20 00:19:27', '2026-03-21 09:04:20', NULL, NULL, 30, 60),
(51, 'zx zx zx zx', '', '2026-03-25', '08:00:00', '17:00:00', 'ascasc', '{\"event_id\":\"51\",\"event_name\":\"zx zx zx zx\",\"date\":\"2026-03-25\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"591ec4035a51a45bb17f4e9cf4c5ae3f\",\"expires\":\"2026-03-25 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"51\",\"event_name\":\"zx zx zx zx\",\"date\":\"2026-03-25\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"35626c3c3fad4c2b633c56ec76d626e9\",\"expires\":\"2026-04-01 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_51_in_1774271214.png', NULL, 'event_51_out_1774271215.png', NULL, NULL, 'completed', 1, 34, '2026-03-23 13:06:54', '2026-03-28 17:00:07', NULL, NULL, 30, 60),
(52, '5t4t', '45t5t5t5', '2026-03-30', '17:01:00', '17:31:00', '45t45t4', '{\"event_id\":\"52\",\"event_name\":\"5t4t\",\"date\":\"2026-03-30\",\"time\":\"17:01:00\",\"qr_type\":\"in\",\"hash\":\"f480d1702ae58c23bb7f2ece6f450fd2\",\"expires\":\"2026-03-30 17:31:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"52\",\"event_name\":\"5t4t\",\"date\":\"2026-03-30\",\"time\":\"17:01:00\",\"qr_type\":\"out\",\"hash\":\"8a766735cf3377ca1daa13fa2b4fcc8b\",\"expires\":\"2026-04-06 17:31:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_52_in_1774873382.png', NULL, 'event_52_out_1774873382.png', NULL, NULL, 'completed', 1, 34, '2026-03-30 12:23:02', '2026-03-30 12:23:02', NULL, NULL, 30, 60),
(53, 'First Military Instructions karon ni Fifth Instructions', 'rgreger', '2026-04-01', '06:45:00', '12:23:00', 'regerg', '{\"event_id\":\"53\",\"event_name\":\"First Military Instructions karon ni Fifth Instructions\",\"date\":\"2026-04-01\",\"time\":\"06:45:00\",\"qr_type\":\"in\",\"hash\":\"7f3af8a24e9628e0cb9e5512bc27a79f\",\"expires\":\"2026-04-01 18:50:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', '{\"event_id\":\"53\",\"event_name\":\"First Military Instructions karon ni Fifth Instructions\",\"date\":\"2026-04-01\",\"time\":\"06:45:00\",\"qr_type\":\"out\",\"hash\":\"948ec1fad8bd56bc704473c7179c4a90\",\"expires\":\"2026-04-08 18:50:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', NULL, 'event_53_in_1774997267.png', NULL, 'event_53_out_1774997268.png', NULL, NULL, 'completed', 1, 34, '2026-03-31 22:47:47', '2026-04-01 04:23:58', NULL, NULL, 30, 60);

-- --------------------------------------------------------

--
-- Table structure for table `event_attendance`
--

CREATE TABLE `event_attendance` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `cadet_id` int(11) NOT NULL,
  `check_in_time` datetime NOT NULL,
  `check_out_time` datetime DEFAULT NULL,
  `attendance_status` enum('present','late','absent','excused') DEFAULT 'present',
  `remarks` text DEFAULT NULL,
  `qr_code_verified` tinyint(1) DEFAULT 0,
  `verification_method` enum('qr_scan','manual','api') DEFAULT 'qr_scan',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `event_attendance_summary`
--

CREATE TABLE `event_attendance_summary` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `cadet_id` int(11) NOT NULL,
  `check_in_time` datetime DEFAULT NULL,
  `check_out_time` datetime DEFAULT NULL,
  `check_in_status` enum('present','late','absent','excuse') DEFAULT 'absent',
  `check_out_status` enum('present','late','absent','excuse') DEFAULT 'absent',
  `total_duration_minutes` int(11) DEFAULT 0,
  `is_late_check_in` tinyint(1) DEFAULT 0,
  `is_early_check_out` tinyint(1) DEFAULT 0,
  `remarks` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `event_attendance_summary`
--

INSERT INTO `event_attendance_summary` (`id`, `event_id`, `cadet_id`, `check_in_time`, `check_out_time`, `check_in_status`, `check_out_status`, `total_duration_minutes`, `is_late_check_in`, `is_early_check_out`, `remarks`, `updated_at`) VALUES
(133, 53, 91, '2026-04-01 06:48:27', '2026-04-01 06:48:27', 'present', 'present', 0, 0, 1, 'Bulk admin updated attendance to Present on 2026-04-01 06:48:27', '2026-03-31 22:48:27'),
(134, 53, 94, '2026-04-01 06:48:27', '2026-04-01 06:48:27', 'present', 'present', 0, 0, 1, 'Bulk admin updated attendance to Present on 2026-04-01 06:48:27', '2026-03-31 22:48:27'),
(135, 53, 92, '2026-04-01 06:48:27', '2026-04-01 06:48:27', 'present', 'present', 0, 0, 1, 'Bulk admin updated attendance to Present on 2026-04-01 06:48:27', '2026-03-31 22:48:27'),
(136, 53, 98, '2026-04-01 06:48:27', '2026-04-01 06:48:27', 'present', 'present', 0, 0, 1, 'Bulk admin updated attendance to Present on 2026-04-01 06:48:27', '2026-03-31 22:48:27'),
(137, 53, 96, '2026-04-01 06:48:27', '2026-04-01 06:48:27', 'present', 'present', 0, 0, 1, 'Bulk admin updated attendance to Present on 2026-04-01 06:48:27', '2026-03-31 22:48:27'),
(138, 53, 99, '2026-04-01 06:48:27', '2026-04-01 06:48:27', 'present', 'present', 0, 0, 1, 'Bulk admin updated attendance to Present on 2026-04-01 06:48:27', '2026-03-31 22:48:27'),
(140, 53, 100, '2026-04-01 12:25:29', '2026-04-01 12:25:29', 'present', 'present', 0, 0, 0, 'Bulk admin updated attendance to Present on 2026-04-01 12:25:29', '2026-04-01 04:25:29'),
(141, 53, 95, '2026-04-01 12:25:29', '2026-04-01 12:25:29', 'present', 'present', 0, 0, 0, 'Bulk admin updated attendance to Present on 2026-04-01 12:25:29', '2026-04-01 04:25:29'),
(142, 53, 93, '2026-04-01 12:25:29', '2026-04-01 12:25:29', 'present', 'present', 0, 0, 0, 'Bulk admin updated attendance to Present on 2026-04-01 12:25:29', '2026-04-01 04:25:29');

-- --------------------------------------------------------

--
-- Table structure for table `event_qr_logs`
--

CREATE TABLE `event_qr_logs` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `qr_type` enum('in','out') NOT NULL DEFAULT 'in',
  `qr_code_data` text NOT NULL,
  `qr_code_path` varchar(255) DEFAULT NULL,
  `generated_by` int(11) NOT NULL,
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `scan_count` int(11) DEFAULT 0,
  `last_scanned_at` datetime DEFAULT NULL,
  `scan_status` enum('allowed','denied_completed','denied_expired','denied_not_started') DEFAULT NULL,
  `last_scan_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `event_qr_logs`
--

INSERT INTO `event_qr_logs` (`id`, `event_id`, `qr_type`, `qr_code_data`, `qr_code_path`, `generated_by`, `generated_at`, `expires_at`, `is_active`, `scan_count`, `last_scanned_at`, `scan_status`, `last_scan_at`) VALUES
(14, 21, 'in', '{\"event_id\":\"21\",\"event_name\":\"dwecec\",\"date\":\"2026-03-07\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"3abb5e8f35cbd27621b26cdd9b3dd3ad\",\"expires\":\"2026-03-07 17:00:00\"}', 'event_21_in_1772107310.png', 34, '2026-02-26 12:01:51', '2026-03-07 17:00:00', 1, 0, NULL, NULL, NULL),
(15, 21, 'out', '{\"event_id\":\"21\",\"event_name\":\"dwecec\",\"date\":\"2026-03-07\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"59e9e93351a7df9a0451b8bd8aded6d2\",\"expires\":\"2026-03-14 17:00:00\"}', 'event_21_out_1772107311.png', 34, '2026-02-26 12:01:51', '2026-03-14 17:00:00', 1, 0, NULL, NULL, NULL),
(18, 25, 'in', '{\"event_id\":\"25\",\"event_name\":\"wevwerfvreg\",\"date\":\"2026-03-14\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"32c52b6402006606bd89feed4736acdc\",\"expires\":\"2026-03-14 17:00:00\"}', 'event_25_in_1772418435.png', 34, '2026-03-02 02:27:15', '2026-03-14 17:00:00', 1, 0, NULL, NULL, NULL),
(19, 25, 'out', '{\"event_id\":\"25\",\"event_name\":\"wevwerfvreg\",\"date\":\"2026-03-14\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"1e2e512ee42449b12b387de00816a8bc\",\"expires\":\"2026-03-21 17:00:00\"}', 'event_25_out_1772418435.png', 34, '2026-03-02 02:27:15', '2026-03-21 17:00:00', 1, 0, NULL, NULL, NULL),
(20, 26, 'in', '{\"event_id\":\"26\",\"event_name\":\"test2\",\"date\":\"2026-03-04\",\"time\":\"17:34:00\",\"qr_type\":\"in\",\"hash\":\"3f59105f399ddc834c9220fb5513fbdd\",\"expires\":\"2026-03-04 22:05:00\"}', 'event_26_in_1772616699.png', 34, '2026-03-04 09:31:39', '2026-03-04 22:05:00', 1, 0, NULL, NULL, NULL),
(21, 26, 'out', '{\"event_id\":\"26\",\"event_name\":\"test2\",\"date\":\"2026-03-04\",\"time\":\"17:34:00\",\"qr_type\":\"out\",\"hash\":\"18bae91fb98cc6f0fd2acf9d330139ae\",\"expires\":\"2026-03-11 22:05:00\"}', 'event_26_out_1772616699.png', 34, '2026-03-04 09:31:39', '2026-03-11 22:05:00', 1, 0, NULL, NULL, NULL),
(24, 28, 'in', '{\"event_id\":\"28\",\"event_name\":\"test 4\",\"date\":\"2026-03-08\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"3940ecd2cb07f0577b25e9ae09e48742\",\"expires\":\"2026-03-08 17:00:00\"}', 'event_28_in_1772877552.png', 34, '2026-03-07 09:59:12', '2026-03-08 17:00:00', 1, 0, NULL, NULL, NULL),
(25, 28, 'out', '{\"event_id\":\"28\",\"event_name\":\"test 4\",\"date\":\"2026-03-08\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"5d483ce2dad35b8f296add5fd4fe440d\",\"expires\":\"2026-03-15 17:00:00\"}', 'event_28_out_1772877552.png', 34, '2026-03-07 09:59:12', '2026-03-15 17:00:00', 1, 0, NULL, NULL, NULL),
(31, 32, 'in', '{\"event_id\":\"32\",\"event_name\":\"fdbvdfvdfv\",\"date\":\"2026-03-08\",\"time\":\"23:00:00\",\"qr_type\":\"in\",\"hash\":\"cfb2c7fcec357052be99d4b9dec38192\",\"expires\":\"2026-03-09 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_32_in_1772980507.png', 34, '2026-03-08 14:35:07', '2026-03-09 05:00:00', 1, 0, NULL, NULL, NULL),
(32, 32, 'out', '{\"event_id\":\"32\",\"event_name\":\"fdbvdfvdfv\",\"date\":\"2026-03-08\",\"time\":\"23:00:00\",\"qr_type\":\"out\",\"hash\":\"c6c4cf1145e278475ce75498202dbdf6\",\"expires\":\"2026-03-16 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_32_out_1772980507.png', 34, '2026-03-08 14:35:08', '2026-03-16 05:00:00', 1, 0, NULL, NULL, NULL),
(33, 33, 'in', '{\"event_id\":\"33\",\"event_name\":\"hjhjhjhjhhjhjhjhj\",\"date\":\"2026-03-11\",\"time\":\"21:14:00\",\"qr_type\":\"in\",\"hash\":\"dbcec56d97f5f17a14daef6d8898ee9d\",\"expires\":\"2026-03-12 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_33_in_1773234160.png', 34, '2026-03-11 13:02:40', '2026-03-12 05:00:00', 1, 0, NULL, NULL, NULL),
(34, 33, 'out', '{\"event_id\":\"33\",\"event_name\":\"hjhjhjhjhhjhjhjhj\",\"date\":\"2026-03-11\",\"time\":\"21:14:00\",\"qr_type\":\"out\",\"hash\":\"1cefa1fae2601d929a19dc42744077fb\",\"expires\":\"2026-03-19 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_33_out_1773234160.png', 34, '2026-03-11 13:02:40', '2026-03-19 05:00:00', 1, 0, NULL, NULL, NULL),
(47, 40, 'in', '{\"event_id\":\"40\",\"event_name\":\"4wet43t\",\"date\":\"2026-03-13\",\"time\":\"18:30:00\",\"qr_type\":\"in\",\"hash\":\"1656ee35af2767e0ee3d3e7e3d920b93\",\"expires\":\"2026-03-14 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_40_in_1773396159.png', 34, '2026-03-13 10:02:40', '2026-03-14 05:00:00', 1, 0, NULL, NULL, NULL),
(48, 40, 'out', '{\"event_id\":\"40\",\"event_name\":\"4wet43t\",\"date\":\"2026-03-13\",\"time\":\"18:30:00\",\"qr_type\":\"out\",\"hash\":\"19e98aa3b84269cad7e4bc3ecc482249\",\"expires\":\"2026-03-21 05:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_40_out_1773396160.png', 34, '2026-03-13 10:02:41', '2026-03-21 05:00:00', 1, 0, NULL, NULL, NULL),
(49, 41, 'in', '{\"event_id\":\"41\",\"event_name\":\"gybuhhj\",\"date\":\"2026-03-15\",\"time\":\"09:00:00\",\"qr_type\":\"in\",\"hash\":\"3931713d6979140c6d6c35c26d7e69b5\",\"expires\":\"2026-03-15 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_41_in_1773535511.png', 34, '2026-03-15 00:45:11', '2026-03-15 17:00:00', 1, 0, NULL, NULL, NULL),
(50, 41, 'out', '{\"event_id\":\"41\",\"event_name\":\"gybuhhj\",\"date\":\"2026-03-15\",\"time\":\"09:00:00\",\"qr_type\":\"out\",\"hash\":\"66a726090d80d5571f2258f118c47ac8\",\"expires\":\"2026-03-22 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_41_out_1773535511.png', 34, '2026-03-15 00:45:11', '2026-03-22 17:00:00', 1, 0, NULL, NULL, NULL),
(53, 43, 'in', '{\"event_id\":\"43\",\"event_name\":\"ghvbn n bn b\",\"date\":\"2026-03-19\",\"time\":\"14:01:00\",\"qr_type\":\"in\",\"hash\":\"01263b8cbf7d35753b23458de0978378\",\"expires\":\"2026-03-19 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_43_in_1773899007.png', 34, '2026-03-19 05:43:27', '2026-03-19 17:00:00', 1, 0, NULL, NULL, NULL),
(54, 43, 'out', '{\"event_id\":\"43\",\"event_name\":\"ghvbn n bn b\",\"date\":\"2026-03-19\",\"time\":\"14:01:00\",\"qr_type\":\"out\",\"hash\":\"77dc6b69b321270277e2b4e94dcc4b47\",\"expires\":\"2026-03-26 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_43_out_1773899007.png', 34, '2026-03-19 05:43:27', '2026-03-26 17:00:00', 1, 0, NULL, NULL, NULL),
(61, 47, 'in', '{\"event_id\":\"47\",\"event_name\":\"azxax\",\"date\":\"2026-03-30\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"53839fcffb284e2901e7e7ea683ba078\",\"expires\":\"2026-03-30 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_47_in_1773947623.png', 34, '2026-03-19 19:13:43', '2026-03-30 17:00:00', 1, 0, NULL, NULL, NULL),
(62, 47, 'out', '{\"event_id\":\"47\",\"event_name\":\"azxax\",\"date\":\"2026-03-30\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"3ba8eabfce9f9c5fdca934782897b98a\",\"expires\":\"2026-04-06 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_47_out_1773947623.png', 34, '2026-03-19 19:13:44', '2026-04-06 17:00:00', 1, 0, NULL, NULL, NULL),
(63, 48, 'in', '{\"event_id\":\"48\",\"event_name\":\"qwdqwdqwd\",\"date\":\"2026-03-20\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"2bc53291d68c0642325f00ab6805811a\",\"expires\":\"2026-03-20 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_48_in_1773948716.png', 34, '2026-03-19 19:31:56', '2026-03-20 17:00:00', 1, 0, NULL, NULL, NULL),
(64, 48, 'out', '{\"event_id\":\"48\",\"event_name\":\"qwdqwdqwd\",\"date\":\"2026-03-20\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"a941336a34e998026d4bd25f6544a7ac\",\"expires\":\"2026-03-27 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_48_out_1773948716.png', 34, '2026-03-19 19:31:56', '2026-03-27 17:00:00', 1, 0, NULL, NULL, NULL),
(67, 50, 'in', '{\"event_id\":\"50\",\"event_name\":\"First Military Instructions\",\"date\":\"2026-03-21\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"a4d9d11fa8ffea7dc6e02b4fee02df53\",\"expires\":\"2026-03-21 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_50_in_1773965967.png', 34, '2026-03-20 00:19:27', '2026-03-21 17:00:00', 1, 0, NULL, NULL, NULL),
(68, 50, 'out', '{\"event_id\":\"50\",\"event_name\":\"First Military Instructions\",\"date\":\"2026-03-21\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"1b5bb0a56254b93cc1e30f43e71c95f1\",\"expires\":\"2026-03-28 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_50_out_1773965967.png', 34, '2026-03-20 00:19:27', '2026-03-28 17:00:00', 1, 0, NULL, NULL, NULL),
(69, 51, 'in', '{\"event_id\":\"51\",\"event_name\":\"zx zx zx zx\",\"date\":\"2026-03-25\",\"time\":\"08:00:00\",\"qr_type\":\"in\",\"hash\":\"591ec4035a51a45bb17f4e9cf4c5ae3f\",\"expires\":\"2026-03-25 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_51_in_1774271214.png', 34, '2026-03-23 13:06:55', '2026-03-25 17:00:00', 1, 0, NULL, NULL, NULL),
(70, 51, 'out', '{\"event_id\":\"51\",\"event_name\":\"zx zx zx zx\",\"date\":\"2026-03-25\",\"time\":\"08:00:00\",\"qr_type\":\"out\",\"hash\":\"35626c3c3fad4c2b633c56ec76d626e9\",\"expires\":\"2026-04-01 17:00:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_51_out_1774271215.png', 34, '2026-03-23 13:06:55', '2026-04-01 17:00:00', 1, 0, NULL, NULL, NULL),
(71, 52, 'in', '{\"event_id\":\"52\",\"event_name\":\"5t4t\",\"date\":\"2026-03-30\",\"time\":\"17:01:00\",\"qr_type\":\"in\",\"hash\":\"f480d1702ae58c23bb7f2ece6f450fd2\",\"expires\":\"2026-03-30 17:31:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_52_in_1774873382.png', 34, '2026-03-30 12:23:02', '2026-03-30 17:31:00', 1, 0, NULL, NULL, NULL),
(72, 52, 'out', '{\"event_id\":\"52\",\"event_name\":\"5t4t\",\"date\":\"2026-03-30\",\"time\":\"17:01:00\",\"qr_type\":\"out\",\"hash\":\"8a766735cf3377ca1daa13fa2b4fcc8b\",\"expires\":\"2026-04-06 17:31:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_52_out_1774873382.png', 34, '2026-03-30 12:23:02', '2026-04-06 17:31:00', 1, 0, NULL, NULL, NULL),
(73, 53, 'in', '{\"event_id\":\"53\",\"event_name\":\"First Military Instructions karon ni Fifth Instructions\",\"date\":\"2026-04-01\",\"time\":\"06:45:00\",\"qr_type\":\"in\",\"hash\":\"7f3af8a24e9628e0cb9e5512bc27a79f\",\"expires\":\"2026-04-01 18:50:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_53_in_1774997267.png', 34, '2026-03-31 22:47:48', '2026-04-01 18:50:00', 1, 0, NULL, NULL, NULL),
(74, 53, 'out', '{\"event_id\":\"53\",\"event_name\":\"First Military Instructions karon ni Fifth Instructions\",\"date\":\"2026-04-01\",\"time\":\"06:45:00\",\"qr_type\":\"out\",\"hash\":\"948ec1fad8bd56bc704473c7179c4a90\",\"expires\":\"2026-04-08 18:50:00\",\"late_threshold\":30,\"early_checkin_minutes\":60}', 'event_53_out_1774997268.png', 34, '2026-03-31 22:47:48', '2026-04-08 18:50:00', 1, 0, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `excuse_action_logs`
--

CREATE TABLE `excuse_action_logs` (
  `id` int(11) NOT NULL,
  `excuse_id` int(11) NOT NULL,
  `user_type` enum('cadet','admin','system') NOT NULL DEFAULT 'admin',
  `action` varchar(50) NOT NULL,
  `performed_by_admin_id` int(11) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `username` varchar(50) NOT NULL,
  `attempted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `success` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `login_attempts`
--

INSERT INTO `login_attempts` (`id`, `ip_address`, `username`, `attempted_at`, `success`) VALUES
(1, '::1', 'hinay', '2026-01-31 13:57:06', 1),
(2, '::1', 'hinay', '2026-01-31 14:00:15', 1),
(3, '::1', 'hinay', '2026-01-31 14:34:59', 1),
(4, '::1', 'admin', '2026-01-31 14:40:26', 0),
(5, '::1', 'admin', '2026-01-31 14:44:06', 0),
(6, '::1', 'admin', '2026-01-31 14:46:45', 0),
(7, '::1', 'admin', '2026-01-31 14:47:10', 0),
(8, '::1', 'hinay', '2026-01-31 14:48:14', 1),
(9, '::1', 'Hinay', '2026-01-31 19:10:38', 1),
(10, '::1', 'Hinay', '2026-02-01 06:03:52', 0),
(11, '::1', 'Hinay', '2026-02-01 06:04:00', 1),
(12, '::1', 'Hinay', '2026-02-01 06:29:08', 1),
(13, '::1', 'Hinay', '2026-02-01 06:29:17', 1),
(14, '::1', 'Hinay', '2026-02-01 08:33:29', 1),
(15, '::1', 'Luspoc', '2026-02-01 16:26:44', 0),
(16, '::1', 'Luspoc', '2026-02-01 16:26:52', 0),
(17, '::1', 'hinay', '2026-02-01 16:27:29', 0),
(18, '::1', 'hinay', '2026-02-01 16:27:33', 0),
(19, '::1', 'hinay', '2026-02-01 16:27:47', 0),
(20, '::1', 'hinay', '2026-02-01 16:27:58', 0),
(21, '::1', 'admin', '2026-02-01 16:29:25', 0),
(22, '::1', 'admin', '2026-02-01 16:29:36', 0),
(23, '::1', 'admin', '2026-02-01 16:30:35', 0),
(24, '::1', 'admin', '2026-02-01 16:30:48', 0),
(25, '::1', 'admin', '2026-02-01 16:31:06', 0),
(26, '::1', 'Luspoc', '2026-02-01 16:33:42', 0),
(27, '::1', 'Admin', '2026-02-01 16:34:03', 0),
(28, '::1', 'admin', '2026-02-01 16:34:31', 0),
(29, '::1', 'admin', '2026-02-01 16:36:05', 0),
(30, '::1', 'admin', '2026-02-01 16:36:42', 0),
(31, '::1', 'Luspoc', '2026-02-01 23:14:50', 0),
(32, '::1', 'Admin', '2026-02-01 23:16:52', 0),
(33, '::1', 'Luspoc', '2026-02-01 23:29:49', 0),
(34, '::1', 'Luspoc', '2026-02-02 00:40:52', 1),
(35, '::1', 'Luspocss', '2026-02-02 00:42:14', 0),
(36, '::1', 'Hinay', '2026-02-02 00:43:36', 0),
(37, '::1', 'Luspoc', '2026-02-02 00:44:06', 1);

-- --------------------------------------------------------

--
-- Table structure for table `officers`
--

CREATE TABLE `officers` (
  `id` int(11) NOT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `rank` varchar(50) DEFAULT NULL,
  `class` enum('PA(RET)','PA','(Inf) PA','PA(RES)','1st Class','2nd Class','3rd Class','4th Class','5th Class') DEFAULT NULL,
  `position` varchar(100) NOT NULL,
  `contact_number` varchar(20) NOT NULL,
  `facebook_name` varchar(100) NOT NULL,
  `facebook_link` varchar(255) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `date_commissioned` date DEFAULT NULL,
  `specialization` text DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `order_number` int(11) DEFAULT 0,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_archived` tinyint(1) DEFAULT 0,
  `archived_at` timestamp NULL DEFAULT NULL,
  `archived_by` int(11) DEFAULT NULL,
  `archive_reason` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `officers`
--

INSERT INTO `officers` (`id`, `profile_picture`, `name`, `rank`, `class`, `position`, `contact_number`, `facebook_name`, `facebook_link`, `email`, `date_commissioned`, `specialization`, `bio`, `order_number`, `status`, `created_by`, `updated_by`, `created_at`, `updated_at`, `is_archived`, `archived_at`, `archived_by`, `archive_reason`) VALUES
(2, '69b4b58ae12f7_1773450634.jpg', 'Copy Hinay', 'Chief Master Sergeant', 'PA(RES)', 'Brigade Staff-6', '09104527634', 'svfsdvcsd', 'https://www.facebook.com/joshua.hinay.54', 'joshua.hinay@bisu.edu.ph', '2026-03-14', 'sdvvvsvsdv', 'dsvsdvsd', 1, 'active', 34, 34, '2026-03-13 19:13:00', '2026-03-22 13:28:49', 0, NULL, NULL, NULL),
(3, '69b4b5aab915c_1773450666.jpg', 'Daohog Melcin', 'Lieutenant Colonel', 'PA', 'Brigade Staff-7', '09104527634', 'sdcsdcdsc', 'https://www.facebook.com/joshua.hinay.54', 'joshua.hinay@bisu.edu.ph', '2026-03-14', 'sdcsdc', 'dscvsdcsdcsd', 0, 'active', 34, 34, '2026-03-13 19:23:16', '2026-03-22 13:28:49', 0, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `user_type` enum('cadet','admin') NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `password_resets`
--

INSERT INTO `password_resets` (`id`, `user_id`, `user_type`, `token`, `expires_at`, `used`, `created_at`) VALUES
(19, 52, 'cadet', 'f16bc0daf0fe03264aa25cf7f8bf96b8004d9bce3e927d23c9dc00e86c03410c', '2026-03-14 14:22:39', 0, '2026-03-14 05:22:39'),
(20, 34, 'admin', 'b1e9eacaa1243fe0fa622577a9cd08a98f7258ef7bc0119ff1fd39e45df4b44c', '2026-03-21 13:47:31', 0, '2026-03-14 05:47:31'),
(21, 1, 'admin', '4c8201bdf4360858ede126b3f37b1e5d710df04ddeac250596097cf8ff421018', '2026-03-21 18:56:24', 1, '2026-03-14 10:56:25');

-- --------------------------------------------------------

--
-- Table structure for table `password_reset_tokens`
--

CREATE TABLE `password_reset_tokens` (
  `id` int(11) NOT NULL,
  `email` varchar(100) NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `password_reset_tokens`
--

INSERT INTO `password_reset_tokens` (`id`, `email`, `token`, `expires_at`, `used`, `created_at`) VALUES
(36, 'sotiljoshua25@gmail.com', '262f58ac01a8a3930d7fadf90ca922d36d600a51effac78fad3258a7cf7d52ea', '2026-03-15 09:45:40', 0, '2026-03-15 00:45:40'),
(38, 'joshua.hinay@bisu.edu.ph', 'c04f9fd5cf20e9341253ea6841062069d500eeb6c3d0b06b17b56cae45904c9d', '2026-04-01 16:05:29', 0, '2026-04-01 07:05:29');

-- --------------------------------------------------------

--
-- Table structure for table `qr_scan_logs`
--

CREATE TABLE `qr_scan_logs` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `qr_type` enum('in','out') NOT NULL,
  `qr_hash` varchar(32) NOT NULL,
  `scan_time` datetime NOT NULL,
  `scanned_by_ip` varchar(45) DEFAULT NULL,
  `scan_result` enum('success','failed','expired','invalid') DEFAULT 'success',
  `error_message` text DEFAULT NULL,
  `user_agent` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `signature_settings`
--

CREATE TABLE `signature_settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `signature_settings`
--

INSERT INTO `signature_settings` (`id`, `setting_key`, `setting_value`, `updated_at`) VALUES
(1, 'admin_nco_name', 'Joshua Hinay, INF (PA)', '2026-04-01 03:20:54'),
(2, 'admin_nco_role', 'Admin NCO', '2026-04-01 00:30:54'),
(3, 'commandant_name', 'CPT JUUNNIEL V GELBOLINGO (INF) PA', '2026-04-01 00:30:54'),
(4, 'commandant_role', 'Commandant', '2026-04-01 00:30:54'),
(5, 'nstp_director_name', 'RONIE D CABAÑAS', '2026-04-01 00:30:54'),
(6, 'nstp_director_role', 'NSTP Director', '2026-04-01 00:30:54'),
(7, 'registrar_name', 'GLIA L CHATTO', '2026-04-01 02:52:27'),
(8, 'registrar_role', 'Campus Registrar Designate', '2026-04-01 00:30:54');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_role` (`role`);

--
-- Indexes for table `admin_activity_logs`
--
ALTER TABLE `admin_activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_admin_id` (`admin_id`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `admin_archives`
--
ALTER TABLE `admin_archives`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_deleted_at` (`deleted_at`),
  ADD KEY `idx_deleted_by` (`deleted_by`);

--
-- Indexes for table `admin_settings`
--
ALTER TABLE `admin_settings`
  ADD PRIMARY KEY (`admin_id`);

--
-- Indexes for table `admin_status_logs`
--
ALTER TABLE `admin_status_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `admin_id` (`admin_id`),
  ADD KEY `changed_by_admin_id` (`changed_by_admin_id`);

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_announcement_date` (`announcement_date`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_target_audience` (`target_audience`),
  ADD KEY `idx_priority` (`priority`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `announcement_read_logs`
--
ALTER TABLE `announcement_read_logs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_announcement_user` (`announcement_id`,`user_id`,`user_type`),
  ADD KEY `idx_announcement_id` (`announcement_id`),
  ADD KEY `idx_user` (`user_id`,`user_type`),
  ADD KEY `idx_read_at` (`read_at`);

--
-- Indexes for table `attendance_settings`
--
ALTER TABLE `attendance_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `cadet_accounts`
--
ALTER TABLE `cadet_accounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_platoon` (`platoon`),
  ADD KEY `idx_company` (`company`),
  ADD KEY `idx_course` (`course`);

--
-- Indexes for table `cadet_archives`
--
ALTER TABLE `cadet_archives`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `cadet_excuses`
--
ALTER TABLE `cadet_excuses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cadet_id` (`cadet_id`),
  ADD KEY `idx_cadet_excuses_status` (`status`),
  ADD KEY `idx_event_id` (`event_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_is_archived` (`is_archived`);

--
-- Indexes for table `cadet_status_logs`
--
ALTER TABLE `cadet_status_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cadet_id` (`cadet_id`),
  ADD KEY `changed_by_admin_id` (`changed_by_admin_id`);

--
-- Indexes for table `events`
--
ALTER TABLE `events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_event_date` (`event_date`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_created_by` (`created_by`),
  ADD KEY `idx_deleted_at` (`deleted_at`),
  ADD KEY `idx_deleted_by` (`deleted_by`);

--
-- Indexes for table `event_attendance`
--
ALTER TABLE `event_attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_event_cadet` (`event_id`,`cadet_id`),
  ADD KEY `idx_event_id` (`event_id`),
  ADD KEY `idx_cadet_id` (`cadet_id`),
  ADD KEY `idx_check_in_time` (`check_in_time`);

--
-- Indexes for table `event_attendance_summary`
--
ALTER TABLE `event_attendance_summary`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_event_cadet` (`event_id`,`cadet_id`),
  ADD KEY `cadet_id` (`cadet_id`),
  ADD KEY `idx_event_status` (`event_id`,`check_in_status`,`check_out_status`);

--
-- Indexes for table `event_qr_logs`
--
ALTER TABLE `event_qr_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_event_id` (`event_id`),
  ADD KEY `idx_is_active` (`is_active`),
  ADD KEY `idx_expires_at` (`expires_at`),
  ADD KEY `generated_by` (`generated_by`);

--
-- Indexes for table `excuse_action_logs`
--
ALTER TABLE `excuse_action_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `excuse_id` (`excuse_id`),
  ADD KEY `performed_by_admin_id` (`performed_by_admin_id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ip` (`ip_address`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_attempted_at` (`attempted_at`);

--
-- Indexes for table `officers`
--
ALTER TABLE `officers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_order` (`order_number`),
  ADD KEY `idx_archive` (`is_archived`),
  ADD KEY `idx_class` (`class`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `token` (`token`),
  ADD KEY `user_id` (`user_id`,`user_type`);

--
-- Indexes for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_token` (`token`),
  ADD KEY `idx_email` (`email`);

--
-- Indexes for table `qr_scan_logs`
--
ALTER TABLE `qr_scan_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `event_id` (`event_id`),
  ADD KEY `idx_qr_hash` (`qr_hash`),
  ADD KEY `idx_scan_time` (`scan_time`);

--
-- Indexes for table `signature_settings`
--
ALTER TABLE `signature_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=50;

--
-- AUTO_INCREMENT for table `admin_activity_logs`
--
ALTER TABLE `admin_activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=413;

--
-- AUTO_INCREMENT for table `admin_archives`
--
ALTER TABLE `admin_archives`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=60;

--
-- AUTO_INCREMENT for table `admin_status_logs`
--
ALTER TABLE `admin_status_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- AUTO_INCREMENT for table `announcement_read_logs`
--
ALTER TABLE `announcement_read_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attendance_settings`
--
ALTER TABLE `attendance_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `cadet_accounts`
--
ALTER TABLE `cadet_accounts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=107;

--
-- AUTO_INCREMENT for table `cadet_archives`
--
ALTER TABLE `cadet_archives`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `cadet_excuses`
--
ALTER TABLE `cadet_excuses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=32;

--
-- AUTO_INCREMENT for table `cadet_status_logs`
--
ALTER TABLE `cadet_status_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=220;

--
-- AUTO_INCREMENT for table `events`
--
ALTER TABLE `events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=54;

--
-- AUTO_INCREMENT for table `event_attendance`
--
ALTER TABLE `event_attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=256;

--
-- AUTO_INCREMENT for table `event_attendance_summary`
--
ALTER TABLE `event_attendance_summary`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=143;

--
-- AUTO_INCREMENT for table `event_qr_logs`
--
ALTER TABLE `event_qr_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=75;

--
-- AUTO_INCREMENT for table `excuse_action_logs`
--
ALTER TABLE `excuse_action_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=38;

--
-- AUTO_INCREMENT for table `officers`
--
ALTER TABLE `officers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=39;

--
-- AUTO_INCREMENT for table `qr_scan_logs`
--
ALTER TABLE `qr_scan_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `signature_settings`
--
ALTER TABLE `signature_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admin_archives`
--
ALTER TABLE `admin_archives`
  ADD CONSTRAINT `admin_archives_ibfk_1` FOREIGN KEY (`deleted_by`) REFERENCES `admins` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `admin_settings`
--
ALTER TABLE `admin_settings`
  ADD CONSTRAINT `fk_admin_settings_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `admin_status_logs`
--
ALTER TABLE `admin_status_logs`
  ADD CONSTRAINT `admin_status_logs_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `admin_status_logs_ibfk_2` FOREIGN KEY (`changed_by_admin_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `announcements_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `announcement_read_logs`
--
ALTER TABLE `announcement_read_logs`
  ADD CONSTRAINT `announcement_read_logs_ibfk_1` FOREIGN KEY (`announcement_id`) REFERENCES `announcements` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `cadet_accounts`
--
ALTER TABLE `cadet_accounts`
  ADD CONSTRAINT `cadet_accounts_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`);

--
-- Constraints for table `cadet_excuses`
--
ALTER TABLE `cadet_excuses`
  ADD CONSTRAINT `cadet_excuses_ibfk_1` FOREIGN KEY (`cadet_id`) REFERENCES `cadet_accounts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `cadet_excuses_ibfk_2` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `cadet_status_logs`
--
ALTER TABLE `cadet_status_logs`
  ADD CONSTRAINT `cadet_status_logs_ibfk_1` FOREIGN KEY (`cadet_id`) REFERENCES `cadet_accounts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `cadet_status_logs_ibfk_2` FOREIGN KEY (`changed_by_admin_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `events`
--
ALTER TABLE `events`
  ADD CONSTRAINT `events_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_events_deleted_by` FOREIGN KEY (`deleted_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `event_attendance`
--
ALTER TABLE `event_attendance`
  ADD CONSTRAINT `event_attendance_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `event_attendance_ibfk_2` FOREIGN KEY (`cadet_id`) REFERENCES `cadet_accounts` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `event_attendance_summary`
--
ALTER TABLE `event_attendance_summary`
  ADD CONSTRAINT `event_attendance_summary_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `event_attendance_summary_ibfk_2` FOREIGN KEY (`cadet_id`) REFERENCES `cadet_accounts` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `event_qr_logs`
--
ALTER TABLE `event_qr_logs`
  ADD CONSTRAINT `event_qr_logs_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `event_qr_logs_ibfk_2` FOREIGN KEY (`generated_by`) REFERENCES `admins` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `excuse_action_logs`
--
ALTER TABLE `excuse_action_logs`
  ADD CONSTRAINT `excuse_action_logs_ibfk_1` FOREIGN KEY (`excuse_id`) REFERENCES `cadet_excuses` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `excuse_action_logs_ibfk_2` FOREIGN KEY (`performed_by_admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `qr_scan_logs`
--
ALTER TABLE `qr_scan_logs`
  ADD CONSTRAINT `qr_scan_logs_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
