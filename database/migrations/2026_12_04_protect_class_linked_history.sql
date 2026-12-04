-- Preserve class-linked schedules, homework submissions, assessments, announcements,
-- notifications and class conversations if a class is ever deleted.
-- Run once on existing databases after taking a verified backup.
ALTER TABLE class_schedules
  DROP FOREIGN KEY fk_class_schedules_class;
ALTER TABLE class_schedules
  ADD CONSTRAINT fk_class_schedules_class
    FOREIGN KEY (class_id) REFERENCES classes (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE teacher_homework
  DROP FOREIGN KEY fk_teacher_homework_class;
ALTER TABLE teacher_homework
  ADD CONSTRAINT fk_teacher_homework_class
    FOREIGN KEY (class_id) REFERENCES classes (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE school_announcements
  DROP FOREIGN KEY fk_announcements_class;
ALTER TABLE school_announcements
  ADD CONSTRAINT fk_announcements_class
    FOREIGN KEY (class_id) REFERENCES classes (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE teacher_assessments
  DROP FOREIGN KEY fk_assessment_class;
ALTER TABLE teacher_assessments
  ADD CONSTRAINT fk_assessment_class
    FOREIGN KEY (class_id) REFERENCES classes (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE school_conversations
  DROP FOREIGN KEY fk_conversation_class;
ALTER TABLE school_conversations
  ADD CONSTRAINT fk_conversation_class
    FOREIGN KEY (class_id) REFERENCES classes (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE school_notifications
  DROP FOREIGN KEY fk_school_notification_class;
ALTER TABLE school_notifications
  ADD CONSTRAINT fk_school_notification_class
    FOREIGN KEY (class_id) REFERENCES classes (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;
