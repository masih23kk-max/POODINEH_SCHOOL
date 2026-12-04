-- Keep the teacher homework form's optional deadline compatible with existing databases.
-- The application accepts titles up to 200 characters.
ALTER TABLE teacher_homework
  MODIFY COLUMN title VARCHAR(200) NOT NULL,
  MODIFY COLUMN due_at DATETIME NULL DEFAULT NULL;
