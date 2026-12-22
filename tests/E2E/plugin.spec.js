const { test, expect } = require('@playwright/test');

async function login(page) {
  await page.goto('/wp-admin/', { timeout: 60000, waitUntil: 'domcontentloaded' });
  if (/wp-login\.php/.test(page.url())) {
    await page.locator('#user_login').fill('admin');
    await page.locator('#user_pass').fill('password');
    await page.locator('#wp-submit').click();
  }
  await expect(page).toHaveURL(/wp-admin/, { timeout: 45000 });
}

async function ensurePluginActive(page) {
  await page.goto('/wp-admin/plugins.php', { timeout: 60000, waitUntil: 'domcontentloaded' });
  const pluginRow = page.locator('#the-list tr').filter({ hasText: /WPSlug|文派别名/i }).first();
  await expect(pluginRow).toBeVisible({ timeout: 30000 });
  const activateLink = pluginRow.getByRole('link', { name: /^Activate$/i });
  if (await activateLink.count()) {
    await activateLink.click();
    await expect(pluginRow.getByRole('link', { name: /^Deactivate$/i })).toBeVisible({ timeout: 30000 });
  }
}

test('WPSlug settings loads and pinyin preview runs through WordPress AJAX', async ({ page }) => {
  await login(page);
  await ensurePluginActive(page);
  await page.goto('/wp-admin/options-general.php?page=wpslug&tab=tools', { timeout: 60000, waitUntil: 'load' });
  await expect(page.locator('.wenpai-app')).toBeVisible({ timeout: 30000 });

  const input = page.locator('#wpslug-preview-input');
  await expect(input).toBeVisible({ timeout: 20000 });

  // Wait until footer script assets/admin.js has localized wpslug_ajax and bound the jQuery input handler.
  await page.waitForFunction(() => {
    const el = document.getElementById('wpslug-preview-input');
    if (!el || typeof window.wpslug_ajax === 'undefined' || !window.jQuery || !window.jQuery._data) {
      return false;
    }
    const ev = window.jQuery._data(el, 'events');
    return !!(ev && ev.input && ev.input.length > 0);
  }, { timeout: 30000 });

  const ajaxDone = page.waitForResponse(
    (resp) => resp.url().includes('admin-ajax.php') && resp.request().method() === 'POST',
    { timeout: 45000 }
  );
  await input.fill('文派素格');
  await ajaxDone;
  await expect(page.locator('#wpslug-preview-result.result-final')).toHaveText('wen-pai-su-ge', { timeout: 30000 });
});
