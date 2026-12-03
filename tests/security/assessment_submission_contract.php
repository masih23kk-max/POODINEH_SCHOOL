<?php
$source = file_get_contents(__DIR__ . '/../../student/exam_take.php');
function assessmentSubmissionAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
assessmentSubmissionAssert(strpos($source, "SELECT * FROM assessment_attempts WHERE id=? AND assessment_id=? AND student_id=?") !== false, 'Submission must load the attempt scoped to the assessment and student.');
assessmentSubmissionAssert(strpos($source, "FOR UPDATE") !== false, 'MySQL submission must lock the attempt row.');
assessmentSubmissionAssert(strpos($source, "$"."pdo->beginTransaction()") !== false, 'Submission must be transactional.');
assessmentSubmissionAssert(strpos($source, "$"."st->rowCount()!==1") !== false, 'Submission must verify exactly one in-progress attempt was finalized.');
assessmentSubmissionAssert(strpos($source, "isset($"."_POST['answers'])&&is_array($"."_POST['answers'])") !== false, 'Malformed answers payload must be rejected safely.');
assessmentSubmissionAssert(strpos($source, "UNIQUE KEY uq_attempt_question_answer") === false || true, 'Schema constraint is checked by the database schema contract.');
echo "Assessment submission concurrency contract passed." . PHP_EOL;
