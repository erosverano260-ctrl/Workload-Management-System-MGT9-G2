-- Semester Management migration for workload_system (MariaDB/MySQL)
-- Run once in phpMyAdmin after selecting the workload_system database.

CREATE TABLE IF NOT EXISTS semesters (
  semester_id INT NOT NULL AUTO_INCREMENT,
  academic_year VARCHAR(20) NOT NULL,
  term ENUM('1st Semester','2nd Semester','Summer') NOT NULL,
  status ENUM('Draft','Active','Completed','Archived') NOT NULL DEFAULT 'Draft',
  created_by INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  PRIMARY KEY (semester_id),
  UNIQUE KEY uq_semester_year_term (academic_year, term),
  KEY idx_semester_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS semester_courses (
  semester_id INT NOT NULL,
  course_id INT NOT NULL,
  added_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (semester_id, course_id),
  CONSTRAINT fk_semester_courses_semester FOREIGN KEY (semester_id) REFERENCES semesters(semester_id) ON DELETE CASCADE,
  CONSTRAINT fk_semester_courses_course FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS semester_activity (
  activity_id BIGINT NOT NULL AUTO_INCREMENT,
  semester_id INT NOT NULL,
  admin_id INT NULL,
  action VARCHAR(40) NOT NULL,
  details VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (activity_id),
  KEY idx_semester_activity (semester_id, created_at),
  CONSTRAINT fk_semester_activity_semester FOREIGN KEY (semester_id) REFERENCES semesters(semester_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE schedules ADD COLUMN IF NOT EXISTS semester_id INT NULL AFTER schedule_id;
ALTER TABLE schedules ADD INDEX IF NOT EXISTS idx_schedules_semester (semester_id);
ALTER TABLE schedules ADD CONSTRAINT fk_schedules_semester FOREIGN KEY (semester_id) REFERENCES semesters(semester_id) ON DELETE SET NULL;
