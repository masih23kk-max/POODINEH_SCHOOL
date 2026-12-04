-- Preserve teacher-authored homework, announcements, assessments, messages,
-- notifications, schedules and other school records when an account is deleted.
-- Run once on existing databases after taking a verified backup.
ALTER TABLE class_schedules
  DROP FOREIGN KEY fk_class_schedules_teacher;
ALTER TABLE class_schedules
  ADD CONSTRAINT fk_class_schedules_teacher
    FOREIGN KEY (teacher_id) REFERENCES users (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE teacher_homework
  DROP FOREIGN KEY fk_teacher_homework_teacher;
ALTER TABLE teacher_homework
  ADD CONSTRAINT fk_teacher_homework_teacher
    FOREIGN KEY (teacher_id) REFERENCES users (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE school_announcements
  DROP FOREIGN KEY fk_announcements_author;
ALTER TABLE school_announcements
  ADD CONSTRAINT fk_announcements_author
    FOREIGN KEY (author_id) REFERENCES users (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE teacher_assessments
  DROP FOREIGN KEY fk_assessment_teacher;
ALTER TABLE teacher_assessments
  ADD CONSTRAINT fk_assessment_teacher
    FOREIGN KEY (teacher_id) REFERENCES users (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE school_notifications
  DROP FOREIGN KEY fk_school_notification_author;
ALTER TABLE school_notifications
  ADD CONSTRAINT fk_school_notification_author
    FOREIGN KEY (author_id) REFERENCES users (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;
