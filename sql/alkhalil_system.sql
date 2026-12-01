-- phpMyAdmin SQL Dump
-- version 5.0.2
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 24, 2026 at 07:11 AM
-- Server version: 10.4.14-MariaDB
-- PHP Version: 7.4.10

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `alkhalil_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `session` enum('morning','breakfast','afternoon') NOT NULL,
  `status` enum('present','absent','late','excused') NOT NULL DEFAULT 'present',
  `recorded_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `attendance_followups`
--

CREATE TABLE `attendance_followups` (
  `id` int(11) NOT NULL,
  `attendance_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `expected_return` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('pending','called_parent','reason_received','resolved') NOT NULL DEFAULT 'pending',
  `handled_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `classes`
--

CREATE TABLE `classes` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `class_code` varchar(20) DEFAULT NULL,
  `class_name` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `group_type` enum('guud','cashir','subac') DEFAULT 'guud',
  `lesson_or_subac_name` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `contracts`
--

CREATE TABLE `contracts` (
  `id` int(11) NOT NULL,
  `parent_id` int(11) NOT NULL,
  `education_fee` decimal(10,2) DEFAULT 0.00,
  `transport_fee` decimal(10,2) DEFAULT 0.00,
  `lunch_fee` decimal(10,2) DEFAULT 0.00,
  `total_fee` decimal(10,2) DEFAULT 0.00,
  `start_date` date DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `exam_evaluations`
--

CREATE TABLE `exam_evaluations` (
  `id` int(11) NOT NULL,
  `student_attempt_id` int(11) NOT NULL,
  `lajna_user_id` int(11) NOT NULL,
  `status` enum('in_progress','completed') NOT NULL DEFAULT 'in_progress',
  `main_score` decimal(6,2) DEFAULT NULL,
  `husnul_adaa_score` decimal(5,2) DEFAULT NULL,
  `final_individual_score` decimal(6,2) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `exam_evaluation_items`
--

CREATE TABLE `exam_evaluation_items` (
  `id` int(11) NOT NULL,
  `evaluation_id` int(11) NOT NULL,
  `template_item_id` int(11) NOT NULL,
  `mistake_count` int(11) NOT NULL DEFAULT 0,
  `deduction_per_mistake` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total_deduction` decimal(6,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Stand-in structure for view `exam_final_results`
-- (See below for the actual view)
--
CREATE TABLE `exam_final_results` (
`id` int(11)
,`attempt_id` int(11)
,`student_id` int(11)
,`class_id` int(11)
,`template_id` int(11)
,`teacher_id` int(11)
,`total_score` decimal(7,2)
,`max_possible_score` decimal(6,2)
,`percentage` decimal(12,2)
,`grade` varchar(7)
,`decision` varchar(6)
,`exam_date` date
,`created_at` timestamp
);

-- --------------------------------------------------------

--
-- Table structure for table `exam_sessions`
--

CREATE TABLE `exam_sessions` (
  `id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `exam_template_id` int(11) NOT NULL,
  `required_lajna_count` tinyint(4) NOT NULL DEFAULT 1,
  `created_by` int(11) NOT NULL,
  `status` enum('open','closed') NOT NULL DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `exam_student_attempts`
--

CREATE TABLE `exam_student_attempts` (
  `id` int(11) NOT NULL,
  `exam_session_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `assignment_id` int(11) NOT NULL,
  `status` enum('in_exam','completed') NOT NULL DEFAULT 'in_exam',
  `started_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `completed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `exam_templates`
--

CREATE TABLE `exam_templates` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `has_husnul_adaa` tinyint(1) NOT NULL DEFAULT 0,
  `husnul_adaa_max_score` decimal(5,2) NOT NULL DEFAULT 5.00,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `exam_template_items`
--

CREATE TABLE `exam_template_items` (
  `id` int(11) NOT NULL,
  `exam_template_id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `deduction_per_mistake` decimal(5,2) NOT NULL DEFAULT 1.00,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `expenses`
--

CREATE TABLE `expenses` (
  `id` int(11) NOT NULL,
  `category` varchar(60) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `expense_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `payment_method` varchar(30) NOT NULL DEFAULT 'cash',
  `recorded_by` int(11) DEFAULT NULL COMMENT 'users.id of the admin who recorded the expense',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `message_history`
--

CREATE TABLE `message_history` (
  `id` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `recipient_name` varchar(150) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `message_type` varchar(30) NOT NULL COMMENT 'individual, selected, all, attendance, finance, exam, emergency',
  `channel` enum('sms','in_app','both') NOT NULL DEFAULT 'both',
  `template_id` int(11) DEFAULT NULL,
  `message_body` text NOT NULL,
  `sent_by` int(11) DEFAULT NULL,
  `status` enum('success','failed') NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `response_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `message_templates`
--

CREATE TABLE `message_templates` (
  `id` int(11) NOT NULL,
  `template_type` varchar(30) NOT NULL COMMENT 'attendance, finance, exam_reminder, exam_result, holiday, emergency, general',
  `name` varchar(100) NOT NULL,
  `body` text NOT NULL COMMENT 'Supports placeholders: {parent_name}, {student_name}, {amount}, {balance}',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `parents`
--

CREATE TABLE `parents` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `parent_code` varchar(20) DEFAULT NULL,
  `full_name` varchar(150) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `phone2` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  `status` enum('active','pending','inactive') DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Triggers `parents`
--
DELIMITER $$
CREATE TRIGGER `cascade_parent_status_update` AFTER UPDATE ON `parents` FOR EACH ROW BEGIN
    IF NEW.status <> OLD.status AND NEW.status IN ('active','inactive') THEN
        UPDATE students 
        SET status = NEW.status 
        WHERE parent_id = NEW.id;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `receipt_number` varchar(30) NOT NULL,
  `parent_id` int(11) NOT NULL,
  `contract_id` int(11) NOT NULL,
  `payment_month` char(7) NOT NULL COMMENT 'Format: YYYY-MM — the billing month this payment applies to',
  `amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(30) NOT NULL DEFAULT 'cash',
  `reference_number` varchar(60) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `payment_date` date NOT NULL,
  `recorded_by` int(11) DEFAULT NULL COMMENT 'users.id of the admin who received the payment',
  `status` enum('completed','refunded') NOT NULL DEFAULT 'completed',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `quran_current_progress`
--

CREATE TABLE `quran_current_progress` (
  `student_id` int(11) NOT NULL,
  `current_surah` tinyint(3) UNSIGNED DEFAULT NULL,
  `current_ayah` smallint(5) UNSIGNED DEFAULT NULL,
  `current_juz` tinyint(3) UNSIGNED DEFAULT NULL,
  `completed_juz` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `last_updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `quran_progress_history`
--

CREATE TABLE `quran_progress_history` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `record_date` date NOT NULL,
  `sabqi` varchar(255) DEFAULT NULL,
  `sabqi_manzil` varchar(255) DEFAULT NULL,
  `manzil` varchar(255) DEFAULT NULL,
  `grade` enum('ممتاز','جيد جدا','جيد','مقبول','ضعيف') DEFAULT NULL,
  `teacher_notes` text DEFAULT NULL,
  `current_surah` tinyint(3) UNSIGNED DEFAULT NULL,
  `current_ayah` smallint(5) UNSIGNED DEFAULT NULL,
  `current_juz` tinyint(3) UNSIGNED DEFAULT NULL,
  `completed_juz` tinyint(3) UNSIGNED DEFAULT NULL,
  `recorded_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_by` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sms_settings`
--

CREATE TABLE `sms_settings` (
  `id` int(11) NOT NULL,
  `provider` varchar(50) NOT NULL DEFAULT 'hormuud',
  `api_url` varchar(255) DEFAULT NULL,
  `api_username` varchar(100) DEFAULT NULL,
  `api_key` varchar(255) DEFAULT NULL COMMENT 'password/secret for Basic Auth',
  `sender_name` varchar(20) DEFAULT NULL,
  `status` enum('enabled','disabled') NOT NULL DEFAULT 'disabled',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `staff_details`
--

CREATE TABLE `staff_details` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `staff_code` varchar(30) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `salary` decimal(10,2) DEFAULT 0.00,
  `hire_date` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `student_code` varchar(30) DEFAULT NULL,
  `parent_id` int(11) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `gender` enum('Male','Female') DEFAULT NULL,
  `birth_date` date DEFAULT NULL,
  `registration_date` date DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `student_attendance_plans`
--

CREATE TABLE `student_attendance_plans` (
  `student_id` int(11) NOT NULL,
  `plan_type` enum('full_day','morning_only','afternoon_only','custom') NOT NULL DEFAULT 'full_day',
  `expected_morning` tinyint(1) NOT NULL DEFAULT 1,
  `expected_breakfast` tinyint(1) NOT NULL DEFAULT 1,
  `expected_afternoon` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `student_exam_assignments`
--

CREATE TABLE `student_exam_assignments` (
  `id` int(11) NOT NULL,
  `exam_session_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `start_range` varchar(150) DEFAULT NULL,
  `end_range` varchar(150) DEFAULT NULL,
  `queue_position` int(11) DEFAULT NULL,
  `status` enum('unprepared','waiting','in_exam','completed') NOT NULL DEFAULT 'unprepared',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `student_transfers`
--

CREATE TABLE `student_transfers` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `from_class_id` int(11) NOT NULL,
  `to_class_id` int(11) NOT NULL,
  `transfer_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `transferred_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `subac_sessions`
--

CREATE TABLE `subac_sessions` (
  `id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `start_surah` varchar(50) DEFAULT NULL,
  `start_ayah` int(11) DEFAULT NULL,
  `end_surah` varchar(50) DEFAULT NULL,
  `end_ayah` int(11) DEFAULT NULL,
  `next_start_surah` varchar(50) DEFAULT NULL,
  `next_start_ayah` int(11) DEFAULT NULL,
  `session_date` date NOT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('active','completed') NOT NULL DEFAULT 'active',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `subac_session_students`
--

CREATE TABLE `subac_session_students` (
  `id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `joined_surah` varchar(50) DEFAULT NULL,
  `joined_ayah` int(11) DEFAULT NULL,
  `mistakes` int(11) NOT NULL DEFAULT 0,
  `remarks` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `teachers`
--

CREATE TABLE `teachers` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `teacher_code` varchar(30) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `salary` decimal(10,2) DEFAULT 0.00,
  `hire_date` date DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `guarantor_name` varchar(150) DEFAULT NULL,
  `guarantor_phone` varchar(20) DEFAULT NULL,
  `guarantor_job` varchar(100) DEFAULT NULL,
  `guarantor_location` varchar(255) DEFAULT NULL,
  `guarantor_form` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `failed_attempts` int(11) NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `full_name` varchar(150) NOT NULL,
  `role` enum('admin','teacher','accountant','receptionist','parent') NOT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Structure for view `exam_final_results`
--
DROP TABLE IF EXISTS `exam_final_results`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `exam_final_results`  AS  select `sa`.`id` AS `id`,`sa`.`id` AS `attempt_id`,`sa`.`student_id` AS `student_id`,`es`.`class_id` AS `class_id`,`es`.`exam_template_id` AS `template_id`,`es`.`created_by` AS `teacher_id`,round(avg(`ee`.`final_individual_score`),2) AS `total_score`,100 + (case when coalesce(`et`.`has_husnul_adaa`,0) = 1 then coalesce(`et`.`husnul_adaa_max_score`,0) else 0 end) AS `max_possible_score`,round(avg(`ee`.`final_individual_score`) / nullif(100 + (case when coalesce(`et`.`has_husnul_adaa`,0) = 1 then coalesce(`et`.`husnul_adaa_max_score`,0) else 0 end),0) * 100,2) AS `percentage`,case when avg(`ee`.`final_individual_score`) / nullif(100 + (case when coalesce(`et`.`has_husnul_adaa`,0) = 1 then coalesce(`et`.`husnul_adaa_max_score`,0) else 0 end),0) * 100 >= 90 then 'ممتاز' when avg(`ee`.`final_individual_score`) / nullif(100 + (case when coalesce(`et`.`has_husnul_adaa`,0) = 1 then coalesce(`et`.`husnul_adaa_max_score`,0) else 0 end),0) * 100 >= 80 then 'جيد جدا' when avg(`ee`.`final_individual_score`) / nullif(100 + (case when coalesce(`et`.`has_husnul_adaa`,0) = 1 then coalesce(`et`.`husnul_adaa_max_score`,0) else 0 end),0) * 100 >= 70 then 'جيد' when avg(`ee`.`final_individual_score`) / nullif(100 + (case when coalesce(`et`.`has_husnul_adaa`,0) = 1 then coalesce(`et`.`husnul_adaa_max_score`,0) else 0 end),0) * 100 >= 50 then 'مقبول' else 'راسب' end AS `grade`,case when avg(`ee`.`final_individual_score`) / nullif(100 + (case when coalesce(`et`.`has_husnul_adaa`,0) = 1 then coalesce(`et`.`husnul_adaa_max_score`,0) else 0 end),0) * 100 >= 50 then 'passed' else 'failed' end AS `decision`,cast(`sa`.`completed_at` as date) AS `exam_date`,`sa`.`completed_at` AS `created_at` from (((`exam_student_attempts` `sa` join `exam_sessions` `es` on(`es`.`id` = `sa`.`exam_session_id`)) join `exam_templates` `et` on(`et`.`id` = `es`.`exam_template_id`)) join `exam_evaluations` `ee` on(`ee`.`student_attempt_id` = `sa`.`id` and `ee`.`status` = 'completed')) where `sa`.`status` = 'completed' group by `sa`.`id`,`sa`.`student_id`,`es`.`class_id`,`es`.`exam_template_id`,`es`.`created_by`,`es`.`required_lajna_count`,`et`.`has_husnul_adaa`,`et`.`husnul_adaa_max_score`,`sa`.`completed_at` having count(`ee`.`id`) >= `es`.`required_lajna_count` ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_attendance` (`student_id`,`attendance_date`,`session`),
  ADD KEY `fk_att_class` (`class_id`),
  ADD KEY `fk_att_teacher` (`recorded_by`);

--
-- Indexes for table `attendance_followups`
--
ALTER TABLE `attendance_followups`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `attendance_id` (`attendance_id`),
  ADD KEY `fk_fu_student` (`student_id`),
  ADD KEY `fk_fu_admin` (`handled_by`);

--
-- Indexes for table `classes`
--
ALTER TABLE `classes`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `contracts`
--
ALTER TABLE `contracts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `parent_id` (`parent_id`);

--
-- Indexes for table `exam_evaluations`
--
ALTER TABLE `exam_evaluations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_eval_attempt_lajna` (`student_attempt_id`,`lajna_user_id`),
  ADD KEY `fk_ee_lajna` (`lajna_user_id`);

--
-- Indexes for table `exam_evaluation_items`
--
ALTER TABLE `exam_evaluation_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_eval_item` (`evaluation_id`,`template_item_id`),
  ADD KEY `fk_eei_item` (`template_item_id`);

--
-- Indexes for table `exam_sessions`
--
ALTER TABLE `exam_sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_es_class` (`class_id`),
  ADD KEY `fk_es_template` (`exam_template_id`),
  ADD KEY `fk_es_creator` (`created_by`);

--
-- Indexes for table `exam_student_attempts`
--
ALTER TABLE `exam_student_attempts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_attempt_assignment` (`assignment_id`),
  ADD KEY `fk_esa_session` (`exam_session_id`),
  ADD KEY `fk_esa_student` (`student_id`);

--
-- Indexes for table `exam_templates`
--
ALTER TABLE `exam_templates`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `exam_template_items`
--
ALTER TABLE `exam_template_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_eti_template` (`exam_template_id`);

--
-- Indexes for table `expenses`
--
ALTER TABLE `expenses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `category` (`category`),
  ADD KEY `expense_date` (`expense_date`);

--
-- Indexes for table `message_history`
--
ALTER TABLE `message_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `parent_id` (`parent_id`),
  ADD KEY `status` (`status`),
  ADD KEY `message_type` (`message_type`),
  ADD KEY `idx_msg_parent_read` (`parent_id`,`is_read`);

--
-- Indexes for table `message_templates`
--
ALTER TABLE `message_templates`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `parents`
--
ALTER TABLE `parents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `parent_code` (`parent_code`),
  ADD UNIQUE KEY `uq_parents_user_id` (`user_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `receipt_number` (`receipt_number`),
  ADD KEY `parent_id` (`parent_id`),
  ADD KEY `contract_id` (`contract_id`),
  ADD KEY `payment_month` (`payment_month`);

--
-- Indexes for table `quran_current_progress`
--
ALTER TABLE `quran_current_progress`
  ADD PRIMARY KEY (`student_id`);

--
-- Indexes for table `quran_progress_history`
--
ALTER TABLE `quran_progress_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_qph_class` (`class_id`),
  ADD KEY `fk_qph_user` (`recorded_by`),
  ADD KEY `idx_qph_student_date` (`student_id`,`record_date`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `sms_settings`
--
ALTER TABLE `sms_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `staff_details`
--
ALTER TABLE `staff_details`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `staff_code` (`staff_code`),
  ADD KEY `fk_staff_user` (`user_id`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `student_code` (`student_code`),
  ADD KEY `parent_id` (`parent_id`),
  ADD KEY `fk_student_class` (`class_id`);

--
-- Indexes for table `student_attendance_plans`
--
ALTER TABLE `student_attendance_plans`
  ADD PRIMARY KEY (`student_id`);

--
-- Indexes for table `student_exam_assignments`
--
ALTER TABLE `student_exam_assignments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sea_session` (`exam_session_id`),
  ADD KEY `fk_sea_student` (`student_id`);

--
-- Indexes for table `student_transfers`
--
ALTER TABLE `student_transfers`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `subac_sessions`
--
ALTER TABLE `subac_sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_subac_class` (`class_id`);

--
-- Indexes for table `subac_session_students`
--
ALTER TABLE `subac_session_students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `session_student_unique` (`session_id`,`student_id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `teachers`
--
ALTER TABLE `teachers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `teacher_code` (`teacher_code`),
  ADD KEY `fk_teachers_user` (`user_id`),
  ADD KEY `idx_teachers_class` (`class_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `idx_users_role` (`role`),
  ADD KEY `idx_users_status` (`status`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `attendance_followups`
--
ALTER TABLE `attendance_followups`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `classes`
--
ALTER TABLE `classes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `contracts`
--
ALTER TABLE `contracts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exam_evaluations`
--
ALTER TABLE `exam_evaluations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exam_evaluation_items`
--
ALTER TABLE `exam_evaluation_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exam_sessions`
--
ALTER TABLE `exam_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exam_student_attempts`
--
ALTER TABLE `exam_student_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exam_templates`
--
ALTER TABLE `exam_templates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exam_template_items`
--
ALTER TABLE `exam_template_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `expenses`
--
ALTER TABLE `expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `message_history`
--
ALTER TABLE `message_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `message_templates`
--
ALTER TABLE `message_templates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `parents`
--
ALTER TABLE `parents`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quran_progress_history`
--
ALTER TABLE `quran_progress_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_details`
--
ALTER TABLE `staff_details`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_exam_assignments`
--
ALTER TABLE `student_exam_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_transfers`
--
ALTER TABLE `student_transfers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `subac_sessions`
--
ALTER TABLE `subac_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `subac_session_students`
--
ALTER TABLE `subac_session_students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `teachers`
--
ALTER TABLE `teachers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `fk_att_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_att_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_att_teacher` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `attendance_followups`
--
ALTER TABLE `attendance_followups`
  ADD CONSTRAINT `fk_fu_admin` FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_fu_attendance` FOREIGN KEY (`attendance_id`) REFERENCES `attendance` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fu_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `contracts`
--
ALTER TABLE `contracts`
  ADD CONSTRAINT `contracts_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `parents` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `exam_evaluations`
--
ALTER TABLE `exam_evaluations`
  ADD CONSTRAINT `fk_ee_attempt` FOREIGN KEY (`student_attempt_id`) REFERENCES `exam_student_attempts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ee_lajna` FOREIGN KEY (`lajna_user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `exam_evaluation_items`
--
ALTER TABLE `exam_evaluation_items`
  ADD CONSTRAINT `fk_eei_eval` FOREIGN KEY (`evaluation_id`) REFERENCES `exam_evaluations` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_eei_item` FOREIGN KEY (`template_item_id`) REFERENCES `exam_template_items` (`id`);

--
-- Constraints for table `exam_sessions`
--
ALTER TABLE `exam_sessions`
  ADD CONSTRAINT `fk_es_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_es_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_es_template` FOREIGN KEY (`exam_template_id`) REFERENCES `exam_templates` (`id`);

--
-- Constraints for table `exam_student_attempts`
--
ALTER TABLE `exam_student_attempts`
  ADD CONSTRAINT `fk_esa_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `student_exam_assignments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_esa_session` FOREIGN KEY (`exam_session_id`) REFERENCES `exam_sessions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_esa_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `exam_template_items`
--
ALTER TABLE `exam_template_items`
  ADD CONSTRAINT `fk_eti_template` FOREIGN KEY (`exam_template_id`) REFERENCES `exam_templates` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `parents`
--
ALTER TABLE `parents`
  ADD CONSTRAINT `fk_parents_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `quran_current_progress`
--
ALTER TABLE `quran_current_progress`
  ADD CONSTRAINT `fk_qcp_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quran_progress_history`
--
ALTER TABLE `quran_progress_history`
  ADD CONSTRAINT `fk_qph_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_qph_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_qph_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `staff_details`
--
ALTER TABLE `staff_details`
  ADD CONSTRAINT `fk_staff_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `fk_student_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `parents` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_attendance_plans`
--
ALTER TABLE `student_attendance_plans`
  ADD CONSTRAINT `fk_plan_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_exam_assignments`
--
ALTER TABLE `student_exam_assignments`
  ADD CONSTRAINT `fk_sea_session` FOREIGN KEY (`exam_session_id`) REFERENCES `exam_sessions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sea_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `subac_sessions`
--
ALTER TABLE `subac_sessions`
  ADD CONSTRAINT `fk_subac_sessions_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`);

--
-- Constraints for table `teachers`
--
ALTER TABLE `teachers`
  ADD CONSTRAINT `fk_teachers_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_teachers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
