const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const errors = [];
  try {
    for (const viewport of [
      { name: 'desktop', width: 1440, height: 1000 },
      { name: 'mobile', width: 390, height: 844 }
    ]) {
      const page = await browser.newPage({ viewport: { width: viewport.width, height: viewport.height } });
      page.on('pageerror', error => errors.push(error.message));
      const response = await page.goto('http://127.0.0.1:8000/index.php', { waitUntil: 'networkidle' });
      assert.equal(response.status(), 200, 'Homepage should return HTTP 200');
      const databaseDiagnosticResponse = await page.request.get('http://127.0.0.1:8000/test_db.php');
      assert.equal(databaseDiagnosticResponse.status(), 404, 'Database diagnostic must not be accessible over HTTP');
      assert.match(await page.title(), /پودینه/, 'Homepage title should include Poodineh');
      await page.locator('.hero-section').waitFor();

      // First keyboard stop is the visible-on-focus skip link.
      await page.keyboard.press('Tab');
      assert.equal(await page.evaluate(() => document.activeElement.className), 'skip-link');
      await page.waitForFunction(() => {
        const top = document.querySelector('.skip-link').getBoundingClientRect().top;
        return top >= 0 && top < 80;
      }, null, { timeout: 1500 });
      const skipLinkTop = await page.locator('.skip-link').evaluate(element => element.getBoundingClientRect().top);
      assert.ok(skipLinkTop >= 0 && skipLinkTop < 80, 'Skip link should move into view on keyboard focus');
      await page.locator('.skip-link').click();
      assert.equal(new URL(page.url()).hash, '#main-content');
      assert.equal(await page.evaluate(() => document.activeElement.id), 'main-content', 'Skip link should focus the main content target');

      await page.locator('.role-card[data-role="admin"]').waitFor();
      await page.locator('#features').waitFor();
      await page.locator('#preview').waitFor();
      await page.locator('.student-dashboard-preview').waitFor();
      await page.locator('.admin-dashboard-preview').waitFor();
      assert.equal(await page.locator('.login-footer a').count(), 0, 'Password recovery guidance must not link back to the same login page');
      assert.ok((await page.locator('.login-footer').innerText()).includes('مدیر مدرسه'), 'Forgotten password guidance should direct the user to school support');

      for (const role of ['student', 'teacher', 'parent', 'admin']) {
        await page.locator(`.role-card[data-role="${role}"]`).waitFor();
        assert.equal(
          await page.locator(`.role-card[data-role="${role}"]`).getAttribute('href'),
          `login.php?role=${role}`,
          `Homepage should link the ${role} role to its login page`
        );
      }

      // Role selection updates the actual login form and exposes the selected state.
      await page.locator('.role-card[data-role="teacher"]').click();
      assert.equal(await page.locator('#selectedRole').inputValue(), 'teacher');
      assert.equal(await page.locator('.role-card[data-role="teacher"]').getAttribute('aria-current'), 'true');
      await page.locator('.role-card[data-role="student"]').click();
      assert.equal(await page.locator('#selectedRole').inputValue(), 'student');

      // Theme selection is accessible and persists across page reloads.
      const themeToggle = page.locator('#themeToggle');
      await themeToggle.click();
      assert.ok(await page.locator('body').evaluate(body => body.classList.contains('dark-mode')));
      assert.equal(await themeToggle.getAttribute('aria-pressed'), 'true');
      assert.equal(await page.evaluate(() => localStorage.getItem('poodineh-theme')), 'dark');
      await page.waitForFunction(() => getComputedStyle(document.getElementById('username')).backgroundColor === 'rgb(17, 16, 27)', null, { timeout: 2000 });
      const darkLoginInputBackground = await page.locator('#username').evaluate(element => getComputedStyle(element).backgroundColor);
      assert.equal(darkLoginInputBackground, 'rgb(17, 16, 27)', 'Dark theme should transition the credential field to its deep panel');
      const darkHeaderBackground = await page.locator('.main-header').evaluate(element => getComputedStyle(element).backgroundColor);
      assert.match(darkHeaderBackground, /28,\s*26,\s*42/, 'Dark theme header should use the dark glass panel');
      await page.reload({ waitUntil: 'networkidle' });
      assert.ok(await page.locator('body').evaluate(body => body.classList.contains('dark-mode')));
      assert.equal(await page.locator('#themeToggle').getAttribute('aria-pressed'), 'true');
      assert.equal(await page.locator('#username').evaluate(element => getComputedStyle(element).backgroundColor), 'rgb(17, 16, 27)', 'Saved dark theme should restore dark login fields');
      await page.locator('#themeToggle').click();
      assert.equal(await page.evaluate(() => localStorage.getItem('poodineh-theme')), 'light');
      assert.equal(await page.locator('body').evaluate(body => body.classList.contains('dark-mode')), false, 'Light theme should be active after toggling back');
      await page.waitForFunction(() => getComputedStyle(document.getElementById('username')).backgroundColor === 'rgba(255, 255, 255, 0.94)', null, { timeout: 2000 });
      const adminPreviewBackground = await page.locator('.admin-dashboard-preview').evaluate(element => getComputedStyle(element).backgroundColor);
      assert.equal(adminPreviewBackground, 'rgb(17, 16, 27)', 'Admin preview should remain dark in the reference composition');
      const studentSidebarBackground = await page.locator('.student-dashboard-preview .preview-sidebar').evaluate(element => getComputedStyle(element).backgroundColor);
      assert.equal(studentSidebarBackground, 'rgb(28, 26, 42)', 'Student preview should retain its dark sidebar');
      const loginInputBackground = await page.locator('#username').evaluate(element => getComputedStyle(element).backgroundColor);
      assert.match(loginInputBackground, /255,\s*255,\s*255/, 'Login fields should remain bright and readable');

      if (viewport.name === 'desktop') {
        await page.mouse.move(20, 20);
        const wrapperTransform = await page.locator('.hero-illustration').evaluate(element => element.style.transform);
        assert.match(wrapperTransform, /translate3d/, 'Fine-pointer parallax should move the illustration wrapper');
        assert.equal(await page.locator('.hero-image').evaluate(image => image.style.transform), '', 'Parallax must not overwrite the hero image floating animation');
        await page.mouse.move(1440, 1000);
      }

      const brokenImages = await page.locator('img').evaluateAll(images =>
        images.filter(image => !image.complete || image.naturalWidth === 0).map(image => image.getAttribute('src'))
      );
      assert.deepEqual(brokenImages, [], 'All homepage images should load');

      if (viewport.name === 'mobile') {
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        assert.ok(overflow <= 2, `Mobile layout should not overflow horizontally (overflow: ${overflow}px)`);
      }

      // Scroll through reveal sections before a full-page screenshot so the capture reflects visible content.
      for (const card of await page.locator('.feature-card').all()) {
        await card.scrollIntoViewIfNeeded();
      }
      await page.locator('#about').scrollIntoViewIfNeeded();
      await page.locator('#contact').scrollIntoViewIfNeeded();
      await page.waitForTimeout(800);
      const featureOpacities = await page.locator('.feature-card').evaluateAll(cards => cards.map(card => getComputedStyle(card).opacity));
      assert.ok(featureOpacities.every(opacity => opacity === '1'), 'Feature cards should reveal when scrolled into view');
      await page.evaluate(() => window.scrollTo(0, 0));
      await page.waitForTimeout(100);

      await page.screenshot({ path: `test-results/poodineh-${viewport.name}.png`, fullPage: true });
      await page.close();
    }

    // Reduced-motion users should see content immediately and receive no parallax movement.
    const reducedMotionPage = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    await reducedMotionPage.emulateMedia({ reducedMotion: 'reduce' });
    await reducedMotionPage.goto('http://127.0.0.1:8000/index.php', { waitUntil: 'networkidle' });
    await reducedMotionPage.mouse.move(1200, 420);
    assert.equal(await reducedMotionPage.locator('.hero-illustration').evaluate(element => element.style.transform), '', 'Reduced motion must disable hero parallax');
    const reducedFeatureStates = await reducedMotionPage.locator('.feature-card').evaluateAll(cards => cards.map(card => ({
      visible: card.classList.contains('is-visible'),
      reveal: card.classList.contains('reveal')
    })));
    assert.ok(reducedFeatureStates.every(state => state.visible && !state.reveal), 'Reduced motion should reveal feature content without entrance animation');
    await reducedMotionPage.close();

    const roleTitles = {
      student: 'دانش‌آموز',
      teacher: 'معلم',
      parent: 'والدین',
      admin: 'مدیر مدرسه'
    };
    const loginPage = await browser.newPage();
    loginPage.on('pageerror', error => errors.push(error.message));

    for (const [role, title] of Object.entries(roleTitles)) {
      const response = await loginPage.goto(`http://127.0.0.1:8000/login.php?role=${role}`, { waitUntil: 'networkidle' });
      assert.equal(response.status(), 200, `Login page for ${role} should return HTTP 200`);
      assert.match(await loginPage.title(), new RegExp(title), `Login page title should identify ${role}`);
      assert.equal(await loginPage.locator('input[name="role"]').inputValue(), role, `Login form should submit the selected ${role} role`);
      await loginPage.locator('input[name="username"][required]').waitFor();
      await loginPage.locator('input[name="password"][required]').waitFor();
      await loginPage.locator('form.login-form[method="post"]').waitFor();
    }
    await loginPage.close();

    // Authentication must reject bad credentials, role mismatch, and inactive accounts.
    const rejectedLoginCases = [
      { role: 'admin', username: 'ci_admin', password: 'WrongPassword!', expected: /نام کاربری، رمز عبور یا نقش اشتباه است/ },
      { role: 'teacher', username: 'ci_admin', password: 'TestPass123!', expected: /نام کاربری، رمز عبور یا نقش اشتباه است/ },
      { role: 'admin', username: 'ci_inactive_admin', password: 'TestPass123!', expected: /حساب کاربری شما غیرفعال است/ }
    ];

    for (const testCase of rejectedLoginCases) {
      const rejectedPage = await browser.newPage();
      await rejectedPage.goto(`http://127.0.0.1:8000/login.php?role=${testCase.role}`, { waitUntil: 'networkidle' });
      await rejectedPage.locator('input[name="username"]').fill(testCase.username);
      await rejectedPage.locator('input[name="password"]').fill(testCase.password);
      await Promise.all([
        rejectedPage.waitForNavigation({ waitUntil: 'networkidle' }),
        rejectedPage.locator('button[type="submit"]').click()
      ]);
      assert.match(
        await rejectedPage.locator('.login-error').innerText(),
        testCase.expected,
        `Login should be rejected for ${testCase.username} (${testCase.role})`
      );
      await rejectedPage.close();
    }

    // Login POST must reject a missing anti-CSRF token before credential processing.
    const csrfLoginPage = await browser.newPage();
    await csrfLoginPage.goto('http://127.0.0.1:8000/login.php?role=admin', { waitUntil: 'networkidle' });
    await csrfLoginPage.locator('input[name="username"]').fill('ci_admin');
    await csrfLoginPage.locator('input[name="password"]').fill('TestPass123!');
    await csrfLoginPage.locator('input[name="csrf_token"]').evaluate(element => element.remove());
    await Promise.all([
      csrfLoginPage.waitForNavigation({ waitUntil: 'networkidle' }),
      csrfLoginPage.locator('button[type="submit"]').click()
    ]);
    assert.match(await csrfLoginPage.locator('.login-error').innerText(), /درخواست ورود نامعتبر است/, 'Login must reject POST requests without a valid CSRF token');
    await csrfLoginPage.close();

    // Malformed array-shaped credentials must be rejected cleanly, not crash PHP.
    const malformedLoginPage = await browser.newPage();
    await malformedLoginPage.goto('http://127.0.0.1:8000/login.php?role=admin', { waitUntil: 'networkidle' });
    await malformedLoginPage.locator('input[name="username"]').fill('ci_admin');
    await malformedLoginPage.locator('input[name="password"]').fill('TestPass123!');
    await malformedLoginPage.locator('input[name="username"]').evaluate(element => { element.name = 'username[]'; });
    const malformedResponsePromise = malformedLoginPage.waitForNavigation({ waitUntil: 'networkidle' });
    await malformedLoginPage.locator('button[type="submit"]').click();
    const malformedResponse = await malformedResponsePromise;
    assert.equal(malformedResponse.status(), 200, 'Malformed login fields should be handled without a server error');
    assert.match(await malformedLoginPage.locator('.login-error').innerText(), /نام کاربری و رمز عبور را وارد کنید/, 'Array-shaped username should be treated as missing input');
    await malformedLoginPage.close();

    // Oversized credentials must be rejected before database/password verification.
    for (const oversizedField of ['username', 'password']) {
      const oversizedLoginPage = await browser.newPage();
      await oversizedLoginPage.goto('http://127.0.0.1:8000/login.php?role=admin', { waitUntil: 'networkidle' });
      // Bypass browser maxlength only in this test so the server-side guard is exercised.
      if (oversizedField === 'username') {
        await oversizedLoginPage.locator('input[name="username"]').evaluate(element => element.removeAttribute('maxlength'));
      } else {
        await oversizedLoginPage.locator('input[name="password"]').evaluate(element => element.removeAttribute('maxlength'));
      }
      await oversizedLoginPage.locator('input[name="username"]').fill(oversizedField === 'username' ? 'u'.repeat(51) : 'ci_admin');
      await oversizedLoginPage.locator('input[name="password"]').fill(oversizedField === 'password' ? 'P'.repeat(1025) : 'TestPass123!');
      await Promise.all([
        oversizedLoginPage.waitForNavigation({ waitUntil: 'networkidle' }),
        oversizedLoginPage.locator('button[type="submit"]').click()
      ]);
      assert.match(await oversizedLoginPage.locator('.login-error').innerText(), /بیش از حد طولانی است/, `Oversized ${oversizedField} must be rejected`);
      await oversizedLoginPage.close();
    }

    // Admin assessment overview and its parameterized search/filter UI.
    const assessmentAdminPage = await browser.newPage();
    await assessmentAdminPage.goto('http://127.0.0.1:8000/login.php?role=admin', { waitUntil: 'networkidle' });
    await assessmentAdminPage.locator('input[name="username"]').fill('ci_admin');
    await assessmentAdminPage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([
      assessmentAdminPage.waitForNavigation({ waitUntil: 'networkidle' }),
      assessmentAdminPage.locator('button[type="submit"]').click()
    ]);
    await assessmentAdminPage.goto('http://127.0.0.1:8000/admin/assessments.php', { waitUntil: 'networkidle' });
    assert.match(await assessmentAdminPage.locator('h1').innerText(), /نظارت بر آزمون‌ها/, 'Admin assessment overview should render');
    await assessmentAdminPage.goto('http://127.0.0.1:8000/admin/assessments.php?page=999', { waitUntil: 'networkidle' });
    assert.ok((await assessmentAdminPage.locator('.panel-heading').innerText()).includes('صفحه ۱ از ۱'), 'Out-of-range assessment page should clamp to the last available page');
    await assessmentAdminPage.locator('form.assessment-filter input[name="q"]').fill('NoSuchAssessmentSearchQuery98765');
    await Promise.all([
      assessmentAdminPage.waitForNavigation({ waitUntil: 'networkidle' }),
      assessmentAdminPage.locator('form.assessment-filter button[type="submit"]').click()
    ]);
    assert.ok(assessmentAdminPage.url().includes('q=NoSuchAssessmentSearchQuery98765'), 'Assessment search should retain the query in the URL');
    assert.ok((await assessmentAdminPage.locator('body').innerText()).includes('با این فیلتر آزمونی پیدا نشد'), 'An unmatched query should show the empty filtered state without an error');
    // Logout must require a session-bound CSRF token and preserve the session on rejection.
    await assessmentAdminPage.goto('http://127.0.0.1:8000/logout.php', { waitUntil: 'networkidle' });
    assert.match(await assessmentAdminPage.locator('#logout-title').innerText(), /از حساب پودینه خارج می‌شوید/, 'Logout GET should show a confirmation page');
    const invalidLogoutResponse = await assessmentAdminPage.request.post('http://127.0.0.1:8000/logout.php', { form: {} });
    assert.equal(invalidLogoutResponse.status(), 403, 'Logout POST without CSRF token must be rejected');
    await assessmentAdminPage.goto('http://127.0.0.1:8000/admin/assessments.php', { waitUntil: 'networkidle' });
    assert.match(await assessmentAdminPage.locator('h1').innerText(), /نظارت بر آزمون‌ها/, 'Rejected logout must leave the authenticated session intact');
    await assessmentAdminPage.goto('http://127.0.0.1:8000/logout.php', { waitUntil: 'networkidle' });
    await Promise.all([
      assessmentAdminPage.waitForNavigation({ waitUntil: 'networkidle' }),
      assessmentAdminPage.locator('button.logout-confirm').click()
    ]);
    assert.ok(assessmentAdminPage.url().endsWith('/login.php'), 'Valid CSRF logout should end the session and redirect to login');
    await assessmentAdminPage.goto('http://127.0.0.1:8000/admin/dashboard.php', { waitUntil: 'networkidle' });
    assert.ok(assessmentAdminPage.url().includes('login.php?role=admin'), 'Dashboard access after logout must redirect to role login');
    await assessmentAdminPage.close();

    // Mandatory password changes must be enforced both after login and on direct dashboard access.
    const forcedPasswordPage = await browser.newPage();
    await forcedPasswordPage.goto('http://127.0.0.1:8000/login.php?role=admin', { waitUntil: 'networkidle' });
    await forcedPasswordPage.locator('input[name="username"]').fill('ci_force_password');
    await forcedPasswordPage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([
      forcedPasswordPage.waitForNavigation({ waitUntil: 'networkidle' }),
      forcedPasswordPage.locator('button[type="submit"]').click()
    ]);
    assert.ok(forcedPasswordPage.url().endsWith('/change_password.php'), 'Forced password account must be sent to password change');
    await forcedPasswordPage.goto('http://127.0.0.1:8000/admin/dashboard.php', { waitUntil: 'networkidle' });
    assert.ok(forcedPasswordPage.url().endsWith('/change_password.php'), 'Direct dashboard access must not bypass mandatory password change');
    await forcedPasswordPage.close();

    // Parent accounts must also be forced through password change before dashboard access.
    const forcedParentPasswordPage = await browser.newPage();
    await forcedParentPasswordPage.goto('http://127.0.0.1:8000/login.php?role=parent', { waitUntil: 'networkidle' });
    await forcedParentPasswordPage.locator('input[name="username"]').fill('ci_force_parent_password');
    await forcedParentPasswordPage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([
      forcedParentPasswordPage.waitForNavigation({ waitUntil: 'networkidle' }),
      forcedParentPasswordPage.locator('button[type="submit"]').click()
    ]);
    assert.ok(forcedParentPasswordPage.url().endsWith('/change_password.php'), 'Parent login with mandatory password change must redirect immediately');
    await forcedParentPasswordPage.goto('http://127.0.0.1:8000/parent/dashboard.php', { waitUntil: 'networkidle' });
    assert.ok(forcedParentPasswordPage.url().endsWith('/change_password.php'), 'Parent direct dashboard access must remain blocked until password change');
    assert.match(await forcedParentPasswordPage.locator('body').innerText(), /والد عزیز/, 'Parent must be able to open the password change form');
    // Password changes must reject a POST without the session-bound CSRF token.
    await forcedParentPasswordPage.locator('input[name="current_password"]').fill('TestPass123!');
    await forcedParentPasswordPage.locator('input[name="new_password"]').fill('RejectedPass123!');
    await forcedParentPasswordPage.locator('input[name="confirm_password"]').fill('RejectedPass123!');
    await forcedParentPasswordPage.locator('input[name="csrf_token"]').evaluate(element => element.remove());
    await forcedParentPasswordPage.locator('.password-submit').click();
    await forcedParentPasswordPage.locator('.password-error').waitFor();
    assert.match(await forcedParentPasswordPage.locator('.password-error').innerText(), /درخواست نامعتبر است/, 'Password change must reject missing CSRF tokens');
    // Reload to obtain the legitimate token again; rejected requests must not change the credential.
    await forcedParentPasswordPage.goto('http://127.0.0.1:8000/change_password.php', { waitUntil: 'networkidle' });
    await forcedParentPasswordPage.locator('input[name="current_password"]').fill('TestPass123!');
    await forcedParentPasswordPage.locator('input[name="new_password"]').fill('ParentNewPass123!');
    await forcedParentPasswordPage.locator('input[name="confirm_password"]').fill('ParentNewPass123!');
    const sessionCookieBeforePasswordChange = (await forcedParentPasswordPage.context().cookies())
      .find(cookie => cookie.name === 'PHPSESSID');
    assert.ok(sessionCookieBeforePasswordChange, 'Authenticated browser should have a PHP session cookie');
    await Promise.all([
      forcedParentPasswordPage.waitForNavigation({ waitUntil: 'networkidle' }),
      forcedParentPasswordPage.locator('.password-submit').click()
    ]);
    assert.match(await forcedParentPasswordPage.locator('.password-success').innerText(), /با موفقیت تغییر کرد/, 'Parent password change should be saved');
    const sessionCookieAfterPasswordChange = (await forcedParentPasswordPage.context().cookies())
      .find(cookie => cookie.name === 'PHPSESSID');
    assert.ok(sessionCookieAfterPasswordChange, 'Session cookie should remain after a successful password change');
    assert.notEqual(sessionCookieAfterPasswordChange.value, sessionCookieBeforePasswordChange.value, 'Password change must regenerate the session identifier');
    await forcedParentPasswordPage.goto('http://127.0.0.1:8000/parent/dashboard.php', { waitUntil: 'networkidle' });
    assert.ok(forcedParentPasswordPage.url().endsWith('/parent/dashboard.php'), 'Parent should enter the dashboard after changing the required password');
    assert.ok((await forcedParentPasswordPage.locator('body').innerText()).includes('CI والد تغییر رمز'), 'Parent dashboard should show the correct account');
    await forcedParentPasswordPage.close();

    const changedParentLogin = await browser.newPage();
    await changedParentLogin.goto('http://127.0.0.1:8000/login.php?role=parent', { waitUntil: 'networkidle' });
    await changedParentLogin.locator('input[name="username"]').fill('ci_force_parent_password');
    await changedParentLogin.locator('input[name="password"]').fill('ParentNewPass123!');
    await Promise.all([
      changedParentLogin.waitForNavigation({ waitUntil: 'networkidle' }),
      changedParentLogin.locator('button[type="submit"]').click()
    ]);
    assert.ok(changedParentLogin.url().endsWith('/parent/dashboard.php'), 'Changed parent password should authenticate successfully');
    await changedParentLogin.close();

    // Inactive parent accounts must be denied every protected parent page.
    for (const protectedPath of ['parent/dashboard.php', 'parent/grades.php?student_id=301', 'parent/student.php?id=301']) {
      const inactiveParentPage = await browser.newPage();
      await inactiveParentPage.goto('http://127.0.0.1:8000/__ci_session.php?role=parent&inactive=1', { waitUntil: 'networkidle' });
      await inactiveParentPage.goto(`http://127.0.0.1:8000/${protectedPath}`, { waitUntil: 'networkidle' });
      assert.match(inactiveParentPage.url(), /login\.php\?role=parent$/, `Inactive parent must be redirected away from ${protectedPath}`);
      await inactiveParentPage.close();
    }

    // Teacher dashboard must enforce account status and mandatory password changes too.
    const inactiveTeacherPage = await browser.newPage();
    await inactiveTeacherPage.goto('http://127.0.0.1:8000/__ci_session.php?role=teacher&inactive=1', { waitUntil: 'networkidle' });
    await inactiveTeacherPage.goto('http://127.0.0.1:8000/teacher/dashboard.php', { waitUntil: 'networkidle' });
    assert.match(inactiveTeacherPage.url(), /login\.php\?role=teacher$/, 'Inactive teacher must be redirected away from teacher dashboard');
    await inactiveTeacherPage.close();

    // A session bound to an old password hash must be revoked after a password reset.
    const staleTeacherSessionPage = await browser.newPage();
    await staleTeacherSessionPage.goto('http://127.0.0.1:8000/__ci_session.php?role=teacher&owner=1&stale_password=1', { waitUntil: 'networkidle' });
    await staleTeacherSessionPage.goto('http://127.0.0.1:8000/teacher/dashboard.php', { waitUntil: 'networkidle' });
    assert.match(staleTeacherSessionPage.url(), /login\\.php\\?role=teacher$/, 'A session with a stale password fingerprint must be revoked');
    await staleTeacherSessionPage.close();

    const forcedTeacherPage = await browser.newPage();
    await forcedTeacherPage.goto('http://127.0.0.1:8000/__ci_session.php?role=teacher&force_password=1', { waitUntil: 'networkidle' });
    await forcedTeacherPage.goto('http://127.0.0.1:8000/teacher/dashboard.php', { waitUntil: 'networkidle' });
    assert.ok(forcedTeacherPage.url().endsWith('/change_password.php'), 'Teacher dashboard must enforce mandatory password change');
    await forcedTeacherPage.close();

    // Student secondary routes must honor inactive-account and mandatory-password guards too.
    const inactiveStudentPage = await browser.newPage();
    await inactiveStudentPage.goto('http://127.0.0.1:8000/__ci_session.php?role=student&inactive=1', { waitUntil: 'networkidle' });
    await inactiveStudentPage.goto('http://127.0.0.1:8000/student/dashboard.php', { waitUntil: 'networkidle' });
    assert.match(inactiveStudentPage.url(), /login\.php\?role=student$/, 'Inactive student must be redirected away from dashboard');
    await inactiveStudentPage.goto('http://127.0.0.1:8000/student/homework.php', { waitUntil: 'networkidle' });
    assert.match(inactiveStudentPage.url(), /login\.php\?role=student$/, 'Inactive student must be denied homework page');
    await inactiveStudentPage.close();

    const forcedStudentPage = await browser.newPage();
    await forcedStudentPage.goto('http://127.0.0.1:8000/__ci_session.php?role=student&force_password=1', { waitUntil: 'networkidle' });
    await forcedStudentPage.goto('http://127.0.0.1:8000/student/dashboard.php', { waitUntil: 'networkidle' });
    assert.ok(forcedStudentPage.url().endsWith('/change_password.php'), 'Student dashboard must enforce mandatory password change');
    await forcedStudentPage.goto('http://127.0.0.1:8000/student/homework.php', { waitUntil: 'networkidle' });
    assert.ok(forcedStudentPage.url().endsWith('/change_password.php'), 'Student homework page must enforce mandatory password change');
    await forcedStudentPage.close();

    const forcedStudentLogin = await browser.newPage();
    await forcedStudentLogin.goto('http://127.0.0.1:8000/login.php?role=student', { waitUntil: 'networkidle' });
    await forcedStudentLogin.locator('input[name="username"]').fill('ci_force_student_password');
    await forcedStudentLogin.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([
      forcedStudentLogin.waitForNavigation({ waitUntil: 'networkidle' }),
      forcedStudentLogin.locator('button[type="submit"]').click()
    ]);
    assert.ok(forcedStudentLogin.url().endsWith('/change_password.php'), 'Student login must redirect to required password change');
    await forcedStudentLogin.close();

    // Homework attachment endpoints must authorize the actual student/teacher owner, not just the role.
    const homeworkFileCases = [
      { role: 'student', session: 'owner=1', route: 'student/homework_file.php?submission_id=901', status: 200, mime: 'image/png' },
      { role: 'student', session: 'other=1', route: 'student/homework_file.php?submission_id=901', status: 404 },
      { role: 'teacher', session: 'owner=1', route: 'teacher/homework_file.php?submission_id=901', status: 200, mime: 'image/png' },
      { role: 'teacher', session: 'other=1', route: 'teacher/homework_file.php?submission_id=901', status: 404 }
    ];
    for (const testCase of homeworkFileCases) {
      const filePage = await browser.newPage();
      await filePage.goto(`http://127.0.0.1:8000/__ci_session.php?role=${testCase.role}&${testCase.session}`, { waitUntil: 'networkidle' });
      const fileResponse = await filePage.goto(`http://127.0.0.1:8000/${testCase.route}`, { waitUntil: 'networkidle' });
      assert.equal(fileResponse.status(), testCase.status, `${testCase.role} attachment access should return ${testCase.status} for ${testCase.session}`);
      if (testCase.mime) {
        assert.equal(fileResponse.headers()['content-type'].split(';')[0], testCase.mime, 'Authorized attachment should be served with its verified image MIME type');
      }
      await filePage.close();
    }

    const protectedPages = {
      admin: 'admin/dashboard.php',
      teacher: 'teacher/dashboard.php',
      student: 'student/dashboard.php',
      parent: 'parent/dashboard.php'
    };

    // Anonymous visitors must be redirected to the matching role login.
    const anonymousPage = await browser.newPage();
    for (const [role, path] of Object.entries(protectedPages)) {
      await anonymousPage.goto(`http://127.0.0.1:8000/${path}`, { waitUntil: 'networkidle' });
      assert.match(
        anonymousPage.url(),
        new RegExp(`login\\.php\\?role=${role}$`),
        `Anonymous access to ${role} dashboard should redirect to its login page`
      );
    }
    await anonymousPage.goto('http://127.0.0.1:8000/admin/classes.php', { waitUntil: 'networkidle' });
    assert.match(
      anonymousPage.url(),
      /login\.php\?role=admin$/,
      'Anonymous access to class management must redirect to admin login'
    );
    await anonymousPage.close();

    // A session with a different role must not open the protected dashboard.
    const mismatchedSessions = {
      admin: 'student',
      teacher: 'student',
      student: 'admin',
      parent: 'admin'
    };
    for (const [requiredRole, wrongRole] of Object.entries(mismatchedSessions)) {
      const rolePage = await browser.newPage();
      await rolePage.goto(`http://127.0.0.1:8000/__ci_session.php?role=${wrongRole}`, { waitUntil: 'networkidle' });
      await rolePage.goto(`http://127.0.0.1:8000/${protectedPages[requiredRole]}`, { waitUntil: 'networkidle' });
      assert.match(
        rolePage.url(),
        new RegExp(`login\\.php\\?role=${requiredRole}$`),
        `A ${wrongRole} session must be redirected away from the ${requiredRole} dashboard`
      );
      await rolePage.close();
    }

    // Admin class management must reject a non-admin session too.
    const nonAdminClassesPage = await browser.newPage();
    await nonAdminClassesPage.goto('http://127.0.0.1:8000/__ci_session.php?role=student', { waitUntil: 'networkidle' });
    await nonAdminClassesPage.goto('http://127.0.0.1:8000/admin/classes.php', { waitUntil: 'networkidle' });
    assert.match(nonAdminClassesPage.url(), /login\.php\?role=admin$/, 'Student session must not access admin class management');
    await nonAdminClassesPage.close();

    // An account disabled in the database must lose dashboard and class-management access.
    for (const protectedPath of ['admin/dashboard.php', 'admin/classes.php']) {
      const inactivePage = await browser.newPage();
      await inactivePage.goto('http://127.0.0.1:8000/__ci_session.php?role=admin&inactive=1', { waitUntil: 'networkidle' });
      await inactivePage.goto(`http://127.0.0.1:8000/${protectedPath}`, { waitUntil: 'networkidle' });
      assert.match(inactivePage.url(), /login\.php\?role=admin$/, `Inactive admin must be redirected away from ${protectedPath}`);
      await inactivePage.close();
    }

    // Exercise real credential authentication and the destination dashboard for every role.
    const realLoginAccounts = {
      admin: { username: 'ci_admin', fullName: 'CI مدیر آزمایشی', dashboard: 'admin/dashboard.php', title: /داشبورد مدیریت/ },
      teacher: { username: 'ci_teacher', fullName: 'CI معلم آزمایشی', dashboard: 'teacher/dashboard.php', title: /داشبورد معلم/ },
      student: { username: 'ci_student', fullName: 'CI دانش‌آموز آزمایشی', dashboard: 'student/dashboard.php', title: /داشبورد دانش‌آموز/ },
      parent: { username: 'ci_parent', fullName: 'CI والد آزمایشی', dashboard: 'parent/dashboard.php', title: /پنل والدین/ }
    };

    let e2eHomeworkId = 0;

    for (const [role, account] of Object.entries(realLoginAccounts)) {
      const loginTestPage = await browser.newPage();
      loginTestPage.on('pageerror', error => errors.push(error.message));
      await loginTestPage.goto(`http://127.0.0.1:8000/login.php?role=${role}`, { waitUntil: 'networkidle' });
      await loginTestPage.locator('input[name="username"]').fill(account.username);
      await loginTestPage.locator('input[name="password"]').fill('TestPass123!');
      const [dashboardResponse] = await Promise.all([
        loginTestPage.waitForNavigation({ waitUntil: 'networkidle' }),
        loginTestPage.locator('button[type="submit"]').click()
      ]);
      assert.ok(dashboardResponse, 'Successful login should return the dashboard response');
      assert.match(
        dashboardResponse.headers()['cache-control'] || '',
        /no-store/i,
        'Authenticated dashboard responses must not be stored in browser cache'
      );
      assert.ok(
        loginTestPage.url().endsWith('/' + account.dashboard),
        `Successful ${role} login should reach its own dashboard (actual: ${loginTestPage.url()})`
      );
      assert.match(await loginTestPage.title(), account.title, `Dashboard title should identify ${role}`);
      assert.ok(
        (await loginTestPage.locator('body').innerText()).includes(account.fullName),
        `The ${role} dashboard should show the authenticated account name`
      );

      if (role === 'student') {
        assert.equal(
          await loginTestPage.locator('.student-navigation a[href="exams.php"]').count(),
          1,
          'Student sidebar should link to the implemented exams and quizzes page'
        );
        assert.equal(
          await loginTestPage.locator('.student-feature-grid .feature-card[href="exams.php"]').count(),
          1,
          'Student dashboard should offer an active exams shortcut'
        );
        assert.equal(
          await loginTestPage.locator('.student-feature-grid .feature-card[href="messages.php"]').count(),
          1,
          'Student dashboard should offer an active school messaging shortcut'
        );
        const lessonsCard = loginTestPage.locator('.student-feature-grid .disabled-feature').filter({ hasText: 'درس‌های من' });
        assert.equal(await lessonsCard.count(), 1, 'Lessons card should remain clearly disabled until its page is implemented');
        assert.equal(await lessonsCard.evaluate(card => card.tagName), 'DIV', 'Disabled lessons card must not be a misleading link');
        assert.equal(await loginTestPage.locator('.student-feature-grid a[href="exams.php"]').count(), 1, 'Only the actual exams card should link to the exams page');
        await loginTestPage.goto('http://127.0.0.1:8000/student/exams.php', { waitUntil: 'networkidle' });
        assert.equal(await loginTestPage.title(), 'آزمون‌های من | پودینه');
        assert.match(await loginTestPage.locator('h1').innerText(), /آزمون‌ها و کوییزهای من/);
        await loginTestPage.goto('http://127.0.0.1:8000/student/dashboard.php', { waitUntil: 'networkidle' });
      }

      if (role === 'teacher') {
        assert.equal(
          await loginTestPage.locator('.teacher-navigation a[href="schedule.php"]').count(),
          1,
          'Teacher sidebar should expose the weekly schedule page'
        );
        assert.equal(
          await loginTestPage.locator('.teacher-feature-card[href="schedule.php"]').count(),
          1,
          'Teacher dashboard should offer a weekly schedule shortcut'
        );
        await loginTestPage.goto('http://127.0.0.1:8000/teacher/schedule.php', { waitUntil: 'networkidle' });
        assert.equal(await loginTestPage.title(), 'برنامه هفتگی من | پودینه');
        assert.ok(
          (await loginTestPage.locator('body').innerText()).includes('درس آزمایشی'),
          'Teacher weekly schedule should show the assigned seeded lesson'
        );
        assert.equal(
          await loginTestPage.locator('.day-card.today').count(),
          1,
          'Teacher weekly schedule should mark exactly one current weekday'
        );
        assert.equal(
          await loginTestPage.locator('.day-card.today .today-label').innerText(),
          'امروز',
          'Current weekday should have a Persian today label'
        );
        assert.equal(
          await loginTestPage.locator('.lesson-card.current').count(),
          1,
          'Seeded all-day lesson on today should be marked as current'
        );
        assert.equal(
          await loginTestPage.locator('.lesson-card.current .lesson-current-label').innerText(),
          'در حال برگزاری',
          'Current lesson should have a clear Persian status label'
        );
        assert.ok(
          (await loginTestPage.locator('.lesson-card.current').innerText()).includes('جلسه در حال برگزاری CI'),
          'The deterministic current-lesson fixture should be the highlighted lesson'
        );
        assert.ok(
          await loginTestPage.locator('.lesson-card.current, .lesson-card.next').count() <= 1,
          'Weekly timetable should highlight at most one current or upcoming lesson'
        );
        if (await loginTestPage.locator('.lesson-card.current').count()) {
          assert.equal(
            await loginTestPage.locator('.lesson-card.current .lesson-current-label').innerText(),
            'در حال برگزاری',
            'Current lesson should have a clear status label'
          );
        } else if (await loginTestPage.locator('.lesson-card.next').count()) {
          assert.equal(
            await loginTestPage.locator('.lesson-card.next .lesson-next-label').innerText(),
            'جلسه بعدی',
            'Next upcoming lesson should have a clear status label'
          );
        }
        await loginTestPage.setViewportSize({ width: 390, height: 844 });
        const scheduleOverflow = await loginTestPage.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        assert.ok(scheduleOverflow <= 2, `Teacher weekly schedule should not overflow on mobile (overflow: ${scheduleOverflow}px)`);
        await loginTestPage.goto('http://127.0.0.1:8000/teacher/dashboard.php', { waitUntil: 'networkidle' });
        assert.equal(
          await loginTestPage.locator('.teacher-navigation a[href="exams.php"]').count(),
          1,
          'Teacher sidebar should expose the working assessments page'
        );
        const assessmentCards = loginTestPage.locator('.teacher-feature-card[href="exams.php"]');
        assert.equal(await assessmentCards.count(), 2, 'Teacher dashboard should show working assessment shortcuts');
        assert.ok(
          !(await assessmentCards.first().innerText()).includes('به‌زودی'),
          'A working assessment shortcut must not be labeled coming soon'
        );
        assert.equal(
          await loginTestPage.locator('.teacher-stat-link[href="homework_submissions.php"]').count(),
          1,
          'Teacher dashboard should link the pending-review metric to submissions'
        );
        assert.equal(
          await loginTestPage.locator('.teacher-stat-grid .teacher-stat-card').count(),
          4,
          'Teacher dashboard should render all four activity metrics'
        );
        assert.equal(
          await loginTestPage.locator('.teacher-today-section h2').innerText(),
          'جلسه‌های امروز',
          'Teacher dashboard should show the daily timetable section'
        );
        assert.equal(
          await loginTestPage.locator('.teacher-today-all[href="schedule.php"]').count(),
          1,
          'Daily timetable should link to the full weekly schedule'
        );
        assert.ok(
          await loginTestPage.locator('.teacher-today-lesson.next, .teacher-today-lesson.current').count() <= 1,
          'Teacher dashboard should highlight at most one current or upcoming lesson'
        );
        const currentLesson = loginTestPage.locator('.teacher-today-lesson.current');
        if (await currentLesson.count()) {
          assert.equal(
            await currentLesson.locator('.teacher-next-label').innerText(),
            'در حال برگزاری',
            'A lesson in progress should be labeled clearly'
          );
        }
        assert.ok(
          !(await loginTestPage.locator('body').innerText()).includes('دریافت آمار فعالیت‌های آموزشی با مشکل مواجه شد'),
          'Teacher activity metric queries should execute against the test database schema'
        );
      }
      // Check dashboard layout at phone, tablet, and desktop widths.
      for (const viewport of [
        { name: 'mobile', width: 390, height: 844 },
        { name: 'tablet', width: 768, height: 1024 },
        { name: 'desktop', width: 1440, height: 1000 }
      ]) {
        await loginTestPage.setViewportSize({ width: viewport.width, height: viewport.height });
        const overflow = await loginTestPage.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        assert.ok(overflow <= 2, `${role} dashboard should not overflow at ${viewport.name} width (overflow: ${overflow}px)`);
        if (viewport.name === 'mobile') {
          const mobileNavigationSelector = {
            admin: '.admin-menu',
            student: '.student-navigation',
            teacher: '.teacher-navigation',
            parent: '.parent-dashboard-nav'
          }[role];

          if (mobileNavigationSelector) {
            const mobileNavigation = loginTestPage.locator(mobileNavigationSelector);
            const navigationMetrics = await mobileNavigation.evaluate(element => {
              const style = getComputedStyle(element);
              return {
                display: style.display,
                direction: style.flexDirection,
                overflowX: style.overflowX,
                scrollWidth: element.scrollWidth,
                clientWidth: element.clientWidth,
                height: element.getBoundingClientRect().height
              };
            });
            assert.equal(navigationMetrics.display, 'flex', `${role} mobile navigation should use a compact flex row`);
            assert.equal(navigationMetrics.direction, 'row', `${role} mobile navigation should be horizontal`);
            assert.match(navigationMetrics.overflowX, /auto|scroll/, `${role} mobile navigation should remain horizontally scrollable`);
            assert.ok(navigationMetrics.scrollWidth > navigationMetrics.clientWidth, `${role} mobile navigation should expose overflow as a scrollable strip`);
            assert.ok(navigationMetrics.height <= 72, `${role} mobile navigation should stay compact (height: ${navigationMetrics.height}px)`);
          }

          await loginTestPage.screenshot({ path: `test-results/dashboard-${role}-mobile.png`, fullPage: true });
        }
      }

      if (role === 'admin') {
        const classesPage = loginTestPage;
        classesPage.on('pageerror', error => errors.push(error.message));
        classesPage.on('dialog', dialog => dialog.accept());
        await classesPage.goto('http://127.0.0.1:8000/admin/classes.php', { waitUntil: 'networkidle' });
        await classesPage.setViewportSize({ width: 390, height: 844 });
        const classesOverflow = await classesPage.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        assert.ok(classesOverflow <= 2, `Admin class management should not overflow on mobile (overflow: ${classesOverflow}px)`);
        await classesPage.setViewportSize({ width: 1440, height: 1000 });
        assert.equal(await classesPage.title(), 'مدیریت کلاس‌ها | پودینه');
        assert.equal(await classesPage.locator('.classes-list .class-item').count(), 2, 'Both seeded classes should appear initially');
        const validCsrf = await classesPage.locator('#class-create-form input[name="csrf_token"]').inputValue();

        const submitClassForm = async () => {
          await Promise.all([
            classesPage.waitForNavigation({ waitUntil: 'networkidle' }),
            classesPage.locator('#class-create-form button[type="submit"]').click()
          ]);
        };

        // Create a valid class and verify it is persisted and rendered.
        await classesPage.locator('#grade').selectOption('8');
        await classesPage.locator('#class_name').fill('CI-Auto-8A');
        await submitClassForm();
        assert.match(await classesPage.locator('.classes-message').innerText(), /کلاس با موفقیت ساخته شد/);
        assert.equal(await classesPage.locator('.classes-list .class-item').count(), 3);
        assert.ok((await classesPage.locator('.classes-list').innerText()).includes('CI-Auto-8A'));

        // Duplicate class names within the same grade must be rejected.
        await classesPage.locator('#grade').selectOption('8');
        await classesPage.locator('#class_name').fill('CI-Auto-8A');
        await submitClassForm();
        assert.match(await classesPage.locator('.classes-message').innerText(), /قبلاً برای این پایه ساخته شده است/);
        assert.equal(await classesPage.locator('.classes-list .class-item').count(), 3, 'Duplicate class must not be inserted');

        // Array-shaped grade input must be rejected without PHP conversion warnings.
        await classesPage.locator('#grade').evaluate(select => select.name = 'grade[]');
        await classesPage.locator('#grade').selectOption('8');
        await classesPage.locator('#class_name').fill('CI-array-grade');
        await submitClassForm();
        assert.match(await classesPage.locator('.classes-message').innerText(), /پایه تحصیلی معتبر نیست/);
        assert.equal(await classesPage.locator('.classes-list .class-item').count(), 3);

        // Reject grades outside the supported 7th, 8th, and 9th grades.
        await classesPage.locator('#grade').evaluate(select => {
          const option = document.createElement('option');
          option.value = '10';
          option.textContent = '10';
          select.append(option);
        });
        await classesPage.locator('#grade').selectOption('10');
        await classesPage.locator('#class_name').fill('CI-invalid-grade');
        await submitClassForm();
        assert.match(await classesPage.locator('.classes-message').innerText(), /پایه تحصیلی معتبر نیست/);
        assert.equal(await classesPage.locator('.classes-list .class-item').count(), 3);

        // Reject a forged CSRF token without changing the class list.
        await classesPage.locator('#class-create-form input[name="csrf_token"]').evaluate(input => input.value = 'forged-token');
        await classesPage.locator('#grade').selectOption('9');
        await classesPage.locator('#class_name').fill('CI-CSRF');
        await submitClassForm();
        assert.match(await classesPage.locator('.classes-message').innerText(), /درخواست نامعتبر است/);
        assert.equal(await classesPage.locator('.classes-list .class-item').count(), 3);

        // Array-shaped CSRF input must be rejected cleanly, not trigger a PHP TypeError.
        await classesPage.locator('#class-create-form input[name="csrf_token"]').evaluate(input => {
          input.name = 'csrf_token[]';
          input.value = 'malformed-token';
        });
        await classesPage.locator('#grade').selectOption('9');
        await classesPage.locator('#class_name').fill('CI-CSRF-array');
        await submitClassForm();
        assert.match(await classesPage.locator('.classes-message').innerText(), /درخواست نامعتبر است/);
        assert.equal(await classesPage.locator('.classes-list .class-item').count(), 3);

        // Restore the valid token and verify server-side empty/length validation.
        await classesPage.locator('#class-create-form input[name="csrf_token"]').evaluate((input, value) => input.value = value, validCsrf);

        // Array-shaped class names must be treated as invalid input, not crash PHP.
        await classesPage.locator('#class_name').evaluate(input => input.name = 'class_name[]');
        await classesPage.locator('input[name="class_name[]"]').fill('Malformed class');
        await classesPage.locator('#grade').selectOption('9');
        await submitClassForm();
        assert.match(await classesPage.locator('.classes-message').innerText(), /نام کلاس را وارد کنید/);
        assert.equal(await classesPage.locator('.classes-list .class-item').count(), 3);

        await classesPage.locator('#grade').selectOption('9');
        await classesPage.locator('#class_name').evaluate(input => input.required = false);
        await classesPage.locator('#class_name').fill('');
        await submitClassForm();
        assert.match(await classesPage.locator('.classes-message').innerText(), /نام کلاس را وارد کنید/);
        assert.equal(await classesPage.locator('.classes-list .class-item').count(), 3);

        await classesPage.locator('#class_name').evaluate(input => {
          input.required = true;
          input.removeAttribute('maxlength');
        });
        await classesPage.locator('#grade').selectOption('9');
        await classesPage.locator('#class_name').fill('X'.repeat(51));
        await submitClassForm();
        assert.match(await classesPage.locator('.classes-message').innerText(), /نام کلاس را وارد کنید/);
        assert.equal(await classesPage.locator('.classes-list .class-item').count(), 3);

        // User-supplied markup must be escaped and rendered as text.
        const htmlName = '<b>CI escaped</b>';
        await classesPage.locator('#grade').selectOption('9');
        await classesPage.locator('#class_name').fill(htmlName);
        await submitClassForm();
        assert.match(await classesPage.locator('.classes-message').innerText(), /کلاس با موفقیت ساخته شد/);
        assert.equal(await classesPage.locator('b').count(), 0, 'User markup must not create HTML elements');
        assert.ok((await classesPage.locator('body').innerText()).includes(htmlName), 'Escaped markup should remain visible as text');

        // Class renaming must retain the class identity and linked student records.
        const renameClassRow = classesPage.locator('.class-item').filter({ hasText: 'CI-Auto-8A' });
        await renameClassRow.locator('input[name="class_name"]').fill('CI-Auto-8B');
        await Promise.all([
          classesPage.waitForNavigation({ waitUntil: 'networkidle' }),
          renameClassRow.locator('form').first().locator('button[type="submit"]').click()
        ]);
        assert.match(await classesPage.locator('.classes-message').innerText(), /نام کلاس با موفقیت تغییر کرد/);
        assert.ok((await classesPage.locator('.classes-list').innerText()).includes('CI-Auto-8B'));
        assert.ok(!(await classesPage.locator('.classes-list').innerText()).includes('CI-Auto-8A'));

        // A class with student records cannot be deactivated.
        const occupiedClassRow = classesPage.locator('.class-item').filter({ hasText: 'CI-7A' });
        await Promise.all([
          classesPage.waitForNavigation({ waitUntil: 'networkidle' }),
          occupiedClassRow.locator('form').nth(1).locator('button[type="submit"]').click()
        ]);
        assert.match(await classesPage.locator('.classes-message').innerText(), /ابتدا همه دانش‌آموزان را به کلاس مقصد منتقل کنید/);
        assert.match(await occupiedClassRow.locator('.class-status').innerText(), /فعال/);

        // An empty class may be archived and later reactivated without deletion.
        const emptyClassRow = classesPage.locator('.class-item').filter({ hasText: 'CI-Auto-8B' });
        await Promise.all([
          classesPage.waitForNavigation({ waitUntil: 'networkidle' }),
          emptyClassRow.locator('form').nth(1).locator('button[type="submit"]').click()
        ]);
        assert.match(await classesPage.locator('.classes-message').innerText(), /کلاس غیرفعال شد/);
        assert.match(await emptyClassRow.locator('.class-status').innerText(), /غیرفعال/);
        await Promise.all([
          classesPage.waitForNavigation({ waitUntil: 'networkidle' }),
          emptyClassRow.locator('form').nth(1).locator('button[type="submit"]').click()
        ]);
        assert.match(await classesPage.locator('.classes-message').innerText(), /کلاس دوباره فعال شد/);
        assert.match(await emptyClassRow.locator('.class-status').innerText(), /فعال/);

        // Student activation must reject a forged CSRF token without changing account state.
        await classesPage.goto('http://127.0.0.1:8000/admin/students.php', { waitUntil: 'networkidle' });
        const toggleStudentForm = classesPage.locator('form[action="student_action.php"]').filter({
          has: classesPage.locator('input[name="action"][value="toggle"]')
        }).first();
        assert.equal(await toggleStudentForm.count(), 1, 'Seeded student should have an activation form');
        await toggleStudentForm.locator('input[name="csrf_token"]').evaluate(element => { element.value = 'forged-student-action-token'; });
        await Promise.all([
          classesPage.waitForNavigation({ waitUntil: 'networkidle' }),
          toggleStudentForm.locator('button[type="submit"]').click()
        ]);
        assert.match(classesPage.url(), /students\.php\?status=invalid/);
        assert.match(await classesPage.locator('.student-action.toggle').first().innerText(), /غیرفعال کردن/,
          'Forged CSRF must not deactivate the seeded active student');

        // Array-shaped student IDs must be rejected instead of coercing to an integer.
        await classesPage.goto('http://127.0.0.1:8000/admin/students.php', { waitUntil: 'networkidle' });
        const malformedStudentIdForm = classesPage.locator('form[action="student_action.php"]').filter({
          has: classesPage.locator('input[name="action"][value="toggle"]')
        }).first();
        await malformedStudentIdForm.locator('input[name="student_id"]').evaluate(element => { element.name = 'student_id[]'; });
        await Promise.all([
          classesPage.waitForNavigation({ waitUntil: 'networkidle' }),
          malformedStudentIdForm.locator('button[type="submit"]').click()
        ]);
        assert.match(classesPage.url(), /students\.php\?status=invalid/);
        assert.match(await classesPage.locator('.student-action.toggle').first().innerText(), /غیرفعال کردن/,
          'Array-shaped student ID must not change the seeded active student');
      }

      // Smoke-test the real role-specific pages using the seeded isolated database.
      const roleRoutes = {
        admin: [
          'admin/students.php',
          'admin/teachers.php',
          'admin/grades.php',
          'admin/schedule.php',
          'admin/students_import.php',
          'admin/student_edit.php?id=301',
          'admin/announcements.php'
        ],
        teacher: [
          'teacher/class.php?class_id=201',
          'teacher/homework.php',
          'teacher/homework_submissions.php?homework_id=701',
          'teacher/student.php?student_id=301&class_id=201',
          'teacher/announcements.php'
        ],
        student: [
          'student/grades.php',
          'student/schedule.php',
          'student/homework.php',
          'student/submit_homework.php?homework_id=701',
          'student/announcements.php'
        ],
        parent: [
          'parent/grades.php?student_id=301',
          'parent/student.php?id=301',
          'parent/announcements.php'
        ]
      };

      for (const route of roleRoutes[role]) {
        const response = await loginTestPage.goto(`http://127.0.0.1:8000/${route}`, { waitUntil: 'networkidle' });
        assert.equal(response.status(), 200, `${role} route should return HTTP 200: ${route}`);
        assert.ok(!loginTestPage.url().includes('login.php'), `${role} route must keep the authenticated session: ${route}`);
        const routeText = await loginTestPage.locator('body').innerText();
        assert.doesNotMatch(routeText, /Fatal error|Uncaught PDOException|Warning:/, `${role} route should render without PHP runtime errors: ${route}`);
        if (route.endsWith('/announcements.php')) {
          assert.ok(routeText.includes('CI seeded announcement'), `${role} should see announcements targeted to their class or role`);
          if (role === 'student') {
            assert.ok(routeText.includes('CI created announcement'), 'Student in the target class should see the student-only published announcement');
            assert.ok(!routeText.includes('CI draft announcement'), 'Draft announcements must never appear in student view');
            await loginTestPage.screenshot({ path: 'test-results/announcements-student.png', fullPage: true });
          } else if (role === 'teacher' || role === 'parent') {
            assert.ok(!routeText.includes('CI created announcement'), `${role} must not see a student-only announcement`);
          }
        }
      }

      if (role === 'admin') {
        await loginTestPage.goto('http://127.0.0.1:8000/admin/announcements.php', { waitUntil: 'networkidle' });
        await loginTestPage.locator('input[name="title"]').fill('CI created announcement');
        await loginTestPage.locator('textarea[name="body"]').fill('Created by browser smoke test.');
        await loginTestPage.locator('select[name="audience_role"]').selectOption('student');
        await loginTestPage.locator('select[name="class_id"]').selectOption('201');
        await loginTestPage.locator('select[name="status"]').selectOption('published');
        await Promise.all([
          loginTestPage.waitForNavigation({ waitUntil: 'networkidle' }),
          loginTestPage.locator('.announcement-submit').click()
        ]);
        assert.match(await loginTestPage.locator('.announcement-flash').innerText(), /اطلاعیه منتشر شد/);

        await loginTestPage.locator('input[name="title"]').fill('CI draft announcement');
        await loginTestPage.locator('textarea[name="body"]').fill('Draft content must remain private.');
        await loginTestPage.locator('select[name="audience_role"]').selectOption('all');
        await loginTestPage.locator('select[name="class_id"]').selectOption('201');
        await loginTestPage.locator('select[name="status"]').selectOption('draft');
        await Promise.all([
          loginTestPage.waitForNavigation({ waitUntil: 'networkidle' }),
          loginTestPage.locator('.announcement-submit').click()
        ]);
        assert.match(await loginTestPage.locator('.announcement-flash').innerText(), /پیش‌نویس ذخیره شد/);
        assert.ok((await loginTestPage.locator('body').innerText()).includes('CI draft announcement'), 'Admin should see saved drafts in the management list');
        await loginTestPage.screenshot({ path: 'test-results/announcements-admin.png', fullPage: true });

        // A 100-character Persian title is under the limit even though UTF-8 byte length is larger.
        const unicodeAnnouncementResponse = await loginTestPage.evaluate(async () => {
          const form = new URLSearchParams();
          form.set('csrf_token', document.querySelector('input[name="csrf_token"]').value);
          form.set('title', 'آ'.repeat(100));
          form.set('body', 'متن فارسی آزمایشی');
          form.set('audience_role', 'all');
          form.set('class_id', '0');
          form.set('status', 'draft');
          const response = await fetch('announcements.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: form.toString()
          });
          return { status: response.status, text: await response.text() };
        });
        assert.equal(unicodeAnnouncementResponse.status, 200);
        assert.match(unicodeAnnouncementResponse.text, /پیش‌نویس ذخیره شد/, 'Persian character limits should count Unicode characters, not UTF-8 bytes');

        // Malformed array inputs must be rejected without a PHP TypeError or accidental public announcement.
        const malformedTitleResponse = await loginTestPage.evaluate(async () => {
          const form = new URLSearchParams();
          form.set('csrf_token', document.querySelector('input[name="csrf_token"]').value);
          form.set('title[0]', 'malformed');
          form.set('body', 'Valid body');
          form.set('audience_role', 'all');
          form.set('class_id', '0');
          form.set('status', 'published');
          const response = await fetch('announcements.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: form.toString()
          });
          return { status: response.status, text: await response.text() };
        });
        assert.equal(malformedTitleResponse.status, 200);
        assert.match(malformedTitleResponse.text, /عنوان و متن را وارد کنید/, 'Array title input should be safely rejected');

        const malformedClassResponse = await loginTestPage.evaluate(async () => {
          const form = new URLSearchParams();
          form.set('csrf_token', document.querySelector('input[name="csrf_token"]').value);
          form.set('title', 'Malformed class input');
          form.set('body', 'Valid body');
          form.set('audience_role', 'all');
          form.set('class_id[0]', '201');
          form.set('status', 'published');
          const response = await fetch('announcements.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: form.toString()
          });
          return { status: response.status, text: await response.text() };
        });
        assert.equal(malformedClassResponse.status, 200);
        assert.match(malformedClassResponse.text, /کلاس انتخاب‌شده معتبر نیست/, 'Array class input should be rejected rather than broadcast to all users');
      }

      if (role === 'student') {
        const otherStudentAnnouncementsPage = await browser.newPage();
        await otherStudentAnnouncementsPage.goto('http://127.0.0.1:8000/__ci_session.php?role=student&other=1', { waitUntil: 'networkidle' });
        await otherStudentAnnouncementsPage.goto('http://127.0.0.1:8000/student/announcements.php', { waitUntil: 'networkidle' });
        const otherStudentAnnouncementText = await otherStudentAnnouncementsPage.locator('body').innerText();
        assert.ok(!otherStudentAnnouncementText.includes('CI seeded announcement'), 'A student from another class must not see class-targeted announcements');
        assert.ok(!otherStudentAnnouncementText.includes('CI created announcement'), 'A student from another class must not see class-targeted role announcements');
        await otherStudentAnnouncementsPage.screenshot({ path: 'test-results/announcements-other-class.png', fullPage: true });
        await otherStudentAnnouncementsPage.close();
      }

      if (role === 'teacher') {
        // Create a real homework using the teacher's assigned class and subject.
        const homeworkTitle = 'CI functional homework';
        await loginTestPage.goto('http://127.0.0.1:8000/teacher/homework.php', { waitUntil: 'networkidle' });
        await loginTestPage.locator('#assignment').selectOption('201|درس آزمایشی');
        // Array-shaped title/description/date fields must be rejected without a PHP TypeError.
        const homeworkCreateCsrf = await loginTestPage.locator('input[name="csrf_token"]').inputValue();
        const malformedHomeworkCreate = new URLSearchParams();
        malformedHomeworkCreate.set('assignment', '201|درس آزمایشی');
        malformedHomeworkCreate.set('csrf_token', homeworkCreateCsrf);
        malformedHomeworkCreate.set('title[]', 'unexpected-array');
        malformedHomeworkCreate.set('description[]', 'unexpected-array');
        malformedHomeworkCreate.set('due_at[]', 'unexpected-array');
        const malformedHomeworkCreateResponse = await loginTestPage.request.post(
          'http://127.0.0.1:8000/teacher/homework.php',
          { data: malformedHomeworkCreate.toString(), headers: { 'Content-Type': 'application/x-www-form-urlencoded' } }
        );
        assert.equal(malformedHomeworkCreateResponse.status(), 200, 'Malformed homework form fields must not cause a server error');
        assert.ok((await malformedHomeworkCreateResponse.text()).includes('عنوان تکلیف را وارد کنید'), 'Malformed title should safely fail normal validation');
        await loginTestPage.locator('#title').fill(homeworkTitle);
        await loginTestPage.locator('#description').fill('Homework created by the end-to-end browser test.');
        await loginTestPage.locator('#due_at').evaluate(input => input.value = '2099-12-31T23:59');
        await Promise.all([
          loginTestPage.waitForNavigation({ waitUntil: 'networkidle' }),
          loginTestPage.locator('.homework-submit').click()
        ]);
        assert.match(
          loginTestPage.url(),
          /homework\.php\?success=1$/,
          'Teacher should be redirected after creating homework. Current page: ' +
            (await loginTestPage.locator('body').innerText()).slice(0, 1200)
        );
        const homeworkCard = loginTestPage.locator('.homework-item').filter({ hasText: homeworkTitle }).first();
        const reviewHref = await homeworkCard.locator('a.homework-review-link').getAttribute('href');
        const homeworkMatch = reviewHref.match(/homework_id=(\d+)/);
        assert.ok(homeworkMatch, 'Created homework should have a review link containing its ID');
        e2eHomeworkId = Number(homeworkMatch[1]);
      }

      if (role === 'student') {
        assert.ok(e2eHomeworkId > 0, 'Teacher homework must exist before student submission');
        const answerText = 'CI student answer for the new homework.';
        await loginTestPage.goto(`http://127.0.0.1:8000/student/submit_homework.php?homework_id=${e2eHomeworkId}`, { waitUntil: 'networkidle' });
        assert.ok((await loginTestPage.locator('body').innerText()).includes('CI functional homework'));
        // Malformed array-shaped answer input must not trigger PHP trim(TypeError).
        const homeworkCsrf = await loginTestPage.locator('input[name="csrf_token"]').inputValue();
        const malformedHomeworkForm = new URLSearchParams();
        malformedHomeworkForm.set('homework_id', String(e2eHomeworkId));
        malformedHomeworkForm.set('csrf_token', homeworkCsrf);
        malformedHomeworkForm.set('answer_text[]', 'unexpected-array-value');
        const malformedHomeworkResponse = await loginTestPage.request.post(
          `http://127.0.0.1:8000/student/submit_homework.php?homework_id=${e2eHomeworkId}`,
          { data: malformedHomeworkForm.toString(), headers: { 'Content-Type': 'application/x-www-form-urlencoded' } }
        );
        assert.equal(malformedHomeworkResponse.status(), 200, 'Array-shaped homework answer should be handled without a server error');
        assert.ok((await malformedHomeworkResponse.text()).includes('لطفاً پاسخ متنی یا تصویر تکلیف را وارد کنید'), 'Malformed answer should safely fall back to empty text and show validation');
        await loginTestPage.locator('#answer_text').fill(answerText);
        // Exercise the real image upload path with a tiny valid PNG fixture.
        await loginTestPage.locator('#homework_image').setInputFiles({
          name: 'ci-homework.png',
          mimeType: 'image/png',
          buffer: Buffer.from(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',
            'base64'
          )
        });
        await Promise.all([
          loginTestPage.waitForNavigation({ waitUntil: 'networkidle' }),
          loginTestPage.locator('button.submit-button').click()
        ]);
        assert.ok(loginTestPage.url().endsWith('/student/homework.php?submitted=1'), 'Student submission should return to homework list with success state');
        await loginTestPage.goto(`http://127.0.0.1:8000/student/submit_homework.php?homework_id=${e2eHomeworkId}`, { waitUntil: 'networkidle' });
        const studentStatusBoxes = await loginTestPage.locator('.status-box').allInnerTexts();
        assert.ok(studentStatusBoxes.some(statusText => statusText.includes('پاسخ شما ثبت شده است')), 'Student should see the submitted status message');
        assert.equal(await loginTestPage.locator('button.submit-button').count(), 0, 'Submitted homework should be locked while awaiting review');
      }

      await loginTestPage.close();
    }

    // Teacher reviews the submitted answer and records feedback and a grade.
    assert.ok(e2eHomeworkId > 0, 'End-to-end homework ID should be available for review');
    const reviewPage = await browser.newPage();
    await reviewPage.goto('http://127.0.0.1:8000/login.php?role=teacher', { waitUntil: 'networkidle' });
    await reviewPage.locator('input[name="username"]').fill('ci_teacher');
    await reviewPage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([
      reviewPage.waitForNavigation({ waitUntil: 'networkidle' }),
      reviewPage.locator('button[type="submit"]').click()
    ]);
    await reviewPage.goto(`http://127.0.0.1:8000/teacher/homework_submissions.php?homework_id=${e2eHomeworkId}`, { waitUntil: 'networkidle' });
    assert.equal(await reviewPage.locator('.submission-card').count(), 1, "Teacher should see the student's submission for the new homework");
    assert.ok((await reviewPage.locator('.submission-card').innerText()).includes('CI student answer for the new homework.'), 'Teacher should see the saved student answer');
    const reviewForm = reviewPage.locator('.review-form').first();
    await reviewForm.locator('select[name="status"]').selectOption('reviewed');
    await reviewForm.locator('input[name="grade"]').fill('18.5');
    await reviewForm.locator('textarea[name="teacher_feedback"]').fill('CI review feedback: well done.');
    await Promise.all([
      reviewPage.waitForNavigation({ waitUntil: 'networkidle' }),
      reviewForm.locator('button.review-button').click()
    ]);
    assert.match(await reviewPage.locator('.review-message.success').innerText(), /بررسی تکلیف با موفقیت ثبت شد/);
    await reviewPage.close();

    // Student can see the reviewed status, grade, and teacher feedback.
    const finalStudentPage = await browser.newPage();
    await finalStudentPage.goto('http://127.0.0.1:8000/login.php?role=student', { waitUntil: 'networkidle' });
    await finalStudentPage.locator('input[name="username"]').fill('ci_student');
    await finalStudentPage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([
      finalStudentPage.waitForNavigation({ waitUntil: 'networkidle' }),
      finalStudentPage.locator('button[type="submit"]').click()
    ]);
    await finalStudentPage.goto(`http://127.0.0.1:8000/student/submit_homework.php?homework_id=${e2eHomeworkId}`, { waitUntil: 'networkidle' });
    const reviewedBody = await finalStudentPage.locator('body').innerText();
    assert.ok(reviewedBody.includes('18.5'), 'Student should see the teacher-recorded grade');
    assert.ok(reviewedBody.includes('CI review feedback: well done.'), 'Student should see teacher feedback');
    assert.equal(await finalStudentPage.locator('button.submit-button').count(), 0, 'Reviewed homework must remain locked');
    await finalStudentPage.close();

            // Teacher publishes a timed two-question exam; student receives the combined server-side score.
    const examTeacherPage = await browser.newPage();
    await examTeacherPage.goto('http://127.0.0.1:8000/login.php?role=teacher', { waitUntil: 'networkidle' });
    await examTeacherPage.locator('input[name="username"]').fill('ci_teacher');
    await examTeacherPage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([examTeacherPage.waitForNavigation({ waitUntil: 'networkidle' }), examTeacherPage.locator('button[type="submit"]').click()]);
    await examTeacherPage.goto('http://127.0.0.1:8000/teacher/exams.php', { waitUntil: 'networkidle' });
    assert.equal(await examTeacherPage.locator('input[name="opens_at"]').evaluate(input => input.required), true, 'Formal exams must require a start date');
    assert.equal(await examTeacherPage.locator('input[name="closes_at"]').evaluate(input => input.required), true, 'Formal exams must require a closing date');
    await examTeacherPage.locator('input[name="title"]').fill('CI timed assessment');
    await examTeacherPage.locator('textarea[name="questions[0][text]"]').fill('پایتخت ایران کدام شهر است؟');
    await examTeacherPage.locator('input[name="questions[0][a]"]').fill('تهران');
    await examTeacherPage.locator('input[name="questions[0][b]"]').fill('شیراز');
    await examTeacherPage.locator('input[name="questions[0][c]"]').fill('تبریز');
    await examTeacherPage.locator('input[name="questions[0][d]"]').fill('اصفهان');
    await examTeacherPage.locator('select[name="questions[0][correct]"]').selectOption('a');
    await examTeacherPage.locator('#addAssessmentQuestion').click();
    const question2 = examTeacherPage.locator('.question-card').nth(1);
    await question2.locator('[name="questions[1][text]"]').fill('۲ + ۲ چند می‌شود؟');
    await question2.locator('[name="questions[1][a]"]').fill('۳');
    await question2.locator('[name="questions[1][b]"]').fill('۴');
    await question2.locator('[name="questions[1][c]"]').fill('۵');
    await question2.locator('[name="questions[1][d]"]').fill('۶');
    await question2.locator('[name="questions[1][correct]"]').selectOption('b');
    await examTeacherPage.locator('input[name="opens_at"]').fill('2020-01-01T00:00');
    await examTeacherPage.locator('input[name="closes_at"]').fill('2099-12-31T23:59');
    await Promise.all([examTeacherPage.waitForNavigation({ waitUntil: 'networkidle' }), examTeacherPage.locator('form button[type="submit"], form button:not([type])').first().click()]);
    assert.ok((await examTeacherPage.locator('body').innerText()).includes('آزمون با موفقیت منتشر شد.'));

    // A repeatable quiz allows exactly the configured number of attempts.
    await examTeacherPage.locator('input[name="title"]').fill('CI repeatable quiz');
    await examTeacherPage.locator('select[name="kind"]').selectOption('quiz');
    assert.equal(await examTeacherPage.locator('input[name="opens_at"]').evaluate(input => input.required), false, 'Quiz start date must be optional');
    assert.equal(await examTeacherPage.locator('input[name="closes_at"]').evaluate(input => input.required), false, 'Quiz closing date must be optional');
    await examTeacherPage.locator('input[name="attempt_limit"]').fill('2');
    await examTeacherPage.locator('textarea[name="questions[0][text]"]').fill('آب در چند درجه سانتی‌گراد می‌جوشد؟');
    await examTeacherPage.locator('input[name="questions[0][a]"]').fill('۱۰۰');
    await examTeacherPage.locator('input[name="questions[0][b]"]').fill('۰');
    await examTeacherPage.locator('input[name="questions[0][c]"]').fill('۵۰');
    await examTeacherPage.locator('input[name="questions[0][d]"]').fill('۲۰');
    await examTeacherPage.locator('select[name="questions[0][correct]"]').selectOption('a');
    
    await Promise.all([examTeacherPage.waitForNavigation({ waitUntil: 'networkidle' }), examTeacherPage.locator('form button[type="submit"], form button:not([type])').first().click()]);
    assert.ok((await examTeacherPage.locator('body').innerText()).includes('آزمون با موفقیت منتشر شد.'));
    await examTeacherPage.goto('http://127.0.0.1:8000/teacher/dashboard.php', { waitUntil: 'networkidle' });
    const activeAssessmentStat = examTeacherPage.locator('.teacher-stat-card.blue');
    assert.ok((await activeAssessmentStat.innerText()).includes('۲'), 'Teacher dashboard must count the unrestricted quiz as active');
    await examTeacherPage.close();

    // Admin search should find a real published assessment after the teacher creates it.
    const assessmentSearchPage = await browser.newPage();
    await assessmentSearchPage.goto('http://127.0.0.1:8000/login.php?role=admin', { waitUntil: 'networkidle' });
    await assessmentSearchPage.locator('input[name="username"]').fill('ci_admin');
    await assessmentSearchPage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([assessmentSearchPage.waitForNavigation({ waitUntil: 'networkidle' }), assessmentSearchPage.locator('button[type="submit"]').click()]);
    await assessmentSearchPage.goto('http://127.0.0.1:8000/admin/assessments.php', { waitUntil: 'networkidle' });
    await assessmentSearchPage.locator('form.assessment-filter input[name="q"]').fill('CI timed assessment');
    await assessmentSearchPage.locator('form.assessment-filter select[name="status"]').selectOption('published');
    await Promise.all([assessmentSearchPage.waitForNavigation({ waitUntil: 'networkidle' }), assessmentSearchPage.locator('form.assessment-filter button[type="submit"]').click()]);
    assert.ok((await assessmentSearchPage.locator('body').innerText()).includes('CI timed assessment'), 'Admin should find the newly published assessment using search and status filter');
    await assessmentSearchPage.locator('form.assessment-filter input[name="q"]').fill('');
    await assessmentSearchPage.locator('form.assessment-filter select[name="kind"]').selectOption('quiz');
    await Promise.all([assessmentSearchPage.waitForNavigation({ waitUntil: 'networkidle' }), assessmentSearchPage.locator('form.assessment-filter button[type="submit"]').click()]);
    const quizFilteredBody = await assessmentSearchPage.locator('body').innerText();
    assert.ok(quizFilteredBody.includes('CI repeatable quiz'), 'Admin kind filter should include published quizzes');
    assert.ok(quizFilteredBody.includes('بدون محدودیت زمانی'), 'Admin should label a quiz with no availability window');
    assert.ok(!quizFilteredBody.includes('CI timed assessment'), 'Admin kind filter should exclude exams when quiz is selected');
    await assessmentSearchPage.close();

    const examStudentPage = await browser.newPage();
    await examStudentPage.goto('http://127.0.0.1:8000/login.php?role=student', { waitUntil: 'networkidle' });
    await examStudentPage.locator('input[name="username"]').fill('ci_student');
    await examStudentPage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([examStudentPage.waitForNavigation({ waitUntil: 'networkidle' }), examStudentPage.locator('button[type="submit"]').click()]);
    await examStudentPage.goto('http://127.0.0.1:8000/student/exams.php', { waitUntil: 'networkidle' });
    const assessmentCard = examStudentPage.locator('.card').filter({ hasText: 'CI timed assessment' });
    const assessmentHref = await assessmentCard.locator('a.action').getAttribute('href');
    const assessmentId = Number(new URL(assessmentHref, 'http://127.0.0.1:8000/student/exams.php').searchParams.get('id'));
    assert.ok(assessmentId > 0, 'Published assessment link should contain its ID');
    await assessmentCard.locator('a.action').click();
    await examStudentPage.locator('button[name="action"][value="start"]').click();
    await examStudentPage.waitForURL(/attempt_id=/);
    const activeAttemptId = new URL(examStudentPage.url()).searchParams.get('attempt_id');
    assert.ok(activeAttemptId, 'Starting an assessment should create a tracked attempt');

    // A teacher must not see the correct answer key while a student is still answering.
    const activeReviewTeacher = await browser.newPage();
    await activeReviewTeacher.goto('http://127.0.0.1:8000/login.php?role=teacher', { waitUntil: 'networkidle' });
    await activeReviewTeacher.locator('input[name="username"]').fill('ci_teacher');
    await activeReviewTeacher.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([activeReviewTeacher.waitForNavigation({ waitUntil: 'networkidle' }), activeReviewTeacher.locator('button[type="submit"]').click()]);
    await activeReviewTeacher.goto(`http://127.0.0.1:8000/teacher/assessment_results.php?id=${assessmentId}`, { waitUntil: 'networkidle' });
    assert.equal(await activeReviewTeacher.locator(`a[href*="assessment_attempt_review.php"][href*="attempt_id=${activeAttemptId}"]`).count(), 0, 'Results list must not expose review links for in-progress attempts');
    const activeReviewResponse = await activeReviewTeacher.goto(`http://127.0.0.1:8000/teacher/assessment_attempt_review.php?id=${assessmentId}&attempt_id=${activeAttemptId}`, { waitUntil: 'networkidle' });
    assert.equal(activeReviewResponse.status(), 404, 'Server must deny answer review for an in-progress attempt');
    await activeReviewTeacher.close();

    await examStudentPage.locator('.choice input[value="a"]').first().check();
    await examStudentPage.locator('.choice input[value="b"]').nth(1).check();
    await Promise.all([examStudentPage.waitForNavigation({ waitUntil: 'networkidle' }), examStudentPage.locator('#answerForm button[type="submit"], #answerForm button:not([type])').click()]);
    assert.ok((await examStudentPage.locator('.panel').innerText()).includes('امتیاز شما: 2'), 'Both correct answers should receive two points');
    await examStudentPage.goto('http://127.0.0.1:8000/student/exams.php', { waitUntil: 'networkidle' });
    const completedAssessment = examStudentPage.locator('.card').filter({ hasText: 'CI timed assessment' });
    assert.equal(await completedAssessment.locator('a.action').count(), 0, 'One-time exam should not offer another attempt');

    await examStudentPage.goto('http://127.0.0.1:8000/student/exams.php', { waitUntil: 'networkidle' });
    const quizCard = examStudentPage.locator('.card').filter({ hasText: 'CI repeatable quiz' });
    assert.ok((await quizCard.innerText()).includes('بدون محدودیت زمانی'), 'Student should see that the quiz has no availability window');
    await quizCard.locator('a.action').click();
    await examStudentPage.locator('button[name="action"][value="start"]').click();
    await examStudentPage.locator('.choice input[value="a"]').check();
    await Promise.all([examStudentPage.waitForNavigation({ waitUntil: 'networkidle' }), examStudentPage.locator('#answerForm button[type="submit"], #answerForm button:not([type])').click()]);
    assert.ok((await examStudentPage.locator('.panel').innerText()).includes('امتیاز شما: 1'));

    await examStudentPage.goto('http://127.0.0.1:8000/student/exams.php', { waitUntil: 'networkidle' });
    const quizAfterFirst = examStudentPage.locator('.card').filter({ hasText: 'CI repeatable quiz' });
    assert.equal(await quizAfterFirst.locator('a.action').count(), 1, 'Quiz should allow a second attempt after the first is submitted');
    await quizAfterFirst.locator('a.action').click();
    await examStudentPage.locator('button[name="action"][value="start"]').click();
    await examStudentPage.locator('.choice input[value="b"]').check();
    await Promise.all([examStudentPage.waitForNavigation({ waitUntil: 'networkidle' }), examStudentPage.locator('#answerForm button[type="submit"], #answerForm button:not([type])').click()]);
    await examStudentPage.goto('http://127.0.0.1:8000/student/exams.php', { waitUntil: 'networkidle' });
    const quizAfterSecond = examStudentPage.locator('.card').filter({ hasText: 'CI repeatable quiz' });
    assert.equal(await quizAfterSecond.locator('a.action').count(), 0, 'Quiz must stop offering attempts after the configured limit of two');
    await examStudentPage.close();

    const resultTeacherPage = await browser.newPage();
    await resultTeacherPage.goto('http://127.0.0.1:8000/login.php?role=teacher', { waitUntil: 'networkidle' });
    await resultTeacherPage.locator('input[name="username"]').fill('ci_teacher');
    await resultTeacherPage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([resultTeacherPage.waitForNavigation({ waitUntil: 'networkidle' }), resultTeacherPage.locator('button[type="submit"]').click()]);
    await resultTeacherPage.goto('http://127.0.0.1:8000/teacher/exams.php', { waitUntil: 'networkidle' });
    const timedExamTeacherCard = resultTeacherPage.locator('.card').filter({ hasText: 'CI timed assessment' });
    const assessmentResultsHref = await timedExamTeacherCard.locator('a.action').getAttribute('href');
    await timedExamTeacherCard.locator('a.action').click();
    const resultPageText = await resultTeacherPage.locator('body').innerText();
    assert.ok(resultPageText.includes('CI timed assessment'));
    assert.ok(resultPageText.includes('CI دانش‌آموز آزمایشی'), 'Teacher results should identify the student');
    assert.ok(resultPageText.includes('2.00'), 'Teacher should see the final student score');
    assert.ok(resultPageText.includes('میانگین نمره'));
    const attemptReviewLink = resultTeacherPage.locator('a[href*="assessment_attempt_review.php"]').first();
    assert.ok(await attemptReviewLink.count(), 'Teacher results should link to question-by-question review');
    const attemptReviewHref = await attemptReviewLink.getAttribute('href');
    await attemptReviewLink.click();
    const reviewText = await resultTeacherPage.locator('body').innerText();
    assert.ok(reviewText.includes('پایتخت ایران کدام شهر است؟'));
    assert.ok(reviewText.includes('پاسخ دانش‌آموز: الف · تهران'));
    assert.ok(reviewText.includes('پاسخ صحیح: الف · تهران'));
    assert.ok(reviewText.includes('درست'));
    await resultTeacherPage.goto('http://127.0.0.1:8000/teacher/assessment_results.php?id=' + new URL(assessmentResultsHref, 'http://127.0.0.1:8000/teacher/').searchParams.get('id'), { waitUntil: 'networkidle' });
    const csvAssessmentId = new URL(assessmentResultsHref, 'http://127.0.0.1:8000/teacher/').searchParams.get('id');
    const csvResponse = await resultTeacherPage.request.get('http://127.0.0.1:8000/teacher/assessment_results.php?id=' + csvAssessmentId + '&export=csv');
    assert.equal(csvResponse.status(), 200, 'Teacher should be able to export their assessment report');
    assert.match(csvResponse.headers()['content-type'], /text\/csv/);
    const csvBody = await csvResponse.text();
    assert.ok(csvBody.includes('CI دانش‌آموز آزمایشی'));
    assert.ok(csvBody.includes('2.00'));
    await resultTeacherPage.close();

    const unauthorizedTeacherPage = await browser.newPage();
    await unauthorizedTeacherPage.goto('http://127.0.0.1:8000/login.php?role=teacher', { waitUntil: 'networkidle' });
    await unauthorizedTeacherPage.locator('input[name="username"]').fill('ci_other_teacher');
    await unauthorizedTeacherPage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([unauthorizedTeacherPage.waitForNavigation({ waitUntil: 'networkidle' }), unauthorizedTeacherPage.locator('button[type="submit"]').click()]);
    const unauthorizedResultsResponse = await unauthorizedTeacherPage.goto('http://127.0.0.1:8000/teacher/' + assessmentResultsHref, { waitUntil: 'networkidle' });
    assert.equal(unauthorizedResultsResponse.status(), 404, 'A different teacher must not access another teacher’s assessment results');
    assert.ok((await unauthorizedTeacherPage.locator('body').innerText()).includes('آزمون پیدا نشد یا دسترسی ندارید.'));
    const unauthorizedCsvResponse = await unauthorizedTeacherPage.request.get('http://127.0.0.1:8000/teacher/assessment_results.php?id=' + csvAssessmentId + '&export=csv');
    assert.equal(unauthorizedCsvResponse.status(), 404, 'CSV export must enforce the same teacher ownership check');
    const unauthorizedReviewResponse = await unauthorizedTeacherPage.goto('http://127.0.0.1:8000/teacher/' + attemptReviewHref, { waitUntil: 'networkidle' });
    assert.equal(unauthorizedReviewResponse.status(), 404, 'A different teacher must not access another teacher’s question-by-question review');
    await unauthorizedTeacherPage.close();

    // Private messaging, sender-only editing, class group access, and replies; messages have no delete action.
    const msgStudent = await browser.newPage();
    await msgStudent.goto('http://127.0.0.1:8000/login.php?role=student', { waitUntil: 'networkidle' });
    await msgStudent.locator('input[name="username"]').fill('ci_student');
    await msgStudent.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([msgStudent.waitForNavigation({ waitUntil: 'networkidle' }), msgStudent.locator('button[type="submit"]').click()]);
    await msgStudent.goto('http://127.0.0.1:8000/student/messages.php', { waitUntil: 'networkidle' });
    await msgStudent.locator('select[name="recipient_id"]').selectOption('102');
    await Promise.all([msgStudent.waitForNavigation({ waitUntil: 'networkidle' }), msgStudent.locator('form').first().locator('button[type="submit"]').click()]);
    await msgStudent.locator('.messages-send-form textarea[name="body"]').fill('CI direct message');
    await Promise.all([msgStudent.waitForNavigation({ waitUntil: 'networkidle' }), msgStudent.locator('.messages-send-form button[type="submit"]').click()]);
    assert.ok((await msgStudent.locator('.messages-feed').innerText()).includes('CI direct message'));
    const ownMessage = msgStudent.locator('.message-card.mine').filter({ hasText: 'CI direct message' });
    await ownMessage.locator('details summary').click();
    await ownMessage.locator('details textarea[name="body"]').fill('CI edited direct message');
    await Promise.all([msgStudent.waitForNavigation({ waitUntil: 'networkidle' }), ownMessage.locator('details button[type="submit"]').click()]);
    assert.ok((await msgStudent.locator('.messages-feed').innerText()).includes('CI edited direct message'));
    assert.equal(await msgStudent.locator('button').filter({ hasText: 'حذف' }).count(), 0, 'Messages must not expose a delete action');

    const msgTeacher = await browser.newPage();
    await msgTeacher.goto('http://127.0.0.1:8000/login.php?role=teacher', { waitUntil: 'networkidle' });
    await msgTeacher.locator('input[name="username"]').fill('ci_teacher');
    await msgTeacher.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([msgTeacher.waitForNavigation({ waitUntil: 'networkidle' }), msgTeacher.locator('button[type="submit"]').click()]);
    await msgTeacher.goto('http://127.0.0.1:8000/teacher/messages.php', { waitUntil: 'networkidle' });
    await msgTeacher.locator('.messages-conversation').filter({ hasText: 'CI دانش‌آموز آزمایشی' }).first().click();
    assert.ok((await msgTeacher.locator('.messages-feed').innerText()).includes('CI edited direct message'));
    assert.equal(await msgTeacher.locator('.message-card.theirs details.message-edit').count(), 0, 'Recipients must not receive edit controls for another sender’s messages');
    await msgTeacher.locator('.messages-send-form textarea[name="body"]').fill('CI private reply');
    await Promise.all([msgTeacher.waitForNavigation({ waitUntil: 'networkidle' }), msgTeacher.locator('.messages-send-form button[type="submit"]').click()]);
    await msgStudent.goto('http://127.0.0.1:8000/student/messages.php', { waitUntil: 'networkidle' });
    const directReplyConversation = msgStudent.locator('.messages-conversation').filter({ hasText: 'CI معلم آزمایشی' }).first();
    assert.ok((await directReplyConversation.innerText()).includes('پیام جدید'), 'Unread direct reply should be marked in the conversation list');
    await directReplyConversation.click();
    assert.ok((await msgStudent.locator('.messages-feed').innerText()).includes('CI private reply'));
    await msgStudent.goto('http://127.0.0.1:8000/student/messages.php', { waitUntil: 'networkidle' });
    const directReadConversation = msgStudent.locator('.messages-conversation').filter({ hasText: 'CI معلم آزمایشی' }).first();
    assert.ok(!(await directReadConversation.innerText()).includes('پیام جدید'), 'Opening a direct conversation should clear its unread indicator');

    await msgTeacher.goto('http://127.0.0.1:8000/teacher/messages.php', { waitUntil: 'networkidle' });
    await msgTeacher.locator('form').nth(1).locator('select[name="class_id"]').selectOption('201');
    await Promise.all([msgTeacher.waitForNavigation({ waitUntil: 'networkidle' }), msgTeacher.locator('form').nth(1).locator('button[type="submit"]').click()]);
    await msgStudent.goto('http://127.0.0.1:8000/student/messages.php', { waitUntil: 'networkidle' });
    await msgStudent.locator('.messages-conversation').filter({ hasText: 'CI-7A' }).first().click();
    await msgStudent.locator('.messages-send-form textarea[name="body"]').fill('CI class message');
    await Promise.all([msgStudent.waitForNavigation({ waitUntil: 'networkidle' }), msgStudent.locator('.messages-send-form button[type="submit"]').click()]);
    assert.ok((await msgStudent.locator('.messages-feed').innerText()).includes('CI class message'));
    await msgTeacher.goto('http://127.0.0.1:8000/teacher/messages.php', { waitUntil: 'networkidle' });
    await msgTeacher.locator('.messages-conversation').filter({ hasText: 'CI-7A' }).first().click();
    assert.ok((await msgTeacher.locator('.messages-feed').innerText()).includes('CI class message'));
    await msgTeacher.locator('.messages-send-form textarea[name="body"]').fill('CI class reply');
    await Promise.all([msgTeacher.waitForNavigation({ waitUntil: 'networkidle' }), msgTeacher.locator('.messages-send-form button[type="submit"]').click()]);
    await msgStudent.goto('http://127.0.0.1:8000/student/messages.php', { waitUntil: 'networkidle' });
    const classReplyConversation = msgStudent.locator('.messages-conversation').filter({ hasText: 'CI-7A' }).first();
    assert.ok((await classReplyConversation.innerText()).includes('پیام جدید'), 'Unread class reply should be marked in the conversation list');
    await classReplyConversation.click();
    assert.ok((await msgStudent.locator('.messages-feed').innerText()).includes('CI class reply'));
    await msgStudent.close();
    await msgTeacher.close();

    // Teacher attendance is restricted to assigned classes and persists a complete roster atomically.
    const attendanceTeacher = await browser.newPage();
    await attendanceTeacher.goto('http://127.0.0.1:8000/login.php?role=teacher', { waitUntil: 'networkidle' });
    await attendanceTeacher.locator('input[name="username"]').fill('ci_teacher');
    await attendanceTeacher.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([
      attendanceTeacher.waitForNavigation({ waitUntil: 'networkidle' }),
      attendanceTeacher.locator('button[type="submit"]').click()
    ]);
    const attendancePageResponse = await attendanceTeacher.goto('http://127.0.0.1:8000/teacher/attendance.php?class_id=201', { waitUntil: 'networkidle' });
    assert.equal(attendancePageResponse.status(), 200, 'Assigned teacher should open attendance for their class');
    assert.ok((await attendanceTeacher.locator('body').innerText()).includes('CI دانش‌آموز آزمایشی'));
    await attendanceTeacher.locator('select[name="attendance[301]"]').selectOption('absent');
    await Promise.all([
      attendanceTeacher.waitForNavigation({ waitUntil: 'networkidle' }),
      attendanceTeacher.locator('button[type="submit"]').last().click()
    ]);
    assert.match(attendanceTeacher.url(), /saved=1/, 'Attendance should save and redirect after POST');
    assert.equal(await attendanceTeacher.locator('select[name="attendance[301]"]').inputValue(), 'absent', 'Saved attendance status should be loaded on refresh');
    const unauthorizedAttendanceResponse = await attendanceTeacher.goto('http://127.0.0.1:8000/teacher/attendance.php?class_id=202', { waitUntil: 'networkidle' });
    assert.equal(unauthorizedAttendanceResponse.status(), 403, 'Teacher must not open attendance for a class not assigned to them');
    assert.ok(!(await attendanceTeacher.locator('body').innerText()).includes('CI دانش‌آموز آزمایشی'), 'Unauthorized class roster must not be exposed');
    await attendanceTeacher.close();

    // Administrator attendance reporting is accessible only to an authenticated administrator.
    const adminAttendancePage = await browser.newPage();
    await adminAttendancePage.goto('http://127.0.0.1:8000/login.php?role=admin', { waitUntil: 'networkidle' });
    await adminAttendancePage.locator('input[name="username"]').fill('ci_admin');
    await adminAttendancePage.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([
      adminAttendancePage.waitForNavigation({ waitUntil: 'networkidle' }),
      adminAttendancePage.locator('button[type="submit"]').click()
    ]);
    const adminAttendanceResponse = await adminAttendancePage.goto('http://127.0.0.1:8000/admin/attendance.php', { waitUntil: 'networkidle' });
    assert.equal(adminAttendanceResponse.status(), 200, 'Administrator should open attendance reporting');
    const adminAttendanceText = await adminAttendancePage.locator('body').innerText();
    assert.ok(adminAttendanceText.includes('گزارش حضور و غیاب'), 'Administrator attendance report heading should render');
    assert.ok(adminAttendanceText.includes('حاضر') && adminAttendanceText.includes('غایب'), 'Administrator report should show attendance summary categories');
    await adminAttendancePage.close();

    // Parent child detail must show the linked child's academic summary and block another child's record.
    const parentChildDetail = await browser.newPage();
    await parentChildDetail.goto('http://127.0.0.1:8000/login.php?role=parent', { waitUntil: 'networkidle' });
    await parentChildDetail.locator('input[name="username"]').fill('ci_parent');
    await parentChildDetail.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([
      parentChildDetail.waitForNavigation({ waitUntil: 'networkidle' }),
      parentChildDetail.locator('button[type="submit"]').click()
    ]);
    const ownChildDetailResponse = await parentChildDetail.goto('http://127.0.0.1:8000/parent/student.php?id=301', { waitUntil: 'networkidle' });
    assert.equal(ownChildDetailResponse.status(), 200, 'Parent should open their linked child detail page');
    const ownChildDetailText = await parentChildDetail.locator('body').innerText();
    assert.ok(ownChildDetailText.includes('CI دانش‌آموز آزمایشی'));
    assert.ok(ownChildDetailText.includes('ارزشیابی آزمایشی'), "Parent child detail should display the child's recent grade");
    assert.ok(ownChildDetailText.includes('تکلیف آزمایشی CI'), "Parent child detail should display the child's homework");
    assert.ok(ownChildDetailText.includes('ارسال شده'), 'Parent child detail should display homework submission status');
    assert.ok(ownChildDetailText.includes('سوابق حضور و غیاب'), 'Parent child detail should display attendance history');
    assert.ok(ownChildDetailText.includes('غایب'), 'Parent should see the attendance status recorded for their child');
    const otherChildDetailResponse = await parentChildDetail.goto('http://127.0.0.1:8000/parent/student.php?id=302', { waitUntil: 'networkidle' });
    assert.equal(otherChildDetailResponse.status(), 200, 'Unauthorized child detail should be handled without a server error');
    const otherChildDetailText = await parentChildDetail.locator('body').innerText();
    assert.ok(otherChildDetailText.includes('به حساب شما متصل نیست'), 'Parent must not access a student who is not linked to their account');
    assert.ok(!otherChildDetailText.includes('CI دانش‌آموز آزمایشی'), 'Unauthorized child details must not leak student data');
    await parentChildDetail.close();

    // Admin class-targeted notification is read-only and visible to the enrolled student and parent.
    const notificationAdmin = await browser.newPage();
    await notificationAdmin.goto('http://127.0.0.1:8000/login.php?role=admin', { waitUntil: 'networkidle' });
    await notificationAdmin.locator('input[name="username"]').fill('ci_admin');
    await notificationAdmin.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([notificationAdmin.waitForNavigation({ waitUntil: 'networkidle' }), notificationAdmin.locator('button[type="submit"]').click()]);
    await notificationAdmin.goto('http://127.0.0.1:8000/admin/notifications.php', { waitUntil: 'networkidle' });
    await notificationAdmin.locator('input[name="title"]').fill('CI class notification');
    await notificationAdmin.locator('select[name="audience_role"]').selectOption('all');
    await notificationAdmin.locator('select[name="class_id"]').selectOption('201');
    await notificationAdmin.locator('textarea[name="body"]').fill('CI read-only notification body');
    await Promise.all([notificationAdmin.waitForNavigation({ waitUntil: 'networkidle' }), notificationAdmin.locator('.notifications-primary').click()]);
    assert.ok((await notificationAdmin.locator('body').innerText()).includes('اعلان منتشر شد.'));
    await notificationAdmin.close();

    const notificationStudent = await browser.newPage();
    await notificationStudent.goto('http://127.0.0.1:8000/login.php?role=student', { waitUntil: 'networkidle' });
    await notificationStudent.locator('input[name="username"]').fill('ci_student');
    await notificationStudent.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([notificationStudent.waitForNavigation({ waitUntil: 'networkidle' }), notificationStudent.locator('button[type="submit"]').click()]);
    await notificationStudent.goto('http://127.0.0.1:8000/student/notifications.php', { waitUntil: 'networkidle' });
    const studentNotificationText = await notificationStudent.locator('body').innerText();
    assert.ok(studentNotificationText.includes('CI class notification'));
    assert.ok(studentNotificationText.includes('خوانده‌شده'), 'Opening notifications should mark them read');
    assert.equal(await notificationStudent.locator('textarea').count(), 0, 'Student notifications must not have reply inputs');

    const notificationParent = await browser.newPage();
    await notificationParent.goto('http://127.0.0.1:8000/login.php?role=parent', { waitUntil: 'networkidle' });
    await notificationParent.locator('input[name="username"]').fill('ci_parent');
    await notificationParent.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([notificationParent.waitForNavigation({ waitUntil: 'networkidle' }), notificationParent.locator('button[type="submit"]').click()]);
    await notificationParent.goto('http://127.0.0.1:8000/parent/notifications.php', { waitUntil: 'networkidle' });
    assert.ok((await notificationParent.locator('body').innerText()).includes('CI class notification'), 'Linked parent should receive the class notification for their child');
    await notificationParent.close();

    // Teacher can target a notification to students of an assigned class only.
    const notificationTeacher = await browser.newPage();
    await notificationTeacher.goto('http://127.0.0.1:8000/login.php?role=teacher', { waitUntil: 'networkidle' });
    await notificationTeacher.locator('input[name="username"]').fill('ci_teacher');
    await notificationTeacher.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([notificationTeacher.waitForNavigation({ waitUntil: 'networkidle' }), notificationTeacher.locator('button[type="submit"]').click()]);
    await notificationTeacher.goto('http://127.0.0.1:8000/teacher/notifications.php', { waitUntil: 'networkidle' });
    await notificationTeacher.locator('input[name="title"]').fill('CI teacher notification');
    await notificationTeacher.locator('select[name="audience_role"]').selectOption('student');
    await notificationTeacher.locator('select[name="class_id"]').selectOption('201');
    await notificationTeacher.locator('textarea[name="body"]').fill('CI teacher read-only notice');
    await Promise.all([notificationTeacher.waitForNavigation({ waitUntil: 'networkidle' }), notificationTeacher.locator('.notifications-primary').click()]);
    assert.ok((await notificationTeacher.locator('body').innerText()).includes('اعلان منتشر شد.'));
    await notificationTeacher.close();
    await notificationStudent.goto('http://127.0.0.1:8000/student/notifications.php', { waitUntil: 'networkidle' });
    assert.ok((await notificationStudent.locator('body').innerText()).includes('CI teacher notification'));
    await notificationStudent.close();

    // Teacher submits news for admin review; approved items are published only to the selected audience.
    const submitTeacher = await browser.newPage();
    await submitTeacher.goto('http://127.0.0.1:8000/login.php?role=teacher', { waitUntil: 'networkidle' });
    await submitTeacher.locator('input[name="username"]').fill('ci_teacher');
    await submitTeacher.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([submitTeacher.waitForNavigation({ waitUntil: 'networkidle' }), submitTeacher.locator('button[type="submit"]').click()]);
    await submitTeacher.goto('http://127.0.0.1:8000/teacher/announcement_submit.php', { waitUntil: 'networkidle' });
    await submitTeacher.locator('input[name="title"]').fill('CI approved student news');
    await submitTeacher.locator('textarea[name="body"]').fill('CI news body for enrolled students');
    await submitTeacher.locator('select[name="class_id"]').selectOption('201');
    await submitTeacher.locator('select[name="audience_role"]').selectOption('student');
    await submitTeacher.locator('.announcement-submit').click();
    assert.ok((await submitTeacher.locator('body').innerText()).includes('برای بررسی مدیر ارسال شد.'));
    await submitTeacher.locator('input[name="title"]').fill('CI approved parent news');
    await submitTeacher.locator('textarea[name="body"]').fill('CI news body for linked parents');
    await submitTeacher.locator('select[name="audience_role"]').selectOption('parent');
    await submitTeacher.locator('.announcement-submit').click();
    assert.ok((await submitTeacher.locator('body').innerText()).includes('برای بررسی مدیر ارسال شد.'));
    await submitTeacher.close();

    const approvalAdmin = await browser.newPage();
    await approvalAdmin.goto('http://127.0.0.1:8000/login.php?role=admin', { waitUntil: 'networkidle' });
    await approvalAdmin.locator('input[name="username"]').fill('ci_admin');
    await approvalAdmin.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([approvalAdmin.waitForNavigation({ waitUntil: 'networkidle' }), approvalAdmin.locator('button[type="submit"]').click()]);
    await approvalAdmin.goto('http://127.0.0.1:8000/admin/announcements.php', { waitUntil: 'networkidle' });
    const pendingStudentNews = approvalAdmin.locator('[data-pending-announcement]').filter({ hasText: 'CI approved student news' });
    await Promise.all([approvalAdmin.waitForNavigation({ waitUntil: 'networkidle' }), pendingStudentNews.locator('form button[value="approve"]').click()]);
    await approvalAdmin.goto('http://127.0.0.1:8000/admin/announcements.php', { waitUntil: 'networkidle' });
    const pendingParentNews = approvalAdmin.locator('[data-pending-announcement]').filter({ hasText: 'CI approved parent news' });
    await Promise.all([approvalAdmin.waitForNavigation({ waitUntil: 'networkidle' }), pendingParentNews.locator('form button[value="approve"]').click()]);
    await approvalAdmin.close();

    const announcementStudent = await browser.newPage();
    await announcementStudent.goto('http://127.0.0.1:8000/login.php?role=student', { waitUntil: 'networkidle' });
    await announcementStudent.locator('input[name="username"]').fill('ci_student');
    await announcementStudent.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([announcementStudent.waitForNavigation({ waitUntil: 'networkidle' }), announcementStudent.locator('button[type="submit"]').click()]);
    await announcementStudent.goto('http://127.0.0.1:8000/student/announcements.php', { waitUntil: 'networkidle' });
    const studentNewsBody = await announcementStudent.locator('body').innerText();
    assert.ok(studentNewsBody.includes('CI approved student news'));
    assert.ok(!studentNewsBody.includes('CI approved parent news'), 'Student must not see parent-only news');
    const announcementParent = await browser.newPage();
    await announcementParent.goto('http://127.0.0.1:8000/login.php?role=parent', { waitUntil: 'networkidle' });
    await announcementParent.locator('input[name="username"]').fill('ci_parent');
    await announcementParent.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([announcementParent.waitForNavigation({ waitUntil: 'networkidle' }), announcementParent.locator('button[type="submit"]').click()]);
    await announcementParent.goto('http://127.0.0.1:8000/parent/announcements.php', { waitUntil: 'networkidle' });
    const parentNewsBody = await announcementParent.locator('body').innerText();
    assert.ok(parentNewsBody.includes('CI approved parent news'));
    assert.ok(!parentNewsBody.includes('CI approved student news'), 'Parent must not see student-only news');
    await announcementParent.close();
    await announcementStudent.close();

// Discipline reports are limited to assigned teacher classes and parent-visible child records.
    const disciplineTeacher = await browser.newPage();
    await disciplineTeacher.goto('http://127.0.0.1:8000/login.php?role=teacher', { waitUntil: 'networkidle' });
    await disciplineTeacher.locator('input[name="username"]').fill('ci_teacher');
    await disciplineTeacher.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([disciplineTeacher.waitForNavigation({ waitUntil: 'networkidle' }), disciplineTeacher.locator('button[type="submit"]').click()]);
    const disciplineTeacherResponse = await disciplineTeacher.goto('http://127.0.0.1:8000/teacher/discipline.php?class_id=201', { waitUntil: 'networkidle' });
    assert.equal(disciplineTeacherResponse.status(), 200, 'Assigned teacher should open discipline reporting');
    await disciplineTeacher.locator('select[name="student_id"]').selectOption('301');
    await disciplineTeacher.locator('input[name="title"]').fill('CI discipline report');
    await disciplineTeacher.locator('textarea[name="description"]').fill('CI discipline description');
    await disciplineTeacher.locator('select[name="severity"]').selectOption('warning');
    await Promise.all([disciplineTeacher.waitForNavigation({ waitUntil: 'networkidle' }), disciplineTeacher.locator('button[type="submit"]').last().click()]);
    assert.match(disciplineTeacher.url(), /saved=1/, 'Teacher discipline report should be saved');
    const unauthorizedDisciplineClass = await disciplineTeacher.goto('http://127.0.0.1:8000/teacher/discipline.php?class_id=202', { waitUntil: 'networkidle' });
    assert.equal(unauthorizedDisciplineClass.status(), 403, 'Teacher must not create reports for unassigned classes');
    await disciplineTeacher.close();

    const disciplineAdmin = await browser.newPage();
    await disciplineAdmin.goto('http://127.0.0.1:8000/login.php?role=admin', { waitUntil: 'networkidle' });
    await disciplineAdmin.locator('input[name="username"]').fill('ci_admin');
    await disciplineAdmin.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([disciplineAdmin.waitForNavigation({ waitUntil: 'networkidle' }), disciplineAdmin.locator('button[type="submit"]').click()]);
    await disciplineAdmin.goto('http://127.0.0.1:8000/admin/discipline.php', { waitUntil: 'networkidle' });
    const disciplineRow = disciplineAdmin.locator('tr').filter({ hasText: 'CI discipline report' });
    await disciplineRow.locator('select[name="status"]').selectOption('resolved');
    await Promise.all([disciplineAdmin.waitForNavigation({ waitUntil: 'networkidle' }), disciplineRow.locator('button[type="submit"]').click()]);
    assert.ok((await disciplineAdmin.locator('body').innerText()).includes('وضعیت گزارش به‌روزرسانی شد.'));
    await disciplineAdmin.close();

    const disciplineStudent = await browser.newPage();
    await disciplineStudent.goto('http://127.0.0.1:8000/login.php?role=student', { waitUntil: 'networkidle' });
    await disciplineStudent.locator('input[name="username"]').fill('ci_student');
    await disciplineStudent.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([disciplineStudent.waitForNavigation({ waitUntil: 'networkidle' }), disciplineStudent.locator('button[type="submit"]').click()]);
    await disciplineStudent.goto('http://127.0.0.1:8000/student/discipline.php', { waitUntil: 'networkidle' });
    assert.ok((await disciplineStudent.locator('body').innerText()).includes('CI discipline report'), 'Student should see their own discipline record');
    await disciplineStudent.close();

    const disciplineParent = await browser.newPage();
    await disciplineParent.goto('http://127.0.0.1:8000/login.php?role=parent', { waitUntil: 'networkidle' });
    await disciplineParent.locator('input[name="username"]').fill('ci_parent');
    await disciplineParent.locator('input[name="password"]').fill('TestPass123!');
    await Promise.all([disciplineParent.waitForNavigation({ waitUntil: 'networkidle' }), disciplineParent.locator('button[type="submit"]').click()]);
    await disciplineParent.goto('http://127.0.0.1:8000/parent/discipline.php?student_id=301', { waitUntil: 'networkidle' });
    assert.ok((await disciplineParent.locator('body').innerText()).includes('CI discipline report'), 'Linked parent should see parent-visible discipline record');
    await disciplineParent.goto('http://127.0.0.1:8000/parent/discipline.php?student_id=302', { waitUntil: 'networkidle' });
    const unauthorizedDisciplineText = await disciplineParent.locator('body').innerText();
    assert.ok(unauthorizedDisciplineText.includes('فرزند موردنظر به حساب شما متصل نیست'), 'Parent must not access another student discipline history');
    assert.ok(!unauthorizedDisciplineText.includes('CI discipline report'), 'Unlinked parent must not see discipline records');
    await disciplineParent.close();

    // Check PHP server output for fatal runtime failures during the browser suite.
    const fs = require('node:fs');
    const phpLog = fs.readFileSync('/tmp/poodineh-php.log', 'utf8');
    assert.doesNotMatch(phpLog, /PHP Fatal error|PHP Parse error|Uncaught (?:Error|PDOException)/, 'PHP server must not log fatal runtime errors');

    assert.deepEqual(errors, [], 'No uncaught JavaScript errors should occur');
    console.log('Browser checks passed: responsive homepage, all role logins, authentication rejection, role guards, class creation/validation/CSRF/XSS');
  } finally {
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exit(1);
});
