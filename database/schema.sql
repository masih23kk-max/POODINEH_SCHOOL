-- Poodineh School database schema
-- MySQL 5.7+ / MariaDB 10.2+; compatible with XAMPP.
-- Import this file into phpMyAdmin after selecting/creating the poodineh_school database.

CREATE DATABASE IF NOT EXISTS poodineh_school
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE poodineh_school;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(50) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  role VARCHAR(20) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  KEY idx_users_role_active (role, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS classes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  grade TINYINT UNSIGNED NOT NULL,
  class_name VARCHAR(50) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_classes_grade_name (grade, class_name),
  KEY idx_classes_active_grade (is_active, grade)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS students (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  class_id INT UNSIGNED NOT NULL,
  student_number VARCHAR(50) DEFAULT NULL,
  birth_date DATE DEFAULT NULL,
  gender VARCHAR(20) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_students_user (user_id),
  UNIQUE KEY uq_students_number (student_number),
  KEY idx_students_class (class_id),
  CONSTRAINT fk_students_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_students_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_records (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  class_id INT UNSIGNED NOT NULL,
  teacher_id INT UNSIGNED NOT NULL,
  attendance_date DATE NOT NULL,
  status VARCHAR(20) NOT NULL,
  note VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attendance_student_date (student_id, attendance_date),
  KEY idx_attendance_class_date (class_id, attendance_date),
  KEY idx_attendance_teacher_date (teacher_id, attendance_date),
  CONSTRAINT fk_attendance_student FOREIGN KEY (student_id)
    REFERENCES students (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_attendance_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_attendance_teacher FOREIGN KEY (teacher_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_grades (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  subject_name VARCHAR(100) NOT NULL DEFAULT '',
  assessment_title VARCHAR(150) NOT NULL DEFAULT '',
  grade DECIMAL(5,2) DEFAULT NULL,
  max_grade DECIMAL(5,2) NOT NULL DEFAULT 20.00,
  term VARCHAR(50) NOT NULL DEFAULT '',
  description TEXT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_student_grades_student_created (student_id, created_at),
  CONSTRAINT fk_student_grades_student FOREIGN KEY (student_id)
    REFERENCES students (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_schedules (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  class_id INT UNSIGNED NOT NULL,
  teacher_id INT UNSIGNED DEFAULT NULL,
  weekday TINYINT UNSIGNED NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  subject_name VARCHAR(100) NOT NULL,
  room VARCHAR(50) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_class_schedules_class_day_time (class_id, weekday, start_time),
  KEY idx_class_schedules_teacher_day (teacher_id, weekday),
  CONSTRAINT fk_class_schedules_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_class_schedules_teacher FOREIGN KEY (teacher_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_assignments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id INT UNSIGNED NOT NULL,
  class_id INT UNSIGNED NOT NULL,
  subject_name VARCHAR(100) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_assignment (teacher_id, class_id, subject_name),
  KEY idx_teacher_assignments_class (class_id),
  CONSTRAINT fk_teacher_assignments_teacher FOREIGN KEY (teacher_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_teacher_assignments_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_subjects (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id INT UNSIGNED NOT NULL,
  subject_name VARCHAR(100) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_subject (teacher_id, subject_name),
  CONSTRAINT fk_teacher_subjects_teacher FOREIGN KEY (teacher_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_grades (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id INT UNSIGNED NOT NULL,
  grade TINYINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_grade (teacher_id, grade),
  CONSTRAINT fk_teacher_grades_teacher FOREIGN KEY (teacher_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_password_history_user_created (user_id, created_at),
  CONSTRAINT fk_password_history_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_homework (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id INT UNSIGNED NOT NULL,
  class_id INT UNSIGNED NOT NULL,
  subject_name VARCHAR(100) NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT DEFAULT NULL,
  due_at DATETIME DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_homework_class_due (class_id, is_active, due_at),
  KEY idx_teacher_homework_teacher (teacher_id, created_at),
  CONSTRAINT fk_teacher_homework_teacher FOREIGN KEY (teacher_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_teacher_homework_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_homework_submissions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  homework_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  answer_text TEXT DEFAULT NULL,
  file_name VARCHAR(255) DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'submitted',
  teacher_feedback TEXT DEFAULT NULL,
  grade DECIMAL(5,2) DEFAULT NULL,
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_homework_submission_student (homework_id, student_id),
  KEY idx_homework_submissions_student_status (student_id, status),
  CONSTRAINT fk_homework_submissions_homework FOREIGN KEY (homework_id)
    REFERENCES teacher_homework (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_homework_submissions_student FOREIGN KEY (student_id)
    REFERENCES students (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  phone VARCHAR(20) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_parents_user (user_id),
  CONSTRAINT fk_parents_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_parents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  relationship VARCHAR(50) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_student_parent (parent_id, student_id),
  KEY idx_student_parents_student (student_id),
  CONSTRAINT fk_student_parents_parent FOREIGN KEY (parent_id)
    REFERENCES parents (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_student_parents_student FOREIGN KEY (student_id)
    REFERENCES students (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS school_announcements (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  author_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  body TEXT NOT NULL,
  audience_role VARCHAR(20) NOT NULL DEFAULT 'all',
  class_id INT UNSIGNED DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'published',
  published_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_announcements_status_published (status, published_at),
  KEY idx_announcements_audience_class (audience_role, class_id),
  CONSTRAINT fk_announcements_author FOREIGN KEY (author_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_announcements_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS teacher_assessments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id INT UNSIGNED NOT NULL,
  class_id INT UNSIGNED NOT NULL,
  subject_name VARCHAR(100) NOT NULL,
  title VARCHAR(150) NOT NULL,
  description TEXT DEFAULT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'exam',
  opens_at DATETIME DEFAULT NULL,
  closes_at DATETIME DEFAULT NULL,
  duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  attempt_limit TINYINT UNSIGNED NOT NULL DEFAULT 1,
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_assessment_class_time (class_id, status, opens_at, closes_at),
  CONSTRAINT fk_assessment_teacher FOREIGN KEY (teacher_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_assessment_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assessment_questions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  assessment_id INT UNSIGNED NOT NULL,
  question_text TEXT NOT NULL,
  option_a VARCHAR(500) NOT NULL,
  option_b VARCHAR(500) NOT NULL,
  option_c VARCHAR(500) NOT NULL,
  option_d VARCHAR(500) NOT NULL,
  correct_option CHAR(1) NOT NULL,
  points DECIMAL(6,2) NOT NULL DEFAULT 1.00,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_assessment_question_order (assessment_id, sort_order),
  CONSTRAINT fk_assessment_question_assessment FOREIGN KEY (assessment_id)
    REFERENCES teacher_assessments (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assessment_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  assessment_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  attempt_no TINYINT UNSIGNED NOT NULL DEFAULT 1,
  started_at DATETIME NOT NULL,
  submitted_at DATETIME DEFAULT NULL,
  score DECIMAL(8,2) DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'in_progress',
  PRIMARY KEY (id),
  UNIQUE KEY uq_assessment_attempt (assessment_id, student_id, attempt_no),
  KEY idx_assessment_attempt_student (student_id, assessment_id, status),
  CONSTRAINT fk_assessment_attempt_assessment FOREIGN KEY (assessment_id)
    REFERENCES teacher_assessments (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_assessment_attempt_student FOREIGN KEY (student_id)
    REFERENCES students (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assessment_attempt_answers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  attempt_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL,
  selected_option CHAR(1) DEFAULT NULL,
  is_correct TINYINT(1) NOT NULL DEFAULT 0,
  awarded_points DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attempt_question_answer (attempt_id, question_id),
  KEY idx_attempt_answer_question (question_id),
  CONSTRAINT fk_attempt_answer_attempt FOREIGN KEY (attempt_id)
    REFERENCES assessment_attempts (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_attempt_answer_question FOREIGN KEY (question_id)
    REFERENCES assessment_questions (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS school_conversations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  type VARCHAR(20) NOT NULL DEFAULT 'direct',
  class_id INT UNSIGNED DEFAULT NULL,
  title VARCHAR(180) DEFAULT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_conversation_class (class_id, type),
  KEY idx_conversation_updated (updated_at),
  CONSTRAINT fk_conversation_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_conversation_creator FOREIGN KEY (created_by)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversation_members (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  last_read_at DATETIME DEFAULT NULL,
  joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_conversation_member (conversation_id, user_id),
  KEY idx_member_user_conversation (user_id, conversation_id),
  CONSTRAINT fk_member_conversation FOREIGN KEY (conversation_id)
    REFERENCES school_conversations (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_member_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS school_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id INT UNSIGNED NOT NULL,
  sender_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  edited_at DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_school_messages_conversation (conversation_id, id),
  KEY idx_school_messages_sender (sender_id, created_at),
  CONSTRAINT fk_school_message_conversation FOREIGN KEY (conversation_id)
    REFERENCES school_conversations (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_school_message_sender FOREIGN KEY (sender_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



CREATE TABLE IF NOT EXISTS school_notifications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  author_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  body TEXT NOT NULL,
  audience_role VARCHAR(20) NOT NULL DEFAULT 'all',
  class_id INT UNSIGNED DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'published',
  expires_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_school_notifications_audience (audience_role, status, created_at),
  KEY idx_school_notifications_class (class_id, status, expires_at),
  CONSTRAINT fk_school_notification_author FOREIGN KEY (author_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_school_notification_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_reads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  notification_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_notification_read_user (notification_id, user_id),
  KEY idx_notification_reads_user (user_id, read_at),
  CONSTRAINT fk_notification_read_notification FOREIGN KEY (notification_id)
    REFERENCES school_notifications (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_notification_read_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  attempt_key CHAR(64) NOT NULL,
  attempted_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_login_attempt_key_time (attempt_key, attempted_at),
  KEY idx_login_attempt_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_discipline_records (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  class_id INT UNSIGNED NOT NULL,
  teacher_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  description TEXT DEFAULT NULL,
  severity VARCHAR(20) NOT NULL DEFAULT 'notice',
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  parent_visible TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_discipline_student_created (student_id, created_at),
  KEY idx_discipline_class_created (class_id, created_at),
  KEY idx_discipline_teacher_created (teacher_id, created_at),
  KEY idx_discipline_status_created (status, created_at),
  CONSTRAINT fk_discipline_student FOREIGN KEY (student_id)
    REFERENCES students (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_discipline_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_discipline_teacher FOREIGN KEY (teacher_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
