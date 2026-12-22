const { test, expect } = require('@playwright/test');

async function login(page) {
  await page.goto('/wp-admin/', { timeout: 60000, waitUntil: 'domcontentloaded' });
  if (/wp-login\.php/.test(page.url())) {
    await page.locator('#user_login').fill('admin');
    await page.locator('#user_pass').fill('password');
    await page.locator('#wp-submit').click();
  }
  await expect(page).toHaveURL(/wp-admin/, { timeout: 30000 });
}

async function ensurePluginActive(page) {
  await page.goto('/wp-admin/plugins.php', { timeout: 60000, waitUntil: 'domcontentloaded' });
  const pluginRow = page.locator('#the-list tr').filter({ hasText: /WPSlug|文派别名/i }).first();
  await expect(pluginRow).toBeVisible({ timeout: 20000 });
  const activateLink = pluginRow.getByRole('link', { name: /^Activate$/i });
  if (await activateLink.count()) {
    await activateLink.click();
    await expect(pluginRow.getByRole('link', { name: /^Deactivate$/i })).toBeVisible({ timeout: 20000 });
  }
}

test('WPSlug settings loads and pinyin preview runs through WordPress AJAX', async ({ page }) => {
  await login(page);
  await ensurePluginActive(page);
  await page.goto('/wp-admin/options-general.php?page=wpslug&tab=tools', { timeout: 60000, waitUntil: 'domcontentloaded' });
  await expect(page.locator('.wenpai-app')).toBeVisible({ timeout: 20000 });

  const input = page.locator('#wpslug-preview-input');
  await expect(input).toBeVisible({ timeout: 15000 });
  await input.fill('文派素格');
  await expect(page.locator('#wpslug-preview-result.result-final')).toHaveText('wen-pai-su-ge', { timeout: 20000 });
});
