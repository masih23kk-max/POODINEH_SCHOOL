-- Poodineh School: student discipline records
-- MySQL 5.7+ / MariaDB 10.2+ compatible.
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
