-- Apply once to an existing Poodineh database to allow quizzes without a date window.
-- Formal exams still require both dates; application validation enforces that rule.
ALTER TABLE teacher_assessments
  MODIFY COLUMN opens_at DATETIME NULL DEFAULT NULL,
  MODIFY COLUMN closes_at DATETIME NULL DEFAULT NULL;
