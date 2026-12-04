-- Preserve student grades, homework submissions, assessment attempts and authored messages.
-- Run once on existing databases after taking a verified backup.
ALTER TABLE student_grades
  DROP FOREIGN KEY fk_student_grades_student,
  ADD CONSTRAINT fk_student_grades_student
    FOREIGN KEY (student_id) REFERENCES students (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE student_homework_submissions
  DROP FOREIGN KEY fk_homework_submissions_student,
  ADD CONSTRAINT fk_homework_submissions_student
    FOREIGN KEY (student_id) REFERENCES students (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE assessment_attempts
  DROP FOREIGN KEY fk_assessment_attempt_student,
  ADD CONSTRAINT fk_assessment_attempt_student
    FOREIGN KEY (student_id) REFERENCES students (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE school_conversations
  DROP FOREIGN KEY fk_conversation_creator,
  ADD CONSTRAINT fk_conversation_creator
    FOREIGN KEY (created_by) REFERENCES users (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE school_messages
  DROP FOREIGN KEY fk_school_message_sender,
  ADD CONSTRAINT fk_school_message_sender
    FOREIGN KEY (sender_id) REFERENCES users (id)
    ON DELETE RESTRICT ON UPDATE CASCADE;
