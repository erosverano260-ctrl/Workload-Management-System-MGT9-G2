-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 09, 2026 at 04:07 PM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `workload_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `photo` varchar(120) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`admin_id`, `username`, `full_name`, `password`, `created_at`, `photo`) VALUES
(1, 'eros', 'erosgubalane', '$2y$10$JTVQavMinrB1ShluyVs/c.9sjkp2ubtMbVDZAjMyYoWopBXuM2EeS', '2026-11-01 10:40:18', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `courses`
--

CREATE TABLE `courses` (
  `course_id` int(11) NOT NULL,
  `course_code` varchar(10) NOT NULL,
  `course_name` varchar(100) NOT NULL,
  `major` varchar(100) NOT NULL DEFAULT 'General',
  `year_level` tinyint(4) NOT NULL,
  `units` tinyint(4) NOT NULL,
  `status` enum('Open','Closed') DEFAULT 'Open'
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `courses`
--

INSERT INTO `courses` (`course_id`, `course_code`, `course_name`, `major`, `year_level`, `units`, `status`) VALUES
(3, 'IP123', 'Programming', 'General', 2, 2, 'Open'),
(6, 'ECE201', 'Circuit Analysis', 'General', 2, 1, 'Open'),
(7, 'ECE202', 'Digital Electronics', 'General', 2, 3, 'Open'),
(8, 'ECE301', 'Control Systems Engineering', 'General', 3, 3, 'Open'),
(9, 'ECE302', 'Microprocessor Systems', 'General', 3, 3, 'Open'),
(10, 'ECE401', 'Power Systems Analysis', 'General', 4, 3, 'Open'),
(11, 'ECE402', 'Engineering Design Project', 'General', 4, 3, 'Open'),
(12, 'TLE8', 'le', 'General', 2, 1, 'Open'),
(13, 'Net102', 'Advance networking 2', 'Networking', 4, 2, 'Open'),
(14, 'EE401', 'Power System Analysis', 'Power Systems Engineering', 4, 3, 'Open'),
(15, 'EE403', 'Digital Electronics', 'Electronic Engineering', 4, 3, 'Open'),
(16, 'EE404', 'Microprocessor Systems', 'Electronic Engineering', 4, 3, 'Open');

-- --------------------------------------------------------

--
-- Table structure for table `designations`
--

CREATE TABLE `designations` (
  `designation_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `hours` decimal(4,1) NOT NULL DEFAULT 0.0,
  `service_credit` decimal(4,1) NOT NULL DEFAULT 0.0
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `designations`
--

INSERT INTO `designations` (`designation_id`, `name`, `hours`, `service_credit`) VALUES
(1, 'Dept. Chair', 0.0, 0.0),
(2, 'BSEE Adviser', 0.0, 0.0);

-- --------------------------------------------------------

--
-- Table structure for table `faculty`
--

CREATE TABLE `faculty` (
  `faculty_id` int(11) NOT NULL,
  `username` varchar(255) NOT NULL,
  `faculty_name` varchar(100) NOT NULL,
  `specialty` varchar(100) DEFAULT NULL,
  `available_days` varchar(30) DEFAULT NULL,
  `available_from` time DEFAULT NULL,
  `available_to` time DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `role` varchar(255) NOT NULL,
  `photo` varchar(120) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `faculty`
--

INSERT INTO `faculty` (`faculty_id`, `username`, `faculty_name`, `specialty`, `available_days`, `available_from`, `available_to`, `password`, `must_change_password`, `role`, `photo`) VALUES
(1, 'ramon.torres', 'Engr. Ramon Torres', 'Power Systems', 'Mon,Tue,Wed', '08:00:00', '12:00:00', '!', 0, 'instructor', NULL),
(2, 'liza.fernandez', 'Engr. Liza Fernandez', 'Control Systems', 'Tue,Wed,Thu', '13:00:00', '17:00:00', '$2y$10$nb/RzEATXIOLZGWzI1ziu.obDNQGQKu3dLhWcRsmImPcASg0.zPuS', 0, 'instructor', NULL),
(3, 'michael.ong', 'Engr. Michael Ong', 'Electronics', 'Mon,Wed,Fri', '09:00:00', '15:00:00', '!', 0, 'instructor', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `faculty_designations`
--

CREATE TABLE `faculty_designations` (
  `fd_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `designation_id` int(11) NOT NULL,
  `status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `decided_at` timestamp NULL DEFAULT NULL,
  `decision_note` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `faculty_designations`
--

INSERT INTO `faculty_designations` (`fd_id`, `faculty_id`, `designation_id`, `status`, `created_at`, `decided_at`, `decision_note`) VALUES
(2, 2, 2, 'Approved', '2026-11-21 13:29:27', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `notif_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `kind` varchar(20) NOT NULL DEFAULT 'info',
  `title` varchar(150) NOT NULL,
  `body` varchar(500) NOT NULL DEFAULT '',
  `link` varchar(100) NOT NULL DEFAULT '',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `overload_sessions`
--

CREATE TABLE `overload_sessions` (
  `session_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `day_of_week` varchar(10) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `decided_at` timestamp NULL DEFAULT NULL,
  `decision_note` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `overload_sessions`
--

INSERT INTO `overload_sessions` (`session_id`, `faculty_id`, `day_of_week`, `start_time`, `end_time`, `status`, `created_at`, `decided_at`, `decision_note`) VALUES
(1, 2, 'Monday', '13:00:00', '14:00:00', 'Pending', '2026-11-21 13:01:57', NULL, NULL),
(2, 2, 'Tuesday', '16:00:00', '17:00:00', 'Pending', '2026-11-21 13:02:13', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `password_requests`
--

CREATE TABLE `password_requests` (
  `request_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `handled` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rooms`
--

CREATE TABLE `rooms` (
  `room_id` int(11) NOT NULL,
  `room_code` varchar(100) NOT NULL,
  `room_name` varchar(50) NOT NULL,
  `capacity` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `rooms`
--

INSERT INTO `rooms` (`room_id`, `room_code`, `room_name`, `capacity`) VALUES
(1, '103', 'ENGINEERING LABORATORY', 40),
(2, '101', 'Lab 2', 40),
(3, '303', 'Room 303', 40);

-- --------------------------------------------------------

--
-- Table structure for table `schedules`
--

CREATE TABLE `schedules` (
  `schedule_id` int(11) NOT NULL,
  `semester_id` int(11) DEFAULT NULL,
  `course_id` int(11) NOT NULL,
  `faculty_id` int(11) DEFAULT NULL,
  `room_id` int(11) NOT NULL,
  `section` varchar(20) DEFAULT NULL,
  `class_type` enum('Lecture','Laboratory') NOT NULL DEFAULT 'Lecture',
  `day_of_week` varchar(10) DEFAULT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `cell_color` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedule_change_requests`
--

CREATE TABLE `schedule_change_requests` (
  `request_id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `schedule_ids` varchar(255) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `old_day` varchar(20) NOT NULL,
  `old_start` time NOT NULL,
  `old_end` time NOT NULL,
  `new_day` varchar(20) NOT NULL,
  `new_start` time NOT NULL,
  `new_end` time NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'Pending',
  `faculty_note` varchar(200) DEFAULT NULL,
  `decision_note` varchar(200) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `decided_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `semesters`
--

CREATE TABLE `semesters` (
  `semester_id` int(11) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `term` enum('1st Semester','2nd Semester','Summer') NOT NULL,
  `status` enum('Draft','Active','Completed','Archived') NOT NULL DEFAULT 'Draft',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `semesters`
--

INSERT INTO `semesters` (`semester_id`, `academic_year`, `term`, `status`, `created_by`, `created_at`, `completed_at`) VALUES
(6, '2026-2027', '2nd Semester', 'Active', 1, '2026-12-09 14:54:16', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `semester_activity`
--

CREATE TABLE `semester_activity` (
  `activity_id` bigint(20) NOT NULL,
  `semester_id` int(11) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `action` varchar(40) NOT NULL,
  `details` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `semester_activity`
--

INSERT INTO `semester_activity` (`activity_id`, `semester_id`, `admin_id`, `action`, `details`, `created_at`) VALUES
(21, 6, 1, 'Created', 'Semester record created.', '2026-12-09 14:54:16'),
(22, 6, 1, 'Subjects removed', '8 subject(s) removed from the semester.', '2026-12-09 14:54:31'),
(23, 6, 1, 'Subjects removed', '1 subject(s) removed from the semester.', '2026-12-09 14:54:42'),
(24, 6, 1, 'Subjects removed', '1 subject(s) removed from the semester.', '2026-12-09 14:54:48'),
(25, 6, 1, 'Activated', 'Semester set as the active semester.', '2026-12-09 14:55:09');

-- --------------------------------------------------------

--
-- Table structure for table `semester_courses`
--

CREATE TABLE `semester_courses` (
  `semester_id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `added_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `semester_courses`
--

INSERT INTO `semester_courses` (`semester_id`, `course_id`, `added_at`) VALUES
(6, 15, '2026-12-09 14:54:16'),
(6, 16, '2026-12-09 14:54:16');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `uq_admin_username` (`username`);

--
-- Indexes for table `courses`
--
ALTER TABLE `courses`
  ADD PRIMARY KEY (`course_id`),
  ADD UNIQUE KEY `course_code` (`course_code`);

--
-- Indexes for table `designations`
--
ALTER TABLE `designations`
  ADD PRIMARY KEY (`designation_id`),
  ADD UNIQUE KEY `uq_designation_name` (`name`);

--
-- Indexes for table `faculty`
--
ALTER TABLE `faculty`
  ADD PRIMARY KEY (`faculty_id`),
  ADD UNIQUE KEY `uq_faculty_username` (`username`);

--
-- Indexes for table `faculty_designations`
--
ALTER TABLE `faculty_designations`
  ADD PRIMARY KEY (`fd_id`),
  ADD UNIQUE KEY `uq_fac_des` (`faculty_id`,`designation_id`),
  ADD KEY `idx_fd_des` (`designation_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`notif_id`),
  ADD KEY `idx_faculty_read` (`faculty_id`,`is_read`);

--
-- Indexes for table `overload_sessions`
--
ALTER TABLE `overload_sessions`
  ADD PRIMARY KEY (`session_id`),
  ADD KEY `idx_overload_faculty` (`faculty_id`);

--
-- Indexes for table `password_requests`
--
ALTER TABLE `password_requests`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `idx_pr_faculty` (`faculty_id`);

--
-- Indexes for table `rooms`
--
ALTER TABLE `rooms`
  ADD PRIMARY KEY (`room_id`);

--
-- Indexes for table `schedules`
--
ALTER TABLE `schedules`
  ADD PRIMARY KEY (`schedule_id`),
  ADD KEY `course_id` (`course_id`),
  ADD KEY `faculty_id` (`faculty_id`),
  ADD KEY `room_id` (`room_id`),
  ADD KEY `idx_schedules_semester` (`semester_id`);

--
-- Indexes for table `schedule_change_requests`
--
ALTER TABLE `schedule_change_requests`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `idx_scr_status` (`status`,`created_at`),
  ADD KEY `idx_scr_faculty` (`faculty_id`,`status`);

--
-- Indexes for table `semesters`
--
ALTER TABLE `semesters`
  ADD PRIMARY KEY (`semester_id`),
  ADD UNIQUE KEY `uq_semester_year_term` (`academic_year`,`term`),
  ADD KEY `idx_semester_status` (`status`);

--
-- Indexes for table `semester_activity`
--
ALTER TABLE `semester_activity`
  ADD PRIMARY KEY (`activity_id`),
  ADD KEY `idx_semester_activity` (`semester_id`,`created_at`);

--
-- Indexes for table `semester_courses`
--
ALTER TABLE `semester_courses`
  ADD PRIMARY KEY (`semester_id`,`course_id`),
  ADD KEY `fk_semester_courses_course` (`course_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `courses`
--
ALTER TABLE `courses`
  MODIFY `course_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `designations`
--
ALTER TABLE `designations`
  MODIFY `designation_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `faculty`
--
ALTER TABLE `faculty`
  MODIFY `faculty_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `faculty_designations`
--
ALTER TABLE `faculty_designations`
  MODIFY `fd_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `notif_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `overload_sessions`
--
ALTER TABLE `overload_sessions`
  MODIFY `session_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `password_requests`
--
ALTER TABLE `password_requests`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rooms`
--
ALTER TABLE `rooms`
  MODIFY `room_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `schedules`
--
ALTER TABLE `schedules`
  MODIFY `schedule_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=69;

--
-- AUTO_INCREMENT for table `schedule_change_requests`
--
ALTER TABLE `schedule_change_requests`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `semesters`
--
ALTER TABLE `semesters`
  MODIFY `semester_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `semester_activity`
--
ALTER TABLE `semester_activity`
  MODIFY `activity_id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `faculty_designations`
--
ALTER TABLE `faculty_designations`
  ADD CONSTRAINT `fk_fd_designation` FOREIGN KEY (`designation_id`) REFERENCES `designations` (`designation_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fd_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`) ON DELETE CASCADE;

--
-- Constraints for table `overload_sessions`
--
ALTER TABLE `overload_sessions`
  ADD CONSTRAINT `fk_overload_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`) ON DELETE CASCADE;

--
-- Constraints for table `password_requests`
--
ALTER TABLE `password_requests`
  ADD CONSTRAINT `fk_pr_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`) ON DELETE CASCADE;

--
-- Constraints for table `schedules`
--
ALTER TABLE `schedules`
  ADD CONSTRAINT `fk_schedules_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `schedules_ibfk_1` FOREIGN KEY (`course_id`) REFERENCES `courses` (`course_id`),
  ADD CONSTRAINT `schedules_ibfk_2` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`faculty_id`),
  ADD CONSTRAINT `schedules_ibfk_3` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`room_id`);

--
-- Constraints for table `semester_activity`
--
ALTER TABLE `semester_activity`
  ADD CONSTRAINT `fk_semester_activity_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`) ON DELETE CASCADE;

--
-- Constraints for table `semester_courses`
--
ALTER TABLE `semester_courses`
  ADD CONSTRAINT `fk_semester_courses_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`course_id`),
  ADD CONSTRAINT `fk_semester_courses_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
