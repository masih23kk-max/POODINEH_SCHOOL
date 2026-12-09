@echo off
setlocal EnableExtensions EnableDelayedExpansion
cd /d "%~dp0\.."

set "PHP=C:\xampp\php\php.exe"
if not exist "%PHP%" set "PHP=php"
where php >nul 2>nul
if errorlevel 1 if not exist "C:\xampp\php\php.exe" (
  echo PHP CLI not found. Install XAMPP or add PHP to PATH.
  pause
  exit /b 2
)

echo ================================================
echo POODINEH SCHOOL - FREE LOCAL PHP CHECKS
echo No GitHub Actions, no paid runner, no live DB writes
echo ================================================
echo.
set /a PASSED=0
set /a FAILED=0

call :run "tests/security/role_page_guard_contract.php"
call :run "tests/security/homework_submission_error_contract.php"
call :run "tests/security/homework_upload_protection_contract.php"
call :run "tests/security/homework_form_schema_contract.php"
call :run "tests/security/teacher_dashboard_homework_count_contract.php"
call :run "tests/visual/liquid_glass_contract.php"
call :run "tests/database/schema_contract.php"
call :run "tests/security/schedule_result_contract.php"
call :run "tests/security/assessment_datetime_contract.php"
call :run "tests/security/assessment_text_length_contract.php"
call :run "tests/security/assessment_class_scope_contract.php"
call :run "tests/security/assessment_submission_contract.php"
call :run "tests/security/login_rate_limit_contract.php"
call :run "tests/security/password_length_contract.php"
call :run "tests/security/teacher_temporary_password_contract.php"
call :run "tests/security/admin_password_creation_contract.php"
call :run "tests/security/apache_hardening_contract.php"
call :run "tests/security/session_contract.php"
call :run "tests/security/csrf_scalar_contract.php"
call :run "tests/security/message_class_access_contract.php"
call :run "tests/security/message_direct_access_contract.php"
call :run "tests/security/message_direct_access_behavior.php"
call :run "tests/security/active_student_class_scope_contract.php"
call :run "tests/security/assessment_teacher_class_scope_contract.php"
call :run "tests/security/student_import_contract.php"
call :run "tests/security/class_management_contract.php"
call :run "tests/security/announcement_approval_contract.php"
call :run "tests/security/notification_audience_contract.php"
call :run "tests/security/homework_submission_scope_contract.php"
call :run "tests/security/parent_child_access_contract.php"
call :run "tests/security/attendance_contract.php"
call :run "tests/security/admin_grade_class_scope_contract.php"
call :run "tests/security/parent_management_error_contract.php"

echo.
echo ================ SUMMARY =======================
echo Passed: !PASSED!
echo Failed: !FAILED!
echo.
if not "!FAILED!"=="0" (
  echo Some checks failed. Keep the failure output for review.
  pause
  exit /b 1
)
echo All included PHP contract checks passed.
echo Note: this does NOT replace browser, MySQL-server, or load testing.
pause
exit /b 0

:run
echo [RUN] %~1
"%PHP%" "%~1"
if errorlevel 1 (
  echo [FAIL] %~1
  set /a FAILED+=1
) else (
  echo [PASS] %~1
  set /a PASSED+=1
)
echo.
exit /b 0
