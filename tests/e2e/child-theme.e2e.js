// WordPress child theme (0.3.0), shared sandbox: settings and the zip download only. Installing and
// activating the theme runs on the throwaway WordPress (child-throwaway.e2e.js).
// Placeholders filled by run.sh: SCREENSHOT_ID, DOWNLOAD_PATH, SLUG_VALUE.
async page => {
  const base = 'http://localhost:8080';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.context().clearCookies();
  await page.goto(`${base}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  await page.goto(`${base}/wp-admin/options-general.php?page=whitelabel`);

  await page.fill('#whitelabel-theme_uri', 'http://acme.example/');
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  const wrap = await page.locator('.wrap').innerText();
  check('child theme: http author URL is rejected', wrap.includes('were invalid') && wrap.includes('theme_uri'), wrap.slice(0, 160));

  await page.fill('#whitelabel-theme_author', 'Acme E2E GmbH');
  await page.fill('#whitelabel-theme_uri', 'https://acme.example/');
  await page.locator('.whitelabel-media:has(#whitelabel-theme_screenshot) .whitelabel-choose').click();
  const modal = page.locator('.media-modal:visible');
  await modal.locator('#menu-item-browse').click();
  await modal.locator('li.attachment[data-id="SCREENSHOT_ID"]').click({ timeout: 20000 });
  await modal.locator('.media-button-select').click();
  await modal.waitFor({ state: 'hidden' });
  await Promise.all([page.waitForNavigation(), page.click('#submit')]);
  const saved = await page.locator('.wrap').innerText();
  check('child theme: author, URL and screenshot saved',
    saved.includes('Settings saved') && (await page.inputValue('#whitelabel-theme_screenshot')) === 'SCREENSHOT_ID' && (await page.inputValue('#whitelabel-theme_author')) === 'Acme E2E GmbH',
    saved.slice(0, 160));

  const hint = await page.locator('#whitelabel-child-download + .description').innerText().catch(() => '');
  check('child theme: download offered, named after the brand', hint.includes('SLUG_VALUE.zip'), hint);

  const [download] = await Promise.all([page.waitForEvent('download', { timeout: 30000 }), page.click('#whitelabel-child-download')]);
  await download.saveAs('DOWNLOAD_PATH');
  check('child theme: zip downloaded', download.suggestedFilename() === 'SLUG_VALUE.zip', download.suggestedFilename());

  return JSON.stringify(results);
}
