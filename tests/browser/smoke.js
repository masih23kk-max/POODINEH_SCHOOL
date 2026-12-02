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
      assert.match(await page.title(), /پودینه/, 'Homepage title should include Poodineh');
      await page.locator('.hero-section').waitFor();
      await page.locator('.role-card[data-role="admin"]').waitFor();
      await page.locator('#features').waitFor();
      await page.locator('#preview').waitFor();
      await page.locator('.student-dashboard-preview').waitFor();
      await page.locator('.admin-dashboard-preview').waitFor();

      for (const role of ['student', 'teacher', 'parent', 'admin']) {
        await page.locator(`.role-card[data-role="${role}"]`).waitFor();
        assert.equal(
          await page.locator(`.role-card[data-role="${role}"]`).getAttribute('href'),
          `login.php?role=${role}`,
          `Homepage should link the ${role} role to its login page`
        );
      }

      const brokenImages = await page.locator('img').evaluateAll(images =>
        images.filter(image => !image.complete || image.naturalWidth === 0).map(image => image.getAttribute('src'))
      );
      assert.deepEqual(brokenImages, [], 'All homepage images should load');

      if (viewport.name === 'mobile') {
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        assert.ok(overflow <= 2, `Mobile layout should not overflow horizontally (overflow: ${overflow}px)`);
      }

      await page.screenshot({ path: `test-results/poodineh-${viewport.name}.png`, fullPage: true });
      await page.close();
    }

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
    assert.deepEqual(errors, [], 'No uncaught JavaScript errors should occur');
    console.log('Browser smoke tests passed: desktop + mobile + four role login pages');
  } finally {
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exit(1);
});
