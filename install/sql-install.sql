-- phpMyAdmin SQL Dump
-- version 5.2.1deb1+deb12u1
-- https://www.phpmyadmin.net/
--
-- Хост: localhost:3306
-- Время создания: Июн 17 2026 г., 01:00
-- Версия сервера: 10.11.14-MariaDB-0+deb12u2
-- Версия PHP: 8.2.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- База данных: `mortal_prox1`
--

-- --------------------------------------------------------

--
-- Структура таблицы `backup_logs`
--

CREATE TABLE `backup_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `filename` varchar(255) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `backup_schedules`
--

CREATE TABLE `backup_schedules` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `schedule_type` enum('daily','weekly','monthly','hourly') NOT NULL,
  `schedule_time` time DEFAULT NULL,
  `schedule_day` int(11) DEFAULT NULL,
  `backup_type` enum('full','files','db') NOT NULL DEFAULT 'full',
  `is_active` tinyint(1) DEFAULT 1,
  `last_run` datetime DEFAULT NULL,
  `next_run` datetime DEFAULT NULL,
  `keep_count` int(11) DEFAULT 10,
  `comment` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `balance_history`
--

CREATE TABLE `balance_history` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `operation_type` enum('payment','bonus','withdrawal','correction') NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `cluster_logs`
--

CREATE TABLE `cluster_logs` (
  `id` int(11) NOT NULL,
  `cluster_id` int(11) NOT NULL,
  `action` varchar(50) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `docs`
--

CREATE TABLE `docs` (
  `id` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `content` longtext NOT NULL,
  `excerpt` text DEFAULT NULL,
  `meta_keywords` text DEFAULT NULL,
  `meta_description` text DEFAULT NULL,
  `author_id` int(11) NOT NULL,
  `editor_id` int(11) DEFAULT NULL,
  `status` enum('draft','published','archived') DEFAULT 'draft',
  `view_count` int(11) DEFAULT 0,
  `is_featured` tinyint(1) DEFAULT 0,
  `is_pinned` tinyint(1) DEFAULT 0,
  `allow_comments` tinyint(1) DEFAULT 1,
  `version` int(11) DEFAULT 1,
  `last_version_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `published_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Дамп данных таблицы `docs`
--

INSERT INTO `docs` (`id`, `category_id`, `title`, `slug`, `content`, `excerpt`, `meta_keywords`, `meta_description`, `author_id`, `editor_id`, `status`, `view_count`, `is_featured`, `is_pinned`, `allow_comments`, `version`, `last_version_id`, `created_at`, `updated_at`, `published_at`) VALUES
(1, 8, 'Как применить обновление', 'r', '\r\n                                            ', '', '', '', 1, NULL, 'draft', 1, 0, 0, 1, 1, NULL, '2025-12-22 01:28:12', '2025-12-22 01:28:13', NULL),
(3, 1, 'Как применить обновление', 'update', 'Для применения обновления панели нужно&nbsp;', '', '', '', 1, NULL, 'draft', 1, 0, 0, 1, 1, NULL, '2025-12-22 01:29:02', '2025-12-22 01:29:02', NULL),
(14, 8, 'Как применить обновление панели', 'k', '\r\n                                            ', '', '', '', 1, NULL, 'draft', 1, 0, 0, 1, 1, NULL, '2025-12-22 01:46:40', '2025-12-22 01:46:40', NULL),
(15, 8, 'Как применить обновление панели', 'kakprimenitobnovleniepaneli', '\r\n                                            ', '', '', '', 1, NULL, 'draft', 1, 0, 0, 1, 1, NULL, '2025-12-22 01:46:57', '2025-12-22 01:46:57', NULL),
(16, 8, 'Как применить обновление панели', 'kakprimenitobnovleniepaneli1', '\r\n                        <p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">Для применения обновления панели нужно <br>1. В папку с номером релиза выше чем существующая поместить в admin/updates</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\"><br>2. Проверить что содержимое папки обновления содержит папку files в ней лежат папки с путями которые будет обновлены, в корне номерной папки если есть файл sql то будет обновлены таблицы в БД</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\"><br></span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">3. Перейти в админ панели в меню обновления через иконку в шапке, если все сделано правильно система увидит обновление и будет возможно применить его</span></p>\r\n                                                                ', 'Обновление панели', '', '', 1, 1, 'published', 8, 0, 0, 0, 8, NULL, '2025-12-22 01:47:24', '2025-12-22 01:50:17', '2025-12-22 01:47:24');

-- --------------------------------------------------------

--
-- Структура таблицы `doc_bookmarks`
--

CREATE TABLE `doc_bookmarks` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `doc_id` int(11) NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `doc_categories`
--

CREATE TABLE `doc_categories` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `icon` varchar(50) DEFAULT 'fa-file',
  `color` varchar(20) DEFAULT '#00bcd4',
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Дамп данных таблицы `doc_categories`
--

INSERT INTO `doc_categories` (`id`, `name`, `slug`, `description`, `parent_id`, `icon`, `color`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Основное', 'getting-started', 'Начало работы с платформой', NULL, 'fa-rocket', '#00bcd4', 1, 1, '2025-12-21 10:05:53', '2025-12-21 10:05:53'),
(2, 'Виртуальные машины', 'virtual-machines', 'Управление виртуальными машинами', NULL, 'fa-server', '#2196f3', 2, 1, '2025-12-21 10:05:53', '2025-12-21 10:05:53'),
(3, 'Сеть', 'networking', 'Настройка сети и безопасности', NULL, 'fa-network-wired', '#4caf50', 3, 1, '2025-12-21 10:05:53', '2025-12-21 10:05:53'),
(4, 'Хранение данных', 'storage', 'Работа с дисками и хранилищем', NULL, 'fa-hdd', '#ff9800', 4, 1, '2025-12-21 10:05:53', '2025-12-21 10:05:53'),
(5, 'Безопасность', 'security', 'Настройка безопасности', NULL, 'fa-shield-alt', '#f44336', 5, 1, '2025-12-21 10:05:53', '2025-12-21 10:05:53'),
(6, 'API', 'api', 'Работа с API', NULL, 'fa-code', '#9c27b0', 6, 1, '2025-12-21 10:05:53', '2025-12-21 10:05:53'),
(7, 'FAQ', 'faq', 'Часто задаваемые вопросы', NULL, 'fa-question-circle', '#607d8b', 7, 1, '2025-12-21 10:05:53', '2025-12-21 10:05:53'),
(8, 'Обновления', 'changelog', 'История изменений и обновлений', NULL, 'fa-history', '#795548', 8, 1, '2025-12-21 10:05:53', '2025-12-21 10:05:53');

-- --------------------------------------------------------

--
-- Структура таблицы `doc_comments`
--

CREATE TABLE `doc_comments` (
  `id` int(11) NOT NULL,
  `doc_id` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `content` text NOT NULL,
  `is_admin` tinyint(1) DEFAULT 0,
  `is_resolved` tinyint(1) DEFAULT 0,
  `likes` int(11) DEFAULT 0,
  `dislikes` int(11) DEFAULT 0,
  `is_approved` tinyint(1) DEFAULT 1,
  `reported_count` int(11) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `doc_ratings`
--

CREATE TABLE `doc_ratings` (
  `id` int(11) NOT NULL,
  `doc_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `rating` tinyint(4) NOT NULL CHECK (`rating` >= 1 and `rating` <= 5),
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `doc_searches`
--

CREATE TABLE `doc_searches` (
  `id` int(11) NOT NULL,
  `query` varchar(255) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `results_count` int(11) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `doc_statistics`
--

CREATE TABLE `doc_statistics` (
  `id` int(11) NOT NULL,
  `doc_id` int(11) NOT NULL,
  `view_date` date NOT NULL,
  `view_count` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Дамп данных таблицы `doc_statistics`
--

INSERT INTO `doc_statistics` (`id`, `doc_id`, `view_date`, `view_count`) VALUES
(1, 1, '2025-12-22', 1),
(2, 3, '2025-12-22', 1),
(3, 14, '2025-12-22', 1),
(4, 15, '2025-12-22', 1),
(5, 16, '2025-12-22', 8);

-- --------------------------------------------------------

--
-- Структура таблицы `doc_tags`
--

CREATE TABLE `doc_tags` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `slug` varchar(50) NOT NULL,
  `color` varchar(20) DEFAULT '#6c757d',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Дамп данных таблицы `doc_tags`
--

INSERT INTO `doc_tags` (`id`, `name`, `slug`, `color`, `created_at`) VALUES
(1, 'Начало работы', 'getting-started', '#00bcd4', '2025-12-21 10:05:53'),
(2, 'VM', 'vm', '#2196f3', '2025-12-21 10:05:53'),
(3, 'Windows', 'windows', '#0078d7', '2025-12-21 10:05:53'),
(4, 'Linux', 'linux', '#f05133', '2025-12-21 10:05:53'),
(5, 'Сеть', 'networking', '#4caf50', '2025-12-21 10:05:53'),
(6, 'Безопасность', 'security', '#f44336', '2025-12-21 10:05:53'),
(7, 'API', 'api', '#9c27b0', '2025-12-21 10:05:53'),
(8, 'База данных', 'database', '#ff9800', '2025-12-21 10:05:53'),
(9, 'Резервное копирование', 'backup', '#795548', '2025-12-21 10:05:53'),
(10, 'Мониторинг', 'monitoring', '#607d8b', '2025-12-21 10:05:53');

-- --------------------------------------------------------

--
-- Структура таблицы `doc_tag_relations`
--

CREATE TABLE `doc_tag_relations` (
  `doc_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `doc_versions`
--

CREATE TABLE `doc_versions` (
  `id` int(11) NOT NULL,
  `doc_id` int(11) NOT NULL,
  `version` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `content` longtext NOT NULL,
  `excerpt` text DEFAULT NULL,
  `author_id` int(11) NOT NULL,
  `change_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Дамп данных таблицы `doc_versions`
--

INSERT INTO `doc_versions` (`id`, `doc_id`, `version`, `title`, `content`, `excerpt`, `author_id`, `change_reason`, `created_at`) VALUES
(1, 16, 2, 'Как применить обновление панели', '\r\n                        <p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">Для применения обновления панели нужно папку с номером релиза выше чем существующая поместить в admin/updates<br>проверить что содержимое папки обновления содержит папку files в ней лежат папки с путями которые будет обновлены, в корне номерной папки если есть файл sql то будет обновлены таблицы в БД, потом перейти в админ панели в меню обновления через иконку в шапке, если все сделано правильно система увидит обновление и будет возможно применить его</span></p>\r\n                                                                ', 'Обновление панели', 1, 'Редактирование', '2025-12-22 01:48:19'),
(2, 16, 3, 'Как применить обновление панели', '\r\n                        <p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">Для применения обновления панели нужно <br>1. В папку с номером релиза выше чем существующая поместить в admin/updates<br>проверить что содержимое папки обновления содержит папку files в ней лежат папки с путями которые будет обновлены, в корне номерной папки если есть файл sql то будет обновлены таблицы в БД, потом перейти в админ панели в меню обновления через иконку в шапке, если все сделано правильно система увидит обновление и будет возможно применить его</span></p>\r\n                                                                ', 'Обновление панели', 1, 'Редактирование', '2025-12-22 01:48:32'),
(3, 16, 4, 'Как применить обновление панели', '\r\n                        <p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">Для применения обновления панели нужно <br>1. В папку с номером релиза выше чем существующая поместить в admin/updates</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\"><br>2. Проверить что содержимое папки обновления содержит папку files в ней лежат папки с путями которые будет обновлены, в корне номерной папки если есть файл sql то будет обновлены таблицы в БД, потом перейти в админ панели в меню обновления через иконку в шапке, если все сделано правильно система увидит обновление и будет возможно применить его</span></p>\r\n                                                                ', 'Обновление панели', 1, 'Редактирование', '2025-12-22 01:48:50'),
(4, 16, 5, 'Как применить обновление панели', '\r\n                        <p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">Для применения обновления панели нужно <br>1. В папку с номером релиза выше чем существующая поместить в admin/updates</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\"><br>2. Проверить что содержимое папки обновления содержит папку files в ней лежат папки с путями которые будет обновлены, в корне номерной папки если есть файл sql то будет обновлены таблицы в БД,&nbsp;</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">3. Перейти в админ панели в меню обновления через иконку в шапке, если все сделано правильно система увидит обновление и будет возможно применить его</span></p>\r\n                                                                ', 'Обновление панели', 1, 'Редактирование', '2025-12-22 01:49:11'),
(5, 16, 6, 'Как применить обновление панели', '\r\n                        <p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">Для применения обновления панели нужно <br>1. В папку с номером релиза выше чем существующая поместить в admin/updates</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\"><br>2. Проверить что содержимое папки обновления содержит папку files в ней лежат папки с путями которые будет обновлены, в корне номерной папки если есть файл sql то будет обновлены таблицы в БД,&nbsp;</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">3. Перейти в админ панели в меню обновления через иконку в шапке, если все сделано правильно система увидит обновление и будет возможно применить его</span></p>\r\n                                                                ', 'Обновление панели', 1, 'Редактирование', '2025-12-22 01:49:23'),
(6, 16, 7, 'Как применить обновление панели', '\r\n                        <p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">Для применения обновления панели нужно <br>1. В папку с номером релиза выше чем существующая поместить в admin/updates</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\"><br>2. Проверить что содержимое папки обновления содержит папку files в ней лежат папки с путями которые будет обновлены, в корне номерной папки если есть файл sql то будет обновлены таблицы в БД</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\"><br></span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">3. Перейти в админ панели в меню обновления через иконку в шапке, если все сделано правильно система увидит обновление и будет возможно применить его</span></p>\r\n                                                                ', 'Обновление панели', 1, 'Редактирование', '2025-12-22 01:50:15'),
(7, 16, 8, 'Как применить обновление панели', '\r\n                        <p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">Для применения обновления панели нужно <br>1. В папку с номером релиза выше чем существующая поместить в admin/updates</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\"><br>2. Проверить что содержимое папки обновления содержит папку files в ней лежат папки с путями которые будет обновлены, в корне номерной папки если есть файл sql то будет обновлены таблицы в БД</span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\"><br></span></p><p class=\"p1\" style=\"margin: 0px; font-variant-numeric: normal; font-variant-east-asian: normal; font-variant-alternates: normal; font-size-adjust: none; font-kerning: auto; font-optical-sizing: auto; font-feature-settings: normal; font-variation-settings: normal; font-variant-position: normal; font-variant-emoji: normal; font-stretch: normal; line-height: normal; font-family: Helvetica; color: rgb(25, 28, 31); -webkit-text-stroke-color: rgb(25, 28, 31); background-color: rgb(246, 247, 249);\"><span class=\"s1\" style=\"font-kerning: none;\">3. Перейти в админ панели в меню обновления через иконку в шапке, если все сделано правильно система увидит обновление и будет возможно применить его</span></p>\r\n                                                                ', 'Обновление панели', 1, 'Редактирование', '2025-12-22 01:50:17');

-- --------------------------------------------------------

--
-- Структура таблицы `features`
--

CREATE TABLE `features` (
  `id` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `icon` varchar(50) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `sort_order` int(11) DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Дамп данных таблицы `features`
--

INSERT INTO `features` (`id`, `title`, `description`, `icon`, `is_active`, `created_at`, `sort_order`, `updated_at`) VALUES
(1, 'Автоматическое масштабирование', 'Увеличивайте ресурсы вашего сервера в один клик', 'fas fa-expand', 1, '2025-04-08 06:16:37', 0, '2025-12-13 06:23:26'),
(2, 'Ежедневные бэкапы', 'Автоматическое резервное копирование данных каждый день', 'fas fa-database', 1, '2025-04-08 06:16:37', 0, '2025-12-13 06:23:26'),
(3, 'Круглосуточная поддержка', 'Наша команда поддержки доступна 24/7', 'fas fa-headset', 1, '2025-04-08 06:16:37', 0, '2025-12-13 06:23:26'),
(4, 'DDoS защита', 'Защита от распределенных атак любого уровня', 'fas fa-shield-alt', 1, '2025-04-08 06:16:37', 0, '2025-12-13 06:23:26'),
(5, 'Быстрое развертывание', 'Новый сервер за 60 секунд', 'fas fa-rocket', 1, '2025-04-08 06:16:37', 0, '2025-12-13 06:23:26'),
(6, 'Гибкая тарификация', 'Оплачивайте только используемые ресурсы', 'fas fa-calculator', 1, '2025-04-08 06:16:37', 0, '2025-12-13 06:23:26');

-- --------------------------------------------------------

--
-- Структура таблицы `legal_entity_info`
--

CREATE TABLE `legal_entity_info` (
  `id` int(11) NOT NULL,
  `company_name` varchar(255) NOT NULL,
  `legal_address` text NOT NULL,
  `tax_number` varchar(50) NOT NULL,
  `registration_number` varchar(50) NOT NULL,
  `bank_name` varchar(255) NOT NULL,
  `bank_account` varchar(50) NOT NULL,
  `bic` varchar(50) NOT NULL,
  `director_name` varchar(255) NOT NULL,
  `director_position` varchar(255) NOT NULL,
  `contact_phone` varchar(50) NOT NULL,
  `contact_email` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `lxc_metrics`
--

CREATE TABLE `lxc_metrics` (
  `id` int(11) NOT NULL,
  `vm_id` int(11) NOT NULL,
  `timestamp` datetime NOT NULL,
  `cpu_usage` decimal(5,2) NOT NULL COMMENT 'CPU usage in %',
  `mem_usage` decimal(10,2) NOT NULL COMMENT 'Memory usage in GB',
  `mem_total` decimal(10,2) NOT NULL COMMENT 'Total memory in GB',
  `net_in` decimal(10,2) NOT NULL COMMENT 'Network in (Mbit/s)',
  `net_out` decimal(10,2) NOT NULL COMMENT 'Network out (Mbit/s)',
  `disk_read` decimal(10,2) NOT NULL COMMENT 'Disk read (MB/s)',
  `disk_write` decimal(10,2) NOT NULL COMMENT 'Disk write (MB/s)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `metrics_logs`
--

CREATE TABLE `metrics_logs` (
  `id` int(11) NOT NULL,
  `type` enum('info','warning','error') NOT NULL DEFAULT 'info',
  `message` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `node_checks`
--

CREATE TABLE `node_checks` (
  `id` int(11) NOT NULL,
  `node_id` int(11) NOT NULL,
  `check_type` enum('full','scheduled','manual') DEFAULT 'scheduled',
  `status` enum('online','offline','warning') DEFAULT 'online',
  `response_time` decimal(10,2) DEFAULT 0.00,
  `details` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `node_stats`
--

CREATE TABLE `node_stats` (
  `id` int(11) NOT NULL,
  `node_id` int(11) NOT NULL,
  `cluster_name` varchar(255) NOT NULL,
  `node_name` varchar(255) NOT NULL,
  `cpu_usage` float NOT NULL,
  `ram_usage` float NOT NULL,
  `ram_total` int(11) NOT NULL,
  `network_rx_bytes` bigint(20) NOT NULL,
  `network_tx_bytes` bigint(20) NOT NULL,
  `created_at` datetime NOT NULL,
  `network_rx_mbits` decimal(10,2) DEFAULT 0.00,
  `network_tx_mbits` decimal(10,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `password_resets`
--

CREATE TABLE `password_resets` (
  `email` varchar(255) NOT NULL,
  `token` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `control_word` varchar(50) DEFAULT NULL,
  `status` enum('pending','completed','failed') DEFAULT 'pending',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `payment_method` varchar(20) DEFAULT NULL COMMENT 'Метод оплаты (sbp, card, invoice)',
  `invoice_number` varchar(50) DEFAULT NULL COMMENT 'Номер счета для оплаты',
  `paid_at` datetime DEFAULT NULL COMMENT 'Дата и время оплаты',
  `cancelled_at` datetime DEFAULT NULL,
  `topup_fingerprint` char(64) DEFAULT NULL,
  `payment_proof` varchar(255) DEFAULT NULL COMMENT 'Ссылка на подтверждение оплаты'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------


-- --------------------------------------------------------

--
-- Структура таблицы `promotions`
--

CREATE TABLE `promotions` (
  `id` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `sort_order` int(11) DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Дамп данных таблицы `promotions`
--

INSERT INTO `promotions` (`id`, `title`, `description`, `image`, `is_active`, `start_date`, `end_date`, `created_at`, `sort_order`, `updated_at`) VALUES
(1, 'Скидка 10% новым клиентам', 'Закажите любой тариф и получите скидку 10% на первый месяц', 'https://avatars.mds.yandex.net/i?id=72f879f2b6016f5d572ed5aed474d7c11fe4eba8-9246177-images-thumbs&n=13', 1, '2025-04-12', '2025-12-30', '2025-04-08 06:16:37', 0, '2025-12-16 03:54:47'),
(2, 'Бесплатный перенос сервера', 'Переносим ваш сервер от другого провайдера бесплатно', 'https://sovross.ru/wp-content/uploads/2025/01/unnamed-1.png', 1, '2025-04-12', '2025-12-30', '2025-04-08 06:16:37', 0, '2025-12-13 06:23:26'),
(3, '2 месяца в подарок', 'При оплате годового тарифа получите 2 дополнительных месяца', 'https://avatars.mds.yandex.net/get-tycoon/10238194/2a0000018f3de51bbdb2b48e77a92995e0b2/priority-promotion', 1, '2025-04-12', '2025-12-30', '2025-04-08 06:16:37', 0, '2025-12-13 06:23:26'),
(5, 'test', 'test', '', 1, '2025-12-17', '2025-12-18', '2025-12-17 02:18:45', 0, '2025-12-17 02:18:45');

-- --------------------------------------------------------

--
-- Структура таблицы `proxmox_clusters`
--

CREATE TABLE `proxmox_clusters` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `enable_auto_healing` tinyint(1) DEFAULT 1,
  `enable_vm_migration` tinyint(1) DEFAULT 1,
  `max_vms_per_node` int(11) DEFAULT 50,
  `load_balancing_threshold` int(11) DEFAULT 80,
  `maintenance_mode` tinyint(1) DEFAULT 0,
  `allowed_user_ids` text DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `proxmox_nodes`
--

CREATE TABLE `proxmox_nodes` (
  `id` int(11) NOT NULL,
  `cluster_id` int(11) NOT NULL,
  `node_name` varchar(50) NOT NULL,
  `hostname` varchar(255) NOT NULL,
  `api_port` int(11) DEFAULT 8006,
  `ssh_port` int(11) DEFAULT 22,
  `username` varchar(100) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `description` text DEFAULT NULL,
  `status` enum('online','offline','unknown') DEFAULT 'unknown',
  `last_check` timestamp NULL DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `enforce_resource_capacity` tinyint(1) NOT NULL DEFAULT 0,
  `setup_state` varchar(16) NOT NULL DEFAULT 'pending',
  `setup_message` varchar(255) DEFAULT NULL,
  `setup_at` datetime DEFAULT NULL,
  `available_for_users` tinyint(1) DEFAULT 1,
  `l3vpn_bridge` varchar(15) DEFAULT NULL,
  `is_cluster_master` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Флаг главной ноды кластера',
  `ip` varchar(45) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `proxmox_tickets`
--

CREATE TABLE `proxmox_tickets` (
  `node_id` int(11) NOT NULL,
  `ticket` text NOT NULL,
  `csrf_token` text NOT NULL,
  `expires_at` datetime NOT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `resource_prices`
--

CREATE TABLE `resource_prices` (
  `id` int(11) NOT NULL,
  `price_per_hour_cpu` decimal(10,6) NOT NULL DEFAULT 0.001000,
  `price_per_hour_ram` decimal(10,6) NOT NULL DEFAULT 0.000010,
  `price_per_hour_disk` decimal(10,6) NOT NULL DEFAULT 0.000050,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `price_per_hour_lxc_cpu` decimal(10,6) NOT NULL DEFAULT 0.000800 COMMENT 'Цена за 1 vCPU/час для LXC',
  `price_per_hour_lxc_ram` decimal(10,6) NOT NULL DEFAULT 0.000008 COMMENT 'Цена за 1 MB RAM/час для LXC',
  `price_per_hour_lxc_disk` decimal(10,6) NOT NULL DEFAULT 0.000030 COMMENT 'Цена за 1 GB Disk/час для LXC'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Дамп данных таблицы `resource_prices`
--

INSERT INTO `resource_prices` (`id`, `price_per_hour_cpu`, `price_per_hour_ram`, `price_per_hour_disk`, `updated_at`, `price_per_hour_lxc_cpu`, `price_per_hour_lxc_ram`, `price_per_hour_lxc_disk`) VALUES
(1, 0.900000, 0.000300, 0.013500, '2025-12-17 01:27:04', 0.450800, 0.000158, 0.000030);

-- --------------------------------------------------------

--
-- Структура таблицы `smtp_settings`
--

CREATE TABLE `smtp_settings` (
  `id` int(11) NOT NULL,
  `host` varchar(255) NOT NULL DEFAULT 'smtp.mail.ru',
  `port` int(11) NOT NULL DEFAULT 465,
  `user` varchar(255) NOT NULL,
  `pass` varchar(255) NOT NULL,
  `from_email` varchar(255) NOT NULL,
  `from_name` varchar(255) NOT NULL DEFAULT 'HomeVlad Cloud Support',
  `secure` enum('ssl','tls') NOT NULL DEFAULT 'ssl',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `system_updates`
--

CREATE TABLE `system_updates` (
  `id` int(11) NOT NULL,
  `version` varchar(64) NOT NULL,
  `applied_at` timestamp NULL DEFAULT current_timestamp(),
  `update_type` enum('upgrade','downgrade','patch') DEFAULT 'upgrade',
  `description` text DEFAULT NULL,
  `success` tinyint(1) DEFAULT 1,
  `error_message` text DEFAULT NULL,
  `backup_path` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `system_versions`
--

CREATE TABLE `system_versions` (
  `id` int(11) NOT NULL,
  `version` varchar(64) NOT NULL,
  `release_date` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `system_versions`
--

INSERT INTO `system_versions` (`id`, `version`, `release_date`, `description`, `created_at`) VALUES
(1, '2.5.1-beta3', '2025-12-11', 'Initial system version', '2025-12-11 06:39:39'),
(6, '2.5.1-beta4', '2026-06-10', '', '2026-06-10 03:52:39');

-- --------------------------------------------------------

--
-- Структура таблицы `tariffs`
--

CREATE TABLE `tariffs` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `cpu` int(11) NOT NULL,
  `ram` int(11) NOT NULL,
  `disk` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `traffic` varchar(50) DEFAULT NULL,
  `backups` varchar(50) DEFAULT NULL,
  `support` varchar(50) DEFAULT NULL,
  `is_popular` tinyint(1) DEFAULT 0,
  `description` text DEFAULT NULL,
  `os_type` enum('linux','windows') NOT NULL DEFAULT 'linux' COMMENT 'Тип операционной системы: linux или windows',
  `price_per_hour_cpu` decimal(10,4) DEFAULT 0.0000,
  `price_per_hour_ram` decimal(10,4) DEFAULT 0.0000,
  `price_per_hour_disk` decimal(10,4) DEFAULT 0.0000,
  `is_custom` tinyint(1) DEFAULT 0 COMMENT 'Является ли тариф кастомным (с почасовой оплатой)',
  `vm_type` enum('qemu','lxc') NOT NULL DEFAULT 'qemu' COMMENT 'Для какого типа VM предназначен тариф',
  `sort_order` int(11) DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Дамп данных таблицы `tariffs`
--

INSERT INTO `tariffs` (`id`, `name`, `cpu`, `ram`, `disk`, `price`, `is_active`, `created_at`, `traffic`, `backups`, `support`, `is_popular`, `description`, `os_type`, `price_per_hour_cpu`, `price_per_hour_ram`, `price_per_hour_disk`, `is_custom`, `vm_type`, `sort_order`, `updated_at`) VALUES
(4, 'Start', 1, 1024, 20, 1300.00, 1, '2025-04-04 02:16:29', '500 GB', 'Еженедельные бэкапы', 'Только критические запросы', 0, '', 'linux', 0.0000, 0.0000, 0.0000, 0, 'qemu', 0, '2025-12-13 06:23:26'),
(5, 'Basic', 2, 2048, 40, 2500.00, 1, '2025-04-04 02:16:51', '1 ТБ', 'Еженедельные бэкапы', 'Техническая поддержка', 1, '', 'linux', 0.0000, 0.0001, 0.0000, 0, 'qemu', 0, '2025-12-13 06:23:26'),
(6, 'Pro', 4, 4096, 80, 5100.00, 1, '2025-04-04 02:17:11', '2 ТБ', 'Ежедневные бэкапы', 'Техническая поддержка', 0, '', 'windows', 0.0000, 0.0000, 0.0000, 0, 'qemu', 0, '2025-12-13 06:23:26'),
(7, 'Business', 8, 16384, 100, 11000.00, 1, '2025-04-04 07:02:29', '3 ТБ', 'Ежедневные бэкапы', 'Премиальная поддержка', 0, '', 'linux', 0.0000, 0.0000, 0.0000, 0, 'qemu', 0, '2025-12-13 06:23:26'),
(8, 'Ultimate', 6, 32768, 250, 16000.00, 1, '2025-04-08 06:12:27', '5 ТБ', 'Ежедневные бэкапы', 'Премиальная поддержка', 0, '', 'linux', 0.0000, 0.0000, 0.0000, 0, 'qemu', 0, '2025-12-13 06:23:26'),
(12, 'Свой', 3, 2048, 17, 3073.82, 1, '2025-04-13 11:18:23', '', '', '', 0, '', 'linux', 0.8100, 0.0080, 0.0400, 1, 'qemu', 0, '2025-12-13 06:23:26'),
(13, 'Свой', 1, 2048, 13, 1606.75, 1, '2025-04-15 04:44:20', '', '', '', 0, '', 'linux', 0.9100, 0.0051, 0.0300, 1, 'qemu', 0, '2025-12-13 06:23:26'),
(14, 'Свой', 1, 512, 3, 816.91, 1, '2025-04-16 06:34:40', NULL, NULL, NULL, 0, NULL, 'linux', 0.0000, 0.0000, 0.0000, 1, 'qemu', 0, '2025-12-13 06:23:26'),
(15, 'Promo', 1, 1024, 10, 150.00, 1, '2025-04-16 06:52:01', '100 ГБ', 'Нет', 'Нет', 0, 'Промо тариф', 'linux', 0.1285, 0.0000, 0.0039, 0, 'qemu', 0, '2025-12-13 06:23:26'),
(17, 'test2', 1, 512, 10, 50.00, 1, '2025-04-20 06:00:30', '', '', '', 0, '', '', 0.0001, 0.0000, 0.0000, 1, 'qemu', 0, '2025-12-13 06:23:26'),
(20, 'Linux-1-1-10', 1, 1024, 10, 150.00, 1, '2025-04-22 07:06:37', '', '', '', 0, '', '', 0.0300, 0.0005, 0.0200, 1, 'lxc', 0, '2025-12-13 06:23:26'),
(22, 'Свой', 1, 1536, 15, 499.64, 1, '2025-04-22 09:05:32', NULL, NULL, NULL, 0, NULL, 'linux', 0.0000, 0.0000, 0.0000, 1, 'lxc', 0, '2025-12-13 06:23:26'),
(26, 'Свой', 1, 1024, 20, 441.50, 1, '2025-04-22 09:56:26', NULL, NULL, NULL, 0, NULL, 'linux', 0.0000, 0.0000, 0.0000, 1, 'lxc', 0, '2025-12-13 06:23:26'),
(27, 'Свой', 1, 2048, 10, 557.77, 1, '2025-04-27 03:45:03', NULL, NULL, NULL, 0, NULL, 'linux', 0.0000, 0.0000, 0.0000, 1, 'lxc', 0, '2025-12-13 06:23:26'),
(28, 'Свой', 2, 2048, 20, 882.56, 1, '2025-04-27 08:50:10', NULL, NULL, NULL, 0, NULL, 'linux', 0.0000, 0.0000, 0.0000, 1, 'lxc', 0, '2025-12-13 06:23:26'),
(34, 'Свой', 2, 2048, 30, 2029.97, 1, '2025-05-01 10:11:42', NULL, NULL, NULL, 0, NULL, 'linux', 0.0000, 0.0000, 0.0000, 1, 'qemu', 0, '2025-12-13 06:23:26'),
(35, 'Свой', 1, 2048, 15, 557.88, 1, '2025-12-09 04:41:22', NULL, NULL, NULL, 0, NULL, 'linux', 0.0000, 0.0000, 0.0000, 1, 'lxc', 0, '2025-12-13 06:23:26'),
(36, 'test3', 1, 512, 15, 101.00, 0, '2025-12-16 05:29:53', '', '', '', 0, '', '', 0.0000, 0.0000, 0.0000, 0, 'qemu', 0, '2025-12-17 02:55:26'),
(37, 'test4', 1, 1024, 11, 137.00, 0, '2025-12-17 00:32:47', '', '', '', 0, '', '', 0.0000, 0.0000, 0.0000, 0, 'qemu', 0, '2025-12-17 02:55:36'),
(38, 'test5', 2, 1024, 17, 431.00, 0, '2025-12-17 02:08:29', NULL, NULL, NULL, 0, NULL, 'linux', 0.0000, 0.0000, 0.0000, 0, 'qemu', 0, '2025-12-17 02:08:29'),
(39, 'test6', 1, 1024, 11, 159.00, 0, '2025-12-17 03:20:29', '', '', '', 0, '', '', 0.0000, 0.0000, 0.0000, 0, 'qemu', 0, '2025-12-17 03:20:29'),
(40, 'test7', 3, 3072, 33, 0.00, 0, '2025-12-17 03:21:07', '', '', '', 0, '', '', 1.0000, 3.0000, 7.0000, 1, 'qemu', 0, '2025-12-17 03:21:07'),
(41, 'Promo LXC', 1, 2048, 10, 150.00, 1, '2025-12-18 11:10:02', '100 ГБ Трафика', 'Нет', 'Нет', 0, '', 'linux', 0.0000, 0.0000, 0.0000, 0, 'lxc', 0, '2025-12-18 11:10:02');

-- --------------------------------------------------------

--
-- Структура таблицы `telegram_chat_bot`
--

CREATE TABLE `telegram_chat_bot` (
  `id` int(11) NOT NULL,
  `bot_token` varchar(255) NOT NULL,
  `bot_name` varchar(100) DEFAULT 'Chat Bot',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `telegram_conversations`
--

CREATE TABLE `telegram_conversations` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `message_id` varchar(100) DEFAULT NULL,
  `message_text` text DEFAULT NULL,
  `message_type` enum('user','bot') NOT NULL,
  `telegram_id` bigint(20) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `sent_at` timestamp NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `telegram_message_id` bigint(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `telegram_last_check`
--

CREATE TABLE `telegram_last_check` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `last_message_id` bigint(20) DEFAULT 0,
  `last_check_time` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `telegram_queue`
--

CREATE TABLE `telegram_queue` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `telegram_id` bigint(20) NOT NULL,
  `message_text` text NOT NULL,
  `message_type` enum('user','bot') DEFAULT 'user',
  `status` enum('pending','sent','failed') DEFAULT 'pending',
  `error_message` text DEFAULT NULL,
  `attempts` int(11) DEFAULT 0,
  `max_attempts` int(11) DEFAULT 3,
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `telegram_support_bot`
--

CREATE TABLE `telegram_support_bot` (
  `id` int(11) NOT NULL,
  `bot_token` varchar(255) NOT NULL,
  `bot_name` varchar(100) DEFAULT 'Support Bot',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `tickets`
--

CREATE TABLE `tickets` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `status` enum('open','answered','closed','pending') DEFAULT 'open',
  `priority` enum('low','medium','high','critical') DEFAULT 'medium',
  `department` enum('billing','technical','general') DEFAULT 'general',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `ticket_attachments`
--

CREATE TABLE `ticket_attachments` (
  `id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `reply_id` int(11) DEFAULT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_size` int(11) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `ticket_replies`
--

CREATE TABLE `ticket_replies` (
  `id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `is_admin` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `transactions`
--

CREATE TABLE `transactions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `amount` decimal(10,6) NOT NULL,
  `type` enum('credit','debit') NOT NULL,
  `description` varchar(255) NOT NULL,
  `balance_type` enum('main','bonus') NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `metadata` text DEFAULT NULL COMMENT 'Дополнительные метаданные в формате JSON'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `full_name` varchar(100) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `balance` decimal(10,2) DEFAULT 0.00,
  `is_admin` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `user_type` enum('individual','entrepreneur','legal') NOT NULL DEFAULT 'individual',
  `company_name` varchar(255) DEFAULT NULL,
  `inn` varchar(12) DEFAULT NULL,
  `kpp` varchar(9) DEFAULT NULL,
  `email_verified` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `bonus_balance` decimal(10,2) DEFAULT 0.00,
  `telegram_id` varchar(50) DEFAULT NULL,
  `telegram_username` varchar(50) DEFAULT NULL,
  `avatar` varchar(255) DEFAULT NULL COMMENT 'URL аватара пользователя',
  `verification_code` varchar(10) DEFAULT NULL,
  `verification_sent_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `user_quotas`
--

CREATE TABLE `user_quotas` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `max_vms` int(11) NOT NULL DEFAULT 3,
  `max_cpu` int(11) NOT NULL DEFAULT 10,
  `max_ram` int(11) NOT NULL DEFAULT 10240,
  `max_disk` int(11) NOT NULL DEFAULT 200,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `user_services`
--

CREATE TABLE `user_services` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `tariff_id` int(11) NOT NULL,
  `vm_id` varchar(50) DEFAULT NULL,
  `status` varchar(20) DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `expires_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `vms`
--

CREATE TABLE `vms` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL COMMENT 'ID пользователя',
  `vm_id` int(11) NOT NULL COMMENT 'ID виртуальной машины в Proxmox',
  `node_id` int(11) NOT NULL COMMENT 'ID ноды Proxmox',
  `tariff_id` int(11) NOT NULL DEFAULT 0 COMMENT 'ID тарифного плана',
  `hostname` varchar(255) NOT NULL COMMENT 'Имя хоста',
  `cpu` int(11) NOT NULL COMMENT 'Количество ядер CPU',
  `ram` int(11) NOT NULL COMMENT 'Объем RAM (MB)',
  `disk` int(11) NOT NULL COMMENT 'Размер диска (GB)',
  `network` varchar(50) NOT NULL DEFAULT 'vmbr0' COMMENT 'Основной сетевой интерфейс',
  `sdn` varchar(255) DEFAULT NULL COMMENT 'Дополнительная SDN сеть',
  `storage` varchar(255) NOT NULL COMMENT 'Хранилище диска',
  `iso` varchar(255) DEFAULT NULL COMMENT 'ISO образ',
  `status` varchar(20) NOT NULL DEFAULT 'creating' COMMENT 'Статус ВМ',
  `scsihw` varchar(50) NOT NULL DEFAULT 'virtio-scsi-pci' COMMENT 'Тип SCSI контроллера',
  `ostype` varchar(50) NOT NULL DEFAULT 'l26' COMMENT 'Тип ОС',
  `onboot` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Автозагрузка',
  `description` text DEFAULT NULL COMMENT 'Описание ВМ',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Дата создания',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Дата обновления',
  `os_type` enum('linux','windows') NOT NULL DEFAULT 'linux' COMMENT 'Тип операционной системы виртуальной машины',
  `is_custom` tinyint(1) DEFAULT 0,
  `suspended_at` timestamp NULL DEFAULT NULL,
  `suspend_reason` varchar(255) DEFAULT NULL,
  `last_charged_at` timestamp NULL DEFAULT current_timestamp(),
  `ip_address` varchar(255) DEFAULT NULL COMMENT 'IP адрес виртуальной машины',
  `installation_image` varchar(320) DEFAULT NULL,
  `admin_managed` tinyint(1) NOT NULL DEFAULT 0,
  `source_admin_vm_id` int DEFAULT NULL,
  `os_version` varchar(20) DEFAULT NULL COMMENT 'Версия операционной системы (например: 6.x, 11, 2022)',
  `vm_type` enum('qemu','lxc') NOT NULL DEFAULT 'qemu' COMMENT 'Тип виртуальной машины (KVM или LXC)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Виртуальные машины Proxmox';

-- --------------------------------------------------------

--
-- Структура таблицы `vms_admin`
--

CREATE TABLE `vms_admin` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL COMMENT 'ID пользователя',
  `vm_id` int(11) NOT NULL COMMENT 'ID виртуальной машины в Proxmox',
  `node_id` int(11) NOT NULL COMMENT 'ID ноды Proxmox',
  `tariff_id` int(11) NOT NULL DEFAULT 0 COMMENT 'ID тарифного плана',
  `hostname` varchar(255) NOT NULL COMMENT 'Имя хоста',
  `cpu` int(11) NOT NULL COMMENT 'Количество ядер CPU',
  `ram` int(11) NOT NULL COMMENT 'Объем RAM (MB)',
  `disk` int(11) NOT NULL COMMENT 'Размер диска (GB)',
  `network` varchar(50) NOT NULL DEFAULT 'vmbr0' COMMENT 'Основной сетевой интерфейс',
  `sdn` varchar(255) DEFAULT NULL COMMENT 'Дополнительная SDN сеть',
  `storage` varchar(255) NOT NULL COMMENT 'Хранилище диска',
  `iso` varchar(255) DEFAULT NULL COMMENT 'ISO образ',
  `status` varchar(20) NOT NULL DEFAULT 'creating' COMMENT 'Статус ВМ',
  `scsihw` varchar(50) NOT NULL DEFAULT 'virtio-scsi-pci' COMMENT 'Тип SCSI контроллера',
  `ostype` varchar(50) NOT NULL DEFAULT 'l26' COMMENT 'Тип ОС',
  `onboot` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Автозагрузка',
  `description` text DEFAULT NULL COMMENT 'Описание ВМ',
  `created_at` timestamp NULL DEFAULT current_timestamp() COMMENT 'Дата создания',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Дата обновления',
  `os_type` enum('linux','windows') NOT NULL DEFAULT 'linux' COMMENT 'Тип операционной системы виртуальной машины',
  `is_custom` tinyint(1) DEFAULT 0,
  `suspended_at` timestamp NULL DEFAULT NULL,
  `suspend_reason` varchar(255) DEFAULT NULL,
  `last_charged_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Административные виртуальные машины Proxmox';

-- --------------------------------------------------------

--
-- Структура таблицы `vm_billing`
--

CREATE TABLE `vm_billing` (
  `id` int(11) NOT NULL,
  `guest_id` int(11) NOT NULL,
  `vm_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `cpu` int(11) NOT NULL,
  `ram` int(11) NOT NULL,
  `disk` int(11) NOT NULL,
  `price_per_hour_cpu` decimal(10,6) NOT NULL,
  `price_per_hour_ram` decimal(10,6) NOT NULL,
  `price_per_hour_disk` decimal(10,6) NOT NULL,
  `total_per_hour` decimal(10,6) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `vm_metrics`
--

CREATE TABLE `vm_metrics` (
  `id` int(11) NOT NULL,
  `vm_id` int(11) NOT NULL,
  `timestamp` datetime NOT NULL,
  `cpu_usage` decimal(5,2) NOT NULL COMMENT 'CPU usage in %',
  `mem_usage` decimal(10,2) NOT NULL COMMENT 'Memory usage in GB',
  `mem_total` decimal(10,2) NOT NULL COMMENT 'Total memory in GB',
  `net_in` decimal(10,2) NOT NULL COMMENT 'Network in (Mbit/s)',
  `net_out` decimal(10,2) NOT NULL COMMENT 'Network out (Mbit/s)',
  `disk_read` decimal(10,2) NOT NULL COMMENT 'Disk read (MB/s)',
  `disk_write` decimal(10,2) NOT NULL COMMENT 'Disk write (MB/s)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Индексы сохранённых таблиц
--

--
-- Индексы таблицы `backup_logs`
--
ALTER TABLE `backup_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `backup_schedules`
--
ALTER TABLE `backup_schedules`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `balance_history`
--
ALTER TABLE `balance_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `cluster_logs`
--
ALTER TABLE `cluster_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cluster_id` (`cluster_id`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Индексы таблицы `docs`
--
ALTER TABLE `docs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`),
  ADD KEY `editor_id` (`editor_id`),
  ADD KEY `idx_slug` (`slug`),
  ADD KEY `idx_category` (`category_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_author` (`author_id`),
  ADD KEY `idx_featured` (`is_featured`),
  ADD KEY `idx_pinned` (`is_pinned`);
ALTER TABLE `docs` ADD FULLTEXT KEY `idx_search` (`title`,`content`,`excerpt`);

--
-- Индексы таблицы `doc_bookmarks`
--
ALTER TABLE `doc_bookmarks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_doc` (`user_id`,`doc_id`),
  ADD KEY `doc_id` (`doc_id`);

--
-- Индексы таблицы `doc_categories`
--
ALTER TABLE `doc_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`),
  ADD KEY `idx_slug` (`slug`),
  ADD KEY `idx_parent` (`parent_id`),
  ADD KEY `idx_sort` (`sort_order`);

--
-- Индексы таблицы `doc_comments`
--
ALTER TABLE `doc_comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_doc` (`doc_id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_parent` (`parent_id`);

--
-- Индексы таблицы `doc_ratings`
--
ALTER TABLE `doc_ratings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_doc_user` (`doc_id`,`user_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `doc_searches`
--
ALTER TABLE `doc_searches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_query` (`query`),
  ADD KEY `idx_user` (`user_id`);

--
-- Индексы таблицы `doc_statistics`
--
ALTER TABLE `doc_statistics`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_doc_date` (`doc_id`,`view_date`),
  ADD KEY `idx_date` (`view_date`);

--
-- Индексы таблицы `doc_tags`
--
ALTER TABLE `doc_tags`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Индексы таблицы `doc_tag_relations`
--
ALTER TABLE `doc_tag_relations`
  ADD PRIMARY KEY (`doc_id`,`tag_id`),
  ADD KEY `tag_id` (`tag_id`);

--
-- Индексы таблицы `doc_versions`
--
ALTER TABLE `doc_versions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `author_id` (`author_id`),
  ADD KEY `idx_doc_version` (`doc_id`,`version`);

--
-- Индексы таблицы `features`
--
ALTER TABLE `features`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `legal_entity_info`
--
ALTER TABLE `legal_entity_info`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `lxc_metrics`
--
ALTER TABLE `lxc_metrics`
  ADD PRIMARY KEY (`id`),
  ADD KEY `vm_id` (`vm_id`),
  ADD KEY `timestamp` (`timestamp`);

--
-- Индексы таблицы `metrics_logs`
--
ALTER TABLE `metrics_logs`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `node_checks`
--
ALTER TABLE `node_checks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `node_id` (`node_id`);

--
-- Индексы таблицы `node_stats`
--
ALTER TABLE `node_stats`
  ADD PRIMARY KEY (`id`),
  ADD KEY `node_id` (`node_id`,`created_at`);

--
-- Индексы таблицы `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`email`),
  ADD KEY `token` (`token`);

--
-- Индексы таблицы `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);


--
-- Индексы таблицы `promotions`
--
ALTER TABLE `promotions`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `proxmox_clusters`
--
ALTER TABLE `proxmox_clusters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Индексы таблицы `proxmox_nodes`
--
ALTER TABLE `proxmox_nodes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `cluster_node` (`cluster_id`,`node_name`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_last_check` (`last_check`);

--
-- Индексы таблицы `proxmox_tickets`
--
ALTER TABLE `proxmox_tickets`
  ADD PRIMARY KEY (`node_id`);

--
-- Индексы таблицы `resource_prices`
--
ALTER TABLE `resource_prices`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `smtp_settings`
--
ALTER TABLE `smtp_settings`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `system_updates`
--
ALTER TABLE `system_updates`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_version` (`version`);

--
-- Индексы таблицы `system_versions`
--
ALTER TABLE `system_versions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `version` (`version`);

--
-- Индексы таблицы `tariffs`
--
ALTER TABLE `tariffs`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `telegram_chat_bot`
--
ALTER TABLE `telegram_chat_bot`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `telegram_conversations`
--
ALTER TABLE `telegram_conversations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_telegram_message_id` (`telegram_message_id`),
  ADD KEY `idx_user_telegram` (`user_id`,`telegram_id`),
  ADD KEY `idx_message_id` (`message_id`);

--
-- Индексы таблицы `telegram_last_check`
--
ALTER TABLE `telegram_last_check`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

--
-- Индексы таблицы `telegram_queue`
--
ALTER TABLE `telegram_queue`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_user_id` (`user_id`);

--
-- Индексы таблицы `telegram_support_bot`
--
ALTER TABLE `telegram_support_bot`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `tickets`
--
ALTER TABLE `tickets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `ticket_attachments`
--
ALTER TABLE `ticket_attachments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ticket_id` (`ticket_id`),
  ADD KEY `reply_id` (`reply_id`);

--
-- Индексы таблицы `ticket_replies`
--
ALTER TABLE `ticket_replies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ticket_id` (`ticket_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `transactions`
--
ALTER TABLE `transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Индексы таблицы `user_quotas`
--
ALTER TABLE `user_quotas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

--
-- Индексы таблицы `user_services`
--
ALTER TABLE `user_services`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `tariff_id` (`tariff_id`);

--
-- Индексы таблицы `vms`
--
ALTER TABLE `vms`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_vm_id` (`vm_id`),
  ADD KEY `idx_node_id` (`node_id`),
  ADD KEY `idx_tariff_id` (`tariff_id`),
  ADD KEY `idx_status` (`status`);

--
-- Индексы таблицы `vms_admin`
--
ALTER TABLE `vms_admin`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `vm_node_unique` (`vm_id`,`node_id`);

--
-- Индексы таблицы `vm_billing`
--
ALTER TABLE `vm_billing`
  ADD PRIMARY KEY (`id`),
  ADD KEY `vm_id` (`vm_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `vm_metrics`
--
ALTER TABLE `vm_metrics`
  ADD PRIMARY KEY (`id`),
  ADD KEY `vm_id` (`vm_id`),
  ADD KEY `timestamp` (`timestamp`);

--
-- AUTO_INCREMENT для сохранённых таблиц
--

--
-- AUTO_INCREMENT для таблицы `backup_logs`
--
ALTER TABLE `backup_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `backup_schedules`
--
ALTER TABLE `backup_schedules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `balance_history`
--
ALTER TABLE `balance_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT для таблицы `cluster_logs`
--
ALTER TABLE `cluster_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `docs`
--
ALTER TABLE `docs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT для таблицы `doc_bookmarks`
--
ALTER TABLE `doc_bookmarks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `doc_categories`
--
ALTER TABLE `doc_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT для таблицы `doc_comments`
--
ALTER TABLE `doc_comments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `doc_ratings`
--
ALTER TABLE `doc_ratings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `doc_searches`
--
ALTER TABLE `doc_searches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `doc_statistics`
--
ALTER TABLE `doc_statistics`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT для таблицы `doc_tags`
--
ALTER TABLE `doc_tags`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT для таблицы `doc_versions`
--
ALTER TABLE `doc_versions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT для таблицы `features`
--
ALTER TABLE `features`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT для таблицы `legal_entity_info`
--
ALTER TABLE `legal_entity_info`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `lxc_metrics`
--
ALTER TABLE `lxc_metrics`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `metrics_logs`
--
ALTER TABLE `metrics_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `node_checks`
--
ALTER TABLE `node_checks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `node_stats`
--
ALTER TABLE `node_stats`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;


--
-- AUTO_INCREMENT для таблицы `promotions`
--
ALTER TABLE `promotions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT для таблицы `proxmox_clusters`
--
ALTER TABLE `proxmox_clusters`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `proxmox_nodes`
--
ALTER TABLE `proxmox_nodes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `resource_prices`
--
ALTER TABLE `resource_prices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT для таблицы `smtp_settings`
--
ALTER TABLE `smtp_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `system_updates`
--
ALTER TABLE `system_updates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `system_versions`
--
ALTER TABLE `system_versions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT для таблицы `tariffs`
--
ALTER TABLE `tariffs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=42;

--
-- AUTO_INCREMENT для таблицы `telegram_chat_bot`
--
ALTER TABLE `telegram_chat_bot`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `telegram_conversations`
--
ALTER TABLE `telegram_conversations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `telegram_last_check`
--
ALTER TABLE `telegram_last_check`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `telegram_queue`
--
ALTER TABLE `telegram_queue`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `telegram_support_bot`
--
ALTER TABLE `telegram_support_bot`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `tickets`
--
ALTER TABLE `tickets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `ticket_attachments`
--
ALTER TABLE `ticket_attachments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `ticket_replies`
--
ALTER TABLE `ticket_replies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `transactions`
--
ALTER TABLE `transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `user_quotas`
--
ALTER TABLE `user_quotas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `user_services`
--
ALTER TABLE `user_services`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `vms`
--
ALTER TABLE `vms`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=37;

--
-- AUTO_INCREMENT для таблицы `vms_admin`
--
ALTER TABLE `vms_admin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `vm_billing`
--
ALTER TABLE `vm_billing`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT для таблицы `vm_metrics`
--
ALTER TABLE `vm_metrics`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Ограничения внешнего ключа сохраненных таблиц
--

--
-- Ограничения внешнего ключа таблицы `backup_logs`
--
ALTER TABLE `backup_logs`
  ADD CONSTRAINT `backup_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Ограничения внешнего ключа таблицы `balance_history`
--
ALTER TABLE `balance_history`
  ADD CONSTRAINT `balance_history_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ограничения внешнего ключа таблицы `cluster_logs`
--
ALTER TABLE `cluster_logs`
  ADD CONSTRAINT `cluster_logs_ibfk_1` FOREIGN KEY (`cluster_id`) REFERENCES `proxmox_clusters` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `docs`
--
-- Bundled wiki records reference the first administrator created after install.
SET @wiki_fk_checks = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;
ALTER TABLE `docs`
  ADD CONSTRAINT `docs_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `doc_categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `docs_ibfk_2` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `docs_ibfk_3` FOREIGN KEY (`editor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;
SET FOREIGN_KEY_CHECKS = @wiki_fk_checks;

--
-- Ограничения внешнего ключа таблицы `doc_bookmarks`
--
ALTER TABLE `doc_bookmarks`
  ADD CONSTRAINT `doc_bookmarks_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `doc_bookmarks_ibfk_2` FOREIGN KEY (`doc_id`) REFERENCES `docs` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `doc_categories`
--
ALTER TABLE `doc_categories`
  ADD CONSTRAINT `doc_categories_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `doc_categories` (`id`) ON DELETE SET NULL;

--
-- Ограничения внешнего ключа таблицы `doc_comments`
--
ALTER TABLE `doc_comments`
  ADD CONSTRAINT `doc_comments_ibfk_1` FOREIGN KEY (`doc_id`) REFERENCES `docs` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `doc_comments_ibfk_2` FOREIGN KEY (`parent_id`) REFERENCES `doc_comments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `doc_comments_ibfk_3` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `doc_ratings`
--
ALTER TABLE `doc_ratings`
  ADD CONSTRAINT `doc_ratings_ibfk_1` FOREIGN KEY (`doc_id`) REFERENCES `docs` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `doc_ratings_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `doc_searches`
--
ALTER TABLE `doc_searches`
  ADD CONSTRAINT `doc_searches_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Ограничения внешнего ключа таблицы `doc_statistics`
--
ALTER TABLE `doc_statistics`
  ADD CONSTRAINT `doc_statistics_ibfk_1` FOREIGN KEY (`doc_id`) REFERENCES `docs` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `doc_tag_relations`
--
ALTER TABLE `doc_tag_relations`
  ADD CONSTRAINT `doc_tag_relations_ibfk_1` FOREIGN KEY (`doc_id`) REFERENCES `docs` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `doc_tag_relations_ibfk_2` FOREIGN KEY (`tag_id`) REFERENCES `doc_tags` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `doc_versions`
--
-- Bundled wiki records reference the first administrator created after install.
SET @wiki_fk_checks = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;
ALTER TABLE `doc_versions`
  ADD CONSTRAINT `doc_versions_ibfk_1` FOREIGN KEY (`doc_id`) REFERENCES `docs` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `doc_versions_ibfk_2` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
SET FOREIGN_KEY_CHECKS = @wiki_fk_checks;

--
-- Ограничения внешнего ключа таблицы `node_checks`
--
ALTER TABLE `node_checks`
  ADD CONSTRAINT `node_checks_ibfk_1` FOREIGN KEY (`node_id`) REFERENCES `proxmox_nodes` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `node_stats`
--
ALTER TABLE `node_stats`
  ADD CONSTRAINT `node_stats_ibfk_1` FOREIGN KEY (`node_id`) REFERENCES `proxmox_nodes` (`id`);

--
-- Ограничения внешнего ключа таблицы `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ограничения внешнего ключа таблицы `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);


--
-- Ограничения внешнего ключа таблицы `proxmox_nodes`
--
ALTER TABLE `proxmox_nodes`
  ADD CONSTRAINT `fk_cluster` FOREIGN KEY (`cluster_id`) REFERENCES `proxmox_clusters` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `proxmox_tickets`
--
ALTER TABLE `proxmox_tickets`
  ADD CONSTRAINT `proxmox_tickets_ibfk_1` FOREIGN KEY (`node_id`) REFERENCES `proxmox_nodes` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `telegram_conversations`
--
ALTER TABLE `telegram_conversations`
  ADD CONSTRAINT `telegram_conversations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `telegram_last_check`
--
ALTER TABLE `telegram_last_check`
  ADD CONSTRAINT `telegram_last_check_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `tickets`
--
ALTER TABLE `tickets`
  ADD CONSTRAINT `tickets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `ticket_attachments`
--
ALTER TABLE `ticket_attachments`
  ADD CONSTRAINT `ticket_attachments_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ticket_attachments_ibfk_2` FOREIGN KEY (`reply_id`) REFERENCES `ticket_replies` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `ticket_replies`
--
ALTER TABLE `ticket_replies`
  ADD CONSTRAINT `ticket_replies_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ticket_replies_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `transactions`
--
ALTER TABLE `transactions`
  ADD CONSTRAINT `transactions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ограничения внешнего ключа таблицы `user_quotas`
--
ALTER TABLE `user_quotas`
  ADD CONSTRAINT `user_quotas_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `user_services`
--
ALTER TABLE `user_services`
  ADD CONSTRAINT `user_services_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `user_services_ibfk_2` FOREIGN KEY (`tariff_id`) REFERENCES `tariffs` (`id`);

--
-- Ограничения внешнего ключа таблицы `vm_billing`
--
ALTER TABLE `vm_billing`
  ADD CONSTRAINT `vm_billing_guest_fk` FOREIGN KEY (`guest_id`) REFERENCES `vms` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vm_billing_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

CREATE TABLE IF NOT EXISTS node_placement_pools (
    node_id INT NOT NULL,
    kind ENUM('network','storage') NOT NULL,
    pool_name VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    resource VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    display_name VARCHAR(100) NULL,
    PRIMARY KEY(node_id,kind,pool_name,resource),
    FOREIGN KEY (node_id) REFERENCES proxmox_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cloud_image_settings (
    node_id INT NOT NULL,
    image_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    display_name VARCHAR(100) NOT NULL DEFAULT '',
    storage VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    pending_storage VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    pending_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    pending_source VARCHAR(192) DEFAULT NULL,
    source_volume VARCHAR(255) DEFAULT NULL,
    source_minimum_disk INT UNSIGNED DEFAULT NULL,
    import_error VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (node_id, image_key),
    FOREIGN KEY (node_id) REFERENCES proxmox_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS account_ssh_keys (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(80) NOT NULL,
    public_key VARCHAR(2048) CHARACTER SET ascii NOT NULL,
    fingerprint VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY owner_fingerprint (user_id,fingerprint),
    KEY owner_list (user_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `guest_initial_passwords` (
  `guest_id` int NOT NULL PRIMARY KEY,
  `ciphertext` varbinary(128) NOT NULL,
  `username` varchar(64) NOT NULL,
  `applied` boolean NOT NULL,
  `expires_at` bigint NOT NULL,
  KEY `guest_initial_password_expiry` (`expires_at`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `mobile_device_tokens` (
  `token_hash` binary(32) NOT NULL PRIMARY KEY,
  `user_id` int NOT NULL,
  `password_fingerprint` binary(32) NOT NULL,
  `expires_at` bigint NOT NULL,
  KEY `mobile_device_expiry` (`expires_at`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS account_totp (
    user_id INT NOT NULL PRIMARY KEY,
    secret_box VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    last_step BIGINT NOT NULL DEFAULT -1,
    attempt_window BIGINT NOT NULL DEFAULT 0,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cloud_image_groups (
    image_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    guest_user VARCHAR(32) CHARACTER SET ascii NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS private_networks (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    node_id INT NOT NULL,
    name VARCHAR(60) NOT NULL,
    subnet VARCHAR(18) CHARACTER SET ascii NOT NULL,
    bridge VARCHAR(15) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    marker CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    state VARCHAR(16) NOT NULL DEFAULT 'creating',
    nat_enabled TINYINT(1) NOT NULL DEFAULT 0,
    dhcp_enabled TINYINT(1) NOT NULL DEFAULT 0,
    services_state VARCHAR(16) NOT NULL DEFAULT 'off',
    transport_port VARCHAR(15) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY private_node_bridge (node_id,bridge),
    UNIQUE KEY private_marker (marker),
    KEY private_owner (user_id,node_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS private_network_members (
    network_id INT NOT NULL,
    vm_record_id INT NOT NULL,
    slot VARCHAR(5) CHARACTER SET ascii NOT NULL,
    mac CHAR(17) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    state VARCHAR(16) NOT NULL DEFAULT 'attention',
    PRIMARY KEY (network_id,vm_record_id),
    UNIQUE KEY private_guest_slot (vm_record_id,slot),
    UNIQUE KEY private_mac (mac)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS l3vpn_jobs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 payload TEXT NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'queued',
 active_key CHAR(64) UNIQUE,
 ticket_id INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY jobs_owner(user_id,id), KEY jobs_pending(state,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS l3vpn_guest_ips (
    network_id INT NOT NULL,
    vm_record_id INT NOT NULL,
    vpn_id INT NOT NULL,
    address VARCHAR(15) CHARACTER SET ascii DEFAULT NULL,
    state VARCHAR(16) NOT NULL DEFAULT 'queued',
    message VARCHAR(255) NOT NULL DEFAULT '',
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(network_id,vm_record_id),
    UNIQUE KEY vpn_address(vpn_id,address),
    KEY tasks(state,requested_at),
    CONSTRAINT guest_ip_member FOREIGN KEY(network_id,vm_record_id)
        REFERENCES private_network_members(network_id,vm_record_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS l3vpn_networks (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 vlan SMALLINT UNSIGNED NOT NULL,
 reserved_vlan SMALLINT UNSIGNED NULL UNIQUE,
 name VARCHAR(60) NOT NULL,
 subnet VARCHAR(18) NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'pending',
 ticket_id INT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY l3vpn_owner (user_id,state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS l3vpn_nodes (
 vpn_id INT NOT NULL,
 node_id INT NOT NULL,
 zone_id INT NOT NULL,
 zone_name VARCHAR(255) NOT NULL,
 node_name VARCHAR(50) NOT NULL,
 trunk VARCHAR(15) NOT NULL,
 bridge VARCHAR(15) NOT NULL,
 marker CHAR(32) NOT NULL,
 network_id INT NULL UNIQUE,
 cleanup_checked_at TIMESTAMP NULL DEFAULT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'pending',
 PRIMARY KEY (vpn_id,node_id),
 UNIQUE KEY l3vpn_node_bridge (node_id,bridge)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS l3vpn_history (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 vpn_id INT NOT NULL,
 user_id INT NOT NULL,
 actor_id INT NOT NULL,
 event VARCHAR(24) NOT NULL,
 detail TEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY l3vpn_history_vpn (vpn_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE users ADD COLUMN personal_project_name VARCHAR(80) NULL DEFAULT NULL;
CREATE TABLE IF NOT EXISTS cloud_projects (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 owner_id INT NOT NULL,
 name VARCHAR(80) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY owner_name(owner_id,name),
 CONSTRAINT hv_projects_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS project_members (
 project_id INT NOT NULL,
 user_id INT NOT NULL,
 role ENUM('admin','editor','reader') NOT NULL,
 PRIMARY KEY(project_id,user_id),
 CONSTRAINT hv_pm_project FOREIGN KEY(project_id) REFERENCES cloud_projects(id) ON DELETE CASCADE,
 CONSTRAINT hv_pm_account FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS project_invites (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 project_id INT NOT NULL,
 email VARCHAR(255) NOT NULL,
 token_hash CHAR(64) NOT NULL,
 role ENUM('admin','editor','reader') NOT NULL,
 expires_at DATETIME NOT NULL,
 UNIQUE KEY invitation(project_id,email),
 CONSTRAINT hv_pi_project FOREIGN KEY(project_id) REFERENCES cloud_projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS project_events (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 actor_id INT NOT NULL, project_id INT NOT NULL, event_type VARCHAR(32) NOT NULL,
 details TEXT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY history(project_id,id)
) ENGINE=InnoDB;
ALTER TABLE vms ADD COLUMN project_id INT NOT NULL DEFAULT 0, ADD INDEX hv_project_scope(user_id,project_id);
ALTER TABLE private_networks ADD COLUMN project_id INT NOT NULL DEFAULT 0, ADD INDEX hv_project_scope(user_id,project_id);
ALTER TABLE l3vpn_networks ADD COLUMN project_id INT NOT NULL DEFAULT 0, ADD INDEX hv_project_scope(user_id,project_id);
ALTER TABLE l3vpn_jobs ADD COLUMN project_id INT NOT NULL DEFAULT 0, ADD INDEX hv_project_scope(user_id,project_id);

CREATE TABLE IF NOT EXISTS managed_service_plans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind VARCHAR(32) CHARACTER SET ascii NOT NULL,
    code VARCHAR(32) CHARACTER SET ascii NOT NULL,
    title VARCHAR(80) NOT NULL,
    vcpu SMALLINT UNSIGNED NOT NULL,
    ram_mib INT UNSIGNED NOT NULL,
    disk_gib INT UNSIGNED NOT NULL,
    hourly_price DECIMAL(12,6) UNSIGNED NULL,
    UNIQUE KEY service_plan_code(kind,code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS managed_services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    project_id INT NOT NULL DEFAULT 0,
    kind VARCHAR(32) CHARACTER SET ascii NOT NULL,
    name VARCHAR(80) NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    spec TEXT NOT NULL,
    state VARCHAR(20) CHARACTER SET ascii NOT NULL DEFAULT 'queued',
    artifact MEDIUMTEXT NULL,
    message VARCHAR(255) NULL,
    changed_by INT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY service_name(user_id,project_id,kind,name),
    CONSTRAINT managed_service_plan FOREIGN KEY(plan_id) REFERENCES managed_service_plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS managed_service_jobs (
    service_id INT UNSIGNED PRIMARY KEY,
    revision INT UNSIGNED NOT NULL,
    attempt SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    lease CHAR(32) CHARACTER SET ascii NULL,
    available_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY service_due(available_at),
    CONSTRAINT managed_service_job FOREIGN KEY(service_id) REFERENCES managed_services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO managed_service_plans(kind,code,title,vcpu,ram_mib,disk_gib)
VALUES ('load_balancer','standard','Standard',1,1024,10), ('load_balancer','plus','Plus',2,2048,20)
ON DUPLICATE KEY UPDATE code=VALUES(code);

CREATE TABLE IF NOT EXISTS managed_service_nodes (
 node_id INT PRIMARY KEY,
 template_vmid INT UNSIGNED NOT NULL,
 enabled TINYINT NOT NULL DEFAULT 0,
 CONSTRAINT service_template_node FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS managed_instances (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 service_id INT UNSIGNED NOT NULL UNIQUE,
 user_id INT NOT NULL,
 project_id INT NOT NULL,
 actor_id INT NOT NULL,
 node_id INT NOT NULL,
 network_id INT NOT NULL,
 address VARCHAR(15) CHARACTER SET ascii NOT NULL,
 marker CHAR(32) CHARACTER SET ascii NOT NULL UNIQUE,
 template_vmid INT UNSIGNED NOT NULL,
 vmid INT UNSIGNED NULL,
 spec TEXT NOT NULL,
 vcpu INT NOT NULL,
 ram_mib INT NOT NULL,
 disk_gib INT NOT NULL,
 hourly_cents INT UNSIGNED NOT NULL,
 state VARCHAR(24) CHARACTER SET ascii NOT NULL,
 paid_until BIGINT UNSIGNED NOT NULL DEFAULT 0,
 next_check BIGINT UNSIGNED NOT NULL DEFAULT 0,
 message VARCHAR(255) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY service_vmid(node_id,vmid),
 UNIQUE KEY service_address(network_id,address),
 KEY service_owner(user_id,project_id),
 KEY service_tick(next_check),
 CONSTRAINT runtime_service FOREIGN KEY(service_id) REFERENCES managed_services(id),
 CONSTRAINT runtime_node FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id),
 CONSTRAINT runtime_network FOREIGN KEY(network_id) REFERENCES private_networks(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS managed_service_charges (
 instance_id INT UNSIGNED NOT NULL,
 period_start BIGINT UNSIGNED NOT NULL,
 user_id INT NOT NULL,
 service_id INT UNSIGNED NOT NULL,
 cents INT UNSIGNED NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(instance_id,period_start),
 KEY service_debits(user_id,service_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_image_jobs (
 node_id INT PRIMARY KEY,
 desired VARCHAR(24) NOT NULL,
 installed VARCHAR(24) NULL,
 installed_vmid INT UNSIGNED NULL,
 state VARCHAR(16) NOT NULL,
 changed TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS managed_database_templates (
 node_id INT NOT NULL,
 engine VARCHAR(16) NOT NULL,
 template_vmid INT UNSIGNED NOT NULL,
 version VARCHAR(24) NOT NULL,
 PRIMARY KEY(node_id,engine),
 UNIQUE KEY database_template_id(node_id,template_vmid),
 FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO managed_service_plans(kind,code,title,vcpu,ram_mib,disk_gib)
VALUES ('database','standard','Standard',2,2048,20), ('database','plus','Plus',4,4096,40)
ON DUPLICATE KEY UPDATE code=VALUES(code);

ALTER TABLE proxmox_clusters ADD COLUMN IF NOT EXISTS service_flags VARCHAR(120) NULL;
UPDATE proxmox_clusters z SET service_flags=IF(EXISTS(SELECT 1 FROM proxmox_nodes n JOIN managed_database_templates t ON t.node_id=n.id WHERE n.cluster_id=z.id),'load_balancer,database','load_balancer') WHERE service_flags IS NULL;
CREATE TABLE IF NOT EXISTS managed_db_accounts (
 instance_id INT UNSIGNED NOT NULL,
 db_name VARCHAR(32) NOT NULL,
 login VARCHAR(32) NOT NULL,
 secret VARCHAR(255) NOT NULL,
 PRIMARY KEY(instance_id,login),
 FOREIGN KEY(instance_id) REFERENCES managed_instances(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS managed_db_tasks (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 instance_id INT UNSIGNED NOT NULL,
 actor_id INT NOT NULL,
 operation VARCHAR(24) NOT NULL,
 payload TEXT NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'queued',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 KEY db_pending(state,id),
 FOREIGN KEY(instance_id) REFERENCES managed_instances(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS managed_db_stats (
 instance_id INT UNSIGNED NOT NULL PRIMARY KEY,
 sample TEXT NULL,
 checked_at DATETIME NULL,
 backups TEXT NULL,
 last_backup DATETIME NULL,
 last_attempt DATETIME NULL,
 FOREIGN KEY(instance_id) REFERENCES managed_instances(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS database_image_jobs (
 node_id INT NOT NULL,
 engine VARCHAR(16) NOT NULL,
 desired VARCHAR(24) NOT NULL,
 installed VARCHAR(24) NULL,
 installed_vmid INT UNSIGNED NULL,
 state VARCHAR(16) NOT NULL,
 changed TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(node_id,engine),
 FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;
INSERT IGNORE INTO database_image_jobs(node_id,engine,desired,installed,installed_vmid,state)
 SELECT node_id,engine,version,version,template_vmid,'ready' FROM managed_database_templates;

CREATE TABLE IF NOT EXISTS windows_reference_jobs (
 node_id INT NOT NULL,
 image_key VARCHAR(48) NOT NULL,
 storage VARCHAR(64) NOT NULL,
 state VARCHAR(16) NOT NULL,
 changed TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(node_id,image_key),
 FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS project_services (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 owner_id INT NOT NULL,
 project_id INT NOT NULL,
 cluster_id INT NOT NULL,
 kind VARCHAR(16) NOT NULL,
 name VARCHAR(180) NOT NULL,
 details TEXT NOT NULL,
 state VARCHAR(24) NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY project_service_name(owner_id,project_id,kind,name),
 KEY service_tasks(kind,state),
 FOREIGN KEY(cluster_id) REFERENCES proxmox_clusters(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS project_secret_versions (
 service_id INT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL,
 sealed MEDIUMBLOB NOT NULL,
 actor_id INT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(service_id,revision),
 FOREIGN KEY(service_id) REFERENCES project_services(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS dns_config (
 id TINYINT PRIMARY KEY,
 nameservers TEXT NOT NULL,
 reverse_zones TEXT NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS dns_guest_links (
 guest_id INT PRIMARY KEY,
 service_id INT UNSIGNED NOT NULL,
 label VARCHAR(63) NOT NULL,
 UNIQUE KEY dns_name(service_id,label),
 FOREIGN KEY(service_id) REFERENCES project_services(id),
 FOREIGN KEY(guest_id) REFERENCES vms(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS dns_guest_sync (
 guest_id INT PRIMARY KEY,
 zone_name VARCHAR(180) NOT NULL,
 label VARCHAR(63) NOT NULL,
 applied CHAR(64) NOT NULL DEFAULT '',
 checked_at DATETIME DEFAULT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE proxmox_nodes ADD COLUMN IF NOT EXISTS service_profile VARCHAR(128) DEFAULT NULL;
CREATE TABLE IF NOT EXISTS node_service_cleanup (
 node_id INT NOT NULL,
 family VARCHAR(16) NOT NULL,
 identity_hash CHAR(64) NOT NULL,
 state VARCHAR(20) NOT NULL DEFAULT 'waiting',
 changed TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(node_id,family),
 FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS dns_record_jobs (
 service_id INT UNSIGNED PRIMARY KEY,
 revision INT UNSIGNED NOT NULL,
 payload TEXT NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'queued',
 FOREIGN KEY(service_id) REFERENCES project_services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO managed_service_plans(kind,code,title,vcpu,ram_mib,disk_gib)
VALUES ('shares','nas','Файловое хранилище',2,1536,3),('objects','nas','Объектное хранилище',2,1536,3)
ON DUPLICATE KEY UPDATE code=VALUES(code);
ALTER TABLE dns_guest_sync ADD COLUMN IF NOT EXISTS published_ips TEXT NULL;

CREATE TABLE IF NOT EXISTS finance_config (
 id TINYINT PRIMARY KEY, recipient ENUM('ip','company','npd','individual') NOT NULL DEFAULT 'ip',
 bank VARCHAR(100) NOT NULL DEFAULT '', mode ENUM('off','test','live') NOT NULL DEFAULT 'off'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO finance_config(id) VALUES(1);
CREATE TABLE IF NOT EXISTS finance_orders (
 id CHAR(32) PRIMARY KEY, user_id INT NOT NULL, provider VARCHAR(32) NOT NULL,
 merchant VARCHAR(64) NOT NULL, sandbox TINYINT NOT NULL, amount DECIMAL(10,2) NOT NULL,
 remote_id VARCHAR(64) NULL, state ENUM('new','pending','paid','canceled','review') DEFAULT 'new',
 payment_id INT NULL UNIQUE, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, checked_at DATETIME NULL,
 UNIQUE KEY remote_payment (provider,merchant,remote_id), KEY queue(state,checked_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS finance_journal (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
 main_delta DECIMAL(20,6) NOT NULL, bonus_delta DECIMAL(20,6) NOT NULL,
 main_after DECIMAL(20,6) NOT NULL, bonus_after DECIMAL(20,6) NOT NULL,
 source VARCHAR(80) NOT NULL, created_at DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6),
 KEY account(user_id,id)
) ENGINE=InnoDB;
CREATE TRIGGER IF NOT EXISTS hv_balance_change AFTER UPDATE ON users FOR EACH ROW
 INSERT INTO finance_journal(user_id,main_delta,bonus_delta,main_after,bonus_after,source)
 SELECT NEW.id,IFNULL(NEW.balance,0)-IFNULL(OLD.balance,0),IFNULL(NEW.bonus_balance,0)-IFNULL(OLD.bonus_balance,0),
 IFNULL(NEW.balance,0),IFNULL(NEW.bonus_balance,0),COALESCE(@hv_finance_source,'balance')
 FROM DUAL WHERE NOT (NEW.balance <=> OLD.balance AND NEW.bonus_balance <=> OLD.bonus_balance);
CREATE TRIGGER IF NOT EXISTS hv_balance_start AFTER INSERT ON users FOR EACH ROW
 INSERT INTO finance_journal(user_id,main_delta,bonus_delta,main_after,bonus_after,source)
 SELECT NEW.id,IFNULL(NEW.balance,0),IFNULL(NEW.bonus_balance,0),IFNULL(NEW.balance,0),IFNULL(NEW.bonus_balance,0),'registration'
 FROM DUAL WHERE IFNULL(NEW.balance,0)<>0 OR IFNULL(NEW.bonus_balance,0)<>0;
CREATE TABLE IF NOT EXISTS finance_shops (
 provider VARCHAR(32) NOT NULL, sandbox TINYINT NOT NULL, merchant VARCHAR(64) NOT NULL,
 secret VARCHAR(255) NOT NULL, origin VARCHAR(255) NOT NULL,
 PRIMARY KEY(provider,sandbox)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS finance_events (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 request_id CHAR(32) NOT NULL UNIQUE,
 node_id INT NOT NULL DEFAULT 0,
 booked DATE NOT NULL,
 kind ENUM('income','expense','profile') NOT NULL,
 amount DECIMAL(12,2) NOT NULL DEFAULT 0,
 note VARCHAR(180) NOT NULL DEFAULT '',
 parameters TEXT NULL,
 actor INT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 void_actor INT NULL, void_at DATETIME NULL,
 INDEX period_events (booked,kind), INDEX profile_versions (kind,node_id,booked)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS finance_allocations (
 node_id INT NOT NULL, slot DATETIME NOT NULL, sampled_at DATETIME NOT NULL,
 cpu INT NOT NULL, cpu_max INT NOT NULL, ram BIGINT NOT NULL, ram_max BIGINT NOT NULL,
 disk BIGINT NULL, disk_max BIGINT NULL,
 PRIMARY KEY(node_id,slot), KEY sample_period(slot)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS finance_tariff_samples (
 slot DATETIME NOT NULL, tariff_id INT NOT NULL, name VARCHAR(100) NOT NULL,
 vm_type VARCHAR(8) NOT NULL, cpu INT NOT NULL, ram INT NOT NULL, disk INT NOT NULL, price DECIMAL(10,2) NOT NULL,
 PRIMARY KEY(tariff_id,slot), INDEX sample_time(slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE finance_config ADD COLUMN IF NOT EXISTS target_margin DECIMAL(5,2) NOT NULL DEFAULT 30.00;

ALTER TABLE finance_allocations
 ADD COLUMN IF NOT EXISTS paid_cpu INT NULL,
 ADD COLUMN IF NOT EXISTS paid_ram BIGINT NULL,
 ADD COLUMN IF NOT EXISTS paid_disk BIGINT NULL,
 ADD COLUMN IF NOT EXISTS paid_guests INT NULL,
 ADD COLUMN IF NOT EXISTS admin_guests INT NULL,
 ADD COLUMN IF NOT EXISTS service_guests INT NULL,
 ADD COLUMN IF NOT EXISTS other_guests INT NULL;
