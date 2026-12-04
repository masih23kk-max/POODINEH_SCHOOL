-- Prevent permanent deletion of teachers or classes from silently removing their assignment records.
ALTER TABLE teacher_assignments
  DROP FOREIGN KEY fk_teacher_assignments_teacher,
  ADD CONSTRAINT fk_teacher_assignments_teacher FOREIGN KEY (teacher_id)
    REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE teacher_assignments
  DROP FOREIGN KEY fk_teacher_assignments_class,
  ADD CONSTRAINT fk_teacher_assignments_class FOREIGN KEY (class_id)
    REFERENCES classes (id) ON DELETE RESTRICT ON UPDATE CASCADE;
