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
    assert.deepEqual(errors, [], 'No uncaught JavaScript errors should occur');
    console.log('Browser smoke tests passed: desktop + mobile');
  } finally {
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exit(1);
});
